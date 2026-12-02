<?php
/**
 * The template for displaying language-aware Google PSE results.
 */

get_header(); ?>

<div id="cm-content" class="cm-content">
	<div class="cm-container">
        <div class="cm-row ss-search-layout">
            <div id="cm-primary" class="cm-primary">
                <section class="widget" style="padding: 20px; background: #fff; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                    
                    <header class="page-header" style="margin-bottom: 20px; border-bottom: 2px solid #20619c; padding-bottom: 10px;">
                        <div style="font-size: 22px; font-weight: bold; color: #333;">
                            <?php echo esc_html( shongshoy_premium_polylang_ui_text( 'search_title', 'অনুসন্ধানের ফলাফল' ) ); ?>: "<?php echo esc_html( get_search_query() ); ?>"
                        </div>
                    </header>

<form role="search" method="get" class="ss-search-form" action="<?php echo esc_url( function_exists( 'shongshoy_premium_polylang_home_url' ) ? shongshoy_premium_polylang_home_url() : home_url( '/' ) ); ?>" style="margin-bottom: 20px;">
    <input 
        type="search" 
        class="ss-search-input" 
        name="s" 
        value="<?php echo esc_attr( get_search_query() ); ?>" 
        placeholder="<?php echo esc_attr( shongshoy_premium_polylang_ui_text( 'search_placeholder', 'নতুন করে অনুসন্ধান করুন...' ) ); ?>" 
		aria-label="<?php echo esc_attr( shongshoy_premium_polylang_ui_text( 'search_button', 'অনুসন্ধান' ) ); ?>"
    >
    <button type="submit" class="ss-search-button"><?php echo esc_html( shongshoy_premium_polylang_ui_text( 'search_button', 'অনুসন্ধান' ) ); ?></button>
</form>

					<div class="gcse-searchresults-only" data-queryParameterName="s"></div>

                </section>
            </div>

            <?php get_sidebar(); ?>
        </div>
    </div>
</div>

<?php get_footer(); ?>
