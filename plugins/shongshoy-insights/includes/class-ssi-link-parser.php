<?php
/** Durable bookmark adapter; HTML tokenization remains owned by WordPress. */
defined( 'ABSPATH' ) || exit;
if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) { return; }

final class SSI_Link_Parser extends WP_HTML_Tag_Processor {
	public function checkpoint() {
		if ( ! $this->set_bookmark( 'ssi-resume' ) ) { return null; }
		$span = $this->bookmarks['ssi-resume'];
		return array( 'start' => $span->start, 'length' => $span->length );
	}

	public function resume( array $marker, $bytes ) {
		$start = $marker['start'] ?? -1;
		$length = $marker['length'] ?? 0;
		if ( ! is_int( $start ) || ! is_int( $length ) || $start < 0 || $length < 1 || $start + $length > $bytes ) { return false; }
		$this->bookmarks['ssi-resume'] = new WP_HTML_Span( $start, $length );
		return $this->seek( 'ssi-resume' );
	}
}
