<?php
namespace Shongshoy\SEOBridge;

defined('ABSPATH') || exit;

/**
 * Language profiles share one form. Without JavaScript each language is
 * visible, so all fields remain editable and can be validated on the server.
 */
final class LanguagePanel {
    private const LANGS = ['bn'=>'বাংলা', 'en'=>'English', 'hi'=>'हिन्दी'];
    private const TYPES = [
        'front'   => 'হোমপেজ',
        'post'    => 'প্রবন্ধ',
        'page'    => 'পেজ',
        'tax'     => 'ট্যাগ ও বিভাগ',
        'archive' => 'আর্কাইভ',
        'kb'      => 'জ্ঞানকোষ',
        'opinion' => 'মতামত',
    ];
    private const EXAMPLES = [
        'bn' => [
            'front'=>'', 'post'=>'বিজ্ঞান কীভাবে কাজ করে', 'page'=>'আমাদের সম্পর্কে',
            'tax'=>'দর্শন', 'archive'=>'ডিসেম্বর ২০২৬', 'kb'=>'যুক্তি কাকে বলে?', 'opinion'=>'মতপ্রকাশের স্বাধীনতা',
        ],
        'en' => [
            'front'=>'', 'post'=>'How Science Works', 'page'=>'About Us',
            'tax'=>'Philosophy', 'archive'=>'December 2026', 'kb'=>'What Is Logic?', 'opinion'=>'Freedom of Expression',
        ],
        'hi' => [
            'front'=>'', 'post'=>'विज्ञान कैसे काम करता है', 'page'=>'हमारे बारे में',
            'tax'=>'दर्शन', 'archive'=>'दिसंबर २०२६', 'kb'=>'तर्क क्या है?', 'opinion'=>'अभिव्यक्ति की स्वतंत्रता',
        ],
    ];

    public static function render(array $profiles, array $defaults, bool $enabled, bool $ready): void {
        $host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
        ?>
        <form id="ssb-languages" lang="bn" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="ssb_language_save">
            <?php wp_nonce_field('ssb_language_save'); ?>
            <div class="ssbl-intro">
                <div>
                    <h2>ভাষাভিত্তিক টাইটেল ও শেয়ার প্রিভিউ</h2>
                    <p>Jetpack-এর নিজস্ব প্রিভিউতে ইংরেজি দেখা যেতে পারে। এখানে প্রতিটি ভাষার জন্য আলাদা টাইটেল ও হোমপেজের বিবরণ ঠিক করুন। প্রকাশিত পেজে হাতে লেখা ও আমদানি করা SEO টাইটেল অগ্রাধিকার পাবে।</p>
                </div>
                <label class="ssbl-enable">
                    <input type="checkbox" name="enabled" value="1" <?php checked($enabled); ?>>
                    ভাষাভিত্তিক SEO চালু রাখুন
                </label>
            </div>
            <?php if (!$ready) : ?>
                <p class="ssb-alert">সেটিংস সংরক্ষণ করতে পারবেন। প্রকাশিত পেজে ফল দেখতে Jetpack SEO সক্রিয় থাকতে হবে।</p>
            <?php endif; ?>
            <div class="ssbl-tabs" role="tablist" aria-label="ভাষা বেছে নিন" hidden>
                <?php foreach (self::LANGS as $code=>$name) : ?>
                    <button type="button" role="tab" id="ssbl-tab-<?php echo esc_attr($code); ?>" lang="<?php echo esc_attr($code); ?>"
                        aria-controls="ssbl-panel-<?php echo esc_attr($code); ?>" aria-selected="<?php echo 'bn' === $code ? 'true' : 'false'; ?>"
                        tabindex="<?php echo 'bn' === $code ? '0' : '-1'; ?>">
                        <span aria-hidden="true"><?php echo esc_html(strtoupper($code)); ?></span>
                        <?php echo esc_html($name); ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php foreach (self::LANGS as $code=>$name) :
                $profile = $profiles[$code];
                $fallback = $defaults[$code];
                $id = 'ssbl-'.$code.'-';
                $field = 'profiles['.$code.']';
                ?>
                <section id="ssbl-panel-<?php echo esc_attr($code); ?>" data-lang="<?php echo esc_attr($code); ?>"
                    data-label="<?php echo esc_attr($name); ?>" class="ssbl-panel">
                    <div class="ssb-box">
                        <div class="ssbl-row">
                            <h3>সাইটের পরিচয় · <span lang="<?php echo esc_attr($code); ?>"><?php echo esc_html($name); ?></span></h3>
                            <button type="button" class="ssbl-reset" data-reset hidden>এই ভাষার ডিফল্ট ফিরিয়ে আনুন</button>
                        </div>
                        <div class="ssbl-grid">
                            <div>
                                <?php foreach (['site'=>['সাইটের নাম',80], 'tagline'=>['ট্যাগলাইন',150]] as $key=>[$label,$max]) : ?>
                                    <div class="ssbl-field">
                                        <label for="<?php echo esc_attr($id.$key); ?>"><?php echo esc_html($label); ?></label>
                                        <input type="text" required lang="<?php echo esc_attr($code); ?>" maxlength="<?php echo (int)$max; ?>"
                                            name="<?php echo esc_attr($field.'['.$key.']'); ?>" id="<?php echo esc_attr($id.$key); ?>"
                                            value="<?php echo esc_attr($profile[$key]); ?>" data-key="<?php echo esc_attr($key); ?>"
                                            data-default="<?php echo esc_attr($fallback[$key]); ?>">
                                    </div>
                                <?php endforeach; ?>
                                <div class="ssbl-field">
                                    <div class="ssbl-row">
                                        <label for="<?php echo esc_attr($id.'description'); ?>">হোমপেজের মেটা বিবরণ <small>ঐচ্ছিক</small></label>
                                        <span class="ssbl-count" data-description-length hidden></span>
                                    </div>
                                    <textarea lang="<?php echo esc_attr($code); ?>" maxlength="350" rows="4" name="<?php echo esc_attr($field.'[description]'); ?>"
                                        id="<?php echo esc_attr($id.'description'); ?>" data-key="description" aria-describedby="<?php echo esc_attr($id.'fallback'); ?>"
                                        data-default="<?php echo esc_attr($fallback['description']); ?>"><?php echo esc_textarea($profile['description']); ?></textarea>
                                </div>
                                <div class="ssbl-field">
                                    <label for="<?php echo esc_attr($id.'image'); ?>">হোমপেজের শেয়ার ছবির URL <small>ঐচ্ছিক</small></label>
                                    <input type="url" maxlength="2048" placeholder="https://…" dir="ltr" data-key="image"
                                        name="<?php echo esc_attr($field.'[image]'); ?>" id="<?php echo esc_attr($id.'image'); ?>"
                                        data-default="<?php echo esc_attr($fallback['image']); ?>" value="<?php echo esc_attr($profile['image']); ?>"
                                        aria-describedby="<?php echo esc_attr($id.'fallback'); ?>">
                                    <p class="ssbl-note" id="<?php echo esc_attr($id.'fallback'); ?>">বিবরণ বা ছবির ঘর ফাঁকা রাখলে সেই ঘরের জন্য Jetpack-এর সেটিংস প্রযোজ্য হবে।</p>
                                </div>
                            </div>
                            <aside class="ssbl-sample" hidden>
                                <strong>হোমপেজ শেয়ারের নমুনা</strong>
                                <div class="ssbl-card">
                                    <div class="ssbl-card-head">
                                        <span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
                                        <span dir="ltr"><?php echo esc_html($host); ?></span>
                                    </div>
                                    <div lang="<?php echo esc_attr($code); ?>" class="ssbl-social-title" data-social-title></div>
                                    <p lang="<?php echo esc_attr($code); ?>" data-social-description></p>
                                </div>
                                <p class="ssbl-note" data-social-image></p>
                                <p class="ssbl-note">হাতে দেওয়া SEO টাইটেল অগ্রাধিকার পাবে। সার্চ ইঞ্জিন প্রয়োজন অনুযায়ী আলাদা বিবরণ দেখাতে পারে।</p>
                            </aside>
                        </div>
                    </div>
                    <div class="ssb-box">
                        <div class="ssbl-row">
                            <h3>টাইটেলের কাঠামো</h3>
                            <label class="ssbl-paging" hidden><input type="checkbox" data-paging> দ্বিতীয় পৃষ্ঠার নমুনা দেখুন</label>
                        </div>
                        <p class="ssbl-note">কার্সর রেখে বাটন চাপলে সেখানে অংশটি বসবে। হোমপেজে <code>[site]</code> এবং অন্য টাইটেলগুলোতে <code>[title]</code> রাখুন। <code>[page]</code> না দিলেও পরবর্তী পৃষ্ঠায় নম্বর যোগ হবে।</p>
                        <?php foreach (self::TYPES as $kind=>$label) :
                            $tplId = $id.'tpl-'.$kind;
                            $tokens = ['site'=>'সাইটের নাম', 'tagline'=>'ট্যাগলাইন', 'page'=>'পৃষ্ঠা নম্বর'];
                            if ('front' !== $kind) {
                                $tokens = ['title'=>'মূল শিরোনাম'] + $tokens;
                            }
                            ?>
                            <div class="ssbl-template" data-template="<?php echo esc_attr($kind); ?>" data-sample="<?php echo esc_attr(self::EXAMPLES[$code][$kind]); ?>">
                                <div class="ssbl-row">
                                    <label for="<?php echo esc_attr($tplId); ?>"><?php echo esc_html($label); ?></label>
                                    <span class="ssbl-count" data-length hidden></span>
                                </div>
                                <input id="<?php echo esc_attr($tplId); ?>" type="text" lang="<?php echo esc_attr($code); ?>" maxlength="200" required spellcheck="false"
                                    name="<?php echo esc_attr($field.'[templates]['.$kind.']'); ?>" value="<?php echo esc_attr($profile['templates'][$kind]); ?>"
                                    data-default="<?php echo esc_attr($fallback['templates'][$kind]); ?>" aria-describedby="<?php echo esc_attr($tplId.'-hint'); ?>">
                                <div class="ssbl-tokens" role="group" aria-label="<?php echo esc_attr($label.' টাইটেলে অংশ যোগ করুন'); ?>" hidden>
                                    <?php foreach ($tokens as $token=>$nameToken) : ?>
                                        <button type="button" data-token="<?php echo esc_attr('['.$token.']'); ?>"><span aria-hidden="true">+</span> <?php echo esc_html($nameToken); ?></button>
                                    <?php endforeach; ?>
                                </div>
                                <div class="ssbl-result" id="<?php echo esc_attr($tplId.'-hint'); ?>">
                                    <span data-preview lang="<?php echo esc_attr($code); ?>"></span>
                                    <span data-warning hidden></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
            <noscript><p>লাইভ প্রিভিউ ও বাটন ব্যবহার করতে JavaScript চালু করুন। টেমপ্লেটে সরাসরি [site], [tagline], [title] ও [page] লিখতেও পারেন।</p></noscript>
            <div class="ssbl-save">
                <span role="status" aria-live="polite" data-save-state>তিন ভাষার পরিবর্তন একসঙ্গে সংরক্ষিত হবে।</span>
                <input type="hidden" name="complete" value="1">
                <button type="submit" class="button button-primary">সব ভাষার সেটিংস সংরক্ষণ করুন</button>
            </div>
        </form>
        <?php
    }
}
