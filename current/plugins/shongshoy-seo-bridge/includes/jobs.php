<?php
namespace Shongshoy\SEOBridge;
defined('ABSPATH') || exit;

final class Jobs {
    const HOOK='ssb_worker_v1';
    const STATE='ssb_job_1';
    const LAST='ssb_last_write_1';
    const MODES=['scan'=>'Scan & preview','fix'=>'Fix all missing SEO','title'=>'Fix missing titles',
        'description'=>'Fix missing descriptions','schema'=>'Fix missing schema','import'=>'Import Rank Math text',
        'youtube'=>'Sync YouTube metadata','undo'=>'Undo last bulk change','reset'=>'Undo all generated fields'];
    const BATCH=12;
    private static function locked($callback) {
        global $wpdb;
        // A DB lease also covers overlapping cron and browser requests with persistent object caches.
        $name='ssb_lease_1';
        $token=time().'-'.wp_generate_uuid4();
        $old=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name=%s",$name));
        if ($old && (int)$old<time()-180) $wpdb->delete($wpdb->options,['option_name'=>$name,'option_value'=>$old]);
        if (1!==$wpdb->query($wpdb->prepare("INSERT IGNORE INTO $wpdb->options (option_name,option_value,autoload) VALUES (%s,%s,'no')",$name,$token))) {
            if ($wpdb->last_error) throw new \RuntimeException('Database busy. Check database access.');
            return false;
        }
        try {
            wp_cache_delete(self::STATE,'options');
            return $callback();
        } finally {
            $wpdb->delete($wpdb->options,['option_name'=>$name,'option_value'=>$token]);
        }
    }
    public static function state(): array {return (array)get_option(self::STATE,[]);}
    public static function running(): bool {return (self::state()['status']??'')==='running';}
    public static function publicState(): array {
        $s=self::state();
        unset($s['cfg'],$s['ids'],$s['problems'],$s['failed'],$s['user'],$s['yt_list'],$s['check_alt'],$s['check_video'],$s['check_audio']);
        $s['can_undo']=(bool)get_option(self::LAST);
        return $s;
    }
    public static function start(string $mode,string $type='all') {
        return self::locked(static function() use ($mode,$type) {
            global $wpdb;
            if (in_array(self::state()['status']??'',['running','paused'],true)) throw new \RuntimeException('Another job is running.');
            if (!isset(self::MODES[$mode])) throw new \RuntimeException('Unknown task.');
            $rollback=in_array($mode,['undo','reset'],true);
            if (!$rollback && !ready()) throw new \RuntimeException('Enable Jetpack SEO Tools 16.4+ first.');
            $cfg=settings();
            if ($mode==='youtube' && (!YouTube::configured() || !$cfg['youtube'])) throw new \RuntimeException('Enable YouTube sync in Settings with a valid server API key.');
            $target=$mode==='undo'?get_option(self::LAST,''):'*';
            if (!$target) throw new \RuntimeException('No bulk changes to restore.');
            if (!$rollback && $type!=='all' && !in_array($type,$cfg['types'],true)) throw new \RuntimeException('Enable this post type in Settings.');
            $types=$rollback ? array_keys(TYPES) : array_values(array_intersect($type==='all'?$cfg['types']:[$type],array_keys(TYPES)));
            if (!$types) throw new \RuntimeException('Select a content type first.');
            $where=self::where($rollback,$types);
            $info=$wpdb->get_row("SELECT COALESCE(MAX(ID),0) AS top_id, COUNT(*) AS n FROM $wpdb->posts WHERE $where");
            if (!$info || $wpdb->last_error) throw new \RuntimeException('Cannot read posts.');
            if ($rollback) { $cfg['auto']=0; update_option(SETTINGS,$cfg,false); }
            $s=['run'=>wp_generate_uuid4(),'mode'=>$mode,'label'=>self::MODES[$mode],'target'=>$target,'types'=>$types,
                'status'=>'running','user'=>get_current_user_id(),'total'=>(int)$info->n,'top'=>(int)$info->top_id,'cursor'=>0,
                'processed'=>0,'skipped'=>0,'errors'=>0,'changes'=>0,'changed'=>0,'title'=>0,'description'=>0,'schema'=>0,
                'images'=>0,'alt'=>0,'audio'=>0,'audio_check'=>0,'videos'=>0,'pending'=>0,'legacy'=>0,'yt_list'=>[],'synced'=>0,'yt_count'=>0,'ids'=>[],'problems'=>[],'check_alt'=>[],'check_video'=>[],'check_audio'=>[],'failed'=>[],'cfg'=>$cfg];
            if (!update_option(self::STATE,$s,false)) throw new \RuntimeException('Cannot save the job.');
            self::schedule();
            return true;
        });
    }
    private static function where(bool $undo,array $types): string {
        global $wpdb;
        $list=implode(',',array_fill(0,count($types),'%s'));
        $scope=$wpdb->prepare("post_type IN ($list)",...$types);
        return $undo ? $scope.$wpdb->prepare(" AND EXISTS (SELECT 1 FROM $wpdb->postmeta m WHERE m.post_id=$wpdb->posts.ID AND m.meta_key=%s)",TRACK)
            : $scope." AND post_status='publish'";
    }
    private static function schedule(): void {
        if (!wp_next_scheduled(self::HOOK)) wp_schedule_event(time()+30,'ssb_minute',self::HOOK);
    }
    public static function control(string $command) {
        return self::locked(static function() use ($command) {
            $s=self::state();
            if (!$s || !in_array($s['status'],['running','paused'],true)) return true;
            if ($command==='resume') {
                $s['status']='running'; $s['user']=get_current_user_id(); unset($s['notice']); self::schedule();
            } else {
                $s['status']=$command==='cancel'?'stopped':'paused';
                wp_clear_scheduled_hook(self::HOOK);
            }
            update_option(self::STATE,$s,false);
            return true;
        });
    }
    public static function tick() {
        return self::locked(static function() {
            global $wpdb;
            $s=self::state();
            if (($s['status']??'')!=='running') return true;
            $mode=$s['mode']; $undo=in_array($mode,['undo','reset'],true);
            $start=microtime(true);
            try {
                if (!user_can($s['user'],'manage_options')) throw new \RuntimeException('An administrator must resume this task.');
                if (!$undo && !ready()) throw new \RuntimeException('Jetpack SEO is unavailable. Re-enable it and resume.');
                $where=self::where($undo,$s['types']);
                $sql=$wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE $where AND ID > %d AND ID <= %d ORDER BY ID ASC LIMIT %d",$s['cursor'],$s['top'],self::BATCH);
                $ids=array_map('intval',$wpdb->get_col($sql));
                if ($wpdb->last_error) throw new \RuntimeException('Database read failed.');
                if (isset($s['fetching'])) $ids=[];
                if ($ids) {
                    update_meta_cache('post',$ids);
                    if (did_action('slc_ready') && is_callable(['Shongshoy\Languages\Store','prime'])) \Shongshoy\Languages\Store::prime('p',$ids);
                }
                $count=0;
                foreach ($ids as $id) {
                    $s['cursor']=$id; $s['processed']++; $count++;
                    try {
                        $p=get_post($id);
                        if (!$p || !in_array($p->post_type,$s['types'],true) || !user_can($s['user'],'edit_post',$id)
                            || (!$undo && !eligible($p))) {
                            $s['skipped']++;
                        } elseif ($undo) {
                            $n=Meta::undo($id,$s['target']);
                            $s['changes']+=$n; if ($n) $s['changed']++;
                        } else {
                            self::one($p,$s);
                        }
                    } catch (\Throwable $e) {
                        $s['errors']++; $s['failed'][]=$id;
                        if ($s['errors']>=5 && $s['errors']*4>=$s['processed']) throw new \RuntimeException('Repeated errors. Check the post IDs and run a fresh scan.');
                    }
                    if (microtime(true)-$start>3.5) break;
                }
                if (($count===count($ids) && $count<self::BATCH) || $s['cursor']>=$s['top']) {
                    if ($mode==='youtube' && $s['yt_list']) {
                        $s['fetching']=true;
                        $group=array_slice($s['yt_list'],0,50);
                        $s['synced']+=YouTube::fetch($group);
                        $s['yt_list']=array_slice($s['yt_list'],count($group),null,true);
                    }
                    if (!$s['yt_list']) {
                        $s['status']='done';
                        wp_clear_scheduled_hook(self::HOOK);
                    }
                    if ($undo && !$s['errors'] && !$s['skipped']) delete_option(self::LAST);
                }
            } catch (\Throwable $e) {
                $s['status']='paused';
                $s['notice']=$e instanceof \RuntimeException ? $e->getMessage() : 'Processing interrupted. Check WordPress error logs.';
                wp_clear_scheduled_hook(self::HOOK);
            }
            $s['updated']=time();
            if (!update_option(self::STATE,$s,false) && self::state()!==$s) throw new \RuntimeException('Failed to store progress.');
            return true;
        });
    }
    private static function one($p,array &$s): void {
        $id=$p->ID;
        if ($s['mode']==='youtube') {
            $found=false;
            foreach (Media::audit($p) as $item) {
                if (empty($item['youtube']) || $item['skip']) continue;
                $yt=$item['youtube'];
                $s['yt_list'][$yt]=$yt;
                $found=true;
            }
            if ($found) $s['ids'][]=$id;
            $s['yt_count']=count($s['yt_list']);
            return;
        }
        $plan=Meta::plan($p,$s['cfg'],$s['mode']);
        $attention=(bool)$plan['notes'];
        foreach ($plan['changes'] as $name=>$item) {
            $s[$name]++;
            if ($item['source']==='Rank Math') $s['legacy']++;
        }
        if ($s['mode']==='scan' || $s['mode']==='fix') {
            foreach (Media::audit($p) as $item) {
                if ($item['skip']) continue;
                if ($item['kind']==='audio') {
                    $s['audio']++;
                    if (!$item['ready']) { $s['audio_check']++; $attention=true; $s['check_audio'][$id]=$id; }
                    continue;
                }
                $video=$item['kind']==='video';
                $s[$video?'videos':'images']++;
                if (!$item['ready']) {
                    $s[$video?'pending':'alt']++; $attention=true;
                    $s[$video?'check_video':'check_alt'][$id]=$id;
                }
            }
        }
        if (count($s['ids'])<5000) $s['ids'][]=$id;
        if ($attention && count($s['problems'])<5000) $s['problems'][]=$id;
        if ($s['mode']==='scan' || !$plan['changes']) return;
        $n=Meta::apply($id,$plan['changes'],$s['run']);
        if ($n) {
            if (!$s['changed']) update_option(self::LAST,$s['run'],false);
            $s['changes']+=$n; $s['changed']++;
        }
    }
    public static function cron(): void {
        if (!self::running()) {wp_clear_scheduled_hook(self::HOOK); return;}
        try {self::tick();} catch (\Throwable $e) { /* Recurring event retries a transient database failure. */ }
    }
    public static function deactivate(): void {
        if (self::running()) self::control('pause');
        wp_clear_scheduled_hook(self::HOOK);
    }
}
add_filter('cron_schedules',static function($s){
    $s['ssb_minute']=['interval'=>60,'display'=>'SEO Bridge • one minute']; return $s;
});

