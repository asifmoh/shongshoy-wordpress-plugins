<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

final class Admin {
    public static function boot():void {
        add_filter('plugin_action_links_'.plugin_basename(FILE),static function($links){
            array_unshift($links,'<a href="'.esc_url(self::url()).'">'.esc_html__('Settings').'</a>');
            return $links;
        });
        add_action('admin_menu',static function(){
            add_menu_page('Languages','Languages','manage_options','slc-languages',[self::class,'page'],'dashicons-translation',59);
        });
        add_action('admin_enqueue_scripts',[self::class,'assets']);
        add_action('admin_post_slc_save',[self::class,'save']);
        add_action('admin_post_slc_create',[self::class,'create']);
        add_action('wp_ajax_slc_find',[self::class,'find']);
        add_action('add_meta_boxes',static function($type,$post){
            if($post instanceof \WP_Post && Store::supports('p',$type))add_meta_box('slc-editions',self::tr('Language & translations','ভাষা ও অনুবাদ'),
                static fn($p)=>self::fields('p',$p->ID,$p->post_type),$type,'side','high');
        },10,2);
        add_filter('wp_insert_post_data',static function($data,$source){
            if(!in_array($data['post_status']??'',['publish','future'],true)||!Store::supports('p',$data['post_type']??''))return $data;
            $id=absint($source['ID']??0);
            $language=$id?Store::lang('p',$id):Store::main();
            if($id && self::clean('slc_nonce') && wp_verify_nonce(self::clean('slc_nonce'),"slc_link_p_{$id}_".$data['post_type'])
               && isset(Store::languages(true)[self::clean('slc_code')]) && Store::permission('p',$id)){
                $language=self::clean('slc_code');
            }
            if(!isset(Store::languages()[$language])){
                $data['post_status']='draft';
                set_transient('slc_warning_'.get_current_user_id(),'This language is not live. Post saved as a draft.',120);
            }
            return $data;
        },40,2);
        add_action('save_post',static function($id,$post){
            if(wp_is_post_revision($id)||wp_is_post_autosave($id)||$post->post_status==='auto-draft'||!Store::supports('p',$post->post_type))return;
            self::persist('p',$id,$post->post_type);
        },35,2);
        foreach(Store::config()['tax'] as $tax){
            add_action($tax.'_edit_form_fields',static function($term)use($tax){
                echo '<tr class="form-field"><th>Languages</th><td>';
                self::fields('t',$term->term_id,$tax);
                echo '</td></tr>';
            });
            add_action($tax.'_add_form_fields',static fn()=>self::fields('t',0,$tax));
            foreach(['created_','edited_'] as $event)add_action($event.$tax,static fn($id)=>self::persist('t',$id,$tax),30);
            add_filter("manage_edit-$tax".'_columns',static function($cols){$cols['slc_language']='Language';return $cols;});
            add_filter("manage_$tax".'_custom_column',static fn($out,$key,$id)=>$key==='slc_language'?self::badges('t',$id):$out,10,3);
        }
        foreach(Store::config()['types'] as $type){
            add_filter("manage_{$type}_posts_columns",static function($cols){$cols['slc_language']='Languages';return $cols;});
            add_action("manage_{$type}_posts_custom_column",static function($key,$id){if($key==='slc_language')echo self::badges('p',$id);},10,2);
        }
        add_action('restrict_manage_posts',static function($type){
            if(!Store::supports('p',$type))return;
            echo '<select name="slc_filter" aria-label="Filter language"><option value="">All languages</option>';
            foreach(Store::languages(true) as $code=>$lang)self::opt($code,$lang['name'],self::param('slc_filter'));
            echo '</select>';
            Editorial::select();
        });
        add_action('pre_get_posts',static function($query){
            global $pagenow;
            if(!is_admin()||$pagenow!=='edit.php'||!$query->is_main_query())return;
            $code=self::param('slc_filter');
            if(isset(Store::languages(true)[$code]))$query->set('lang',$code);
        });
        add_action('admin_notices',static function(){
            $key='slc_warning_'.get_current_user_id();
            if($msg=get_transient($key)){
                delete_transient($key);
                echo '<div class="notice notice-error"><p>'.esc_html($msg).'</p></div>';
            }
        });
        add_filter('block_editor_settings_all',static function($settings,$ctx){
            if(!empty($ctx->post)&&Store::supports('p',$ctx->post->post_type)){
                $lang=Store::languages(true)[Store::lang('p',$ctx->post->ID)]??null;
                if($lang)$settings['styles'][]=['css'=>Reader::css($lang,true)];
            }
            return $settings;
        },20,2);
    }
    private static function tr($en,$bn){return str_starts_with(get_user_locale(),'bn')?$bn:$en;}
    private static function param($key):string {
        return is_string($_GET[$key]??null)?sanitize_key(wp_unslash($_GET[$key])):'';
    }
    private static function url($code=''):string {
        return admin_url('admin.php?page=slc-languages'.($code?'&edition='.rawurlencode($code):''));
    }
    public static function assets($page):void {
        if(!in_array($page,['toplevel_page_slc-languages','post.php','post-new.php','edit-tags.php','term.php','edit.php'],true))return;
        wp_enqueue_style('slc-desk',plugins_url('assets/admin.css',FILE),[],VERSION);
        wp_enqueue_script('slc-desk',plugins_url('assets/admin.js',FILE),[],VERSION,true);
        wp_add_inline_script('slc-desk','window.slcDesk='.wp_json_encode(['action'=>admin_url('admin-post.php'),'nonce'=>wp_create_nonce('slc_find'),'fonts'=>Reader::FONTS,'checking'=>self::tr('Checking…','যাচাই হচ্ছে…'),'failed'=>self::tr('Could not check. Refresh and retry.','যাচাই করা যায়নি। রিফ্রেশ করে আবার চেষ্টা করুন।')],JSON_HEX_TAG).';','before');
    }
    private static function opt($value,$label,$chosen):void {
        echo '<option value="'.esc_attr($value).'" '.selected($chosen,$value,false).'>'.esc_html($label).'</option>';
    }
    private static function input($key,$label,$value,$extra=''):void {
        echo '<label>'.esc_html($label).'<input name="'.esc_attr($key).'" value="'.esc_attr($value).'" '.$extra.'></label>';
    }
    private static function fingerprint():string {
        return wp_hash(wp_json_encode(Store::config()));
    }
    private static function start($task,$code=''):void {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="slc_save"><input type="hidden" name="task" value="'.esc_attr($task).'">';
        echo '<input type="hidden" name="_wpnonce" value="'.esc_attr(wp_create_nonce('slc_save')).'">';
        echo '<input type="hidden" name="slc_version" value="'.esc_attr(self::fingerprint()).'">';
        if($code)echo '<input type="hidden" name="code" value="'.esc_attr($code).'">';
    }
    private static function badges($kind,$id):string {
        $current=Store::lang($kind,$id);
        $html='<strong>'.esc_html(strtoupper($current)).'</strong>';
        foreach(Store::group($kind,$id) as $code=>$item){
            if($code===$current||!Store::permission($kind,$item))continue;
            $link=$kind==='p'?get_edit_post_link($item,'raw'):get_edit_term_link($item);
            if($link)$html.=' <a href="'.esc_url($link).'">'.esc_html(strtoupper($code)).'</a>';
        }
        return $html;
    }
    public static function page():void {
        global $wpdb;
        if(!current_user_can('manage_options'))return;
        $config=Store::config();
        $main=$config['default'];
        $code=self::param('edition');
        echo '<div class="wrap slc-desk"><div class="slc-banner"><div><span>SHONGSHOY &nbsp; / &nbsp; '.esc_html(VERSION).'</span><h1>'.esc_html(self::tr('Language editions','ভাষা ও সংস্করণ')).'</h1></div><a href="'.esc_url(self::url()).'">'.esc_html(self::tr('All languages','সব ভাষা')).'</a></div>';
        echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=slc-exchange')).'">'.esc_html(self::tr('Translation Import & Export','অনুবাদ Import ও Export')).'</a></p>';
        if(self::param('saved'))echo '<div class="notice notice-success inline is-dismissible"><p>'.esc_html__('Settings saved.').'</p></div>';
        if(isset($config['languages'][$code])){
            self::edition($code,$config['languages'][$code]);
            echo '</div>';return;
        }
        $table=Store::table();
        $totals=[];
        foreach($wpdb->get_results("SELECT lang,kind,COUNT(*) AS n FROM $table GROUP BY kind,lang") as $row)$totals[$row->lang][$row->kind]=(int)$row->n;
        $ready=get_option('slc_ready');
        echo '<section class="slc-summary"><strong>'.count(Store::languages()).' '.esc_html(self::tr('live editions','সক্রিয় ভাষা')).'</strong> · '.(int)$ready['rows'].' '.esc_html(self::tr('records imported','রেকর্ড আমদানি হয়েছে')).' · '.esc_html(self::tr('Unassigned content uses','ভাষা নির্ধারিত না থাকলে ডিফল্ট')).' <b>'.esc_html($config['languages'][$main]['name']).'</b></section>';
        if(!empty($config['source_skipped'])){
            echo '<details class="slc-skipped"><summary>'.esc_html(self::tr('Excluded from the initial import','প্রথম আমদানির বাইরে রাখা হয়েছিল')).'</summary><ul>';
            foreach($config['source_skipped'] as $type=>$count)
                echo '<li>'.esc_html($type).' · '.(int)$count.'</li>';
            echo '</ul></details>';
        }
        Editorial::panel();
        echo '<div class="slc-cards">';
        foreach($config['languages'] as $key=>$lang){
            $state=$lang['state'];
            $label=['live'=>self::tr('Live','সক্রিয়'),'stage'=>self::tr('Preparing','প্রস্তুতি'),'off'=>self::tr('Off','বন্ধ')][$state];
            echo '<article class="slc-card"><div class="slc-top"><strong>'.esc_html(strtoupper($key)).'</strong><span class="slc-status slc-'.esc_attr($state).'">'.esc_html($key===$main?self::tr('Default','ডিফল্ট'):$label).'</span></div>';
            echo '<h2><bdi>'.esc_html($lang['name']).'</bdi></h2><p>'.esc_html($lang['locale']).' &nbsp; · &nbsp; '.($lang['rtl']?'RTL':'LTR').' &nbsp; · &nbsp; '.esc_html($key===$main?'/':'/'.$key.'/').'</p>';
            echo '<p>'.(int)($totals[$key]['p']??0).' '.esc_html(self::tr('posts & pages','লেখা ও পাতা')).' · '.(int)($totals[$key]['t']??0).' '.esc_html(self::tr('terms','টার্ম')).'</p>';
            if($state!=='off'&&isset(get_registered_nav_menus()['primary'])){
                $auto=Menus::automatic($key,$lang);
                $matches=$auto?Menus::discover($key,$lang):[];
                $id=$auto&&count($matches)===1?array_key_first($matches):($lang['menus']['primary']??0);
                if(!$id)$id=get_nav_menu_locations()['primary']??0;
                $menu=Menus::catalog()[$id]??null;
                $warn=($auto&&count($matches)!==1)||!$menu||!$menu->count;
                $hint=$warn?self::tr('Check menu','মেনু যাচাই করুন'):($auto?self::tr('Auto','স্বয়ংক্রিয়'):self::tr('Menu','মেনু'));
                echo '<p class="slc-menu-note'.($warn?' slc-alert':'').'">'.esc_html($hint.' · '.($menu->name??'—')).'</p>';
            }
            echo '<a class="button" href="'.esc_url(self::url($key)).'">'.esc_html($state==='off'?self::tr('Set up','সেটআপ'):self::tr('Manage','সম্পাদনা')).'</a>';
            if($state==='live')echo ' <a class="slc-visit" href="'.esc_url(Routes::home($key)).'">'.esc_html(self::tr('View site','সাইট দেখুন')).' ↗</a>';
            echo '</article>';
        }
        echo '</div><div class="slc-panel">';
        self::start('add');
        echo '<h2>'.esc_html(self::tr('Add another language','আরও ভাষা যোগ করুন')).'</h2><div class="slc-grid">';
        self::input('code','Language code','', 'required maxlength="12" placeholder="it"');
        self::input('name','Native name','', 'required maxlength="60" placeholder="Italiano"');
        self::input('locale','WordPress locale','', 'required maxlength="32" placeholder="it_IT"');
        echo '</div>';
        submit_button(self::tr('Add in preparation mode','প্রস্তুতি মোডে যোগ করুন'),'secondary');
        echo '</form></div><div class="slc-panel">';
        self::start('settings');
        echo '<h2>'.esc_html(self::tr('Reader preferences','পাঠকের ভাষা ও লিংক')).'</h2>';
        foreach(['links'=>self::tr('Open linked articles in the current language when available','অনুবাদ থাকলে বর্তমান ভাষায় অভ্যন্তরীণ লিংক খুলুন'),
            'memory'=>self::tr('Remember explicit language choices on return visits to the homepage','হোমপেজে ফিরে এলে পাঠকের পছন্দের ভাষা মনে রাখুন')] as $name=>$title)
            echo '<p><label><input type="checkbox" name="'.$name.'" value="1" '.checked(!empty($config[$name]),true,false).'> '.esc_html($title).'</label></p>';
        echo '<label>'.esc_html(self::tr('When a translation is missing in the switcher','অনুবাদ না থাকলে ভাষার মেনুতে')).' <select name="switch">';
        self::opt('context',self::tr('Hide that language','ভাষাটি লুকান'),$config['switch']);
        self::opt('home',self::tr('Offer its homepage ⌂','সেই ভাষার হোমপেজ দেখান ⌂'),$config['switch']);
        echo '</select></label><h3>'.esc_html(self::tr('Multilingual content','বহুভাষিক কনটেন্ট')).'</h3>';
        foreach(self::available() as $key=>$types){
            echo '<div class="slc-checks">';
            foreach($types as $type=>$label)echo '<label><input type="checkbox" name="'.$key.'[]" value="'.esc_attr($type).'" '.checked(in_array($type,$config[$key],true),true,false).'> '.esc_html($label).'</label>';
            echo '</div>';
        }
        echo '<p><code>[shongshoy_language_switcher layout="dropdown" format="flag_code"]</code></p>';
        submit_button(self::tr('Save preferences','সেটিংস সংরক্ষণ করুন'));
        echo '</form></div></div>';
    }
    private static function available():array {
        $result=['types'=>[],'tax'=>[]];
        foreach(get_post_types(['public'=>true],'objects') as $type=>$obj)
            if($type!=='attachment')$result['types'][$type]=$obj->label;
        foreach(get_taxonomies(['public'=>true],'objects') as $type=>$obj)
            if($type!=='post_format')$result['tax'][$type]=$obj->label;
        return $result;
    }
    private static function edition($code,$lang):void {
        self::start('edition',$code);
        $main=Store::main()===$code;
        echo '<div class="slc-panel"><h2>'.esc_html($lang['name']).' · '.esc_html(Routes::home($code)).'</h2><div class="slc-grid">';
        echo '<label>Availability<select name="state" '.disabled($main,true,false).'>';
        foreach(['off'=>self::tr('Off','বন্ধ'),'stage'=>self::tr('Preparing · editors only','প্রস্তুতি · শুধু সম্পাদক'),'live'=>self::tr('Live','সক্রিয়')] as $value=>$label)self::opt($value,$label,$lang['state']);
        echo '</select></label>';
        do_action('slc_edition_fields',$code,$lang);
        self::input('name','Native name',$lang['name'],'required maxlength="60"');
        self::input('locale','WordPress locale',$lang['locale'],'required maxlength="32"');
        self::input('flag','Flag · country code',$lang['flag'],'maxlength="2"');
        echo '<label>Direction<select name="rtl">';
        self::opt(0,'Left to right',$lang['rtl']?1:0);self::opt(1,'Right to left',$lang['rtl']?1:0);
        echo '</select></label></div><p>'.esc_html(self::tr('Keep work in progress as drafts. Publish translations only after going live.','প্রস্তুতির সময় সব লেখা খসড়া রাখুন। ভাষা চালু করার পরে প্রকাশ করুন।')).'</p></div>';
        echo '<div class="slc-panel"><h2>'.esc_html(self::tr('Reading & typography','ফন্ট ও পাঠের বিন্যাস')).'</h2><div class="slc-grid">';
        foreach(['font'=>'Body','heading'=>'Headings'] as $key=>$label){
            echo '<label>'.$label.'<select name="'.$key.'">';
            foreach(Reader::FONTS as $font=>$stack)self::opt($font,ucfirst(str_replace('-',' ',$font)),$lang[$key]);
            echo '</select></label>';
            self::input($key.'_name',$label.' · optional local font',$lang[$key.'_name']??'','maxlength="60" placeholder="Font family"');
        }
        foreach(['size'=>'Desktop px','mobile'=>'Mobile px','leading'=>'Line height'] as $key=>$label)
            self::input($key,$label,$lang[$key]?:'','type="number" placeholder="Theme" '.($key==='leading'?'min="1" max="3" step=".05"':'min="12" max="36"'));
        $samples=['bn'=>'জ্ঞান, যুক্তি ও মুক্তচিন্তার চর্চা।','en'=>'Ideas worth exploring, in your language.','ar'=>'المعرفة والتفكير النقدي','hi'=>'ज्ञान और स्वतंत्र विचार','de'=>'Wissen und kritisches Denken'];
        echo '</div><div class="slc-sample"><h3>'.esc_html($lang['name']).'</h3><div>'.esc_html($samples[$code]??$lang['name']).'</div></div><p>Uses fonts available on the device or loaded by your theme. Leave sizes blank to inherit.</p></div>';
        echo '<div class="slc-panel"><h2>'.esc_html(self::tr('Site identity & menus','সাইটের পরিচয় ও মেনু')).'</h2><div class="slc-grid">';
        foreach(['title'=>'Site name','tagline'=>'Tagline','description'=>'Homepage description'] as $key=>$label)self::input($key,$label,$lang[$key],'maxlength="320"');
        foreach(['logo_id'=>'Logo media ID','retina_logo_id'=>'2× logo media ID','logo_width_desktop'=>'Logo desktop px','logo_width_tablet'=>'Logo tablet px','logo_width_mobile'=>'Logo mobile px'] as $key=>$label)
            self::input($key,$label,($lang[$key]??0)?:'','type="number" min="1"');
        $menus=Menus::catalog();
        foreach(get_registered_nav_menus() as $loc=>$label){
            $chosen=(int)($lang['menus'][$loc]??0);
            echo '<label>'.esc_html($label).'<select name="menus['.esc_attr($loc).']">';
            if($loc==='primary'&&!$main){
                $matches=Menus::discover($code,$lang);
                $caption=count($matches)===1?reset($matches):self::tr('No unique match','একটি নির্দিষ্ট মেনু পাওয়া যায়নি');
                if(Menus::automatic($code,$lang))$chosen='auto';
                self::opt('auto',self::tr('Automatic','স্বয়ংক্রিয়').' · '.$caption,$chosen);
            }
            self::opt('0',self::tr('Theme default','থিমের ডিফল্ট'),$chosen);
            if(is_int($chosen)&&$chosen&&!isset($menus[$chosen]))self::opt($chosen,'Missing menu #'.$chosen,$chosen);
            foreach($menus as $menu)self::opt($menu->term_id,$menu->name,$chosen);
            echo '</select></label>';
        }
        echo '</div></div>';
        submit_button(self::tr('Save language','ভাষা সংরক্ষণ করুন'));
        echo '</form>';
    }
    private static function clean($key):string {
        return is_string($_POST[$key]??null)?sanitize_text_field(wp_unslash($_POST[$key])):'';
    }
    public static function save():void {
        if(!current_user_can('manage_options'))wp_die('Access denied.');
        check_admin_referer('slc_save');
        $config=Store::config();
        if(!hash_equals(self::fingerprint(),self::clean('slc_version')))wp_die('Another administrator changed these settings. Reload this page before saving.');
        $task=self::clean('task');
        $code=strtolower(self::clean('code'));
        if($task==='settings'){
            foreach(['memory','links'] as $name)$config[$name]=isset($_POST[$name])?1:0;
            $config['switch']=self::clean('switch')==='context'?'context':'home';
            foreach(self::available() as $key=>$items){
                $old=array_diff($config[$key],array_keys($items));
                $new=array_intersect(array_keys($items),array_filter((array)($_POST[$key]??[]),'is_string'));
                $config[$key]=array_values(array_merge($old,$new));
            }
            if(!in_array('post',$config['types'],true))wp_die('Keep Posts enabled for article routing.');
            $code='';
        }elseif(in_array($task,['edition','add'],true)){
            $new=$task==='add';
            if(!preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/D',$code)||isset($config['languages'][$code])===$new||
               in_array($code,['wp','api','xml','rss','tag','kb'],true))wp_die('Invalid or reserved code, or language already exists.');
            $lang=$config['languages'][$code]??Store::edition($code);
            $oldState=$lang['state'];
            $state=$new?'stage':self::clean('state');
            if($code===$config['default'])$state='live';
            if(!in_array($state,['off','stage','live'],true))wp_die('Invalid status.');
            if($state==='live' && $lang['state']!=='live' && get_page_by_path($code,OBJECT,$config['types']))wp_die('A post or page already occupies this language path.');
            if($state!=='live' && $lang['state']==='live'){
                global $wpdb;
                $table=Store::table();
                if($wpdb->get_var($wpdb->prepare("SELECT 1 FROM $table l INNER JOIN $wpdb->posts p ON p.ID=l.object_id WHERE l.kind='p' AND l.lang=%s AND p.post_status IN ('publish','future') LIMIT 1",$code)))
                    wp_die('Move published and scheduled items to drafts before hiding this edition.');
            }
            $lang['state']=$state;
            $lang['locale']=self::clean('locale');
            $lang['name']=self::clean('name');
            if(!$lang['name']||!preg_match('/^[a-z]{2,3}(?:_[A-Za-z0-9]{2,10}){0,2}$/D',$lang['locale']))wp_die('Check name and locale.');
            if(!$new){
                foreach(['title','tagline','description','flag','font_name','heading_name'] as $key)$lang[$key]=self::clean($key);
                if($lang['flag']&&!preg_match('/^[a-z]{2}$/iD',$lang['flag']))wp_die('Enter a two-letter country code.');
                $lang['rtl']=self::clean('rtl')==='1';
                $lang=apply_filters('slc_edition_save',$lang,$code);
                foreach(['font','heading'] as $key){
                    $font=self::clean($key);
                    $lang[$key]=isset(Reader::FONTS[$font])?$font:'theme';
                    if(!empty($lang[$key.'_name'])&&!preg_match('/^[\pL\pM\pN _.-]{1,60}$/uD',$lang[$key.'_name']))wp_die('Enter a single local font family.');
                }
                foreach(['size','mobile'] as $key)$lang[$key]=self::clean($key)?min(36,max(12,absint(self::clean($key)))):0;
                $lang['leading']=self::clean('leading')?min(3,max(1,(float)self::clean('leading'))):0;
                foreach(['logo_id','retina_logo_id','logo_width_desktop','logo_width_tablet','logo_width_mobile'] as $key)$lang[$key]=absint(self::clean($key));
                foreach(['logo_id','retina_logo_id'] as $key)if($lang[$key]&&!wp_attachment_is_image($lang[$key]))wp_die('Select a valid image ID.');
                foreach(get_registered_nav_menus() as $location=>$label){
                    if(!isset($_POST['menus'][$location]))continue;
                    $value=$_POST['menus'][$location];
                    $auto=$location==='primary' && $code!==$config['default'] && $value==='auto';
                    if(!$auto&&(!is_string($value)||!preg_match('/^[0-9]+$/D',$value)))wp_die('Invalid menu.');
                    $id=$auto?0:(int)$value;
                    if($id&&!isset(Menus::catalog()[$id]))wp_die('This menu is missing. Select a different menu.');
                    if($location==='primary')$lang['primary_mode']=$auto?'auto':'manual';
                    $lang['menus'][$location]=$id;
                }
            }
            $config['languages'][$code]=$lang;
        }else wp_die('Unknown operation.');
        if($config!==Store::config()){
            if(!update_option('slc_config',$config,true))wp_die('Settings could not be saved.');
            wp_cache_set_posts_last_changed();wp_cache_set_terms_last_changed();
            if($task!=='edition'||$state!==$oldState)delete_option('rewrite_rules');
            do_action('slc_config_updated');
        }
        wp_safe_redirect(add_query_arg('saved',1,self::url($code)));exit;
    }
    private static function fields($kind,$id,$type):void {
        $current=$id?Store::lang($kind,$id):Store::main();
        $members=$id?Store::group($kind,$id):[];
        $languages=Store::languages(true);
        if(!isset($languages[$current])){echo '<p>Enable the original language to edit its links.</p>';return;}
        echo '<div class="slc-fields" data-slc-type="'.esc_attr($type).'" data-slc-kind="'.$kind.'" data-slc-id="'.(int)$id.'">';
        wp_nonce_field("slc_link_{$kind}_{$id}_{$type}",'slc_nonce',false);
        echo '<label>'.esc_html(self::tr('Language','ভাষা')).'<select name="slc_code">';
        foreach($languages as $code=>$lang)self::opt($code,$lang['name'].($lang['state']==='stage'?' · Preparing':''),$current);
        echo '</select></label>';
        if($id){
            echo '<p>#'.(int)$id.' &nbsp; '.self::badges($kind,$id).'</p>';
            if(count($members)>1)echo '<label><input type="checkbox" name="slc_detach" value="1"> '.esc_html(self::tr('Unlink this item','এই সংযোগ সরান')).'</label>';
        }
        echo '<label>'.esc_html(self::tr('Connect an existing translation','বিদ্যমান অনুবাদ যুক্ত করুন')).'<input class="slc-lookup" type="search" autocomplete="off" placeholder="'.esc_attr(self::tr('Find by title…','শিরোনাম দিয়ে খুঁজুন…')).'"></label><div class="slc-hits" aria-live="polite"></div>';
        echo '<label>'.esc_html(self::tr('Translation ID','অনুবাদের আইডি')).'<input type="number" min="1" name="slc_other" placeholder="ID"></label>';
        if($kind==='p'&&$id&&!in_array(get_post_status($id),['auto-draft','trash'],true)){
            foreach($members as $code=>$member){
                if($member!==$id && get_post_status($member)==='trash' && Store::permission('p',$member)){
                    $link=add_query_arg(['post_type'=>$type,'post_status'=>'trash','slc_filter'=>$code],admin_url('edit.php'));
                    echo '<p><a href="'.esc_url($link).'">'.esc_html(strtoupper($code).' #'.$member.' · '.self::tr('Translation in Trash','অনুবাদ ট্র্যাশে')).'</a></p>';
                }
            }
            if(isset(Store::languages()[$current]))Editorial::button($id);
            foreach(array_diff_key($languages,$members) as $code=>$lang){
                echo '<button type="button" class="button slc-create" data-code="'.esc_attr($code).'" data-nonce="'.esc_attr(wp_create_nonce("slc_create_{$id}_{$code}")).'">+ '.esc_html($lang['name'].' · '.self::tr('Linked draft','সংযুক্ত খসড়া')).'</button> ';
            }
        }
        echo '</div>';
    }
    private static function persist($kind,$id,$type):void {
        $nonce=self::clean('slc_nonce');
        if(!$nonce || (!wp_verify_nonce($nonce,"slc_link_{$kind}_{$id}_{$type}")&&
            !($kind==='t'&&current_filter()==='created_'.$type&&wp_verify_nonce($nonce,"slc_link_t_0_{$type}"))))return;
        if(!Store::permission($kind,$id))return;
        $code=self::clean('slc_code');
        $other=absint(self::clean('slc_other'));
        if(!isset(Store::languages(true)[$code]))return;
        $detach=!empty($_POST['slc_detach']);
        if(!$other&&!$detach&&$code===Store::lang($kind,$id))return;
        $result=Store::assign($kind,$id,$code,$other,$detach);
        if(is_wp_error($result))set_transient('slc_warning_'.get_current_user_id(),$result->get_error_message(),120);
    }
    public static function create():void {
        $id=absint(self::clean('source'));
        $code=self::clean('code');
        check_admin_referer("slc_create_{$id}_{$code}");
        $post=get_post($id);
        if($id && $post && Store::permission('p',$id) && isset(Store::languages(true)[$code])){
            $existing=Store::target('p',$id,$code);
            if($existing && $existing!==$id && get_post_status($existing)==='draft'
               && Store::permission('p',$existing) && get_post_type($existing)===$post->post_type){
                wp_safe_redirect(get_edit_post_link($existing,'raw'));exit;
            }
        }
        if(!$id || !$post || !Store::supports('p',$post->post_type)||!Store::permission('p',$id)||
            !current_user_can(get_post_type_object($post->post_type)->cap->create_posts)||
            !isset(Store::languages(true)[$code])||Store::target('p',$id,$code)||in_array($post->post_status,['auto-draft','trash'],true))
            wp_die('Check the language, existing links and edit permissions.');
        $parent=$post->post_parent?Store::target('p',$post->post_parent,$code):0;
        if($parent && (get_post_type($parent)!==$post->post_type || !current_user_can('read_post',$parent)))$parent=0;
        $draft=wp_insert_post(wp_slash(['post_type'=>$post->post_type,'post_status'=>'draft','post_parent'=>$parent,
            'post_title'=>'['.strtoupper($code).'] '.wp_strip_all_tags($post->post_title)]),true);
        if(is_wp_error($draft))wp_die(esc_html($draft->get_error_message()));
        $result=Store::assign('p',$draft,$code,$id);
        if(is_wp_error($result)){
            wp_delete_post($draft,true);
            wp_die(esc_html($result->get_error_message()));
        }
        foreach(array_intersect(Store::config()['tax'],get_object_taxonomies($post)) as $tax){
            if(!current_user_can(get_taxonomy($tax)->cap->assign_terms))continue;
            $terms=wp_get_object_terms($id,$tax,['fields'=>'ids','lang'=>'']);
            if(is_wp_error($terms)||!$terms)continue;
            Store::prime('t',$terms);
            $mapped=array_filter(array_map(static fn($term)=>Store::target('t',$term,$code),$terms));
            if($mapped)wp_set_object_terms($draft,array_values($mapped),$tax);
            elseif($tax==='category'){
                $default=Store::target('t',(int)get_option('default_category'),$code);
                if($default)wp_set_object_terms($draft,[$default],$tax);
            }
        }
        wp_safe_redirect(get_edit_post_link($draft,'raw'));exit;
    }
    public static function find():void {
        check_ajax_referer('slc_find');
        $type=self::clean('type');
        $kind=self::clean('kind');
        $search=self::clean('q');
        $id=absint(self::clean('source'));
        if(!in_array($kind,['p','t'],true)||!Store::supports($kind,$type)||!$search||strlen($search)>240)wp_send_json_error([],400);
        $obj=$kind==='p'?get_post_type_object($type):get_taxonomy($type);
        if(!$obj||!current_user_can($kind==='p'?$obj->cap->edit_posts:$obj->cap->edit_terms))wp_send_json_error([],403);
        if($kind==='p')$items=get_posts(['post_type'=>$type,'post_status'=>['publish','draft','pending','private'],'s'=>$search,'numberposts'=>15,'lang'=>'']);
        else $items=get_terms(['taxonomy'=>$type,'search'=>$search,'hide_empty'=>false,'number'=>15,'lang'=>'']);
        if(is_wp_error($items))wp_send_json_error([],400);
        $rows=[];
        foreach($items as $item){
            $target=$kind==='p'?$item->ID:$item->term_id;
            if($target===$id||!Store::permission($kind,$target))continue;
            $rows[]=['id'=>$target,'code'=>Store::lang($kind,$target),'name'=>wp_strip_all_tags($kind==='p'?$item->post_title:$item->name)];
        }
        wp_send_json_success($rows);
    }
}
