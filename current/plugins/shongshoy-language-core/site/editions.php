<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

// Edition-only controls. Keep the existing theme for all established editions.
if (is_admin()) {
    add_action('slc_edition_fields',static function($code,$lang) {
        if (!in_array($code,['ar','de'],true)) return;
        echo '<label><input type="checkbox" name="intro_home" value="1" '.checked(!empty($lang['intro_home']),true,false).'> Introductory homepage with latest posts</label>';
    },10,2);
    add_filter('slc_edition_save',static function($lang,$code){
        if (in_array($code,['ar','de'],true)) $lang['intro_home']=($_POST['intro_home']??'')==='1';
        return $lang;
    },10,2);
    add_action('admin_menu',static function(){
        add_submenu_page('slc-languages','Edition subjects','Edition subjects','manage_options','slc-subjects',static function(){
            require_once __DIR__.'/subjects.php';
            Subjects::screen();
        });
    },20);
    return;
}

if (!Routes::frontend()) return;

// Use the KB plugin's published route, including the edition prefix, in the app.
add_filter('shongshoy_pwa_knowledge_url',static function($url){
    $code=Routes::current();
    if (!in_array($code,['de','ar'],true) || !class_exists('Shongshoy_KB')) return $url;
    $kb=\Shongshoy_KB::instance();
    if (empty($kb->settings()['language_routes']) || !in_array($code,$kb->languages(),true)) return $url;
    return $kb->base_url($code);
});

// The theme otherwise inherits the global Bengali navigation on new languages.
// Use the edition's own primary menu as soon as one is assigned or discovered.
add_filter('pre_wp_nav_menu',static function($html,$args) {
    $slot=$args->theme_location??'';
    if ($html!==null || !empty($args->menu) || !in_array($slot,['primary','ss_pwa_drawer'],true)) return $html;
    $code=Routes::current();
    $lang=Store::languages()[$code]??[];
    if (empty($lang['intro_home']) || !has_kb_edition($code) || !class_exists('Shongshoy_KB')) return $html;
    if (!empty($lang['menus'][$slot]) || ($slot==='primary' && Menus::automatic($code,$lang)
        && count(Menus::discover($code,$lang))===1)) return $html;
    if ($args->menu_class==='ss-pwa-menu' && !has_nav_menu($slot)) return $html;
    $kb=\Shongshoy_KB::instance();
    if (empty($kb->settings()['language_routes']) || !in_array($code,$kb->languages(),true)) return $html;
    $home=$code==='ar'?'الرئيسية':'Startseite';
    $name=$code==='ar'?'موسوعة شونشوي':'Wissensdatenbank';
    return sprintf('<ul class="%s"><li class="menu-item"><a href="%s">%s</a></li><li class="menu-item"><a href="%s"%s>%s</a></li></ul>',
        esc_attr($args->menu_class),esc_url(Routes::home($code)),esc_html($home),esc_url($kb->base_url($code)),
        get_query_var('ss_kb_view')==='index'?' aria-current="page"':'',esc_html($name));
}, 85, 2);

add_filter('slc_destination',static function($url,$code){
    if (empty(Store::languages()[$code]['intro_home'])) return $url;
    if (get_query_var('ss_kb_view') && has_kb_edition($code)) {
        // Keep only the knowledge base plugin's own verified route for the selected edition.
        $base=\Shongshoy_KB::instance()->base_url($code);
        return is_string($url) && str_starts_with($url,$base) ? $url : '';
    }
    // Resolve only published, password-free equivalents, even if a fallback filter supplied a home URL.
    if (is_singular('post')) return Routes::destination('p',get_queried_object_id(),$code);
    return is_front_page() && !is_paged() ? Routes::home($code) : '';
},100,2);

add_filter('template_include',static function($template){
    $code=Routes::current();
    $lang=Store::languages()[$code]??[];
    if (!$lang || !in_array($code,['de','ar'],true)
        || isset($_GET['shongshoy_pwa']) || !is_front_page() || is_feed() || is_search() || is_paged() || is_404() || is_preview()
        || trim((string)Routes::relative(explode('?',$_SERVER['REQUEST_URI']??'/')[0]),'/')!==$code) return $template;
    // The edition owns the same metadata on either layout. Keep the existing
    // Jetpack output pipeline and never emit a second set of meta tags.
    $title=implode(' – ',array_filter([$lang['title'],$lang['tagline']])) ?: get_bloginfo('name');
    $desc=$lang['description'];
    $url=Routes::home($code);
    add_filter('pre_get_document_title',static fn()=>esc_html($title),PHP_INT_MAX);
    add_filter('jetpack_canonical_url',static fn()=>$url,PHP_INT_MAX);
    add_filter('jetpack_open_graph_tags',static function($tags)use($url,$lang,$desc,$title,$code){
        if (!is_array($tags)) return $tags;
        $tags['og:site_name']=$lang['title'];
        $tags['og:title']=$title;
        $tags['og:url']=$url;
        $tags['og:locale']=$code==='ar'?'ar_AR':'de_DE';
        $tags['og:description']=$desc;
        if (file_exists(get_template_directory().'/assets/pwa/icon-512.png')) {
            $image=get_template_directory_uri().'/assets/pwa/icon-512.png';
            $tags['og:image']=$image;
            $tags['og:image:width']=512;
            $tags['og:image:height']=512;
            $tags['og:image:alt']=$lang['title'];
            if (isset($tags['og:image:type'])) $tags['og:image:type']='image/png';
            foreach (['og:image:secure_url','twitter:image'] as $imageKey)
                if (isset($tags[$imageKey])) $tags[$imageKey]=$image;
        }
        foreach(['twitter:title'=>$title,'twitter:description'=>$desc] as $key=>$value)
            if(isset($tags[$key])) $tags[$key]=$value;
        return $tags;
    },PHP_INT_MAX);
    add_filter('jetpack_seo_meta_tags',static function($tags)use($desc){
        if(is_array($tags)) $tags['description']=$desc;
        return $tags;
    },PHP_INT_MAX);
    if (empty($lang['intro_home'])) return $template;
    // The existing chat launcher and reading-list dialog have no AR/DE interface.
    // These hooks run only on introductory roots, never inside the regular theme.
    remove_action('wp_enqueue_scripts',['Shongshoy_AI','enqueue_frontend']);
    remove_action('wp_footer',['Shongshoy_AI','render_widget']);
    remove_action('wp_footer','shongshoy_library',8);
    return __DIR__.'/home.php';
},PHP_INT_MAX);
