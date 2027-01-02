<?php
/** Site Edition — language launch, independent of the page and post tables. */
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;
$code=Routes::current();
$lang=Store::languages()[$code];
$ar=$code==='ar';
$labels=$ar ? [
    'edition'=>'النسخة العربية',
    'heading'=>'من أجل حرية الفكر',
    'intro'=>'كيف نعرف أن ما نؤمن به صحيح؟ في شونشوي نطرح أسئلة عن العلم والدين والمجتمع، ونفحص الإجابات بالمنطق والأدلة.',
    'note'=>'ستجدون هنا مقالاتنا بالعربية عند نشرها.',
    'topics'=>'موضوعاتنا',
    'guide'=>'اختر موضوعًا لتقرأ عن الأسئلة التي نتناولها.',
    'languages'=>'اللغات',
    'explore'=>'تصفّح الموضوعات',
    'other'=>'اقرأ بلغات أخرى',
    'skip'=>'تخطَّ إلى المحتوى',
] : [
    'edition'=>'Deutsche Ausgabe',
    'heading'=>'Für freies Denken',
    'intro'=>'Woher wissen wir, ob das stimmt, was wir glauben? Bei Shongshoy prüfen wir Argumente und Belege aus Wissenschaft, Religion und Gesellschaft.',
    'note'=>'Hier erscheinen künftig unsere Beiträge auf Deutsch.',
    'topics'=>'Unsere Themen',
    'guide'=>'Wählen Sie ein Thema, um die Fragen dahinter zu entdecken.',
    'languages'=>'Sprachen',
    'explore'=>'Themen entdecken',
    'other'=>'In anderen Sprachen lesen',
    'skip'=>'Zum Inhalt springen',
];
// Use a bounded query independent of theme home sections and sticky posts.
$latest=get_posts([
    'post_type'=>'post','post_status'=>'publish','has_password'=>false,
    'lang'=>$code,'numberposts'=>3,'suppress_filters'=>false,
    'orderby'=>['date'=>'DESC','ID'=>'DESC'],'update_post_meta_cache'=>false,
    'update_post_term_cache'=>false,
]);
$latest=array_filter($latest,static fn($post)=>$post instanceof \WP_Post
    && $post->post_type==='post' && trim($post->post_title)!==''
    && Store::lang('p',$post->ID)===$code && Routes::visible($post->ID));
$topics=get_terms(['taxonomy'=>'category','hide_empty'=>false,'lang'=>$code,'orderby'=>'term_id','order'=>'ASC']);
if (is_wp_error($topics)) $topics=[];
$topics=array_filter($topics,static fn($term)=>Store::lang('t',$term->term_id)===$code && $term->description!=='');
$editions=Store::languages();
$links=static function(bool $other=false)use($editions,$code,$labels){
    echo '<nav aria-label="'.esc_attr($labels[$other?'other':'languages']).'">';
    foreach ($editions as $key=>$edition){
        if ($other && ($key===$code || !empty($edition['intro_home']))) continue;
        printf('<a data-slc-choice="%1$s" href="%2$s" lang="%1$s" hreflang="%1$s"%3$s><bdi>%4$s</bdi></a>',
            esc_attr($key),esc_url(Routes::home($key)),$key===$code?' aria-current="page"':'',esc_html($edition['name']));
    }
    echo '</nav>';
};
$brand=$lang['title']?:'Shongshoy';
$mark=get_template_directory_uri().'/assets/pwa/icon-512.png';
if (!file_exists(get_template_directory().'/assets/pwa/icon-512.png')) $mark=get_site_icon_url(512);
wp_enqueue_style('slc-intro',plugins_url('site/home.css',FILE),[],VERSION);
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php
// Jetpack normally supplies both. Only fill missing tags on these two virtual roots.
ob_start();
wp_head();
$head=ob_get_clean();
echo $head;
$parser=new \WP_HTML_Tag_Processor($head);
$canonical=$description=false;
while ($parser->next_tag()) {
    if ($parser->get_tag()==='LINK' && $parser->get_attribute('rel')==='canonical') $canonical=true;
    if ($parser->get_tag()==='META' && $parser->get_attribute('name')==='description') $description=true;
    if ($canonical && $description) break;
}
if (!$canonical) echo '<link rel="canonical" href="'.esc_url(Routes::home($code)).'">'."\n";
if (!$description && $lang['description']) echo '<meta name="description" content="'.esc_attr($lang['description']).'">'."\n";
unset($head,$parser);
?>
</head>
<body <?php body_class('slc-intro'); ?>>
<?php wp_body_open(); ?>
<div id="slc-launch">
<a class="screen-reader-text" href="#intro-main"><?= esc_html($labels['skip']) ?></a>
<header class="slc-bar">
    <a class="slc-brand" href="<?= esc_url(Routes::home($code)) ?>" data-slc-choice="<?= esc_attr($code) ?>"><?= esc_html($brand) ?></a>
    <?php $links(); ?>
</header>
<main id="intro-main">
    <section class="slc-cover" aria-labelledby="slc-title">
        <div class="slc-copy">
            <p class="slc-kicker"><?= esc_html($labels['edition']) ?></p>
            <h1 id="slc-title"><?= esc_html($labels['heading']) ?></h1>
            <p class="slc-lead"><?= esc_html($labels['intro']) ?></p>
            <?php if ($latest): ?>
            <section class="slc-latest" aria-labelledby="slc-latest-label">
                <h2 id="slc-latest-label"><?= $ar?'أحدث المقالات':'Neu erschienen' ?></h2>
                <?php foreach ($latest as $article): ?>
                    <a href="<?= esc_url(get_permalink($article)) ?>"><bdi><?= esc_html(get_the_title($article)) ?></bdi><span aria-hidden="true"><?= $ar?'←':'→' ?></span></a>
                <?php endforeach; ?>
            </section>
            <?php else: ?>
            <p class="slc-note"><?= esc_html($labels['note']) ?></p>
            <?php endif; ?>
            <div class="slc-topic-actions">
            <?php if ($topics): ?><a href="#slc-subjects" class="slc-jump"><?= esc_html($labels['explore']) ?>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M10 2v15m-6-6 6 6 6-6"/></svg>
            </a><?php endif; ?>
            <?php if (has_kb_edition($code) && class_exists('Shongshoy_KB') && in_array($code,\Shongshoy_KB::instance()->languages(),true) && !empty(\Shongshoy_KB::instance()->settings()['language_routes'])): ?>
            <a class="slc-jump slc-kb-entry" href="<?= esc_url(\Shongshoy_KB::instance()->base_url($code)) ?>">
                <?= $ar?'موسوعة شونشوي':'Wissensdatenbank' ?>
                <span aria-hidden="true"><?= $ar?'←':'→' ?></span>
            </a>
            <?php endif; ?>
            </div>
        </div>
        <?php if ($mark): ?>
        <div class="slc-portrait" aria-hidden="true">
            <img src="<?= esc_url($mark) ?>" alt="" width="512" height="512" fetchpriority="high">
            <svg viewBox="0 0 400 400" fill="none" stroke="currentColor" aria-hidden="true">
                <circle cx="200" cy="200" r="172"/><circle cx="200" cy="200" r="187" stroke-dasharray="1 9" stroke-width="3"/>
                <g fill="currentColor" stroke="none"><circle cx="68" cy="90" r="5"/><circle cx="332" cy="310" r="5"/>
                <path d="M334 43Q334 66 356 66Q334 66 334 89Q334 66 312 66Q334 66 334 43M52 302Q52 318 68 318Q52 318 52 334Q52 318 36 318Q52 318 52 302"/></g>
            </svg>
        </div>
        <?php endif; ?>
    </section>
    <?php if ($topics): ?>
    <section id="slc-subjects" aria-labelledby="slc-heading">
        <h2 id="slc-heading"><?= esc_html($labels['topics']) ?></h2>
        <p><?= esc_html($labels['guide']) ?></p>
        <div class="slc-topics">
        <?php $n=0; foreach ($topics as $topic): ?>
            <details>
                <summary><span aria-hidden="true"><?= esc_html(str_pad((string)++$n,2,'0',STR_PAD_LEFT)) ?></span><?= esc_html($topic->name) ?></summary>
                <p><?= esc_html(wp_strip_all_tags($topic->description)) ?></p>
            </details>
        <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
</main>
<footer class="slc-bar">
    <h2><?= esc_html($labels['other']) ?></h2>
    <?php $links(true); ?>
</footer>
</div>
<?php wp_footer(); ?>
</body>
</html>
