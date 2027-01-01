<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Config {
    const MAX_SITE_REQUESTS = 1000000;
    const OPTION = 'shai_config_030';
    const MODEL = '@cf/google/gemma-4-26b-a4b-it';

    public static function defaults() {
        return array(
            'roles' => array( 'administrator', 'subscriber' ), 'role_limits' => array(),
            'guest_enabled'=>0,'guest_daily'=>3,'guest_site_daily'=>20,'guest_minute'=>3,
            'minute_limit' => 6, 'simultaneous' => 3, 'question_length' => 1000,
            'response_length' => 16000, 'history_bytes' => 8000, 'history_turns' => 5,
            'session_minutes' => 30, 'counter_days' => 2, 'log_days' => 7, 'statistics' => 1,
            'post_types' => null, 'paused' => 0, 'chunks' => 4, 'context_bytes' => 12000,
            'min_score' => 2, 'title_weight' => 2, 'heading_weight' => 1.5,
            'phrase_weight' => 24, 'reference_weight' => 70, 'language_bonus' => 1.25,
            'deduplicate' => 1, 'fresh_only' => 1, 'model' => self::MODEL, 'fallback_model' => '',
            'timeout' => 30, 'output_tokens' => 1200, 'temperature' => 0.2, 'retry_once' => 0,
            'allow_external_ai' => 0, 'external_members' => 0, 'enable_openrouter' => 0, 'enable_groq' => 0,
            'answer_style' => 'auto', 'allow_paid_models' => 0, 'reasoning_effort' => 'low', 'gpt_token_budget' => 8192,
            'system_prompt' => '', 'rag_prompt' => '', 'bn_prompt' => '', 'en_prompt' => '',
            'width' => 434, 'height' => 584, 'theme' => 'light', 'available' => 1,
            'notice_bn' => 'AI চ্যাট সাময়িকভাবে বন্ধ আছে।', 'notice_en' => 'AI chat is temporarily unavailable.',
            'login_bn' => 'প্রশ্ন করতে আপনার অ্যাকাউন্টে লগইন করুন।', 'login_en' => 'Sign in to your account to ask a question.',
            'related_bn' => 'সম্পর্কিত লেখা', 'related_en' => 'Related Articles', 'citation_style' => 'expanded',
            'feedback' => 1, 'feedback_text' => 1, 'verified_retrieval' => 1, 'verified_weight' => 0.1,
            'feedback_days' => 30, 'pending_days' => 60, 'quality_analytics' => 1, 'freshness_checks' => 1,
        );
    }

    public static function all() {
        $saved = get_option( self::OPTION, array() );
        $config = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
        if ( ! array_key_exists( 'context_bytes', (array) $saved ) ) {
            $config['context_bytes'] = (int) get_option( 'shai_rag_context_bytes', 12000 );
            $config['chunks'] = (int) get_option( 'shai_rag_max_chunks', 4 );
        }
        return $config;
    }

    public static function get( $key ) {
        return self::all()[ $key ] ?? null;
    }

    public static function save( $input ) {
        $current = self::all();
        $bounds = array(
            'guest_daily'=>array(1,100),'guest_site_daily'=>array(1,self::MAX_SITE_REQUESTS),'guest_minute'=>array(1,20),
            'minute_limit' => array( 1, 60 ), 'simultaneous' => array( 1, 10 ), 'question_length' => array( 100, 2000 ),
            'response_length' => array( 1000, 24000 ), 'history_bytes' => array( 1000, 12000 ), 'history_turns' => array( 1, 10 ),
            'session_minutes' => array( 5, 60 ), 'counter_days' => array( 1, 7 ), 'log_days' => array( 1, 30 ),
            'chunks' => array( 1, 8 ), 'context_bytes' => array( 4096, 20000 ), 'min_score' => array( 0, 100 ),
            'title_weight' => array( 0, 10 ), 'heading_weight' => array( 0, 10 ), 'phrase_weight' => array( 0, 100 ),
            'reference_weight' => array( 0, 200 ), 'language_bonus' => array( 1, 2 ),
            'timeout' => array( 5, 40 ), 'output_tokens' => array( 128, 2048 ), 'temperature' => array( 0, 1 ),
            'width' => array( 300, 640 ), 'height' => array( 360, 800 ),
            'verified_weight' => array( 0, 0.2 ), 'feedback_days' => array( 1, 90 ), 'pending_days' => array( 1, 180 ),
        );
        foreach ( $input as $key => $value ) {
            if ( 'reasoning_effort' === $key ) { if ( ! in_array( $value, array( 'low', 'medium', 'high' ), true ) ) { return new WP_Error( 'setting', 'Invalid reasoning effort.' ); } $current[$key] = $value; continue; }
            if ( 'gpt_token_budget' === $key ) { if ( ! is_scalar($value) || ! is_numeric($value) ) { return new WP_Error('setting','Invalid GPT budget.'); } $current[$key] = max(1024,min(16384,(int)$value)); continue; }
            if ( isset( $bounds[ $key ] ) ) {
                if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
                    return new WP_Error( 'setting', 'Invalid numeric setting: ' . $key );
                }
                $current[ $key ] = max( $bounds[ $key ][0], min( $bounds[ $key ][1], (float) $value ) );
                if ( ! in_array( $key, array( 'temperature', 'title_weight', 'heading_weight', 'language_bonus', 'verified_weight' ), true ) ) { $current[ $key ] = (int) $current[ $key ]; }
            } elseif ( in_array( $key, array( 'allow_external_ai', 'external_members', 'enable_openrouter', 'enable_groq', 'guest_enabled', 'statistics', 'paused', 'deduplicate', 'fresh_only', 'retry_once', 'available', 'feedback', 'feedback_text', 'verified_retrieval', 'quality_analytics', 'freshness_checks', 'allow_paid_models' ), true ) ) {
                if ( ! is_scalar( $value ) ) { return new WP_Error( 'setting', 'Invalid checkbox setting.' ); }
                $current[ $key ] = '1' === (string) $value ? 1 : 0;
            } elseif ( 'roles' === $key ) {
                if ( count( array_filter( (array) $value, 'is_scalar' ) ) !== count( (array) $value ) ) { return new WP_Error( 'setting', 'Invalid role list.' ); }
                $current[ $key ] = array_values( array_intersect( array_keys( wp_roles()->roles ), array_map( 'sanitize_key', (array) $value ) ) );
            } elseif ( 'role_limits' === $key ) {
                $current[ $key ] = array();
                foreach ( (array) $value as $role => $limit ) {
                    if ( isset( wp_roles()->roles[ $role ] ) && is_scalar( $limit ) && '' !== $limit ) {
                        $current[ $key ][ $role ] = max( 1, min( 10000, (int) $limit ) );
                    }
                }
            } elseif ( 'post_types' === $key ) {
                if ( count( array_filter( (array) $value, 'is_scalar' ) ) !== count( (array) $value ) ) { return new WP_Error( 'setting', 'Invalid post-type list.' ); }
                $public = array_keys( get_post_types( array( 'public' => true ), 'objects' ) );
                $current[ $key ] = array_values( array_intersect( $public, array_map( 'sanitize_key', (array) $value ) ) );
                // Store exclusions so future public types are automatically included.
                $current['excluded_types'] = array_values( array_diff( $public, $current[ $key ] ) );
            } elseif ( 'fallback_model' === $key ) {
                if ( '' !== $value && ! SHAI_Models::get( $value ) ) { return new WP_Error( 'fallback_model', 'Choose a supported fallback model.' ); }
                $current[ $key ] = $value;
            } elseif ( 'model' === $key ) {
                if ( ! SHAI_Models::get( $value ) ) {
                    return new WP_Error( 'model', 'Choose a supported text model from the model catalog.' );
                }
                $current[ $key ] = $value;
            } elseif ( 'answer_style' === $key ) {
                if ( ! in_array( $value, array( 'auto', 'concise', 'balanced', 'detailed' ), true ) ) { return new WP_Error( 'setting', 'Invalid answer style.' ); }
                $current[ $key ] = $value;
            } elseif ( in_array( $key, array( 'system_prompt', 'rag_prompt', 'bn_prompt', 'en_prompt' ), true ) ) {
                $current[ $key ] = SHAI_Text::cut( sanitize_textarea_field( is_string( $value ) ? $value : '' ), 2000 );
            } elseif ( in_array( $key, array( 'notice_bn', 'notice_en', 'login_bn', 'login_en', 'related_bn', 'related_en' ), true ) ) {
                $current[ $key ] = SHAI_Text::cut( sanitize_text_field( is_string( $value ) ? $value : '' ), 500 );
            } elseif ( 'theme' === $key && in_array( $value, array( 'light', 'dark', 'auto' ), true ) ) {
                $current[ $key ] = $value;
            } elseif ( 'citation_style' === $key && in_array( $value, array( 'expanded', 'compact' ), true ) ) {
                $current[ $key ] = $value;
            }
        }
        $model = SHAI_Models::get( $current['model'] );
        if ( ! $model || ( $model['paid'] && empty( $current['allow_paid_models'] ) ) ) { return new WP_Error( 'model', 'This model requires explicit paid-model permission. Choose a standard model or enable paid access.' ); }
        if ( $current['fallback_model'] ) {
            $fallback = SHAI_Models::get( $current['fallback_model'] );
            if ( ! $fallback || $current['fallback_model'] === $current['model'] || ( $fallback['paid'] && empty( $current['allow_paid_models'] ) ) ) {
                return new WP_Error( 'fallback_model', 'Choose a different permitted fallback model, or disable fallback.' );
            }
        }
        $prompt_bytes = strlen( $current['system_prompt'] . $current['rag_prompt'] ) + max( strlen( $current['bn_prompt'] ), strlen( $current['en_prompt'] ) );
        if ( $current['context_bytes'] + $current['history_bytes'] + 4 * $current['question_length'] + $prompt_bytes + 9000 > 48000 ) {
            return new WP_Error( 'budget', 'Combined context, history, question and prompt limits exceed the Worker prompt budget. Reduce one of the limits.' );
        }
        $before = self::all();
        update_option( self::OPTION, $current, false );
        if ( ( $before['excluded_types'] ?? array() ) !== ( $current['excluded_types'] ?? array() ) ) { SHAI_Cloud::request_rescan(); }
        return true;
    }

    public static function worker_options() {
        $options = array_intersect_key( self::all(), array_flip( array( 'model', 'timeout', 'output_tokens', 'temperature', 'response_length', 'system_prompt', 'rag_prompt', 'bn_prompt', 'en_prompt', 'answer_style', 'allow_paid_models' ) ) );
        $options['allow_paid_models'] = ! empty( $options['allow_paid_models'] );
        $options['reasoning_effort'] = self::get('reasoning_effort');
        $options['gpt_token_budget'] = (int) self::get('gpt_token_budget');
        return $options;
    }

    public static function default_mode() {
        $map = array( 'concise' => 'short', 'detailed' => 'research', 'balanced' => 'auto', 'auto' => 'auto' );
        return $map[ self::get( 'answer_style' ) ] ?? 'auto';
    }

    public static function chat_modes() {
        return array(
            'auto' => array( 'স্বয়ংক্রিয়', 'Auto' ),
            'sentence' => array('এক বাক্যে', 'One sentence'),
            'short' => array('সংক্ষিপ্ত', 'Short'),
            'research' => array('গবেষণাধর্মী', 'Research'),
        );
    }

    public static function chat_mode($value) {
        return is_string($value) && isset(self::chat_modes()[$value]) ? $value : '';
    }

    public static function chat_options($options, $mode) {
        if ( ! self::chat_mode( $mode ) ) $mode = self::default_mode();
        if ( 'auto' === $mode ) {
            $options['answer_style'] = ! empty( $options['dialogue_v2'] ) ? 'auto' : 'balanced';
            return $options;
        }
        // The current Worker already accepts style and trusted editorial instructions.
        $instructions = array(
            'sentence' => 'Use exactly one clear prose sentence, with any inline citations attached to it. No heading, list or second sentence. If evidence is insufficient, say what is missing in one sentence.',
            'short' => 'Answer in 2 to 5 sentences or a short list. Lead with the answer, include only the most useful supporting evidence, and retain essential qualifications.',
            'research' => 'Provide a developed research-style answer when the excerpts support it. Lead with the conclusion, organize the evidence into useful sections, explain why each key piece matters, and identify genuine disagreements or limits. Aim for several substantive paragraphs for complex questions. Do not pad, invent facts, perform external research, or show hidden reasoning.',
        );
        $format = ' Chat format selected in the interface: ' . $instructions[$mode];
        $options['answer_style'] = $mode === 'research' ? 'detailed' : 'concise';
        $options['rag_prompt'] = SHAI_Text::cut($options['rag_prompt'], 2000 - strlen($format)) . $format;
        if ($mode !== 'research') {
            $options['output_tokens'] = min((int)$options['output_tokens'], $mode === 'sentence' ? 384 : 900);
            $options['gpt_token_budget'] = min((int)$options['gpt_token_budget'], $mode === 'sentence' ? 1024 : 2048);
            $options['reasoning_effort'] = 'low';
        }
        return $options;
    }
}
