<?php
namespace Shongshoy\SEOBridge;

defined('ABSPATH') || exit;

/**
 * Resolve the main query once, after language routing. Do not follow the first
 * post in an archive or any secondary loops a theme runs while printing its head.
 */
final class LanguageOutput {
    private function __construct(
        private string $lang,
        private array $profile,
        private string $section,
        private string $title,
        private int $page,
        private string $description,
    ) {}

    private static function code(?\WP_Post $post): string {
        $slc = did_action('slc_ready');
        $code = '';
        if ($post && !is_front_page()) {
            if (function_exists('pll_get_post_language')) $code = pll_get_post_language($post->ID, 'slug');
            if (!$code && $slc && is_callable(['Shongshoy\Languages\Store','lang'])) {
                $code = \Shongshoy\Languages\Store::lang('p', $post->ID);
            }
        }
        if (!$code && $slc && is_callable(['Shongshoy\Languages\Routes','current'])) {
            $code = \Shongshoy\Languages\Routes::current();
        }
        if (!$code && function_exists('pll_current_language')) $code = pll_current_language('slug');
        if (!$code) {
            $path = (string)wp_parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
            $base = trailingslashit((string)wp_parse_url(home_url('/'), PHP_URL_PATH));
            if (str_starts_with($path, $base)) $path = substr($path, strlen($base));
            $prefix = explode('/', trim($path,'/'))[0];
            if (isset(Languages::LOCALES[$prefix])) $code = $prefix;
            elseif ($post && !is_front_page()) $code = language($post);
            else $code = 'bn'; // The unprefixed edition on Shongshoy.
        }
        return strtolower(explode('-', str_replace('_', '-', (string)$code))[0]);
    }

    private static function section(): string {
        if (is_front_page()) return 'front';
        if (is_category() || is_tag() || is_tax()) return 'tax';
        if (is_home() || is_archive()) return 'archive';
        if (is_singular(array_keys(TYPES))) {
            return match (get_post_type(get_queried_object_id())) {
                'knowledgebase'=>'kb', 'opinion'=>'opinion', 'page'=>'page', default=>'post',
            };
        }
        return '';
    }

    private static function subject(string $section, ?\WP_Post $post, string $lang): string {
        if ($section === 'front') return '';
        if ($post) return Meta::plain($post->post_title);
        $object = get_queried_object();
        if ($section === 'tax' && $object instanceof \WP_Term) return Meta::plain($object->name);
        if (is_author() && $object instanceof \WP_User) return Meta::plain($object->display_name);
        if (is_post_type_archive()) {
            $type = get_query_var('post_type');
            $labels = [
                'knowledgebase'=>['bn'=>'জ্ঞানকোষ','en'=>'Knowledge Base','hi'=>'ज्ञानकोश'],
                'opinion'=>['bn'=>'মতামত','en'=>'Opinion','hi'=>'विचार'],
            ];
            if (is_string($type) && isset($labels[$type])) return $labels[$type][$lang];
            return Meta::plain(post_type_archive_title('', false));
        }
        if (is_date()) {
            $year = (int)get_query_var('year');
            $month = (int)get_query_var('monthnum');
            $day = (int)get_query_var('day');
            if ($year && $month <= 12 && $month >= 0) {
                $months = [
                    'bn'=>'জানুয়ারি ফেব্রুয়ারি মার্চ এপ্রিল মে জুন জুলাই আগস্ট সেপ্টেম্বর অক্টোবর নভেম্বর ডিসেম্বর',
                    'en'=>'January February March April May June July August September October November December',
                    'hi'=>'जनवरी फ़रवरी मार्च अप्रैल मई जून जुलाई अगस्त सितंबर अक्टूबर नवंबर दिसंबर',
                ];
                $date = ($day ? $day.' ' : '').($month ? explode(' ', $months[$lang])[$month-1].' ' : '').$year;
                return Languages::digits($lang, $date);
            }
        }
        return Meta::plain(get_the_archive_title());
    }

    /** Respect manual and imported values, including edits to previously generated titles. */
    private static function customTitle(\WP_Post $post): string {
        $saved = get_post_meta($post->ID, KEYS['title'], true);
        if (!is_string($saved) || trim($saved)==='') return '';
        $tracked = local_data($post->ID, TRACK)['title'] ?? [];
        if (($tracked['source'] ?? '') === 'Post title' && ($tracked['value'] ?? null) === $saved) return '';
        return Meta::plain($saved);
    }

    /** Fall back for Jetpack's automatic archives only. Keep editorial term text. */
    private static function description(string $section, array $profile, string $subject, string $lang): string {
        if ($section === 'front') return $profile['description'];
        if (!in_array($section, ['tax','archive'], true) || is_home()) return '';
        $site = $profile['site'];
        if ($section === 'tax') {
            $term = get_queried_object();
            if (!$term instanceof \WP_Term || trim((string)$term->description) !== '') return '';
            if ($term->taxonomy === 'knowledgebase_cat' && Meta::plain(get_term_meta($term->term_id, '_ss_kb_seo_description', true)) !== '') return '';
            return match ($lang) {
                'bn'=>"{$site} | ‘{$subject}’ বিষয়ে প্রকাশিত সব লেখা একসঙ্গে পড়ুন।",
                'hi'=>"{$site} पर ‘{$subject}’ से जुड़े लेख पढ़ें।",
                default=>"Read articles about {$subject} on {$site}.",
            };
        }
        if (is_author()) {
            return match ($lang) {
                'bn'=>"{$site} | লেখক {$subject}। তাঁর প্রকাশিত সব লেখা একসঙ্গে পড়ুন।",
                'hi'=>"{$site} पर {$subject} के सभी लेख पढ़ें।",
                default=>"Read all articles by {$subject} on {$site}.",
            };
        }
        if (is_date() || is_post_type_archive()) {
            return match ($lang) {
                'bn'=>"{$subject} • {$site} আর্কাইভের লেখাগুলো পড়ুন।",
                'hi'=>"{$subject} • {$site} के संग्रह से लेख पढ़ें।",
                default=>"Browse the {$subject} archive on {$site}.",
            };
        }
        return '';
    }

    public static function boot(): void {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)
            || is_404() || is_search() || is_feed() || is_embed() || is_preview() || is_customize_preview()
            || is_trackback() || is_robots() || !ready()) return;
        $section = self::section();
        if ($section === '') return;
        $config = Languages::config();
        if (!$config['enabled']) return;
        $object = get_queried_object();
        $post = (is_singular() || is_home()) && $object instanceof \WP_Post ? $object : null;
        if ((is_singular() && !$post) || ($post && !public_content($post))) return;
        $lang = self::code($post);
        if (!isset($config['profiles'][$lang])) return;
        $profile = $config['profiles'][$lang];
        $page = max(1, (int)get_query_var('paged'), (int)get_query_var('page'));
        $label = Languages::pageLabel($lang, $page);
        $subject = self::subject($section, $post, $lang);
        $title = $post ? self::customTitle($post) : '';
        if ($section === 'tax' && $object instanceof \WP_Term && $object->taxonomy === 'knowledgebase_cat') {
            $title = Meta::plain(get_term_meta($object->term_id, '_ss_kb_seo_title', true));
        }
        if ($title !== '') {
            if ($label !== '' && !str_ends_with($title, $label)) $title .= ' | '.$label;
        } else {
            if ($subject === '' && $section !== 'front') return;
            if ($post && str_contains($profile['templates'][$section], '[site]')) {
                // Older post titles sometimes already carry the brand as a suffix.
                $suffix = preg_quote($profile['site'],'~');
                $tagline = preg_quote($profile['tagline'],'~');
                $subject = preg_replace('~(?<=.)\s+[|–—-]\s*'.$suffix.'(?:\s*[|–—-]\s*'.$tagline.')?$~iu','',$subject);
            }
            $title = Languages::format($profile, $section, $subject, $label);
        }
        if ($title === '') return;
        $description = self::description($section, $profile, $subject, $lang);
        $output = new self($lang, $profile, $section, $title, $page, $description);
        add_filter('pre_get_document_title', [$output,'document'], 9999);
        add_filter('wp_title', [$output,'document'], 9999);
        add_filter('jetpack_open_graph_tags', [$output,'social'], 1000);
        // Keep Jetpack's existing WebSite and Organization graph in sync. Never
        // change the dashboard, content, feeds or persisted WordPress identity.
        add_filter('option_blogname', [$output,'name'], 999);
        add_filter('option_blogdescription', [$output,'tagline'], 999);
        if ($description !== '') {
            // Let explicit archive filters later in the chain override a generated fallback.
            add_filter('jetpack_seo_meta_tags', [$output,'meta'], $section === 'front' ? 1000 : 1);
            if ($section !== 'front') add_filter('jetpack_open_graph_tags', [$output,'archiveSocial'], 31);
        }
        if ($section === 'front' && is_home() && $page > 1) {
            add_filter('jetpack_canonical_url', [$output,'pagedHome'], 999);
        }
    }

    public function document($original): string {
        return esc_html($this->title);
    }

    public function name($original) {
        return doing_action('wp_head') ? $this->profile['site'] : $original;
    }

    public function tagline($original) {
        return doing_action('wp_head') ? $this->profile['tagline'] : $original;
    }

    public function meta($tags) {
        if (is_array($tags) && doing_action('wp_head')) $tags['description'] = $this->description;
        return $tags;
    }

    public function archiveSocial($tags) {
        if (is_array($tags) && doing_action('wp_head') && empty($tags['og:description'])) {
            $tags['og:description'] = $this->description;
            if (isset($tags['twitter:card']) && empty($tags['twitter:description'])) {
                $tags['twitter:description'] = $this->description;
            }
        }
        return $tags;
    }

    /** Repair only the native home /page/N path, never a custom canonical. */
    public function pagedHome($url) {
        global $wp_rewrite;
        if (!is_string($url) || !$url || !is_home() || $this->page < 2 || !get_option('permalink_structure')
            || !$wp_rewrite) return $url;
        if (did_action('slc_ready') && is_callable(['Shongshoy\Languages\Routes','home'])
            && is_callable(['Shongshoy\Languages\Routes','current'])) {
            $home = \Shongshoy\Languages\Routes::home(\Shongshoy\Languages\Routes::current());
        } elseif (function_exists('pll_home_url') && function_exists('pll_current_language')) {
            $code = pll_current_language('slug');
            $home = $code ? pll_home_url($code) : '';
        } else {
            return $url;
        }
        if (!$home || wp_parse_url($home, PHP_URL_QUERY)) return $url;
        $suffix = user_trailingslashit($wp_rewrite->pagination_base.'/'.$this->page, 'paged');
        $root = trailingslashit(home_url('/'));
        $edition = trailingslashit($home);
        if (!in_array(trailingslashit($url), [$root,$edition,trailingslashit($root.$suffix)], true)) return $url;
        return $edition.$suffix;
    }

    public function social($tags) {
        if (!is_array($tags) || !doing_action('wp_head')) return $tags;
        $tags['og:site_name'] = $this->profile['site'];
        $tags['og:title'] = $this->title;
        if (empty($tags['og:locale']) || !is_string($tags['og:locale']) || !str_starts_with($tags['og:locale'], $this->lang.'_')) {
            $tags['og:locale'] = Languages::LOCALES[$this->lang];
        }
        $twitter = isset($tags['twitter:card']) || isset($tags['twitter:title']);
        if ($twitter) $tags['twitter:title'] = $this->title;
        if (isset($tags['twitter:text:title'])) $tags['twitter:text:title'] = $this->title;
        if ($this->section !== 'front') return $tags;
        if (isset($tags['og:url']) && $this->page > 1) $tags['og:url'] = $this->pagedHome($tags['og:url']);
        if ($this->profile['description'] !== '') {
            $tags['og:description'] = $this->profile['description'];
            if ($twitter || isset($tags['twitter:description'])) $tags['twitter:description'] = $this->profile['description'];
        }
        $image = esc_url_raw($this->profile['image'], ['https']);
        if ($image !== '') {
            $hasTwitterImage = isset($tags['twitter:image:src']);
            foreach (array_keys($tags) as $key) {
                if (str_starts_with((string)$key,'og:image:') || str_starts_with((string)$key,'twitter:image:')) unset($tags[$key]);
            }
            $tags['og:image'] = $image;
            if ($twitter || isset($tags['twitter:image']) || $hasTwitterImage) $tags['twitter:image'] = $image;
        }
        return $tags;
    }
}
