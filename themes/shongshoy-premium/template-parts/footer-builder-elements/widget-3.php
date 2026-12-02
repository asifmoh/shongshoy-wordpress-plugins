<?php

$sidebar = function_exists( 'shongshoy_premium_polylang_sidebar_id' ) ? shongshoy_premium_polylang_sidebar_id( 'colormag_footer_sidebar_three_upper' ) : 'colormag_footer_sidebar_three_upper';
dynamic_sidebar( $sidebar );
