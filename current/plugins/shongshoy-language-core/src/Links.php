<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

final class Links {
    private static array $resolved=[];
    private static array $known=[];
    public static function clear():void {
        self::$resolved=self::$known=[];
    }
    public static function boot():void {
        foreach(['slc_relationship_saved','switch_blog','update_option_slc_config','deleted_post','delete_term'] as $hook)
            add_action($hook,[self::class,'clear'],20,0);
        if(empty(Store::config()['links'])||!Routes::frontend())return;
        foreach(['the_content','widget_text_content','widget_block_content','render_block_core/navigation','wp_nav_menu'] as $hook)
            add_filter($hook,[self::class,'rewrite'],98);
    }
    private static function eligible(\WP_HTML_Tag_Processor $tag):bool {
        foreach(['download','hreflang','data-slc-keep','data-slc-choice'] as $attr)
            if(null!==$tag->get_attribute($attr))return false;
        return !preg_match('/\b(?:external|alternate)\b/i',(string)$tag->get_attribute('rel'));
    }
    private static function key(string $path):string {
        $path=trim(rawurldecode($path),'/');
        $first=explode('/',$path)[0];
        if(isset(Store::languages()[$first])) $path=ltrim(substr($path,strlen($first)),'/');
        return $path;
    }
    // Normalize only links belonging to this installation. Never rewrite a signed or action URL.
    private static function parse(string $href,?string $basePath=null):?array {
        if(!$href||$href[0]==='#'||str_contains($href,'\\')||preg_match('/[\x00-\x1f]/',$href))return null;
        // Escape UTF-8 bytes before PHP's locale-dependent URL parser sees them.
        $safe=preg_replace_callback('/[\x80-\xff]+/',static fn($m)=>rawurlencode($m[0]),$href);
        $parts=wp_parse_url($safe);
        if(!$parts||isset($parts['user'])||isset($parts['pass']))return null;
        $base=wp_parse_url(home_url('/'));
        if(isset($parts['scheme'])&&(!in_array(strtolower($parts['scheme']),['http','https'],true)||empty($parts['host'])))return null;
        if(isset($parts['host'])){
            $host=static fn($h)=>preg_replace('/^www\./','',strtolower($h));
            if($host($parts['host'])!==$host($base['host'])||($parts['port']??null)!==($base['port']??null))return null;
        }
        $path=$parts['path']??(isset($parts['host'])?'/':'');
        if($path!=='' && $path[0]!=='/'){
            $current=$basePath??explode('?',$_SERVER['REQUEST_URI']??'/')[0];
            $path=substr($current,0,strrpos($current,'/')+1).$path;
        }
        if(preg_match('~(?:^|/)\.{1,2}(?:/|$)|%2f|%5c~i',$path))return null;
        $relative=$path===''?'':Routes::relative($path);
        if($relative===null)return null;
        $key=self::key($relative);
        if(str_starts_with($key,'@'))return null;
        if(preg_match('~^(?:wp-|xmlrpc\.php|logout|feed/|index\.php/)|\.[a-z0-9]{2,6}$~i',$key))return null;
        $query=$parts['query']??'';
        $fragment=isset($parts['fragment'])?'#'.$parts['fragment']:'';
        if($query!==''){
            if(preg_match('/(?:^|&)(?!utm_[a-z0-9_]+=|ref=|fbclid=|gclid=|p=|page_id=|s=)/i',$query))return null;
            if(preg_match('/^(p|page_id)=(\d+)(&.*)?$/D',$query,$match)&&$key===''){
                if(!preg_match('/^[1-9][0-9]{0,17}$/D',$match[2]))return null;
                $key='@'.(int)$match[2];
                $query=ltrim($match[3]??'','&');
            }elseif(preg_match('/(?:^|&)(?:p|page_id)=/',$query))return null;
        }
        if($path===''&&$key===''&&!str_starts_with($query,'s='))return null;
        if($key!=='' && $key[0]!=='@'){
            $historic=(int)apply_filters('slc_historic_post_id',0,$key);
            if($historic>0)$key='@old'.$historic;
        }
        return [$key,$query,$fragment];
    }
    private static function resolve(array $keys,string $current):void {
        global $wpdb;
        $slugs=$posts=$terms=[];
        foreach($keys as $key){
            self::$resolved[$key]='';
            if($key===''){self::$resolved[$key]=Routes::home($current);continue;}
            $special=apply_filters('slc_virtual_link','',$key,$current);
            if($special){self::$resolved[$key]=esc_url_raw($special);continue;}
            if(preg_match('/^@(?:old)?([1-9][0-9]*)$/D',$key,$m)){$posts[]=(int)$m[1];continue;}
            $segments=explode('/',$key);
            $slug=sanitize_title(end($segments));
            if($slug!=='')$slugs[$slug]=true;
        }
        $slugs=array_keys($slugs);
        $config=Store::config();
        if($slugs){
            $in=implode(',',array_fill(0,count($slugs),'%s'));
            $types=implode("','",array_map('sanitize_key',$config['types']));
            $posts=array_merge($posts,$wpdb->get_col($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE post_name IN ($in) AND post_type IN ('$types') AND post_status='publish' LIMIT 400",$slugs)));
            if($config['tax']){
                $tax=implode("','",array_map('sanitize_key',$config['tax']));
                $terms=$wpdb->get_col($wpdb->prepare("SELECT t.term_id FROM $wpdb->terms t INNER JOIN $wpdb->term_taxonomy tt ON tt.term_id=t.term_id WHERE t.slug IN ($in) AND tt.taxonomy IN ('$tax') LIMIT 400",$slugs));
            }
        }
        $matches=[];
        foreach(['p'=>$posts,'t'=>$terms] as $kind=>$ids){
            if(!$ids)continue;
            Store::prime($kind,$ids);
            $all=$ids;
            foreach($ids as $id)$all[]=Store::target($kind,$id,$current);
            $all=array_unique(array_filter($all));
            if($kind==='p')_prime_post_caches($all,false,false);
            else _prime_term_caches($all,false);
            foreach(array_unique($ids) as $id){
                $type=Store::type($kind,$id);
                if(!Store::supports($kind,$type))continue;
                $original=Store::lang($kind,$id);
                $source=Routes::destination($kind,$id,$original);
                if(!$source)continue;
                $dest=$original===$current?$source:Routes::destination($kind,$id,$current);
                if($kind==='p'){
                    foreach(['@'.$id,'@old'.$id] as $alias){
                        if(!array_key_exists($alias,self::$resolved))continue;
                        if(str_starts_with($alias,'@old')&&$type!=='post')continue;
                        self::$known[$alias]=$original;
                        self::$resolved[$alias]=$dest;
                    }
                }
                $rel=Routes::relative((string)wp_parse_url($source,PHP_URL_PATH));
                if(!$rel)continue;
                $path=self::key($rel);
                if($path!==''&&array_key_exists($path,self::$resolved)){
                    $matches[$path][$source]=[$original,$dest];
                }
            }
        }
        foreach($matches as $key=>$urls){
            $destinations=array_unique(array_column($urls,1));
            if(count($destinations)!==1)continue;
            self::$resolved[$key]=reset($destinations);
            self::$known[$key]=reset($urls)[0];
        }
    }

    private static function collect(string $html,string $code,?string $basePath=null):array {
        $scan=new \WP_HTML_Tag_Processor($html);
        $links=$pending=[];
        $limited=false;
        while($scan->next_tag('A')){
            $href=$scan->get_attribute('href');
            if(!is_string($href)||isset($links[$href])||!self::eligible($scan))continue;
            $value=self::parse(trim($href),$basePath);
            if(!$value)continue;
            if(count($links)>=500){$limited=true;break;}
            $links[$href]=$value;
            if(!array_key_exists($value[0],self::$resolved))$pending[$value[0]]=true;
            if(count($pending)>=120){self::resolve(array_keys($pending),$code);$pending=[];}
        }
        if($pending)self::resolve(array_keys($pending),$code);
        return [$links,$limited];
    }

    /** Read raw saved anchors only. Never run shortcodes, update a post, or fetch a URL. */
    public static function inspect(\WP_Post $post):array {
        $code=Store::lang('p',$post->ID);
        $base=(string)wp_parse_url(get_permalink($post),PHP_URL_PATH);
        $report=['total'=>0,'mapped'=>0,'unavailable'=>0,'check'=>0,'items'=>[],'limited'=>false];
        $saved=[self::$resolved,self::$known];
        self::clear();
        try {
            [$links,$report['limited']]=self::collect($post->post_content,$code,$base);
            foreach($links as $href=>[$key]){
                $report['total']++;
                $dest=self::$resolved[$key]??'';
                if($dest!==''){
                    if((self::$known[$key]??$code)!==$code || str_starts_with($key,'@'))$report['mapped']++;
                    continue;
                }
                $reason=isset(self::$known[$key])?'unavailable':'check';
                $report[$reason]++;
                if(count($report['items'])<25){
                    $label=rawurldecode(explode('?',explode('#',$href)[0])[0]);
                    if(str_starts_with($key,'@')&&!str_starts_with($key,'@old'))$label='ID '.substr($key,1);
                    $report['items'][]=['reason'=>$reason,'path'=>wp_html_excerpt(wp_check_invalid_utf8($label,true),140,'…')];
                }
            }
            return $report;
        } finally {
            [self::$resolved,self::$known]=$saved;
        }
    }
    public static function rewrite($html) {
        if(!is_string($html)||!str_contains($html,'<')||stripos($html,'href')===false||!Routes::frontend()||is_feed())return $html;
        [$links]=self::collect($html,Routes::current());
        if(!$links)return $html;
        $changed=false;
        foreach($links as $href=>[$key,$query,$fragment]){
            $url=self::$resolved[$key]??'';
            if($url && ($url!==$href||$query!==''||$fragment!=='')){$changed=true;break;}
        }
        if(!$changed)return $html;
        $edit=new \WP_HTML_Tag_Processor($html);
        while($edit->next_tag('A')){
            $href=$edit->get_attribute('href');
            if(!is_string($href)||!isset($links[$href])||!self::eligible($edit))continue;
            [$key,$query,$fragment]=$links[$href];
            $url=self::$resolved[$key]??'';
            if(!$url)continue;
            $new=$url.($query!==''?(str_contains($url,'?')?'&':'?').$query:'').$fragment;
            if($new!==$href)$edit->set_attribute('href',esc_url_raw($new));
        }
        return $edit->get_updated_html();
    }
}
