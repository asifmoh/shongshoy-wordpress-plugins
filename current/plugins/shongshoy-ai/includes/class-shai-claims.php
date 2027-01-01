<?php
/** Narrow, deterministic contradictions. This does not infer general semantic entailment. */
defined( 'ABSPATH' ) || exit;
final class SHAI_Claims {
    private static function numbers( $s ) {
        return strtr( $s, array( '০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9', '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9' ) );
    }

    /** Pair quantities with the nearest explicit stance. Do not equate sample size and vote count. */
    private static function votes( $text ) {
        $pairs = array();
        $text = self::numbers( $text );
        $terms = '(বিপক্ষে|বিরুদ্ধে|পক্ষে|against|opposed|supported|in favour|in favor|for)';
        $patterns = array(
            '/(?<![\p{L}\p{N}])(\d+)\s*(?:জন(?:ই|ও)?|people|respondents|participants|voters)?\s*(?:(?:মত দেন|ভোট দেন|ভোট দিয়েছেন|voted|were|are|were voting)\s+)?' . $terms . '(?![\p{L}\p{M}])/iu',
            '/(?<![\p{L}\p{M}])' . $terms . '\s+(?:(?:ছিলেন|ছিল|আছেন|মত দিয়েছেন|ভোট দিয়েছেন|were|are)\s+)?(\d+)\s*(?:জন|people|respondents|participants|voters)/iu',
        );
        foreach ( $patterns as $n => $pattern ) {
            preg_match_all( $pattern, $text, $hits, PREG_SET_ORDER );
            foreach ( $hits as $row ) {
                $stance = preg_match( '/^(?:বিপক্ষে|বিরুদ্ধে|against|opposed)$/iu', $row[2-$n] ) ? '-' : '+';
                $pairs[] = $stance . $row[1+$n];
            }
        }
        return $pairs;
    }

    public static function supported( $claim, $sources ) {
        if ( ! $sources ) return true;
        $evidence = implode( "\n", $sources );
        $source_votes = self::votes( $evidence );
        if ( $source_votes && array_diff( self::votes( $claim ), $source_votes ) ) return false;
        // A missing negation in otherwise identical, sufficiently long clauses reverses the result.
        $clauses = preg_split( '/[।!?\n]+/u', $claim, -1, PREG_SPLIT_NO_EMPTY );
        foreach ( $clauses as $clause ) {
            $line = SHAI_Text::normalize( $clause );
            if ( strlen( $line ) < 28 ) continue;
            $flat = SHAI_Text::normalize( $evidence );
            if ( false !== strpos( ' ' . $flat . ' ', ' ' . $line . ' ' ) ) continue;
            foreach ( array( 'হয়নি'=>'হয়', 'করেননি'=>'করেছেন', 'হয় না'=>'হয়', 'ছিল না'=>'ছিল', 'নেই'=>'আছে',
                'did not'=>'did', 'is not'=>'is', 'was not'=>'was', 'were not'=>'were', 'has not'=>'has' ) as $neg => $pos ) {
                foreach ( array( array($neg,$pos), array($pos,$neg) ) as $pair ) {
                    $candidate = str_replace( ' ' . $pair[0] . ' ', ' ' . $pair[1] . ' ', ' ' . $line . ' ', $count );
                    if ( $count === 1 && false !== strpos( ' ' . $flat . ' ', $candidate ) ) return false;
                }
            }
        }
        return true;
    }

    public static function limitation( $question, $language, $kind ) {
        $bn = 'bn' === $language;
        if ( 'needs_clarification' === $kind ) {
            return $bn ? 'আপনি কোন ব্যক্তি, ঘটনা বা লেখার কথা বলছেন? নাম বা লিংক দিলে ঠিক জায়গাটা খুঁজতে পারব।' : 'Which person, event or article do you mean? A name or link would help.';
        }
        $cases = array(
            array( '/কবে|কোন সাল|কোন বছর|তারিখ|\b(?:when|date|year)\b/iu', 'লেখার যে অংশগুলো পেয়েছি, সেখানে নির্দিষ্ট তারিখ বা সাল নেই।', 'The passages I found do not give a specific date or year.' ),
            array( '/কত|সংখ্যা|\bhow (?:many|much)\b/iu', 'উদ্ধৃত অংশ থেকে সঠিক সংখ্যাটা নির্ধারণ করা যাচ্ছে না।', 'These passages do not establish the requested number.' ),
            array( '/কেন|কারণ|\bwhy\b/iu', 'ঘটনাটির কারণ ব্যাখ্যা করার মতো প্রমাণ এই অংশগুলোতে নেই।', 'These passages do not establish why this happened.' ),
            array( '/কোন সূত্র|প্রমাণ|উদ্ধৃতি|\b(?:quote|source|evidence)\b/iu', 'এই দাবিটি সরাসরি সমর্থন করে এমন কোনো অংশ খুঁজে পাইনি।', 'I could not find a passage directly supporting that claim.' ),
        );
        foreach ( $cases as $c ) if ( preg_match( $c[0], $question ) ) return $c[$bn ? 1 : 2];
        return $bn ? 'যে অংশগুলো পেয়েছি, সেগুলো থেকে এই প্রশ্নের উত্তর নিশ্চিত করা যাচ্ছে না।' : 'The retrieved passages do not establish an answer to this question.';
    }
}
