<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

/** Translation queues and diagnostics are evaluated on demand in wp-admin. */
final class Editorial {
    public static function boot(): void {
        add_action('wp_ajax_slc_check_links',[self::class,'checkLinks']);
        add_filter('posts_where',[self::class,'filter'],45,2);
    }

    private static function tr(string $en,string $bn): string {
        return str_starts_with(get_user_locale(),'bn') ? $bn : $en;
    }

    private static function labels(): array {
        return [
            'missing'=>self::tr('Needs translation','অনুবাদ বাকি'),
            'pending'=>self::tr('Not public','প্রকাশের অপেক্ষায়'),
            'live'=>self::tr('Published translation','প্রকাশিত অনুবাদ'),
            'updated'=>self::tr('Source updated later','মূল লেখা পরে বদলেছে'),
            'trash'=>self::tr('Translation in Trash','অনুবাদ ট্র্যাশে'),
        ];
    }

    private static function field(string $name): string {
        return is_string($_GET[$name]??null) ? sanitize_key(wp_unslash($_GET[$name])) : '';
    }

    // Existing bookmarks with slc_gap=en still open the missing-translation filter.
    private static function parameter(string $state,string $code): string {
        return $state==='missing' ? $code : $state.'__'.$code;
    }

    public static function select(): void {
        $current=self::field('slc_gap');
        echo '<select name="slc_gap" aria-label="'.esc_attr(self::tr('Translation status','অনুবাদের অবস্থা')).'">';
        echo '<option value="">'.esc_html(self::tr('All translation groups','সব অনুবাদ')).'</option>';
        foreach (Store::languages(true) as $code=>$lang) {
            echo '<optgroup label="'.esc_attr($lang['name']).'">';
            foreach (self::labels() as $key=>$label) {
                $value=self::parameter($key,$code);
                echo '<option value="'.esc_attr($value).'" '.selected($current,$value,false).'>'.esc_html($label.' · '.$lang['name']).'</option>';
            }
            echo '</optgroup>';
        }
        echo '</select>';
    }

    private static function predicate(string $state,string $source): string {
        $public="dest.post_status='publish' AND dest.post_password=''";
        return match ($state) {
            'live'=>$public,
            'updated'=>"$public AND $source.post_modified_gmt > dest.post_modified_gmt AND dest.post_modified_gmt > '1000-01-01 00:00:00'",
            'trash'=>"dest.post_status='trash'",
            'pending'=>"dest.post_status NOT IN ('trash','auto-draft') AND NOT ($public)",
            default=>"dest.post_status<>'auto-draft'",
        };
    }

    public static function filter($where,\WP_Query $query) {
        global $wpdb,$pagenow;
        if (!is_admin() || $pagenow!=='edit.php' || !$query->is_main_query()) return $where;
        $type=$query->get('post_type') ?: 'post';
        if (!is_string($type) || !Store::supports('p',$type)) return $where;
        $value=self::field('slc_gap');
        [$state,$code]=str_contains($value,'__') ? explode('__',$value,2) : ['missing',$value];
        if (!isset(Store::languages(true)[$code],self::labels()[$state])) return $where;
        $table=Store::table();
        $source=$wpdb->posts;
        $condition=self::predicate($state,$source);
        $match=$wpdb->prepare("EXISTS (SELECT 1 FROM $table a
            JOIN $table b ON b.kind=a.kind AND b.family=a.family
            JOIN $source dest ON dest.ID=b.object_id AND dest.post_type=$source.post_type
            WHERE a.kind='p' AND a.object_id=$source.ID AND b.lang=%s AND ($condition))",$code);
        if ($state==='missing') $match='NOT '.$match;
        // An untranslated, unindexed post is already in the primary language.
        if ($code===Store::main()) {
            $where.=$wpdb->prepare(" AND EXISTS (SELECT 1 FROM $table self_l WHERE self_l.kind='p'
                AND self_l.object_id=$source.ID AND self_l.lang<>%s)",$code);
        } elseif ($state!=='missing') {
            $where.=$wpdb->prepare(" AND NOT EXISTS (SELECT 1 FROM $table self_l WHERE self_l.kind='p'
                AND self_l.object_id=$source.ID AND self_l.lang=%s)",$code);
        }
        if (self::field('slc_public')==='1') $where.=" AND $source.post_password=''";
        return $where.' AND '.$match;
    }

    /** Two grouped queries for all target languages together. No queries per article. */
    public static function report(): array {
        global $wpdb;
        $types=array_intersect(Store::config()['types'],get_post_types(['public'=>true]));
        $targets=Store::languages(true);
        unset($targets[Store::main()]);
        if (!$types || !$targets) return [];
        $table=Store::table();
        $where="src.post_status='publish' AND src.post_password='' AND src.post_type IN (".
            implode(',',array_fill(0,count($types),'%s')).')';
        $base=$wpdb->prepare("SELECT src.post_type, COUNT(*) AS n FROM $wpdb->posts src
            LEFT JOIN $table a ON a.object_id=src.ID AND a.kind='p'
            WHERE $where AND (a.lang IS NULL OR a.lang=%s) GROUP BY src.post_type",
            array_merge(array_values($types),[Store::main()]));
        $totals=$wpdb->get_results($base,ARRAY_A);
        if ($wpdb->last_error) return [];
        $rows=[];
        foreach ($targets as $code=>$lang) {
            foreach ($totals as $total) {
                $rows[$code][$total['post_type']]=['total'=>(int)$total['n'],'missing'=>(int)$total['n'],
                    'pending'=>0,'live'=>0,'updated'=>0,'trash'=>0];
            }
        }
        if (!$rows) return [];
        $counts=[];
        foreach (['pending','live','updated','trash'] as $state) {
            $counts[]='SUM(CASE WHEN '.self::predicate($state,'src')." THEN 1 ELSE 0 END) AS n_$state";
        }
        $sql=$wpdb->prepare('SELECT src.post_type,b.lang,'.implode(',',$counts)."
            FROM $table a JOIN $table b ON b.kind=a.kind AND b.family=a.family AND a.lang<>b.lang
            JOIN $wpdb->posts src ON src.ID=a.object_id
            JOIN $wpdb->posts dest ON dest.ID=b.object_id AND dest.post_type=src.post_type
            WHERE $where AND a.kind='p' AND a.lang=%s GROUP BY src.post_type,b.lang",
            array_merge(array_values($types),[Store::main()]));
        $data=$wpdb->get_results($sql,ARRAY_A);
        if ($wpdb->last_error) return [];
        foreach ($data as $row) {
            if (!isset($rows[$row['lang']][$row['post_type']])) continue;
            $values=&$rows[$row['lang']][$row['post_type']];
            foreach (['pending','live','updated','trash'] as $key) $values[$key]=(int)$row['n_'.$key];
            $values['missing']=$values['total']-$values['live']-$values['pending']-$values['trash'];
            unset($values);
        }
        return $rows;
    }

    public static function panel(): void {
        $report=self::report();
        if (!$report) return;
        $languages=Store::languages(true);
        $base=Store::main();
        echo '<section class="slc-panel slc-report"><h2>'.esc_html(self::tr('Translation progress','অনুবাদের অগ্রগতি')).'</h2>';
        echo '<p>'.esc_html(self::tr('Source language','মূল ভাষা').' · '.$languages[$base]['name'].' · '.self::tr('Public articles only. Select a count to view the list.','শুধু প্রকাশ্য লেখা। তালিকা খুলতে সংখ্যায় ক্লিক করুন।')).'</p>';
        foreach ($report as $code=>$types) {
            echo '<h3><bdi>'.esc_html($languages[$code]['name']).'</bdi></h3>';
            foreach ($types as $type=>$row) {
                $obj=get_post_type_object($type);
                if (!$obj || !current_user_can($obj->cap->edit_posts)) continue;
                $pct=(int)round(100*$row['live']/max(1,$row['total']));
                echo '<div class="slc-track"><div><strong>'.esc_html($obj->label).'</strong> · '.(int)$row['live'].' / '.(int)$row['total'].' · '.$pct.'%';
                echo '<progress aria-label="'.esc_attr($obj->label).'" max="'.(int)$row['total'].'" value="'.(int)$row['live'].'"></progress></div>';
                foreach (self::labels() as $key=>$label) {
                    if ($key==='trash'&&!$row[$key]) continue;
                    $url=add_query_arg(['post_type'=>$type,'post_status'=>'publish','slc_filter'=>$base,
                        'slc_gap'=>self::parameter($key,$code),'slc_public'=>'1'],admin_url('edit.php'));
                    echo '<a href="'.esc_url($url).'"><b>'.(int)$row[$key].'</b>'.esc_html($label).'</a>';
                }
                echo '</div>';
            }
        }
        echo '<p>'.esc_html(self::tr('The update indicator compares edit dates. Formatting changes can also trigger it.',
            'মূল লেখা পরে বদলেছে কি না, তা সম্পাদনার তারিখ দিয়ে দেখা হয়। শুধু ফরম্যাট বদলালেও সংকেত আসতে পারে।')).'</p></section>';
    }

    public static function button(int $id): void {
        if (!Store::permission('p',$id)) return;
        echo '<div class="slc-inspect"><button type="button" class="button slc-audit" data-nonce="'.
            esc_attr(wp_create_nonce('slc_check_'.$id)).'">'.esc_html(self::tr('Check saved links','সংরক্ষিত লিংক যাচাই')).'</button>';
        echo '<div class="slc-audit-output" role="status" aria-live="polite"></div></div>';
    }

    public static function checkLinks(): void {
        $id=isset($_POST['source']) && is_scalar($_POST['source']) ? absint($_POST['source']) : 0;
        check_ajax_referer('slc_check_'.$id);
        if (!$id || !Store::permission('p',$id) || !Store::supports('p',get_post_type($id)?:'')) wp_send_json_error([],403);
        $post=get_post($id);
        $code=Store::lang('p',$id);
        if (!$post || !isset(Store::languages()[$code])) wp_send_json_error([],400);
        $report=Links::inspect($post);
        $labels=['check'=>self::tr('Verify manually','নিজে যাচাই করুন'),
            'unavailable'=>self::tr('No published translation','প্রকাশিত অনুবাদ নেই')];
        $summary=[
            self::tr('Local links checked','যাচাই করা অভ্যন্তরীণ লিংক').' · '.$report['total'],
            self::tr('Language or ID matches','ভাষা বা আইডি মিলেছে').' · '.$report['mapped'],
            $labels['unavailable'].' · '.$report['unavailable'],
            $labels['check'].' · '.$report['check'],
        ];
        if (empty(Store::config()['links'])) $summary[]=self::tr('Automatic links disabled.','স্বয়ংক্রিয় লিংক বন্ধ আছে।');
        if ($report['limited']) $summary[]=self::tr('First 500 links only.','প্রথম ৫০০টি লিংক দেখা হয়েছে।');
        $summary[]=self::tr('Checks saved paths only. A custom route may be valid.','শুধু সংরক্ষিত ঠিকানা মেলানো হয়। বিশেষ রুটও সচল থাকতে পারে।');
        if ($report['check']+$report['unavailable']>25) $summary[]=self::tr('Showing the first 25.','প্রথম ২৫টি দেখানো হচ্ছে।');
        $notes=[];
        foreach ($report['items'] as $item) $notes[]=$labels[$item['reason']].' · '.$item['path'];
        wp_send_json_success(['summary'=>$summary,'items'=>$notes]);
    }
}
