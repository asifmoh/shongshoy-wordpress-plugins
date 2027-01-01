<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Relevance {
    private static function groups() {
        static $groups;
        if ( null === $groups ) {
            $groups = array_merge( (array) json_decode( file_get_contents( __DIR__ . '/../data/synonyms.json' ), true ), array(
                array( 'সঙ্গম', 'সহবাস', 'যৌন সম্পর্ক', 'যৌনসম্পর্ক', 'sexual intercourse', 'sexual relations', 'sexual relationship', 'sexual relationships', 'intercourse', 'sex' ),
                array( 'নারী', 'মহিলা', 'woman', 'women' ),
                array( 'স্ত্রী', 'wife', 'wives' ),
                array( 'বিবাহ', 'বিয়ে', 'marriage', 'married', 'marry' ),
                array( 'হত্যা', 'kill', 'killed', 'killing' ),
                array( 'প্রহার', 'প্রহারের', 'মারধর', 'মারধরের', 'পেটানো', 'পিটানো', 'পিটুনি', 'শারীরিক শাস্তি', 'physical punishment', 'corporal punishment', 'beating', 'beatings' ),
                array( 'নির্যাতন', 'abuse', 'abusive' ),
            ) );
        }
        return (array) apply_filters( 'shai_search_synonyms', $groups );
    }

    public static function query_terms( $text ) {
        $terms = self::literal_terms( $text );
        $concepts = self::concepts( $text );
        foreach ( $concepts as $concept ) {
            foreach ( $concept as $variant ) { $terms = array_merge( $terms, $variant ); }
        }
        foreach ( SHAI_Text::matching_tokens( $text ) as $term ) {
            if ( preg_match( '/^\p{Bengali}+$/u', $term ) && self::field_hits( $term, $concepts ) ) { $terms[] = $term; }
        }
        foreach ( self::references( $text ) as $ref ) { $terms = array_merge( $terms, explode( ':', $ref ) ); }
        return array_slice( array_values( array_unique( array_filter( $terms, static function ( $word ) { return '' !== $word && strlen( $word ) <= 96; } ) ) ), 0, 36 );
    }

    private static function literal_terms( $text ) {
        // Exact filler forms only: no new stemming, and no entity/category conflation.
        static $stop;
        if ( null === $stop ) {
            $stop = SHAI_Text::tokens( 'সাথে সঙ্গে কি কী হয় হলো হলে হবে কত কতজন কতজনের কতটি কয় কয়জন কয়টি কতগুলো কতগুলি কতখানা সংখ্যক করেছে করেছেন করেছিল করেছিলেন করেন করা করেছিলো many much list names when who whom quote quotation verbatim explain explanation compare comparison versus vs had করো তালিকা নামগুলো নামগুলি ব্যাখ্যা তুলনা উদ্ধৃতি হুবহু বিষয়ে বিষয়ে বলা বলো দাও জিজ্ঞেস করেছি মানে আরও' );
        }
        $text = preg_replace( '/(?:^| )(?:number of|count of|count the|names of|name the|what date|which date|what year|which year|reasons? for|exact words|the words of|নাম বলুন)(?= |$)/u', ' ', SHAI_Text::normalize( $text ) );
        return array_values( array_unique( array_diff( SHAI_Text::tokens( $text ), $stop ) ) );
    }

    public static function intent( $question ) {
        $text = SHAI_Text::normalize( $question );
        $patterns = array(
            'date' => 'কখন|কবে|কত সালে|কোন সালে|কোন তারিখে|when|what year|which year|what date|which date',
            'count' => 'কত(?:জন|টি|গুলো|গুলি|খানা)?|কয়জন|কয়টি|কয় জন|কত জন|কত সংখ্যক|how many|how much|number of|count of|count the',
            'compare' => 'তুলনা|পার্থক্য|ফারাক|compare|comparison|difference|differences|versus|vs',
            'reason' => 'কেন|কারণ|why|reason|reasons',
            'quote' => 'উদ্ধৃতি|উদ্ধৃত|হুবহু|quote|quotation|verbatim|exact words',
            'list' => 'কারা|কাদের|কোন কোন|কী কী|তালিকা|নামগুলো|নামগুলি|নাম বলুন|list|names of|name the|who are|who were',
            'explain' => 'ব্যাখ্যা|বুঝিয়ে|কীভাবে|কিভাবে|explain|explanation|how',
        );
        $types = array();
        foreach ( $patterns as $type => $pattern ) {
            if ( preg_match( '/(?:^| )(?:' . $pattern . ')(?: |$)/u', $text ) ) { $types[] = $type; }
        }
        $target = array();
        if ( in_array( 'count', $types, true ) && preg_match( '/(?:^| )(?:' . $patterns['count'] . ') (.+)$/u', $text, $match ) ) {
            $words = self::literal_terms( preg_replace( '/^(?:(?:জন|টি|of|the|total|মোট) )+/u', '', $match[1] ) );
            $target = array_slice( $words, 0, 1 );
        }
        return array(
            'type' => $types[0] ?? 'explain',
            'types' => $types ?: array( 'explain' ),
            'requires_number' => 'count' === ( $types[0] ?? '' ),
            'target' => $target,
            'scope' => self::permission_or_condition( $text ) ? 'permission_or_condition' : 'unspecified',
        );
    }

    private static function permission_or_condition( $text ) {
        return (bool) preg_match( '/(?:^| )(?:if|would|could|may|might|can|allow|allows|allowed|permit|permits|permitted|permissible|permission|যদি|হলে|পারে|পারেন|অনুমতি|অনুমোদিত|বৈধ|বৈধতা|হালাল|জায়েজ)(?: |$)/u', SHAI_Text::normalize( $text ) );
    }

    private static function evidence_text( $text ) {
        // Strip reference syntax BEFORE normalization; a reference is never a count cue.
        $text = preg_replace( '/\([^()\r\n]*(?:\([^()\r\n]*\)[^()\r\n]*)+\)/u', ' ', $text );
        $text = preg_replace_callback( '/\(([^()\r\n]*)\)/u', static function ( $match ) {
            $inner = SHAI_Text::normalize( $match[1] );
            // Preserve only a complete number-first noun phrase, never a bare citation ID.
            return preg_match( '/^' . self::number_pattern() . '\s*(?:জন|টি|জনের)?\s+[\p{L}\p{M}]+$/u', $inner ) ? ' ' . $inner . ' ' : ' ';
        }, $text );
        $text = preg_replace( '~https?://\S+|\[[^\]\r\n]*\]|(?<!\p{N})\p{N}{1,4}\s*[:/：]\s*\p{N}{1,4}(?:\s*[-–]\s*\p{N}{1,4})?(?!\p{N})|\#\p{N}+|(?:^|\n)\s*\p{N}+[.)]\s*~u', ' ', $text );
        $text = SHAI_Text::normalize( $text );
        return trim( preg_replace( '/(?:^| )(?:verse|verses|surah|page|hadith|id|ref|reference|citation|volume|chapter|আয়াত|সূরা|সুরা|পৃষ্ঠা|হাদিস|হাদীস|নং|নম্বর)(?: (?:no|number|নং|নম্বর))? \d+(?: \d+)*(?: |$)/u', ' ', $text ) );
    }

    private static function number_pattern() {
        // Bare "নয়" is also negation; require a classifier for its numeric reading.
        return '(?:\d+|zero|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen|fifteen|sixteen|seventeen|eighteen|nineteen|twenty|thirty|forty|fifty|hundred|thousand|শূন্য|এক|দুই|তিন|চার|পাঁচ|ছয়|সাত|আট|নয়(?=\s*(?:জন|টি|জনের)(?:\s|$))|দশ|এগারো|বারো|তেরো|চৌদ্দ|পনেরো|ষোলো|সতেরো|আঠারো|উনিশ|বিশ|শত|হাজার|লাখ|কোটি)';
    }

    private static function quantity_cue( $text, $concepts, $target ) {
        // Do not join a subtotal to a different category in the next clause.
        $clauses = preg_split( '/[;；]/u', $text );
        if ( count( $clauses ) > 1 ) {
            foreach ( $clauses as $clause ) {
                if ( self::quantity_cue( $clause, $concepts, $target ) ) { return true; }
            }
            return false;
        }
        $text = self::evidence_text( $text );
        $number = self::number_pattern();
        preg_match_all( '/(?:^| )' . $number . '\s*(?:জন|টি|জনের)?\s+([\p{L}\p{M}]+)(?: |$)/u', $text, $matches );
        foreach ( $matches[1] as $noun ) {
            if ( null === $target ) { return true; }
            $hits = self::field_hits( $noun, $concepts );
            if ( ! $hits ) { continue; }
            if ( ! $target ) { return true; }
            foreach ( array_keys( $hits ) as $id ) {
                foreach ( $concepts[ $id ] as $variant ) {
                    if ( array_intersect( $variant, $target ) ) { return true; }
                }
            }
        }
        if ( ! $target || ! $concepts ) { return false; }
        // Number-after-noun totals must explicitly bind the whole requested relation.
        $patterns = array(
            '(?:the )?(?:total number|number|count) of (.{1,240}?) (?:is|was|were|equals|equaled|stands at) ' . $number . '(?: in total| altogether| overall)?',
            '(.{1,240}?) (?:numbered|totaled|totalled|totaling|totalling) ' . $number,
            '(.{1,240}?) (?:are|were|is|was) ' . $number . ' (?:in total|altogether|overall)',
            '(.{1,240}?) (?:মোট )?সংখ্যা (?:ছিল |হল |হলো |হয় |দাঁড়ায় )?' . $number . '(?:\s*(?:জন|টি))?',
        );
        foreach ( $patterns as $pattern ) {
            if ( preg_match( '/(?:^| )' . $pattern . '$/u', $text, $match ) && count( self::field_hits( $match[1], $concepts ) ) === count( $concepts ) ) { return true; }
        }
        return false;
    }

    public static function intent_evidence( $body, $question, $heading = '', $query = null ) {
        $query = $query ?? array( 'concepts' => self::concepts( $question ), 'intent' => self::intent( $question ) );
        return self::evidence( $body, $query['concepts'], $query['intent'], $heading );
    }

    public static function without_credits( $text ) {
        // Bibliographic/translator credits are not the subject of a count assertion.
        return preg_replace( '/^[\t ]*(?:[—–]|--)[\t ]+[^\r\n]{1,160}$|^[\t ]*(?:translated by|translation by|translator|author|অনুবাদক|অনুবাদ|বর্ণনাকারী)[\t :ঃ]+[^\r\n]*$/imu', '', $text );
    }

    private static function evidence( $body, $concepts, $intent, $heading = '' ) {
        $result = array( 'type' => $intent['type'], 'requires_number' => $intent['requires_number'], 'cue' => 'none', 'numeric_context' => 'none', 'coverage' => 0, 'local_match' => false, 'bonus' => 0 );
        if ( ! $concepts ) { return $result; }
        if ( $intent['requires_number'] ) { $body = self::without_credits( $body ); }
        $target_ids = array();
        foreach ( $concepts as $id => $variants ) {
            foreach ( $variants as $variant ) {
                if ( array_intersect( $variant, $intent['target'] ) ) { $target_ids[ $id ] = true; }
            }
        }
        // Only the leaf heading may supply local context, not a whole article's topic path.
        $path = explode( ' / ', $heading );
        $heading_hits = self::field_hits( end( $path ), $concepts );
        $parts = preg_split( '/(?:\n+|(?<=[।!?])\s+|(?<!\p{N})\.\s+)/u', $body, -1, PREG_SPLIT_NO_EMPTY );
        foreach ( $parts ?: array() as $offset => $part ) {
            // A distant number in the same long paragraph is not local evidence.
            if ( strlen( $part ) > 900 ) { continue; }
            $body_hits = self::field_hits( $part, $concepts );
            $coverage = count( $body_hits + $heading_hits ) / count( $concepts );
            $result['coverage'] = max( $result['coverage'], $coverage );
            $conditional = 'permission_or_condition' !== $intent['scope'] && self::permission_or_condition( $part );
            // A different counted category can be useful background, never a total/answer.
            if ( $intent['requires_number'] && $target_ids && count( $concepts ) > count( $target_ids ) && ! array_diff_key( $concepts, $target_ids, $body_hits + $heading_hits ) && self::quantity_cue( $part, array(), null ) && 'none' === $result['numeric_context'] ) {
                $result['numeric_context'] = $conditional ? 'weak_permission_or_condition' : 'weak_related_quantity';
            }
            if ( $coverage < 1 || count( $body_hits ) < max( 1, (int) ceil( count( $concepts ) * 0.6 ) ) ) { continue; }
            $result['local_match'] = true;
            $cue = 'none';
            $normal = self::evidence_text( $part );
            if ( in_array( $intent['type'], array( 'count', 'list' ), true ) ) {
                if ( $conditional ) { continue; }
                if ( $intent['requires_number'] && self::quantity_cue( $part, $concepts, $intent['target'] ) ) { $cue = 'quantity'; $result['numeric_context'] = 'weak_requested_category'; }
                $next = $parts[ $offset + 1 ] ?? '';
                if ( preg_match( '/(?:^|\n)\s*(?:[-*•]|[\p{N}]+[.)])\s+\p{L}/u', $next ) && preg_match( '/[:：]\s*$/u', $part ) ) { $cue = 'list'; }
            } elseif ( 'date' === $intent['type'] && preg_match( '/(?:^| )(?:\d{4}|january|february|march|april|may|june|july|august|september|october|november|december|জানুয়ারি|ফেব্রুয়ারি|মার্চ|এপ্রিল|জুন|জুলাই|আগস্ট|সেপ্টেম্বর|অক্টোবর|নভেম্বর|ডিসেম্বর)(?: |$)/u', $normal ) ) {
                $cue = 'date';
            } elseif ( 'reason' === $intent['type'] && preg_match( '/(?:^| )(?:because|due to|therefore|কারণ|যেহেতু|ফলে)(?: |$)/u', $normal ) ) {
                $cue = 'reason';
            } elseif ( 'compare' === $intent['type'] && preg_match( '/(?:^| )(?:whereas|unlike|compared|difference|পার্থক্য|তুলনায়|অন্যদিকে)(?: |$)/u', $normal ) ) {
                $cue = 'comparison';
            } elseif ( 'quote' === $intent['type'] && preg_match( '/["“”«»]|^\s*>/u', $part ) ) {
                $cue = 'quotation';
            }
            if ( 'none' !== $cue ) { $result['cue'] = $cue; $result['bonus'] = in_array( $intent['type'], array( 'count', 'list' ), true ) ? 10 : 4; }
        }
        return $result;
    }

    public static function concepts( $text ) {
        $original = self::literal_terms( $text );
        $matched = array();
        foreach ( self::groups() as $group ) {
            if ( ! is_array( $group ) ) { continue; }
            $variants = $covered = array();
            foreach ( $group as $phrase ) {
                if ( ! is_string( $phrase ) ) { continue; }
                $words = self::literal_terms( $phrase );
                if ( ! $words ) { continue; }
                $variants[] = $words;
                // All parts of a compound must match the ORIGINAL question, never an expansion.
                if ( ! array_diff( $words, $original ) ) { $covered = array_merge( $covered, $words ); }
            }
            if ( $covered ) { $matched[] = array( 'variants' => $variants, 'covered' => array_unique( $covered ) ); }
        }
        usort( $matched, static function ( $a, $b ) { return count( $b['covered'] ) <=> count( $a['covered'] ); } );
        $concepts = $used = array();
        foreach ( $matched as $group ) {
            if ( ! array_diff( $group['covered'], $used ) ) { continue; }
            $concepts[] = $group['variants'];
            $used = array_merge( $used, $group['covered'] );
        }
        foreach ( array_diff( $original, $used ) as $word ) { $concepts[] = array( array( $word ) ); }
        return array_slice( $concepts, 0, 24 );
    }

    public static function field_hits( $text, $concepts ) {
        return array_fill_keys( array_keys( self::field_scores( $text, $concepts ) ), true );
    }

    public static function field_scores( $text, $concepts ) {
        $tokens = array_count_values( SHAI_Text::tokens( $text ) );
        foreach ( SHAI_Text::matching_tokens( $text ) as $alias ) { if ( ! isset( $tokens[ $alias ] ) ) { $tokens[ $alias ] = 1; } }
        $hits = array();
        foreach ( $concepts as $id => $variants ) {
            foreach ( $variants as $variant ) {
                if ( ! array_diff_key( array_fill_keys( $variant, true ), $tokens ) ) {
                    $frequency = min( array_map( static function ( $word ) use ( $tokens ) { return $tokens[ $word ]; }, $variant ) );
                    $hits[ $id ] = max( $hits[ $id ] ?? 0, 1 + 0.3 * log( min( 4, $frequency ), 2 ) );
                }
            }
        }
        return $hits;
    }

    public static function passage( $body, $question, $bytes ) {
        if ( strlen( $body ) <= $bytes ) { return $body; }
        $concepts = self::concepts( $question );
        $intent = self::intent( $question );
        $references = self::references( $question );
        $parts = preg_split( '/(?:\n+|(?<=[।.!?])\s+)/u', $body, -1, PREG_SPLIT_OFFSET_CAPTURE | PREG_SPLIT_NO_EMPTY );
        $best = SHAI_Text::cut( $body, $bytes ); $best_score = -1;
        foreach ( $parts ?: array() as $part ) {
            $window = SHAI_Text::cut( substr( $body, $part[1] ), $bytes );
            $score = array_sum( self::field_scores( $window, $concepts ) ) + ( $references ? 2 * count( array_intersect( $references, self::references( $window ) ) ) : 0 );
            // Start at the cue, leaving room for following scope/qualification sentences.
            $cue_text = preg_match( '/[:：]\s*$/u', $part[0] ) ? $window : $part[0];
            $score += self::evidence( $cue_text, $concepts, $intent )['bonus'];
            if ( $score > $best_score ) { $best = $window; $best_score = $score; }
        }
        return trim( $best );
    }

    public static function references( $text ) {
        static $chapters;
        if ( null === $chapters ) {
            $chapters = json_decode( file_get_contents( __DIR__ . '/../data/quran-chapters.json' ), true );
            $bengali = explode( '|', 'ফাতিহা|বাকারা|আলে ইমরান|নিসা|মায়িদা|আনআম|আরাফ|আনফাল|তওবা|ইউনুস|হুদ|ইউসুফ|রাদ|ইব্রাহিম|হিজর|নাহল|ইসরা|কাহফ|মারইয়াম|ত্বহা|আম্বিয়া|হাজ্জ|মুমিনুন|নূর|ফুরকান|শুআরা|নামল|কাসাস|আনকাবুত|রূম|লুকমান|সাজদা|আহযাব|সাবা|ফাতির|ইয়াসিন|সাফফাত|সাদ|যুমার|গাফির|ফুসসিলাত|শূরা|যুখরুফ|দুখান|জাসিয়া|আহকাফ|মুহাম্মদ|ফাতহ|হুজুরাত|কাফ|যারিয়াত|তূর|নাজম|কামার|রহমান|ওয়াকিয়া|হাদিদ|মুজাদালা|হাশর|মুমতাহিনা|সাফ|জুমুআ|মুনাফিকুন|তাগাবুন|তালাক|তাহরিম|মুলক|কলম|হাক্কা|মাআরিজ|নূহ|জিন|মুযযাম্মিল|মুদ্দাসসির|কিয়ামা|ইনসান|মুরসালাত|নাবা|নাযিআত|আবাসা|তাকভির|ইনফিতার|মুতাফফিফিন|ইনশিকাক|বুরুজ|তারিক|আলা|গাশিয়া|ফাজর|বালাদ|শামস|লাইল|দুহা|শারহ|তিন|আলাক|কদর|বাইয়িনা|যিলযাল|আদিয়াত|কারিআ|তাকাসুর|আসর|হুমাযা|ফিল|কুরাইশ|মাউন|কাওসার|কাফিরুন|নাসর|লাহাব|ইখলাস|ফালাক|নাস' );
            foreach ( $chapters as $i => &$chapter ) { $chapter['names'][] = $bengali[ $i ]; }
            unset( $chapter );
        }
        $refs = array();
        $digits = strtr( $text, array_combine( preg_split( '//u', '০১২৩৪৫৬৭৮৯٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY ), str_split( '012345678901234567890123456789' ) ) );
        preg_match_all( '/(?<!\d)(\d{1,3})\s*[:\/：]\s*(\d{1,3})(?!\d)/u', $digits, $numeric, PREG_SET_ORDER );
        foreach ( $numeric as $pair ) {
            $chapter = (int) $pair[1]; $verse = (int) $pair[2];
            if ( $chapter >= 1 && $chapter <= 114 && $verse >= 1 && $verse <= $chapters[ $chapter - 1 ]['verses'] ) { $refs[] = $chapter . ':' . $verse; }
        }
        $normal = SHAI_Text::normalize( $digits );
        foreach ( $chapters as $chapter ) {
            foreach ( $chapter['names'] as $name ) {
                $name = SHAI_Text::normalize( $name );
                $name = preg_replace( '/^(?:al|at|an|ar|ash|as) /', '', $name );
                if ( preg_match( '/(?:^| )(?:সূরা |সুরা |surah |sura |আত |আল |আন |আর )?' . preg_quote( $name, '/' ) . '(?:ের|র)?(?: এর)? (?:আয়াত |আয়াত |verse )?(\d{1,3})(?: |$)/u', $normal, $match ) && (int) $match[1] >= 1 && (int) $match[1] <= $chapter['verses'] ) {
                    $refs[] = $chapter['id'] . ':' . (int) $match[1];
                }
            }
        }
        return array_values( array_unique( $refs ) );
    }
}
