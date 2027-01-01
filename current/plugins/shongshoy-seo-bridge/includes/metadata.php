<?php
namespace Shongshoy\SEOBridge;
defined('ABSPATH') || exit;

final class Meta {
    private static array $queue = [];
    public static function plain($input): string {
        if (!is_string($input)) return '';
        $text = html_entity_decode(wp_strip_all_tags($input,true), ENT_QUOTES|ENT_HTML5,'UTF-8');
        return trim((string)preg_replace('/[\s\x{00a0}\x{200b}]+/u',' ',wp_strip_all_tags($text,true)));
    }
    public static function length($s): int {
        return function_exists('mb_strlen') ? mb_strlen($s,'UTF-8') : (int)preg_match_all('/./us',$s);
    }
    public static function clip(string $s,int $limit=165): string {
        if (self::length($s)<=$limit) return $s;
        preg_match('/^(.{1,'.($limit-1).'})\s/us',$s,$m);
        $part = trim($m[1]??'');
        if (preg_match('/^(.{65,}[।.!?])(?:\s|$)/us',$part,$m)) return $m[1];
        return $part ? preg_replace('/[\s,;:–—-]+$/u','',$part).'…' : '';
    }
    private static function clean(string $s): string {
        // Work on raw public prose. Never evaluate blocks, shortcodes or embeds.
        $s = preg_replace('~<!--.*?-->|<(script|style|figure|table|nav|aside|sup|pre|code|iframe|video|audio|h[1-6])\b[^>]*>.*?</\1\s*>~is',' ',$s);
        $s = preg_replace('~\[(footnote|caption|gallery|embed|video|audio|toc)\b[^\]]*\].*?\[/\1\]|\[\[?[^\]\r\n]{1,250}\]\]?|\(\(.{1,1600}?\)\)|https?://[^\s<>]+~isu',' ',$s);
        $s = self::plain(preg_replace('~</?(p|div|li|br|blockquote)\b[^>]*>~i',' ',$s));
        return trim((string)preg_replace('/^(?:(?:introduction|abstract|summary|ভূমিকা|সারসংক্ষেপ|সূচনা)(?:\s*[:ঃ।–—-]\s*|\s+))+/iu','',$s));
    }
    private static function fromBody($p): string {
        $raw = wp_check_invalid_utf8(substr($p->post_content,0,50000),true);
        $raw = preg_replace('~<(nav|aside|figure|table|script|style|pre|footer)\b[^>]*>.*?</\1\s*>~is',' ',$raw);
        if (preg_match('~<h[1-6][^>]*>\s*(?:<[^>]+>\s*)*(?:summary|abstract|সারসংক্ষেপ)\s*[:ঃ]?\s*(?:</[^>]+>\s*)*</h[1-6]>\s*(?:<!--.*?-->\s*)*<p\b[^>]*>(.*?)</p>~isu',$raw,$m)) {
            $s=self::clean($m[1]);
            if (self::length($s)>=45) return $s;
        }
        preg_match_all('~<p\b[^>]*>(.*?)</p>~is',$raw,$matches);
        $parts = $matches[1] ?: preg_split('~\R{2,}~u',$raw);
        $text='';
        foreach ((array)$parts as $part) {
            $s=self::clean($part);
            if (self::length($s)<24 || preg_match('/^(?:সূচিপত্র|তথ্যসূত্র|পাদটীকা|contents|table of contents|references)\b/iu',$s)) continue;
            $text=trim($text.' '.$s);
            if (self::length($text)>=115) break;
        }
        return $text;
    }
    private static function legacy($p,$field,$lang): string {
        $s=self::plain(get_post_meta($p->ID,'rank_math_'.$field,true));
        // Rank Math's dynamic templates must not become literal Jetpack metadata.
        if (!$s || preg_match('/%[a-z_][a-z0-9_]*(?:\([^%]*\))?%|\{\{|\[[^\]]+\]/i',$s)) return '';
        if ('en'===$lang && preg_match('/\p{Bengali}{4}/u',$s)) return '';
        if ('hi'===$lang && !preg_match('/\p{Devanagari}/u',$s)) return '';
        if ('bn'===$lang && !preg_match('/\p{Bengali}/u',$s)) return '';
        return $s;
    }
    public static function plan($p, array $cfg, string $mode='scan'): array {
        $lang=language($p);
        $tracked=local_data($p->ID,TRACK);
        $changes=[]; $notes=[]; $current=[];
        foreach (KEYS as $field=>$key) {
            $rows=(array)get_metadata_raw('post',$p->ID,$key,false);
            $old=$rows[0]??null;
            $source = $tracked[$field]['source']??'';
            if (count($rows)>1 || ($old!==null && !is_string($old))) {
                $notes[]=$field.' • multiple or unexpected values';
                continue;
            }
            $current[$field]=$old??'';
            $owned=isset($tracked[$field]) && $old===$tracked[$field]['value'];
            if (isset($tracked[$field]) && !$owned) {
                if (!$old) $notes[]=$field.' • cleared by editor';
                continue;
            }
            if ($old!==null && $old!=='') {
                if ($field==='description' && self::length($old)<45) $notes[]='Short description';
                if (!$owned || $mode!=='auto' || $source==='Rank Math') continue;
            }
            if (isset(KEYS[$mode]) && $mode!==$field) continue;
            $new='';
            if ('schema'===$field) {
                if ($mode==='import' || !in_array($p->post_type,$cfg['schema'],true) || $p->post_type==='page') continue;
                if (preg_match('/"@type"\s*:\s*"(?:Article|NewsArticle|BlogPosting|FAQPage)"/i',$p->post_content)) {
                    $notes[]='Existing structured data'; continue;
                }
                $new='article'; $source='Post type';
            } else {
                $new=($cfg['rank'] || $mode==='import') && !$owned ? self::legacy($p,$field,$lang) : '';
                if ($new!=='') $source='Rank Math';
                elseif ($mode==='import') continue;
                elseif ('title'===$field) {
                    $new=self::plain($p->post_title);
                    $brand=$cfg[$lang]??'';
                    if (!in_array($lang,['bn','en','hi'],true)) $brand='';
                    if ($new && $brand && $cfg['brand'] && !preg_match('/(?:^|[|–—-])\s*'.preg_quote($brand,'/').'$/iu',$new)) $new.=' | '.$brand;
                    $source='Post title';
                } else {
                    $new=self::clean($p->post_excerpt);
                    $source='Excerpt';
                    if (self::length($new)<45 && $cfg['fallback']) {
                        $body=self::fromBody($p);
                        if (self::length($body)>self::length($new)) { $new=$body; $source='Article text'; }
                    }
                    $new=self::clip($new);
                    if (self::length($new)<32 || ($lang==='en' && preg_match('/\p{Bengali}{4}/u',$new))
                        || ($lang==='hi' && !preg_match('/\p{Devanagari}/u',$new))
                        || ($lang==='bn' && !preg_match('/\p{Bengali}/u',$new))) $new='';
                }
            }
            if (''===$new) { $notes[]=$field.' • needs review'; continue; }
            if ($old!==$new) $changes[$field]=['old'=>$old,'value'=>$new,'source'=>$source];
        }
        return compact('lang','current','changes','notes');
    }

    public static function apply(int $id,array $changes,string $run): int {
        if (!$changes) return 0;
        $track=local_data($id,TRACK);
        $done=0;
        foreach ($changes as $field=>$item) {
            $key=KEYS[$field]; $old=$item['old']; $new=$item['value'];
            $rows=(array)get_metadata_raw('post',$id,$key,false);
            if (count($rows)>1 || ($rows[0]??null)!==$old) continue;
            $before=$track;
            $track[$field]=['run'=>$run,'value'=>$new,'source'=>$item['source'],
                'original'=>isset($track[$field]) ? $track[$field]['original'] : $old];
            // Save recovery data before the field. Read back when a filter vetoes a write.
            if (!update_post_meta($id,TRACK,wp_slash($track)) && get_post_meta($id,TRACK,true)!==$track) {
                throw new \RuntimeException('Could not save recovery data');
            }
            $ok=$old===null ? add_post_meta($id,$key,wp_slash($new),true)
                : update_post_meta($id,$key,wp_slash($new),$old);
            if (!$ok && get_post_meta($id,$key,true)!==$new) {
                if ($before) update_post_meta($id,TRACK,wp_slash($before)); else delete_post_meta($id,TRACK);
                throw new \RuntimeException('Metadata write failed');
            }
            $done++;
        }
        if ($done) clean_post_cache($id);
        return $done;
    }
    public static function undo(int $id,string $target): int {
        $track=local_data($id,TRACK); $done=0;
        foreach (KEYS as $field=>$key) {
            $item=$track[$field]??null;
            if (!$item || ($target!=='*' && $item['run']!==$target)) continue;
            $rows=(array)get_metadata_raw('post',$id,$key,false);
            if (count($rows)===1 && $rows[0]===$item['value']) {
                $ok=$item['original']===null ? delete_post_meta($id,$key,$item['value'])
                    : update_post_meta($id,$key,wp_slash($item['original']),$item['value']);
                if (!$ok) throw new \RuntimeException('Could not restore a field');
                $done++;
            }
            unset($track[$field]);
        }
        if ($track) update_post_meta($id,TRACK,wp_slash($track)); else delete_post_meta($id,TRACK);
        if ($done) clean_post_cache($id);
        return $done;
    }
    public static function queue($id,$post): void {
        if (isset(TYPES[$post->post_type]) && 'publish'===$post->post_status && !wp_is_post_revision($id)
            && !wp_is_post_autosave($id) && settings()['auto']) self::$queue[(int)$id]=true;
    }
    public static function flush(): void {
        if (!self::$queue || !ready()) return;
        $cfg=settings();
        if (!$cfg['auto']) return;
        foreach (array_keys(self::$queue) as $id) {
            $p=get_post($id);
            if (!eligible($p) || !in_array($p->post_type,$cfg['types'],true)) continue;
            try {
                self::apply($id,self::plan($p,$cfg,'auto')['changes'],'auto');
                if ((int)get_option('ssb_auto_error')===$id) delete_option('ssb_auto_error');
            } catch (\Throwable $e) {
                update_option('ssb_auto_error',(int)$id,false);
            }
        }
        self::$queue=[];
    }
}

