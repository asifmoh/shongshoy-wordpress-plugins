<?php
namespace Shongshoy\SEOBridge;
defined('ABSPATH') || exit;

final class Media {
    private static array $graph=[];
    private static ?\WP_Post $post=null;
    private static bool $collected=false;
    private static array $cover=[];
    private static array $edits=[];

    public static function url($value): string {
        if (!is_string($value) || strlen($value)>2048) return '';
        $url=trim(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
        if (str_starts_with($url,'//')) $url='https:'.$url;
        if (str_starts_with($url,'/')) $url=home_url($url);
        $parts=wp_parse_url($url);
        if (empty($parts['host']) || !in_array(strtolower($parts['scheme']??''),['http','https'],true)
            || isset($parts['user']) || isset($parts['pass'])) return '';
        return esc_url_raw($url,['https','http']);
    }
    public static function date($date): string {
        if (!is_string($date) || !preg_match('/^\d{4}-\d\d-\d\d(?:T\d\d:\d\d(?::\d\d)?(?:Z|[+-]\d\d:\d\d)?)?$/D',$date)) return '';
        try {
            $d=new \DateTimeImmutable($date,wp_timezone());
            $errors=\DateTimeImmutable::getLastErrors();
            if ($errors || $d->getTimestamp()>time() || (int)$d->format('Y')<1888) return '';
            return strlen($date)===10 ? $date : $d->format(DATE_ATOM);
        } catch (\Throwable $e) {return '';}
    }
    private static function cleanAlt($text,$lang): string {
        $alt=Meta::plain($text);
        if (preg_match('/^(?:image|img|photo|untitled|ছবি|চিত্র)[\s_\d-]*$|\.(?:jpe?g|png|gif|webp|avif)$/iu',$alt)) return '';
        if ('en'===$lang && preg_match('/\p{Bengali}{3}/u',$alt)) return '';
        if ('bn'===$lang && !preg_match('/\p{Bengali}/u',$alt)) return '';
        return Meta::clip($alt,240);
    }
    private static function key(string $url,string $kind): string {
        if ($kind==='image') {
            $host=wp_parse_url($url,PHP_URL_HOST);
            if (preg_match('/^i[0-9]\.wp\.com$/i',(string)$host)) $url='https://'.ltrim(wp_parse_url($url,PHP_URL_PATH),'/');
            $url=remove_query_arg(['w','h','resize','fit','quality','ssl','crop','strip','zoom','format'],$url);
        }
        return substr(hash('sha256',$kind.'|'.$url),0,24);
    }
    private static function cover($p,$lang): array {
        $id=(int)(function_exists('shongshoy_core_get_shared_post_meta')
            ? shongshoy_core_get_shared_post_meta($p->ID,'_thumbnail_id',0)
            : get_post_meta($p->ID,'_thumbnail_id',true));
        $url=$id>0 ? self::url(wp_get_attachment_image_url($id,'full')) : '';
        $alt=$url ? get_post_meta($id,'_wp_attachment_image_alt',true) : '';
        if (!$url) {
            $url=self::url(function_exists('shongshoy_core_get_external_featured_image_url')
                ? shongshoy_core_get_external_featured_image_url($p->ID) : get_post_meta($p->ID,'_ss_external_featured_image_url',true));
            $alt=get_post_meta($p->ID,'_ss_external_featured_image_alt',true);
        }
        if (!$url) return [];
        $alt=Meta::plain($alt);
        if ($id>0 && $lang==='en' && preg_match('/\p{Bengali}/u',$alt)) $alt='';
        return ['kind'=>'cover','url'=>$url,'alt'=>$alt,'key'=>self::key($url,'cover')];
    }
    // Normalize editor links and embedded player URLs to the same per-post key.
    private static function player(string $url, bool $frame=false): array {
        $host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));
        $path=(string)wp_parse_url($url,PHP_URL_PATH);
        $poster=''; $youtube='';
        if (preg_match('/^(?:(?:www|m|music)\.)?(?:youtube(?:-nocookie)?\.com|youtu\.be)$/D',$host)) {
            parse_str((string)wp_parse_url($url,PHP_URL_QUERY),$params);
            $id=str_ends_with($host,'youtu.be') ? trim($path,'/') : ($params['v']??'');
            if (preg_match('~^/(?:embed|shorts|live)/([\w-]{11})(?:/|$)~',$path,$m)) $id=$m[1];
            if (!is_string($id) || !preg_match('/^[\w-]{11}$/D',$id)) return [];
            $youtube=$id;
            $key=self::key($id,'youtube');
            $poster="https://i.ytimg.com/vi/$id/hqdefault.jpg";
            $server=str_contains($host,'-nocookie')?'www.youtube-nocookie.com':'www.youtube.com';
            $url="https://$server/embed/$id";
        } elseif (preg_match('/^(?:(?:www|player)\.)?vimeo\.com$/D',$host) && preg_match('~^/(?:video/)?(\d+)/?$~',$path,$m)) {
            $key=self::key($m[1],'vimeo');
            if (!$frame) $url='https://player.vimeo.com/video/'.$m[1];
        } elseif (preg_match('/^(?:[\w-]+\.)*nastikya\.com$/D',$host)) {
            $key=self::key($url,'nastikya');
        } else return [];
        return ['kind'=>'video','key'=>$key,'url'=>$url,'prop'=>'embedUrl','poster'=>$poster,'youtube'=>$youtube];
    }
    private static function native(string $url,array $data,string $kind='video'): array {
        if (!$url) return [];
        $item=['kind'=>$kind,'url'=>$url,'prop'=>'contentUrl','key'=>self::key($url,$kind)]+$data;
        $uploads=wp_get_upload_dir();
        if (!empty($uploads['baseurl']) && str_starts_with($url,trailingslashit($uploads['baseurl']))) {
            $id=attachment_url_to_postid($url);
            $v=$id ? get_post($id) : null;
            if ($v && 'attachment'===$v->post_type && 'inherit'===$v->post_status && !$v->post_password
                && str_starts_with((string)$v->post_mime_type,$kind.'/')) {
                $meta=wp_get_attachment_metadata($id);
                $item['seconds']=(int)($meta['length']??0);
                if (empty($item['poster'])) $item['poster']=self::url(wp_get_attachment_image_url((int)get_post_thumbnail_id($id),'full'));
                if (empty($item['name']) && !preg_match('/\.(webm|mp4|mov|ogv|mp3|wav|m4a|ogg)$/i',$v->post_title)) $item['name']=Meta::plain($v->post_title);
                if (empty($item['date'])) $item['date']=self::date(get_post_time('c',true,$v));
                $item['description']=Meta::clip(Meta::plain($v->post_excerpt),300);
                $item['attachment']=$id;
            }
        }
        return $item;
    }
    private static function merge(array $item,array $edits): array {
        $saved=$edits[$item['key']]??[];
        if (!is_array($saved)) $saved=[];
        if (in_array($item['kind'],['video','audio'],true)) {
            if (!empty($item['youtube'])) {
                $cached=YouTube::cached($item['youtube']);
                if ($cached) $item=array_replace($item,$cached);
            }
            foreach (['name','description','seconds','poster','date'] as $field) {
                if (!empty($saved[$field])) $item[$field]=$saved[$field];
            }
            $item['poster']=self::url($item['poster']??'');
            $item['date']=self::date($item['date']??'');
            $item['name']=Meta::plain($item['name']??'');
            if (preg_match('/^(?:youtube video player|vimeo|video player|youtube|video)$/i',$item['name'])) $item['name']='';
            $item['ready']=$item['kind']==='audio' ? (bool)$item['name'] : ($item['poster'] && $item['date'] && $item['name']);
        } else {
            if (!empty($saved['alt'])) $item['alt']=$saved['alt'];
            $item['ready']=!empty($item['alt']);
        }
        $item['skip']=!empty($saved['skip']);
        return $item;
    }
    private static function attr($tag,string $name): string {
        $v=$tag->get_attribute($name);
        return is_string($v) ? trim($v) : '';
    }
    private static function hidden($tag): bool {
        return $tag->get_attribute('hidden')!==null || self::attr($tag,'aria-hidden')==='true'
            || in_array(self::attr($tag,'role'),['presentation','none'],true);
    }
    private static function parse(string $html,string $lang,array $edits,bool $render): array {
        $tags=new \WP_HTML_Tag_Processor($html); $items=[]; $video=null; $kind='video'; $n=0;
        while ($tags->next_tag(['tag_closers'=>'visit']) && count($items)<60) {
            $name=$tags->get_tag();
            if ($tags->is_tag_closer()) {
                if ($name==='VIDEO' || $name==='AUDIO') $video=null;
                continue;
            }
            if (!in_array($name,['IMG','IFRAME','VIDEO','AUDIO','SOURCE'],true)) continue;
            if ($name==='VIDEO' || $name==='AUDIO') $video=null;
            if (self::hidden($tags)) continue;
            $url=self::url(self::attr($tags,'data-src')) ?: self::url(self::attr($tags,'src'));
            if ($name==='IMG' && $url) {
                $width=(int)self::attr($tags,'width'); $height=(int)self::attr($tags,'height');
                if (($width && $width<30) || ($height && $height<30) || preg_match('/(?:avatar|emoji|wp-smiley|tracking-pixel)/i',self::attr($tags,'class'))) continue;
                $key=self::key($url,'image');
                $missing=null===$tags->get_attribute('alt');
                $alt=Meta::plain(self::attr($tags,'alt'));
                if ($missing && preg_match('/\bwp-image-(\d+)\b/',self::attr($tags,'class'),$m) && ++$n<=20) {
                    $aid=(int)$m[1];
                    if (wp_attachment_is_image($aid) && 'inherit'===get_post_field('post_status',$aid,'raw') && !get_post_field('post_password',$aid,'raw')) {
                        $alt=self::cleanAlt(get_post_meta($aid,'_wp_attachment_image_alt',true),$lang);
                    }
                }
                $item=self::merge(['kind'=>'image','key'=>$key,'url'=>$url,'alt'=>$alt,'empty'=>!$missing && !$alt],$edits);
                if ($render && !$item['skip'] && $item['alt'] && ($missing || !empty($edits[$key]['alt']))) $tags->set_attribute('alt',$item['alt']);
                $items[$key]=$item; continue;
            }
            $item=[];
            if ($name==='IFRAME' && $url) {
                $item=self::player($url,true);
                if ($item) {
                    $item['name']=self::attr($tags,'title');
                    $item['date']=self::attr($tags,'data-upload-date');
                    if (!$item['poster']) $item['poster']=self::url(self::attr($tags,'data-poster'));
                }
            } elseif ($name==='VIDEO' || $name==='AUDIO') {
                $kind=strtolower($name);
                $video=['poster'=>self::url(self::attr($tags,'poster')),'name'=>self::attr($tags,'title') ?: self::attr($tags,'aria-label'),
                    'date'=>self::attr($tags,'data-upload-date')];
                if ($url) { $item=self::native($url,$video,$kind); $video=null; }
            } elseif ($name==='SOURCE' && $video!==null && $url) {
                $item=self::native($url,$video,$kind); $video=null;
            }
            if (!$item) continue;
            $item=self::merge($item,$edits);
            if ($render && !$item['skip'] && $name==='IFRAME' && $item['name'] && (!self::attr($tags,'title') || !empty($edits[$item['key']]['name']))) {
                $tags->set_attribute('title',$item['name']);
            }
            $items[$item['key']]=$item;
        }
        if (!$render) {
            // Discovery only. A plain link cannot produce public VideoObject markup.
            $prose=wp_strip_all_tags(preg_replace('~<!--.*?-->|<[^>]+>~s',' ',$html));
            preg_match_all('~(?:^|[\s>])((?:https?://)[^\s<>"\x27\]]+)~im',$prose,$matches);
            foreach (array_slice($matches[1],0,300) as $raw) {
                if (count($items)>=60) break;
                $u=self::url($raw);
                $item=$u ? self::player($u) : [];
                if ($item && !preg_match('~\.(?:webm|mov|mp4|ogv|jpg|webp|png|mp3)(?:[?#]|$)~i',$u) && !isset($items[$item['key']])) $items[$item['key']]=self::merge($item,$edits);
            }
            preg_match_all('~\[(video|audio)\b([^\]]*)\]~i',$html,$shortcodes);
            foreach ($shortcodes[2] as $i=>$atts) {
                if (count($items)>=60) break;
                $a=shortcode_parse_atts($atts);
                $u=self::url($a['src']??$a['mp4']??$a['webm']??$a['ogv']??$a['mp3']??$a['m4a']??$a['ogg']??'');
                if ($u) {
                    $item=self::native($u,['poster'=>self::url($a['poster']??'')],strtolower($shortcodes[1][$i]));
                    $items[$item['key']]=self::merge($item,$edits);
                }
            }
        }
        return [$items,$render?$tags->get_updated_html():''];
    }
    public static function audit($p): array {
        $lang=language($p); $edits=local_data($p->ID,MANUAL);
        $img=self::cover($p,$lang);
        [$items]=self::parse($p->post_content,$lang,$edits,false);
        if ($img) $items=[$img['key']=>self::merge($img,$edits)]+$items;
        return $items;
    }

    public static function boot(): void {
        $p=get_queried_object();
        if (is_admin() || !is_singular() || is_feed() || is_preview() || is_embed()) return;
        $cfg=settings();
        if (!$cfg['media'] || !ready() || !eligible($p) || !in_array($p->post_type,$cfg['types'],true) || !get_option('blog_public')) return;
        self::$post=$p; self::$graph=[]; self::$collected=false;
        self::$edits=local_data($p->ID,MANUAL);
        $img=self::cover($p,language($p));
        self::$cover=$img ? self::merge($img,self::$edits) : [];
        add_filter('jetpack_open_graph_tags',[self::class,'social'],90);
        add_filter('post_thumbnail_html',[self::class,'thumbnail'],90,2);
        add_filter('the_content',[self::class,'content'],18);
        add_action('wp_footer',[self::class,'publish'],30);
    }
    public static function social($tags) {
        $c=self::$cover;
        if (!$c || $c['skip'] || !is_array($tags) || in_array('noimageindex',(array)get_post_meta(self::$post->ID,'_shongshoy_core_seo_robots',true),true)) return $tags;
        foreach (['og:image','twitter:image'] as $name) {
            if ($name==='twitter:image' && (empty($tags['twitter:card']) || !empty($tags['twitter:image:src']))) continue;
            $existing=$tags[$name]??'';
            if (!is_string($existing)) continue;
            if ($existing==='' || ($name==='twitter:image' && preg_match('~^https?://(?:img|i)\.(?:youtube|ytimg)\.com/vi/~i',$existing)
                && is_string($tags['og:image']??null) && self::key($tags['og:image'],'image')===self::key($c['url'],'image'))) {
                $tags[$name]=$c['url']; unset($tags[$name.':alt']);
            }
            if ($c['alt'] && (empty($tags[$name.':alt']) || !empty(self::$edits[$c['key']]['alt'])) && self::key($tags[$name],'image')===self::key($c['url'],'image')) {
                $tags[$name.':alt']=$c['alt'];
            }
        }
        return $tags;
    }
    public static function thumbnail($html,$id) {
        $c=self::$cover;
        if (!$c || $c['skip'] || !$html || $id!=self::$post->ID) return $html;
        $tag=new \WP_HTML_Tag_Processor($html);
        if (!$tag->next_tag('img') || self::hidden($tag)) return $html;
        if ($c['alt'] && (null===$tag->get_attribute('alt') || !empty(self::$edits[$c['key']]['alt']))) $tag->set_attribute('alt',$c['alt']);
        self::collect($c);
        return $tag->get_updated_html();
    }
    public static function content($html) {
        if (self::$collected || !self::$post || !is_string($html) || (!in_the_loop() && self::$post->post_type!=='knowledgebase') || !is_main_query() || doing_action('wp_head')
            || get_the_ID()!==self::$post->ID || is_feed() || doing_filter('get_the_excerpt')) return $html;
        self::$collected=true;
        [$items,$html]=self::parse($html,language(self::$post),self::$edits,true);
        foreach ($items as $item) self::collect($item);
        return $html;
    }
    private static function collect(array $item): void {
        if (!$item['ready'] || $item['skip'] || count(self::$graph)>=24) return;
        $p=self::$post;
        $base=get_permalink($p);
        if (!$base) return;
        $vid=in_array($item['kind'],['video','audio'],true);
        $type=match($item['kind']){'video'=>'VideoObject','audio'=>'AudioObject',default=>'ImageObject'};
        if (stripos($p->post_content,$type)!==false || !apply_filters('shongshoy_seo_bridge_emit_media',true,$type,$p,$item['url'])) return;
        if (!$vid && in_array('noimageindex',(array)get_post_meta($p->ID,'_shongshoy_core_seo_robots',true),true)) return;
        $key=$vid?$item['key']:self::key($item['url'],'image');
        $node=['@type'=>$type,'@id'=>$base.'#ssb-'.$key,'isPartOf'=>['@id'=>$base]];
        if ($vid) {
            $node+=['name'=>$item['name'],$item['prop']=>$item['url']];
            if ($item['date']) $node['uploadDate']=$item['date'];
            if ($item['poster']) $node['thumbnailUrl']=$item['poster'];
            if (!empty($item['description'])) $node['description']=$item['description'];
            if (!empty($item['seconds'])) $node['duration']='PT'.absint($item['seconds']).'S';
        } else {
            $node+=['contentUrl'=>$item['url'],'description'=>$item['alt']];
        }
        self::$graph[$key]=$node;
    }
    public static function publish(): void {
        if (!self::$graph || !self::$post || self::$post->ID!==get_queried_object_id()) return;
        $json=wp_json_encode(['@context'=>'https://schema.org','@graph'=>array_values(self::$graph)],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        self::$graph=[];
        if ($json) echo '<script type="application/ld+json" id="ssb-media">'.$json."</script>\n";
    }
}

