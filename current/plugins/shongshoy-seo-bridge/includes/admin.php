<?php
namespace Shongshoy\SEOBridge;
defined('ABSPATH') || exit;

final class Admin {
    const SLUG='shongshoy-seo-bridge';
    public static function init(): void {
        add_action('admin_menu',static function(){
            $hook=add_management_page('Shongshoy SEO Bridge','SEO Bridge','manage_options',self::SLUG,[self::class,'screen']);
            add_action('load-'.$hook,[self::class,'assets']);
        });
        add_action('wp_ajax_ssb_job',[self::class,'request']);
        add_action('admin_post_ssb_language_save',[Languages::class,'save']);
        add_action('admin_post_ssb_options',[self::class,'save']);
        add_action('admin_post_ssb_details',[self::class,'saveMedia']);
        add_filter('plugin_action_links_'.plugin_basename(FILE),static function($links){
            array_unshift($links,'<a href="'.esc_url(self::link()).'">SEO Bridge</a>',
                '<a href="'.esc_url(self::link(['tab'=>'languages'])).'">Languages</a>');
            return $links;
        });
        foreach (['post_row_actions','page_row_actions'] as $hook) {
            add_filter($hook,static function($links,$p){
                if (isset(TYPES[$p->post_type]) && current_user_can('manage_options') && current_user_can('edit_post',$p->ID)
                    && 'publish'===$p->post_status) $links['ssb']='<a href="'.esc_url(self::link(['item'=>$p->ID])).'">Media SEO</a>';
                return $links;
            },20,2);
        }
    }
    private static function link(array $params=[]): string {
        return add_query_arg(['page'=>self::SLUG]+$params,admin_url('tools.php'));
    }
    public static function assets(): void {
        wp_enqueue_style('ssb-panel',plugins_url('assets/panel.css',FILE),[],VERSION);
        if (($_GET['tab'] ?? '') === 'languages' && !isset($_GET['item'])) {
            wp_enqueue_style('ssb-languages',plugins_url('assets/languages.css',FILE),['ssb-panel'],VERSION);
            wp_enqueue_script('ssb-languages',plugins_url('assets/languages.js',FILE),[],VERSION,true);
            return;
        }
        wp_enqueue_script('ssb-panel',plugins_url('assets/panel.js',FILE),[],VERSION,true);
        wp_localize_script('ssb-panel','ssbAdmin',['nonce'=>wp_create_nonce('ssb_job'),'job'=>Jobs::publicState(),'url'=>self::link()]);
    }
    private static function protect(int $id=0): void {
        if (!current_user_can('manage_options') || ($id && !current_user_can('edit_post',$id))) wp_die('Access denied.',403);
    }
    public static function request(): void {
        self::protect(); check_ajax_referer('ssb_job','nonce');
        $command=sanitize_key($_POST['command']??'');
        try {
            $ok=match ($command) {
                'start'=>Jobs::start(sanitize_key($_POST['mode']??''),sanitize_key($_POST['scope']??'')),
                'tick'=>Jobs::tick(),
                'pause','resume','cancel'=>Jobs::control($command),
                default=>throw new \RuntimeException('Unknown command.')
            };
            if (!$ok && $command!=='tick') wp_send_json_error('একটি ব্যাচ চলছে। কয়েক সেকেন্ড পর আবার চেষ্টা করুন।');
            wp_send_json_success(Jobs::publicState());
        } catch (\Throwable $e) {
            wp_send_json_error($e instanceof \RuntimeException?$e->getMessage():'Task failed. Check WordPress logs.');
        }
    }
    public static function save(): void {
        self::protect(); check_admin_referer('ssb_options');
        if (Jobs::running()) wp_die('Pause the current job before changing settings.');
        $s=settings();
        foreach (['youtube','media','rank','auto','brand','fallback'] as $key) $s[$key]=(int)!empty($_POST[$key]);
        foreach (['bn','en','hi'] as $key) $s[$key]=Meta::clip(sanitize_text_field(wp_unslash($_POST[$key]??'')),70);
        $s['types']=array_values(array_intersect(array_keys(TYPES),(array)($_POST['types']??[])));
        $s['schema']=array_values(array_intersect(['post','knowledgebase','opinion'],(array)($_POST['schema']??[])));
        if (!$s['types']) wp_die('অন্তত একটি পোস্টের ধরন নির্বাচন করুন।');
        update_option(SETTINGS,$s,false);
        wp_safe_redirect(self::link(['tab'=>'settings','saved'=>1])); exit;
    }
    public static function saveMedia(): void {
        $id=absint($_POST['item']??0);
        self::protect($id); check_admin_referer('ssb_item_'.$id);
        $p=get_post($id);
        if (!$id || !$p || !isset(TYPES[$p->post_type]) || !isset($_POST['complete'])) wp_die('Invalid or incomplete request.');
        $edits=local_data($id,MANUAL);
        $data=wp_unslash((array)($_POST['media']??[]));
        foreach (Media::audit($p) as $key=>$item) {
            if (empty($data[$key]) || !is_array($data[$key])) continue;
            $values=$data[$key]; $row=[];
            if (!empty($values['skip'])) $row['skip']=1;
            if (in_array($item['kind'],['video','audio'],true)) {
                $row['name']=Meta::clip(sanitize_text_field($values['name']??''),180);
                $row['description']=Meta::clip(sanitize_textarea_field($values['description']??''),600);
                $row['poster']=Media::url($values['poster']??'');
                $row['date']=Media::date($values['date']??'');
                $row['seconds']=min(604800,absint($values['seconds']??0));
                if ((!empty($values['date']) && !$row['date']) || (!empty($values['poster']) && !$row['poster'])) wp_die('ভিডিওর তারিখ বা ছবির URL সঠিক নয়। ব্রাউজারে ফিরে গিয়ে সংশোধন করুন।');
            } else {
                $row['alt']=Meta::clip(sanitize_text_field($values['alt']??''),240);
            }
            $edits[$key]=array_filter($row);
        }
        $edits=array_filter($edits);
        if ($edits) update_post_meta($id,MANUAL,wp_slash($edits)); else delete_post_meta($id,MANUAL);
        if (!empty($_POST['exclude'])) update_post_meta($id,'_ssb_skip','1'); else delete_post_meta($id,'_ssb_skip');
        clean_post_cache($id);
        wp_safe_redirect(self::link(['item'=>$id,'saved'=>1])); exit;
    }
    public static function screen(): void {
        self::protect();
        $tab=isset($_GET['item'])?'item':sanitize_key($_GET['tab']??'dashboard');
        $s=settings(); $ok=ready();
        ?>
        <div class="wrap ssb" id="ssb">
        <header><div><div class="ssb-kicker">SHONGSHOY &nbsp; / &nbsp; PUBLISHING TOOLS</div><h1>SEO Bridge <small><?php echo esc_html(VERSION); ?></small></h1></div>
        <span class="ssb-state <?php echo $ok?'ok':'warn'; ?>"><?php echo $ok?'Jetpack SEO connected':'Jetpack SEO unavailable'; ?></span></header>
        <nav><?php foreach (['dashboard'=>'Overview','languages'=>'Languages','review'=>'Preview & review','settings'=>'Settings'] as $slug=>$label) { ?>
        <a <?php if ($slug===$tab || ($tab==='item' && $slug==='review')) echo 'aria-current="page"'; ?> href="<?php echo esc_url(self::link(['tab'=>$slug])); ?>"><?php echo esc_html($label); ?></a>
        <?php } ?></nav>
        <?php
        if (!$ok) echo '<p class="ssb-alert">Jetpack 16.4 বা পরের সংস্করণে SEO Tools চালু করুন। অন্য SEO প্লাগিনের সঙ্গে দ্বন্দ্ব আছে কি না দেখুন।</p>';
        if (isset($_GET['saved'])) echo '<p class="ssb-alert good">সংরক্ষিত হয়েছে। ক্যাশ করা পাতায় পরিবর্তন দেখতে সংশ্লিষ্ট URL-এর ক্যাশ পরিষ্কার করুন।</p>';
        if ($id=get_option('ssb_auto_error')) echo '<p class="ssb-alert">সর্বশেষ অটোমেশন ত্রুটি • Post ID '.absint($id).'</p>';
        if ($tab==='item') self::item(absint($_GET['item']),$s);
        elseif ($tab==='languages') {
            require_once __DIR__.'/language-panel.php';
            $config=Languages::config();
            LanguagePanel::render($config['profiles'],Languages::defaults(),$config['enabled'],$ok);
        }
        elseif ($tab==='settings') self::options($s);
        elseif ($tab==='review') self::review();
        else self::dashboard($s,$ok);
        echo '</div>';
    }
    private static function dashboard($cfg,$ok): void {
        $state=Jobs::publicState();
        $busy=in_array($state['status']??'',['running','paused'],true);
        ?>
        <div class="ssb-grid">
        <main class="ssb-box">
        <div class="ssb-kicker">01 &nbsp; / &nbsp; CONTENT</div>
        <h2>স্ক্যান ও একসঙ্গে সংশোধন</h2>
        <p>আগে স্ক্যান করে প্রস্তাবিত পরিবর্তন দেখুন। স্ক্যানে কোনো পোস্ট বদলাবে না। Fix চালালে শুধু খালি Jetpack ফিল্ড পূরণ হবে।</p>
        <div class="ssb-formrow">
        <label>Content type<select id="ssb-scope"><option value="all">All enabled types</option>
        <?php foreach ($cfg['types'] as $key) echo '<option value="'.esc_attr($key).'">'.esc_html(TYPES[$key]).'</option>'; ?>
        </select></label>
        <label>Action<select id="ssb-mode"><?php foreach (Jobs::MODES as $key=>$label) {
            if ($key==='youtube' && (!YouTube::configured() || !$cfg['youtube'])) continue;
            if (!in_array($key,['undo','reset'],true)) echo '<option value="'.esc_attr($key).'">'.esc_html($label).'</option>';
        } ?></select></label>
        <button type="button" class="button button-primary" id="ssb-start" <?php disabled(!$ok || $busy); ?>>Run</button></div>
        <p class="ssb-muted">Rank Math import শুধু পুরোনো কাস্টম লেখা নেয়। Media SEO চালু করতে Settings দেখুন।</p>
        <noscript>এই প্যানেলে কাজ শুরু করার জন্য JavaScript চালু করুন।</noscript>
        </main>
        <aside class="ssb-box"><div class="ssb-kicker">02 &nbsp; / &nbsp; AUTOMATION</div><h2>বর্তমান সেটিংস</h2>
        <?php foreach (['auto'=>'Publish & update','media'=>'Image, video & audio SEO','rank'=>'Rank Math fallback'] as $k=>$label) { ?>
        <div class="ssb-line"><?php echo esc_html($label); ?><b><?php echo $cfg[$k]?'On':'Off'; ?></b></div>
        <?php } ?><p><a href="<?php echo esc_url(self::link(['tab'=>'settings'])); ?>">Manage settings →</a></p></aside>
        </div>
        <section class="ssb-box" id="ssb-monitor">
        <div class="ssb-row"><h2 id="ssb-title">প্রথম স্ক্যানের জন্য প্রস্তুত</h2><a href="<?php echo esc_url(self::link(['tab'=>'review'])); ?>">Preview & review →</a></div>
        <progress value="0" max="100" id="ssb-progress"></progress>
        <p role="status" id="ssb-message">প্রতি ব্যাচে সর্বোচ্চ ১২টি পোস্ট। এই পাতা খোলা থাকলে কাজ দ্রুত এগোবে।</p>
        <p role="alert" id="ssb-error" class="ssb-alert" hidden></p>
        <div id="ssb-controls" hidden><button type="button" data-command="pause" class="button">Pause</button> <button type="button" data-command="resume" class="button">Resume</button> <button type="button" data-command="cancel" class="button">Stop</button></div>
        <div class="ssb-counts"><?php foreach (['title'=>'Title proposals','description'=>'Descriptions','schema'=>'Article schema','legacy'=>'Rank Math text','images'=>'Images','alt'=>'Check alt','videos'=>'Video candidates','pending'=>'Check videos','audio'=>'Audio','audio_check'=>'Check audio','changed'=>'Posts changed','changes'=>'Fields changed','skipped'=>'Skipped','errors'=>'Errors'] as $key=>$label) {
            echo '<div><strong data-count="'.esc_attr($key).'">—</strong><span>'.esc_html($label).'</span></div>';
        } ?></div>
        <p class="ssb-muted">ছবি, অডিও ও ভিডিওর হিসাব Scan এবং Fix all-এ আসে। ট্যাব বন্ধ করলে WP-Cron চালু থাকা প্রয়োজন। ক্যাশ চালু থাকলে কাজ শেষে সংশ্লিষ্ট পেজগুলোর ক্যাশ পরিষ্কার করুন।</p>
        </section>
        <details class="ssb-box"><summary>Rollback • আগের অবস্থায় ফেরান</summary>
        <p>শুধু ব্রিজের বসানো ও এখনো অপরিবর্তিত ফিল্ড ফিরবে। হাতে সম্পাদিত ফিল্ড ও মিডিয়ার আলাদা নির্দেশনা থাকবে। অটোমেশন বন্ধ হবে। সব ধরনের পোস্ট এর আওতায় আসবে।</p>
        <button type="button" class="button" data-undo="undo" <?php disabled($busy || !get_option(Jobs::LAST)); ?>>Undo last bulk change</button>
        <button type="button" class="button" data-undo="reset" <?php disabled($busy); ?>>Undo all generated fields</button></details>
        <?php
    }
    private static function options(array $cfg): void {
        ?>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
        <input type="hidden" name="action" value="ssb_options"><?php wp_nonce_field('ssb_options'); ?>
        <section class="ssb-box"><h2>কোন পোস্টে কী হবে</h2>
        <table class="widefat striped"><thead><tr><th>Type</th><th>Include</th><th>Default Article schema</th></tr></thead><tbody>
        <?php foreach (TYPES as $key=>$name) { ?>
        <tr><td><?php echo esc_html($name); ?></td><?php foreach (['types','schema'] as $group) { ?>
        <td><?php if ($key==='page' && $group==='schema') echo 'Jetpack default'; else { ?><input type="checkbox" name="<?php echo esc_attr($group); ?>[]" value="<?php echo esc_attr($key); ?>" aria-label="<?php echo esc_attr($name.' '.$group); ?>" <?php checked(in_array($key,$cfg[$group],true)); ?>><?php } ?></td>
        <?php } ?></tr><?php } ?></tbody></table>
        <p>Homepage, posts page, noindex, পাসওয়ার্ড দেওয়া ও Jetpack-এর সুরক্ষিত লেখা বাদ যাবে। FAQ-এর জন্য Jetpack থেকে সঠিক পোস্টে নিজে FAQ বেছে নিন।</p></section>
        <section class="ssb-box"><h2>Automations</h2>
        <?php foreach (['auto'=>'প্রকাশ বা আপডেটের সময় খালি SEO ফিল্ড পূরণ করুন। ব্রিজের তৈরি তথ্য মূল লেখার সঙ্গে হালনাগাদ হবে।',
            'media'=>'Image, video & audio SEO চালু করুন। দৃশ্যমান মিডিয়ার জন্য alt, social image ও JSON-LD ব্যবহার করুন।',
            'youtube'=>'ঐচ্ছিক YouTube sync চালু করুন। Overview থেকে Sync YouTube metadata চালালে ভিডিও আইডি Google-এর কাছে যাবে।',
            'rank'=>'Rank Math-এর নিজস্ব টাইটেল ও ডেসক্রিপশনকে অগ্রাধিকার দিন।',
            'fallback'=>'Excerpt অপর্যাপ্ত হলে সারসংক্ষেপ বা লেখার প্রথম দিক থেকে ডেসক্রিপশন নিন।',
            'brand'=>'খালি ফিল্ড পূরণের সময় সংরক্ষিত টাইটেলের শেষে নিচের সাইটের নাম যোগ করুন।'] as $key=>$label) { ?>
            <label class="ssb-check"><input type="checkbox" name="<?php echo esc_attr($key); ?>" value="1" <?php checked($cfg[$key]); ?>> <?php echo esc_html($label); ?></label>
        <?php } ?>
        <p class="ssb-muted">YouTube Data API v3 • <?php echo YouTube::configured()?'Server key configured':'wp-config.php ফাইলে SSB_YOUTUBE_API_KEY সেট করা নেই'; ?>। তথ্য ২৫ দিন ক্যাশে থাকে। প্রয়োজন হলে আবার Sync চালান।</p>
        <p>এই নামগুলো শুধু ডেটাবেইজে টাইটেল তৈরির জন্য। পাবলিক পেজে কোন টাইটেল দেখাবে তা <a href="<?php echo esc_url(self::link(['tab'=>'languages'])); ?>">Languages</a> থেকে সম্পাদনা করুন।</p>
        <div class="ssb-formrow"><?php foreach (['bn'=>'বাংলা','en'=>'English','hi'=>'हिन्दी'] as $k=>$label) { ?>
        <label><?php echo esc_html($label); ?><input name="<?php echo esc_attr($k); ?>" type="text" maxlength="70" value="<?php echo esc_attr($cfg[$k]); ?>"></label>
        <?php } ?></div><p>মিডিয়া চালু করলে নির্বাচিত সব প্রকাশিত পোস্টে প্রযোজ্য হবে। মূল লেখার HTML বা Media Library বদলাবে না।</p>
        <?php submit_button('Save settings','primary','submit',false,Jobs::running()?['disabled'=>'disabled']:[]); ?></section></form>
        <?php
    }

    private static function review(): void {
        $s=Jobs::state();
        $filter=sanitize_key($_GET['view']??'ids');
        if (!in_array($filter,['ids','problems','check_alt','check_video','check_audio','failed'],true)) $filter='ids';
        $ids=$s[$filter]??[];
        $page=max(1,absint($_GET['pg']??1));
        $chunk=array_slice($ids,($page-1)*12,12);
        echo '<section class="ssb-box"><div class="ssb-row"><h2>Preview & review</h2>';
        echo '<form method="get" action="'.esc_url(admin_url('tools.php')).'"><input name="page" type="hidden" value="'.esc_attr(self::SLUG).'"><input type="number" min="1" name="item" aria-label="Post ID" placeholder="Post ID" required> <button class="button">Open</button></form></div>';
        echo '<p>সর্বশেষ কাজের পোস্টগুলো থেকে বর্তমান তথ্য দেখানো হচ্ছে। স্ক্যানের পর কোনো পরিবর্তন হলে প্রস্তাবও বদলাবে। তালিকার সংখ্যা নতুন স্ক্যানে আপডেট হবে।</p><p>';
        foreach (['ids'=>'All','problems'=>'Needs review','check_alt'=>'Alt text','check_video'=>'Video','check_audio'=>'Audio','failed'=>'Errors'] as $name=>$title) {
            echo '<a class="button '.($name===$filter?'button-primary':'').'" href="'.esc_url(self::link(['tab'=>'review','view'=>$name])).'">'.esc_html($title).' ('.count($s[$name]??[]).')</a> ';
        }
        echo '</p>';
        if (!$chunk) echo '<p>এই তালিকায় পোস্ট নেই। Overview থেকে Scan &amp; preview চালাতে পারেন।</p>';
        else {
            update_meta_cache('post',$chunk);
            foreach ($chunk as $id) {
                if (!current_user_can('edit_post',$id)) continue;
                $p=get_post($id);
                if (!$p || !eligible($p)) {echo '<p>#'.(int)$id.' • skipped</p>'; continue;}
                echo '<article class="ssb-preview"><div class="ssb-row"><h3>#'.(int)$id.' &nbsp; '.esc_html(Meta::plain($p->post_title)).'</h3>';
                echo '<a class="button" href="'.esc_url(self::link(['item'=>$id])).'">Media SEO</a></div>';
                try {
                    self::preview($p,settings());
                    $items=Media::audit($p); $img=$vid=$audio=$review=0;
                    foreach ($items as $item) {
                        if ($item['skip']) continue;
                        if ($item['kind']==='video') $vid++; elseif ($item['kind']==='audio') $audio++; else $img++;
                        if (!$item['ready']) $review++;
                    }
                    if ($img+$vid+$audio) echo '<p class="ssb-muted">'.$img.' images &nbsp; · &nbsp; '.$vid.' videos &nbsp; · &nbsp; '.$audio.' audio &nbsp; · &nbsp; '.$review.' to review</p>';
                } catch (\Throwable $e) {echo '<p>Could not generate preview.</p>';}
                echo '</article>';
            }
            $pages=(int)ceil(count($ids)/12);
            echo '<div class="ssb-row">';
            foreach ([$page-1=>'← Previous',$page+1=>'Next →'] as $n=>$label) if ($n>=1 && $n<=$pages) {
                echo '<a href="'.esc_url(self::link(['tab'=>'review','view'=>$filter,'pg'=>$n])).'">'.esc_html($label).'</a>';
            }
            echo '<span>Page '.$page.' / '.$pages.'</span></div>';
        }
        echo '</section>';
    }
    private static function preview($p,$cfg): void {
        $plan=Meta::plan($p,$cfg);
        echo '<small>'.esc_html(strtoupper($plan['lang']).' · '.TYPES[$p->post_type]).'</small><dl>';
        foreach (KEYS as $field=>$meta) {
            $change=$plan['changes'][$field]??null;
            $value=$change['value']??$plan['current'][$field]??'';
            echo '<dt>'.esc_html(ucfirst($field)).'</dt><dd>'.esc_html($value?:'Default');
            if ($change) echo ' <span class="ssb-tag">Proposed · '.esc_html($change['source']).'</span>';
            echo '</dd>';
        }
        echo '</dl>';
        if ($plan['notes']) echo '<p class="ssb-warn">'.esc_html(implode(' · ',$plan['notes'])).'</p>';
    }
    private static function item(int $id,array $cfg): void {
        self::protect($id);
        $p=get_post($id);
        if (!$id || !$p || !isset(TYPES[$p->post_type])) wp_die('Invalid post.');
        $items=Media::audit($p);
        $edits=local_data($id,MANUAL);
        ?>
        <section class="ssb-box"><div class="ssb-row"><h2><?php echo esc_html(Meta::plain($p->post_title)); ?></h2>
        <a class="button" href="<?php echo esc_url(get_edit_post_link($id,'raw')); ?>">Edit post</a></div>
        <?php if (eligible($p)) self::preview($p,$cfg); else echo '<p>Excluded from processing</p>'; ?>
        </section>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="ssb_details"><input type="hidden" name="item" value="<?php echo (int)$id; ?>">
        <?php wp_nonce_field('ssb_item_'.$id); ?>
        <section class="ssb-box"><h2>Media SEO</h2>
        <p>শুধু এই পোস্টে প্রযোজ্য। কোনো ঘর খালি রাখলে উপলব্ধ মূল তথ্য ব্যবহৃত হবে। অলংকার হিসেবে ব্যবহৃত ছবি বাদ দিন। ভিডিওর প্রকৃত তথ্য দিন। শুধু লিংক থাকলে ভিডিও স্কিমা তৈরি হয় না।</p>
        <p><?php echo $cfg['media']?'Media output enabled':'Media output off • Settings থেকে চালু করুন।'; ?></p>
        <label><input type="checkbox" name="exclude" value="1" <?php checked((bool)get_post_meta($id,'_ssb_skip',true)); ?>> এই পোস্টের অটোমেশন ও মিডিয়া আউটপুট বন্ধ রাখুন</label>
        <?php if (!$items) echo '<p>No supported media found in the saved content.</p>';
        foreach ($items as $key=>$item) {
            $saved=$edits[$key]??[];
            $video=in_array($item['kind'],['video','audio'],true); ?>
            <article class="ssb-preview">
            <h3><?php echo esc_html(ucfirst($item['kind'])); ?> <small><?php echo $item['skip']?'Skipped':($item['ready']?'Ready':'Check details'); ?></small></h3>
            <p class="ssb-url"><?php echo esc_html($item['url']); ?></p>
            <?php if (!$video && !empty($item['empty'])) echo '<p>alt="" সংরক্ষিত আছে। ছবিটি অর্থবহ হলেই বিকল্প টেক্সট লিখুন।</p>';
            $fields=$video?['name'=>'Media title','date'=>'Upload date • YYYY-MM-DD','poster'=>'Thumbnail URL','seconds'=>'Duration • seconds','description'=>'Description']:['alt'=>'Alt text'];
            echo '<div class="ssb-fields">';
            foreach ($fields as $field=>$label) {
                $name='media['.$key.']['.$field.']';
                $type=match($field){'poster'=>'url','seconds'=>'number',default=>'text'};
                echo '<label>'.esc_html($label).'<input type="'.$type.'" name="'.esc_attr($name).'" value="'.esc_attr($saved[$field]??'').'" placeholder="'.esc_attr($item[$field]??'').'" '.($type==='number'?'min="1" max="604800"':'').'></label>';
            }
            echo '</div>';
            if ($video) {
                $needed=array_filter($item['kind']==='audio'?['name']:['name','date','poster'],static fn($k)=>empty($item[$k]));
                if ($needed) echo '<p class="ssb-warn">Missing · '.esc_html(implode(', ',$needed)).'</p>';
                if (!empty($item['attachment'])) echo '<p>তারিখের উৎস WordPress attachment। আগে অন্য কোথাও প্রকাশিত হলে প্রথম প্রকাশের তারিখ দিন।</p>';
            } ?>
            <label><input type="checkbox" name="media[<?php echo esc_attr($key); ?>][skip]" value="1" <?php checked($item['skip']); ?>> Skip this item</label>
            </article>
        <?php } ?>
        <input type="hidden" name="complete" value="1">
        <?php submit_button('Save media settings','primary','submit',true); ?></section></form>
        <?php
    }
}

