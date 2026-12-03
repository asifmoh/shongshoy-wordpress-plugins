<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Text {
    const CHUNK_BYTES = 3400;
    const MAX_ARTICLE_BYTES = 2097152;
    const MAX_CHUNKS = 800;

    public static function cut( $text, $bytes ) {
        $text = substr( (string) $text, 0, $bytes );
        while ( '' !== $text && ! preg_match( '//u', $text ) ) {
            $text = substr( $text, 0, -1 );
        }
        return $text;
    }

    public static function normalize( $text ) {
        if ( class_exists( 'Normalizer' ) ) {
            $text = Normalizer::normalize( $text, Normalizer::FORM_C ) ?: $text;
        }
        $text = strtr( $text, array(
            'ড়' => 'ড়', 'ঢ়' => 'ঢ়', 'য়' => 'য়',
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ـ' => '',
        ) );
        $text = preg_replace( '/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{200C}\x{200D}\x{FEFF}]/u', '', $text );
        $text = preg_replace( '/(?<=[a-z])[\x{2019}\x27](?=[a-z])/iu', '', $text ?? '' );
        $text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
        return trim( preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', ' ', $text ) ?? '' );
    }

    public static function tokens( $text ) {
        static $aliases = null;
        if ( null === $aliases ) {
            $groups = array(
                'quran' => 'quran koran কুরআন কোরআন কুরান কোরান القران قران',
                'hadith' => 'hadith hadiths hadeeth হাদিস হাদীস হাদীছ حديث الحديث احاديث',
                'islam' => 'islam islamic ইসলাম ইসলামী اسلام الاسلام',
                'allah' => 'allah আল্লাহ الله',
                'evidence' => 'evidence proof প্রমাণ প্রমান দলিল دليل',
                'science' => 'science scientific বিজ্ঞান বৈজ্ঞানিক علم',
                'evolution' => 'evolution evolutionary বিবর্তন تطور',
                'atheism' => 'atheism atheist atheists নাস্তিকতা নাস্তিক নাস্তিক্যবাদ الحاد',
                'slavery' => 'slavery slave slaves দাসত্ব দাস দাসপ্রথা رق',
                'contradiction' => 'contradiction contradictions বৈপরীত্য স্ববিরোধিতা تناقض',
                'logic' => 'logic logical যুক্তি যৌক্তিক منطق',
                'religion' => 'religion religious ধর্ম دين',
                'history' => 'history historical ইতিহাস تاريخ',
                'marriage' => 'marriage বিবাহ বিয়ে বিয়ে زواج',
                'rights' => 'rights অধিকার حقوق',
            );
            $aliases = array();
            foreach ( $groups as $concept => $variants ) {
                foreach ( explode( ' ', self::normalize( $variants ) ) as $variant ) {
                    $aliases[ $variant ] = $concept;
                }
            }
        }
        static $stop = null;
        if ( null === $stop ) {
            $stop = array_fill_keys( explode( ' ', self::normalize( 'a an the of and or in on with by to for what which how why does do did is are was were can could should about me tell explain be it its this that from as at has have more কি কী কেন কিভাবে কীভাবে কোন কোথায় কখন এই ওই সেই এবং অথবা বা ও তা যে এর এটা এটি ছিল হয় হয়েছে আছে সম্পর্কে নিয়ে বলুন মধ্যে দিয়ে আমি তুমি আপনি করুন من في على عن ما هو هي هذا هذه' ) ), true );
        }
        $out = array();
        foreach ( explode( ' ', self::normalize( $text ) ) as $word ) {
            if ( '' === $word || strlen( $word ) > 96 || isset( $stop[ $word ] ) || preg_match( '/^[a-z]$/D', $word ) ) {
                continue;
            }
            $base = preg_replace( '/^([\x{0980}-\x{09FF}]{3,}?)(?:গুলোর|গুলো|গুলি|দের|টির|কে|তে|ের|র)$/u', '$1', $word );
            $out[] = $aliases[ $word ] ?? $aliases[ $base ] ?? $base;
        }
        return $out;
    }

    public static function matching_tokens( $text ) {
        // Query/scoring compatibility only. Existing stored index tokens never change.
        $tokens = self::tokens( $text );
        foreach ( explode( ' ', self::normalize( $text ) ) as $word ) {
            if ( ! preg_match( '/^\p{Bengali}{3,}$/u', $word ) || strlen( $word ) > 96 ) { continue; }
            $root = preg_replace( '/(?:গুলোর|গুলো|গুলি|দের|টির|কে|তে|ের)$/u', '', $word );
            if ( ! preg_match( '/^\p{Bengali}{3,}$/u', $root ) ) { $root = $word; }
            $tokens[] = $word;
            $tokens[] = $root;
            // Older indexes can hold either the root or its over-stripped legacy form.
            $tokens = array_merge( $tokens, self::tokens( $root ) );
        }
        return array_values( array_unique( array_filter( $tokens ) ) );
    }

    private static function clean( $text ) {
        $text = wp_check_invalid_utf8( $text );
        $text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text );
        $text = preg_replace( '/[^\S\n]+/u', ' ', $text ?? '' );
        return trim( preg_replace( '/ *\n(?: *\n){2,} */u', "\n\n", $text ?? '' ) ?? '' );
    }

    private static function walk( $node, $document, &$units, &$headings, &$buffer ) {
        if ( XML_TEXT_NODE === $node->nodeType || XML_CDATA_SECTION_NODE === $node->nodeType ) {
            $buffer .= $node->nodeValue;
            return;
        }
        if ( XML_ELEMENT_NODE !== $node->nodeType ) {
            return;
        }
        $tag = strtolower( $node->nodeName );
        if ( in_array( $tag, array( 'script', 'style', 'noscript', 'iframe', 'template', 'form', 'nav' ), true ) || $node->hasAttribute( 'hidden' ) ) {
            return;
        }
        if ( preg_match( '/^h([1-6])$/D', $tag, $level ) ) {
            self::flush( $units, $headings, $buffer );
            $level = (int) $level[1];
            foreach ( array_keys( $headings ) as $key ) {
                if ( $key >= $level ) {
                    unset( $headings[ $key ] );
                }
            }
            $headings[ $level ] = self::cut( self::clean( $node->textContent ), 400 );
            return;
        }
        if ( 'br' === $tag ) {
            $buffer .= "\n";
            return;
        }
        // Keep quotation blocks and their nested citations together where possible.
        if ( 'blockquote' === $tag ) {
            self::flush( $units, $headings, $buffer );
        }
        foreach ( $node->childNodes as $child ) {
            self::walk( $child, $document, $units, $headings, $buffer );
        }
        if ( 'a' === $tag ) {
            $href = $node->getAttribute( 'href' );
            if ( preg_match( '/^#[^\s]{1,100}$/D', $href ) && preg_match( '/(?:fn|footnote|reference|citation|cite)/i', $href ) ) {
                $target = $document->getElementById( rawurldecode( substr( $href, 1 ) ) );
                $buffer .= ' [' . $href . ( $target ? ': ' . self::cut( self::clean( $target->textContent ), 600 ) : '' ) . ']';
            } elseif ( preg_match( '~^https?://~i', $href ) && strlen( $href ) <= 500 && trim( $node->textContent ) !== $href ) {
                $buffer .= ' [' . esc_url_raw( $href, array( 'http', 'https' ) ) . ']';
            }
        }
        if ( in_array( $tag, array( 'p', 'li', 'dd', 'dt', 'blockquote', 'figcaption', 'pre', 'tr', 'section', 'div' ), true ) ) {
            self::flush( $units, $headings, $buffer );
        } elseif ( 'td' === $tag || 'th' === $tag ) {
            $buffer .= ' | ';
        }
    }

    public static function heading_path( $headings ) {
        $parts = array_values( $headings );
        if ( ! $parts ) { return ''; }
        $path = self::cut( array_pop( $parts ), 894 );
        while ( $parts ) {
            $parent = array_pop( $parts );
            if ( strlen( $parent ) + strlen( $path ) + 3 > 894 ) { return '... / ' . $path; }
            $path = $parent . ' / ' . $path;
        }
        return $path;
    }

    private static function flush( &$units, $headings, &$buffer ) {
        $text = self::clean( $buffer );
        $buffer = '';
        if ( '' !== $text ) {
            $units[] = array( self::heading_path( $headings ), $text );
        }
    }

    public static function chunks( $html ) {
        if ( strlen( $html ) > self::MAX_ARTICLE_BYTES ) {
            throw new RuntimeException( 'Article exceeds the 2 MiB indexing safety limit.' );
        }
        $units = array();
        if ( class_exists( 'DOMDocument' ) ) {
            $document = new DOMDocument();
            $document->loadHTML( '<!doctype html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
            $buffer = '';
            $headings = array();
            $body = $document->getElementsByTagName( 'body' )->item( 0 );
            if ( $body ) {
                self::walk( $body, $document, $units, $headings, $buffer );
                self::flush( $units, $headings, $buffer );
            }
        } else {
            $raw = preg_replace( '~</(?:p|li|div|h[1-6]|blockquote)>|<br\s*/?>~i', "\n\n", $html );
            foreach ( preg_split( '/\n\s*\n/', html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) as $block ) {
                $buffer = $block;
                self::flush( $units, array(), $buffer );
            }
        }
        $out = array();
        $heading = '';
        $body = '';
        foreach ( $units as $unit ) {
            list( $section, $text ) = $unit;
            while ( strlen( $text ) > self::CHUNK_BYTES ) {
                $prefix = self::cut( $text, self::CHUNK_BYTES );
                $space = strrpos( $prefix, ' ' );
                if ( false !== $space && $space >= 2200 ) {
                    $prefix = substr( $prefix, 0, $space );
                }
                if ( '' !== $body ) {
                    $out[] = array( 'heading' => $heading, 'text' => $body );
                    $body = '';
                }
                $out[] = array( 'heading' => $section, 'text' => trim( $prefix ) );
                $text = ltrim( substr( $text, strlen( $prefix ) ) );
            }
            if ( '' !== $body && ( $heading !== $section || strlen( $body ) + strlen( $text ) + 2 > self::CHUNK_BYTES ) ) {
                $out[] = array( 'heading' => $heading, 'text' => $body );
                $body = '';
            }
            $heading = $section;
            $body .= ( '' === $body ? '' : "\n\n" ) . $text;
            if ( count( $out ) > self::MAX_CHUNKS ) {
                throw new RuntimeException( 'Article exceeds the per-article chunk safety limit.' );
            }
        }
        if ( '' !== $body ) {
            $out[] = array( 'heading' => $heading, 'text' => $body );
        }
        if ( count( $out ) > self::MAX_CHUNKS ) {
            throw new RuntimeException( 'Article exceeds the per-article chunk safety limit.' );
        }
        return $out;
    }
}
