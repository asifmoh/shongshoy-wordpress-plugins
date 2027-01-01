<?php
namespace Shongshoy\Books;
defined('ABSPATH') || exit;
const SHORTCODES=['shongshoy_books'=>'all','ssb_donate'=>'donate','ssb_library'=>'library','ssb_book'=>'book','ssb_catalog'=>'catalog'];
add_action('template_redirect',static function(){
    if (!is_singular()) return;
    $p=get_queried_object();
    foreach (SHORTCODES as $tag=>$scope) if ($p && has_shortcode($p->post_content??'',$tag)) { private_page();break; }
});
add_action('wp_enqueue_scripts',static function(){
    wp_register_style('ssb-ui',plugins_url('assets/shop.css',MAIN),[],VERSION);
    if (!is_singular()) return;
    $p=get_queried_object();
    foreach (SHORTCODES as $tag=>$scope) if ($p && has_shortcode($p->post_content??'',$tag)) {wp_enqueue_style('ssb-ui');break;}
});
foreach (SHORTCODES as $tag=>$scope) add_shortcode($tag,__NAMESPACE__.'\render');
function tab_url($tab,$extra=[],$page=null) {
    return add_query_arg(['ssb_tab'=>$tab]+$extra,$page?:home_page()).'#ssb-main';
}
function render($atts,$content,$tag) {
    if (is_feed() || (defined('REST_REQUEST') && REST_REQUEST)) return '';
    private_page();
    wp_enqueue_style('ssb-ui');
    $scope=SHORTCODES[$tag];
    $s=settings();
    $tabs=['catalog'=>'বই'];
    if ($s['donate']) $tabs+=['once'=>'এককালীন অনুদান','monthly'=>'মাসিক অনুদান'];
    $tabs['library']='আমার পাঠাগার';
    if ($scope==='donate') $tabs=array_intersect_key($tabs,['once'=>true,'monthly'=>true]);
    if (!$tabs) return '';
    $tab=input('ssb_tab',$_GET);
    if (!isset($tabs[$tab])) $tab=array_key_first($tabs);
    if ($scope!=='all' && $scope!=='donate') $tab=$scope;
    $page=get_permalink(get_queried_object_id())?:home_page();
    $book=$scope==='book'?absint($atts['id']??0):absint(input('ssb_title',$_GET));
    ob_start();
    echo '<div class="ssb-store" lang="bn" dir="ltr">';
    if ($scope==='all' || $scope==='donate') {
        echo '<nav class="ssb-tabs" aria-label="সংশয় বুকস">';
        foreach ($tabs as $k=>$label) echo '<a '.($tab===$k?'aria-current="page"':'').' href="'.esc_url(tab_url($k,[],$page)).'">'.$label.'</a>';
        echo '</nav>';
    }
    echo '<div class="ssb-main" id="ssb-main">';
    if ($tab==='library') library_view();
    elseif ($tab==='book' || $tab==='catalog') {
        if ($book || $scope==='book') {
            if ($scope!=='book') echo '<a class="ssb-back" href="'.esc_url(tab_url('catalog',[],$page)).'">← সব বই</a>';
            book_view($book,$page);
        } else catalogue($page);
    } else {
        echo '<div class="ssb-panel"><h2>'.esc_html($tabs[$tab]).'</h2><p>'.($tab==='monthly'?'সংশয়ের প্রকাশনা ও গবেষণায় প্রতি মাসে সহায়তা করুন।':'সংশয়ের প্রকাশনা ও গবেষণায় আপনার পছন্দের পরিমাণ অনুদান দিন।').'</p>';
        payment_view($tab,0,$page);
        echo '</div>';
    }
    echo '</div></div>';
    return ob_get_clean();
}
function cover($id) {
    $thumb=get_the_post_thumbnail($id,'medium',['class'=>'ssb-cover','loading'=>'lazy']);
    if ($thumb) echo $thumb;
    else echo '<div class="ssb-cover ssb-paper" aria-hidden="true"><span>'.esc_html(get_the_title($id)).'</span><small>সংশয়</small></div>';
}
function prices($id) {
    $p=[];
    foreach (['BDT','EUR'] as $currency) if ($amount=price($id,$currency)) $p[]=money($amount,$currency);
    echo '<strong class="ssb-cost">'.esc_html(implode(' · ',$p)).'</strong>';
}
function catalogue($page) {
    $current=max(1,absint(input('ssb_p',$_GET)));
    $q=new \WP_Query(['post_type'=>CPT,'post_status'=>'publish','posts_per_page'=>12,'paged'=>$current,'ignore_sticky_posts'=>true,'no_found_rows'=>false,'has_password'=>false]);
    if (!$q->posts) {echo '<p class="ssb-info">এখনও কোনো বই প্রকাশিত হয়নি।</p>';return;}
    echo '<div class="ssb-grid">';
    foreach ($q->posts as $p) {
        $id=$p->ID;
        $owned=owns(get_current_user_id(),$id);
        $url=tab_url('catalog',['ssb_title'=>$id],$page);
        $types=array_unique(array_column(editions($id),'ext'));
        echo '<a class="ssb-card" href="'.esc_url($url).'"><div class="ssb-art">';cover($id);echo '</div><div class="ssb-meta"><h3 dir="auto">'.esc_html($p->post_title).'</h3><span class="ssb-minor">'.esc_html(strtoupper(implode(' + ',$types))).'</span>';
        if (!$owned) prices($id);
        echo '<span class="ssb-link">'.($owned?'বই পড়ুন':'বিস্তারিত দেখুন').' →</span></div></a>';
    }
    echo '</div><div class="ssb-move">';
    if ($current>1) echo '<a href="'.esc_url(tab_url('catalog',['ssb_p'=>$current-1],$page)).'">← আগের পাতা</a>';
    if ($current<$q->max_num_pages) echo '<a href="'.esc_url(tab_url('catalog',['ssb_p'=>$current+1],$page)).'">পরের পাতা →</a>';
    echo '</div>';
}
function book_view($id,$page) {
    $p=get_post($id);
    if (!$id || !$p || $p->post_type!==CPT || $p->post_status!=='publish' || $p->post_password) { echo '<p>বইটি পাওয়া যায়নি।</p>';return; }
    echo '<div class="ssb-panel"><div class="ssb-intro"><div>';cover($id);
    echo '</div><div><h2 dir="auto">'.esc_html($p->post_title).'</h2>';
    $owned=owns(get_current_user_id(),$id);
    if (!$owned) prices($id);
    $files=editions($id);
    if (!$owned && $files) {
        echo '<p>একবার কিনলেই সব সংস্করণ পাবেন।</p><div class="ssb-tags">';
        foreach ($files as $f) echo '<span>'.esc_html($f['label'].' · '.strtoupper($f['ext'])).'</span>';
        echo '</div>';
    }
    echo '</div></div>';
    if ($p->post_content) echo '<div dir="auto" class="ssb-summary">'.wp_kses_post(wpautop($p->post_content)).'</div>';
    if (!$files) echo '<p class="ssb-info">বইটির ফাইল এখনও যুক্ত হয়নি।</p>';
    elseif ($owned) reading_links($id);
    else payment_view('book',$id,$page);
    echo '</div>';
}
function login_links($return) {
    echo '<div class="ssb-login"><p>কেনাকাটা, অনুদান ও পাঠাগারের জন্য আপনার অ্যাকাউন্টে লগইন করুন।</p><a class="ssb-btn" href="'.esc_url(wp_login_url($return)).'">লগইন করুন</a>';
    if (get_option('users_can_register')) echo ' <a class="ssb-link" href="'.esc_url(wp_registration_url()).'">নতুন অ্যাকাউন্ট খুলুন</a>';
    echo '</div>';
}
function payment_view($kind,$book,$page) {
    $s=settings();
    $methods=available($kind,$book);
    if ($s['note']) echo '<p class="ssb-info">'.nl2br(esc_html($s['note'])).'</p>';
    if (!$methods) {echo '<p class="ssb-info">বর্তমানে পেমেন্ট নেওয়া হচ্ছে না।</p>';return;}
    if (!is_user_logged_in()) {
        login_links($book?tab_url('catalog',['ssb_title'=>$book],$page):tab_url($kind,[],$page));return;
    }
    if ($book) {
        global $wpdb;
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM ".table()." WHERE book=%d AND uid=%d AND state='pending' AND sandbox=0 AND txn<>'' LIMIT 1",$book,get_current_user_id()))) {
            echo '<p class="ssb-info">আগের পেমেন্টটি যাচাই করা হচ্ছে। আবার টাকা পাঠাবেন না।</p>';return;
        }
    }
    echo '<h3 class="ssb-choose">পেমেন্ট পদ্ধতি বেছে নিন</h3>';
    foreach ($methods as $key=>$name) {
        $local=isset(LOCAL[$key]);
        $cur=$local?'BDT':'EUR';
        $monthly=$kind==='monthly';
        $fixed=$book?price($book,$cur):($monthly && $key==='paypal'?$s['plan_amount']:0);
        $amount=$fixed?money($fixed,$cur):($local?'৳ BDT':'€ EUR');
        echo '<details class="ssb-method ssb-'.$key.'"><summary><span>'.esc_html($name).(!$local && $s['test']?' (TEST)':'').'</span><b>'.esc_html($amount).'</b></summary>';
        $submission=wp_generate_uuid4();
        form_start('ssb_submit',submit_nonce($submission,$kind,$book,$key));
        foreach (['submission'=>$submission,'gateway'=>$key,'kind'=>$kind,'book'=>$book] as $k=>$v) echo '<input type="hidden" name="'.$k.'" value="'.esc_attr($v).'">';
        if (!$fixed) echo '<label>অনুদানের পরিমাণ ('.($local?'৳':'€').')<input required type="text" name="amount" maxlength="9" inputmode="decimal" placeholder="'.($local?'যেমন ৫০০':'যেমন 5.00').'"></label>';
        else echo '<input type="hidden" name="amount" value="'.esc_attr(decimal($fixed)).'">';
        if ($local) {
            echo '<p>'.esc_html($s[$key.'_label']).' করুন এই নম্বরে</p><strong class="ssb-number" dir="ltr">'.esc_html($s[$key]).'</strong><p>টাকা পাঠিয়ে রসিদের আইডি দিন। যাচাইয়ের পর ইমেইলে জানানো হবে। PIN বা OTP দেবেন না।</p><label>ট্রানজ্যাকশন আইডি (TrxID)<input name="txn" required autocomplete="off" minlength="5" maxlength="60" type="text"></label>';
        } else echo '<p>'.($key==='stripe'?'Stripe':'PayPal').'-এর পেমেন্ট পেজে তথ্য দিন।</p>';
        if ($monthly) echo '<label class="ssb-consent"><input type="checkbox" required name="consent" value="yes"><span>'.($local?'প্রতি মাসে ইমেইলে স্মরণবার্তা চাই। স্বয়ংক্রিয়ভাবে টাকা কাটা হবে না।':'বাতিল না করা পর্যন্ত প্রতি মাসে এই পরিমাণ স্বয়ংক্রিয়ভাবে পরিশোধে সম্মত।').'</span></label>';
        echo '<button type="submit" class="ssb-btn">'.($local?'যাচাইয়ের জন্য জমা দিন':($monthly?'মাসিক অনুদান চালু করুন':'পেমেন্ট করুন')).'</button></form></details>';
    }
}
function reading_links($book) {
    $files=editions($book);
    if (!$files) echo '<p>ফাইল পাওয়া যায়নি। সাইটের পরিচালকের সঙ্গে যোগাযোগ করুন।</p>';
    foreach ($files as $f) {
        echo '<div class="ssb-file"><div><strong>'.esc_html($f['label']).'</strong><small>'.esc_html(strtoupper($f['ext']).' · '.size_format($f['size'],1)).'</small></div><div class="ssb-actions">';
        if ($f['ext']==='pdf' || (class_exists('DOMDocument')&&class_exists('ZipArchive'))) echo '<a class="ssb-btn" target="_blank" rel="noopener" href="'.esc_url(file_url($book,$f,true)).'">পড়ুন ↗</a>';
        echo '<a class="ssb-link" href="'.esc_url(file_url($book,$f)).'">ডাউনলোড</a></div></div>';
    }
}
function order_button($o,$op,$title) {
    form_start('ssb_manage','ssb_manage_'.$o->ref);
    echo '<input type="hidden" name="ref" value="'.esc_attr($o->ref).'"><button type="submit" class="ssb-link" name="op" value="'.$op.'">'.esc_html($title).'</button></form>';
}
function library_view() {
    if (!is_user_logged_in()) {login_links(tab_url('library'));return;}
    $notices=['pending'=>'লেনদেন যাচাইয়ের অপেক্ষায় আছে। আবার টাকা পাঠাবেন না।','duplicate'=>'এই অনুরোধ বা লেনদেন আগেই জমা দিয়েছেন।','paid'=>'নিচের তালিকায় আপনার পেমেন্টের অবস্থা দেখুন।','waiting'=>'পেমেন্ট নিশ্চিত হয়নি। টাকা কাটা গেলে আবার না দিয়ে নিচে অবস্থা যাচাই করুন।','cancel'=>'পেমেন্ট পেজ থেকে ফিরে এসেছেন। অর্ডারের অবস্থা নিচে দেখুন।','stopped'=>'মাসিক স্মরণবার্তা বন্ধ হয়েছে।'];
    $notice=$notices[input('ssb_msg',$_GET)]??'';
    if ($notice) echo '<p class="ssb-info">'.esc_html($notice).'</p>';
    $orders=user_orders(get_current_user_id());
    $seen=[];
    foreach ($orders as $o) {
        if ($o->state!=='paid' || $o->sandbox || !$o->book || isset($seen[$o->book]) || get_post_type($o->book)!==CPT) continue;
        $seen[$o->book]=1;
        echo '<div class="ssb-panel"><h3>'.esc_html(get_the_title($o->book)).'</h3>';
        reading_links($o->book);
        echo '</div>';
    }
    if (!$seen) echo '<p class="ssb-info">কেনা বই এখানে পাওয়া যাবে।</p>';
    if (!$orders) return;
    echo '<div class="ssb-panel"><h3>অর্ডার ও অনুদান</h3>';
    foreach ($orders as $o) {
        $title=$o->book?(get_the_title($o->book)?:'বই #'.$o->book):TYPES[$o->kind];
        echo '<div class="ssb-file"><div><strong>'.esc_html($title).'</strong><small>'.esc_html('#'.$o->id.' · '.get_date_from_gmt($o->created,'d/m/Y').' · '.(LOCAL+ONLINE)[$o->gateway].($o->sandbox?' · TEST':'')).'</small></div><div><b>'.esc_html(money($o->amount,$o->currency)).'</b> · '.esc_html(STATES[$o->state]);
        if ($o->state==='pending' && $o->remote_id) order_button($o,'sync','পেমেন্ট যাচাই করুন');
        if ($o->remind_at) order_button($o,'stop','স্মরণবার্তা বন্ধ করুন');
        if ($o->kind==='monthly' && $o->state==='paid') {
            if ($o->remote_id) echo '<small>প্রথম পেমেন্টের রেকর্ড। পরবর্তী কিস্তি ও বর্তমান অবস্থা গেটওয়েতে দেখুন।</small>';
            if ($o->gateway==='stripe' && $o->customer) order_button($o,'portal','Stripe-এ পরিচালনা বা বাতিল');
            if ($o->gateway==='paypal') echo '<br><a class="ssb-link" href="'.esc_url($o->sandbox?'https://www.sandbox.paypal.com/myaccount/autopay/':'https://www.paypal.com/myaccount/autopay/').'">PayPal-এ পরিচালনা বা বাতিল</a>';
        }
        echo '</div></div>';
    }
    echo '</div>';
}
