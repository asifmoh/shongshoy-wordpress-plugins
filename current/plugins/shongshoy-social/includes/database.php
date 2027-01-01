<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class Database {
	const VERSION = 1;
	public static function table( string $name ): string {
		global $wpdb;
		if ( ! in_array( $name, array( 'accounts', 'items', 'jobs', 'comments', 'rules', 'logs', 'usage' ), true ) ) {
			throw new \InvalidArgumentException( 'Unknown Shongshoy Social table.' );
		}
		return $wpdb->prefix . 'shss_' . $name; }
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate = $wpdb->get_charset_collate();
		$sql     = array(
			'accounts' => "id bigint unsigned NOT NULL AUTO_INCREMENT, provider varchar(20) NOT NULL, remote_id varchar(191) NOT NULL, name varchar(255) NOT NULL, avatar text NOT NULL, credentials longtext NOT NULL, metadata longtext NOT NULL, state varchar(24) NOT NULL DEFAULT 'connected', checked_at datetime DEFAULT NULL, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY  (id), UNIQUE KEY identity (provider,remote_id)",
			'items'    => "id bigint unsigned NOT NULL AUTO_INCREMENT, uuid char(36) NOT NULL, title varchar(255) NOT NULL, body longtext NOT NULL, language varchar(12) NOT NULL DEFAULT 'bn', topic varchar(255) NOT NULL DEFAULT '', kind varchar(24) NOT NULL DEFAULT 'standalone', source_id bigint unsigned NOT NULL DEFAULT 0, source_url text NOT NULL, media_id bigint unsigned NOT NULL DEFAULT 0, metadata longtext NOT NULL, state varchar(24) NOT NULL DEFAULT 'draft', version bigint unsigned NOT NULL DEFAULT 1, author_id bigint unsigned NOT NULL, approved_by bigint unsigned NOT NULL DEFAULT 0, approved_hash char(64) NOT NULL DEFAULT '', created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY  (id), UNIQUE KEY uuid (uuid), KEY state_date (state,updated_at)",
			'jobs'     => "id bigint unsigned NOT NULL AUTO_INCREMENT, item_id bigint unsigned NOT NULL DEFAULT 0, account_id bigint unsigned NOT NULL, comment_id bigint unsigned NOT NULL DEFAULT 0, kind varchar(24) NOT NULL DEFAULT 'publish', idempotency char(64) NOT NULL, payload longtext NOT NULL, checkpoint longtext NOT NULL, state varchar(24) NOT NULL DEFAULT 'scheduled', attempts int unsigned NOT NULL DEFAULT 0, due_at datetime NOT NULL, locked_at datetime DEFAULT NULL, remote_id varchar(191) NOT NULL DEFAULT '', remote_url text NOT NULL, error text NOT NULL, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY  (id), UNIQUE KEY idempotency (idempotency), KEY queue (state,due_at), KEY item_state (item_id,state), KEY account_state (account_id,state)",
			'comments' => "id bigint unsigned NOT NULL AUTO_INCREMENT, account_id bigint unsigned NOT NULL, remote_id varchar(191) NOT NULL, parent_id varchar(191) NOT NULL DEFAULT '', remote_url text NOT NULL, author_name varchar(255) NOT NULL DEFAULT '', author_hash char(64) NOT NULL, body longtext NOT NULL, context longtext NOT NULL, language varchar(12) NOT NULL, draft longtext NOT NULL, category varchar(32) NOT NULL DEFAULT 'unclassified', uncertain tinyint NOT NULL DEFAULT 1, confidence decimal(5,4) NOT NULL DEFAULT 0, state varchar(24) NOT NULL DEFAULT 'new', reply_id varchar(191) NOT NULL DEFAULT '', replied_at datetime DEFAULT NULL, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY  (id), UNIQUE KEY identity (account_id,remote_id), KEY inbox (state,created_at), KEY cooldown (account_id,author_hash,replied_at)",
			'rules'    => 'id bigint unsigned NOT NULL AUTO_INCREMENT, name varchar(255) NOT NULL, config longtext NOT NULL, enabled tinyint NOT NULL DEFAULT 0, next_at datetime DEFAULT NULL, last_at datetime DEFAULT NULL, counter bigint unsigned NOT NULL DEFAULT 0, updated_at datetime NOT NULL, PRIMARY KEY  (id), KEY due (enabled,next_at)',
			'logs'     => 'id bigint unsigned NOT NULL AUTO_INCREMENT, level varchar(12) NOT NULL, event varchar(64) NOT NULL, message text NOT NULL, context text NOT NULL, created_at datetime NOT NULL, PRIMARY KEY  (id), KEY filter_date (level,created_at)',
			'usage'    => "id bigint unsigned NOT NULL AUTO_INCREMENT, provider varchar(20) NOT NULL, model varchar(191) NOT NULL DEFAULT '', bucket varchar(24) NOT NULL DEFAULT 'general', units int unsigned NOT NULL DEFAULT 0, input_tokens bigint unsigned NOT NULL DEFAULT 0, output_tokens bigint unsigned NOT NULL DEFAULT 0, estimated_cost decimal(14,6) DEFAULT NULL, created_at datetime NOT NULL, PRIMARY KEY  (id), KEY provider_date (provider,created_at)",
		);
		foreach ( $sql as $name => $columns ) {
			// dbDelta expects one definition per line.
			$columns = preg_replace( '/, (?=[A-Za-z_]+ (?:bigint|int |varchar|char\(|longtext|text|datetime|tinyint|decimal)|PRIMARY KEY|UNIQUE KEY|KEY )/', ",\n", $columns );
			dbDelta( 'CREATE TABLE ' . self::table( $name ) . " (\n" . $columns . "\n) ENGINE=InnoDB $collate;" );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table( $name ) ) ) ) !== self::table( $name ) ) {
				return Support::error( 'database', 'Shongshoy Social tables could not be installed.', 500 ); }
		}
		update_option( 'shss_schema', self::VERSION, false );
		return true;
	}
	public static function ready(): bool {
		return self::VERSION === (int) get_option( 'shss_schema', 0 ); }
}
