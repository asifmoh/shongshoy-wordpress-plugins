<?php
/** Site migration and integration only. Never included in the standalone distribution. */
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;
add_filter('slc_conflict',static function($conflict){
    return $conflict || defined('POLYLANG_VERSION')
        || in_array('polylang/polylang.php',(array)get_option('active_plugins'),true)
        || isset(get_site_option('active_sitewide_plugins',[])['polylang/polylang.php']);
});
add_filter('slc_require_source','__return_true');
add_filter('slc_initial_data',static function($data){
    global $wpdb;
    $fail=static fn($msg)=>new \WP_Error('slc_import',$msg.' Source data was left intact.');
    $settings=(array)get_option('polylang',[]);
    $identity=(array)get_option('shongshoy_polylang_site_identity',[]);
    $config=$data['config'];
    $config['types'][]='knowledgebase';
    $config['tax'][]='knowledgebase_cat';
    foreach(['post_types'=>'types','taxonomies'=>'tax'] as $name=>$key){
        foreach((array)($settings[$name]??[]) as $item=>$value){
            $type=is_string($value)?$value:($value?$item:'');
            if(is_string($type)&&preg_match('/^[a-z_0-9-]+$/D',$type))$config[$key][]=$type;
        }
        $config[$key]=array_values(array_unique($config[$key]));
    }
    $records=$wpdb->get_results("SELECT t.term_id,t.name,t.slug,tt.taxonomy,tt.description,tt.term_taxonomy_id,r.object_id
        FROM $wpdb->term_taxonomy tt INNER JOIN $wpdb->terms t ON tt.term_id=t.term_id
        LEFT JOIN $wpdb->term_relationships r ON r.term_taxonomy_id=tt.term_taxonomy_id
        WHERE tt.taxonomy IN ('language','term_language','post_translations','term_translations')",ARRAY_A);
    if($wpdb->last_error||!$records)return $fail('Language source unavailable.');
    $read=static function($description){
        if(!is_serialized($description))return [];
        $array=@unserialize($description,['allowed_classes'=>false,'max_depth'=>5]);
        return is_array($array)?$array:[];
    };
    $langs=$assigned=$groups=$descriptions=$labels=[];
    foreach($records as $record){
        $taxonomy=$record['taxonomy'];
        $id=(int)$record['object_id'];
        $group=(int)$record['term_taxonomy_id'];
        $slug=$record['slug'];
        $kind=in_array($taxonomy,['language','post_translations'],true)?'p':'t';
        if($taxonomy==='language'&&!isset($langs[$slug])){
            if(!preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/D',$slug))return $fail('Unsupported language code.');
            $meta=$read($record['description']);
            $lang=Store::edition($slug);
            $lang['state']='live';
            $lang['name']=sanitize_text_field($record['name']);
            if(!empty($meta['locale'])&&preg_match('/^[a-zA-Z0-9_@-]{2,32}$/D',$meta['locale']))$lang['locale']=$meta['locale'];
            $lang['rtl']=!empty($meta['rtl']);
            if(!empty($meta['flag_code']))$lang['flag']=sanitize_key($meta['flag_code']);
            $values=(array)($identity[$slug]??[]);
            foreach(['title','tagline','description'] as $key)$lang[$key]=sanitize_text_field($values[$key]??'');
            foreach(['logo_id','retina_logo_id','logo_width_desktop','logo_width_tablet','logo_width_mobile'] as $key)$lang[$key]=absint($values[$key]??0);
            if(!$lang['logo_id'])$lang['logo_id']=absint($values['header_image_id']??0);
            foreach($settings['nav_menus'][get_stylesheet()]??[] as $location=>$menu)
                if(!empty($menu[$slug]))$lang['menus'][sanitize_key($location)]=absint($menu[$slug]);
            $langs[$slug]=$lang;
            $strings=get_term_meta((int)$record['term_id'],'_pll_strings_translations',true);
            if(is_array($strings))foreach($strings as $pair){
                if(is_string($pair[0]??null)&&is_string($pair[1]??null)&&$pair[1]!==''&&$pair[0]!==$pair[1])
                    $labels[$slug][$pair[0]]=wp_strip_all_tags($pair[1]);
            }
        }
        if(!$id)continue;
        if(in_array($taxonomy,['language','term_language'],true)){
            $code=$kind==='p'?$slug:preg_replace('/^pll_/','',$slug);
            if(isset($assigned[$kind][$id])&&$assigned[$kind][$id]!==$code)return $fail("Two languages for $kind #$id.");
            $assigned[$kind][$id]=$code;
        }else{
            if(isset($groups[$kind][$id]) && $groups[$kind][$id]!==$group)return $fail("Two groups for $kind #$id.");
            $groups[$kind][$id]=$group;
            $descriptions[$kind][$group]??=$read($record['description']);
        }
    }
    $main=$settings['default_lang']??'bn';
    if(!isset($langs[$main])||!isset($langs['bn'],$langs['en']))return $fail('Expected both Bengali and English and a valid default.');
    $config['languages']=[$main=>$langs[$main]]+$langs+$config['languages'];
    $config['default']=$main;
    $config['switch']='home';
    $rows=$seen=$skipped=[];
    foreach(['p','t'] as $kind){
        $types=$kind==='p'?$config['types']:$config['tax'];
        $ids=array_keys(($assigned[$kind]??[])+($groups[$kind]??[]));
        $existing=[];
        foreach(array_chunk($ids,500) as $chunk){
            $in=implode(',',array_map('absint',$chunk));
            $sql=$kind==='p'?"SELECT ID AS oid,post_type AS subtype FROM $wpdb->posts WHERE ID IN ($in)":
                "SELECT term_id AS oid,taxonomy AS subtype FROM $wpdb->term_taxonomy WHERE term_id IN ($in)";
            foreach($wpdb->get_results($sql,ARRAY_A) as $item)$existing[(int)$item['oid']]=$item['subtype'];
            if($wpdb->last_error)return $fail('Could not verify original objects.');
        }
        foreach($ids as $id){
            $type=$existing[$id]??'';
            if(!in_array($type,$types,true)){
                $key=$type?:'orphan';
                $skipped[$key]=($skipped[$key]??0)+1;
                continue;
            }
            $code=$assigned[$kind][$id]??'';
            if(!isset($langs[$code]))return $fail("Unknown language for $kind #$id.");
            $group=$groups[$kind][$id]??0;
            if($group){
                $pairs=$descriptions[$kind][$group];
                if($pairs && (int)($pairs[$code]??0)!==$id)return $fail("Inconsistent relationship at $kind #$id.");
                foreach($pairs as $otherCode=>$otherId){
                    if(!isset($langs[$otherCode])||!is_numeric($otherId)||!isset($existing[(int)$otherId]))continue;
                    if(($groups[$kind][$otherId]??0)!==$group || $existing[$otherId]!==$type || ($assigned[$kind][$otherId]??'')!==$otherCode)
                        return $fail("Incomplete translation group #$group.");
                }
            }
            $family=md5($kind.'-'.($group?"family-$group":"single-$id"));
            if(isset($seen[$family][$code]))return $fail("Two members in $code in group #$group.");
            $seen[$family][$code]=true;
            $rows[]=[$kind,$id,$code,$family];
        }
    }
    if(!array_filter($rows,static fn($r)=>$r[0]==='p'&&$r[2]==='en')||!array_filter($rows,static fn($r)=>$r[0]==='p'&&$r[2]==='bn'))
        return $fail('No bilingual post assignments detected.');
    $config['source_skipped']=$skipped;
    return compact('config','rows','labels');
});
add_action('slc_ready',static function(){
    require_once __DIR__.'/editions.php';
    if(!function_exists('pll_current_language')&&!in_array($_REQUEST['action']??'',['activate','activate-selected'],true))
        require_once __DIR__.'/functions.php';
});
add_filter('slc_destination',static fn($url,$code)=>apply_filters('pll_translation_url',$url,$code),10,2);
add_filter('slc_native_route',static function($keep,$path){
    $first=explode('/',$path)[0];
    if($first==='islam'&&class_exists('Shongshoy_Islam'))return true;
    if(!class_exists('Shongshoy_KB'))return $keep;
    $options=(array)get_option('ss_kb_settings',[]);
    return $keep||($first===($options['base_slug']??'kb') && ($options['language_routes']??1));
},10,2);
// Introductory sites can open the knowledge base independently of their post archives.
function has_kb_edition(string $code):bool {
    return in_array($code,['ar','de'],true) && defined('SHONGSHOY_KB_VERSION')
        && version_compare(SHONGSHOY_KB_VERSION,'2.0.8','>=')
        && !empty(get_option('slc_kb_editions',[])[$code]);
}
add_filter('option_ss_kb_settings',static function($value){
    if(is_array($value)&&get_option('slc_ready')&&!is_admin()){
        $languages=array_filter(Store::languages(),static fn($l,$code)=>empty($l['intro_home'])||has_kb_edition($code),ARRAY_FILTER_USE_BOTH);
        $value['languages']=implode(',',array_diff(array_keys($languages),[Store::main()]));
    }
    return $value;
});

add_filter('slc_virtual_link',static function($url,$path,$language){
    if(!class_exists('Shongshoy_KB'))return $url;
    $kb=(array)get_option('ss_kb_settings',[]);
    if(!($kb['language_routes']??1)||$path!==($kb['base_slug']??'kb'))return $url;
    return Routes::home($language).user_trailingslashit($path);
},10,3);

// Classic numeric permalinks still occur inside articles. Only the site edition
// recognizes this pattern. The resolver also checks type and public visibility.
add_filter('slc_historic_post_id', static function($id,$path){
    return preg_match('~^archives/([1-9][0-9]{0,17})$~D',$path,$m) ? (int)$m[1] : $id;
},10,2);

add_filter('wp_nav_menu_objects', static function($items){
    if (!Routes::frontend() || !get_option('slc_ready') || apply_filters('slc_conflict',false)) return $items;
    return array_filter($items,static fn($item)=>($item->url??'')!=='#pll_switcher');
},20);
