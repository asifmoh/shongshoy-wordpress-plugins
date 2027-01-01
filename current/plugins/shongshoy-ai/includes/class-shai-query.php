<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-shai-dialogue.php';

final class SHAI_Query {
    public static function wants_previous_answer( $question ) {
        $text = SHAI_Text::normalize( $question );
        return (bool) preg_match(
            '/^(?:(?:দয়া করে )?(?:(?:তোমাকে |আপনাকে )?(?:আমি )?যা (?:জিজ্ঞেস|জিজ্ঞাসা) করেছি(?: তার)?|(?:আমার |এই |ওই |সেই )?(?:আগের|পূর্বের) প্রশ্নের) (?:ঠিকভাবে |সঠিকভাবে |আবার )?উত্তর (?:দাও|দিন|দাও তো)|(?:please )?(?:answer|try answering) (?:(?:my |the )?(?:previous|original|last) question|what i asked|my question)(?: again| properly| correctly)?)$/uD',
            $text
        );
    }

    public static function followup( $question ) {
        $text = SHAI_Text::normalize( $question );
        if ( self::elaboration( $text ) ) { return true; }
        // Normalize to lexical tokens first. A suffix such as the end of স্বাধীনতার
        // is not a standalone pronoun, and "it" is not a word inside "faith".
        $text = preg_replace( '/^(?:দয়া করে|অনুগ্রহ করে|please|can you|could you|would you) /u', '', $text );
        if ( preg_match( '/^(?:এটি|এটা) কি (?:সত্য|সত্যি|ঠিক) যে .+/u', $text ) ) { return false; }
        // A possessive separated from its noun by a space is common in Bangla.
        // Match initial or connective "এর" while excluding e.g. "ডারউইন এর নাম".
        if ( preg_match( '/(?:^|(?:তাহলে|আর|আচ্ছা|সঙ্গে|সাথে|কিন্তু|বলুন|বলো|আপনি|তুমি|কি) )এর /u', $text ) ) { return true; }
        $referent = 'এটি|এটা|ঐটা|সেটা|সেটি|ওটা|ওটি|তার|এটার|সেটার|এটির|সেটির|ওর|তারপর|তাঁর|তিনি|তাকে|তাঁকে|তাদের|তাঁদের|এগুলো|এগুলোর|ওগুলো|সেগুলো|এদের|তাতে|এতে|সেখানে|এখানে|এরপর|ওই|এই বিষয়ে|এ বিষয়ে|সে বিষয়ে|এ সম্পর্কে|সে সম্পর্কে|এই সম্পর্কে';
        $object = '(?:দাবি|প্রমাণ|লেখা|নিবন্ধ|প্রবন্ধ|অধ্যায়|ব্যাখ্যা|উদাহরণ|বিষয়|যুক্তি|কথা|অংশ|উত্তর|আয়াত|প্রশ্ন|বক্তব্য|ঘটনা|হাদিস|সূত্র|মত|তথ্য|অনুচ্ছেদ)(?:টি|টা|টিতে|টির|টার|ের|র|তে|ে|গুলো|গুলোর)?';
        $ordinal = 'প্রথম|দ্বিতীয়|তৃতীয়|চতুর্থ|পঞ্চম|শেষ|পরের|[0-9]{1,2}(?: নং| নম্বর| নং এর)?';
        if ( preg_match( '/(?:^| )(?:' . $referent . '|(?:এই|এ|সেই|আগের|পূর্বের|উপরের|ওই|' . $ordinal . ') ' . $object . ')(?: |$)/u', $text ) ) { return true; }
        // All tokens must be generic, so an explicit new subject wins.
        $generic = 'আরও|আরো|আরেকটু|একটু|আবার|একবার|একটা|একটি|কোনো|এক|কথায়|তাহলে|তা|হলে|আচ্ছা|আর|কোন|কী|কি|কীভাবে|কিভাবে|কেন|কবে|কখন|কোথায়|কারা|কতজন|কত|সহজ|সহজভাবে|সহজে|সংক্ষেপে|সংক্ষিপ্ত|পরিষ্কার|স্পষ্ট|ভাষায়|বাংলায়|ইংরেজিতে|লাইনে|বাক্যে|করে|বল|বলো|বলুন|বলবে|বলবেন|হয়|হলো|ঘটে|ছিল|দাও|দিন|দেবেন|লিখুন|লেখো|ব্যাখ্যা|বোঝাও|বোঝান|বুঝিয়ে|উদাহরণ|প্রমাণ|প্রমান|সূত্র|সূত্রে|উৎস|উৎসে|রেফারেন্স|রেফারেন্সসহ|উদ্ধৃতি|দলিল|কারণ|বিস্তারিত|সত্যি|সত্য|সঠিক|ভুল|নামগুলো|তালিকা|আছে|কীসের|কোথা|থেকে|পেলে|পেলেন|পাওয়া|যাবে|দেখাও|দেখান|চাই|বুঝলাম|বুঝতে|পারিনি|না|তথ্যসূত্র|আরেকটা|আরেকটি|একাধিক|জানাবেন|সংক্ষেপ|অর্থ|মানে|লিংক|সাল|তারিখ|একসাথে|সহ|চাচ্ছি';
        if ( preg_match( '/^(?:' . $generic . ')(?: (?:' . $generic . ')){0,7}$/uD', $text ) ) { return true; }
        // Sentential "that" is often a conjunction, not a reference.
        if ( preg_match( '/(?:^| )(?:evidence|proof|claim|prove|show|believe|means|says) that .+/u', $text ) ) { return false; }
        if ( preg_match( '/^(?:is|was|why is|why was) it (?:(?:true|correct|possible) )?that .+/u', $text ) ) { return false; }
        if ( preg_match( '/(?:^| )(?:the (?:previous|last|first|second|third|next|above) (?:point|argument|answer|claim|section)|the article)(?: |$)/u', $text ) ) { return true; }
        if ( preg_match( '/^(?:(?:what|when|who|why|where|how|which|about|tell|me|more|explain|provide|example|do|does|did|of|for|on|in|can|is|was|were|are|has|have|the|evidence|against|support|from|show|give|a|an|you|think|happened|after|before|elaborate|compare|summarize|summarise|put|simplify|cite) ){0,7}(?:this|that|those|these|it|its|they|their|them|he|she|his|her)(?: |$)/u', $text ) ) { return true; }
        return (bool) preg_match( '/^(?:why|why not|how|how so|when|who|where|how many|what evidence|how come|simplify|go on|continue|more details|what (?:is|was) the (?:source|evidence)|(?:give|show|tell|cite|provide)(?: me)? (?:an? |the |one |another |some )?(?:example|examples|sources?|evidence|proof|references?)|(?:explain|say|put) (?:more )?(?:simply|in simple terms|in plain english|in one sentence)|(?:sources?|references?|evidence|proof|examples?)(?: please)?)$/uD', $text );
    }

    /** Standalone search text, preserving the original anchors and reference punctuation. */
    private static function rewrite( $question, $topic, $focus ) {
        $text = SHAI_Text::normalize( $question );
        $anchor = SHAI_Dialogue::without_urls( $topic );
        $focus = $focus ?: $anchor;
        if ( self::elaboration( $text ) || preg_match( '/(?:সহজ|সংক্ষেপে|লাইনে|বাক্যে|স্পষ্ট|পরিষ্কার|simplify|simply|in plain|in simple|in one sentence|^continue$|^go on$)/u', $text ) ) {
            return $focus;
        }
        $subject = trim( preg_replace( '/^(?:what is |what are |who is |who was |explain )| (?:কি|কী|বলুন|বলো|সম্পর্কে বলুন)[?।!]*$|[?।!]+$/iu', '', $anchor ) );
        $subject = SHAI_Text::cut( $subject ?: $anchor, 1000 );
        $specific = preg_replace( '/^(?:এটি|এটা|সেটা|সেটি|এর|তার|এটার|এটির|ওই|সেই|এই|আরও|আরো|একটি|একটা|এ বিষয়ে|এ সম্পর্কে) /u', '', $text );
        // Preserve the actual verse or chapter separator if a number is supplied.
        if ( preg_match( '/\p{N}\s*[:：\/]\s*\p{N}/u', $question ) ) { $specific = $question; }
        if ( preg_match( '/^(?:প্রমাণ|প্রমান|দলিল|কোন সূত্রে|সূত্র|রেফারেন্স|উৎস)(?: (?:কী|কি|আছে|দাও|দিন|বলো|বলুন))?$/uD', $specific ) ) { $specific = 'প্রমাণ ও তথ্যসূত্র'; }
        elseif ( preg_match( '/^(?:কেন|কেন হয়|কারণ কী)$/uD', $specific ) ) { $specific = 'কেন ও কী কারণে'; }
        elseif ( preg_match( '/^(?:উদাহরণ)(?: দাও| দিন)?$/uD', $specific ) ) { $specific = 'উদাহরণ'; }
        elseif ( preg_match( '/^(?:why|how so)$/uD', $specific ) ) { $specific = 'reasons and causes'; }
        elseif ( preg_match( '/^(?:evidence|sources?|proof|what evidence|what is the (?:source|evidence))$/uD', $specific ) ) { $specific = 'evidence and sources'; }
        return trim( $subject . ' ' . $specific );
    }

    private static function elaboration($text) {
        return (bool) preg_match('/^(?:(?:(?:এই বিষয়ে|এ বিষয়ে|এ সম্পর্কে|এই সম্পর্কে) )?(?:আরও |আরো )?(?:(?:তথ্য|বিস্তারিত) (?:দাও|বলো|বলুন|দিন)|বিস্তারিতভাবে (?:বলো|বলুন))|(?:আরও|আরো) (?:বলো|বলুন)|(?:please )?(?:tell me more|more information|elaborate)(?: about this)?)$/uD', $text);
    }

    public static function plan( $question, $topic = '', $focus = '' ) {
        $text = SHAI_Text::normalize( $question );
        $plan = array( 'kind' => 'topic', 'query' => $question, 'topic' => $question, 'required' => '', 'excluded' => '', 'reset' => true );
        // Only directly addressed service questions; historical "errors" remain searchable.
        $self = preg_match( '/(?:^| )(?:তোমার|তুমি|আপনার|আপনি|এই চ্যাট|এই চ্যাটের|চ্যাটবট|your|you|this chatbot|this chat)(?: |$)/u', $text );
        if ( $self && preg_match( '/(?:টাইম আউট|টাইমআউট|timeout|timed out|time out|সংযোগ ব্যর্থ|connection fail)/u', $text ) ) {
            return array_merge( $plan, array( 'kind' => 'service', 'query' => '', 'topic' => $topic, 'reset' => false ) );
        }
        if ( preg_match( '/^(?:(?:তোমার|আপনার|আগের|এই|ওই|তোমার আগের|আপনার আগের) (?:উত্তর|উত্তরে|উত্তরটি|উত্তরটা|উত্তরটির|ব্যাখ্যা|তথ্য|কথা)(?: একেবারে| পুরোপুরি| সম্পূর্ণ)? (?:ভুল|অপ্রাসঙ্গিক|উলটাপালটা|সঠিক নয়)|(?:তুমি|আপনি|কেন তুমি|কেন আপনি) (?:আবার )?(?:ভুল(?: উত্তর| তথ্য)? (?:দিয়েছ|দিয়েছেন|দিচ্ছ|দিচ্ছেন|বলছ|বলছেন|বলেছ|বলেন|বলেছেন|করেছ|করেছেন|করছ|করছেন)|উলটাপালটা উত্তর)|আমি (?:এটা|সেটা|ওটা) (?:জিজ্ঞেস করিনি|জানতে চাইনি)|ভুল উত্তর (?:দিচ্ছ|দিচ্ছেন)|ভুল কেন (?:করছ|করছেন)|(?:your|the previous) (?:answer|response|claim) (?:is |was )?(?:wrong|incorrect|irrelevant)|you (?:are wrong|were wrong|got it wrong|made a mistake)|thats not what i asked|i did not ask about that)(?: |$)/u', $text ) ) {
            return array_merge( $plan, array( 'kind' => 'repair', 'query' => '', 'topic' => $topic ) );
        }
        $positive = $negative = '';
        if ( preg_match( '/^(?:(?:না )?আমি (?:বলছি |বলেছি |বোঝাচ্ছি )?|না )(.{1,200}?) (?:নয়|না) (.+)$/u', $text, $match ) ) {
            $negative = $match[1]; $positive = $match[2];
        } elseif ( preg_match( '/^i (?:am not|was not|wasnt|am not) asking about (.+?) (?:but|i mean|i meant) (.+)$/u', $text, $match ) ) {
            $negative = $match[1]; $positive = $match[2];
        } elseif ( preg_match( '/^i (?:mean|meant|asked about|was asking about) (.+?) not (.+)$/u', $text, $match ) ) {
            $positive = $match[1]; $negative = $match[2];
        } elseif ( preg_match( '/^not (.{1,200}?) (?:but|i mean|i meant) (.+)$/u', $text, $match ) ) {
            $negative = $match[1]; $positive = $match[2];
        }
        if ( ! $positive && $topic && preg_match( '/^(?:না |no )?(?:আমি বলতে (?:চেয়েছি|চেয়েছিলাম)|আমি বোঝাচ্ছি|i (?:mean|meant)) (.+)$/u', $text, $match ) ) {
            $positive = $match[1];
            $negative = $topic;
        }
        if ( $positive ) {
            $positive = preg_replace( '/(?: সম্পর্কে)? (?:জিজ্ঞেস করেছি|জানতে চেয়েছি|বলেছি|বলছি)$/u', '', $positive );
            if ( preg_match( '/(?: মানে | অর্থাৎ | specifically )(.+)$/u', $positive, $match ) ) { $plan['required'] = $match[1]; }
            $positive = preg_replace( '/(?: মানে | অর্থাৎ | specifically )/u', ' ', $positive );
            if ( ! $plan['required'] ) { $plan['required'] = $positive; }
            // Retain a bounded subject (e.g. the named religion/person), never the rejected scope.
            $retained = array();
            $known = array_merge( SHAI_Relevance::concepts( $positive ), SHAI_Relevance::concepts( $negative ) );
            foreach ( explode( ' ', SHAI_Text::normalize( $topic ) ) as $word ) {
                if ( in_array( $word, array( 'say', 'says', 'said', 'state', 'states', 'tell', 'know' ), true ) ) { continue; }
                if ( SHAI_Relevance::concepts( $word ) && ! SHAI_Relevance::field_hits( $word, $known ) ) { $retained[] = $word; }
                if ( count( $retained ) >= 3 ) { break; }
            }
            if ( $retained ) { $positive .= ' ' . implode( ' ', $retained ); }
            $plan = array_merge( $plan, array( 'kind' => 'correction', 'query' => $positive, 'topic' => $positive, 'excluded' => $negative ) );
        } elseif ( self::followup( $question ) && $topic ) {
            // Conversational filler should not become new retrieval evidence.
            $plan = array_merge( $plan, array( 'kind' => 'followup', 'query' => self::rewrite( $question, $topic, $focus ), 'topic' => $topic, 'reset' => false ) );
        }
        $subject = SHAI_Text::normalize( $plan['query'] );
        if ( preg_match( '/(?:শিশু(?:দের|র)? নির্যাতন|child abuse)/u', $subject )
            && ! preg_match( '/(?:প্রহার|মারধর|পেটানো|পিটানো|পিটুনি|শারীরিক|যৌন|বিবাহ|মানসিক|অবহেলা|physical|corporal|beat|sexual|marriage|emotional|neglect)/u', $subject ) ) {
            $plan['kind'] = 'clarify';
        }
        return $plan;
    }
}
