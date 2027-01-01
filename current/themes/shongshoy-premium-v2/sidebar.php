<?php
defined( 'ABSPATH' ) || exit;
foreach ( array( 'right', 'left' ) as $shongshoy_side ) {
	$shongshoy_area_id = shongshoy_area( 'shongshoy_' . $shongshoy_side . '_sidebar' );
	if ( is_active_sidebar( $shongshoy_area_id ) ) {
		echo '<aside class="sj-rail">';
		dynamic_sidebar( $shongshoy_area_id );
		echo '</aside>';
		break;
	}
}
