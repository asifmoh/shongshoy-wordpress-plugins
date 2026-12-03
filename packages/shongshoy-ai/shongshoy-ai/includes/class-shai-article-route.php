<?php
defined('ABSPATH') || exit;
final class SHAI_Article_Route {
    public static function own_url($url) {
        $p=wp_parse_url($url);$home=wp_parse_url(home_url());
        return is_array($p)&&in_array($p['scheme']??'',array('https','http'),true)&&!isset($p['user'])&&!isset($p['pass'])&&(!isset($p['port'])||$p['port']===($home['port']??443))&&strtolower(preg_replace('/^www\./i','',$p['host']??''))===strtolower(preg_replace('/^www\./i','',$home['host']??''))&&!preg_match('~/(?:wp-admin|wp-login\.php|wp-json)(?:/|$)~i',$p['path']??'');
    }
    public static function context($question) {
        if(!preg_match_all('~https?://[^\s<>"\x{201c}\x{201d}]+~u',$question,$urls))return null;
        $urls=array_values(array_unique($urls[0]));if(count($urls)!==1)return new WP_Error('article_url','Provide one article URL.');
        $url=rtrim($urls[0],').,।');if(!self::own_url($url))return new WP_Error('article_url','Only public articles on this site can be read.');
        $id=(int)url_to_postid($url);
        // Short links are resolved with bounded same-site HEADs, never arbitrary web browsing.
        for($hop=0;!$id&&$hop<3&&preg_match('~/s/~',wp_parse_url($url,PHP_URL_PATH)??'');++$hop) {
            $r=wp_safe_remote_head($url,array('timeout'=>3,'redirection'=>0,'limit_response_size'=>1024));if(is_wp_error($r))break;
            if(!in_array(wp_remote_retrieve_response_code($r),array(301,302,303,307,308),true))break;
            $next=wp_remote_retrieve_header($r,'location');if(!is_string($next)||!$next)break;
            $next=WP_Http::make_absolute_url($next,$url);if(!self::own_url($next))break;$url=$next;$id=(int)url_to_postid($url);
        }
        $post=$id?get_post($id):null;
        if(!$post||!SHAI_Index::eligible($post))return new WP_Error('article_url','The URL could not be resolved to an accessible published article.');
        $match=array('post_id'=>$id,'modified'=>$post->post_modified_gmt,'heading'=>'','excerpt'=>'');
        $public=SHAI_Search::public_matches(array($match));if(empty($public[$id]))return new WP_Error('article_index','The requested article is not indexed or is awaiting an update.');
        if ( SHAI_Cloud::active() ) {
            $source = SHAI_Cloud::request( 'article', array( 'id' => $id, 'hash' => $public[$id]['fingerprint'] ) );
            if ( is_wp_error( $source ) ) { return $source; }
            $chunks = (array) ( $source['chunks'] ?? array() );
            $match['fingerprint'] = $public[$id]['fingerprint'];
        } else {
            try{$chunks=SHAI_Text::chunks($post->post_content);}catch(Throwable $e){return new WP_Error('article_limit','Article is too large for a complete review.');}
        }
        if(!$chunks||count($chunks)>8)return new WP_Error('article_limit','The full article exceeds the review window. Ask about a specific section instead.');
        $items=$records=array();foreach($chunks as$n=>$chunk){if(!is_array($chunk)||!is_string($chunk['heading']??null)||!is_string($chunk['text']??null))return new WP_Error('article_index','Invalid source record.');$key='S'.($n+1);$items[]=array('id'=>$key,'title'=>$public[$id]['title'],'url'=>$public[$id]['url'],'heading'=>SHAI_Text::cut($chunk['heading'],900),'text'=>$chunk['text']);$records[$key]=$match+array('chunk_id'=>0);$records[$key]['heading']=SHAI_Text::cut($chunk['heading'],900);$records[$key]['excerpt']=SHAI_Text::cut($chunk['text'],420);}
        if(strlen(SHAI_Search::json($items))>min(20000,(int)SHAI_Config::get('context_bytes')))return new WP_Error('article_limit','The full article exceeds the review window. Ask about a specific section instead.');
        return array('items'=>$items,'records'=>$records,'matches'=>array($match),'retrieval'=>array());
    }
}
