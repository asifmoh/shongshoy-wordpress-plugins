<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Cloud_Evidence {
    const ID_BASE = 1000000000000;
    const ORDINALS = 1000;

    private static function sections( $id ) {
        static $cache = array();
        if ( array_key_exists( $id, $cache ) ) { return $cache[ $id ]; }
        if ( count( $cache ) >= 4 ) { $cache = array(); }
        $article = SHAI_Cloud::public_reference( $id );
        if ( ! $article ) { return $cache[ $id ] = array(); }
        try { $sections = SHAI_Text::chunks( get_post( $id )->post_content ); }
        catch ( Throwable $error ) { return $cache[ $id ] = array(); }
        $rows = array();
        foreach ( $sections as $ordinal => $section ) {
            $chunk_id = self::ID_BASE + $id * self::ORDINALS + $ordinal;
            $rows[ $chunk_id ] = $article + array( 'chunk_id' => $chunk_id, 'ordinal' => $ordinal, 'heading' => $section['heading'],
                'body' => $section['text'], 'excerpt' => SHAI_Text::cut( $section['text'], 420 ) );
        }
        return $cache[ $id ] = $rows;
    }

    public static function source_rows( $ids ) {
        $rows = array();
        foreach ( $ids as $chunk_id ) {
            if ( $chunk_id < self::ID_BASE + self::ORDINALS ) { continue; }
            $id = intdiv( $chunk_id - self::ID_BASE, self::ORDINALS );
            $sections = self::sections( $id );
            if ( isset( $sections[ $chunk_id ] ) ) { $rows[ $chunk_id ] = $sections[ $chunk_id ]; }
        }
        return $rows;
    }

    public static function revalidate( $saved ) {
        $rows = array();
        foreach ( array_slice( $saved, 0, 8 ) as $reference ) {
            if ( ! is_array( $reference ) || ! isset( $reference['post_id'], $reference['ordinal'], $reference['chunk_id'], $reference['modified'] ) ) { continue; }
            $id = (int) $reference['post_id'];
            $chunk_id = (int) $reference['chunk_id'];
            $sections = self::sections( $id );
            // Small legacy articles start at ordinal zero. The streamed legacy extractor may differ.
            $current = $sections[ self::ID_BASE + $id * self::ORDINALS + (int) $reference['ordinal'] ] ?? null;
            if ( ! $current || $current['modified'] !== $reference['modified'] ||
                $current['heading'] !== ( $reference['heading'] ?? null ) || $current['excerpt'] !== ( $reference['excerpt'] ?? null ) ) { continue; }
            if ( $chunk_id < self::ID_BASE ) {
                $current['chunk_id'] = $chunk_id;
                $current['fingerprint'] = (string) ( $reference['fingerprint'] ?? '' );
            } elseif ( $current['fingerprint'] !== ( $reference['fingerprint'] ?? null ) ) { continue; }
            $rows[ $chunk_id ] = $current;
        }
        return $rows;
    }

    public static function picker( $id, $query, $page ) {
        global $wpdb;
        if ( $id ) { $ids = array( $id ); }
        elseif ( $query !== '' ) {
            $matches = SHAI_Cloud::find( $query );
            if ( is_wp_error( $matches ) ) { return $matches; }
            $ids = array_slice( array_unique( array_column( $matches, 'post_id' ) ), 0, 4 );
        } else {
            $ids = $wpdb->get_col( 'SELECT post_id FROM ' . SHAI_Cloud::table() . ' WHERE published=1 AND dirty=0 ORDER BY post_id DESC LIMIT 4' );
        }
        $matches = array();
        foreach ( $ids as $article ) {
            foreach ( self::sections( (int) $article ) as $key => $row ) {
                if ( ! $id || !$query || false !== stripos( $row['heading'] . ' ' . $row['title'] . ' ' . $row['body'], $query ) ) {
                    $matches[ $key ] = $row;
                }
            }
        }
        return array_slice( $matches, ( $page - 1 ) * 8, 9, true );
    }

    public static function audit( $id, $page ) {
        $record = SHAI_Cloud::record( $id );
        $sections = self::sections( $id );
        if ( ! $sections ) { return new WP_Error( 'shai_article', 'No current synchronized sections for this article.' ); }
        $grouped = array();
        foreach ( $sections as $section ) {
            $heading = $section['heading'];
            if ( ! isset( $grouped[ $heading ] ) ) {
                $grouped[ $heading ] = array( 'heading' => $heading, 'chunks' => 0, 'first_chunk' => $section['ordinal'] );
            }
            ++$grouped[ $heading ]['chunks'];
            $grouped[ $heading ]['last_chunk'] = $section['ordinal'];
        }
        $pages = max( 1, (int) ceil( count( $grouped ) / 50 ) );
        $page = max( 1, min( $pages, (int) $page ) );
        return array( 'post_id' => (int) $id, 'title' => reset( $sections )['title'], 'chunks' => count( $sections ), 'headings' => count( $grouped ),
            'rows' => array_slice( array_values( $grouped ), ( $page - 1 ) * 50, 50 ), 'page' => $page, 'pages' => $pages,
            'pending' => (int) ( $record['dirty'] ?? 0 ), 'indexed_at' => (int) ( $record['synced'] ?? 0 ), 'stale' => false );
    }
}
