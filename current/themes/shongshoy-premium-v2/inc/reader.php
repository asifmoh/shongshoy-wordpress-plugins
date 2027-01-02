<?php
/** Reading controls and localised editorial details. */
defined( 'ABSPATH' ) || exit;

function shongshoy_local_number( $value ) {
	return shongshoy_pwa_label(
		strtr( (string) $value, array( '0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯' ) ),
		(string) $value
	);
}

/** Localized display date only. Keep the ISO datetime attribute unchanged. */
function shongshoy_home_date( $post ) {
    $lang = shongshoy_premium_polylang_language();
    if ( 'de' === $lang || 'ar' === $lang ) {
        $date = get_post_datetime( $post );
        if ( $date ) {
            $months = 'ar' === $lang
                ? array( 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر' )
                : array( 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );
            return $date->format( 'de' === $lang ? 'j. ' : 'j ' ) . $months[ (int) $date->format( 'n' ) - 1 ] . $date->format( ' Y' );
        }
    }
    return shongshoy_local_number( get_the_date( '', $post ) );
}

function shongshoy_minutes( $post_id ) {
	$words = wp_strip_all_tags( strip_shortcodes( (string) get_post_field( 'post_content', $post_id, 'raw' ) ) );
	$count = preg_match_all( '/[\p{L}\p{N}][\p{L}\p{M}\p{N}\x{200C}\x{200D}’\x27-]*/u', $words );
	return (int) ceil( $count / 200 );
}

function shongshoy_duration() {
	if ( post_password_required() || ! is_single() ) return;
	$minutes = shongshoy_minutes( get_the_ID() );
	if ( ! $minutes ) return;
	echo '<span class="sj-duration">';
	shongshoy_icon( 'clock' );
	echo esc_html( shongshoy_local_number( $minutes ) . shongshoy_pwa_label( ' মিনিট পাঠ', ' min read' ) ) . '</span>';
}

function shongshoy_tone( $slug ) {
	$base = preg_replace( '/[-_](?:bn|en|hi)$/i', '', $slug );
	return match ( $base ) {
		'feminism', 'gender', 'women' => 'rose',
		'history', 'culture','sticky','editorial' => 'amber',
		'science', 'evolution', 'human-rights' => 'jade',
		'philosophy','psychology','skepticism' => 'iris',
		'islam','religion','hinduism' => 'ocean',
		default => 'sky',
	};
}

function shongshoy_topics() {
	$terms = get_the_category();
	if ( ! $terms ) return;
	echo '<div class="sj-topics">';
	foreach ( $terms as $term ) {
		$url = get_category_link( $term );
		if ( is_wp_error( $url ) ) continue;
		printf( '<a class="sj-topic" data-tone="%s" href="%s">%s</a>', esc_attr( shongshoy_tone( $term->slug ) ), esc_url( $url ), esc_html( $term->name ) );
	}
	echo '</div>';
}

function shongshoy_author_box() {
	if ( ! is_singular( array( 'post', 'opinion' ) ) || post_password_required() || ! get_theme_mod( 'sj_author', true ) ) return;
	$id = (int) get_the_author_meta( 'ID' );
	if ( ! $id ) return;
	$bio = ss_theme_author_bio( $id );
	?>
	<section class="sj-author-box">
		<?php echo get_avatar( $id, 76, '', '', array( 'loading' => 'lazy' ) ); ?>
		<div><small><?php echo esc_html( shongshoy_pwa_label( 'লেখক পরিচিতি', 'About the author' ) ); ?></small>
		<h2><a href="<?php echo esc_url( get_author_posts_url( $id ) ); ?>"><?php echo esc_html( ss_theme_author_name( $id ) ); ?></a></h2>
		<?php if ( $bio ) : ?><p><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $bio ), 75 ) ); ?></p><?php endif; ?>
		<a class="sj-author-all" href="<?php echo esc_url( get_author_posts_url( $id ) ); ?>"><?php echo esc_html( shongshoy_pwa_label( 'লেখকের সব লেখা', 'All articles by this author' ) ); ?> <?php shongshoy_icon( 'next' ); ?></a></div>
	</section>
	<?php
}

function shongshoy_saved_button() {
	if ( ! get_theme_mod( 'sj_bookmarks', true ) ) return;
	?>
	<button type="button" class="sj-button sj-saved-button" hidden data-sj-saved aria-haspopup="dialog" aria-controls="sj-library">
		<?php shongshoy_icon( 'bookmark' ); ?><span><?php echo esc_html( shongshoy_mast_labels()['saved'] ); ?></span>
	</button>
	<?php
}

function shongshoy_library() {
	if ( ! get_theme_mod( 'sj_bookmarks', true ) ) return;
	?>
	<dialog id="sj-library" aria-labelledby="sj-library-title" data-remove="<?php echo esc_attr( shongshoy_pwa_label( 'তালিকা থেকে সরান', 'Remove from list' ) ); ?>">
		<div><h2 id="sj-library-title"><?php echo esc_html( shongshoy_mast_labels()['saved'] ); ?></h2>
		<form method="dialog"><button class="sj-button" aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'বন্ধ করুন', 'Close' ) ); ?>"><?php shongshoy_icon( 'close' ); ?></button></form></div>
		<p class="sj-empty"><?php echo esc_html( shongshoy_pwa_label( 'কোনো লেখায় বুকমার্ক চাপলে এখানে তার লিংক পাবেন।', 'Bookmark an article to find it here.' ) ); ?></p>
		<ol></ol>
		<small><?php echo esc_html( shongshoy_pwa_label( 'এই ব্রাউজারে সর্বশেষ ৫০টি লিংক থাকে। অফলাইনে পড়ার জন্য অ্যাপের মেনু দেখুন।', 'The last 50 links are kept in this browser. Check the app menu for offline availability.' ) ); ?></small>
	</dialog>
	<?php
}
add_action( 'wp_footer', 'shongshoy_library', 8 );

function shongshoy_reader_tools( $article = null ) {
	$article = get_post( $article );
	if ( ! $article || ! is_single() || post_password_required( $article ) || ! get_theme_mod( 'sj_reading_tools', true ) ) return;
	?>
	<div class="sj-read-tools" role="group" aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'পড়ার সুবিধা', 'Reading options' ) ); ?>" hidden>
		<a class="sj-button" data-contents hidden href="#toc_container"><?php shongshoy_icon( 'list' ); ?><span><?php echo esc_html( shongshoy_pwa_label( 'সূচিপত্র', 'Contents' ) ); ?></span></a>
		<button class="sj-button" type="button" data-smaller aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'অক্ষর ছোট করুন', 'Smaller text' ) ); ?>"><?php echo esc_html( shongshoy_pwa_label( 'অ−', 'A−' ) ); ?></button>
		<button type="button" class="sj-button" data-larger aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'অক্ষর বড় করুন', 'Larger text' ) ); ?>"><?php echo esc_html( shongshoy_pwa_label( 'অ+', 'A+' ) ); ?></button>
		<span class="screen-reader-text" data-size-msg role="status"></span>
		<?php if ( get_theme_mod( 'sj_bookmarks', true ) && 'publish' === get_post_status( $article ) && ! $article->post_password && ! is_preview() ) : ?>
		<button class="sj-button" type="button" data-bookmark data-url="<?php echo esc_url( get_permalink( $article ) ); ?>" data-title="<?php echo esc_attr( wp_strip_all_tags( get_the_title( $article ) ?: get_the_date( '', $article ) ) ); ?>" aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'বুকমার্ক', 'Bookmark' ) ); ?>" aria-pressed="false"><?php shongshoy_icon( 'bookmark' ); ?></button>
		<?php endif; ?>
		<span class="sj-progress" aria-hidden="true"></span>
	</div>
	<?php
}

// KB owns the article markup. Mount the controls only when its article is present.
add_action( 'wp_footer', static function () {
    if ( ! get_query_var( 'ss_kb_view' ) || ! is_singular( 'knowledgebase' ) || ! get_theme_mod( 'sj_reading_tools', true ) ) return;
    $article = get_queried_object();
    if ( ! $article instanceof WP_Post || 'publish' !== $article->post_status || $article->post_password ) return;
    echo '<template id="sj-kb-tools">';
    shongshoy_reader_tools( $article );
    echo '</template>';
}, 5 );

function shongshoy_language_tool( $wide = false ) {
	if ( shortcode_exists( 'shongshoy_language_switcher' ) ) {
		$format = $wide ? 'name' : 'flag_code';
		$out = do_shortcode( '[shongshoy_language_switcher layout="dropdown" format="' . $format . '" align="right"]' );
		if ( $wide && $out ) {
			$tag = new WP_HTML_Tag_Processor( $out );
			if ( $tag->next_tag( 'summary' ) ) {
				$tag->set_attribute( 'aria-label', shongshoy_mast_labels()['language'] . ' · ' . wp_strip_all_tags( explode( '</summary>', $out )[0] ) );
				$out = $tag->get_updated_html();
			}
		}
		if ( trim( $out ) ) {
			remove_action( 'wp_footer', array( 'Shongshoy_Polylang_Language_Switcher', 'render_floating' ), 30 );
			echo '<div class="sj-language">' . $out . '</div>';
		}
	} elseif ( function_exists( 'pll_the_languages' ) ) {
		$languages = pll_the_languages( array( 'raw' => 1, 'echo' => 0 ) );
		if ( ! is_array( $languages ) ) return;
		echo '<div class="sj-language">';
		foreach ( $languages as $lang ) {
			if ( empty( $lang['current_lang'] ) && ! empty( $lang['url'] ) ) {
				printf( '<a class="sj-button" hreflang="%s" href="%s">%s</a>', esc_attr( $lang['slug'] ), esc_url( $lang['url'] ), esc_html( strtoupper( $lang['slug'] ) ) );
			}
		}
		echo '</div>';
	}
}
add_action( 'wp_enqueue_scripts', static function () {
	if ( shortcode_exists( 'shongshoy_language_switcher' ) && wp_style_is( 'shongshoy-polylang-language-switcher', 'registered' ) ) wp_enqueue_style( 'shongshoy-polylang-language-switcher' );
}, 35 );

add_action( 'customize_register', static function ( $manager ) {
	foreach ( array(
		'sj_bookmarks' => array( 'Reading list', true ),
		'sj_author' => array( 'Author details after articles', true ),
		'sj_reading_tools' => array( 'Article toolbar and reading progress', true ),
		'sj_compact_home' => array( 'Show long homepage lists in two steps', true ),
		'sj_header_extra' => array( 'Display optional header widgets', false ),
		'shongshoy_premium_sidebar_sticky' => array( 'Keep the last sidebar widget in view', false ),
		'shongshoy_premium_image_variants_enabled' => array( 'Optimize external homepage images', true ),
	) as $key => list( $label, $default ) ) {
		$manager->add_setting( $key, array( 'default' => $default, 'sanitize_callback' => 'wp_validate_boolean' ) );
		$manager->add_control( $key, array( 'type' => 'checkbox', 'section' => 'shongshoy_layout', 'label' => $label ) );
	}
}, 21 );

add_filter( 'body_class', static function ( $classes ) {
	if ( get_theme_mod( 'shongshoy_premium_sidebar_sticky', false ) ) $classes[] = 'sj-sticky-rail';
	return $classes;
} );
