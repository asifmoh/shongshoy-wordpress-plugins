<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Chat_State {
    const DIAGNOSTIC = 'shai_last_chat_issue';

    public static function session_key( $conversation ) {
        $session = SHAI_Guest::session();
        if ( ! $session || ! preg_match( '/\A[a-f0-9]{32}\z/D', $conversation ) ) {
            return '';
        }
        return 'shai_turn_' . hash_hmac( 'sha256', get_current_user_id() . '|' . $session . '|' . $conversation, wp_salt( 'nonce' ) );
    }

    public static function is_related_request( $question ) {
        $phrase = SHAI_Text::normalize( $question );
        return (bool) preg_match(
            '/^(?:please )?(?:(?:can|could|would) you )?(?:(?:give|show|send)(?: me)? )?(?:the )?(?:(?:related|relevant|matching) (?:articles?|links?)|(?:article|source) links?)(?: please)?$/D',
            $phrase
        ) || (bool) preg_match(
            '/^(?:দয়া করে )?(?:সংশয়ের )?(?:আগের |সম্পর্কিত |প্রাসঙ্গিক )?(?:লেখা|আর্টিকেল|প্রবন্ধ|লিঙ্ক|লিংক)(?:টি|টা|গুলো|গুলি|টির)?(?: লিঙ্ক| লিংক)?(?: দাও| দিন| দেখাও| দেখান| পাঠাও| পাঠান)?$/uD',
            $phrase
        );
    }

    public static function save_turn( $key, $question, $matches ) {
        if ( $key ) {
            set_transient( $key, array( 'question' => $question, 'matches' => $matches ), 30 * MINUTE_IN_SECONDS );
        }
    }

    public static function related( $key ) {
        $turn = $key ? get_transient( $key ) : false;
        return is_array( $turn ) ? SHAI_Search::public_matches( $turn['matches'] ) : array();
    }

    public static function issue( $code, $status = 0 ) {
        // Fixed internal codes only: do not log requests, provider bodies, URLs or credentials.
        $previous = get_option( self::DIAGNOSTIC, array() );
        if ( ( $previous['code'] ?? '' ) === $code && ( $previous['status'] ?? 0 ) === $status && time() - ( $previous['time'] ?? 0 ) < 60 ) {
            return;
        }
        update_option( self::DIAGNOSTIC, array( 'code' => $code, 'status' => (int) $status, 'time' => time() ), false );
    }
}
