<?php
namespace Shongshoy\Books;
defined('ABSPATH') || exit;

function verified_url($url,$allowed) {
    $parts=wp_parse_url($url);
    if (($parts['scheme']??'')!=='https' || !in_array($parts['host']??'',$allowed,true)
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || preg_match('/[\s\\\\]/',$url)) throw new \RuntimeException('Unexpected redirect');
    return $url;
}
function request_json($url,$headers,$body=null) {
    $args=['timeout'=>22,'redirection'=>0,'headers'=>$headers,'method'=>$body===null?'GET':'POST','sslverify'=>true];
    if ($body!==null) $args['body']=$body;
    $res=wp_remote_request($url,$args);
    if (is_wp_error($res) || (int)wp_remote_retrieve_response_code($res)<200 || (int)wp_remote_retrieve_response_code($res)>=300) throw new \RuntimeException('Gateway request failed');
    $data=json_decode(wp_remote_retrieve_body($res),true);
    if (!is_array($data)) throw new \RuntimeException('Gateway response invalid');
    return $data;
}
function stripe_request($path,$data=null,$idem='') {
    $s=settings();
    if (!str_starts_with($s['stripe_key'],$s['test']?'sk_test_':'sk_live_')) throw new \RuntimeException();
    $headers=['Authorization'=>'Bearer '.$s['stripe_key'],'Content-Type'=>'application/x-www-form-urlencoded'];
    if ($idem) $headers['Idempotency-Key']=$idem;
    return request_json('https://api.stripe.com/v1/'.$path,$headers,$data===null?null:http_build_query($data,'','&'));
}
function paypal_base() {return settings()['test']?'https://api-m.sandbox.paypal.com':'https://api-m.paypal.com';}
function paypal_request($path,$data=null,$idem='') {
    static $tokens=[];
    $s=settings();
    $base=paypal_base();
    $key=hash('sha256',$base.$s['paypal_client'].$s['paypal_secret']);
    if (empty($tokens[$key])) {
        $auth=base64_encode($s['paypal_client'].':'.$s['paypal_secret']);
        $token=request_json($base.'/v1/oauth2/token',['Authorization'=>'Basic '.$auth,'Content-Type'=>'application/x-www-form-urlencoded'],'grant_type=client_credentials');
        $tokens[$key]=$token['access_token']??'';
        if (!$tokens[$key]) throw new \RuntimeException();
    }
    $headers=['Authorization'=>'Bearer '.$tokens[$key],'Content-Type'=>'application/json','Prefer'=>'return=representation'];
    if ($idem) $headers['PayPal-Request-Id']=$idem;
    return request_json($base.'/'.$path,$headers,$data===null?null:wp_json_encode($data));
}
function paypal_amount($a,$o) {
    return ($a['currency_code']??'')===$o->currency && cents($a['value']??'')===(int)$o->amount;
}
function validate_plan($p,$o) {
    $cycle=$p['billing_cycles'][0]??[];
    return ($p['id']??'')===$o->plan && ($p['status']??'')==='ACTIVE' && count($p['billing_cycles']??[])===1
        && ($cycle['tenure_type']??'')==='REGULAR' && ($cycle['frequency']['interval_unit']??'')==='MONTH'
        && (int)($cycle['frequency']['interval_count']??0)===1 && (int)($cycle['total_cycles']??-1)===0
        && (float)($p['payment_preferences']['setup_fee']['value']??0)==0 && (float)($p['taxes']['percentage']??0)==0
        && paypal_amount($cycle['pricing_scheme']['fixed_price']??[],$o);
}
function create_session($o) {
    $return=add_query_arg(['action'=>'ssb_return','ref'=>$o->ref],admin_url('admin-post.php'));
    $cancel=library_url('cancel');
    $monthly=$o->kind==='monthly';
    // A neutral descriptor keeps reading choices out of payment-provider line items.
    $name=$o->book?'Shongshoy digital book #'.$o->book:($monthly?'Shongshoy monthly support':'Shongshoy support');
    if ($o->gateway==='stripe') {
        $price=['currency'=>'eur','unit_amount'=>(int)$o->amount,'product_data'=>['name'=>$name]];
        if ($monthly) $price['recurring']=['interval'=>'month'];
        $payload=['mode'=>$monthly?'subscription':'payment','payment_method_types'=>['card'],
            'client_reference_id'=>$o->ref,'success_url'=>$return,'cancel_url'=>$cancel,
            'metadata'=>['ssb_order'=>$o->ref],'line_items'=>[['quantity'=>1,'price_data'=>$price]]];
        if ($monthly) $payload['subscription_data']=['metadata'=>['ssb_order'=>$o->ref]];
        $session=stripe_request('checkout/sessions',$payload,$o->ref);
        $url=verified_url($session['url']??'',['checkout.stripe.com']);
    } elseif ($o->gateway==='paypal') {
        $ctx=['return_url'=>$return,'cancel_url'=>$cancel,'shipping_preference'=>'NO_SHIPPING'];
        if ($monthly) {
            $p=paypal_request('v1/billing/plans/'.rawurlencode($o->plan));
            if (!validate_plan($p,$o)) throw new \RuntimeException('Plan mismatch');
            $session=paypal_request('v1/billing/subscriptions',['plan_id'=>$o->plan,'custom_id'=>$o->ref,
                'application_context'=>$ctx+['user_action'=>'SUBSCRIBE_NOW']],$o->ref);
        } else {
            $session=paypal_request('v2/checkout/orders',['intent'=>'CAPTURE','purchase_units'=>[[
                'custom_id'=>$o->ref,'description'=>$name,'amount'=>['currency_code'=>'EUR','value'=>decimal($o->amount)]]],
                'payment_source'=>['paypal'=>['experience_context'=>$ctx+['user_action'=>'PAY_NOW']]]],$o->ref);
        }
        $target='';
        foreach (($session['links']??[]) as $link) if (in_array($link['rel']??'',['approve','payer-action'],true)) $target=$link['href']??'';
        $url=verified_url($target,settings()['test']?['www.sandbox.paypal.com','sandbox.paypal.com']:['www.paypal.com','paypal.com']);
    } else throw new \RuntimeException();
    $id=$session['id']??'';
    if (!preg_match('/^[a-zA-Z0-9_-]{5,150}$/D',$id)) throw new \RuntimeException('Missing id');
    return compact('id','url');
}
function verify_stripe($o,$session) {
    return ($session['id']??'')===$o->remote_id && ($session['status']??'')==='complete'
        && ($session['payment_status']??'')==='paid' && ($session['client_reference_id']??'')===$o->ref
        && ($session['metadata']['ssb_order']??'')===$o->ref
        && ($session['mode']??'')===($o->kind==='monthly'?'subscription':'payment')
        && ($session['currency']??'')==='eur' && $o->currency==='EUR'
        && ($session['livemode']??null)===!(bool)$o->sandbox && (int)($session['amount_total']??-1)===(int)$o->amount;
}
function verify_paypal_order($o,$data) {
    $unit=$data['purchase_units'][0]??[];
    return ($data['id']??'')===$o->remote_id && count($data['purchase_units']??[])===1
        && ($unit['custom_id']??'')===$o->ref && paypal_amount($unit['amount']??[],$o);
}
function sync_order($o) {
    if (!$o || !$o->remote_id || $o->state!=='pending' || (int)$o->sandbox!==(int)settings()['test']) return false;
    $id=rawurlencode($o->remote_id);
    try {
        if ($o->gateway==='stripe') {
            $r=stripe_request('checkout/sessions/'.$id);
            if (verify_stripe($o,$r)) return settle($o,$r['id'],$r['customer']??'');
        } elseif ($o->gateway==='paypal' && $o->kind==='monthly') {
            $r=paypal_request('v1/billing/subscriptions/'.$id);
            if (($r['id']??'')===$o->remote_id && ($r['status']??'')==='ACTIVE' && ($r['custom_id']??'')===$o->ref &&
                ($r['plan_id']??'')===$o->plan && paypal_amount($r['billing_info']['last_payment']['amount']??[],$o))
                return settle($o,$r['id']);
        } elseif ($o->gateway==='paypal') {
            $path='v2/checkout/orders/'.$id;
            $r=paypal_request($path);
            if (!verify_paypal_order($o,$r)) return false;
            if (($r['status']??'')==='APPROVED') {
                paypal_request($path.'/capture',(object)[],substr(hash('sha256','capture-'.$o->ref),0,36));
                $r=paypal_request($path);
            }
            $captures=$r['purchase_units'][0]['payments']['captures']??[];
            if (verify_paypal_order($o,$r) && ($r['status']??'')==='COMPLETED' && count($captures)===1 &&
                ($captures[0]['status']??'')==='COMPLETED' && paypal_amount($captures[0]['amount']??[],$o) && !empty($captures[0]['id']))
                return settle($o,$captures[0]['id']);
        }
    } catch (\Throwable $e) {return false;}
    return false;
}
function valid_signature($body,$header,$secret) {
    if (!$secret) return false;
    $t=0;$sigs=[];
    foreach (explode(',',$header) as $part) {
        [$type,$value]=array_pad(explode('=',trim($part),2),2,'');
        if ($type==='t') $t=(int)$value;
        if ($type==='v1') $sigs[]=$value;
    }
    if (abs(time()-$t)>300) return false;
    $expected=hash_hmac('sha256',$t.'.'.$body,$secret);
    foreach ($sigs as $v) if (hash_equals($expected,$v)) return true;
    return false;
}
add_action('rest_api_init',static function(){
    register_rest_route('shongshoy-books/v1','/stripe',[
        'methods'=>'POST',
        'permission_callback'=>static function($req){
            return valid_signature($req->get_body(),$req->get_header('stripe-signature')??'',settings()['stripe_hook']);
        },
        'callback'=>static function($req){
            $event=json_decode($req->get_body(),true);
            if (!in_array($event['type']??'',['checkout.session.completed','checkout.session.async_payment_succeeded'],true)) return ['ignored'=>true];
            $remote=$event['data']['object']??[];
            $o=order($remote['client_reference_id']??'');
            if (!$o || $o->gateway!=='stripe' || $o->remote_id!==($remote['id']??'')) return ['ignored'=>true];
            if ($o->state==='pending' && !sync_order($o) && order($o->ref)->state==='pending') return new \WP_Error('retry','Pending verification',['status'=>503]);
            return ['ok'=>true];
        },
    ]);
});
