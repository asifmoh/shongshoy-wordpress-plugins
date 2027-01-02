<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

/** A previewable, repeatable import. Only curated terms, no arbitrary edits or post writes. */
final class Subjects {
    public static function plan(string $code,bool $kb=false):array {
        if (!current_user_can('manage_options') || !in_array($code,['ar','de'],true)
            || !isset(Store::languages(true)[$code]) || Store::main()!=='bn') return [];
        $out=[];
        $i=$code==='ar'?2:3;
        if ($kb && (!class_exists('Shongshoy_KB') || !defined('SHONGSHOY_KB_VERSION') || version_compare(SHONGSHOY_KB_VERSION,'2.0.8','<'))) return [];
        $catalog=$kb ? require __DIR__.'/kb-subjects.php' : require __DIR__.'/subjects-data.php';
        foreach ($catalog as $tax=>$rows) {
            if (!Store::supports('t',$tax) || !current_user_can(get_taxonomy($tax)->cap->manage_terms)) return [];
            foreach ($rows as $position=>$row) {
                $source=get_term_by('slug',sanitize_title($row[0]),$tax);
                $id=$source?(int)$source->term_id:0;
                $slug=$row[1].($kb?'-':'_').$code;
                $name=$row[$i];
                $description=$row[$i+2]??'';
                $target=Store::target('t',$id,$code);
                $status='New';
                if (!$id || Store::lang('t',$id)!=='bn' || !Store::permission('t',$id)) $status='Check source';
                elseif ($kb && ($source->parent || count($row)!==6 || !$description)) $status='Check topic';
                elseif ($target) $status=Store::type('t',$target)===$tax && Store::target('t',$target,'bn')===$id?'Linked':'Check link';
                elseif ($kb && get_term_by('name',$name,$tax)) $status='Name in use';
                elseif (get_term_by('slug',$slug,$tax)) $status='Slug in use';
                elseif (array_filter(Store::group('t',$id),static fn($member)=>!Store::permission('t',$member))) $status='Check permissions';
                $label=$source?$source->name:$row[0];
                $out[]=compact('tax','id','slug','name','description','target','status','label','position');
            }
        }
        return $out;
    }

    public static function create(string $code,string $digest,bool $kb=false):string {
        $rows=self::plan($code,$kb);
        if (!$rows || !hash_equals(self::digest($rows),$digest) || array_diff(array_column($rows,'status'),['Linked','New'])) {
            return 'Check the current preview before importing.';
        }
        $count=0;
        foreach ($rows as $row) {
            if ($row['status']!=='New') continue;
            $result=wp_insert_term(wp_slash($row['name']),$row['tax'],[
                'slug'=>$row['slug'],'description'=>wp_slash($row['description']),
            ]);
            if (is_wp_error($result)) return $row['slug'].' · '.$result->get_error_message();
            $id=(int)$result['term_id'];
            $term=get_term($id,$row['tax']);
            if (!$term || is_wp_error($term) || $term->slug!==$row['slug'] || $term->count || count(Store::group('t',$id))!==1)
                return 'Review term #'.$id.' before linking.';
            $ok=Store::assign('t',$id,$code,$row['id']);
            if (is_wp_error($ok)) return 'Review term #'.$id.' · '.$ok->get_error_message();
            if (Store::target('t',$row['id'],$code)!==$id) return 'Could not verify #'.$id;
            if ($kb) {
                $rank=1+(int)$row['position'];
                update_term_meta($id,'basepress_position',$rank);
                if ((int)get_term_meta($id,'basepress_position',true)!==$rank) return 'Review position for #'.$id;
            }
            $count++;
        }
        if ($kb) {
            $check=self::plan($code,true);
            if (count($check)!==count($rows) || array_diff(array_column($check,'status'),['Linked'])) return 'Check the category links.';
            $editions=(array)get_option('slc_kb_editions',[]);
            if (empty($editions[$code])) {
                $editions[$code]=1;
                update_option('slc_kb_editions',$editions,false);
                update_option('ss_kb_needs_rewrite_flush',1,false);
                \Shongshoy_KB::instance()->invalidate_kb_cache();
            }
        }
        return 'Created and verified: '.$count;
    }

    public static function digest(array $rows):string {
        return wp_hash(serialize($rows));
    }

    public static function screen():void {
        if (!current_user_can('manage_options')) wp_die('Access denied.');
        echo '<div class="wrap"><h1>Edition subjects</h1><p>Prepare Arabic and German in Languages first. Existing translations are preserved.</p>';
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            check_admin_referer('slc_subjects');
            $message=self::create(sanitize_key($_POST['edition']??''),sanitize_text_field(wp_unslash($_POST['digest']??'')),!empty($_POST['kb_topics']));
            echo '<p role="status">'.esc_html($message).'</p>';
        }
        foreach ([true,false] as $kb) {
          echo '<h2>'.($kb?'Knowledge Base categories':'Article categories and tags').'</h2>';
          foreach (['ar','de'] as $code) {
            $rows=self::plan($code,$kb);
            if (!$rows) continue;
            $states=array_column($rows,'status');
            $linked=count(array_filter($states,static fn($s)=>$s==='Linked'));
            echo '<h2>'.esc_html(Store::languages(true)[$code]['name']).' · '.$linked.' / '.count($rows).' linked</h2>';
            echo '<details><summary>Review translations</summary><table class="widefat striped"><thead><tr><th>Type</th><th>Source</th><th>Translation</th><th>Slug</th><th>Status</th></tr></thead><tbody>';
            foreach ($rows as $row) {
                echo '<tr>';
                foreach (['tax','label','name','slug','status'] as $key) echo '<td><bdi>'.esc_html($row[$key]).'</bdi></td>';
                echo '</tr>';
            }
            echo '</tbody></table></details>';
            if ((in_array('New',$states,true) || ($kb&&!has_kb_edition($code))) && !array_diff($states,['Linked','New'])) {
                echo '<form method="post">';
                wp_nonce_field('slc_subjects');
                echo '<input type="hidden" name="edition" value="'.esc_attr($code).'"><input type="hidden" name="digest" value="'.esc_attr(self::digest($rows)).'">';
                if ($kb) echo '<input type="hidden" name="kb_topics" value="1">';
                submit_button(($kb?'Enable Knowledge Base · ':'Create missing translations · ').strtoupper($code));
                echo '</form>';
            }
          }
        }
        echo '</div>';
    }
}
