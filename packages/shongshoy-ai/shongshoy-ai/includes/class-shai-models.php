<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Models {
    const CHECKED = '2026-11-14';

    public static function all() {
        return array(
            'openai/gpt-6.1-sol' => array( 'name' => 'GPT-6.1 Sol', 'input' => 2.00, 'output' => 10.00, 'paid' => true, 'page' => 'https://developers.cloudflare.com/ai/models/openai/gpt-6.1-sol/' ),
            'openai/gpt-5.6-luna' => array( 'name' => 'GPT-5.6 Luna', 'input' => 0.20, 'output' => 1.20, 'paid' => true, 'page' => 'https://developers.cloudflare.com/ai/models/openai/gpt-5.6-luna/' ),
            '@cf/google/gemma-4-26b-a4b-it' => array( 'name' => 'Gemma 4 26B A4B', 'input' => 0.10, 'output' => 0.30, 'paid' => false, 'page' => 'gemma-4-26b-a4b-it' ),
            '@cf/zai-org/glm-4.7-flash' => array( 'name' => 'GLM-4.7 Flash', 'input' => 0.0605, 'output' => 0.40, 'paid' => false, 'page' => 'glm-4.7-flash' ),
            '@cf/meta/llama-3.3-70b-instruct-fp8-fast' => array( 'name' => 'Llama 3.3 70B Fast', 'input' => 0.293, 'output' => 2.253, 'paid' => false, 'page' => 'llama-3.3-70b-instruct-fp8-fast' ),
            '@cf/qwen/qwen3.8-27b' => array( 'name' => 'Qwen 3.8 27B', 'input' => 0.45, 'output' => 3.20, 'paid' => false, 'page' => 'qwen3.8-27b' ),
            '@cf/deepseek-ai/deepseek-v4.1-flash-1017' => array( 'name' => 'DeepSeek V4.1 Flash 1017', 'input' => 0.30, 'output' => 1.20, 'paid' => true, 'page' => 'deepseek-v4.1-flash-1017' ),
        );
    }

    public static function get( $id ) {
        return is_string( $id ) ? ( self::all()[ $id ] ?? null ) : null;
    }

    public static function choices() {
        $choices = array();
        foreach ( self::all() as $id => $model ) {
            $choices[ $id ] = $model['name'] . ( $model['paid'] ? ' · paid access required' : ' · standard Workers AI' );
        }
        return $choices;
    }

    public static function estimate( $id, $input, $output ) {
        $model = self::get( $id );
        return $model ? ( max( 0, (int) $input ) * $model['input'] + max( 0, (int) $output ) * $model['output'] ) / 1000000 : null;
    }
}
