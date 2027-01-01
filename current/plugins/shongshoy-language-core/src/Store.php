<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

final class Store {
    private static array $cache=[];
    private static ?array $config=null;
    private static array $enabled=[];
    private static bool $writing=false;
    private static bool $offline=false;
    public static function refresh():void {
        self::$config=null;
        self::$offline=false;
        self::$enabled=[];
        self::$cache=[];
    }
    public static function table():string {
        global $wpdb;
        return $wpdb->prefix.'slc_links';
    }
    public static function presets():array {
        return [
            'bn'=>['বাংলা','bn_BD','bd',false,'theme'],
            'en'=>['English','en_GB','gb',false,'theme'],
            'hi'=>['हिन्दी','hi_IN','in',false,'devanagari'],
            'de'=>['Deutsch','de_DE','de',false,'system'],
            'ar'=>['العربية','ar','sa',true,'arabic'],
            'fr'=>['Français','fr_FR','fr',false,'system'],
            'es'=>['Español','es_ES','es',false,'system'],
            'ur'=>['اردو','ur','pk',true,'arabic'],
            'fa'=>['فارسی','fa_IR','ir',true,'arabic'],
        ];
    }
    public static function edition(string $code):array {
        [$name,$locale,$flag,$rtl,$font]=self::presets()[$code]??[strtoupper($code),$code,'',false,'theme'];
        return compact('name','locale','flag','rtl','font')+[
            'state'=>'off','heading'=>'theme','size'=>0,'mobile'=>0,'leading'=>0,'title'=>'','tagline'=>'',
            'description'=>'','logo_id'=>0,'retina_logo_id'=>0,'menus'=>[],
        ];
    }
    public static function defaults():array {
        $locale=(string)(get_option('WPLANG')?:'en_US');
        $default=strtolower(explode('_',$locale)[0]);
        if(!preg_match('/^[a-z]{2,3}$/D',$default)) $default='en';
        $languages=[];
        foreach(array_unique(array_merge([$default],array_keys(self::presets()))) as $k) $languages[$k]=self::edition($k);
        $languages[$default]['state']='live';
        $languages[$default]['locale']=$locale;
        return compact('languages','default')+['links'=>1,'memory'=>1,'switch'=>'home','types'=>['post','page'],'tax'=>['category','post_tag']];
    }
    public static function config():array {
        return self::$config??=(array)get_option('slc_config',[]);
    }
    public static function main():string { return self::config()['default']??'en'; }
    public static function languages(bool $draft=false):array {
        return self::$enabled[(int)$draft]??=array_filter(self::config()['languages']??[],static fn($l)=>$l['state']==='live'||($draft&&$l['state']==='stage'));
    }
    public static function supports(string $kind,string $type):bool {
        return in_array($type,self::config()[$kind==='p'?'types':'tax']??[],true);
    }
    public static function install($network=false):void {
        global $wpdb;
        if ($network) wp_die('Activate separately on each site.');
        if (apply_filters('slc_conflict',false)) wp_die('Deactivate the previous language plugin first. Keep its files and data for rollback.');
        if (!get_option('permalink_structure')) wp_die('Enable pretty permalinks before activation.');
        $table=self::table();
        if (get_option('slc_ready')) {
            if($wpdb->get_var("SELECT COUNT(*) FROM $table")===null)wp_die('Restore the missing language index from backup before reactivating.');
            delete_option('rewrite_rules');
            return;
        }
        $sql="CREATE TABLE IF NOT EXISTS $table (
            kind char(1) NOT NULL,
            object_id bigint unsigned NOT NULL,
            lang varchar(16) NOT NULL,
            family char(32) NOT NULL,
            PRIMARY KEY (kind,object_id),
            UNIQUE KEY member (kind,family,lang),
            KEY edition (kind,lang,object_id)
        ) ENGINE=InnoDB ".$wpdb->get_charset_collate();
        if (false===$wpdb->query($sql)) wp_die('Could not create language index.');
        $data=apply_filters('slc_initial_data',['config'=>self::defaults(),'rows'=>[]]);
        if(is_wp_error($data)) wp_die(esc_html($data->get_error_message()));
        if (!$data['rows'] && apply_filters('slc_require_source',false)) wp_die('No existing language assignments detected. Check the source database before continuing.');
        $result=self::atomic(static function() use($wpdb,$table,$data){
            if (get_option('slc_ready')) return;
            $existing=$wpdb->get_var("SELECT COUNT(*) FROM $table");
            if ($existing===null||(int)$existing) throw new \RuntimeException('A separate index already exists. Review it before retrying.');
            foreach(array_chunk($data['rows'],200) as $batch){
                $sql=implode(',',array_fill(0,count($batch),'(%s,%d,%s,%s)'));
                if (count($batch)!==$wpdb->query($wpdb->prepare("INSERT INTO $table (kind,object_id,lang,family) VALUES $sql",array_merge(...$batch))))
                    throw new \RuntimeException('A relationship could not be imported. No original data was changed.');
            }
            if ((int)$wpdb->get_var("SELECT COUNT(*) FROM $table")!==count($data['rows'])) throw new \RuntimeException('Language count mismatch.');
            foreach($data['labels']??[] as $code=>$labels){
                if(!add_option('slc_labels_'.$code,$labels,'',false))throw new \RuntimeException('Could not store edition labels.');
            }
            if (!add_option('slc_config',$data['config'],'',true) || !add_option('slc_ready',['version'=>VERSION,'rows'=>count($data['rows']),'time'=>time()],'',true))
                throw new \RuntimeException('Settings already exist or cannot be saved.');
        });
        if(is_wp_error($result)) {wp_cache_delete('alloptions','options'); wp_die(esc_html($result->get_error_message()));}
        delete_option('rewrite_rules');
    }
    private static function atomic(callable $fn) {
        global $wpdb;
        if(self::$offline||self::$writing)return new \WP_Error('index','Language index unavailable. Retry after checking the database.');
        $key='slc_'.md5(DB_NAME.self::table());
        if (1!==(int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,3)',$key))) return new \WP_Error('busy','Language data is busy. Retry shortly.');
        try {
            if (false===$wpdb->query('START TRANSACTION')) throw new \RuntimeException('Transaction not available.');
            self::$cache=[];
            self::$writing=true;
            $fn();
            if(false===$wpdb->query('COMMIT')) throw new \RuntimeException('Commit failed.');
            self::$cache=[];
            return true;
        }catch(\Throwable $e){
            $wpdb->query('ROLLBACK'); self::$cache=[];
            return new \WP_Error('write',$e instanceof \RuntimeException?$e->getMessage():'Could not save this relationship.');
        }finally{
            self::$writing=false;
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key));
        }
    }
    // One indexed self-join primes all siblings for the entire result page.
    public static function prime(string $kind,array $ids):void {
        global $wpdb;
        if(self::$offline)return;
        $missing=[];
        foreach($ids as $raw){
            $id=absint($raw);
            if($id&&!isset(self::$cache[$kind][$id]))$missing[$id]=$id;
        }
        $table=self::table();
        foreach(array_chunk($missing,200) as $part){
            $list=implode(',',$part);
            $rows=$wpdb->get_results($wpdb->prepare("SELECT DISTINCT b.family,b.object_id,b.lang FROM $table a INNER JOIN $table b ON b.kind=a.kind AND b.family=a.family WHERE a.kind=%s AND a.object_id IN ($list)",$kind),ARRAY_A);
            if($wpdb->last_error){
                self::$offline=true;
                do_action('slc_index_error',$kind);
                if(self::$writing)throw new \RuntimeException('Language index unavailable.');
                add_action('admin_notices',static function(){
                    if(current_user_can('manage_options'))echo '<div class="notice notice-error"><p>Language index unavailable. Check your database before editing.</p></div>';
                });
                return;
            }
            foreach($part as $id) self::$cache[$kind][$id]=[];
            $families=[];
            foreach($rows as $row) $families[$row['family']][$row['lang']]=(int)$row['object_id'];
            foreach($families as $key=>$siblings) foreach($siblings as $code=>$id) self::$cache[$kind][$id]=[$code,$key,$siblings];
        }
    }
    public static function lang(string $kind,int $id):string {
        if(!$id)return '';
        self::prime($kind,[$id]);
        return self::$cache[$kind][$id][0]??self::main();
    }
    public static function group(string $kind,int $id):array {
        if(!$id)return [];
        self::prime($kind,[$id]);
        if(self::$offline)return [];
        return self::$cache[$kind][$id][2]??[self::main()=>$id];
    }
    public static function target(string $kind,int $id,string $code):int {
        return (int)(self::group($kind,$id)[$code]??0);
    }
    public static function remove($kind,$id):void {
        global $wpdb;
        $wpdb->delete(self::table(),['kind'=>$kind,'object_id'=>(int)$id]);
        self::$cache=[];
    }
    public static function type(string $kind,int $id):string {
        $obj=$kind==='p'?get_post($id):get_term($id);
        return !$obj||is_wp_error($obj)?'':($kind==='p'?$obj->post_type:$obj->taxonomy);
    }
    public static function permission(string $kind,int $id):bool {
        return $id>0 && current_user_can($kind==='p'?'edit_post':'edit_term',$id);
    }
    public static function assign(string $kind,int $id,string $code,int $other=0,bool $detach=false) {
        global $wpdb;
        if(!in_array($kind,['p','t'],true)||!isset(self::languages(true)[$code])||!self::permission($kind,$id)) return new \WP_Error('invalid','Invalid language or insufficient permissions.');
        if($kind==='p' && !isset(self::languages()[$code]) && in_array(get_post_status($id),['publish','future'],true))
            return new \WP_Error('stage','Keep this edition as a draft until the language goes live.');
        $type=self::type($kind,$id);
        if (!self::supports($kind,$type)) return new \WP_Error('type','Unsupported content type.');
        $ok=self::atomic(static function()use($wpdb,$kind,$id,$code,$other,$detach,$type){
            $left=self::group($kind,$id);
            if(!isset(self::languages(true)[self::lang($kind,$id)]))throw new \RuntimeException('Enable the old language before editing its links.');
            if (count($left)>1 && $code!==self::lang($kind,$id) && !$detach) throw new \RuntimeException('Unlink the item first to change its language.');
            if ($detach && $other) throw new \RuntimeException('Unlink or connect, one action at a time.');
            if($other && ($id===$other || !self::permission($kind,$other)||self::type($kind,$other)!==$type))
                throw new \RuntimeException('Choose an editable item of the same type.');
            $right=$other?self::group($kind,$other):[];
            if($other && $kind==='p' && in_array(get_post_status($other),['auto-draft','trash','inherit'],true)) throw new \RuntimeException('Choose a saved item.');
            if (count($left)===1||$detach) $left=[$code=>$id];
            if (array_diff_assoc(array_intersect_key($left,$right),$right)) throw new \RuntimeException('This group already contains an item in that language.');
            $members=$left+$right;
            foreach(array_unique(array_merge(array_values($members),array_values(self::group($kind,$id)))) as $member){
                if (!self::permission($kind,$member)||self::type($kind,$member)!==$type) throw new \RuntimeException('All members must be editable and of the same type.');
            }
            $family=$detach?null:(self::$cache[$kind][$id][1]??self::$cache[$kind][$other][1]??null);
            $family=$family??bin2hex(random_bytes(16));
            foreach ($members as $lang=>$object_id) {
                $before=self::$cache[$kind][$object_id]??[];
                if(($before[0]??null)===$lang && ($before[1]??null)===$family)continue;
                $saved=$before
                    ?$wpdb->update(self::table(),compact('lang','family'),compact('kind','object_id'))
                    :$wpdb->insert(self::table(),compact('kind','object_id','lang','family'));
                if($saved!==1)throw new \RuntimeException('Could not write link.');
            }
        });
        if($ok===true){
            wp_cache_set_posts_last_changed();
            wp_cache_set_terms_last_changed();
            do_action('slc_relationship_saved',$kind,$id,$code);
        }
        return $ok;
    }
}
