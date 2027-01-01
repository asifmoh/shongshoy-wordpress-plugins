<?php
defined('ABSPATH') || exit;

final class SHAI_Article_Hints {
    private static $rules;
    private static $resolved=array();
    public static function enabled(){return (bool)get_option('shai_article_hints_enabled',1);}
    public static function rules(){
        if(self::$rules!==null)return self::$rules;
        $file=dirname(__DIR__).'/data/article-hints.json';
        $raw=is_readable($file)?json_decode(file_get_contents($file),true):null;
        self::$rules=is_array($raw)?self::sanitize($raw):array();return self::$rules;
    }
    public static function url($url){
        if(!is_string($url)||strlen($url)>2048)return '';
        $p=wp_parse_url($url);$h=wp_parse_url(home_url());
        if(!is_array($p)||!in_array($p['scheme']??'',array('http','https'),true)||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])
            ||strtolower(preg_replace('/^www\./i','',$p['host']??''))!==strtolower(preg_replace('/^www\./i','',$h['host']??''))
            ||($p['port']??null)!==($h['port']??null))return '';
        return esc_url_raw($url,array('http','https'));
    }
    public static function sanitize($raw){
        $rules=array();$seen=array();
        foreach(array_slice($raw,0,1000)as$r){
            if(!is_array($r)||empty($r['enabled'])||empty($r['related'])||!($url=self::url($r['url']??'')))continue;
            $keywords=array();
            foreach(array_slice(array_merge(is_array($r['keywords']??null)?$r['keywords']:array(),is_array($r['variants']??null)?$r['variants']:array()),0,100)as$word){
                if(!is_string($word)||strlen($word)>1200)continue;
                $word=SHAI_Text::normalize($word);
                if(strlen($word)<3||count(explode(' ',$word))>24||!preg_match('/\p{L}/u',$word))continue;
                $keywords[$word]=$word;
            }
            $key=rawurldecode($url);
            if(!$keywords)continue;
            if(isset($seen[$key])){$i=$seen[$key];$rules[$i]['keywords']=array_values(array_unique(array_merge($rules[$i]['keywords'],array_values($keywords))));continue;}
            $seen[$key]=count($rules);$rules[]=array('url'=>$url,'keywords'=>array_values($keywords));
        }
        return $rules;
    }
    public static function match($question,$rules=null){
        $query=SHAI_Text::normalize($question);$words=array_fill_keys(explode(' ',$query),true);
        // Only bounded inflections, never arbitrary substring/prefix matches.
        foreach(array_keys($words)as$word)if(preg_match('/^\p{Bengali}{4,}$/u',$word))$words[preg_replace('/(?:গুলোর|গুলো|গুলি|দের|টির|কে|তে|ের|র)$/u','',$word)]=true;
        $generic=array_fill_keys(explode(' ',SHAI_Text::normalize('ইসলাম ইসলামে ইসলামি ইসলামী আল্লাহ ঈশ্বর ধর্ম ধর্মীয় নবী মুহাম্মদ প্রমাণ ভূমিকা উপসংহার তথ্য আলোচনা সূত্র পরিচিতি islam islamic religion allah prophet muhammad evidence introduction conclusion summary sources')),true);
        $found=array();
        foreach($rules??self::rules()as$r){
            $score=0;$matched='';
            foreach($r['keywords']as$keyword){
                $terms=array_values(array_unique(explode(' ',$keyword)));$specific=array_diff($terms,array_keys($generic));
                if(!$specific)continue;
                $phrase=strpos(' '.$query.' ',' '.$keyword.' ')!==false;
                if(!$phrase&&count($terms)>1&&array_diff($terms,array_keys($words)))continue;
                if(!$phrase&&count($terms)===1&&!isset($words[$keyword]))continue;
                $weight=count($specific)*4+count($terms)+($phrase?2:0);
                if($weight>$score){$score=$weight;$matched=$keyword;}
            }
            if($score)$found[]=array('url'=>$r['url'],'score'=>$score,'keyword'=>$matched);
        }
        usort($found,static function($a,$b){return ($b['score']<=>$a['score'])?:strcmp($a['url'],$b['url']);});
        return array_slice($found,0,12);
    }
    public static function resolve($url,$language){
        global $wpdb;
        if(!self::url($url))return null;
        $key=$url.'|'.$language;if(array_key_exists($key,self::$resolved))return self::$resolved[$key];
        $id=url_to_postid($url);
        if(!$id){
            $p=wp_parse_url($url);parse_str($p['query']??'',$query);
            if(isset($query['p'])&&is_scalar($query['p'])&&ctype_digit((string)$query['p']))$id=(int)$query['p'];
        }
        if(!$id)return self::$resolved[$key]=null;
        $ids=array($id);
        if(function_exists('pll_get_post')){$translated=pll_get_post($id,$language);if($translated)array_unshift($ids,(int)$translated);}
        $table=SHAI_Index::table('articles');$queue=SHAI_Index::table('queue');
        foreach(array_unique($ids)as$id){
            $post=get_post($id);if(!SHAI_Index::eligible($post)||!SHAI_Index::permalink($post))continue;
            if ( SHAI_Cloud::active() ) {
                $row = SHAI_Cloud::public_reference( (int) $id );
                if ( ! $row ) { continue; }
                $slug = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $id, 'slug' ) : '';
                return self::$resolved[$key] = $row + array( 'language' => $slug ?: SHAI_Search::language( $row['title'] ), 'heading' => '' );
            }
            $row=$wpdb->get_row($wpdb->prepare("SELECT a.post_id,a.modified,a.fingerprint,a.language,q.post_id AS pending FROM $table a LEFT JOIN $queue q ON q.post_id=a.post_id WHERE a.post_id=%d",$id),ARRAY_A);
            if($wpdb->last_error)return self::$resolved[$key]=null;
            if(!$row||$row['pending']||$row['modified']!==$post->post_modified_gmt)continue;
            return self::$resolved[$key]=array('post_id'=>$id,'modified'=>$row['modified'],'fingerprint'=>$row['fingerprint'],'heading'=>'','language'=>$row['language']);
        }
        return self::$resolved[$key]=null;
    }
    public static function records($question,$language){
        if(!self::enabled()||(!SHAI_Cloud::active()&&!SHAI_Index::ready()))return array();
        $out=array();
        foreach(self::match($question)as$hint){
            $row=self::resolve($hint['url'],$language);if(!$row)continue;
            $row['hint_keyword']=$hint['keyword'];$out[$row['post_id']]=$row;
            if(count($out)>=6)break;
        }
        uasort($out,static function($a,$b)use($language){return (int)($b['language']===$language)<=>(int)($a['language']===$language);});
        return $out;
    }
    public static function page(){
        if(!current_user_can('manage_options'))return;
        if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
            check_admin_referer('shai_article_hints');
            if(isset($_POST['save_hints']))update_option('shai_article_hints_enabled',isset($_POST['enabled'])?1:0,false);
        }
        $rules=self::rules();$total=array_sum(array_map(static function($r){return count($r['keywords']);},$rules));
        echo '<div class="wrap"><h1>Keyword Article Suggestions</h1><p>'.count($rules).' bundled article rules · '.$total.' normalized keyword entries. Only currently published, eligible and up-to-date indexed articles can be shown. Suggestions are search matches, not verified evidence. Existing index and manual replies are unchanged.</p><form method="post">';
        wp_nonce_field('shai_article_hints');
        echo '<label><input type="checkbox" name="enabled" value="1" '.checked(self::enabled(),true,false).'> Enable bundled article suggestions and bounded retrieval hints</label><p><button class="button button-primary" name="save_hints" value="1">Save</button></p></form><form method="post">';wp_nonce_field('shai_article_hints');
        $question=is_string($_POST['test_question']??null)?SHAI_Text::cut(sanitize_text_field(wp_unslash($_POST['test_question'])),2000):'';
        echo '<h2>Test a question</h2><input type="text" name="test_question" value="'.esc_attr($question).'" maxlength="600" class="large-text"><p><button class="button">Test without AI inference</button></p></form>';
        if($question){$records=self::records($question,SHAI_Search::language($question));$matches=SHAI_Search::public_matches(array_values($records));echo '<ul>';
            foreach($matches as$id=>$row)echo '<li><a target="_blank" rel="noopener noreferrer" href="'.esc_url($row['url']).'">'.esc_html($row['title']).'</a> · '.esc_html($records[$id]['hint_keyword']).'</li>';
            echo '</ul>';if(!$matches)echo '<p>No eligible indexed article matched. A keyword alone cannot verify an article or its factual relevance.</p>';
        }echo '</div>';
    }
}
