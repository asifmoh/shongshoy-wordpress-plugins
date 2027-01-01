<?php
defined('ABSPATH') || exit;
final class SHAI_Article_Route {
    public static function own_url($url) {
        $p=wp_parse_url($url);$home=wp_parse_url(home_url());
        return is_array($p)&&in_array($p['scheme']??'',array('https','http'),true)&&!isset($p['user'])&&!isset($p['pass'])&&(!isset($p['port'])||$p['port']===($home['port']??443))&&strtolower(preg_replace('/^www\./i','',$p['host']??''))===strtolower(preg_replace('/^www\./i','',$home['host']??''))&&!preg_match('~/(?:wp-admin|wp-login\.php|wp-json)(?:/|$)~i',$p['path']??'');
    }
    public static function context($question) {
        if(!preg_match_all('~https?://[^\s<>"\x{201c}\x{201d}]+~iu',$question,$urls))return null;
        $urls=array_values(array_unique($urls[0]));if(count($urls)!==1)return new WP_Error('article_url','Provide one article URL.');
        $url=preg_replace('/[).,।]+$/u', '', $urls[0]);if(!self::own_url($url))return new WP_Error('article_url','Only public articles on this site can be read.');
        $id=(int)url_to_postid($url);
        // Short links are resolved with bounded same-site HEADs, never arbitrary web browsing.
        for($hop=0;!$id&&$hop<3&&preg_match('~/s/~',wp_parse_url($url,PHP_URL_PATH)??'');++$hop) {
            $r=wp_safe_remote_head($url,array('timeout'=>3,'redirection'=>0,'limit_response_size'=>1024));if(is_wp_error($r))break;
            if(!in_array(wp_remote_retrieve_response_code($r),array(301,302,303,307,308),true))break;
            $next=wp_remote_retrieve_header($r,'location');if(!is_string($next)||!$next)break;
            $next=WP_Http::make_absolute_url($next,$url);if(!self::own_url($next))break;$url=$next;$id=(int)url_to_postid($url);
        }
        return self::for_post( $id, trim( str_replace( $urls[0], '', $question ) ) );
    }

    /** Continue against the same published revision, using the new request. */
    public static function for_post( $id, $query, $previous = array() ) {
        $id = (int) $id;
        $post=$id?get_post($id):null;
        if(!$post||!SHAI_Index::eligible($post))return new WP_Error('article_url','The URL could not be resolved to an accessible published article.');
        $match=array('post_id'=>$id,'modified'=>$post->post_modified_gmt,'heading'=>'','excerpt'=>'');
        if ( $previous ) {
            if ( $id !== (int) ( $previous['post_id'] ?? 0 ) || $post->post_modified_gmt !== ( $previous['modified'] ?? '' ) ) {
                return new WP_Error( 'article_index', 'The previous article changed. Open the updated article first.' );
            }
            if ( isset( $previous['fingerprint'] ) ) { $match['fingerprint'] = $previous['fingerprint']; }
        }
        $public=SHAI_Search::public_matches(array($match));if(empty($public[$id]))return new WP_Error('article_index','The requested article is not indexed or is awaiting an update.');
        if ( SHAI_Cloud::active() ) {
            $overview = ! $query || ( (bool) preg_match( '/(?:\breview\b|summari[sz]|\boverview\b|রিভিউ|পর্যালোচনা|সারাংশ)/iu', $query ) &&
                ! preg_match( '/(?:\bsection\b|\bchapter\b|অংশ|অধ্যায়|অধ্যায়|অনুচ্ছেদ|শিরোনাম)/iu', $query ) );
            $payload = array( 'id' => $id, 'hash' => $public[$id]['fingerprint'],
                'query' => SHAI_Text::cut( $query ?: $public[$id]['title'], 8000 ), 'overview' => $overview,
                'budget' => min( 20000, (int) SHAI_Config::get( 'context_bytes' ) ) );
            $source = SHAI_Cloud::request( 'article', $payload );
            // On a scoped search miss the connected Worker can still read this
            // precise public revision directly from R2. Never claim full coverage.
            if ( ! $overview && is_wp_error( $source ) && 'article_limit' === $source->get_error_code() ) {
                $payload['overview'] = true;
                $source = SHAI_Cloud::request( 'article', $payload );
                if ( is_array( $source ) ) { $source['partial'] = true; }
            }
            if ( is_wp_error( $source ) ) { return $source; }
            $chunks = (array) ( $source['chunks'] ?? array() );
            $match['fingerprint'] = $public[$id]['fingerprint'];
        } else {
            try{$chunks=SHAI_Text::chunks($post->post_content);}catch(Throwable $e){return new WP_Error('article_limit','Article is too large for a complete review.');}
        }
        if(!$chunks||count($chunks)>8)return new WP_Error('article_limit','The full article exceeds the review window. Ask about a specific section instead.');
        $items = $records = array();
        $limit = min( 20000, (int) SHAI_Config::get( 'context_bytes' ) );
        $partial = ! empty( $source['partial'] );
        foreach ( $chunks as $n => $chunk ) {
            if ( ! is_array( $chunk ) || ! is_string( $chunk['heading'] ?? null ) || ! is_string( $chunk['text'] ?? null ) ) {
                return new WP_Error( 'article_index', 'Invalid source record.' );
            }
            $marker = 'S' . ( count( $items ) + 1 );
            $item = array( 'id' => $marker, 'title' => $public[$id]['title'], 'url' => $public[$id]['url'],
                'heading' => SHAI_Text::cut( $chunk['heading'], 500 ), 'text' => SHAI_Text::cut( $chunk['text'], 3400 ) );
            $remaining = $limit - strlen( SHAI_Search::json( $items ) );
            if ( $partial ) {
                $size = (int) floor( $remaining / ( count( $chunks ) - $n ) );
                $item['text'] = SHAI_Text::cut( $item['text'], max( 0, $size - strlen( SHAI_Search::json( array_merge( $item, array( 'text' => '' ) ) ) ) - 10 ) );
            }
            if ( ! $item['text'] || strlen( SHAI_Search::json( array_merge( $items, array( $item ) ) ) ) > $limit ) {
                if ( ! $partial ) { return new WP_Error( 'article_limit', 'The full article exceeds the review window.' ); }
                continue;
            }
            $items[] = $item;
            $records[$marker] = $match + array( 'chunk_id' => 0 );
            $records[$marker]['heading'] = $item['heading'];
            $records[$marker]['excerpt'] = SHAI_Text::cut( $item['text'], 420 );
        }
        if ( ! $items ) { return new WP_Error( 'article_limit', 'No sections fit the review window.' ); }
        return array( 'items' => $items, 'records' => $records, 'matches' => array( $match ), 'retrieval' => array(), 'partial' => $partial );
    }
}
