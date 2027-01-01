<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

final class Reader {
    public const FONTS=[
        'theme'=>'',
        'system'=>'system-ui,-apple-system,"Segoe UI",sans-serif',
        'serif'=>'Georgia,"Times New Roman",serif',
        'bengali'=>'"Noto Serif Bengali","Kohinoor Bangla","Shonar Bangla",serif',
        'bangla-sans'=>'"Noto Sans Bengali","Kohinoor Bangla","Nirmala UI",sans-serif',
        'devanagari'=>'"Noto Sans Devanagari","Kohinoor Devanagari","Nirmala UI",sans-serif',
        'arabic'=>'"Noto Naskh Arabic","Geeza Pro","Traditional Arabic",serif',
        'arabic-sans'=>'"Noto Sans Arabic","Geeza Pro",Tahoma,sans-serif',
    ];
    public static function boot():void {
        add_shortcode('shongshoy_language_switcher',[self::class,'switcher']);
        if(!Routes::frontend())return;
        $lang=Store::languages()[Routes::current()];
        foreach(['blogname'=>'title','blogdescription'=>'tagline'] as $option=>$key){
            if($lang[$key]!=='')add_filter("option_$option",static fn()=>$lang[$key]);
        }
        if($lang['logo_id'])add_filter('theme_mod_custom_logo',static fn($id)=>wp_attachment_is_image($lang['logo_id'])?$lang['logo_id']:$id);
        add_filter('get_custom_logo',static function($html)use($lang){
            $tags=new \WP_HTML_Tag_Processor($html);
            if($tags->next_tag('A'))$tags->set_attribute('href',Routes::home(Routes::current()));
            if($lang['retina_logo_id'] && $tags->next_tag('IMG')){
                $src=$tags->get_attribute('src');
                $high=wp_get_attachment_image_url($lang['retina_logo_id'],'full');
                if($src && $high && $src!==$high)$tags->set_attribute('srcset',$src.' 1x, '.$high.' 2x');
            }
            return $tags->get_updated_html();
        });
        add_filter('language_attributes',static function($attrs)use($lang){
            $attrs=preg_replace('/\s*\b(?:xml:lang|lang|dir)="[^"]*"/i','',$attrs);
            return (trim($attrs)?trim($attrs).' ':'').'lang="'.esc_attr(str_replace('_','-',$lang['locale'])).'" dir="'.($lang['rtl']?'rtl':'ltr').'"';
        },99);
        add_action('after_setup_theme',static function()use($lang){
            if(isset($GLOBALS['wp_locale']))$GLOBALS['wp_locale']->text_direction=$lang['rtl']?'rtl':'ltr';
        },0);
        add_filter('body_class',static function($list){$list[]='slc-lang-'.Routes::current();return $list;});
        add_filter('jetpack_canonical_url',[self::class,'homeCanonical'],30);
        add_filter('jetpack_open_graph_tags',[self::class,'metadata'],30);
        add_filter('jetpack_seo_meta_tags',[self::class,'metadata'],30);
        add_action('wp_enqueue_scripts',[self::class,'assets'],110);
        add_action('wp_head',[self::class,'alternates'],3);
        add_filter('get_search_form',static function($html){
            $form=new \WP_HTML_Tag_Processor($html);
            if($form->next_tag('FORM') && untrailingslashit((string)$form->get_attribute('action'))===untrailingslashit(home_url('/')))
                $form->set_attribute('action',Routes::home(Routes::current()));
            return $form->get_updated_html();
        },95);
    }
    public static function homeCanonical($url){
        if(is_front_page()&&!is_paged()&&is_string($url)&&untrailingslashit($url)===untrailingslashit(home_url('/')))return Routes::home(Routes::current());
        return $url;
    }
    public static function metadata($meta){
        if(!is_array($meta)||!is_front_page()||is_paged())return $meta;
        if(isset($meta['og:url']))$meta['og:url']=self::homeCanonical($meta['og:url']);
        $description=Store::languages()[Routes::current()]['description']??'';
        foreach(['description','og:description'] as $key){
            if($description && isset($meta[$key]) && in_array($meta[$key],['',get_bloginfo('description')],true))$meta[$key]=$description;
        }
        return $meta;
    }
    public static function stack(array $lang,string $key='font'):string {
        $face=self::FONTS[$lang[$key]]??'';
        $custom=$lang[$key.'_name']??'';
        if($custom&&preg_match('/^[\pL\pM\pN _.-]{1,60}$/uD',$custom))$face='"'.$custom.'",'.($face?:'system-ui,sans-serif');
        return $face;
    }
    public static function css(array $lang,bool $editor=false):string {
        $b=self::stack($lang);
        $h=self::stack($lang,'heading');
        $root=$editor?'.editor-styles-wrapper':'body.slc-lang-'.Routes::current();
        $text=$editor?$root." :is(p,li,blockquote)":$root." :is(.entry-content,.wp-block-post-content,.sj-content,.kb-content)";
        $css='';
        if($b)$css.="$root{--ss-font:$b;--sj-stack:$b;--sj-body-face:$b;font-family:$b}$text,$text :is(p,li,td,blockquote){font-family:$b}";
        if($h)$css.="$root{--sj-heading-face:$h}$root :is(h1,h2,h3,h4,h5,h6,.entry-title){font-family:$h}";
        if($lang['size'])$css.=$text.'{font-size:'.(int)$lang['size'].'px}';
        if($lang['leading'])$css.=$text.'{line-height:'.(float)$lang['leading'].'}';
        if($lang['mobile'])$css.='@media(max-width:680px){'.$text.'{font-size:'.(int)$lang['mobile'].'px}}';
        if($editor)return $css.$root.'{direction:'.($lang['rtl']?'rtl':'ltr').'}';
        foreach(['desktop'=>0,'tablet'=>1024,'mobile'=>680] as $dev=>$width){
            $size=absint($lang['logo_width_'.$dev]??0);
            if(!$size)continue;
            $rule=$root.' .custom-logo{width:'.$size.'px;max-width:100%;height:auto}';
            $css.=$width?'@media(max-width:'.$width.'px){'.$rule.'}':$rule;
        }
        return $css;
    }
    public static function assets():void {
        $languages=Store::languages();
        wp_enqueue_style('slc-reader',plugins_url('assets/reader.css',FILE),[],VERSION);
        $css=self::css($languages[Routes::current()]);
        if($css)wp_add_inline_style('slc-reader',$css);
        if(count($languages)<2)return;
        $memory=!empty(Store::config()['memory']);
        $homes=[];
        foreach($languages as $code=>$lang)$homes[$code]=Routes::home($code);
        wp_enqueue_script('slc-reader',plugins_url('assets/reader.js',FILE),[],VERSION,['strategy'=>'defer','in_footer'=>false]);
        $data=['memory'=>$memory,'current'=>Routes::current(),'homes'=>$homes,'primary'=>Store::main(),
            'entry'=>is_front_page()&&!is_paged()&&!is_preview()&&!is_customize_preview()];
        wp_add_inline_script('slc-reader','window.slcReader='.wp_json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP).';','before');
    }
    public static function choices():array {
        $items=[];
        $object=isset($GLOBALS['wp_query'])?get_queried_object():null;
        foreach(Store::languages() as $code=>$lang){
            $url='';
            if(!isset($GLOBALS['wp_query'])||is_front_page())$url=Routes::home($code);
            elseif(is_search())$url=add_query_arg('s',rawurlencode(get_search_query(false)),Routes::home($code));
            elseif($object instanceof \WP_Post && Store::supports('p',$object->post_type))$url=Routes::destination('p',$object->ID,$code);
            elseif($object instanceof \WP_Term && Store::supports('t',$object->taxonomy))$url=Routes::destination('t',$object->term_id,$code);
            elseif(is_post_type_archive()&&is_string(get_query_var('post_type'))&&Store::supports('p',get_query_var('post_type')))$url=Routes::url((string)get_post_type_archive_link(get_query_var('post_type')),$code);
            elseif(is_author())$url=Routes::url(get_author_posts_url(get_queried_object_id()),$code);
            $url=(string)apply_filters('slc_destination',$url,$code);
            $items[$code]=['slug'=>$code,'name'=>$lang['name'],'locale'=>$lang['locale'],'flag'=>$lang['flag'],
                'url'=>$url,'no_translation'=>!$url,'current_lang'=>Routes::current()===$code];
        }
        return $items;
    }
    public static function alternates():void {
        if(is_404()||is_search()||is_paged()||is_preview()||is_feed()||get_query_var('page')>1||count(Store::languages())<2)return;
        $items=array_filter(self::choices(),static fn($item)=>$item['url']);
        if(count($items)<2||!isset($items[Routes::current()]))return;
        foreach($items as $code=>$item)
            echo '<link rel="alternate" hreflang="'.esc_attr($code).'" href="'.esc_url($item['url']).'">'."\n";
        if(isset($items[Store::main()]))echo '<link rel="alternate" hreflang="x-default" href="'.esc_url($items[Store::main()]['url']).'">'."\n";
    }
    private static function label(array $item,string $format):string {
        $label=str_contains($format,'name')?$item['name']:strtoupper($item['slug']);
        $flag=strtoupper($item['flag']);
        $icon='';
        if(str_starts_with($format,'flag')&&preg_match('/^[A-Z]{2}$/D',$flag))
            $icon='<span aria-hidden="true">&#'.(127397+ord($flag[0])).';&#'.(127397+ord($flag[1])).';</span> ';
        return $icon.'<bdi>'.esc_html($label).'</bdi>';
    }
    public static function switcher($attrs=[]):string {
        $attrs=shortcode_atts(['format'=>'flag_name','layout'=>'dropdown','align'=>'right'],(array)$attrs);
        $items=self::choices();
        $current=$items[Routes::current()]??null;
        if(!$current||count($items)<2)return '';
        $drop=$attrs['layout']==='dropdown';
        $html='<div class="slc-options">';
        $has=false;
        foreach($items as $code=>$item){
            if($drop && $item['current_lang'])continue;
            if(!$item['url']&&!$item['current_lang']&&Store::config()['switch']==='context')continue;
            $url=$item['url']?:Routes::home($code);
            if(!$item['current_lang'])$has=true;
            $attributes=$item['url']?' hreflang="'.esc_attr($code).'"':' aria-label="'.esc_attr($item['name'].' · Home').'"';
            $html.='<a data-slc-choice="'.esc_attr($code).'" lang="'.esc_attr($code).'"'.$attributes.' href="'.esc_url($url).'"'.
                ($item['current_lang']?' aria-current="true"':'').'>'.self::label($item,$drop?'flag_name':$attrs['format']).
                (!$item['url']?' <span title="Home">⌂</span>':'').'</a>';
        }
        if(!$has)return '';
        $html.='</div>';
        if(!$drop)return '<nav class="slc-inline" aria-label="Languages">'.$html.'</nav>';
        return '<details class="slc-picker'.($attrs['align']==='left'?' slc-start':'').'"><summary aria-label="'.esc_attr('Language · '.$current['name']).'">'.
            self::label($current,$attrs['format']).'</summary>'.$html.'</details>';
    }
}
