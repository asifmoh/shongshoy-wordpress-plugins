<?php defined( 'ABSPATH' ) || exit; ?>
<form role="search" class="search-form" method="get" action="<?php echo esc_url( shongshoy_pwa_home_url() ); ?>">
	<label><span class="screen-reader-text"><?php esc_html_e( 'Search', 'shongshoy-premium' ); ?></span>
	<input type="search" name="s" class="search-field" placeholder="<?php echo esc_attr( shongshoy_pwa_label( 'কী খুঁজছেন?', 'What are you looking for?' ) ); ?>" required value="<?php echo esc_attr( get_search_query( false ) ); ?>"></label>
	<button class="sj-button" type="submit" aria-label="<?php esc_attr_e( 'Search', 'shongshoy-premium' ); ?>"><?php shongshoy_icon( 'search' ); ?></button>
</form>
