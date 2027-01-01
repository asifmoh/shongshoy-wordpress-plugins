<?php
defined('ABSPATH') || exit;

final class SHAI_Guest {
    const COOKIE = 'shai_guest_session';
    public static function enabled(){return !is_user_logged_in()&&(bool)SHAI_Config::get('guest_enabled')&&(bool)SHAI_Config::get('available');}
    public static function token(){
        $value=$_COOKIE[self::COOKIE]??'';if(!is_string($value)||!preg_match('/^([a-f0-9]{64})\.(\d{10})\.([a-f0-9]{64})$/D',$value,$m))return '';
        if((int)$m[2]<=time()||(int)$m[2]>time()+DAY_IN_SECONDS+60)return '';
        return hash_equals(hash_hmac('sha256',$m[1].'.'.$m[2],wp_salt('auth')),$m[3])?$m[1]:'';
    }
    public static function same_origin(){
        $origin=$_SERVER['HTTP_ORIGIN']??$_SERVER['HTTP_REFERER']??'';
        if(!is_string($origin)||!$origin)return false;
        $p=wp_parse_url($origin);if(!is_array($p)||isset($p['user'])||isset($p['pass']))return false;
        foreach(array(home_url(),site_url())as$url){$h=wp_parse_url($url);if(strtolower($p['host']??'')===strtolower($h['host']??'')&&($p['scheme']??'')===($h['scheme']??'')&&($p['port']??(($p['scheme']??'')==='https'?443:80))===($h['port']??(($h['scheme']??'')==='https'?443:80)))return true;}
        return false;
    }
    public static function start(){
        if(!self::enabled()||($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::same_origin())return false;
        if(self::token())return true;if(headers_sent())return false;
        $id=bin2hex(random_bytes(32));$expires=time()+DAY_IN_SECONDS;$body=$id.'.'.$expires;$value=$body.'.'.hash_hmac('sha256',$body,wp_salt('auth'));
        if(!setcookie(self::COOKIE,$value,array('expires'=>$expires,'path'=>'/','secure'=>is_ssl()||wp_parse_url(home_url(),PHP_URL_SCHEME)==='https','httponly'=>true,'samesite'=>'Strict')))return false;
        $_COOKIE[self::COOKIE]=$value;return true;
    }
    public static function session(){return is_user_logged_in()?wp_get_session_token():self::token();}
    public static function principal($id){
        if($id)return $id;
        $ip=SHAI_Client_IP::detect()['ip'];
        return 'guest:'.hash_hmac('sha256',wp_date('Ymd').'|'.$ip,wp_salt('auth'));
    }
    public static function nonce($action='shongshoy_ai_chat',$tick=null){return hash_hmac('sha256',self::token().'|'.$action.'|'.($tick??(int)floor(time()/1800)),wp_salt('nonce'));}
    public static function verify($action){
        $nonce=$_POST['nonce']??'';if(!self::enabled()||!self::token()||!self::same_origin()||!is_string($nonce))return false;
        $tick=(int)floor(time()/1800);return hash_equals(self::nonce($action,$tick),$nonce)||hash_equals(self::nonce($action,$tick-1),$nonce);
    }
}
