<?php
namespace Shongshoy\Books;
defined('ABSPATH') || exit;
function backend($slug) {return admin_url('edit.php?post_type='.CPT.'&page=ssb-'.$slug);}
add_action('admin_menu',static function(){
    add_submenu_page('edit.php?post_type='.CPT,'অর্ডার ও অনুদান','অর্ডার ও অনুদান','manage_options','ssb-orders',__NAMESPACE__.'\orders_ui');
    add_submenu_page('edit.php?post_type='.CPT,'সেটিংস','সেটিংস','manage_options','ssb-settings',__NAMESPACE__.'\settings_ui');
});
add_filter('plugin_action_links_'.plugin_basename(MAIN),static function($links){
    array_unshift($links,'<a href="'.esc_url(backend('settings')).'">সেটিংস</a>');
    return $links;
});
add_action('admin_enqueue_scripts',static function(){
    $screen=get_current_screen();
    if ($screen && ($screen->post_type===CPT || str_contains($screen->id,'ssb-'))) wp_enqueue_style('ssb-admin',plugins_url('assets/admin.css',MAIN),[],VERSION);
});
add_action('admin_notices',static function(){
    if (!current_user_can('manage_options')) return;
    $screen=get_current_screen();
    if (!$screen || $screen->post_type!==CPT) return;
    $warning=get_transient('ssb_warn_'.get_current_user_id());
    if ($warning) {
        delete_transient('ssb_warn_'.get_current_user_id());
        echo '<div class="notice notice-error"><p>'.esc_html($warning).'</p></div>';
    }
    if (!settings()['page']) echo '<div class="notice notice-info"><p>প্রথমে <a href="'.esc_url(backend('settings')).'">সংশয় বুকস → সেটিংস</a> থেকে দোকানের পাতা তৈরি করুন।</p></div>';
});
add_filter('manage_'.CPT.'_posts_columns',static function($cols){
    return $cols+['ssb_price'=>'মূল্য','ssb_files'=>'সংস্করণ','ssb_code'=>'শর্টকোড'];
});
add_action('manage_'.CPT.'_posts_custom_column',static function($col,$id){
    if ($col==='ssb_price') foreach (['BDT','EUR'] as $cur) if (price($id,$cur)) echo esc_html(money(price($id,$cur),$cur)).' ';
    if ($col==='ssb_files') echo bn(count(editions($id)));
    if ($col==='ssb_code') echo '<code>[ssb_book id="'.(int)$id.'"]</code>';
},10,2);
add_action('add_meta_boxes_'.CPT,static function(){
    add_meta_box('ssb_prices','মূল্য ও ব্যক্তিগত ফাইল',__NAMESPACE__.'\book_box',CPT,'normal','high');
});
add_action('post_edit_form_tag',static function($post){if ($post->post_type===CPT) echo ' enctype="multipart/form-data"';});
function book_box($post) {
    wp_nonce_field('ssb_book_'.$post->ID,'ssb_book_token',false);
    echo '<div class="ssba"><p>উপরের মূল লেখার ঘরে শুধু বইয়ের পরিচিতি দিন। প্রচ্ছদের জন্য Featured image ব্যবহার করুন।</p><div class="ssba-row">';
    foreach (['BDT'=>'বাংলাদেশি মূল্য (৳)','EUR'=>'কার্ড ও PayPal (€)'] as $cur=>$title) {
        $p=price($post->ID,$cur);
        echo '<label>'.$title.'<input type="text" inputmode="decimal" name="ssb_'.$cur.'" value="'.esc_attr($p?decimal($p):'').'"></label>';
    }
    echo '</div><p>মূল্য ফাঁকা থাকলে সেই মুদ্রায় বিক্রি বন্ধ থাকবে। সর্বনিম্ন ৳১ বা €০.৫০। একটি মূল্যেই নিচের সব ফাইল পাওয়া যাবে।</p>';
    foreach (editions($post->ID) as $f) {
        echo '<div class="ssba-row ssba-file"><a target="_blank" rel="noopener" href="'.esc_url(file_url($post->ID,$f,true)).'">'.esc_html($f['label'].' · '.strtoupper($f['ext']).' · '.size_format($f['size'])).'</a><label><input type="checkbox" name="ssb_remove[]" value="'.esc_attr($f['id']).'"> এই সংস্করণ মুছুন</label></div>';
    }
    echo '<hr><p><strong>নতুন সংস্করণ যোগ করুন</strong> · আরও ফাইল দিতে আবার আপডেট করুন।</p>';
    for ($i=0;$i<4;$i++) echo '<div class="ssba-row"><input type="text" maxlength="80" name="ssb_label_'.$i.'" placeholder="যেমন বাংলা · ১ম খণ্ড" aria-label="সংস্করণের নাম"><input type="file" name="ssb_upload_'.$i.'" accept=".pdf,.epub"></div>';
    echo '<p>একটি ফাইল সর্বোচ্চ '.esc_html(size_format(min(104857600,wp_max_upload_size()))).'। সার্ভারের মোট POST সীমা '.esc_html(ini_get('post_max_size')).'। বড় ফাইল একবারে একটি করে দিন। বইয়ের ফাইল Media Library-তে তুলবেন না।</p></div>';
}
add_action('save_post_'.CPT,static function($id){
    if (!current_user_can('manage_options') || !wp_verify_nonce(input('ssb_book_token'),'ssb_book_'.$id) || wp_is_post_revision($id) || wp_is_post_autosave($id)) return;
    $warnings=[];
    foreach (['BDT','EUR'] as $cur) {
        $v=input('ssb_'.$cur);
        $p=cents($v);
        if ($v!=='' && $p<($cur==='BDT'?100:50)) { $warnings[]=$cur.' মূল্য সঠিক নয়। আগের মূল্য রাখা হয়েছে।';continue; }
        update_post_meta($id,'_ssb_'.$cur,$p);
    }
    for ($i=0;$i<4;$i++) {
        $upload=$_FILES['ssb_upload_'.$i]??[];
        if (!$upload || $upload['error']===UPLOAD_ERR_NO_FILE) continue;
        $label=input('ssb_label_'.$i)?:sanitize_text_field(pathinfo($upload['name'],PATHINFO_FILENAME));
        $ext=strtolower(pathinfo($upload['name'],PATHINFO_EXTENSION));
        if ($upload['error']!==UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name']) ||
           !store_file($id,$upload['tmp_name'],$ext,$label)) $warnings[]=$label.' আপলোড হয়নি। ফাইলের ধরন, আকার ও PHP ZipArchive পরীক্ষা করুন।';
    }
    if (!$warnings) {
        $remove=(array)($_POST['ssb_remove']??[]);
        foreach (editions($id) as $f) if (in_array($f['id'],$remove,true)) remove_file($id,$f);
    } else set_transient('ssb_warn_'.get_current_user_id(),implode(' ',$warnings),90);
});
function config_field($key,$label,$s,$secret=false) {
    $constant='SSB_'.strtoupper($key);
    echo '<label class="ssba-field">'.esc_html($label);
    if ($secret && defined($constant)) echo '<code>'.esc_html($constant).' · wp-config.php</code>';
    else {
        $placeholder=$secret && $s[$key]?'সংরক্ষিত আছে · বদলাতে নতুন মান দিন':'';
        echo '<input autocomplete="'.($secret?'new-password':'off').'" name="'.esc_attr($key).'" type="'.($secret?'password':'text').'" value="'.esc_attr($secret?'':$s[$key]).'" placeholder="'.esc_attr($placeholder).'">';
    }
    echo '</label>';
    if ($secret && !defined($constant) && $s[$key]) echo '<label><input type="checkbox" name="clear_'.$key.'" value="1"> সংরক্ষিত মান মুছুন</label>';
}
function config_checkbox($key,$label,$s) {
    echo '<label class="ssba-check"><input type="checkbox" name="'.$key.'" value="1" '.checked(!empty($s[$key]),true,false).'> '.esc_html($label).'</label>';
}
function settings_ui() {
    if (!current_user_can('manage_options')) return;
    $s=settings();
    echo '<div class="wrap ssba"><h1>সংশয় বুকস ও অনুদান</h1>';
    if (isset($_GET['saved'])) echo '<div class="notice notice-success"><p>সংরক্ষিত হয়েছে।</p></div>';
    echo '<section><h2>দোকানের পাতা</h2>';
    if ($s['page'] && get_post_status($s['page'])==='publish') echo '<p><a class="button" target="_blank" rel="noopener" href="'.esc_url(home_page()).'">দোকান দেখুন ↗</a></p>';
    else {
        form_start('ssb_create_page','ssb_create_page');
        echo '<p>একটি প্রকাশিত পাতায় বই, অনুদান ও পাঠাগার একসঙ্গে দেখান।</p><button class="button button-primary">দোকানের পাতা তৈরি ও প্রকাশ করুন</button></form>';
    }
    echo '<p>আগের কোনো পাতায় <code>[shongshoy_books]</code> বসিয়েও নিচে সেই পাতা নির্বাচন করতে পারেন।</p>';
    if (!get_option('users_can_register')) echo '<p><b>নতুন পাঠকের নিবন্ধন বন্ধ।</b> শুধু বিদ্যমান সদস্যরা পেমেন্ট করতে পারবেন। নতুনদের জন্য নিজস্ব নিবন্ধন চালু করুন অথবা Settings → General থেকে Membership চালু করে Default Role হিসেবে Subscriber নির্বাচন করুন।</p>';
    if (!class_exists('ZipArchive') || !class_exists('DOMDocument')) echo '<p>EPUB পাঠের জন্য PHP zip ও DOM চালু করুন।</p>';
    echo '</section>';
    if ($s['stripe'] && !str_starts_with($s['stripe_key'],$s['test']?'sk_test_':'sk_live_')) echo '<p class="notice notice-warning">বর্তমান মোডের সঠিক Stripe Secret Key না দেওয়া পর্যন্ত কার্ড পেমেন্ট লুকানো থাকবে।</p>';
    if ($s['paypal'] && (!$s['paypal_client'] || !$s['paypal_secret'])) echo '<p class="notice notice-warning">PayPal চালাতে Client ID ও Secret দুটোই প্রয়োজন।</p>';
    if (!$s['test'] && !is_ssl()) echo '<p class="notice notice-warning">HTTPS শনাক্ত হয়নি। লাইভ কার্ড ও PayPal পেমেন্ট বন্ধ আছে।</p>';
    form_start('ssb_settings','ssb_settings');
    echo '<section><h2>সাধারণ</h2><label>দোকানের মূল পাতা ';
    wp_dropdown_pages(['name'=>'page','selected'=>$s['page'],'show_option_none'=>'নির্বাচন করুন','option_none_value'=>0]);
    echo '</label>';
    config_checkbox('donate','এককালীন ও মাসিক অনুদান দেখান',$s);
    echo '<label class="ssba-field">পেমেন্টের আগে পাঠককে দেখানোর নির্দেশনা বা যোগাযোগের তথ্য<textarea name="note" rows="3">'.esc_textarea($s['note']).'</textarea></label></section>';
    echo '<section><h2>মোবাইল পেমেন্ট · টাকা</h2><p>অনুমোদিত অ্যাকাউন্টের নম্বর দিন। ফাঁকা রাখলে পদ্ধতিটি বন্ধ থাকবে। অর্ডার থেকে লেনদেন যাচাই করে অনুমোদন করতে হবে।</p>';
    foreach (LOCAL as $key=>$name) {
        echo '<div class="ssba-row">';
        config_field($key,$name.' নম্বর',$s);
        echo '<label>নির্দেশনা<select name="'.$key.'_label">';
        foreach (['Payment','Merchant Payment','Bill Pay'] as $v) echo '<option '.selected($v,$s[$key.'_label'],false).'>'.$v.'</option>';
        echo '</select></label></div>';
    }
    echo '</section><section><h2>কার্ড ও PayPal · ইউরো</h2>';
    config_checkbox('test','পরীক্ষামূলক মোড (শুধু অ্যাডমিন) · প্রকৃত পেমেন্ট নিতে টিক তুলে লাইভ কী দিন',$s);
    echo '<p>লাইভ পেমেন্টে HTTPS বাধ্যতামূলক। পরীক্ষার অর্ডারে প্রকৃত কেনাকাটার অধিকার দেওয়া হয় না। বিকাশ, নগদ ও রকেটের নম্বর দিলে সেগুলো সরাসরি চালু হবে।</p>';
    config_checkbox('stripe','Stripe Checkout চালু করুন',$s);
    config_field('stripe_key','Stripe Secret Key',$s,true);
    config_field('stripe_hook','Stripe Webhook Signing Secret',$s,true);
    echo '<p>Stripe webhook · <code>'.esc_html(rest_url('shongshoy-books/v1/stripe')).'</code><br>ইভেন্ট <code>checkout.session.completed</code> ও <code>checkout.session.async_payment_succeeded</code>। গ্রাহকের জন্য Billing Portal-এ বাতিলের সুবিধা চালু করুন।</p><hr>';
    config_checkbox('paypal','PayPal চালু করুন',$s);
    config_field('paypal_client','PayPal Client ID',$s,true);
    config_field('paypal_secret','PayPal Client Secret',$s,true);
    $s['plan_amount']=$s['plan_amount']?decimal($s['plan_amount']):'';
    echo '<div class="ssba-row">';
    config_field('plan','মাসিক PayPal Plan ID (ঐচ্ছিক)',$s);
    config_field('plan_amount','প্ল্যানের মাসিক মূল্য (€)',$s);
    echo '</div><p>PayPal মাসিক প্ল্যান না দিলে এককালীন অনুদান ও বই কেনা সচল থাকবে। একটিমাত্র মাসিক EUR প্ল্যান দিন, ট্রায়াল বা বাড়তি ফি ছাড়া।</p>';
    echo '<p>লাইভ কী wp-config.php-তে রাখার পদ্ধতি README.bn.md-তে আছে। ফর্মে সেভ করলে কী ডেটাবেসে সংরক্ষিত হবে।</p></section>';
    submit_button('পরিবর্তন সংরক্ষণ করুন');
    echo '</form><section><h2>অন্যান্য শর্টকোড</h2><p><code>[ssb_catalog]</code> সব বই · <code>[ssb_book id="123"]</code> নির্দিষ্ট বই · <code>[ssb_donate]</code> অনুদান · <code>[ssb_library]</code> পাঠাগার</p></section></div>';
}
add_action('admin_post_ssb_create_page',static function(){
    guard('ssb_create_page',true);
    $s=(array)get_option('ssb_options',[]);
    if (empty($s['page']) || get_post_status($s['page'])!=='publish') {
        $id=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'সংশয় বুকস','post_name'=>'shongshoy-books','post_content'=>'[shongshoy_books]'],true);
        if (is_wp_error($id)) stop('পাতা তৈরি করা যায়নি।');
        $s['page']=$id;
        update_option('ssb_options',$s,false);
    }
    go(backend('settings').'&saved=1');
});
add_action('admin_post_ssb_settings',static function(){
    guard('ssb_settings',true);
    $s=(array)get_option('ssb_options',[]);
    foreach (['donate','test','stripe','paypal'] as $k) $s[$k]=input($k)==='1'?1:0;
    $s['page']=absint(input('page'));
    $s['note']=sanitize_textarea_field(wp_unslash($_POST['note']??''));
    foreach (LOCAL as $k=>$label) {
        $n=str_replace([' ','-'],'',digits(input($k)));
        if ($n!=='' && !preg_match('/^\+?[0-9]{4,16}$/D',$n)) stop($label.' নম্বর সঠিক নয়।');
        $s[$k]=$n;
        $mode=input($k.'_label');
        $s[$k.'_label']=in_array($mode,['Payment','Merchant Payment','Bill Pay'],true)?$mode:'Payment';
    }
    foreach (['stripe_key','stripe_hook','paypal_client','paypal_secret'] as $k) {
        if (defined('SSB_'.strtoupper($k))||input('clear_'.$k)) unset($s[$k]);
        elseif (input($k)!=='') $s[$k]=input($k);
    }
    $s['plan']=input('plan');
    $s['plan_amount']=cents(input('plan_amount'));
    if ($s['plan'] && (!preg_match('/^P-[A-Za-z0-9]+$/D',$s['plan']) || $s['plan_amount']<50)) stop('PayPal প্ল্যান আইডি ও মূল্য যাচাই করুন।');
    update_option('ssb_options',$s,false);
    go(backend('settings').'&saved=1');
});
function orders_ui() {
    global $wpdb;
    if (!current_user_can('manage_options')) return;
    $page=max(1,absint(input('paged',$_GET)));
    $state=input('state',$_GET);
    $term=input('q',$_GET);
    $where='WHERE 1=1';
    if (isset(STATES[$state])) $where.=$wpdb->prepare(' AND state=%s',$state);
    if ($term!=='') $where.=$wpdb->prepare(' AND (id=%d OR txn=%s OR remote_id=%s OR ref=%s OR proof=%s)',(int)$term,$term,$term,$term,$term);
    $count=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.table().' '.$where);
    $orders=$wpdb->get_results('SELECT * FROM '.table().' '.$where.' ORDER BY id DESC LIMIT 25 OFFSET '.(($page-1)*25));
    echo '<div class="wrap ssba ssba-orders"><h1>অর্ডার ও অনুদান</h1><p>মোবাইল পেমেন্টে প্রাপকের অ্যাকাউন্ট, পরিমাণ এবং সম্পূর্ণ ট্রানজ্যাকশন আইডি মিলিয়ে নিন। একই আইডি একবারই অনুমোদিত হবে।</p>';
    if (isset($_GET['done'])) echo '<div class="notice notice-info"><p>অর্ডারের বর্তমান অবস্থা নিচে দেখুন।</p></div>';
    echo '<form method="get" class="ssba-row"><input type="hidden" name="post_type" value="'.CPT.'"><input type="hidden" name="page" value="ssb-orders"><select name="state"><option value="">সব অবস্থা</option>';
    foreach (STATES as $key=>$name) echo '<option value="'.$key.'" '.selected($state,$key,false).'>'.$name.'</option>';
    echo '</select><input name="q" value="'.esc_attr($term).'" placeholder="অর্ডার বা লেনদেন আইডি"><button class="button">খুঁজুন</button></form>';
    echo '<div style="overflow:auto"><table class="widefat striped"><thead><tr><th>অর্ডার</th><th>পাঠক</th><th>বিবরণ</th><th>লেনদেন</th><th>অবস্থা</th><th>ব্যবস্থা</th></tr></thead><tbody>';
    foreach ($orders as $o) {
        $u=get_userdata($o->uid);
        $manual=isset(LOCAL[$o->gateway]);
        echo '<tr><td>#'.(int)$o->id.($o->sandbox?' · TEST':'').'<br>'.esc_html(get_date_from_gmt($o->created,'Y-m-d H:i')).'</td><td>'.esc_html($u?$u->user_email:'—').'</td><td>'.esc_html($o->book?(get_the_title($o->book)?:'বই #'.$o->book):TYPES[$o->kind]).'<br><b>'.esc_html(money($o->amount,$o->currency)).'</b></td><td>'.esc_html((LOCAL+ONLINE)[$o->gateway]).'<br><code>'.esc_html($o->txn?:$o->remote_id).'</code>';
        if (!$manual && $o->proof) echo '<br>'.esc_html($o->proof);
        echo '</td><td>'.esc_html(STATES[$o->state]).($o->reviewer?'<br>Admin #'.(int)$o->reviewer:'').'</td><td>';
        if ($o->state==='pending' || ($o->state==='paid' && $o->book)) {
            form_start('ssb_review','ssb_review_'.$o->ref);
            echo '<input type="hidden" name="ref" value="'.esc_attr($o->ref).'">';
            if ($o->state==='pending' && $manual) echo '<label><input type="checkbox" name="checked" value="1"> টাকা মিলেছে</label><br><button class="button button-primary" name="op" value="approve">অনুমোদন</button> <button class="button" name="op" value="reject">বাতিল</button>';
            elseif ($o->state==='pending') echo '<button class="button" name="op" value="sync">গেটওয়ে যাচাই</button>';
            else echo '<details><summary>অ্যাক্সেস প্রত্যাহার</summary><label><input type="checkbox" name="checked" value="1"> নিশ্চিত (রিফান্ড নয়)</label><button class="button" name="op" value="revoke">প্রত্যাহার</button></details>';
            echo '</form>';
        }
        echo '</td></tr>';
    }
    if (!$orders) echo '<tr><td colspan="6">কোনো অর্ডার পাওয়া যায়নি।</td></tr>';
    echo '</tbody></table></div><p>'.wp_kses_post(paginate_links(['base'=>add_query_arg('paged','%#%'),'format'=>'','current'=>$page,'total'=>ceil($count/25)])).'</p></div>';
}
add_action('admin_post_ssb_review',static function(){
    global $wpdb;
    $ref=input('ref'); guard('ssb_review_'.$ref,true);
    $o=order($ref);
    if (!$o) stop('অর্ডার পাওয়া যায়নি।');
    $op=input('op');
    $admin=get_current_user_id();
    $manual=isset(LOCAL[$o->gateway]);
    if ($op==='sync' && !$manual) sync_order($o);
    elseif ($op==='approve' && $manual && input('checked')==='1') {
        if (!settle($o,$o->txn,'',$admin)) stop('অনুমোদন হয়নি। একই লেনদেন আগে অনুমোদিত হয়েছে কি না এবং অর্ডারের অবস্থা যাচাই করুন।');
    } elseif ($op==='reject' && $manual && input('checked')!=='1') {
        if ($wpdb->update(table(),['state'=>'rejected','reviewer'=>$admin],['id'=>$o->id,'state'=>'pending'])===1)
            mail_user($o,'সংশয় • পেমেন্ট যাচাই হয়নি','লেনদেন মেলেনি। টাকা পাঠিয়ে থাকলে আবার টাকা না পাঠিয়ে পরিচালকের সঙ্গে যোগাযোগ করুন।');
    } elseif ($op==='revoke' && $o->book && input('checked')==='1') {
        $wpdb->update(table(),['state'=>'revoked','reviewer'=>$admin],['id'=>$o->id,'state'=>'paid']);
    } else stop('অনুমোদনের জন্য টাকা মিলেছে বেছে নিন। বাতিল করতে টিক সরান। প্রত্যাহারের জন্য নিশ্চিত করুন।');
    go(backend('orders').'&done=1');
});
