<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Access {
    const META = '_shai_access';
    public static function rule( $user ) {
        if ( ! $user || ! $user->exists() ) { return array( 'allowed' => false, 'reason' => 'login', 'expires' => 0 ); }
        if ( is_multisite() && is_super_admin( $user->ID ) ) { return array( 'allowed' => true, 'reason' => 'super_admin', 'expires' => 0 ); }
        $rule = get_user_meta( $user->ID, self::META, true );
        $expires = (int) ( $rule['expires'] ?? 0 );
        if ( $expires && $expires <= time() ) {
            if ( 'allow' === ( $rule['mode'] ?? '' ) ) { return array( 'allowed' => false, 'reason' => 'expired', 'expires' => $expires ); }
            $rule = array(); $expires = 0;
        }
        if ( in_array( $rule['mode'] ?? '', array( 'allow', 'deny', 'suspend' ), true ) ) {
            return array( 'allowed' => 'allow' === $rule['mode'], 'reason' => 'user_' . $rule['mode'], 'expires' => $expires );
        }
        $roles = array_intersect( (array) $user->roles, (array) SHAI_Config::get( 'roles' ) );
        return array( 'allowed' => (bool) $roles, 'reason' => $roles ? 'role:' . implode( ',', $roles ) : 'role_disabled', 'expires' => 0 );
    }

    public static function allowed() {
        return (is_user_logged_in()?self::rule(wp_get_current_user())['allowed']:(SHAI_Guest::enabled()&&SHAI_Guest::token())) && SHAI_Config::get('available');
    }

    public static function limit( $user ) {
        if(!$user->ID)return (int)SHAI_Config::get('guest_daily');
        $rule = get_user_meta( $user->ID, self::META, true );
        if ( ! empty( $rule['expires'] ) && $rule['expires'] <= time() ) { $rule = array(); }
        if ( ! empty( $rule['limit'] ) ) { return (int) $rule['limit']; }
        $roles = array_intersect( (array) $user->roles, (array) SHAI_Config::get( 'roles' ) );
        $limits = array_intersect_key( (array) SHAI_Config::get( 'role_limits' ), array_fill_keys( $roles, true ) );
        return $limits ? max( array_map( 'intval', $limits ) ) : max( 1, (int) get_option( 'shongshoy_ai_user_limit', 5 ) );
    }

    public static function save( $id, $mode, $expires, $limit ) {
        $user = get_user_by( 'id', $id );
        if ( ! $user || ! in_array( $mode, array( 'role', 'allow', 'deny', 'suspend' ), true ) ) { return new WP_Error( 'user', 'Invalid user or access mode.' ); }
        if ( is_multisite() && is_super_admin( $id ) && 'role' !== $mode ) { return new WP_Error( 'super_admin', 'Super Administrator access cannot be overridden.' ); }
        $time = 0;
        if ( '' !== $expires ) {
            $date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $expires, wp_timezone() );
            if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $expires ) { return new WP_Error( 'date', 'Use a valid expiration date in the WordPress timezone.' ); }
            $time = $date->getTimestamp();
        }
        if ( 'role' === $mode && '' === $limit ) { delete_user_meta( $id, self::META ); }
        else { update_user_meta( $id, self::META, array( 'mode' => $mode, 'expires' => $time, 'limit' => '' === $limit ? 0 : max( 1, min( 10000, (int) $limit ) ) ) ); }
        return true;
    }
}
