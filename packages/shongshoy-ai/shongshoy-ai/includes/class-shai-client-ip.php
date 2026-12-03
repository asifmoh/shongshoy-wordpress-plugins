<?php
defined('ABSPATH') || exit;

final class SHAI_Client_IP {
    // Official Cloudflare proxy ranges, checked 2026-11-17. No request-time network call.
    const RANGES=array('173.245.48.0/20','103.21.244.0/22','103.22.200.0/22','103.31.4.0/22','141.101.64.0/18','108.162.192.0/18','190.93.240.0/20','188.114.96.0/20','197.234.240.0/22','198.41.128.0/17','162.158.0.0/15','104.16.0.0/13','104.24.0.0/14','172.64.0.0/13','131.0.72.0/22','2400:cb00::/32','2606:4700::/32','2803:f800::/32','2405:b500::/32','2405:8100::/32','2a06:98c0::/29','2c0f:f248::/32');
    public static function normalize($ip){
        if(!is_string($ip)||!filter_var($ip,FILTER_VALIDATE_IP))return '';
        $packed=inet_pton($ip);
        if(strlen($packed)===16&&substr($packed,0,12)===str_repeat("\0",10)."\xff\xff")$packed=substr($packed,12);
        return inet_ntop($packed);
    }
    public static function within($ip,$cidr){
        $parts=explode('/',$cidr);if(count($parts)!==2||!ctype_digit($parts[1]))return false;
        $ip=self::normalize($ip);$base=self::normalize($parts[0]);if(!$ip||!$base)return false;
        $a=inet_pton($ip);$b=inet_pton($base);$bits=(int)$parts[1];
        if(strlen($a)!==strlen($b)||$bits<1||$bits>strlen($a)*8)return false;
        $bytes=intdiv($bits,8);$rest=$bits%8;
        return substr($a,0,$bytes)===substr($b,0,$bytes)&&(!$rest||((ord($a[$bytes])^ord($b[$bytes]))&(255<<(8-$rest)))===0);
    }
    public static function detect(){
        $peer=self::normalize($_SERVER['REMOTE_ADDR']??'');
        if(!$peer)return array('ip'=>'unknown','source'=>'unavailable','warning'=>'No valid server peer address; guest quotas may be shared.');
        $trusted=false;foreach(self::RANGES as$range)if(self::within($peer,$range)){$trusted=true;break;}
        if($trusted){
            $ip=self::normalize($_SERVER['HTTP_CF_CONNECTING_IPV6']??'');
            if(!$ip||strpos($ip,':')===false)$ip=self::normalize($_SERVER['HTTP_CF_CONNECTING_IP']??'');
            if($ip&&filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))return array('ip'=>$ip,'source'=>'cloudflare_verified_peer','warning'=>'');
            return array('ip'=>$peer,'source'=>'server_peer','warning'=>'Cloudflare peer has no valid public client header; guest quotas may be shared.');
        }
        $private=!filter_var($peer,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE);
        $forwarded=self::normalize($_SERVER['HTTP_CF_CONNECTING_IP']??'');
        $warning=$private?'Private proxy peer detected. Configure client-IP restoration at the web server; forwarded headers are not trusted automatically.':(($forwarded&&$forwarded!==$peer)?'Forwarded client header ignored because the peer is not a verified Cloudflare proxy. If visitors share one quota, ask the host to configure trusted client-IP restoration.':'');
        return array('ip'=>$peer,'source'=>'server_peer','warning'=>$warning);
    }
    public static function diagnostic(){return array_diff_key(self::detect(),array('ip'=>true));}
}
