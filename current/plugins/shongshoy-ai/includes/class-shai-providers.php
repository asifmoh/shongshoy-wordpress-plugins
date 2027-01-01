<?php
/** Optional, single-turn model choices. Credentials exist only on the Worker. */
defined( 'ABSPATH' ) || exit;

final class SHAI_Providers {
    public static function catalog() {
        return array(
            'openrouter/nvidia/nemotron-3.5-lightning:free' => 'OpenRouter · NVIDIA Nemotron 3.5 Lightning',
            'openrouter/nvidia/nemotron-3.5-super-vl:free' => 'OpenRouter · NVIDIA Nemotron 3.5 Super VL',
            'openrouter/openrouter/free' => 'OpenRouter · Free Router (automatic)',
            'openrouter/google/gemma-4-31b-it:free' => 'OpenRouter · Gemma 4 31B',
            'openrouter/z-ai/glm-5.3:free'           => 'OpenRouter · GLM 5.3',
            'groq/openai/gpt-oss-120b'              => 'Groq · GPT-OSS 120B',
            'groq/qwen/qwen3.8-27b'                 => 'Groq · Qwen 3.8 27B',
        );
    }

    public static function available() {
        if ( ! SHAI_Config::get( 'allow_external_ai' ) || ! is_user_logged_in() ) return array();
        if ( ! current_user_can( 'manage_options' ) && ! SHAI_Config::get( 'external_members' ) ) return array();
        $health = SHAI_Service::health_snapshot();
        if ( empty( $health['ok'] ) || empty( $health['dialogue_v2'] ) || empty( $health['external_enabled'] ) ) return array();
        $models = array_intersect_key( self::catalog(), array_flip( (array) ( $health['supported_models'] ?? array() ) ) );
        return array_filter( $models, static function ( $id ) {
            return (bool) SHAI_Config::get( 'enable_' . explode( '/', $id, 2 )[0] );
        }, ARRAY_FILTER_USE_KEY );
    }

    /** Never accept a URL, API key, automatic provider switch or browser-supplied policy. */
    public static function selection() {
        $id = $_POST['external_model'] ?? '';
        if ( '' === $id ) return '';
        if ( ! is_string( $id ) || ! isset( self::available()[ $id ] ) ) return new WP_Error( 'external_disabled' );
        if ( '1' !== ( $_POST['external_consent'] ?? '' ) ) return new WP_Error( 'external_consent' );
        return $id;
    }

    public static function notice( $code, $bn ) {
        $msg = array(
            'external_limit' => array( 'সেবাটি এখন ব্যস্ত অথবা ব্যবহারসীমা শেষ হয়েছে। পরে চেষ্টা করুন বা অন্য মডেল বেছে নিন।', 'The provider is busy or a usage limit was reached. Try later or choose another model.' ),
            'external_blocked' => array( 'প্রশ্নটি বাইরের সেবায় পাঠানো যায়নি। ব্যক্তিগত তথ্য সরিয়ে মূল মডেল ব্যবহার করুন।', 'External processing was blocked. Remove personal details and use the default model.' ),
            'external_consent' => array( 'এই প্রশ্নটি বাইরের সেবায় পাঠাতে আলাদা অনুমতি দিন।', 'Please confirm this question may be sent to the selected provider.' ),
        );
        $pair = $msg[ $code ] ?? array( 'বাছাই করা সেবা এখন পাওয়া যাচ্ছে না। মূল মডেল দিয়ে চেষ্টা করুন।', 'That provider is unavailable. Try the default model.' );
        return $pair[ $bn ? 0 : 1 ];
    }
}
