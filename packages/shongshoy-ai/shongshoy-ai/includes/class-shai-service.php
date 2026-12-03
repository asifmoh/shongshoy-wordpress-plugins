<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Service {
    const TRANSCRIPT_BYTES = 96000;
    const WORKER_VERSION = '0.6.0';
    public static function guard( $nonce = 'shongshoy_ai_chat', $admin = false ) {
        nocache_headers();
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' )
            || ( $admin ? ! current_user_can( 'manage_options' ) : ! SHAI_Access::allowed() ) ) {
            self::error( 'access', 403 );
        }
        if ( is_user_logged_in()?!check_ajax_referer($nonce,'nonce',false):!SHAI_Guest::verify($nonce) ) { self::error('nonce',403); }
    }

    public static function error( $code, $status = 503, $language = '' ) {
        $language = $language ?: ( 'en' === ( $_POST['language'] ?? '' ) ? 'en' : 'bn' );
        wp_send_json_error( array( 'code' => $code, 'language' => $language ), $status );
    }

    public static function conversation_id() {
        $id = $_POST['conversation'] ?? '';
        return is_string( $id ) && preg_match( '/^[a-f0-9]{32}$/D', $id ) ? $id : '';
    }

    private static function key() { return SHAI_Chat_State::session_key( self::conversation_id() ); }

    public static function memory() {
        $key = self::key();
        $memory = $key ? get_transient( $key ) : false;
        if ( ! is_array( $memory ) || ( $memory['until'] ?? 0 ) <= time() || ! is_array( $memory['turns'] ?? null ) || strlen( SHAI_Search::json( $memory ) ) > self::TRANSCRIPT_BYTES ) { return array( 'turns' => array(), 'topic' => '', 'matches' => array() ); }
        return $memory;
    }

    private static function save( $memory ) {
        $key = self::key();
        if ( ! $key ) { return; }
        $before = count( $memory['turns'] );
        $memory['turns'] = array_slice( $memory['turns'], -max( 1, min( 10, (int) SHAI_Config::get( 'history_turns' ) ) ) );
        $memory['transcript_trimmed'] = ! empty( $memory['transcript_trimmed'] ) || count( $memory['turns'] ) < $before;
        $ttl = 60 * (int) SHAI_Config::get( 'session_minutes' );
        $memory['until'] = time() + $ttl;
        // Display restoration and model context have separate bounds. Never cut a saved answer.
        while ( $memory['turns'] && strlen( SHAI_Search::json( $memory ) ) > self::TRANSCRIPT_BYTES ) {
            array_shift( $memory['turns'] ); $memory['transcript_trimmed'] = true;
            if ( ! $memory['turns'] ) { $memory['history_omitted'] = true; }
        }
        if ( strlen( SHAI_Search::json( $memory ) ) > self::TRANSCRIPT_BYTES ) {
            $memory = array( 'turns' => array(), 'topic' => '', 'matches' => array(), 'until' => $memory['until'], 'history_omitted' => true );
        }
        set_transient( $key, $memory, $ttl );
        return ! empty( $memory['history_omitted'] );
    }

    public static function model_history( $turns, $epoch = null ) {
        $history = array();
        $state = 'complete';
        $max = max( 1000, min( 12000, (int) SHAI_Config::get( 'history_bytes' ) ) );
        $last = $turns ? end( $turns ) : array();
        $epoch = $epoch ?? (int) ( $last['context_epoch'] ?? 0 );
        // Epochs keep corrections/new topics apart; service failures are not evidence.
        foreach ( array_reverse( array_slice( $turns, -10 ) ) as $turn ) {
            if ( (int) ( $turn['context_epoch'] ?? 0 ) !== $epoch ) { $state = $history ? 'trimmed' : 'omitted'; break; }
            if ( ! empty( $turn['link_only'] ) ) { continue; }
            if ( in_array( $turn['data']['answer_kind'] ?? '', array( 'service', 'repair', 'clarification', 'retrieval_limit', 'inference_failure', 'no_match' ), true )
                || in_array( $turn['data']['sources_state'] ?? '', array( 'related', 'uncited' ), true ) ) { continue; }
            $question = $turn['question'] ?? '';
            $answer = $turn['data']['answer'] ?? '';
            if ( ! is_string( $question ) || ! is_string( $answer ) || 'cited' !== ( $turn['data']['sources_state'] ?? '' ) || ! $question || ! $answer
                || count( SHAI_Search::public_matches( $turn['matches'] ?? array() ) ) !== count( $turn['matches'] ?? array() ) ) {
                $state = $history ? 'trimmed' : 'omitted'; break;
            }
            $answer = preg_replace( '/\[S\d+\]/', '', $answer );
            $pair = array( array( 'role' => 'user', 'content' => $question ), array( 'role' => 'assistant', 'content' => $answer ) );
            $next = array_merge( $pair, $history );
            if ( strlen( $question ) > 8000 || strlen( $answer ) > 8000 || strlen( SHAI_Search::json( $next ) ) > $max ) {
                $state = $history ? 'trimmed' : 'omitted'; break;
            }
            $history = $next;
        }
        return array( 'messages' => $history, 'state' => $state );
    }

    public static function bootstrap() {
        nocache_headers();
        if(!is_user_logged_in()&&SHAI_Guest::enabled()){
            if(!SHAI_Guest::start())self::error('access',403);
            $lease=SHAI_Runtime::enter(wp_get_current_user());if(is_wp_error($lease))self::error($lease->get_error_code(),429);SHAI_Runtime::release($lease);
        }
        if ( SHAI_Cloud::processing_paused() || ! SHAI_Access::allowed() ) {
            wp_send_json_success( array( 'allowed' => false, 'loggedIn' => is_user_logged_in(), 'available' => ! SHAI_Cloud::processing_paused() && (bool) SHAI_Config::get( 'available' ), 'review' => SHAI_Consent::bootstrap() ) );
        }
        $memory = self::memory();
        // Link lists are revalidated on restore, not trusted from saved client state.
        $turns = array();
        foreach ( $memory['turns'] as $turn ) {
            $links = SHAI_Search::public_matches( $turn['matches'] ?? array() );
            $sources = array();
            foreach ( $turn['sources'] ?? array() as $source ) {
                if ( isset( $links[ $source['post_id'] ] ) ) {
                    if ( ! isset( $source['heading'] ) && count( array_filter( $turn['sources'], static function ( $other ) use ( $source ) { return $other['post_id'] === $source['post_id']; } ) ) > 1 ) { continue; }
                    $sources[] = array_merge( $links[ $source['post_id'] ], array( 'id' => $source['id'], 'chunk_id' => (int) ( $source['chunk_id'] ?? 0 ), 'heading' => $source['heading'] ?? $links[ $source['post_id'] ]['heading'], 'excerpt' => $source['excerpt'] ?? '' ) );
                }
            }
            $data = $turn['data'];
            if ( 'cited' === $data['sources_state'] && count( $sources ) !== count( $turn['sources'] ?? array() ) ) {
                $data['answer'] = 'bn' === $data['language'] ? 'আগের উত্তরের উৎস বদলেছে। বিষয়টি আবার জিজ্ঞাসা করুন।' : 'A previous source changed. Ask the question again.';
                $data['sources_state'] = 'related';
            }
            $data['sources'] = $sources;
            $data['related'] = array_values( $links );
            $data['suggestions']=array_values(SHAI_Search::public_matches($turn['hints']??array()));
            if ( isset( $data['feedback'] ) ) {
                if ( 'cited' === $data['sources_state'] ) { $data['feedback']['context'] = SHAI_Quality::review_context( $turn['question'], $data, $turn['sources'] ?? array() ); }
                else { unset( $data['feedback'] ); }
            }
            $context = self::model_history( array( $turn ) );
            $data['memory'] = array( 'stored' => true, 'context' => 'cited' === $data['sources_state'] ? $context['state'] : 'not_used' );
            $turns[] = array( 'question' => $turn['question'], 'data' => $data );
        }
        wp_send_json_success( array( 'allowed' => true, 'guest'=>!is_user_logged_in(), 'nonce' => is_user_logged_in()?wp_create_nonce('shongshoy_ai_chat'):SHAI_Guest::nonce(), 'identity' => hash_hmac( 'sha256', get_current_user_id() . SHAI_Guest::session(), wp_salt( 'nonce' ) ), 'turns' => $turns, 'expires' => $memory['until'] ?? 0, 'server_time' => time(), 'history_omitted' => ! empty( $memory['history_omitted'] ), 'transcript_trimmed' => ! empty( $memory['transcript_trimmed'] ), 'review' => SHAI_Consent::bootstrap() ) );
    }

    public static function new_chat() {
        self::guard();
        $lease = SHAI_Runtime::enter( wp_get_current_user(), self::conversation_id(), false );
        if ( is_wp_error( $lease ) ) { self::error( $lease->get_error_code(), 429 ); }
        $key = self::key();
        if ( $key ) { delete_transient( $key ); }
        SHAI_Runtime::release( $lease );
        wp_send_json_success( array( 'cleared' => true ) );
    }

    public static function followup( $question ) {
        return SHAI_Query::followup( $question );
    }

    public static function chat() {
        self::guard();
        if ( SHAI_Cloud::processing_paused() ) { self::error( 'unavailable' ); }
        SHAI_Review_Log::begin();
        $question = isset( $_POST['question'] ) && is_string( $_POST['question'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['question'] ) ) ) : '';
        $language = SHAI_Search::language( $question );
        $bn = 'bn' === $language;
        $length = preg_match_all( '/./us', $question );
        if ( ! $length || $length > SHAI_Config::get( 'question_length' ) ) { self::error( 'question', 400, $language ); }
        $lease = SHAI_Runtime::enter( wp_get_current_user(), self::conversation_id() );
        if ( is_wp_error( $lease ) ) { self::error( $lease->get_error_code(), 429, $language ); }
        $data = null;
        try { $data = self::respond( $question, $language, SHAI_Config::chat_mode($_POST['answer_mode'] ?? null), $lease ); }
        catch ( Throwable $error ) { $data = new WP_Error( 'internal_failure', 'Chat could not complete.' ); }
        finally { if ( is_wp_error( $data ) || empty( $data['dispatch'] ) ) { SHAI_Runtime::release( $lease ); } }
        if ( is_wp_error( $data ) ) {
            $code = $data->get_error_code();
            self::error( $code, 'search_limit' === $code ? 429 : 503, $language );
        }
        wp_send_json_success( $data );
    }

    private static function respond( $question, $language, $mode = '', $lease = '' ) {
        $bn = 'bn' === $language;
        SHAI_Runtime::question();
        $memory = self::memory();
        $topic = $memory['topic'];
        $retry = SHAI_Query::wants_previous_answer($question);
        if ($retry && !$topic) {
            $data = self::answer($bn ? 'আগের প্রশ্নটি এই চ্যাটে নেই। আবার লিখবেন?' : 'I do not have the earlier question in this chat. Could you repeat it?', $language, array(), array(), 'none');
            $data['answer_kind'] = 'repair';
            return self::remember($memory, $question, $data, array(), array(), '');
        }
        $effective_question = $retry ? $topic : $question;
        $prepared = SHAI_Replies::match($effective_question, $language);
        if (null !== $prepared['answer']) {
            $data = self::answer($prepared['answer'], $language, array(), array(), 'none');
            $data['answer_kind'] = 'service';
            if ($prepared['format'] === 'html') { $data['answer_format'] = 'prepared_html'; }
            if ($prepared['row_id'] === 'site_profile' || !isset(SHAI_Replies::defaults()[$prepared['row_id']])) {
                unset($memory['required'], $memory['last_issue']);
                $memory['context_epoch'] = (int)($memory['context_epoch'] ?? 0) + 1;
                return self::remember($memory, $question, $data, array(), array(), $effective_question);
            }
            return self::remember($memory, $question, $data, $memory['matches'], array(), $topic);
        }
        $article=SHAI_Article_Route::context($effective_question);
        if(is_wp_error($article)){
            $reason=$article->get_error_code();$message=$reason==='article_limit'?($bn?'এই প্রবন্ধের সম্পূর্ণ লেখা বর্তমান পর্যালোচনার সীমার বাইরে। নির্দিষ্ট অধ্যায়ের লেখা দিয়ে প্রশ্ন করুন; পূর্ণ রিভিউ বানিয়ে বলছি না।':'The complete article exceeds the review window. Ask about a specific section; I will not pretend to have reviewed the whole article.'):($bn?'লিংকটি থেকে একটি সূচিবদ্ধ প্রকাশিত প্রবন্ধ নিশ্চিতভাবে পড়তে পারিনি। মূল প্রবন্ধের ঠিকানা বা লেখাটি দিন। অন্য প্রবন্ধ দিয়ে রিভিউ তৈরি করছি না।':'I could not read an indexed published article at that URL. Provide its canonical URL or text. I will not substitute other articles.');
            $data=self::answer($message,$language,array(),array(),'none');$data['answer_kind']='service';return self::remember($memory,$question,$data,array(),array(),'');
        }
        if ( ! isset( $memory['context_epoch'] ) && $memory['turns'] ) { $memory['context_epoch'] = 1; }
        if ( !$article && !$retry && SHAI_Chat_State::is_related_request( $question ) ) {
            $matches = SHAI_Search::public_matches( $memory['matches'] );
            $data = self::answer( $matches ? ( $bn ? 'আগের প্রশ্নের সম্পর্কিত লেখাগুলো নিচে আছে।' : 'Here are the related articles for your previous question.' ) : ( $bn ? 'এই চ্যাটে আগের কোনো লেখা নেই। আগে একটি বিষয় নিয়ে প্রশ্ন করুন।' : 'No previous article matches in this chat. Ask about a topic first.' ), $language, array(), $matches, $matches ? 'related' : 'no_previous' );
            return self::remember( $memory, $question, $data, $memory['matches'], array(), $memory['topic'] );
        }
        $plan = SHAI_Query::plan( $effective_question, $retry ? '' : $topic );
        if(!$article&&$plan['kind']==='followup'&&preg_match('~https?://~',$memory['topic'])){
            $article=SHAI_Article_Route::context($memory['topic']);
            if(is_wp_error($article)){$data=self::answer($bn?'আগের প্রবন্ধটি এখন নির্ভরযোগ্যভাবে পড়তে পারছি না। মূল লিংক বা নির্দিষ্ট অংশটি দিন।':'I cannot reliably read the previous article now. Provide its canonical URL or the relevant section.',$language,array(),array(),'none');$data['answer_kind']='service';return self::remember($memory,$question,$data,array(),array(),'');}
        }
        if($article)$plan=array('kind'=>'article','required'=>'','reset'=>true,'query'=>$effective_question,'topic'=>preg_match('~https?://~',$effective_question)?$effective_question:$topic);
        if ( $retry && !$article && $plan['kind'] === 'topic' ) { $plan['required'] = $memory['required'] ?? ''; }
        if ( 'followup' === $plan['kind'] ) { $plan['required'] = $memory['required'] ?? ''; }
        elseif ( ! in_array( $plan['kind'], array( 'service', 'repair' ), true ) ) { $memory['required'] = $plan['required']; }
        if ( $plan['reset'] ) { $memory['context_epoch'] = min( 1000000000, (int) ( $memory['context_epoch'] ?? 0 ) + 1 ); }
        $topic = $plan['topic'];
        if ( in_array( $plan['kind'], array( 'service', 'repair', 'clarify' ), true ) ) {
            if ( 'service' === $plan['kind'] ) {
                $issue = $memory['last_issue'] ?? array();
                if ( in_array( $issue['code'] ?? '', array( 'inference_timeout', 'upstream_timeout' ), true ) ) {
                    $seconds = ! empty( $issue['timeout_ms'] ) ? round( $issue['timeout_ms'] / 1000, 1 ) : 0;
                    $answer = $bn ? 'আগের অনুরোধে নির্ধারিত সময়ের মধ্যে AI-এর সম্পূর্ণ উত্তর ফেরেনি।' : 'The previous request did not return a complete AI answer within its time limit.';
                    if ( $seconds ) { $answer .= $bn ? ' ওই অনুরোধের সময়সীমা ছিল ' . $seconds . ' সেকেন্ড।' : ' That request had a ' . $seconds . '-second limit.'; }
                    $answer .= $bn ? ' মডেল ব্যস্ত ছিল নাকি অন্য বিলম্ব হয়েছে, এই চ্যাটের তথ্য দিয়ে তা নিশ্চিত করা যাচ্ছে না।' : 'This chat cannot establish whether model load or another delay caused it.';
                } else { $answer = $bn ? 'এই চ্যাটে সাম্প্রতিক timeout-এর যাচাইযোগ্য বিস্তারিত নেই। প্রশাসক Diagnostics-এ সংশ্লিষ্ট অনুরোধের error code ও সময়সীমা দেখতে পারেন।' : 'This chat has no verified details of a recent timeout. An administrator can inspect the request error and time limit in Diagnostics.'; }
                $kind = 'service';
            } elseif ( 'repair' === $plan['kind'] ) {
                $answer = $bn ? 'বুঝেছি, আপনি আগের উত্তরের ভুল বা অপ্রাসঙ্গিকতা ধরিয়ে দিচ্ছেন। আগের AI উত্তরকে ধরে আর এগোব না; নতুন করে উত্তর দিতে সঠিক উৎস মিলিয়ে নিতে হবে।' : 'I understand you are flagging a wrong or off-topic answer. I have reset the answer context; the previous AI answer will not be reused to justify a new one.';
                $kind = 'repair';
            } else {
                $answer = $bn ? 'শিশু নির্যাতন বলতে শারীরিক শাস্তি বা প্রহার, যৌন নির্যাতন, মানসিক নির্যাতন, নাকি অবহেলার কথা জানতে চান?' : 'Do you mean physical punishment or beating, sexual abuse, emotional abuse, or neglect of children?';
                $kind = 'clarification';
            }
            $data = self::answer( $answer, $language, array(), array(), 'none' ); $data['answer_kind'] = $kind;
            SHAI_Runtime::record( 'conversation', $kind, 200, 0, array(), 'info' );
            return self::remember( $memory, $question, $data, 'clarify' === $plan['kind'] ? array() : $memory['matches'], array(), $topic );
        }
        $query = $plan['query'];
        $context = $article ?? SHAI_Search::context( $query, $language, $query, array( 'required' => $plan['required'] ) );
        if ( is_wp_error( $context ) ) { return SHAI_Cloud::active() ? $context : new WP_Error( 'index', 'Index search failed.' ); }
        $retrieval = $context['retrieval'] ?? array();
        $references = SHAI_Search::related_records($context, (bool)$article);
        $matches = SHAI_Search::public_matches($references);
        if ( ! empty( $retrieval['intent']['requires_number'] ) && empty( $retrieval['has_requested_cue'] ) ) {
            $answer = $bn ? 'পাওয়া উদ্ধৃতি থেকে নির্দিষ্ট সংখ্যাটির সমর্থন পাইনি। তাই অনুমান করে সংখ্যা বলছি না।' : 'I could not find support for a specific number in the retrieved passages, so I will not guess.';
            $data = self::answer( $answer, $language, array(), $matches, $matches ? 'related' : 'none' );
            $data['answer_kind'] = 'retrieval_limit';
            SHAI_Runtime::record( 'retrieval', 'count_support_not_found', 200, 0, array(), 'info' );
            return self::remember( $memory, $question, $data, $references, array(), $topic );
        }
        if ( ! $context['items'] ) {
            SHAI_Runtime::record( 'retrieval', 'no_match', 200, 0, array(), 'info' );
            $data = self::answer( $bn ? 'সূচিবদ্ধ লেখায় পর্যাপ্ত তথ্য পাইনি। প্রশ্নটি আরও নির্দিষ্ট করুন।' : 'I did not find enough information in the indexed articles. Please make the question more specific.', $language, array(), $matches, $matches ? 'related' : 'none' );
            $data['answer_kind'] = 'no_match';
            return self::remember( $memory, $question, $data, $references, array(), $topic );
        }
        $history = self::model_history( $memory['turns'], (int) ( $memory['context_epoch'] ?? 0 ) );
        $ask = $effective_question;
        if ('correction' === $plan['kind']) { $ask = $query; }
        elseif ('followup' === $plan['kind']) { $ask = $bn ? "বর্তমান অনুরোধ: $question\nআগের বিষয়: $topic" : "Current request: $question\nPrevious topic: $topic"; }
        // Follow-ups can combine two fields; keep the Worker character limit as well as its byte limit.
        $ask = preg_replace('/\A(.{1,2000}).*\z/us', '$1', $ask) ?? $effective_question;
        $request=array('question'=>SHAI_Text::cut($ask,8000),'language'=>$language,'context'=>$context['items'],'history'=>$retry?array():$history['messages'],'_chat_mode'=>$mode);
        if($article){$request['history']=array();$request['_article_scope']=preg_match('/review|রিভিউ|পর্যালোচনা/iu',$effective_question)?'review':'answer';}
        if ( $lease && self::key() && SHAI_Cloud::active() && empty( SHAI_Cloud::settings()['proxy_inference'] ) && ! SHAI_Config::get( 'retry_once' ) && ! SHAI_Config::get( 'fallback_model' ) &&
            ( $_POST['edge_dispatch'] ?? '' ) === '1' ) {
            $pending = compact( 'memory', 'question', 'language', 'references', 'topic', 'context' );
            $result = self::prepare_edge( $request, $pending, $lease );
            if ( ! is_wp_error( $result ) ) { return $result; }
        } else {
            $result = self::infer( $request );
        }
        return self::complete_turn( $result, $memory, $question, $language, $references, $topic, $context );
    }

    private static function complete_turn( $result, $memory, $question, $language, $references, $topic, $context ) {
        $bn = 'bn' === $language;
        if ( SHAI_Cloud::active() ) { SHAI_Cloud::reset_references(); }
        $matches = SHAI_Search::public_matches($references);
        $sources = array();
        if ( ! is_wp_error( $result ) ) {
            $too_long = strlen( $result['answer'] ) > (int) SHAI_Config::get( 'response_length' );
            $cited = $too_long ? array( 'sources' => array(), 'answer' => '' ) : SHAI_Search::cited( $result['answer'], $context['records'], SHAI_Search::public_matches($context['matches']) );
            $sources = $cited['sources'];
            SHAI_Runtime::finalize( $result['_event'] ?? '', (bool) $sources, $too_long ? 'incomplete_output' : 'citation_rejected' );
            if ( $too_long ) { $result = new WP_Error( 'incomplete_output', 'Output byte limit reached.' ); }
        }
        if ( $sources ) {
            $cited_posts = array_fill_keys(array_column($sources, 'post_id'), true);
            foreach ($context['matches'] as $match) {
                if (isset($cited_posts[$match['post_id']])) { $references[] = $match; }
            }
            $references = array_values(array_column($references, null, 'post_id'));
            $data = self::answer( $cited['answer'], $language, $sources, array(), 'cited' );
            unset( $memory['last_issue'] );
        } else {
            $code = is_wp_error( $result ) ? $result->get_error_code() : 'citation_missing';
            $messages = array(
                'gateway_configuration' => array('AI Gateway-এর সংযোগ, মডেলের সেটিংস বা billing যাচাই প্রয়োজন। প্রশাসককে জানান।','AI Gateway connection, model settings or billing need checking. Contact the administrator.'),
                'upstream_configuration' => array('নির্বাচিত AI মডেলের সংযোগ বা ব্যবহারাধিকার যাচাই প্রয়োজন। প্রশাসককে জানান।','The selected AI model connection or access needs checking. Contact the administrator.'),
                'upstream_failure' => array('AI সেবা এবার উত্তর দিতে পারেনি। একটু পরে আবার চেষ্টা করুন।','The AI service could not answer this time. Please try again shortly.'),
                'incomplete_output' => array( 'উত্তরটি নির্ধারিত সীমার মধ্যে সম্পূর্ণ হয়নি। সংক্ষিপ্ত মোড বেছে নিন বা প্রশ্নের পরিসর ছোট করুন।', 'The answer did not complete within its limits. Try Short mode or narrow the question.' ),
                'quota_exhausted' => array( 'AI ব্যবহারের কোটা শেষ। পরে চেষ্টা করুন।', 'The AI quota is exhausted. Try again later.' ),
                'capacity' => array( 'AI সেবা ব্যস্ত। পরে চেষ্টা করুন।', 'The AI service is busy. Try again later.' ),
                'upstream_timeout' => array( 'AI উত্তর দেওয়ার সময়সীমা পেরিয়েছে।', 'The AI request timed out.' ),
                'inference_timeout' => array( 'AI উত্তর দেওয়ার সময়সীমা পেরিয়েছে।', 'The AI request timed out.' ),
                'personal_limit' => array( 'আজকের ব্যক্তিগত AI সীমা শেষ। সম্পর্কিত লেখাগুলো পড়তে পারেন।', 'Your daily AI limit is reached. You can still read the related articles.' ),
                'monthly_limit' => array( 'এই মাসের সাইটের AI সীমা শেষ।', 'The site monthly AI limit is reached.' ),
                'site_limit' => array( 'আজকের সাইটের AI সীমা শেষ। সম্পর্কিত লেখাগুলো নিচে আছে।', 'The site daily AI limit is reached. Related articles are below.' ),
                'worker_version' => array( 'AI সংযোগে সামঞ্জস্যপূর্ণ Worker আপডেট প্রয়োজন।', 'The AI connection requires a compatible Worker update.' ),
                'model_not_allowed' => array( 'নির্বাচিত AI মডেলটি এই Worker-এ চালু নেই। প্রশাসককে জানান।', 'The selected AI model is not enabled on this Worker. Contact the administrator.' ),
                'paid_model_disabled' => array( 'এই AI মডেলের paid access অনুমোদিত হয়নি। প্রশাসককে জানান।', 'Paid access has not been enabled for this AI model. Contact the administrator.' ),
            );
            $pair = $messages[ $code ] ?? array( 'উৎস মিলিয়ে নির্ভরযোগ্য উত্তর দিতে পারছি না। সম্পর্কিত লেখাগুলো নিচে দেখতে পারেন।', 'I could not verify an answer against the sources. You can read the related articles below.' );
            if ( ! $matches && ! isset( $messages[ $code ] ) ) { $pair = array( 'এই প্রশ্নের উত্তর দেওয়ার মতো প্রাসঙ্গিক লেখা পাইনি। প্রশ্নটি আরেকটু নির্দিষ্ট করে বলবেন?', 'I did not find relevant articles to answer this. Could you make the question a little more specific?' ); }
            $data = self::answer( $pair[ $bn ? 0 : 1 ], $language, array(), $matches, $matches ? 'related' : 'uncited' );
            $data['answer_kind'] = 'inference_failure';
            $diagnostic = is_wp_error( $result ) ? ( $result->get_error_data()['diagnostic'] ?? array() ) : array();
            $data['error_code']=$code;
            $data['diagnostic']=$diagnostic;
            $memory['last_issue'] = array( 'code' => $code, 'timeout_ms' => min( 40000, max( 0, (int) ( $diagnostic['timeout_ms'] ?? 0 ) ) ) );
        }
        $used = array();
        foreach ( $sources as $source ) { $used[] = array( 'id' => $source['id'], 'post_id' => $context['records'][ $source['id'] ]['post_id'], 'chunk_id' => $context['records'][ $source['id'] ]['chunk_id'] ?? 0, 'heading' => $source['heading'], 'excerpt' => $source['excerpt'] ?? '' ); }
        return self::remember( $memory, $question, $data, $references, $used, $topic );
    }

    private static function answer( $answer, $language, $sources, $matches, $state ) {
        return array( 'answer' => $answer, 'language' => $language, 'sources' => $sources, 'related' => array_values( $matches ), 'sources_state' => $state );
    }

    private static function remember( $memory, $question, $data, $matches, $sources, $topic ) {
        $hints=array();
        if(class_exists('SHAI_Article_Hints')&&!in_array($data['answer_kind']??'',array('service','repair','clarification'),true)){
            $hints=array_values(SHAI_Article_Hints::records($topic?:$question,$data['language']));
            $data['suggestions']=array_values(SHAI_Search::public_matches($hints));
        }
        if(class_exists('SHAI_Review_Log'))$data['review_recorded']=SHAI_Review_Log::capture($question,$data);
        if ( class_exists( 'SHAI_Quality' ) ) { $data = SHAI_Quality::attach( $question, $data, $matches, $sources ); }
        $saved = $data;
        unset( $saved['sources'], $saved['related'], $saved['suggestions'] );
        unset( $saved['feedback']['context'] );
        $references = array_map( static function ( $match ) {
            $match['heading'] = SHAI_Text::cut( $match['heading'], 900 );
            $match['excerpt'] = '';
            return $match;
        }, $matches );
        $memory['turns'][] = array( 'question' => $question, 'data' => $saved, 'matches' => $references, 'sources' => $sources, 'hints'=>$hints, 'context_epoch' => (int) ( $memory['context_epoch'] ?? 0 ) );
        if ( SHAI_Chat_State::is_related_request( $question ) ) {
            $memory['turns'][ count( $memory['turns'] ) - 1 ]['link_only'] = true;
        }
        $memory['matches'] = $matches; $memory['topic'] = $topic;
        $memory['history_omitted'] = false;
        $omitted = (bool) self::save( $memory );
        $stored = self::memory();
        $context = self::model_history( $stored['turns'] );
        $data['memory'] = array( 'stored' => ! $omitted, 'context' => 'cited' === $data['sources_state'] ? $context['state'] : 'not_used', 'transcript_trimmed' => ! empty( $stored['transcript_trimmed'] ) );
        $data['memory_limited'] = $omitted || ( 'cited' === $data['sources_state'] && 'omitted' === $context['state'] );
        $data['expires'] = $stored['until'] ?? 0;
        $data['server_time'] = time();
        return $data;
    }

    private static function chat_url() {
        return SHAI_Cloud::active() ? ( SHAI_Cloud::settings()['url'] ?? '' ) . '/chat' : get_option( 'shongshoy_ai_worker_url', '' );
    }

    private static function options( $payload, $remaining, $retry = false ) {
        $options = SHAI_Config::worker_options();
        $scope = $payload['_article_scope'] ?? '';
        if ( $scope ) {
            $prompt = 'Use ONLY the supplied article. Identify its title; do not generalize to the website or claim external fact checking. No irrelevant offense warnings. ';
            if ( $scope === 'review' ) { $prompt .= 'Review its central claims, reasoning, evidence boundaries, strengths and weaknesses. '; }
            $options['rag_prompt'] = SHAI_Text::cut( $prompt . $options['rag_prompt'], 2000 );
        }
        if ( $retry ) { $options['rag_prompt'] = SHAI_Text::cut( 'Use exact inline source markers for supported claims. Do not add unsupported detail. ' . $options['rag_prompt'], 2000 ); }
        $options['timeout'] = min( (int) $options['timeout'], max( 5, (int) $remaining - 3 ) );
        return SHAI_Config::chat_options( $options, $payload['_chat_mode'] ?? '' );
    }

    private static function dispatch_key() {
        $key = self::key();
        return $key ? str_replace( 'shai_turn_', 'shai_dispatch_', $key ) : '';
    }

    private static function prepare_edge( $payload, $pending, $request_lease ) {
        $model = SHAI_Models::get( SHAI_Config::get( 'model' ) );
        if ( ! $model || ( $model['paid'] && ! SHAI_Config::get( 'allow_paid_models' ) ) ) {
            return new WP_Error( 'configuration', 'The selected model is not permitted by the current settings.' );
        }
        $lease = SHAI_Runtime::reserve( wp_get_current_user() );
        if ( is_wp_error( $lease ) ) { return $lease; }
        $accepted = false;
        try {
            $id = bin2hex( random_bytes( 16 ) );
            $payload['options'] = self::options( $payload, 40 );
            unset( $payload['_article_scope'], $payload['_chat_mode'] );
            $ticket = SHAI_Cloud::request( 'prepare', array( 'id' => $id, 'payload' => $payload ) );
            if ( is_wp_error( $ticket ) || ( $ticket['id'] ?? '' ) !== $id || ! is_int( $ticket['expires'] ?? null ) ||
                ! preg_match( '/^[a-f0-9]{64}$/D', $ticket['signature'] ?? '' ) || ! is_string( $ticket['sealed'] ?? null ) || strlen( $ticket['sealed'] ) > 81000 ) {
                return new WP_Error( 'upstream_failure', 'The Worker could not prepare inference.' );
            }
            $pending += array( 'id' => $id, 'request_lease' => $request_lease, 'inference_lease' => $lease,
                'model' => $payload['options']['model'], 'consent' => SHAI_Review_Log::ticket(), 'expires' => time() + 70,
                'fingerprint' => self::connection_fingerprint() );
            if ( ! set_transient( self::dispatch_key(), $pending, 70 ) ) { return new WP_Error( 'configuration', 'The request state could not be saved.' ); }
            $accepted = true;
            $ticket['url'] = SHAI_Cloud::settings()['url'] . '/v1/dispatch';
            return array( 'dispatch' => $ticket );
        } finally {
            if ( ! $accepted ) { SHAI_Runtime::release( $lease ); }
        }
    }

    public static function finish_edge() {
        self::guard();
        if ( ! SHAI_Cloud::active() || SHAI_Cloud::processing_paused() ) { self::error( 'unavailable' ); }
        $posted = static function ( $name ) { return is_string( $_POST[ $name ] ?? null ) ? wp_unslash( $_POST[ $name ] ) : ''; };
        $id = $posted( 'id' );
        $status = (int) $posted( 'status' );
        $wire = $posted( 'result' );
        $proof = $posted( 'proof' );
        $secret = SHAI_Cloud::secret();
        if ( ! $secret || ! self::dispatch_key() || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) || $status < 200 || $status > 599 ||
            strlen( $wire ) > 100000 || ! preg_match( '/^[a-f0-9]{64}$/D', $proof ) ||
            ! hash_equals( hash_hmac( 'sha256', "result\n$id\n$status\n$wire", $secret ), $proof ) ) {
            self::error( 'access', 403 );
        }
        $pending = SHAI_Runtime::lock( static function () use ( $id ) {
            $key = self::dispatch_key();
            if ( ! wp_using_ext_object_cache() ) { wp_cache_delete( '_transient_' . $key, 'options' ); }
            $pending = get_transient( $key );
            if ( ! is_array( $pending ) || ( $pending['id'] ?? '' ) !== $id || ( $pending['expires'] ?? 0 ) < time() ) { return false; }
            if ( ! delete_transient( $key ) ) { return false; }
            return $pending;
        } );
        if ( ! is_array( $pending ) ) { self::error( 'access', 403 ); }
        try {
            if ( $pending['fingerprint'] !== self::connection_fingerprint() ) {
                $result = new WP_Error( 'configuration', 'The AI settings changed during inference.' );
            } else {
                $result = self::parse( array( 'body' => $wire, 'response' => array( 'code' => $status ),
                    'headers' => array( 'content-type' => 'application/json' ) ) );
                $result = self::validate_answer( $result, $pending['model'], true );
            }
            $meta = is_wp_error( $result ) ? ( $result->get_error_data()['diagnostic'] ?? array() ) : $result['diagnostic'];
            $event = SHAI_Runtime::record( 'inference', is_wp_error( $result ) ? $result->get_error_code() : 'ok', $status,
                (int) ( $meta['duration_ms'] ?? 0 ), $meta, is_wp_error( $result ) ? 'related' : 'pending' );
            if ( ! is_wp_error( $result ) ) { $result['_event'] = $event; }
            SHAI_Review_Log::resume( $pending['consent'] );
            $_POST['review_record'] = $pending['consent'] ? '1' : '0';
            $data = self::complete_turn( $result, $pending['memory'], $pending['question'], $pending['language'], $pending['references'], $pending['topic'], $pending['context'] );
        } catch ( Throwable $error ) {
            $data = new WP_Error( 'internal_failure', 'Chat could not complete.' );
        } finally {
            SHAI_Runtime::release( $pending['inference_lease'] );
            SHAI_Runtime::release( $pending['request_lease'] );
        }
        if ( is_wp_error( $data ) ) { self::error( $data->get_error_code(), 503, $pending['language'] ); }
        wp_send_json_success( $data );
    }

    private static function validate_answer( $result, $model, $rag ) {
        if ( ! is_wp_error( $result ) && ( ! is_string( $result['answer'] ?? null ) || ( $result['diagnostic']['worker_version'] ?? '' ) !== self::WORKER_VERSION ||
            ( $result['diagnostic']['model'] ?? '' ) !== $model || ( $rag && 1 !== ( $result['rag_version'] ?? null ) ) ) ) {
            return new WP_Error( 'worker_version', 'Worker answer protocol or selected model mismatch.' );
        }
        return $result;
    }

    public static function connection_fingerprint() {
        return hash_hmac( 'sha256', SHAI_Search::json( SHAI_Config::worker_options() ) . '|' . SHAI_Config::get( 'fallback_model' ) . '|' . self::chat_url() . '|' . get_option( 'shongshoy_ai_api_secret', '' ) . '|' . SHAI_Config::get( 'model' ) . '|' . (int) SHAI_Config::get( 'allow_paid_models' ) . '|' . self::WORKER_VERSION, wp_salt( 'auth' ) );
    }

    public static function health_snapshot() {
        $health = get_option( 'shai_worker_health', array() );
        if ( ( $health['config'] ?? '' ) !== self::connection_fingerprint() ) { return array( 'ok' => false, 'code' => 'not_tested', 'time' => 0, 'inference_tested' => false ); }
        $health['effective_timeout_ms'] = min( (int) SHAI_Config::get( 'timeout' ) * 1000, (int) ( $health['timeout_ms'] ?? 40000 ) );
        return $health;
    }

    public static function health() {
        $url = preg_replace( '~/chat$~', '/health', self::chat_url() );
        $result = wp_safe_remote_get( $url, array( 'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 16000, 'headers' => array( 'Authorization' => 'Bearer ' . get_option( 'shongshoy_ai_api_secret', '' ), 'Accept' => 'application/json' ) ) );
        $parsed = self::parse( $result );
        if ( ! is_wp_error( $parsed ) && ( $parsed['diagnostic']['worker_version'] ?? '' ) !== self::WORKER_VERSION ) { $parsed = new WP_Error( 'worker_version', 'Deploy the matching 0.6.0 Worker before using this release.' ); }
        $supported = ! is_wp_error( $parsed ) && is_array( $parsed['supported_models'] ?? null ) ? array_values( array_intersect( array_keys( SHAI_Models::all() ), array_filter( $parsed['supported_models'], 'is_string' ) ) ) : array();
        if(!is_wp_error($parsed)&&strpos(SHAI_Config::get('model'),'openai/')===0&&empty($parsed['gateway_configured']))$parsed=new WP_Error('gateway_configuration','Configure AI_GATEWAY_ID and billing on the Worker gateway.');
        if ( ! is_wp_error( $parsed ) && ! in_array( SHAI_Config::get( 'model' ), $supported, true ) ) { $parsed = new WP_Error( 'model_not_allowed', 'The selected model is not enabled on this Worker.' ); }
        $safe = is_wp_error( $parsed ) ? array( 'ok' => false, 'code' => $parsed->get_error_code(), 'time' => time() ) : array( 'ok' => true, 'model' => SHAI_Config::get( 'model' ), 'supported_models' => $supported, 'worker_version' => $parsed['diagnostic']['worker_version'], 'time' => time(), 'inference_tested' => false, 'max_output_tokens' => (int) ( $parsed['max_output_tokens'] ?? 0 ), 'timeout_ms' => (int) ( $parsed['timeout_ms'] ?? 0 ) );
        $safe['config'] = self::connection_fingerprint();
        $safe['effective_timeout_ms'] = min( (int) SHAI_Config::get( 'timeout' ) * 1000, (int) ( $safe['timeout_ms'] ?? 40000 ) );
        update_option( 'shai_worker_health', $safe, false );
        return $safe;
    }

    public static function parse( $response ) {
        if ( is_wp_error( $response ) ) { return new WP_Error( 'upstream_timeout', 'Worker connection failed or timed out.' ); }
        $status = wp_remote_retrieve_response_code( $response );
        $type = wp_remote_retrieve_header( $response, 'content-type' );
        if ( ! is_string( $type ) || ! preg_match( '~^application/(?:json|[a-z0-9.+-]+\+json)(?:\s*;|$)~i', trim( $type ) ) ) { return new WP_Error( 'non_json', 'Worker returned a non-JSON response.', array( 'status' => $status ) ); }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) ) { return new WP_Error( 'invalid_json', 'Worker returned invalid JSON.', array( 'status' => $status ) ); }
        $diagnostic = array();
        foreach ( array( 'finish', 'stage', 'reference', 'worker_version', 'model', 'duration_ms', 'input_tokens', 'output_tokens', 'provider_code', 'valid_citations', 'invalid_citations', 'output_bytes', 'timeout_ms', 'response_byte_limit', 'output_token_limit' ) as $key ) {
            if ( isset( $data['diagnostic'][ $key ] ) && is_scalar( $data['diagnostic'][ $key ] ) ) {
                $diagnostic[ $key ] = in_array( $key, array( 'input_tokens', 'output_tokens', 'duration_ms', 'provider_code', 'valid_citations', 'invalid_citations', 'output_bytes', 'timeout_ms', 'response_byte_limit', 'output_token_limit' ), true ) ? max( 0, (int) $data['diagnostic'][ $key ] ) : substr( preg_replace( '/[^a-zA-Z0-9_.@\/-]/', '', (string) $data['diagnostic'][ $key ] ), 0, 100 );
            }
        }
        if ( 200 !== (int) $status || true !== ( $data['success'] ?? false ) ) {
            $allowed = array( 'incomplete_output', 'empty_output', 'citation_missing', 'citation_invalid', 'quota_exhausted', 'capacity', 'inference_timeout', 'upstream_timeout', 'upstream_configuration', 'upstream_failure', 'invalid_request', 'auth_failed', 'worker_configuration', 'model_not_allowed', 'paid_model_disabled' );
            $code = in_array( $data['code'] ?? '', $allowed, true ) ? $data['code'] : ( 429 === (int) $status ? 'capacity' : ( 504 === (int) $status ? 'upstream_timeout' : 'upstream_failure' ) );
            if(($data['code']??'')==='gateway_configuration')$code='gateway_configuration';
            return new WP_Error( $code, 'Worker did not complete the request.', array( 'status' => (int) $status, 'diagnostic' => $diagnostic, 'retryable' => true === ( $data['retryable'] ?? false ) ) );
        }
        $data['diagnostic'] = $diagnostic;
        return $data;
    }

    public static function infer( $payload ) {
        if ( SHAI_Cloud::processing_paused() ) { return new WP_Error( 'unavailable', 'AI processing is paused.' ); }
        $mode = $payload['_chat_mode'] ?? '';
        $model = SHAI_Models::get( SHAI_Config::get( 'model' ) );
        if ( ! $model || ( $model['paid'] && ! SHAI_Config::get( 'allow_paid_models' ) ) ) { return new WP_Error( 'configuration', 'The selected model is not permitted by the current settings.' ); }
        if ( ! get_option( 'shongshoy_ai_api_secret', '' ) || ! self::chat_url() ) {
            SHAI_Runtime::record( 'configuration', 'connection_not_configured', 503 );
            return new WP_Error( 'configuration', 'AI connection is not configured.' );
        }
        $user = wp_get_current_user();
        try { $lease = SHAI_Runtime::reserve( $user ); }
        catch ( Throwable $error ) { $lease = new WP_Error( 'configuration', 'Usage accounting could not reserve this request.' ); }
        if ( is_wp_error( $lease ) ) { return $lease; }
        $started = microtime( true );
        $fallback_id = SHAI_Cloud::active() ? SHAI_Config::get( 'fallback_model' ) : '';
        $fallback_model = SHAI_Models::get( $fallback_id );
        $result = null;
        try {
            for ( $attempt = 0; $attempt < 2; ++$attempt ) {
                $remaining = 40 - ( microtime( true ) - $started );
                $use_fallback = false;
                if ( $attempt ) {
                    if ( $remaining < 8 || ! is_wp_error( $result ) ) { break; }
                    $code = $result->get_error_code();
                    $use_fallback = $fallback_model && ( ! $fallback_model['paid'] || SHAI_Config::get( 'allow_paid_models' ) ) &&
                        in_array( $code, array( 'capacity', 'upstream_failure', 'upstream_configuration', 'gateway_configuration', 'model_not_allowed' ), true );
                    $retry_citation = SHAI_Config::get( 'retry_once' ) &&
                        in_array( $code, array( 'incomplete_output', 'citation_missing', 'citation_invalid' ), true ) &&
                        ! empty( $result->get_error_data()['retryable'] ) && ! ( $mode === 'research' && $code === 'incomplete_output' );
                    if ( ! $use_fallback && ! $retry_citation ) { break; }
                    $again = SHAI_Runtime::reserve( $user, $lease );
                    if ( is_wp_error( $again ) ) { break; }
                }
                $options = self::options( $payload, $remaining, (bool) $attempt && ! $use_fallback );
                if ( $use_fallback ) { $options['model'] = $fallback_id; }
                $body = $payload;
                unset( $body['_article_scope'], $body['_chat_mode'] );
                $body['options'] = $options;
                $begin = microtime( true );
                $result = self::parse( wp_safe_remote_post( self::chat_url(), array(
                    'timeout' => $options['timeout'] + 3, 'redirection' => 0, 'limit_response_size' => 100000,
                    'headers' => array( 'Authorization' => 'Bearer ' . get_option( 'shongshoy_ai_api_secret', '' ), 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
                    'body' => SHAI_Search::json( $body ),
                ) ) );
                $result = self::validate_answer( $result, $options['model'], isset( $payload['context'] ) );
                $meta = is_wp_error( $result ) ? ( $result->get_error_data()['diagnostic'] ?? array() ) : ( $result['diagnostic'] ?? array() );
                $event = SHAI_Runtime::record( 'inference', is_wp_error( $result ) ? $result->get_error_code() : 'ok', is_wp_error( $result ) ? ( $result->get_error_data()['status'] ?? 0 ) : 200, (int) ( 1000 * ( microtime( true ) - $begin ) ), $meta, is_wp_error( $result ) ? 'related' : ( isset( $payload['context'] ) ? 'pending' : 'success' ) );
                if ( ! is_wp_error( $result ) ) { $result['_event'] = $event; }
                if ( ! is_wp_error( $result ) ) { break; }
            }
        } catch ( Throwable $error ) {
            SHAI_Runtime::record( 'inference', 'internal_failure' );
            $result = new WP_Error( 'internal_failure', 'AI processing could not complete.' );
        } finally {
            SHAI_Runtime::release( $lease );
            SHAI_Runtime::cleanup();
        }
        return $result;
    }
}
