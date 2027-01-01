<?php
defined( 'ABSPATH' ) || exit;

/**
 * Compact conversational context. Only reader text and revalidated past answers
 * are model context. They are never appended to the current evidence set.
 */
final class SHAI_Dialogue {
    public static function language( $question, $memory = array(), $ui = '' ) {
        $text = self::without_urls( $question );
        $base = SHAI_Search::language( $text );
        if ( preg_match( '/(?:বাংলায়|বাংলায়|বাংলা ভাষা[য়য়]+|ইংরেজিতে|in (?:english|bengali|bangla)\b)/iu', $text ) ) {
            return $base;
        }
        // Banglish signals require a distinctive word or phrase, not "ki" in a name.
        if ( preg_match( '/\b(?:banglay|banglate|onubad|onubadh|bolun|bolo|bujhiye|bujhao|kibhabe|kivabe|udahoron|udaharan|proman|bistarito|er ki|er mane|ki bole|keno|kotha[yie])\b/iu', $text ) ) {
            return 'bn';
        }
        if ( preg_match( '/^(?:what|where|when|why|who|how|can |explain |translate )/iu', $text ) && 'en' === $base ) {
            return 'en';
        }
        if ( preg_match( '/(?:^| )(?:কী|কি|কেন|কীভাবে|কিভাবে|বলো|বলুন|দাও|দিন|ব্যাখ্যা|প্রমাণ|কবে|কত|মানে|বলবেন|সম্পর্কে|জানতে)(?: |$)/u', SHAI_Text::normalize( $text ) ) ) {
            return 'bn';
        }
        if ( preg_match( '/[a-z]|[\x{0985}-\x{09B9}]/iu', $text ) ) { return $base; }
        // A bare reference, an Arabic quote, or an article link has no reply language.
        $last = $memory['language'] ?? '';
        if ( in_array( $last, array( 'bn', 'en' ), true ) ) { return $last; }
        if ( preg_match( '/[০-৯]/u', $text ) ) { return 'bn'; }
        return 'en' === $ui ? 'en' : 'bn';
    }

    public static function without_urls( $text ) {
        return trim( preg_replace( '~https?://[^\s<>]+~iu', ' ', $text ) ?? '' );
    }

    private static function turns() {
        return max( 1, min( 10, (int) SHAI_Config::get( 'history_turns' ) ) );
    }

    // Keep an extract of whole sentences. Prefer the conclusion and a closing
    // qualification. A single overlong sentence cannot safely be abbreviated.
    private static function extract( $answer, $budget ) {
        $answer = trim( preg_replace( '/\[S\d+\]/i', '', $answer ) ?? '' );
        if ( strlen( $answer ) <= $budget ) { return $answer; }
        $parts = preg_split( '/(?<=[।!?…])\s+|(?<=\.)\s+(?=[\p{Lu}\x{0980}-\x{09FF}])/u', $answer, -1, PREG_SPLIT_NO_EMPTY );
        if ( ! $parts || count( $parts ) < 2 ) { return ''; }
        $end = array_pop( $parts );
        $start = array_shift( $parts );
        if ( strlen( $start ) + 4 > $budget ) { return ''; }
        $tail = strlen( $start ) + strlen( $end ) + 5 <= $budget ? ' … ' . $end : ' …';
        foreach ( $parts as $part ) {
            if ( strlen( $start ) + 1 + strlen( $part ) + strlen( $tail ) > $budget ) { break; }
            $start .= ' ' . $part;
        }
        return $start . $tail;
    }

    private static function references( $rows ) {
        $refs = array();
        foreach ( $rows as $row ) {
            $id = (int) $row['post_id'];
            $refs[ $id ] = array_intersect_key( $row, array_flip( array( 'post_id', 'modified', 'fingerprint' ) ) ) + array( 'heading' => '' );
        }
        return array_values( $refs );
    }

    private static function usable( $turn ) {
        return empty( $turn['link_only'] ) && 'cited' === ( $turn['data']['sources_state'] ?? '' )
            && ! empty( $turn['data']['answer'] ) && ! empty( $turn['question'] );
    }

    public static function compact( $memory ) {
        $compact = array_intersect_key( $memory, array_flip( array(
            'topic', 'required', 'focus', 'language', 'article', 'context_epoch', 'last_issue', 'transcript_trimmed',
        ) ) );
        $compact['until'] = time() + 60 * (int) SHAI_Config::get( 'session_minutes' );
        $compact['matches'] = self::references( array_slice( $memory['matches'], 0, 8 ) );
        $compact['turns'] = array();
        $available = array();
        foreach ( $memory['turns'] as $turn ) {
            if ( (int) ( $turn['context_epoch'] ?? 0 ) !== (int) ( $memory['context_epoch'] ?? 0 ) || ! self::usable( $turn ) ) { continue; }
            $available[] = $turn;
        }
        if ( count( $available ) > self::turns() ) { $compact['transcript_trimmed'] = true; }
        $available = array_reverse( array_slice( $available, -self::turns() ) );
        // Work backwards. Reserve space for earlier turns within the signed token.
        foreach ( $available as $i => $turn ) {
            $q = self::without_urls( $turn['question'] ) ?: ( $memory['topic'] ?? '' );
            $saved = array(
                'question' => $q,
                'data' => array( 'answer' => '', 'sources_state' => 'cited' ),
                'matches' => self::references( $turn['matches'] ?? array() ),
                'context_epoch' => (int) ( $turn['context_epoch'] ?? 0 ),
            );
            $left = 15400 - strlen( SHAI_Search::json( $compact ) ) - strlen( SHAI_Search::json( $saved ) );
            $budget = min( 7800, max( 500, (int) floor( $left / min( 3, count( $available ) - $i ) ) ) );
            $clean = trim( preg_replace( '/\[S\d+\]/i', '', $turn['data']['answer'] ) ?? '' );
            $saved['data']['answer'] = self::extract( $clean, min( $left, $budget ) );
            if ( ! empty( $turn['abridged'] ) || $clean !== $saved['data']['answer'] ) {
                $saved['abridged'] = $compact['transcript_trimmed'] = true;
            }
            if ( ! $q || ! $saved['data']['answer'] || strlen( SHAI_Search::json( $saved ) ) + strlen( SHAI_Search::json( $compact ) ) > 15700 ) {
                $compact['transcript_trimmed'] = true;
                break;
            }
            array_unshift( $compact['turns'], $saved );
        }
        if ( strlen( SHAI_Search::json( $compact ) ) > 15900 ) {
            unset( $compact['focus'], $compact['last_issue'] );
            $compact['transcript_trimmed'] = true;
        }
        return $compact;
    }

    public static function history( $turns, $epoch = null ) {
        $history = array();
        $state = count( $turns ) > self::turns() ? 'trimmed' : 'complete';
        $max = max( 1000, min( 12000, (int) SHAI_Config::get( 'history_bytes' ) ) );
        $last = $turns ? end( $turns ) : array();
        $epoch = $epoch ?? (int) ( $last['context_epoch'] ?? 0 );
        foreach ( array_reverse( array_slice( $turns, -self::turns() ) ) as $turn ) {
            if ( (int) ( $turn['context_epoch'] ?? 0 ) !== $epoch ) { break; }
            if ( ! self::usable( $turn ) ) { continue; }
            $refs = $turn['matches'] ?? array();
            if ( count( SHAI_Search::public_matches( $refs ) ) !== count( $refs ) ) {
                $state = $history ? 'trimmed' : 'omitted';
                break;
            }
            $q = self::without_urls( $turn['question'] );
            $answer = trim( preg_replace( '/\[S\d+\]/i', '', $turn['data']['answer'] ) ?? '' );
            $pair = array( array( 'role' => 'user', 'content' => $q ), array( 'role' => 'assistant', 'content' => '' ) );
            $budget = min( 8000, $max - strlen( SHAI_Search::json( array_merge( $pair, $history ) ) ) );
            $pair[1]['content'] = self::extract( $answer, $budget );
            $next = array_merge( $pair, $history );
            if ( ! $q || strlen( $q ) > 8000 || ! $pair[1]['content'] || strlen( SHAI_Search::json( $next ) ) > $max ) {
                $state = $history ? 'trimmed' : 'omitted';
                break;
            }
            if ( ! empty( $turn['abridged'] ) || $pair[1]['content'] !== $answer ) { $state = 'trimmed'; }
            $history = $next;
        }
        return array( 'messages' => $history, 'state' => $state );
    }
}
