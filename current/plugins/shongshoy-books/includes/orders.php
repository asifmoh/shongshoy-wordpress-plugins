<?php
namespace Shongshoy\Books;
defined('ABSPATH') || exit;
function owns($uid,$book) {
    global $wpdb;
    return $uid && $book && (bool)$wpdb->get_var($wpdb->prepare("SELECT id FROM ".table()." WHERE uid=%d AND book=%d AND kind='book' AND state='paid' AND sandbox=0 LIMIT 1",$uid,$book));
}
function order($ref) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.table().' WHERE ref=%s',$ref));
}
function user_orders($uid) {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare('SELECT * FROM '.table().' WHERE uid=%d ORDER BY id DESC',$uid));
}
function available($kind,$book=0) {
    $s=settings();
    $methods=[];
    if (!isset(TYPES[$kind]) || ($kind!=='book'&&!$s['donate'])) return [];
    if ($kind!=='book'||price($book,'BDT')>0) foreach (LOCAL as $key=>$name) {
        if ($s[$key]!=='') $methods[$key]=$name;
    }
    if ($kind==='book' && price($book,'EUR')<50) return $methods;
    if (($s['test'] && !current_user_can('manage_options')) || (!$s['test']&&!is_ssl())) return $methods;
    if ($s['stripe'] && str_starts_with($s['stripe_key'],$s['test']?'sk_test_':'sk_live_')) $methods['stripe']=ONLINE['stripe'];
    if ($s['paypal'] && $s['paypal_client'] && $s['paypal_secret'] && ($kind!=='monthly'||($s['plan'] && $s['plan_amount']>=50))) $methods['paypal']=ONLINE['paypal'];
    return $methods;
}
// Bind the displayed checkout to this user, merchant, amount (where fixed) and a single submission ID.
function submit_nonce($ref,$kind,$book,$gateway) {
    $s=settings();
    $local=isset(LOCAL[$gateway]);
    $fixed=$book ? price($book,$local?'BDT':'EUR') : (($kind==='monthly' && $gateway==='paypal')?$s['plan_amount']:0);
    $merchant=$local?$s[$gateway]:[$s['test'],$gateway==='paypal'?$s['paypal_client']:$s['stripe_key'],$s['plan']];
    return 'ssb_submit_'.hash('sha256',wp_json_encode([$ref,$kind,$book,$gateway,$fixed,$merchant]));
}
function new_order($book,$kind,$gateway,$amount,$txn='',$request_id='') {
    global $wpdb;
    $s=settings();
    $uid=get_current_user_id();
    $ref=$request_id?:wp_generate_uuid4();
    $manual=isset(LOCAL[$gateway]);
    $data=['ref'=>$ref,'uid'=>$uid,'book'=>$book,'kind'=>$kind,'gateway'=>$gateway,
        'currency'=>$manual?'BDT':'EUR','amount'=>$amount,'txn'=>$txn,'sandbox'=>!$manual && $s['test']?1:0,
        'created'=>current_time('mysql',true),'plan'=>$kind==='monthly' && $gateway==='paypal'?$s['plan']:''];
    if (!$wpdb->insert(table(),$data)) stop('অর্ডার তৈরি হয়নি। আবার চেষ্টা করুন।',500);
    return order($ref);
}
function mail_user($o,$subject,$message) {
    $u=get_userdata($o->uid);
    if (!$u || $o->sandbox) return;
    wp_mail($u->user_email,$subject,$message."\n\n".'অর্ডার #'.$o->id.' · '.money($o->amount,$o->currency)."\n".add_query_arg('ssb_tab','library',home_page()));
}
function next_month() {
    $now=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
    $first=$now->modify('first day of next month');
    return $first->setDate((int)$first->format('Y'),(int)$first->format('m'),min((int)$first->format('t'),(int)$now->format('d')))->getTimestamp();
}
// Atomic pending -> paid. Unique verified proofs stop a transaction paying twice.
function settle($o,$proof,$customer='',$reviewer=0) {
    global $wpdb;
    if (!$o || $o->state!=='pending'||!$proof) return false;
    $remind=isset(LOCAL[$o->gateway]) && $o->kind==='monthly';
    $prev=$wpdb->suppress_errors(true);
    $ok=$wpdb->update(table(),['state'=>'paid','proof'=>$o->gateway.':'.$proof,'settled'=>current_time('mysql',true),
        'reviewer'=>$reviewer,'customer'=>$customer,'remind_at'=>$remind?next_month():0],['id'=>$o->id,'state'=>'pending']);
    $wpdb->suppress_errors($prev);
    if ($ok!==1) return false;
    if ($remind) $wpdb->query($wpdb->prepare("UPDATE ".table()." SET remind_at=0 WHERE uid=%d AND id<>%d AND remind_at>0",$o->uid,$o->id));
    mail_user($o,'সংশয় • পেমেন্ট নিশ্চিত',$o->book?'আপনার বইটি পাঠাগারে যোগ হয়েছে। লগইন করে সব সংস্করণ পড়তে পারবেন।':'অনুদানের জন্য ধন্যবাদ।'.($remind?' পরের মাসে একটি ইমেইল পাবেন। পাঠাগার থেকে স্মরণবার্তা বন্ধ করতে পারবেন।':''));
    return true;
}
function library_url($notice='') {
    return add_query_arg(['ssb_tab'=>'library','ssb_msg'=>$notice],home_page());
}
add_action('admin_post_ssb_submit',static function(){
    global $wpdb;
    $request_id=input('submission');
    if (!wp_is_uuid($request_id,4)) stop('পেমেন্ট পৃষ্ঠাটি রিফ্রেশ করুন।');
    $uid=get_current_user_id();
    $kind=input('kind');
    $book=$kind==='book'?absint(input('book')):0;
    $gateway=input('gateway');
    if (!isset(available($kind,$book)[$gateway])) stop('এই পেমেন্ট পদ্ধতি আপাতত চালু নেই।');
    guard(submit_nonce($request_id,$kind,$book,$gateway));
    if (order($request_id)) go(library_url('duplicate'));
    if ($kind==='book') {
        if (!$book || get_post_type($book)!==CPT || get_post_status($book)!=='publish' || !editions($book)) stop('এই বইটি এখন কেনা যাচ্ছে না।');
        if (owns($uid,$book)) go(library_url());
        $existing=$wpdb->get_var($wpdb->prepare("SELECT id FROM ".table()." WHERE book=%d AND uid=%d AND state='pending' AND sandbox=0 AND txn<>'' LIMIT 1",$book,$uid));
        if ($existing) go(library_url('pending'));
    }
    $manual=isset(LOCAL[$gateway]);
    $amount=$book?price($book,$manual?'BDT':'EUR'):cents(input('amount'));
    if ($amount<($manual?100:50) || $amount>99999999) stop('টাকার পরিমাণ সঠিক নয়।');
    if ($kind==='monthly' && (input('consent')!=='yes'||($gateway==='paypal' && $amount!==(int)settings()['plan_amount']))) stop('মাসিক পেমেন্টের শর্ত ও পরিমাণ যাচাই করুন।');
    $txn='';
    if ($manual) {
        $txn=strtoupper(digits(input('txn')));
        if (!preg_match('/^[A-Z0-9-]{5,60}$/D',$txn)) stop('সঠিক ট্রানজ্যাকশন আইডি লিখুন।');
        $dup=$wpdb->get_var($wpdb->prepare("SELECT id FROM ".table()." WHERE uid=%d AND gateway=%s AND txn=%s AND state IN ('paid','pending','revoked')",$uid,$gateway,$txn));
        if ($dup) go(library_url('duplicate'));
    }
    $recent=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM ".table()." WHERE uid=%d AND created>%s",$uid,gmdate('Y-m-d H:i:s',time()-600)));
    if ($recent>=12) stop('কিছুক্ষণ পরে আবার চেষ্টা করুন।',429);
    $o=new_order($book,$kind,$gateway,$amount,$txn,$request_id);
    if ($manual) {
        $link=admin_url('edit.php?post_type='.CPT.'&page=ssb-orders');
        wp_mail(get_option('admin_email'),'সংশয় • পেমেন্ট যাচাই বাকি #'.$o->id,'মার্চেন্ট অ্যাকাউন্টের তথ্য মিলিয়ে অনুমোদন করুন।'."\n".$link);
        go(library_url('pending'));
    }
    try {
        $session=create_session($o);
        if (!$wpdb->update(table(),['remote_id'=>$session['id']],['id'=>$o->id,'state'=>'pending'])) throw new \RuntimeException();
    } catch (\Throwable $e) {
        $wpdb->update(table(),['state'=>'failed'],['id'=>$o->id,'state'=>'pending']);
        stop('পেমেন্ট পেজ খোলা যায়নি। গেটওয়ের সেটিংস, প্ল্যান ও সংযোগ যাচাই করুন।',502);
    }
    foreach ([180,900,4500,43200] as $seconds) wp_schedule_single_event(time()+$seconds,'ssb_sync',[$o->ref,$seconds]);
    wp_redirect($session['url'],303);
    exit;
});
add_action('ssb_sync',static function($ref,$delay){
    $o=order($ref);
    if ($o && $o->state==='pending') sync_order($o);
},10,2);
add_action('admin_post_ssb_return',static function(){
    private_page();
    $o=order(input('ref',$_GET));
    if (!$o || (int)$o->uid!==get_current_user_id()) stop('এই অর্ডারটি পাওয়া যায়নি।',403);
    if ($o->state==='pending') sync_order($o);
    go(library_url(order($o->ref)->state==='paid'?'paid':'waiting'));
});
add_action('admin_post_nopriv_ssb_return',static function(){go(wp_login_url(library_url('waiting')));});
add_action('admin_post_ssb_manage',static function(){
    global $wpdb;
    $o=order(input('ref'));
    if (!$o || (int)$o->uid!==get_current_user_id()) stop('অনুমতি নেই।',403);
    guard('ssb_manage_'.$o->ref);
    $op=input('op');
    if ($op==='stop') {
        $wpdb->update(table(),['remind_at'=>0],['id'=>$o->id,'uid'=>get_current_user_id()]);
        go(library_url('stopped'));
    }
    if ($op==='portal' && $o->state==='paid' && $o->gateway==='stripe' && $o->kind==='monthly' && $o->customer && (int)$o->sandbox===(int)settings()['test']) {
        try {
            $portal=stripe_request('billing_portal/sessions',['customer'=>$o->customer,'return_url'=>library_url()]);
            $url=verified_url($portal['url']??'',['billing.stripe.com']);
            wp_redirect($url,303); exit;
        } catch (\Throwable $e) {stop('Stripe পোর্টাল খোলা যায়নি। সাইটের পরিচালকের সঙ্গে যোগাযোগ করুন।');}
    }
    if ($op==='sync' && $o->state==='pending') {
        if (!get_transient('ssb_check_'.$o->id)) {
            set_transient('ssb_check_'.$o->id,1,20);
            sync_order($o);
        }
        go(library_url(order($o->ref)->state==='paid'?'paid':'waiting'));
    }
    stop('অনুরোধ সঠিক নয়।');
});
add_action('ssb_daily',static function(){
    global $wpdb;
    if (!settings()['donate']) return;
    $due=$wpdb->get_results($wpdb->prepare("SELECT * FROM ".table()." WHERE state='paid' AND remind_at>0 AND remind_at<=%d ORDER BY remind_at LIMIT 250",time()));
    foreach ($due as $o) {
        if ($wpdb->update(table(),['remind_at'=>next_month()],['id'=>$o->id,'remind_at'=>$o->remind_at])===1) {
            mail_user($o,'সংশয় • মাসিক অনুদানের স্মরণবার্তা',"আপনার অনুরোধে এই স্মরণবার্তা। কোনো টাকা স্বয়ংক্রিয়ভাবে কাটা হয়নি। অনুদান দিতে এই লিংকে যান।\n".add_query_arg('ssb_tab','monthly',home_page())."\nস্মরণবার্তা বন্ধ করতে নিচের পাঠাগার লিংকে লগইন করুন।");
        }
    }
});
