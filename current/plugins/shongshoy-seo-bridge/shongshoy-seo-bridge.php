<?php
/**
 * Plugin Name: Shongshoy SEO Bridge
 * Description: Set Bengali, English and Hindi titles, home descriptions and share images. Review missing Jetpack fields and media SEO. Start in Tools → SEO Bridge.
 * Version: 1.0.5
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Author: Shongshoy
 * License: GPL-2.0-or-later
 * Text Domain: shongshoy-seo-bridge
 * Update URI: false
 */
namespace Shongshoy\SEOBridge;
defined('ABSPATH') || exit;

const FILE = __FILE__;
const VERSION = '1.0.5';
const TYPES = ['post'=>'Posts','knowledgebase'=>'Knowledge Base','opinion'=>'Opinion','page'=>'Pages'];
const KEYS = ['title'=>'jetpack_seo_html_title','description'=>'advanced_seo_description','schema'=>'jetpack_seo_schema_type'];
const SETTINGS = 'ssb_settings_1';
const TRACK = '_ssb_track_1';
const MANUAL = '_ssb_media_1';

require_once __DIR__.'/includes/jetpack-output.php';
require_once __DIR__.'/includes/sitemap-compat.php';
require_once __DIR__.'/includes/metadata.php';
require_once __DIR__.'/includes/languages.php';
require_once __DIR__.'/includes/language-output.php';
require_once __DIR__.'/includes/media.php';
require_once __DIR__.'/includes/youtube.php';
require_once __DIR__.'/includes/jobs.php';
require_once __DIR__.'/includes/admin.php';

function local_data(int $id,string $key): array {
    $data=get_post_meta($id,$key,true);
    return is_array($data) ? array_filter($data,'is_array') : [];
}
function settings(): array {
    $base = ['auto'=>0,'media'=>0,'youtube'=>0,'rank'=>1,'schema'=>['post','knowledgebase','opinion'],
        'bn'=>'সংশয়','en'=>'Shongshoy','hi'=>'संशय','brand'=>1,'types'=>array_keys(TYPES),'fallback'=>1];
    return array_replace($base, (array)get_option(SETTINGS, []));
}
function ready(): bool {
    return defined('JETPACK__VERSION') && version_compare(JETPACK__VERSION,'16.4','>=')
        && is_callable(['\Jetpack','is_module_active']) && \Jetpack::is_module_active('seo-tools')
        && class_exists('\Jetpack_SEO') && class_exists('\Jetpack_SEO_Posts')
        && class_exists('\Jetpack_SEO_Utils') && \Jetpack_SEO_Utils::is_enabled_jetpack_seo()
        && !defined('RANK_MATH_VERSION') && !defined('WPSEO_VERSION') && !defined('AIOSEO_VERSION');
}
function eligible($post): bool {
    if (!$post instanceof \WP_Post || in_array($post->ID,[(int)get_option('page_on_front'),(int)get_option('page_for_posts')],true)) return false;
    return public_content($post);
}
function public_content($post): bool {
    if (!$post instanceof \WP_Post || !isset(TYPES[$post->post_type]) || 'publish' !== $post->post_status
        || '' !== $post->post_password || !is_post_publicly_viewable($post)
        || get_post_meta($post->ID,'jetpack_seo_noindex',true)
        || in_array('noindex',(array)get_post_meta($post->ID,'rank_math_robots',true),true)
        || get_post_meta($post->ID,'_ssb_skip',true)) return false;
    $access = get_post_meta($post->ID,'_jetpack_newsletter_access',true);
    if (($access && 'everybody' !== $access) || get_post_meta($post->ID,'_jetpack_memberships_contains_paid_content',true)
        || get_post_meta($post->ID,'_jetpack_memberships_contains_paywalled_content',true)
        || preg_match('~<!--\s*wp:(?:premium-content/|jetpack/paywall)|\[(?:restrict|paid_content|members_only)\b~i',$post->post_content)) return false;
    return (bool)apply_filters('shongshoy_seo_bridge_eligible',true,$post);
}
function language($post): string {
    $code = function_exists('pll_get_post_language') ? pll_get_post_language($post->ID,'slug') : '';
    if (!$code && did_action('slc_ready') && is_callable(['Shongshoy\Languages\Store','lang'])) {
        $code = \Shongshoy\Languages\Store::lang('p',$post->ID);
    }
    if (!$code) {
        $sample = $post->post_title.' '.wp_html_excerpt($post->post_content,240);
        if (preg_match('/\p{Devanagari}/u',$post->post_title)) $code='hi';
        else $code = preg_match('/\p{Bengali}/u',$sample) ? 'bn' : (preg_match('/[a-z]{3}/i',$sample) ? 'en' : get_locale());
    }
    return sanitize_key(explode('-',str_replace('_','-',strtolower((string)$code)))[0]);
}
// Never copy a translated post's editorial fields to its siblings.
add_filter('pll_copy_post_metas',static function ($keys) {
    return is_array($keys) ? array_diff($keys,array_values(KEYS),[TRACK,MANUAL,'_ssb_skip','_ssb_share_card_1','_ssb_article_photo_1']) : $keys;
},99);
add_action('wp_after_insert_post',[Meta::class,'queue'],99,2);
add_action('shutdown',[Meta::class,'flush'],8);
add_action(Jobs::HOOK,[Jobs::class,'cron']);
add_action('wp', [Media::class,'boot'],60);
if (is_admin()) Admin::init();
else add_action('wp', [LanguageOutput::class,'boot'], 80);
register_deactivation_hook(FILE, [Jobs::class,'deactivate']);

