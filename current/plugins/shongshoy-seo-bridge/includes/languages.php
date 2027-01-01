<?php
namespace Shongshoy\SEOBridge;

defined('ABSPATH') || exit;

/** One small, atomic setting. No per-post migration or Jetpack option changes. */
final class Languages {
    const OPTION = 'ssb_languages_1';
    const LOCALES = ['bn'=>'bn_BD', 'en'=>'en_US', 'hi'=>'hi_IN'];
    const SECTIONS = ['front','post','page','tax','archive','kb','opinion'];

    public static function defaults(): array {
        $templates = array_fill_keys(self::SECTIONS, '[title] | [site] - [tagline]');
        $templates['front'] = '[site] - [tagline]';
        $profiles = [
            'bn'=>[
                'site'=>'সংশয়', 'tagline'=>'চিন্তার মুক্তির আন্দোলন',
                'description'=>'বিজ্ঞান, দর্শন, ধর্ম ও মানবাধিকার নিয়ে সংশয়ের প্রবন্ধ, মতামত ও জ্ঞানকোষ পড়ুন। যুক্তি ও প্রমাণের আলোকে প্রশ্ন করুন প্রচলিত বিশ্বাসকে।',
            ],
            'en'=>[
                'site'=>'Shongshoy', 'tagline'=>'A Movement for Freedom of Thought',
                'description'=>'Explore essays, opinions and reference articles on science, philosophy, religion and human rights. Shongshoy examines beliefs through reason and evidence.',
            ],
            'hi'=>[
                'site'=>'संशय', 'tagline'=>'विचारों की आज़ादी का आंदोलन',
                'description'=>'संशय पर विज्ञान, दर्शन, धर्म और मानवाधिकारों से जुड़े लेख, विचार और ज्ञानकोश पढ़ें। तर्क और प्रमाण के आधार पर प्रचलित मान्यताओं की जाँच करें।',
            ],
        ];
        foreach ($profiles as $key=>$profile) {
            $profiles[$key] += ['image'=>'', 'templates'=>$templates];
        }
        return $profiles;
    }

    public static function config(): array {
        $option = get_option(self::OPTION, []);
        $profiles = self::defaults();
        foreach ($profiles as $lang=>$fallback) {
            $profile = $option['profiles'][$lang] ?? null;
            if (!is_array($profile)) continue;
            foreach (['site','tagline','description','image'] as $name) {
                if (isset($profile[$name]) && is_string($profile[$name])) {
                    $profiles[$lang][$name] = $profile[$name];
                }
            }
            foreach (self::SECTIONS as $section) {
                $template = $profile['templates'][$section] ?? null;
                if (is_string($template) && $template !== '') {
                    $profiles[$lang]['templates'][$section] = $template;
                }
            }
        }
        return ['enabled'=>(bool)($option['enabled'] ?? true), 'profiles'=>$profiles];
    }

    /** Reject truncated submissions and invalid fields instead of silently applying defaults. */
    private static function field($raw, int $limit, bool $optional=false): string {
        if (!is_string($raw) || wp_check_invalid_utf8($raw) !== $raw ||
            preg_match('/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $raw)) {
            throw new \InvalidArgumentException('শুধু সাধারণ টেক্সট লিখুন।');
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', $raw));
        if ((!$optional && $value === '') || Meta::length($value) > $limit) {
            throw new \InvalidArgumentException('ঘরটি পূরণ করুন এবং অক্ষরসীমা দেখুন।');
        }
        return $value;
    }

    public static function validate(array $data): array {
        if (($data['complete'] ?? '') !== '1' || !is_array($data['profiles'] ?? null) ||
            (isset($data['enabled']) && $data['enabled'] !== '1')) {
            throw new \InvalidArgumentException('ফর্মের সব তথ্য পাওয়া যায়নি। আবার চেষ্টা করুন।');
        }
        $profiles = [];
        foreach (self::LOCALES as $lang=>$locale) {
            $raw = $data['profiles'][$lang] ?? [];
            if (!is_array($raw) || !is_array($raw['templates'] ?? null)) {
                throw new \InvalidArgumentException($lang.' • ভাষার তথ্য অসম্পূর্ণ।');
            }
            $profile = [];
            try {
                foreach (['site'=>80,'tagline'=>150,'description'=>350,'image'=>2048] as $key=>$max) {
                    $profile[$key] = self::field($raw[$key] ?? null, $max, in_array($key,['description','image'],true));
                }
                $url = $profile['image'];
                if ('' !== $url) {
                    $parts = wp_parse_url($url);
                    if (empty($parts['host']) || ($parts['scheme'] ?? '') !== 'https' ||
                        isset($parts['user']) || isset($parts['pass']) || preg_match('/[\s"\\\\]/u', $url) ||
                        !filter_var($url, FILTER_VALIDATE_URL) || !esc_url_raw($url, ['https'])) {
                        throw new \InvalidArgumentException('ছবির জন্য একটি বৈধ https:// লিংক দিন।');
                    }
                    $profile['image'] = esc_url_raw($url, ['https']);
                }
                foreach (self::SECTIONS as $section) {
                    $key = $section;
                    $template = self::field($raw['templates'][$section] ?? null, 200);
                    $tokens = ['[site]','[tagline]','[page]'];
                    if ($section !== 'front') $tokens[] = '[title]';
                    $required = $section === 'front' ? '[site]' : '[title]';
                    if (!str_contains($template, $required) || strpbrk(str_replace($tokens, '', $template), '[]') !== false) {
                        throw new \InvalidArgumentException($required.' রাখুন এবং অনুমোদিত টোকেন ব্যবহার করুন।');
                    }
                    foreach ($tokens as $token) {
                        if (substr_count($template, $token) > 1) {
                            throw new \InvalidArgumentException('একই টোকেন একবার ব্যবহার করুন।');
                        }
                    }
                    $profile['templates'][$section] = $template;
                }
            } catch (\InvalidArgumentException $error) {
                throw new \InvalidArgumentException(strtoupper($lang).' / '.$key.' • '.$error->getMessage());
            }
            $profiles[$lang] = $profile;
        }
        return ['enabled'=>isset($data['enabled']), 'profiles'=>$profiles];
    }

    public static function save(): void {
        if (!current_user_can('manage_options')) wp_die('Access denied.', '', ['response'=>403]);
        check_admin_referer('ssb_language_save');
        try {
            $new = self::validate(wp_unslash($_POST));
        } catch (\InvalidArgumentException $error) {
            wp_die(esc_html($error->getMessage().' কোনো পরিবর্তন সংরক্ষিত হয়নি।'), '', ['response'=>400, 'back_link'=>true]);
        }
        if (!update_option(self::OPTION, $new, false) && get_option(self::OPTION) !== $new) {
            wp_die('পরিবর্তন সংরক্ষণ করা যায়নি।', '', ['response'=>500, 'back_link'=>true]);
        }
        wp_safe_redirect(add_query_arg(['page'=>Admin::SLUG, 'tab'=>'languages', 'saved'=>1], admin_url('tools.php')));
        exit;
    }

    public static function pageLabel(string $lang, int $number): string {
        if ($number < 2) return '';
        return ['bn'=>'পৃষ্ঠা ', 'en'=>'Page ', 'hi'=>'पृष्ठ '][$lang].self::digits($lang, (string)$number);
    }

    public static function digits(string $lang, string $num): string {
        $digits = ['bn'=>'০১২৩৪৫৬৭৮৯','hi'=>'०१२३४५६७८९'];
        if (isset($digits[$lang])) {
            $num = strtr($num, preg_split('//u', $digits[$lang], -1, PREG_SPLIT_NO_EMPTY));
        }
        return $num;
    }

    public static function format(array $profile, string $section, string $title, string $page=''): string {
        $template = $profile['templates'][$section];
        if ($page === '') {
            $template = preg_replace('/(?:\s*[|–—·-]\s*)?\[page\]/u', '', $template);
            $template = preg_replace('/^[|–—·\s-]+|[|–—·\s-]+$/u', '', $template);
        }
        if ($page !== '' && !str_contains($template,'[page]')) $template .= ' | [page]';
        // strtr substitutes once. Literal tokens within a post title are never expanded.
        $result = strtr($template, [
            '[title]'=>$title, '[site]'=>$profile['site'], '[tagline]'=>$profile['tagline'], '[page]'=>$page,
        ]);
        return trim((string)preg_replace('/\s+/u',' ', $result));
    }
}
