<?php
namespace Shongshoy\SEOBridge;
defined('ABSPATH') || exit;

/** Optional, admin-initiated refresh. No requests on page views, scans or save_post. */
final class YouTube {
    private const PREFIX='ssb_yt_';
    public static function configured(): bool {
        return defined('SSB_YOUTUBE_API_KEY') && is_string(SSB_YOUTUBE_API_KEY)
            && (bool)preg_match('/^[a-zA-Z0-9_-]{20,180}$/D',SSB_YOUTUBE_API_KEY);
    }
    public static function cached(string $id): array {
        if (!self::configured() || !settings()['youtube']) return [];
        $data=get_transient(self::PREFIX.md5($id));
        return is_array($data) ? $data : [];
    }
    public static function fetch(array $ids): int {
        if (!self::configured() || !settings()['youtube']) throw new \RuntimeException('Check YouTube settings and server key.');
        $ids=array_values(array_unique(array_filter($ids,static fn($id)=>preg_match('/^[a-zA-Z0-9_-]{11}$/D',$id))));
        $count=0;
        foreach (array_chunk($ids,50) as $group) {
            $url=add_query_arg(['part'=>'snippet,contentDetails,status','id'=>implode(',',$group),
                'fields'=>rawurlencode('items(id,snippet(title,publishedAt,thumbnails,description),contentDetails(duration),status(privacyStatus,embeddable))')],
                'https://www.googleapis.com/youtube/v3/videos');
            $response=wp_safe_remote_get($url,['timeout'=>7,'redirection'=>0,'limit_response_size'=>1600000,
                'headers'=>['X-Goog-Api-Key'=>SSB_YOUTUBE_API_KEY,'Accept'=>'application/json']]);
            if (is_wp_error($response) || 200!==wp_remote_retrieve_response_code($response)) {
                throw new \RuntimeException('YouTube request failed. Check Data API v3, quota, key restrictions and server access. Resume to retry.');
            }
            $data=json_decode(wp_remote_retrieve_body($response),true);
            if (!is_array($data['items']??null)) throw new \RuntimeException('Unexpected YouTube response.');
            $found=[];
            foreach ($data['items'] as $entry) {
                $id=$entry['id']??'';
                if (!in_array($id,$group,true) || ($entry['status']['privacyStatus']??'')!=='public' || empty($entry['status']['embeddable'])) continue;
                $s=$entry['snippet']??[];
                $row=['name'=>Meta::plain($s['title']??''),'date'=>Media::date($s['publishedAt']??'')];
                if (!$row['name'] || !$row['date']) continue;
                foreach (['maxres','standard','high','medium','default'] as $size) {
                    $poster=Media::url($s['thumbnails'][$size]['url']??'');
                    if ($poster) { $row['poster']=$poster; break; }
                }
                $seconds=$entry['contentDetails']['duration']??'';
                if (preg_match('/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/D',$seconds,$m)) {
                    $row['seconds']=86400*(int)($m[1]??0)+3600*(int)($m[2]??0)+60*(int)($m[3]??0)+(int)($m[4]??0);
                }
                $description=Meta::plain($s['description']??'');
                $row['description']=Meta::clip(trim((string)preg_replace('~https?://\S+~i','',$description)),300);
                set_transient(self::PREFIX.md5($id),$row,25*DAY_IN_SECONDS);
                $found[]=$id; $count++;
            }
            foreach (array_diff($group,$found) as $missing) delete_transient(self::PREFIX.md5($missing));
        }
        return $count;
    }
}

