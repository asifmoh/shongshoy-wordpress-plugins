<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Query {
    public static function wants_previous_answer( $question ) {
        $text = SHAI_Text::normalize( $question );
        return (bool) preg_match(
            '/^(?:(?:দয়া করে )?(?:(?:তোমাকে |আপনাকে )?(?:আমি )?যা (?:জিজ্ঞেস|জিজ্ঞাসা) করেছি(?: তার)?|(?:আমার |এই |ওই |সেই )?(?:আগের|পূর্বের) প্রশ্নের) (?:ঠিকভাবে |সঠিকভাবে |আবার )?উত্তর (?:দাও|দিন|দাও তো)|(?:please )?(?:answer|try answering) (?:(?:my |the )?(?:previous|original|last) question|what i asked|my question)(?: again| properly| correctly)?)$/uD',
            $text
        );
    }

    public static function followup( $question ) {
        return self::elaboration( SHAI_Text::normalize( $question ) ) || (bool) preg_match( '/(?:এই বিষ|এ বিষ|এ সম্পর্ক|সে সম্পর্ক|ওই |সেটি|এটি|তার |তিনি|আরও বল|আরো বল|on this|about this|in this|tell me more|what about (?:this|that|it)\b)/iu', $question );
    }

    private static function elaboration($text) {
        return (bool) preg_match('/^(?:(?:(?:এই বিষয়ে|এ বিষয়ে|এ সম্পর্কে|এই সম্পর্কে) )?(?:আরও |আরো )?(?:(?:তথ্য|বিস্তারিত) (?:দাও|বলো|বলুন|দিন)|বিস্তারিতভাবে (?:বলো|বলুন))|(?:আরও|আরো) (?:বলো|বলুন)|(?:please )?(?:tell me more|more information|elaborate)(?: about this)?)$/uD', $text);
    }

    public static function plan( $question, $topic = '' ) {
        $text = SHAI_Text::normalize( $question );
        $plan = array( 'kind' => 'topic', 'query' => $question, 'topic' => $question, 'required' => '', 'excluded' => '', 'reset' => true );
        // Only directly addressed service questions; historical "errors" remain searchable.
        $self = preg_match( '/(?:^| )(?:তোমার|তুমি|আপনার|আপনি|এই চ্যাট|এই চ্যাটের|চ্যাটবট|your|you|this chatbot|this chat)(?: |$)/u', $text );
        if ( $self && preg_match( '/(?:টাইম আউট|টাইমআউট|timeout|timed out|time out|সংযোগ ব্যর্থ|connection fail)/u', $text ) ) {
            return array_merge( $plan, array( 'kind' => 'service', 'query' => '', 'topic' => $topic, 'reset' => false ) );
        }
        $addressed = preg_match( '/^(?:তোমার|তুমি|আপনার|আপনি|কেন তুমি|why (?:are|were|did|do) you|your answer|you )/u', $text );
        if ( ( $addressed && preg_match( '/(?:ভুল|উলটাপালটা|অপ্রাসঙ্গিক|wrong|irrelevant|incorrect|mistake)/u', $text ) )
            || preg_match( '/(?:উলটাপালটা উত্তর|ভুল উত্তর (?:দিচ্ছ|দিচ্ছেন)|ভুল কেন (?:করছ|করছেন))|^(?:আমি (?:এটা|সেটা|ওটা) (?:জিজ্ঞেস করিনি|জানতে চাইনি)|thats not what i asked|i did not ask about that)/u', $text ) ) {
            return array_merge( $plan, array( 'kind' => 'repair', 'query' => '', 'topic' => $topic ) );
        }
        $positive = $negative = '';
        if ( preg_match( '/^(?:না )?আমি (?:বলছি |বলেছি |বোঝাচ্ছি )?(.{1,200}?) (?:নয়|না) (.+)$/u', $text, $match ) ) {
            $negative = $match[1]; $positive = $match[2];
        } elseif ( preg_match( '/^i (?:am not|was not|wasnt|am not) asking about (.+?) (?:but|i mean|i meant) (.+)$/u', $text, $match ) ) {
            $negative = $match[1]; $positive = $match[2];
        } elseif ( preg_match( '/^i (?:mean|meant|asked about|was asking about) (.+?) not (.+)$/u', $text, $match ) ) {
            $positive = $match[1]; $negative = $match[2];
        } elseif ( preg_match( '/^not (.{1,200}?) (?:but|i mean|i meant) (.+)$/u', $text, $match ) ) {
            $negative = $match[1]; $positive = $match[2];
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
            $continuation = self::elaboration($text);
            $plan = array_merge( $plan, array( 'kind' => 'followup', 'query' => $continuation ? $topic : SHAI_Text::cut( $topic, 500 ) . ' ' . $question, 'topic' => $topic, 'reset' => false ) );
        }
        $subject = SHAI_Text::normalize( $plan['query'] );
        if ( preg_match( '/(?:শিশু(?:দের|র)? নির্যাতন|child abuse)/u', $subject )
            && ! preg_match( '/(?:প্রহার|মারধর|পেটানো|পিটানো|পিটুনি|শারীরিক|যৌন|বিবাহ|মানসিক|অবহেলা|physical|corporal|beat|sexual|marriage|emotional|neglect)/u', $subject ) ) {
            $plan['kind'] = 'clarify';
        }
        return $plan;
    }
}
