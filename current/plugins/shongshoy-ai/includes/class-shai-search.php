<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Search {
    const MAX_CHUNKS = 'shai_rag_max_chunks';
    const MAX_BYTES = 'shai_rag_context_bytes';
    const LOOKUP_LIMIT = 192;

    public static function limits() {
        return array(
            'chunks' => (int) SHAI_Config::get( 'chunks' ),
            'bytes' => (int) SHAI_Config::get( 'context_bytes' ),
        );
    }

    public static function language( $question ) {
        if(preg_match('/(?:বাংলায়|বাংলায়|বাংলা ভাষায়|বাংলা ভাষায়|in Bengali|in Bangla)/iu',$question))return 'bn';
        if(preg_match('/(?:ইংরেজিতে|in English)/iu',$question))return 'en';
        $question=preg_replace('~https?://[^\s<>]+~u',' ',$question);
        // Quoted passages and Arabic excerpts should not set the language of the reply.
        $outside_quotes = preg_replace( '/"[^"\r\n]+"|\x{201C}[^\x{201D}\r\n]+\x{201D}|\x{00AB}[^\x{00BB}\r\n]+\x{00BB}|^>.*$/mu', ' ', $question );
        foreach ( array( $outside_quotes ?? '', $question ) as $text ) {
            $bn = preg_match_all( '/\p{Bengali}+/u', $text, $words );
            $en = preg_match_all( '/\p{Latin}+/u', $text );
            if ( $bn ) {
                $bn = count( array_filter( $words[0], static function ( $word ) {
                    return (bool) preg_match( '/\p{L}/u', $word );
                } ) );
            }
            if ( $bn || $en ) {
                return $bn >= $en ? 'bn' : 'en';
            }
        }
        return 'en';
    }

    public static function find( $question, $limit = null, $language = null, $policy = array() ) {
        if ( SHAI_Cloud::active() ) { return SHAI_Cloud::find( $question, $limit, $language ?? self::language( $question ), $policy ); }
        global $wpdb;
        if ( ! SHAI_Index::ready() ) {
            return new WP_Error( 'shai_index', 'The knowledgebase has not been initialized.' );
        }
        $types = SHAI_Index::types();
        $tokens = SHAI_Relevance::query_terms( $question );
        if ( ! $tokens || ! $types ) {
            return array();
        }
        $limit = max( 1, min( 8, (int) ( $limit ?? self::limits()['chunks'] ) ) );
        $previous = $wpdb->suppress_errors( true );
        try {
            return self::rank( $question, $tokens, $types, $limit, $language ?? self::language( $question ), $policy );
        } finally {
            $wpdb->suppress_errors( $previous );
        }
    }

    private static function rank( $question, $tokens, $types, $limit, $language, $policy ) {
        global $wpdb;
        $terms = SHAI_Index::table( 'terms' );
        $chunks = SHAI_Index::table( 'chunks' );
        $articles = SHAI_Index::table( 'articles' );
        $queue = SHAI_Index::table( 'queue' );
        $scores = $hits = array();
        $broadened = 0;
        foreach ( $tokens as $word ) {
            // Cap each index range before joining; common words never scan the entire corpus.
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT x.chunk_id,x.weight,c.post_id
                 FROM (SELECT chunk_id,weight FROM $terms FORCE INDEX (term_rank)
                       WHERE term_hash=UNHEX(%s) ORDER BY weight DESC,chunk_id DESC LIMIT %d) x
                 JOIN $chunks c ON c.id=x.chunk_id",
                SHAI_Index::term_hash( $word ),
                self::LOOKUP_LIMIT
            ), ARRAY_A );
            if ( $wpdb->last_error ) {
                return new WP_Error( 'shai_search', 'The knowledgebase search is temporarily unavailable.' );
            }
            // A second bounded lane prevents one title-heavy article taking every seed.
            // Final ranking still permits several strong passages from the same article.
            if ( count( $rows ) === self::LOOKUP_LIMIT && $broadened < 4 ) {
                $balanced = $wpdb->get_results( $wpdb->prepare(
                    "SELECT MIN(c.id) AS chunk_id,MAX(t.weight) AS weight,c.post_id
                     FROM $terms t JOIN $chunks c ON c.id=t.chunk_id JOIN {$wpdb->posts} p ON p.ID=c.post_id
                     WHERE t.term_hash=UNHEX(%s) AND p.post_status='publish' AND p.post_password=''
                     GROUP BY c.post_id ORDER BY MAX(t.weight) DESC,c.post_id DESC LIMIT 48",
                    SHAI_Index::term_hash( $word )
                ), ARRAY_A );
                if ( $wpdb->last_error ) { return new WP_Error( 'shai_search', 'The knowledgebase search is temporarily unavailable.' ); }
                $unique = array();
                foreach ( array_merge( $rows, $balanced ) as $candidate ) { $unique[ $candidate['chunk_id'] ] = $candidate; }
                $rows = array_values( $unique );
                ++$broadened;
            }
            $rarity = 1 + 1 / sqrt( max( 1, count( $rows ) ) );
            foreach ( $rows as $row ) {
                $id = (int) $row['chunk_id'];
                $scores[ $id ] = ( $scores[ $id ] ?? 0 ) + $rarity * (int) $row['weight'];
                $hits[ $id ] = ( $hits[ $id ] ?? 0 ) + 1;
            }
        }
        $references = SHAI_Relevance::references( $question );
        $concepts = SHAI_Relevance::concepts( $question );
        $intent = SHAI_Relevance::intent( $question );
        $intent_query = array( 'concepts' => $concepts, 'intent' => $intent );
        $required = SHAI_Relevance::concepts( $policy['required'] ?? '' );
        $verified = class_exists( 'SHAI_Quality' ) ? SHAI_Quality::hints( $question ) : array();
        $article_hints=class_exists('SHAI_Article_Hints')?SHAI_Article_Hints::records($question,$language):array();
        foreach($article_hints as$hint){
            $seeds=$wpdb->get_results($wpdb->prepare("SELECT id,heading FROM $chunks WHERE post_id=%d ORDER BY ordinal LIMIT 800",$hint['post_id']),ARRAY_A);
            if($wpdb->last_error)return new WP_Error('shai_search','Article hint search is temporarily unavailable.');
            foreach($seeds as$seed){$id=(int)$seed['id'];$scores[$id]=$scores[$id]??(5+3*count(SHAI_Relevance::field_hits($seed['heading'],$concepts)));$hits[$id]=$hits[$id]??1;}
        }
        foreach ( $verified as $id => $hint ) { $scores[ $id ] = $scores[ $id ] ?? 5; $hits[ $id ] = $hits[ $id ] ?? 1; }
        foreach ( $references as $reference ) {
            list( $chapter, $verse ) = explode( ':', $reference );
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT c.id,c.post_id FROM $terms a JOIN $terms b ON a.chunk_id=b.chunk_id JOIN $chunks c ON c.id=a.chunk_id WHERE a.term_hash=UNHEX(%s) AND b.term_hash=UNHEX(%s) ORDER BY c.id DESC LIMIT 192",
                SHAI_Index::term_hash( $chapter ), SHAI_Index::term_hash( $verse )
            ), ARRAY_A );
            foreach ( $rows as $row ) {
                $id = (int) $row['id']; $scores[ $id ] = $scores[ $id ] ?? 5;
                $hits[ $id ] = $hits[ $id ] ?? 1;
            }
        }
        if ( ! $scores ) {
            return array();
        }
        foreach ( $scores as $id => &$score ) {
            $score *= 1 + $hits[ $id ] / count( $tokens );
        }
        unset( $score );
        arsort( $scores, SORT_NUMERIC );
        // Rerank lightweight headings BEFORE capping body reads. Title-heavy long articles
        // must not lose their relevant sections to an arbitrary per-article shortlist.
        $candidate_ids = array_keys( $scores );
        $marks = implode( ',', array_fill( 0, count( $candidate_ids ), '%d' ) );
        $metadata = $wpdb->get_results( $wpdb->prepare( "SELECT id,heading FROM $chunks WHERE id IN ($marks)", $candidate_ids ), ARRAY_A );
        if ( $wpdb->last_error ) { return new WP_Error( 'shai_search', 'The knowledgebase search is temporarily unavailable.' ); }
        $priority = array();
        foreach ( $metadata as $candidate ) {
            $priority[ $candidate['id'] ] = log( 1 + $scores[ $candidate['id'] ] ) + count( SHAI_Relevance::field_hits( $candidate['heading'], $concepts ) ) * ( 2 + SHAI_Config::get( 'heading_weight' ) );
        }
        arsort( $priority, SORT_NUMERIC );
        // Keep a bounded original-term lane as well as the heading-ranked lane.
        $ids = array_slice( array_values( array_unique( array_merge( array_slice( array_keys( $scores ), 0, 64 ), array_keys( $priority ) ) ) ), 0, 256 );
        if ( ! $ids ) { return array(); }
        $in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT c.id,c.post_id,c.ordinal,c.heading,c.body,a.title,a.language,a.modified,a.fingerprint,p.post_type
             FROM $chunks c JOIN $articles a ON a.post_id=c.post_id
             JOIN {$wpdb->posts} p ON p.ID=c.post_id
             LEFT JOIN $queue q ON q.post_id=c.post_id
             WHERE c.id IN ($in) AND p.post_status='publish' AND p.post_password='' " .
             ( SHAI_Config::get( 'fresh_only' ) ? 'AND p.post_modified_gmt=a.modified AND q.post_id IS NULL' : '' ),
            $ids
        ), ARRAY_A );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'shai_search', 'The knowledgebase search is temporarily unavailable.' );
        }
        $phrase = SHAI_Text::normalize( $question );
        $ranked = array();
        foreach ( $rows as $row ) {
            if ( ! in_array( $row['post_type'], $types, true ) ) {
                continue;
            }
            $reasons = array();
            $title = SHAI_Text::normalize( $row['title'] );
            $heading = SHAI_Text::normalize( $row['heading'] );
            $path = explode( ' / ', $row['heading'] );
            if ( SHAI_Text::normalize( $row['body'] ) === SHAI_Text::normalize( end( $path ) ) ) { continue; }
            $title_matches = SHAI_Relevance::field_hits( $row['title'], $concepts );
            $heading_matches = SHAI_Relevance::field_hits( $row['heading'], $concepts );
            $content = $intent['requires_number'] ? SHAI_Relevance::without_credits( $row['body'] ) : $row['body'];
            $body_matches = SHAI_Relevance::field_hits( $content, $concepts );
            $body_strength = array_sum( SHAI_Relevance::field_scores( $content, $concepts ) );
            $title_hits = count( $title_matches ); $heading_hits = count( $heading_matches );
            $coverage = count( $heading_matches + $body_matches ) / max( 1, count( $concepts ) );
            if ( $required && count( SHAI_Relevance::field_hits( $row['heading'] . "\n" . $content, $required ) ) < count( $required ) ) { continue; }
            if ( ! $references && ( ! $body_matches || $coverage < 0.5 || ( count( $concepts ) > 1 && count( $heading_matches + $body_matches ) < 2 ) ) ) { continue; }
            $score = ( $title_hits * SHAI_Config::get( 'title_weight' ) * 0.5
                + $heading_hits * SHAI_Config::get( 'heading_weight' ) * 2
                + $body_strength * 4 ) * ( 0.15 + 0.85 * $coverage * $coverage );
            $row['components'] = array( 'concepts' => count( $concepts ), 'title_hits' => $title_hits, 'heading_hits' => $heading_hits, 'body_hits' => count( $body_matches ), 'section_coverage' => round( $coverage, 3 ), 'candidate_score' => round( $scores[ $row['id'] ], 2 ) );
            $evidence = SHAI_Relevance::intent_evidence( $row['body'], $question, $row['heading'], $intent_query );
            $score += $evidence['bonus'];
            $row['components']['intent'] = $intent['type'];
            $row['components']['requires_number'] = $evidence['requires_number'];
            $row['components']['numeric_context'] = $evidence['numeric_context'];
            $row['components']['intent_cue'] = $evidence['cue'];
            $row['components']['intent_bonus'] = $evidence['bonus'];
            $row['components']['local_coverage'] = round( $evidence['coverage'], 3 );
            $row['components']['local_query_match'] = $evidence['local_match'];
            if ( 'none' !== $evidence['cue'] ) {
                $reasons[] = $intent['type'] . ' intent: local ' . $evidence['cue'] . ' cue; factual support/scope unverified';
            } elseif ( in_array( $intent['type'], array( 'count', 'list', 'date', 'reason', 'compare', 'quote' ), true ) ) {
                $reasons[] = $intent['type'] . ' intent: requested evidence cue not found; background only';
            }
            if ( 'none' !== $evidence['numeric_context'] ) { $reasons[] = 'numeric context: ' . $evidence['numeric_context'] . '; not a verified total'; }
            if ( $title_hits ) { $reasons[] = 'title/topic match'; }
            if ( $heading_hits ) { $reasons[] = 'section match'; }
            if ( $body_matches ) { $reasons[] = 'passage content match'; }
            $reasons[] = count( $heading_matches + $body_matches ) . '/' . count( $concepts ) . ' section concepts';
            if ( $references ) {
                $matched = array_intersect( $references, SHAI_Relevance::references( $row['title'] . "\n" . $row['heading'] . "\n" . $row['body'] ) );
                if ( ! $matched ) { continue; }
                $score += SHAI_Config::get( 'reference_weight' ) * count( $matched );
                $reasons[] = 'exact reference ' . implode( ', ', $matched );
            }
            // A question-shaped title must not overpower passages that contain the count/list.
            $phrase_weight = SHAI_Config::get( 'phrase_weight' );
            if ( in_array( $intent['type'], array( 'count', 'list' ), true ) && ! $evidence['bonus'] ) { $phrase_weight = min( 2, $phrase_weight ); }
            if ( $phrase === $title ) {
                $score += 2 * $phrase_weight; $reasons[] = 'exact title';
            } elseif ( strlen( $phrase ) >= 8 && false !== strpos( ' ' . $title . ' ', ' ' . $phrase . ' ' ) ) {
                $score += $phrase_weight; $reasons[] = 'title phrase';
            }
            if ( strlen( $phrase ) >= 8 && false !== strpos( ' ' . $heading . ' ', ' ' . $phrase . ' ' ) ) {
                $score += $phrase_weight / 2;
            }
            if ( $language === $row['language'] ) {
                $score *= SHAI_Config::get( 'language_bonus' ); $reasons[] = 'preferred language';
            }
            if ( isset( $verified[ $row['id'] ] ) && $coverage >= 0.7 ) { $score *= 1 + (float) SHAI_Config::get( 'verified_weight' ); $reasons[] = 'approved current evidence match'; }
            if(isset($article_hints[$row['post_id']])&&$coverage>=0.7){$score*=1.1;$reasons[]='keyword article hint; passage relevance independently checked';}
            if ( $score < SHAI_Config::get( 'min_score' ) ) { continue; }
            $row['score'] = round( $score, 2 );
            $row['reasons'] = $reasons;
            $ranked[] = $row;
        }
        $top_score = $ranked ? max( array_column( $ranked, 'score' ) ) : 0;
        foreach ( $ranked as &$candidate ) {
            $candidate['preferred'] = SHAI_Config::get( 'language_bonus' ) > 1 && $candidate['language'] === $language && $candidate['score'] >= $top_score * 0.7;
        }
        unset( $candidate );
        usort( $ranked, static function ( $left, $right ) {
            return ( $right['preferred'] <=> $left['preferred'] ) ?: ( $right['score'] <=> $left['score'] ) ?: ( (int) $left['id'] <=> (int) $right['id'] );
        } );
        return self::select( $ranked, $limit, $types );
    }

    private static function select( $ranked, $limit, $types ) {
        $results = $sets = array();
        foreach ( $ranked as $row ) {
            $body = SHAI_Text::normalize( $row['body'] );
            $set = array_fill_keys( SHAI_Text::tokens( $row['body'] ), true );
            $duplicate = false;
            foreach ( $sets as $other ) {
                $union = count( $set + $other[1] );
                if ( SHAI_Config::get( 'deduplicate' ) && ( $body === $other[0] || ( $union >= 10 && count( array_intersect_key( $set, $other[1] ) ) / $union >= 0.82 ) ) ) {
                    $duplicate = true;
                    break;
                }
            }
            if ( $duplicate ) { continue; }
            $post = get_post( (int) $row['post_id'] );
            $url = SHAI_Index::eligible( $post, $types ) ? SHAI_Index::permalink( $post ) : '';
            if ( ! $url || ( SHAI_Config::get( 'fresh_only' ) && $post->post_modified_gmt !== $row['modified'] ) ) { continue; }
            $row['url'] = $url;
            $sets[] = array( $body, $set );
            $results[ $row['id'] ] = $row;
            if ( count( $results ) === $limit ) { break; }
        }
        return array_values( $results );
    }

    public static function context( $question, $language = null, $answer_question = null, $policy = array() ) {
        $limits = self::limits();
        $matches = self::find( $question, $limits['chunks'], $language, $policy );
        if ( is_wp_error( $matches ) ) {
            return $matches;
        }
        if ( ! SHAI_Config::get( 'fresh_only' ) && $matches ) {
            $references = array_map( static function ( $row ) { return array( 'post_id' => (int) $row['post_id'], 'modified' => $row['modified'], 'heading' => $row['heading'] ); }, $matches );
            $fresh = self::public_matches( $references );
            $matches = array_values( array_filter( $matches, static function ( $row ) use ( $fresh ) { return isset( $fresh[ $row['post_id'] ] ); } ) );
        }
        $context = $records = $matches_by_post = array();
        foreach ( $matches as $offset => $row ) {
            $record = array( 'post_id' => (int) $row['post_id'], 'chunk_id' => (int) $row['id'], 'modified' => $row['modified'], 'fingerprint' => $row['fingerprint'], 'heading' => $row['heading'], 'excerpt' => SHAI_Relevance::passage( $row['body'], $question, 420 ) );
            $matches_by_post[ $record['post_id'] ] = $matches_by_post[ $record['post_id'] ] ?? $record;
            $id = 'S' . ( count( $context ) + 1 );
            $item = array( 'id' => $id, 'title' => $row['title'], 'url' => $row['url'], 'heading' => $row['heading'], 'text' => '' );
            $left = $limits['bytes'] - strlen( self::json( $context ) );
            $share = (int) floor( $left / ( count( $matches ) - $offset ) );
            $room = $share - strlen( self::json( $item ) ) - 2;
            if ( $room < 160 ) {
                continue;
            }
            $item['text'] = SHAI_Relevance::passage( $row['body'], $question, min( $room, SHAI_Text::CHUNK_BYTES ) );
            // Quotes and newlines consume additional serialized bytes.
            while ( strlen( self::json( $item ) ) + 2 > $share && strlen( $item['text'] ) > 160 ) {
                $item['text'] = SHAI_Text::cut( $item['text'], max( 160, strlen( $item['text'] ) - 64 ) );
            }
            if ( strlen( self::json( array_merge( $context, array( $item ) ) ) ) > $limits['bytes'] ) {
                continue;
            }
            $required = SHAI_Relevance::concepts( $policy['required'] ?? '' );
            if ( $required && count( SHAI_Relevance::field_hits( $item['text'], $required ) ) < count( $required ) ) { continue; }
            $context[] = $item;
            $records[ $id ] = $record;
        }
        return array( 'items' => $context, 'records' => $records, 'matches' => array_values( $matches_by_post ), 'retrieval' => self::diagnostics( $answer_question ?? $question, $context ) );
    }

    public static function diagnostics( $question, $items ) {
        $query = array( 'intent' => SHAI_Relevance::intent( $question ), 'concepts' => SHAI_Relevance::concepts( $question ) );
        $cues = $topics = $numeric = array();
        $coverage = 0;
        foreach ( $items as $item ) {
            // Assess only text that survived excerpting and the serialized context budget.
            $evidence = SHAI_Relevance::intent_evidence( $item['text'], $question, $item['heading'] ?? '', $query );
            $coverage = max( $coverage, $evidence['coverage'] );
            if ( 'none' !== $evidence['cue'] ) { $cues[ $item['id'] ] = $evidence['cue']; }
            if ( $evidence['local_match'] ) { $topics[] = $item['id']; }
            if ( 'none' !== $evidence['numeric_context'] ) { $numeric[ $item['id'] ] = $evidence['numeric_context']; }
        }
        return array(
            'intent' => $query['intent'],
            'has_requested_cue' => (bool) $cues,
            'cue_sources' => $cues,
            'topic_source_ids' => $topics,
            'numeric_context' => $numeric,
            'max_local_coverage' => round( $coverage, 3 ),
            'status' => ! $items ? 'no_context' : ( $cues ? 'local_cue_found' : 'no_local_cue' ),
            'qualifier' => 'Lexical retrieval cues only; missing cues do not establish absence of an answer. Entity identity, truth, totals and scope are not verified.',
        );
    }

    public static function related_records($context, $article = false) {
        if ($article) { return $context['matches']; }
        // A title hit or a weak candidate alone is not a useful fallback recommendation.
        $ids = array_fill_keys($context['retrieval']['topic_source_ids'] ?? array(), true);
        $posts = array_fill_keys(array_column(array_intersect_key($context['records'], $ids), 'post_id'), true);
        return array_values(array_filter($context['matches'], static function($match) use ($posts) {
            return isset($posts[$match['post_id']]);
        }));
    }

    public static function json( $data ) {
        return wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
    }

    public static function public_matches( $records ) {
        global $wpdb;
        $valid = array();
        if ( SHAI_Cloud::active() ) {
            $types = SHAI_Index::types();
            foreach ( array_slice( $records, 0, 8 ) as $record ) {
                $source = SHAI_Cloud::public_reference( (int) $record['post_id'], $record, $types );
                if ( $source ) { $valid[ $source['post_id'] ] = $source + array( 'heading' => $record['heading'], 'excerpt' => $record['excerpt'] ?? '' ); }
            }
            return $valid;
        }
        $queue = SHAI_Index::table( 'queue' );
        $articles = SHAI_Index::table( 'articles' );
        $types = SHAI_Index::types();
        foreach ( array_slice( $records, 0, 8 ) as $record ) {
            clean_post_cache( $record['post_id'] );
            $post = get_post( $record['post_id'] );
            if ( ! SHAI_Index::eligible( $post, $types ) || $record['modified'] !== $post->post_modified_gmt ) {
                continue;
            }
            $previous = $wpdb->suppress_errors( true );
            try {
                $indexed = $wpdb->get_row( $wpdb->prepare( "SELECT a.fingerprint,q.post_id AS pending FROM $articles a LEFT JOIN $queue q ON q.post_id=a.post_id WHERE a.post_id=%d", $record['post_id'] ), ARRAY_A );
                $query_failed = (bool) $wpdb->last_error;
            } finally {
                $wpdb->suppress_errors( $previous );
            }
            if ( ! $indexed || $indexed['pending'] || $query_failed || ( isset( $record['fingerprint'] ) && $record['fingerprint'] !== $indexed['fingerprint'] ) ) {
                continue;
            }
            $url = SHAI_Index::permalink( $post );
            if ( ! $url ) {
                continue;
            }
            $title = SHAI_Text::cut( trim( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), 900 );
            $valid[ $record['post_id'] ] = array( 'post_id' => (int) $record['post_id'], 'title' => $title ?: sprintf( 'Article %d', $record['post_id'] ), 'url' => $url, 'heading' => $record['heading'], 'excerpt' => $record['excerpt'] ?? '' );
        }
        return $valid;
    }

    /**
     * Check that a cited passage contains literal numbers and direct quotations in the
     * surrounding statement. This checks presence, not the truth or meaning of a claim.
     */
    public static function cited_literals( $answer, $items ) {
        $texts = array_column( $items, 'text', 'id' );
        $normalize = static function ( $text ) {
            $text = strtr( $text, array( '০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9',
                '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9' ) );
            return trim( preg_replace( '/\s+/u', ' ', preg_replace( '/(?<=\d)[,٬](?=\d{3}(?:\D|$))/u', '', $text ) ) );
        };
        $plain = preg_replace( '/^\s*\p{Nd}+[.)]\s+/mu', '', $answer );
        $units = preg_split( '/\R+|(?<=\])\s+(?=[\p{L}\p{Nd}])/u', $plain );
        foreach ( $units ?: array() as $unit ) {
            preg_match_all( '/\[(S[1-8])\]/', $unit, $ids );
            $sources = array();
            foreach ( $ids[1] as $id ) { if ( isset( $texts[$id] ) ) { $sources[] = $normalize( $texts[$id] ); } }
            $claim = $normalize( preg_replace( '/\[S[1-8]\]/', '', $unit ) );
            preg_match_all( '/(?<![\p{L}\p{Nd}])\d+(?:[.:]\d+)*(?![\p{L}\p{Nd}])/u', $claim, $numbers );
            preg_match_all( '/[“"]([^“”"\r\n]{12,500})[”"]/u', $claim, $quotes );
            if ( ! SHAI_Claims::supported( $claim, $sources ) ) return false;
            foreach ( $numbers[0] as $number ) {
                $present = false;
                foreach ( $sources as $source ) {
                    if ( preg_match( '/(?<![0-9])' . preg_quote( $number, '/' ) . '(?![0-9])/u', $source ) ) { $present = true; break; }
                }
                if ( ! $present ) { return false; }
            }
            foreach ( $quotes[1] as $quote ) {
                $present = false;
                foreach ( $sources as $source ) { if ( false !== strpos( $source, $quote ) ) { $present = true; break; } }
                if ( ! $present ) { return false; }
            }
        }
        return true;
    }

    public static function cited( $answer, $records, $matches ) {
        // Only in-answer markers resolve a citation. Metadata cannot turn a match into evidence.
        $sources = array();
        $stale = false;
        $invalid = false;
        $prose = '';
        $answer = preg_replace_callback( '/\[(S\d+)\]\(([^)\s]+)\)/i', static function ( $link ) use ( $records, $matches, &$invalid ) {
            $id = strtoupper( $link[1] );
            $post_id = $records[ $id ]['post_id'] ?? 0;
            $url = $matches[ $post_id ]['url'] ?? '';
            $target = explode( '#', html_entity_decode( $link[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) )[0];
            if ( $url && rawurldecode( $target ) === rawurldecode( $url ) ) { return '[' . $id . ']'; }
            $invalid = true;
            return '';
        }, $answer );
        $answer = preg_replace( '~<!--[\s\S]*?(?:-->|$)|^ {0,3}\[[^\]\r\n]+\]:[^\r\n]*$~mu', '', $answer );
        $answer = preg_replace( '~(?:https?://|www\.)[^\s<>()\[\]]+~iu', '', $answer ?? '' );
        $parts = preg_split( '~(^ {0,3}(?:\x60{3,}|\x7e{3,})[^\n]*\n[\s\S]*?(?:^ {0,3}(?:\x60{3,}|\x7e{3,})[ \t]*\r?$|\z)|^ {0,3}<[a-z][^>\r\n]*>[\s\S]*?(?=\r?\n[ \t]*\r?\n|\z)|\x60+[^\r\n\x60]*\x60+|!?\[[^\]\r\n]+\]\([^\r\n)]*\)|<[^>\r\n]*>)~mi', $answer ?? '', -1, PREG_SPLIT_DELIM_CAPTURE );
        for ( $i = 0; $i < count( $parts ?: array() ); $i += 2 ) {
            $parts[ $i ] = preg_replace_callback( '/(?<!\\\\)(?:\[|【|［)\s*(s\d+(?:\s*[,;，、]\s*s\d+)*)\s*(?:\]|】|］)/iu', static function ( $marker ) use ( $records, $matches, &$sources, &$stale, &$invalid ) {
                preg_match_all( '/s\d+/i', $marker[1], $ids );
                $normalized = array();
                foreach ( array_unique( array_map( 'strtoupper', $ids[0] ) ) as $id ) {
                    if ( ! isset( $records[ $id ] ) ) {
                        $invalid = true;
                        continue;
                    }
                    $record = $records[ $id ];
                    if ( ! isset( $matches[ $record['post_id'] ] ) ) {
                        $stale = true;
                        continue;
                    }
                    $sources[ $id ] = array_merge( $matches[ $record['post_id'] ], array( 'id' => $id, 'chunk_id' => (int) ( $record['chunk_id'] ?? 0 ), 'heading' => $record['heading'], 'excerpt' => $record['excerpt'] ?? '' ) );
                    $normalized[] = '[' . $id . ']';
                }
                return implode( ' ', $normalized );
            }, $parts[ $i ] );
            $prose .= preg_replace( '/\[S[1-8]\]/', '', $parts[ $i ] ?? '' );
        }
        if ( $invalid || $stale || ! $sources || ! preg_match( '/\p{L}/u', $prose ) ) {
            return array( 'answer' => '', 'sources' => array() );
        }
        return array( 'answer' => trim( implode( '', $parts ) ), 'sources' => array_values( $sources ) );
    }
}
