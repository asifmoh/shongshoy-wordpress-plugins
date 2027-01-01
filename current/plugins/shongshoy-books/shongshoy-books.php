<?php
/**
 * Plugin Name: Shongshoy Books & Support
 * Description: বই বিক্রি, ব্যক্তিগত পাঠাগার, এককালীন ও মাসিক অনুদান। বিকাশ, নগদ, রকেট, Stripe ও PayPal।
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * Author: Shongshoy
 * License: GPL-2.0-or-later
 * Text Domain: shongshoy-books
 */
namespace Shongshoy\Books;
defined('ABSPATH') || exit;
const VERSION = '1.0.0';
const MAIN = __FILE__;
const CPT = 'ssb_book';
const LOCAL = ['bkash'=>'বিকাশ','nagad'=>'নগদ','rocket'=>'রকেট'];
const ONLINE = ['stripe'=>'ক্রেডিট / ডেবিট কার্ড','paypal'=>'PayPal'];
const TYPES = ['book'=>'বই','once'=>'এককালীন অনুদান','monthly'=>'মাসিক অনুদান'];
const STATES = ['pending'=>'যাচাই বাকি','paid'=>'পরিশোধিত','rejected'=>'বাতিল','revoked'=>'অ্যাক্সেস প্রত্যাহার','failed'=>'অসম্পূর্ণ'];
foreach (['files','orders','payments','admin','front'] as $module) {
    require_once __DIR__ . '/includes/' . $module . '.php';
}
function table($name='orders') {
    global $wpdb;
    return $wpdb->prefix.'ssb_'.$name;
}
function install() {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $orders=table();
    $parts=table('parts');
    dbDelta("CREATE TABLE $orders (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        ref varchar(40) NOT NULL,
        uid bigint(20) unsigned NOT NULL,
        book bigint(20) unsigned NOT NULL DEFAULT 0,
        kind varchar(12) NOT NULL,
        gateway varchar(12) NOT NULL,
        currency varchar(3) NOT NULL,
        amount bigint(20) unsigned NOT NULL,
        state varchar(12) NOT NULL DEFAULT 'pending',
        sandbox tinyint(1) NOT NULL DEFAULT 0,
        txn varchar(100) NOT NULL DEFAULT '',
        proof varchar(150) DEFAULT NULL,
        remote_id varchar(150) DEFAULT NULL,
        plan varchar(100) NOT NULL DEFAULT '',
        customer varchar(100) NOT NULL DEFAULT '',
        created datetime NOT NULL,
        settled datetime DEFAULT NULL,
        reviewer bigint(20) unsigned NOT NULL DEFAULT 0,
        remind_at bigint(20) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY ref (ref),
        UNIQUE KEY proof (proof),
        UNIQUE KEY remote_id (remote_id),
        KEY owns (uid,book,state),
        KEY reminders (remind_at)
    ) $charset;");
    dbDelta("CREATE TABLE $parts (
        file_id varchar(36) NOT NULL,
        seq int unsigned NOT NULL,
        payload mediumtext NOT NULL,
        PRIMARY KEY  (file_id,seq)
    ) $charset;");
    if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->esc_like($orders)))!==$orders ||
        $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->esc_like($parts)))!==$parts) {
        wp_die('Shongshoy Books could not create its database tables. Check database permissions.');
    }
    update_option('ssb_ver',VERSION,false);
    if (!wp_next_scheduled('ssb_daily')) wp_schedule_event(time()+300,'daily','ssb_daily');
}
register_activation_hook(MAIN,__NAMESPACE__.'\\install');
register_deactivation_hook(MAIN,static function(){
    wp_clear_scheduled_hook('ssb_daily');
    wp_unschedule_hook('ssb_sync');
});
add_action('init',static function(){
    if (get_option('ssb_ver')!==VERSION) install();
    register_post_type(CPT,[
        'labels'=>['name'=>'সংশয় বুকস','singular_name'=>'বই','add_new'=>'নতুন বই','add_new_item'=>'নতুন বই','edit_item'=>'বই সম্পাদনা','all_items'=>'সব বই','not_found'=>'এখনও বই যোগ করা হয়নি।'],
        'public'=>false,'show_ui'=>true,'show_in_menu'=>true,'show_in_rest'=>false,
        'menu_icon'=>'dashicons-book-alt','supports'=>['title','editor','thumbnail'],
        'capabilities'=>array_fill_keys(['edit_post','read_post','delete_post','edit_posts','edit_others_posts','delete_posts','publish_posts','read_private_posts','create_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts'],'manage_options'),
        'map_meta_cap'=>false,'delete_with_user'=>false,
    ]);

});
function settings() {
    $s=(array)get_option('ssb_options',[]);
    $s+=['test'=>1,'stripe'=>0,'paypal'=>0,'donate'=>1,'page'=>0,'note'=>'','plan'=>'','plan_amount'=>0];
    foreach (LOCAL as $key=>$v) $s+=[$key=>'',$key.'_label'=>'Payment'];
    foreach (['stripe_key','stripe_hook','paypal_client','paypal_secret'] as $key) {
        $constant='SSB_'.strtoupper($key);
        $s[$key]=defined($constant)?constant($constant):($s[$key]??'');
    }
    return $s;
}
function input($key,$source=null) {
    $v=($source??$_POST)[$key]??'';
    return is_string($v)?trim(sanitize_text_field(wp_unslash($v))):'';
}
function digits($s) {return strtr($s,['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']);}
function bn($s) {return strtr((string)$s,['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯']);}
function cents($s) {
    $s=digits(trim((string)$s));
    if (!preg_match('/^([0-9]{1,6})(?:[.,]([0-9]{1,2}))?$/D',$s,$m)) return 0;
    return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
}
function decimal($n) {return sprintf('%d.%02d',intdiv((int)$n,100),(int)$n%100);}
function money($n,$currency) {
    $t=number_format($n/100,$n%100?2:0,'.',',');
    return $currency==='BDT'?'৳'.bn($t):'€'.$t;
}
function price($book,$cur) {return (int)get_post_meta($book,'_ssb_'.$cur,true);}
function home_page() {
    $p=(int)settings()['page'];
    return ($p && get_post_status($p)==='publish' && get_post_type($p)==='page')?get_permalink($p):home_url('/');
}
function stop($msg,$status=400) {
    wp_die(esc_html($msg),'সংশয় বুকস',['response'=>$status,'back_link'=>true]);
}
function go($url) {wp_safe_redirect($url,303); exit;}
function private_page() {
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
    if (!headers_sent()) {
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        header('Referrer-Policy: same-origin');
    }
}
function form_start($action,$nonce) {
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr($action).'">';
    echo '<input type="hidden" name="ssb_token" value="'.esc_attr(wp_create_nonce($nonce)).'">';
}
function guard($action,$admin=false) {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !is_user_logged_in() || ($admin&&!current_user_can('manage_options')) || !wp_verify_nonce(input('ssb_token'),$action)) stop('অনুমতি নেই। পৃষ্ঠাটি রিফ্রেশ করে আবার চেষ্টা করুন।',403);
}
