<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

/** One source and one new English draft. Uploaded objects never become wp_insert_post arguments. */
final class Translation {
    const FORMAT = 'shongshoy.translation';
    const MAX_BYTES = 8388608;
    const BATCH = '_slc_import_batch';
    const STAMP = '_slc_import_stamp';

    public static function check(bool $ok, string $reason): void {
        if (!$ok) throw new \RuntimeException($reason);
    }

    public static function types(): array {
        $items=[];
        foreach (Store::config()['types'] ?? [] as $type) {
            $o=get_post_type_object($type);
            if ($o && $o->public && $o->show_ui && !in_array($type,['attachment','revision','nav_menu_item'],true)
                && current_user_can($o->cap->edit_posts)) $items[$type]=$o->label;
        }
        return $items;
    }

    private static function source(mixed $raw): \WP_Post {
        self::check((is_string($raw)||is_int($raw)) && preg_match('/^[1-9][0-9]{0,17}$/D',(string)$raw),'Invalid source_id.');
        $p=get_post((int)$raw);
        self::check($p && $p->post_status==='publish' && $p->post_password==='' &&
            isset(self::types()[$p->post_type]) && current_user_can('edit_post',$p->ID),
            'Source missing, protected, not published, unsupported or not editable.');
        self::check(isset(Store::languages(true)['bn'],Store::languages(true)['en']),'Enable বাংলা and English first. English may be Preparing.');
        self::check(Store::target('p',$p->ID,'bn')===$p->ID,'Source is not Bengali or the language index is unavailable.');
        return $p;
    }

    private static function fingerprint(\WP_Post $p): string {
        $s=implode("\0",[$p->ID,$p->post_type,$p->post_name,$p->post_title,$p->post_content,$p->post_excerpt]);
        return hash('sha256',str_replace(["\r\n","\r"],"\n",$s));
    }

    public static function export(mixed $id): array {
        $p=self::source($id);
        self::check(!Store::target('p',$p->ID,'en'),'Already linked. Refresh the list.');
        $flags=[];
        if ($p->ID===36333 && str_contains($p->post_content,"<!-- /wp:paragraph -->\n<!-- /wp:paragraph -->"))
            $flags[]='Source has a duplicate closing paragraph marker. Omit only the duplicate in translation.post_content.';
        return ['source_id'=>(string)$p->ID,'review_flags'=>$flags,'source_slug'=>$p->post_name,'post_type'=>$p->post_type,
            'source_sha256'=>self::fingerprint($p),'source_modified'=>$p->post_modified,
            'source'=>['post_title'=>$p->post_title,'post_content'=>$p->post_content,'post_excerpt'=>$p->post_excerpt],
            'translation'=>['post_title'=>'','post_content'=>'','post_excerpt'=>'','post_slug'=>'']];
    }

    /** Compare Gutenberg boundaries, block JSON and markup. Only reader-facing attributes may vary. */
    private static function structure(string $s): array {
        $stack=[];$tokens=[];$count=0;
        $matches=preg_match_all('~<!--.*?-->|</?[a-zA-Z][\w:-]*(?:\s+(?:"[^"]*"|\'[^\']*\'|[^\'"><])*)?\s*/?>~s',$s,$parts);
        self::check($matches!==false,'Unable to read the HTML.');
        foreach ($parts[0] as $tag) {
            if (str_starts_with($tag,'<!--')) {
                if (preg_match('~^<!--\s*(/?)wp:([\w/-]+)\s*(.*?)\s*(/?)-->$~s',$tag,$m)) {
                    if ($m[3]!=='') {
                        $attrs=json_decode($m[3],false,128);
                        self::check(is_object($attrs),'Invalid Gutenberg block attributes.');
                    }
                    if ($m[1]) self::check(array_pop($stack)===$m[2],'Unbalanced Gutenberg block: '.$m[2]);
                    else { ++$count; if (!$m[4]) $stack[]=$m[2]; }
                }
                $tokens[]=$tag;
            } else {
                // Consume quoted attributes in full so strings inside other values cannot mask URLs or IDs.
                $masked=preg_replace_callback('~(\s+)([\w:.-]+)(\s*=\s*)("[^"]*"|\'[^\']*\')~s',
                    static fn($v)=>in_array(strtolower($v[2]),['alt','aria-label','title'],true)
                        ?$v[1].$v[2].$v[3].'""':$v[0],$tag);
                self::check(is_string($masked),'Invalid attributes.');
                $tokens[]=$masked;
            }
        }
        self::check(!$stack,'Unclosed Gutenberg block.');
        preg_match_all('~<(script|style|pre|code)\b[^>]*>.*?</\1\s*>~is',$s,$fixed);
        preg_match_all('~\[(?:/?)[a-zA-Z][\w-]*(?:\s+[a-zA-Z_][\w-]*\s*=[^\]]*)?\s*/?\]~',$s,$shortcodes);
        return [$tokens,$count,$fixed[0],$shortcodes[0],substr_count($s,'(('),substr_count($s,'))')];
    }

    private static function terms(\WP_Post $p,array &$warnings): array {
        $set=[];
        foreach (array_intersect(Store::config()['tax'],get_object_taxonomies($p)) as $tax) {
            $ids=wp_get_object_terms($p->ID,$tax,['fields'=>'ids','lang'=>'']);
            self::check(!is_wp_error($ids),'Could not read '.$tax);
            if (!$ids && $tax!=='category') continue;
            self::check(current_user_can(get_taxonomy($tax)->cap->assign_terms),'Cannot assign '.$tax);
            $set[$tax]=[];
            Store::prime('t',$ids);
            foreach ($ids as $term) {
                $en=Store::target('t',(int)$term,'en');
                if ($en && Store::type('t',$en)===$tax) $set[$tax][]=$en;
                else $warnings[]="No English mapping for $tax #$term.";
            }
            if ($tax==='category' && !$set[$tax]) {
                $fallback=Store::target('t',(int)get_option('default_category'),'en');
                if ($fallback && Store::type('t',$fallback)===$tax) $set[$tax][]=$fallback;
            }
            sort($set[$tax],SORT_NUMERIC);
        }
        return $set;
    }

    private static function plan(array $r): array {
        $p=self::source($r['source_id']??null);
        $id=$p->ID;
        $existing=Store::target('p',$id,'en');
        if ($existing) {
            $can=current_user_can('edit_post',$existing);
            return ['state'=>'skip','message'=>$can?'Already linked to #'.$existing.' ('.(get_post_status($existing)?:'check link').').':'Translation already linked.',
                'source'=>$p->post_title,'edit'=>$can?(string)get_edit_post_link($existing,'raw'):''];
        }
        self::check(current_user_can('unfiltered_html'),'Import requires unfiltered_html to preserve the original markup.');
        $caps=get_post_type_object($p->post_type)->cap;
        self::check(current_user_can($caps->create_posts) &&
            ((int)$p->post_author===get_current_user_id() || current_user_can($caps->edit_others_posts)),'Cannot create a draft for this author.');
        foreach (Store::group('p',$id) as $member) self::check(Store::permission('p',$member),'A member of this translation group is not editable.');
        $v1=array_key_exists('translation',$r);
        $tr=$v1?$r['translation']:$r;
        self::check(is_array($tr) && ($r['target_language']??'en')==='en' && ($r['source_language']??'bn')==='bn','Expected a Bengali → English translation.');
        self::check(!isset($r['post_type']) || $r['post_type']===$p->post_type,'Post type mismatch.');
        self::check(!isset($r['source_slug']) || $r['source_slug']===$p->post_name,'Source slug changed or wrong site.');
        $hash=self::fingerprint($p);
        $warnings=[];
        if ($v1 || array_key_exists('source_sha256',$r)) {
            self::check(($r['source_sha256']??'')===$hash,'Source changed or fingerprint missing. Export this post again.');
        } else $warnings[]='No source hash. Verify the source title and ID.';
        foreach (['post_title','post_content','post_excerpt','post_slug'] as $field)
            self::check(!isset($tr[$field]) || (is_string($tr[$field]) && !str_contains($tr[$field],"\0")),'Invalid '.$field);
        $title=trim($tr['post_title']??'');
        $content=$tr['post_content']??'';
        $excerpt=$tr['post_excerpt']??'';
        self::check($title!=='' && trim($content)!=='' && strlen($content)<=self::MAX_BYTES,'Missing translation or content exceeds 8 MiB.');
        self::check(preg_match('/[a-z]/i',$title) && !preg_match('/[\x{0980}-\x{09ff}]/u',$title) &&
            wp_strip_all_tags($title)===$title,'Use a plain English title.');
        self::check(trim($content)!==trim($p->post_content),'Translation is identical to the Bengali source.');
        self::check((trim($p->post_excerpt)==='')===(trim($excerpt)===''),'Match the source excerpt. Translate it only when present.');
        self::check(!preg_match('~<(?:script|iframe|object|embed)\b|\son[a-z]+\s*=|javascript\s*:~i',$excerpt),'Active content in the excerpt.');
        $original=$p->post_content;
        $double="<!-- /wp:paragraph -->\n<!-- /wp:paragraph -->";
        if ($id===36333 && str_contains($original,$double)) {
            $original=str_replace($double,'<!-- /wp:paragraph -->',$original);
            $warnings[]='The source has a duplicate paragraph closing marker. Supply the repaired translation.';
        }
        $shape=self::structure($original);
        self::check($shape===self::structure($content),'Markup, Gutenberg blocks, shortcodes, code or reference markers differ from the source.');
        if (stripos($content,'<script')!==false) $warnings[]='Contains original JavaScript. Review before publishing.';
        $text=wp_strip_all_tags($content);
        if (preg_match('/[\x{0980}-\x{09ff}]{3}/u',$text.' '.$excerpt)) $warnings[]='Bengali text remains. Check the translation.';
        if (strlen($text)<strlen(wp_strip_all_tags($original))*0.16) $warnings[]='Translation appears unusually short.';
        $base=trim($tr['post_slug']??'')?:$title;
        $slug=trim(substr(trim(preg_replace('/[^a-z0-9]+/','-',strtolower(remove_accents($base))),'-'),0,145),'-');
        if (!$slug || is_numeric($slug)) $slug='article-'.$id.'-en';
        $parent=$p->post_parent?Store::target('p',(int)$p->post_parent,'en'):0;
        if ($parent && (!current_user_can('read_post',$parent) || get_post_type($parent)!==$p->post_type ||
            in_array(get_post_status($parent),['auto-draft','trash'],true))) $parent=0;
        if ($p->post_parent && !$parent) $warnings[]='No English parent. Check hierarchy.';
        $slug=wp_unique_post_slug($slug,0,'publish',$p->post_type,$parent);
        $terms=self::terms($p,$warnings);
        $image=(int)get_post_thumbnail_id($p);
        $post=['post_type'=>$p->post_type,'post_status'=>'draft','post_author'=>(int)$p->post_author,
            'post_parent'=>$parent,'post_title'=>$title,'post_content'=>$content,'post_excerpt'=>$excerpt,
            'post_name'=>$slug,'menu_order'=>(int)$p->menu_order];
        // Re-evaluate the exact editor payload and current source on commit. The slug suffix may advance.
        $token=wp_hash(serialize([get_current_user_id(),get_current_blog_id(),$r,$hash,$image,$p->post_author,$p->menu_order]));
        return ['state'=>'ready','source'=>$p->post_title,'slug'=>$slug,'message'=>implode(' ',$warnings),
            'blocks'=>$shape[1],'token'=>$token,'type'=>$p->post_type,'terms'=>$terms,'image'=>$image,'post'=>$post];
    }

    public static function preview(array $r): array {
        $plan=self::plan($r);
        unset($plan['post']);
        return $plan;
    }


    /** Serialise imports and undo across browser tabs on this blog. Store keeps its own link lock. */
    public static function locked(callable $fn): mixed {
        global $wpdb;
        $key='slc_x_'.md5(DB_NAME.Store::table());
        self::check((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,3)',$key))===1,'Import busy. Retry.');
        try { Store::refresh(); return $fn(); }
        finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key)); }
    }

    private static function signature(int $id,int $source,string $batch): string {
        $p=get_post($id);
        self::check($p!==null,'Missing draft.');
        $terms=wp_get_object_terms($id,get_object_taxonomies($p),['fields'=>'tt_ids','lang'=>'']);
        self::check(!is_wp_error($terms),'Cannot verify categories.');
        sort($terms,SORT_NUMERIC);
        $meta=get_post_meta($id);
        unset($meta[self::STAMP],$meta['_edit_lock']);
        ksort($meta);
        return wp_hash(serialize([get_current_blog_id(),$id,$source,$batch,$p->to_array(),$terms,$meta]));
    }

    public static function create(array $r,string $token,string $batch): array {
        self::check(wp_is_uuid($batch,4),'Invalid batch.');
        $plan=self::plan($r);
        if ($plan['state']!=='ready') return $plan;
        self::check(hash_equals($plan['token'],$token),'Preview expired or changed. Check the file again.');
        $source=(int)$r['source_id'];
        $fields=$plan['post'];
        // Preserve draft-only semantics even on sites that change default statuses.
        $draftOnly=static function($data,$args)use($fields){
            if (empty($args['ID']) && ($data['post_type']??'')===$fields['post_type']) $data['post_status']='draft';
            return $data;
        };
        add_filter('wp_insert_post_data',$draftOnly,PHP_INT_MAX,2);
        try { $id=wp_insert_post(wp_slash($fields),true); }
        finally { remove_filter('wp_insert_post_data',$draftOnly,PHP_INT_MAX); }
        self::check(!is_wp_error($id) && $id>0,is_wp_error($id)?$id->get_error_message():'Cannot create draft.');
        try {
            $saved=get_post($id);
            foreach (['post_title','post_content','post_excerpt','post_type','post_name','post_status','post_author','post_parent'] as $name)
                self::check($saved && (string)$saved->$name===(string)$fields[$name],'WordPress changed '.$name.'. Check site filters.');
            foreach ($plan['terms'] as $tax=>$ids) {
                $done=wp_set_object_terms($id,$ids,$tax,false);
                self::check(!is_wp_error($done) && count($done)===count($ids),'Term mapping failed for '.$tax);
            }
            if ($plan['image']) {
                update_post_meta($id,'_thumbnail_id',$plan['image']);
                self::check((int)get_post_thumbnail_id($id)===$plan['image'],'Cannot assign featured image.');
            }
            self::check((bool)add_post_meta($id,self::BATCH,$batch,true),'Cannot save batch.');
            $linked=Store::assign('p',$id,'en',$source);
            self::check($linked===true,is_wp_error($linked)?$linked->get_error_message():'Cannot link draft.');
            self::check(Store::target('p',$id,'bn')===$source && Store::target('p',$source,'en')===$id,'Failed to verify draft link.');
            $stamp=['source'=>$source,'by'=>get_current_user_id(),'created'=>time(),'signature'=>self::signature($id,$source,$batch)];
            self::check((bool)add_post_meta($id,self::STAMP,$stamp,true),'Cannot save draft receipt.');
        } catch (\Throwable $e) {
            // Only compensate the just-inserted draft, never an existing translation.
            if (get_post_status($id)!=='draft' || !wp_delete_post($id,true))
                throw new \RuntimeException('Creation interrupted. Review post #'.$id.' before retrying.');
            throw $e;
        }
        return ['state'=>'created','id'=>$id,'slug'=>$fields['post_name'],'source'=>$plan['source'],
            'message'=>$plan['message'],'edit'=>(string)get_edit_post_link($id,'raw')];
    }

    public static function undo(int $id,string $batch): array {
        self::check(defined('EMPTY_TRASH_DAYS') && EMPTY_TRASH_DAYS>0,'Trash is disabled. No changes made.');
        self::check($id>0 && wp_is_uuid($batch,4) && current_user_can('delete_post',$id) && current_user_can('edit_post',$id)
            && get_post_status($id)==='draft' && get_post_meta($id,self::BATCH,true)===$batch,'Only editable imported drafts from this batch qualify.');
        $stamp=get_post_meta($id,self::STAMP,true);
        $src=(int)($stamp['source']??0);
        self::check($src && current_user_can('edit_post',$src) && Store::target('p',$id,'bn')===$src
            && Store::target('p',$src,'en')===$id && hash_equals(self::signature($id,$src,$batch),(string)($stamp['signature']??'')),
            'Draft changed or reassigned. Kept for review.');
        self::check(!wp_check_post_lock($id),'Draft is open in another session.');
        self::check((bool)wp_trash_post($id) && get_post_status($id)==='trash','WordPress did not move this draft to Trash.');
        Store::remove('p',$id);
        self::check(Store::target('p',$src,'en')!==$id,'Moved to Trash. Check the remaining link.');
        return ['state'=>'trashed','id'=>$id];
    }
}

