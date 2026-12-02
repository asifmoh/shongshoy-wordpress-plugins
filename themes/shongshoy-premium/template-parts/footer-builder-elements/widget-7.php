<?php

$sidebar = function_exists( 'shongshoy_premium_polylang_sidebar_id' ) ? shongshoy_premium_polylang_sidebar_id( 'colormag_footer_sidebar_four' ) : 'colormag_footer_sidebar_four';
dynamic_sidebar( $sidebar );
