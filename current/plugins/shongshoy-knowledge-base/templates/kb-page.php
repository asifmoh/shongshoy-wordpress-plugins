<?php
/**
 * Frontend wrapper.
 *
 * @package ShongshoyKB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
Shongshoy_KB::instance()->render();
get_footer();
