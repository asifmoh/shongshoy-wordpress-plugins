<?php
/** Maintenance administration and confirmed write actions. */
defined( 'ABSPATH' ) || exit;

final class SSI_Admin {
	private const CAP_VIEW = 'ssi_view_insights';
	private const CAP_MANAGE = 'ssi_manage_insights';

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_ssi_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_ssi_run_maintenance', array( __CLASS__, 'run_maintenance' ) );
	}

	public static function menu() {
		$cap = current_user_can( 'manage_options' ) ? 'manage_options' : self::CAP_VIEW;
		add_menu_page( 'Shongshoy Insights', 'Shongshoy Insights', $cap, 'shongshoy-insights', array( __CLASS__, 'overview' ), 'dashicons-admin-tools' );
		$items = array(
			'' => array( 'Overview and Site Health', 'overview' ),
			'redirects' => array( 'Redirect Manager', 'redirects' ),
			'health' => array( 'HTTP Error Monitor', 'errors' ),
			'links' => array( 'Broken Links', 'links' ),
			'audit' => array( 'Technical SEO Audit', 'audit' ),
			'references' => array( 'Internal Link Health', 'references' ),
			'database' => array( 'Database Maintenance', 'database' ),
			'connections' => array( 'Integrations', 'integrations' ),
			'settings' => array( 'Settings', 'settings' ),
		);
		foreach ( $items as $slug => $details ) {
			$item_cap = in_array( $slug, array( 'database', 'settings' ), true ) ? 'manage_options' : $cap;
			if ( 'redirects' === $slug && ! current_user_can( 'manage_options' ) ) {
				$item_cap = self::CAP_MANAGE;
			}
			add_submenu_page( 'shongshoy-insights', $details[0], $details[0], $item_cap, 'shongshoy-insights' . ( $slug ? '-' . $slug : '' ), array( __CLASS__, $details[1] ) );
		}
	}

	public static function assets( $hook ) {
		if ( str_contains( $hook, 'shongshoy-insights' ) ) {
			wp_enqueue_style( 'ssi-admin', SSI_URL . 'assets/admin.css', array(), SSI_VERSION );
		}
	}

	public static function overview() {
		self::guard( self::CAP_VIEW );
		self::header( 'Overview and Site Health', 'Review current maintenance issues, recent job results and pending work.' );
		global $wpdb;
		$issues = SSI_DB::table( 'insights' );
		$jobs = SSI_DB::table( 'jobs' );
		$active = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$issues} WHERE status='active' AND insight_type NOT IN ('broken_link','redirect_chain')" );
		$recent = $wpdb->get_results( "SELECT job_key,status,started_at,finished_at,duration_ms FROM {$jobs} WHERE job_key<>'redirect_backup' ORDER BY id DESC LIMIT 15", ARRAY_A );
		echo '<p>' . esc_html( sprintf( '%d active technical issues. Database schema %s.', $active, SSI_DB::version() ) ) . '</p>';
		self::simple_table( array( 'Job', 'Status', 'Started', 'Finished', 'Milliseconds' ), array_map( 'array_values', (array) $recent ) );
		if ( current_user_can( 'manage_options' ) ) {
			self::form_start( 'ssi_run_maintenance' );
			submit_button( __( 'Queue maintenance', 'shongshoy-insights' ) );
			echo '</form>';
		}
		echo '</div>';
	}

	public static function run_maintenance() {
		self::admin_action( 'ssi_run_maintenance' );
		$result = SSI_Scheduler::run();
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-insights' ) );
		exit;
	}

	public static function errors() {
		self::guard( self::CAP_VIEW );
		self::header( 'HTTP Error Monitor', 'WordPress-origin observations. Requests answered entirely by the edge or web server are outside this report.' );
		SSI_Error_Transfer::render();
		global $wpdb;
		$from = SSI_Utils::days_ago( min( 30, max( 1, absint( $_GET['days'] ?? 14 ) ) ) );
		$code = absint( $_GET['status'] ?? 404 );
		$paged = max( 1, min( 100, absint( $_GET['ssi_page'] ?? 1 ) ) );
		$table = SSI_DB::table( 404 === $code ? 'not_found' : 'http_errors' );
		$filter = 404 === $code ? '' : $wpdb->prepare( ' AND status_code=%d', $code );
		$referrer = 404 === $code ? 'MAX(referrer) AS referrer,MAX(request_kind) AS kind,' : "'' AS referrer,'reader' AS kind,";
		$sql = "SELECT MAX(request_path) AS path,{$referrer}SUM(hits) AS hits,MIN(COALESCE(first_seen,event_date)) AS first_seen,MAX(last_seen) AS last_seen
			FROM {$table} WHERE event_date>=%s{$filter} GROUP BY path_hash ORDER BY last_seen DESC LIMIT 50 OFFSET %d";
		$rows = self::db_rows( $wpdb->prepare( $sql, $from, ( $paged - 1 ) * 50 ) );
		echo '<form method="get" class="ssi-filter"><input type="hidden" name="page" value="shongshoy-insights-health"><label>HTTP status <select name="status">';
		foreach ( array( 400, 401, 403, 404, 405, 410, 429, 451, 500, 502, 503, 504 ) as $status ) {
			echo '<option value="' . esc_attr( $status ) . '"' . selected( $status, $code, false ) . '>' . esc_html( $status ) . '</option>';
		}
		echo '</select></label><button class="button">Filter</button></form>';
		$can_edit = current_user_can( 'manage_options' ) || current_user_can( self::CAP_MANAGE );
		if ( $can_edit && 404 === $code ) {
			echo '<form id="ssi-404-bulk" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssi_import_redirect_text">';
			wp_nonce_field( 'ssi_import_redirect_text' );
			echo '<label>Shared destination <input name="shared_target" placeholder="/canonical-path/" required></label> <label><input type="checkbox" name="confirmed_404" value="1" required> Confirm selected 404 repairs</label> ';
			submit_button( 'Verify destination and create selected redirects', 'secondary', 'submit', false );
			echo '</form>';
		}
		$items = array();
		foreach ( $rows as $row ) {
			$path = $row['path'];
			$observed = 404 === $code ? SSI_Redirect_Path::request_path( $path ) : '';
			$rule = $observed && '/' !== $observed ? SSI_Redirects::find_rule( $observed ) : null;
			$suggestion = $observed && 'probe' !== $row['kind'] && ! $rule ? SSI_Redirects::suggested_target( $observed ) : '';
			$action = $rule ? 'Resolution: matching rule exists' : ( $suggestion ? 'Verify media destination' : 'Inspect the route or referring page' );
			if ( $suggestion && $can_edit ) {
				$action = self::redirect_row_action( 'ssi_create_404_redirect', 'Verify and create', array( 'source_path' => $path ), 'ssi_create_404_redirect_' . SSI_Utils::hash( $observed ) );
			}
			$selection = $can_edit && $observed && ! $rule && 'probe' !== $row['kind'] && ! str_contains( $path, '?' ) ? SSI_Redirect_Path::url_path( $observed ) : '';
			$items[] = array( $code, $path, $row['kind'], $row['hits'], $row['first_seen'], $row['last_seen'], $row['referrer'], $action, $selection );
		}
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( 'Select', 'HTTP', 'URL', 'Type', 'Occurrences', 'First', 'Last', 'Referring page', 'Suggested action' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $items as $item ) {
			$selection = array_pop( $item );
			$action = array_pop( $item );
			$checkbox = $selection ? '<input type="checkbox" form="ssi-404-bulk" name="source_paths[]" value="' . esc_attr( $selection ) . '" aria-label="' . esc_attr( 'Select ' . $selection ) . '">' : '';
			echo '<tr><td>' . $checkbox . '</td><td>'  . implode( '</td><td>', array_map( 'esc_html', $item ) ) . '</td><td>' . ( str_starts_with( $action, '<form ' ) ? $action : esc_html( $action ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		self::next_page( 'health', $paged, count( $rows ), array( 'status' => $code ) );
		echo '</div>';
	}

	public static function links() {
		self::link_listing( false );
	}

	public static function references() {
		self::link_listing( true );
	}

	private static function link_listing( $internal ) {
		self::guard( self::CAP_VIEW );
		self::header( $internal ? 'Internal Link Health' : 'Broken Links', $internal ? 'Review redirected internal links and possible orphaned content.' : 'Review confirmed broken internal and external references.' );
		global $wpdb;
		$links = SSI_DB::table( 'links' );
		$targets = SSI_DB::table( 'targets' );
		$paged = max( 1, min( 100, absint( $_GET['ssi_page'] ?? 1 ) ) );
		$where = $internal ? "l.is_internal=1 AND t.status IN ('broken','redirect')" : "t.status='broken'";
		$rows = self::db_rows( $wpdb->prepare(
			"SELECT l.id,l.source_post_id,l.target_url,t.final_url,t.status,t.http_code,t.redirect_hops FROM {$links} l
			INNER JOIN {$targets} t ON t.target_hash=l.target_hash INNER JOIN {$wpdb->posts} p ON p.ID=l.source_post_id
			WHERE p.post_status='publish' AND p.post_password='' AND {$where} ORDER BY l.id DESC LIMIT 50 OFFSET %d",
			( $paged - 1 ) * 50
		) );
		$can_edit = current_user_can( 'manage_options' ) || current_user_can( self::CAP_MANAGE );
		foreach ( array( 'ssi_link_result_', 'ssi_link_success_', 'ssi_link_error_' ) as $notice ) {
			$key = $notice . get_current_user_id();
			$message = get_transient( $key );
			if ( $message ) {
				echo '<p class="notice notice-info">' . esc_html( $message ) . '</p>';
				delete_transient( $key );
			}
		}
		if ( ! $internal ) {
			self::link_status( $targets, $can_edit );
		}
		if ( $can_edit && $internal ) {
			echo '<form id="ssi-link-bulk" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssi_bulk_links">';
			wp_nonce_field( 'ssi_bulk_links' );
			echo '<label><input type="checkbox" name="confirm" value="1" required> Approve replacing up to five selected internal links with their verified HTTP 200 destinations</label> ';
			submit_button( 'Repair selected links', 'secondary', 'submit', false );
			echo '</form>';
			$backup = SSI_Link_Editor::latest_backup_id();
			if ( $backup ) {
				echo '<details><summary>Restore the latest bulk repair</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssi_restore_links"><input type="hidden" name="job" value="' . esc_attr( $backup ) . '">';
				wp_nonce_field( 'ssi_restore_links_' . $backup );
				echo '<label><input type="checkbox" name="confirm" value="1" required> Confirm revision rollback</label>';
				submit_button( 'Restore revisions', 'secondary', 'submit', false );
				echo '</form></details>';
			}
		}
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( 'Select', 'Source post', 'Linked URL', 'Status', 'HTTP', 'Hops', 'Final observed URL', 'Repair' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$can_repair = $can_edit && current_user_can( 'edit_post', $row['source_post_id'] );
			$select = $can_repair && $internal && 'redirect' === $row['status'] && 200 === (int) $row['http_code'] && $row['final_url']
				? '<input type="checkbox" form="ssi-link-bulk" name="relations[]" value="' . esc_attr( $row['id'] ) . '" aria-label="' . esc_attr( 'Select link ' . $row['id'] ) . '">' : '';
			$cells = array( get_the_title( $row['source_post_id'] ), $row['target_url'], $row['status'], $row['http_code'], $row['redirect_hops'], $row['final_url'] ?? '' );
			echo '<tr><td>' . $select . '</td><td>' . implode( '</td><td>', array_map( 'esc_html', $cells ) ) . '</td><td>';
			if ( $can_repair ) {
				echo '<details><summary>Replace this link</summary>';
				self::form_start( 'ssi_replace_link' );
				echo '<input type="hidden" name="relation_id" value="' . esc_attr( $row['id'] ) . '"><label>Replacement URL <input type="url" name="replacement_url" value="' . esc_attr( SSI_Link_Editor::suggested_replacement( $row ) ) . '" required></label>';
				submit_button( 'Save replacement', 'secondary small', 'submit', false );
				echo '</form></details>';
			}
			echo '</td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="8">No matching link issues found.</td></tr>';
		}
		echo '</tbody></table>';
		self::next_page( $internal ? 'references' : 'links', $paged, count( $rows ) );
		if ( $internal && get_option( 'ssi_link_inventory_complete_at' ) ) {
			$candidates = self::db_rows( "SELECT p.ID,p.post_title FROM {$wpdb->posts} p WHERE p.post_status='publish' AND p.post_password=''
				AND p.post_type IN ('post','page','knowledgebase','opinion') AND NOT EXISTS
				(SELECT t.id FROM {$targets} t JOIN {$links} l ON l.target_hash=t.target_hash
				WHERE t.target_post_id=p.ID AND l.source_post_id<>p.ID) ORDER BY p.ID DESC LIMIT 30" );
			echo '<h2>Possible orphaned content</h2><p>No incoming link was found in the indexed article bodies. Navigation and virtual routes can still link to these pages.</p>';
			self::simple_table( array( 'Post ID', 'Title' ), array_map( 'array_values', $candidates ) );
		}
		echo '</div>';
	}

	private static function link_status( $targets, $can_edit ) {
		global $wpdb;
		$sql = "SELECT t.status,COUNT(*) AS total FROM {$targets} t WHERE " . SSI_Link_Checker::eligible_targets() . ' GROUP BY t.status';
		$counts = array_column( self::db_rows( $sql ), 'total', 'status' );
		if ( ! $wpdb->last_error ) {
			echo '<p>' . esc_html( sprintf(
				'%d targets indexed. %d waiting for a first check, %d temporary failures or rate limits, %d restricted, %d confirmed broken.',
				array_sum( $counts ), $counts['pending'] ?? 0, ( $counts['temporary'] ?? 0 ) + ( $counts['rate_limited'] ?? 0 ),
				$counts['restricted'] ?? 0, $counts['broken'] ?? 0
			) ) . '</p>';
		}
		$inventory = get_option( 'ssi_link_inventory_complete_at' );
		if ( $inventory ) {
			echo '<p>' . esc_html( 'Last completed content inventory: ' . $inventory ) . '</p>';
		}
		$review = SSI_Link_Scan::review();
		if ( $review ) {
			echo '<p>' . esc_html( sprintf( 'Last requested scan: %s. %d posts scanned, %d checks run.', $review['status'], $review['posts'], $review['checked'] ) ) . '</p>';
			if ( 'queued' === $review['status'] ) {
				echo '<p>The next batch runs through WordPress cron. Reload this page to see the progress.</p>';
			}
		}
		if ( $can_edit ) {
			self::form_start( 'ssi_retry_link_scan' );
			submit_button( ! empty( $review ) && 'paused' === $review['status'] ? 'Resume link scan' : 'Run link scan now', 'secondary', 'submit', false );
			echo '</form>';
		}
	}

	public static function audit() {
		self::guard( self::CAP_VIEW );
		self::header( 'Technical SEO Audit', 'Review anonymous rendered output and the sitemap endpoints advertised in robots.txt.' );
		global $wpdb;
		$table = SSI_DB::table( 'insights' );
		$paged = max( 1, min( 100, absint( $_GET['ssi_page'] ?? 1 ) ) );
		$rows = self::db_rows( $wpdb->prepare(
			"SELECT object_id,title,message,last_seen FROM {$table} WHERE status='active' AND insight_type LIKE %s ORDER BY last_seen DESC LIMIT 50 OFFSET %d",
			$wpdb->esc_like( 'rendered_' ) . '%', ( $paged - 1 ) * 50
		) );
		echo '<p>' . esc_html( 'Provider signal: ' . SSI_Audit::provider() ) . '</p>';
		self::simple_table( array( 'Post ID', 'Issue', 'Recommended check', 'Last observed' ), array_map( 'array_values', $rows ) );
		self::next_page( 'audit', $paged, count( $rows ) );
		$sitemaps = get_transient( 'ssi_sitemap_diagnostic' );
		echo '<h2>Sitemap endpoints</h2>';
		$observations = array_map( static fn( $row ) => array( $row['url'], $row['status'], $row['xml'] ? 'Sitemap XML observed' : 'Check provider or routing' ), $sitemaps['results'] ?? array() );
		self::simple_table( array( 'URL', 'HTTP', 'Observation' ), $observations, 'No sitemap result recorded in the current diagnostic window.' );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=jetpack-seo' ) ) . '">Jetpack SEO settings</a> · <a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">Search visibility</a></p></div>';
	}

	public static function database() {
		self::guard( 'manage_options' );
		self::header( 'Database Maintenance', 'Preview and download obsolete data before approving any cleanup.' );
		SSI_Maintenance::render();
		echo '</div>';
	}

	public static function integrations() {
		self::guard( self::CAP_VIEW );
		self::header( 'Integrations', 'Use each provider’s dashboard for its own analytics, coverage, or edge diagnostics.' );
		$links = array( 'Jetpack SEO' => admin_url( 'admin.php?page=jetpack-seo' ), 'Jetpack Stats' => admin_url( 'admin.php?page=stats' ),
			'Google Search Console' => 'https://search.google.com/search-console/', 'Bing Webmaster Tools' => 'https://www.bing.com/webmasters/',
			'Cloudflare' => 'https://dash.cloudflare.com/', 'Google Analytics' => 'https://analytics.google.com/',
		);
		echo '<ul>';
		foreach ( $links as $label => $url ) {
			echo '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul></div>';
	}

	public static function settings() {
		self::guard( 'manage_options' );
		self::header( 'Settings', 'Control redirect execution, origin error monitoring and maintenance budgets.' );
		self::form_start( 'ssi_save_settings' );
		$s = SSI_Settings::all();
		$flags = array(
			'maintenance_enabled' => 'Schedule daily maintenance', 'redirects_enabled' => 'Serve Insights redirects',
			'log_http_errors' => 'Record terminal and server errors', 'log_http_client_errors' => 'Record selected client errors',
			'log_probe_404s' => 'Sample recognized bot probes',
			'redirect_observe_hits' => 'Count origin redirect hits through the persistent object cache',
		);
		if ( ! wp_using_ext_object_cache() ) {
			echo '<p>Origin hit aggregation requires a persistent object cache.</p>';
		}
		foreach ( $flags as $name => $label ) {
			echo '<p><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $s[ $name ] ), true, false ) . '> ' . esc_html( $label ) . '</label></p>';
		}
		$numbers = array(
			'sync_hour' => array( 'Maintenance hour in the site timezone', 0, 23 ),
			'event_retention_days' => array( 'Origin error retention in days', 7, 365 ),
			'job_retention_days' => array( 'Completed job retention in days', 7, 90 ),
			'resolved_retention_days' => array( 'Resolved issue retention in days', 7, 90 ),
			'audit_posts_per_run' => array( 'Rendered pages per audit batch', 1, 15 ),
			'link_posts_per_run' => array( 'Posts per link discovery batch', 1, 50 ),
			'links_per_run' => array( 'Targets per link-check batch', 1, 30 ),
		);
		foreach ( $numbers as $name => [ $label, $min, $max ] ) {
			echo '<p><label>' . esc_html( $label ) . ' <input type="number" name="' . esc_attr( $name ) . '" min="' . esc_attr( $min ) . '" max="' . esc_attr( $max ) . '" value="' . esc_attr( min( $max, max( $min, (int) $s[ $name ] ) ) ) . '"></label></p>';
		}
		echo '<p><label>Trusted media origin <input type="url" name="media_redirect_base_url" value="' . esc_attr( $s['media_redirect_base_url'] ) . '"></label></p>';
		echo '<h2>Google Analytics 4</h2>';
		echo '<p><label><input type="checkbox" name="ga4_collection_enabled" value="1"' . checked( ! empty( $s['ga4_collection_enabled'] ), true, false ) . '> Send GA4 page views after analytics cookie consent</label></p>';
		echo '<p><label>Measurement ID <input name="ga4_measurement_id" maxlength="22" placeholder="G-XXXXXXXXXX" value="' . esc_attr( $s['ga4_measurement_id'] ) . '"></label></p>';
		echo '<p class="description">Reuse the existing G- ID. The Google tag loads only after Pressidium analytics consent. Clear cached public pages after changing these settings.</p>';

		submit_button();
		echo '</form></div>';
	}

	public static function save_settings() {
		self::admin_action( 'ssi_save_settings' );
		$result = SSI_Settings::update( wp_unslash( $_POST ) );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		SSI_Scheduler::reschedule();
		wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-insights-settings' ) );
		exit;
	}

	private static function admin_action( $action ) {
		self::guard( 'manage_options' );
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'POST required.', '', array( 'response' => 405 ) );
		}
		check_admin_referer( $action );
	}

	private static function next_page( $slug, $page, $count, $args = array() ) {
		$args += array( 'page' => 'shongshoy-insights-' . $slug );
		if ( $page > 1 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( $args + array( 'ssi_page' => $page - 1 ), admin_url( 'admin.php' ) ) ) . '">Previous</a> ';
		}
		if ( $count === 50 && $page < 100 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( $args + array( 'ssi_page' => $page + 1 ), admin_url( 'admin.php' ) ) ) . '">Next</a>';
		}
	}

	private static function trace_panel() {
		echo '<section class="ssi-panel"><h2>Test a redirect</h2>';
		self::form_start( 'ssi_redirect_trace' );
		echo '<label>Source path <input name="source_path" maxlength="2048" placeholder="/old-path" required></label> <label><input type="checkbox" name="verify" value="1"> Verify the destination over HTTP</label>';
		submit_button( 'Trace redirect', 'secondary', 'submit', false );
		echo '</form>';
		$trace = get_transient( 'ssi_redirect_trace_' . get_current_user_id() );
		if ( is_array( $trace ) ) {
			echo '<p>' . esc_html( $trace['source'] . ' · ' . $trace['status'] . ' · ' . $trace['state'] ) . '</p>';
			foreach ( $trace['hops'] as $hop ) {
				echo '<p>' . esc_html( $hop['status'] . ' ' . $hop['url'] ) . '</p>';
			}
			if ( $trace['final'] ) {
				echo '<p>' . esc_html( 'Final saved destination ' . $trace['final'] ) . '</p>';
			}
			if ( isset( $trace['verification']['code'] ) ) {
				echo '<p>' . esc_html( 'HTTP verification ' . $trace['verification']['code'] . ' · ' . ( $trace['verification']['final_url'] ?? '' ) ) . '</p>';
				if ( 200 === (int) $trace['verification']['code'] ) {
					echo '<p><a class="button" href="' . esc_url( add_query_arg( 'use_verified', 1, self::redirect_edit_url( $trace['rule_id'] ) ) ) . '">Review direct destination</a></p>';
				}
			}
		}
		echo '</section>';
	}

	private static function bulk_redirect_controls() {
		echo '<form id="ssi-redirect-bulk" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="ssi_redirect_bulk">';
		wp_nonce_field( 'ssi_redirect_bulk' );
		echo '<label>Selected rules <select name="operation"><option value="enable">Enable</option><option value="disable">Disable</option><option value="edit">Set destination and status</option><option value="delete">Delete</option></select></label> ';
		echo '<label>Destination for edit <input name="bulk_target" maxlength="4096"></label> ';
		self::redirect_status_select( 'bulk_status', 301 );
		echo '<label><input type="checkbox" name="confirm" value="1" required> Confirm selected changes</label> ';
		submit_button( 'Apply to selected rules', 'secondary', 'submit', false );
		echo '</form>';
		$id = SSI_Redirect_Transfer::latest_backup_id();
		if ( $id ) {
			echo '<details><summary>Undo the latest backed-up change</summary>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssi_redirect_rollback"><input type="hidden" name="backup_id" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( 'ssi_redirect_rollback_' . $id );
			echo '<label><input type="checkbox" name="confirm" value="1" required> Confirm rollback</label>';
			submit_button( 'Undo change', 'secondary', 'submit', false );
			echo '</form></details>';
		}
	}

	private static function form_start( $action ) {
		echo '<form method="post" class="ssi-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
	}

	private static function header( $title, $description ) {
		echo '<div class="wrap ssi-wrap"><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $description ) . '</p>';
	}

	private static function guard( $cap ) {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have permission to access this screen.', 'shongshoy-insights' ), '', array( 'response' => 403 ) );
		}
	}

	private static function notice() {
		$error = get_transient( 'ssi_redirect_error_' . get_current_user_id() );
		if ( $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
			delete_transient( 'ssi_redirect_error_' . get_current_user_id() );
		} elseif ( 'redirect_saved' === ( $_GET['ssi_notice'] ?? '' ) ) {
			echo '<div class="notice notice-success"><p>Redirect operation completed.</p></div>';
		}
	}

	private static function db_rows( $sql, $output = ARRAY_A ) {
		global $wpdb;
		return (array) $wpdb->get_results( $sql, $output );
	}

	private static function db_value( $sql ) {
		global $wpdb;
		return $wpdb->get_var( $sql );
	}

	private static function db_column( $sql ) {
		global $wpdb;
		return (array) $wpdb->get_col( $sql );
	}

	public static function redirects() {
		self::guard( self::CAP_MANAGE );
		global $wpdb;
		$table = SSI_DB::table( 'redirects' );
		$state = is_string( $_GET['redirect_state'] ?? null ) ? sanitize_key( wp_unslash( $_GET['redirect_state'] ) ) : 'all';
		$review = is_string( $_GET['review_state'] ?? null ) ? sanitize_key( wp_unslash( $_GET['review_state'] ) ) : 'all';
		$origin = is_string( $_GET['import_source'] ?? null ) ? sanitize_key( wp_unslash( $_GET['import_source'] ) ) : '';
		$search = is_string( $_GET['redirect_search'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['redirect_search'] ) ) : '';
		$paged = max( 1, isset( $_GET['redirect_page'] ) ? absint( $_GET['redirect_page'] ) : 1 );
		$per_page = 50;
		$sort = is_string( $_GET['redirect_sort'] ?? null ) ? sanitize_key( wp_unslash( $_GET['redirect_sort'] ) ) : 'hits';
		$sort = in_array( $sort, array( 'source', 'target', 'hits', 'last_hit', 'updated' ), true ) ? $sort : 'hits';
		$direction = self::sort_direction( is_string( $_GET['redirect_dir'] ?? null ) ? wp_unslash( $_GET['redirect_dir'] ) : 'desc' );
		$order_by = array( 'source' => 'source_path', 'target' => 'target_url', 'hits' => 'hits', 'last_hit' => 'last_hit', 'updated' => 'updated_at' )[ $sort ];
		$where = array( '1=1' );
		if ( in_array( $state, array( 'enabled', 'disabled' ), true ) ) {
			$where[] = 'enabled=' . ( 'enabled' === $state ? '1' : '0' );
		}
		if ( in_array( $review, array( 'approved', 'review' ), true ) ) {
			$where[] = $wpdb->prepare( 'review_state=%s', $review );
		}
		if ( '' !== $origin ) {
			$where[] = $wpdb->prepare( 'import_source=%s', $origin );
		}
		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = $wpdb->prepare( '(source_path LIKE %s OR target_url LIKE %s)', $like, $like );
		}
		$where_sql = implode( ' AND ', $where );
		$total = (int) self::db_value( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}" );
		$rows = self::db_rows( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$order_by} {$direction},id DESC LIMIT %d OFFSET %d", $per_page, ( $paged - 1 ) * $per_page ), ARRAY_A );
		$origins = self::db_column( "SELECT DISTINCT import_source FROM {$table} WHERE import_source<>'' ORDER BY import_source" );
		$edit_id = is_string( $_GET['edit_redirect'] ?? null ) ? absint( $_GET['edit_redirect'] ) : 0;
		$edit = $edit_id ? $wpdb->get_row( $wpdb->prepare( "SELECT id,source_path,target_url,status_code,match_type,query_mode FROM {$table} WHERE id=%d", $edit_id ), ARRAY_A ) : null;
		$source_input = is_string( $_GET['source_path'] ?? null ) ? wp_unslash( $_GET['source_path'] ) : '';
		$source_path = SSI_Redirects::normalize_source( $source_input );
		$source_prefill = $edit['source_path'] ?? ( is_wp_error( $source_path ) ? '' : $source_input );
		$trace = get_transient( 'ssi_redirect_trace_' . get_current_user_id() );
		$verified = is_array( $trace ) && $edit && (int) $edit['id'] === (int) ( $trace['rule_id'] ?? 0 )
			&& 1 === (int) ( $_GET['use_verified'] ?? 0 ) && 200 === (int) ( $trace['verification']['code'] ?? 0 )
			? SSI_Redirects::validate_target( $trace['verification']['final_url'] ?? '' ) : '';
		$target_prefill = ( is_string( $verified ) && $verified ? $verified : null ) ?? $edit['target_url'] ?? ( is_wp_error( $source_path ) ? '' : SSI_Redirects::suggested_target( $source_path ) );
		$report = SSI_Redirect_Importer::latest_report();
		self::header( __( 'Redirect Manager', 'shongshoy-insights' ), __( 'Manage WordPress-origin rules, imports and chain checks. Exact rules take priority over patterns.', 'shongshoy-insights' ) );
		self::notice();
		echo '<div class="ssi-grid"><section class="ssi-panel"><div class="ssi-panel-head"><h2>' . ( $edit ? esc_html__( 'Edit redirect', 'shongshoy-insights' ) : esc_html__( 'Add redirect', 'shongshoy-insights' ) ) . '</h2></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssi-form"><input type="hidden" name="action" value="ssi_save_redirect">';
		wp_nonce_field( 'ssi_save_redirect' );
		if ( $edit ) {
			echo '<input type="hidden" name="redirect_id" value="' . esc_attr( $edit['id'] ) . '">';
		}
		echo '<label>' . esc_html__( 'Source path or URL', 'shongshoy-insights' ) . '<input type="text" name="source_path" value="' . esc_attr( $source_prefill ) . '" placeholder="/old-path/" maxlength="4096" ' . ( $edit ? 'readonly' : 'required' ) . '></label>';
		echo '<label>' . esc_html__( 'Destination path or URL', 'shongshoy-insights' ) . '<input type="text" name="target_url" value="' . esc_attr( $target_prefill ) . '" placeholder="/new-path/" maxlength="4096"></label>';
		if ( ! $edit ) {
			echo '<label>' . esc_html__( 'Match type', 'shongshoy-insights' ) . '<select name="match_type"><option value="exact">Exact</option><option value="prefix">Path prefix</option><option value="regex">Anchored regex</option></select></label>';
		}
		echo '<label>' . esc_html__( 'Incoming query on same-site destinations', 'shongshoy-insights' ) . '<select name="query_mode"><option value="drop">Discard</option><option value="preserve"' . selected( $edit['query_mode'] ?? '', 'preserve', false ) . '>Preserve when the destination has no query or fragment</option></select></label>';
		self::redirect_status_select( 'status_code', (int) ( $edit['status_code'] ?? 301 ) );
		echo '<button class="button button-primary" type="submit">' . esc_html__( 'Save redirect', 'shongshoy-insights' ) . '</button>';
		if ( $edit ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=shongshoy-insights-redirects' ) ) . '">' . esc_html__( 'Cancel edit', 'shongshoy-insights' ) . '</a>';
		}
		echo '</form></section><section class="ssi-panel"><div class="ssi-panel-head"><h2>' . esc_html__( 'Execution and hit tracking', 'shongshoy-insights' ) . '</h2></div><p class="ssi-status ' . ( SSI_Settings::get( 'redirects_enabled' ) ? 'is-ready' : 'is-muted' ) . '">';
		echo esc_html( SSI_Settings::get( 'redirects_enabled' ) ? __( 'Redirect execution is enabled.', 'shongshoy-insights' ) : __( 'Redirect execution is disabled in Settings.', 'shongshoy-insights' ) );
		echo '</p><p>' . esc_html__( 'The table shows saved origin hit history. Optional origin counts are written in daily batches when a persistent object cache is available. Edge-served requests are outside these counters.', 'shongshoy-insights' ) . '</p>';
		if ( SSI_Redirects::rank_math_redirects_active() ) {
			echo '<p>' . esc_html__( 'Rank Math’s Redirections module is active. Review overlapping rules before using both engines.', 'shongshoy-insights' ) . '</p>';
		}
		echo '</section></div>';
		self::trace_panel();

		$input = ! empty( $report['input'] ) && is_array( $report['input'] ) ? $report['input'] : array();
		echo '<section class="ssi-panel"><div class="ssi-panel-head"><h2>' . esc_html__( 'Paste multiple redirects', 'shongshoy-insights' ) . '</h2></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssi-form"><input type="hidden" name="action" value="ssi_import_redirect_text">';
		wp_nonce_field( 'ssi_import_redirect_text' );
		echo '<label>' . esc_html__( 'Shared destination (optional)', 'shongshoy-insights' ) . '<input type="text" name="shared_target" value="' . esc_attr( $input['target'] ?? '' ) . '" placeholder="/new-path/" maxlength="4096"></label>';
		self::redirect_status_select( 'shared_status', $input['status'] ?? 301 );
		echo '<label>' . esc_html__( 'Redirect list', 'shongshoy-insights' ) . '<textarea name="redirect_text" rows="6" maxlength="32768" aria-describedby="ssi-paste-help" required>' . esc_textarea( $input['text'] ?? '' ) . '</textarea></label>';
		echo '<p id="ssi-paste-help">' . esc_html__( 'Enter up to 100 lines. For a shared destination, enter one source per line. For different destinations, use comma- or tab-separated source, destination and optional status.', 'shongshoy-insights' ) . ' <code>/old-path,/new-path,301</code></p>';
		echo '<div class="ssi-row-actions"><button class="button" name="intent" value="preview">' . esc_html__( 'Preview batch', 'shongshoy-insights' ) . '</button><button class="button button-primary" name="intent" value="apply">' . esc_html__( 'Save valid redirects', 'shongshoy-insights' ) . '</button></div></form></section>';

		echo '<section class="ssi-panel"><div class="ssi-panel-head"><h2>' . esc_html__( 'Bulk import', 'shongshoy-insights' ) . '</h2></div><p>' . esc_html__( 'Preview an Insights JSON or CSV export, or the redirect section of a Rank Math JSON export. Existing conflicts are kept. Legacy pattern rules require individual review.', 'shongshoy-insights' ) . '</p>';
		echo '<form class="ssi-form" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssi_import_redirect_file">';
		wp_nonce_field( 'ssi_import_redirect_file' );
		echo '<label>' . esc_html__( 'Redirect file', 'shongshoy-insights' ) . '<input type="file" name="redirect_file" accept=".json,.csv,.htaccess,.txt" required></label><label class="ssi-check"><input type="checkbox" name="preview_only" value="1" checked> ' . esc_html__( 'Preview only (no rule changes)', 'shongshoy-insights' ) . '</label><button class="button" type="submit" data-preview-label="' . esc_attr__( 'Preview file', 'shongshoy-insights' ) . '" data-import-label="' . esc_attr__( 'Import previewed file', 'shongshoy-insights' ) . '">' . esc_html__( 'Preview file', 'shongshoy-insights' ) . '</button></form></section>';
		if ( $report ) {
			if ( ! empty( $report['preview'] ) ) { echo '<p class="ssi-inline-warning">' . esc_html( sprintf( __( 'Preview: %d eligible rules. No redirects were created or changed. Loop checks are repeated when importing.', 'shongshoy-insights' ), absint( $report['eligible'] ?? 0 ) ) ) . '</p>'; }
			echo '<section class="ssi-panel"><div class="ssi-panel-head"><h2>' . esc_html__( 'Last import', 'shongshoy-insights' ) . '</h2><span>' . esc_html( $report['finished_at'] ?? '' ) . '</span></div>';
			self::simple_table( array( 'Source', 'Received', 'Eligible', 'Created', 'Unchanged', 'Conflicts', 'Rejected', 'Review' ), array( array( $report['source'] ?? '—', absint( $report['received'] ?? 0 ) + absint( $report['parser_skipped'] ?? 0 ), absint( $report['eligible'] ?? 0 ), absint( $report['imported'] ?? 0 ), absint( $report['unchanged'] ?? 0 ), absint( $report['conflicts'] ?? 0 ), absint( $report['rejected'] ?? 0 ) + absint( $report['parser_skipped'] ?? 0 ), absint( $report['review'] ?? 0 ) ) ) );
			if ( ! empty( $report['preview_rows'] ) ) {
				echo '<details class="ssi-import-preview"><summary>' . esc_html__( 'Review eligible redirects', 'shongshoy-insights' ) . '</summary>';
				self::simple_table( array( 'Line', 'Source', 'Destination', 'Status' ), $report['preview_rows'] );
				echo '</details>';
			}
			$report_errors = array_merge( (array) ( $report['errors'] ?? array() ), (array) ( $report['parser_errors'] ?? array() ) );
			if ( $report_errors ) {
				echo '<details class="ssi-import-errors"><summary>' . esc_html__( 'Skipped items and conflicts', 'shongshoy-insights' ) . '</summary><ul><li>' . wp_kses_post( implode( '</li><li>', array_map( 'esc_html', array_slice( $report_errors, 0, 20 ) ) ) ) . '</li></ul></details>';
			}
			echo '</section>';
		}

		echo '<section class="ssi-panel"><div class="ssi-panel-head"><h2>' . esc_html__( 'Rules', 'shongshoy-insights' ) . '</h2><span>' . esc_html( number_format_i18n( $total ) ) . '</span>';
		foreach ( array( 'json' => 'JSON backup', 'csv' => 'CSV export', 'cloudflare' => 'Cloudflare CSV' ) as $format => $label ) {
			echo '<a class="button" href="' . esc_url( SSI_Redirect_Transfer::export_url( $format ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</div>';
		self::bulk_redirect_controls();
		echo '<form class="ssi-filter ssi-redirect-filter" method="get"><input type="hidden" name="page" value="shongshoy-insights-redirects"><label>' . esc_html__( 'Search', 'shongshoy-insights' ) . '<input type="search" name="redirect_search" value="' . esc_attr( $search ) . '"></label><label>' . esc_html__( 'State', 'shongshoy-insights' ) . '<select name="redirect_state"><option value="all">All</option><option value="enabled" ' . selected( $state, 'enabled', false ) . '>Enabled</option><option value="disabled" ' . selected( $state, 'disabled', false ) . '>Disabled</option></select></label><label>' . esc_html__( 'Review', 'shongshoy-insights' ) . '<select name="review_state"><option value="all">All</option><option value="approved" ' . selected( $review, 'approved', false ) . '>Approved</option><option value="review" ' . selected( $review, 'review', false ) . '>Needs review</option></select></label><label>' . esc_html__( 'Source', 'shongshoy-insights' ) . '<select name="import_source"><option value="">All</option>';
		foreach ( $origins as $item ) {
			echo '<option value="' . esc_attr( $item ) . '" ' . selected( $origin, $item, false ) . '>' . esc_html( str_replace( '_', ' ', $item ) ) . '</option>';
		}
		echo '</select></label><button class="button" type="submit">' . esc_html__( 'Filter', 'shongshoy-insights' ) . '</button></form>';
		$redirect_sort_args = array( 'page' => 'shongshoy-insights-redirects', 'redirect_state' => $state, 'review_state' => $review, 'import_source' => $origin, 'redirect_search' => $search );
		echo '<div class="ssi-table-wrap"><table class="widefat striped ssi-redirect-table"><thead><tr><th scope="col">Select</th><th>' . wp_kses_post( self::sort_header( __( 'Source', 'shongshoy-insights' ), 'source', $redirect_sort_args, $sort, $direction, 'redirect_sort', 'redirect_dir' ) ) . '</th><th>' . wp_kses_post( self::sort_header( __( 'Destination', 'shongshoy-insights' ), 'target', $redirect_sort_args, $sort, $direction, 'redirect_sort', 'redirect_dir' ) ) . '</th><th>' . esc_html__( 'Rule', 'shongshoy-insights' ) . '</th><th>' . esc_html__( 'Origin', 'shongshoy-insights' ) . '</th><th>' . wp_kses_post( self::sort_header( __( 'Hits', 'shongshoy-insights' ), 'hits', $redirect_sort_args, $sort, $direction, 'redirect_sort', 'redirect_dir' ) ) . '<br>' . wp_kses_post( self::sort_header( __( 'Last used', 'shongshoy-insights' ), 'last_hit', $redirect_sort_args, $sort, $direction, 'redirect_sort', 'redirect_dir' ) ) . '</th><th>' . esc_html__( 'Actions', 'shongshoy-insights' ) . '</th></tr></thead><tbody>';
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No redirects saved.', 'shongshoy-insights' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$edit_url = self::redirect_edit_url( $row['id'] );
			$fields = array( 'redirect_id' => $row['id'] );
			$toggle = self::redirect_row_action( 'ssi_toggle_redirect', $row['enabled'] ? __( 'Disable', 'shongshoy-insights' ) : __( 'Enable', 'shongshoy-insights' ), $fields + array( 'enabled' => $row['enabled'] ? '0' : '1' ), 'ssi_toggle_redirect_' . $row['id'] );
			$delete = self::redirect_row_action( 'ssi_delete_redirect', __( 'Delete', 'shongshoy-insights' ), $fields, 'ssi_delete_redirect_' . $row['id'], 'ssi-delete' );
			$rule_state = $row['enabled'] ? '<span class="ssi-status is-ready">Enabled</span>' : '<span class="ssi-status is-muted">Disabled</span>';
			if ( 'review' === $row['review_state'] ) {
				$rule_state .= ' <span class="ssi-status is-partial">Review</span>';
			}
			echo '<tr><td><input type="checkbox" form="ssi-redirect-bulk" name="rules[]" value="' . esc_attr( $row['id'] ) . '" aria-label="' . esc_attr( 'Select ' . $row['source_path'] ) . '"></td><td><code>' . esc_html( $row['source_path'] ) . '</code></td><td><a href="' . esc_url( $row['target_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $row['target_url'] ) . '</a></td><td>' . wp_kses_post( $rule_state ) . '<p>' . esc_html( $row['status_code'] . ' · ' . $row['match_type'] ) . '</p></td><td>' . esc_html( str_replace( '_', ' ', $row['import_source'] ) ) . ( $row['notes'] ? '<p>' . esc_html( $row['notes'] ) . '</p>' : '' ) . '</td><td>' . esc_html( number_format_i18n( $row['hits'] ) ) . '<p>' . esc_html( $row['last_hit'] ?: '—' ) . '</p></td><td><div class="ssi-row-actions"><a class="button button-small" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'shongshoy-insights' ) . '</a>' . $toggle . $delete . '</div></td></tr>';
		}
		echo '</tbody></table></div>';
		if ( $total > $per_page ) {
			$base = str_replace( '999999999', '%#%', add_query_arg( array( 'page' => 'shongshoy-insights-redirects', 'redirect_state' => $state, 'review_state' => $review, 'import_source' => $origin, 'redirect_search' => $search, 'redirect_sort' => $sort, 'redirect_dir' => $direction, 'redirect_page' => 999999999 ), admin_url( 'admin.php' ) ) );
			echo '<div class="ssi-pagination">' . wp_kses_post( paginate_links( array( 'base' => $base, 'format' => '', 'current' => $paged, 'total' => (int) ceil( $total / $per_page ) ) ) ) . '</div>';
		}
		echo '</section></div>';
	}

	private static function redirect_edit_url( $id ) {
		return add_query_arg( array( 'page' => 'shongshoy-insights-redirects', 'edit_redirect' => absint( $id ) ), admin_url( 'admin.php' ) );
	}

	private static function redirect_status_select( $name, $status ) {
		$options = array(
			301 => __( '301 Permanent', 'shongshoy-insights' ),
			302 => __( '302 Temporary', 'shongshoy-insights' ),
			307 => __( '307 Temporary', 'shongshoy-insights' ),
			308 => __( '308 Permanent', 'shongshoy-insights' ),
			410 => __( '410 Gone', 'shongshoy-insights' ),
			451 => __( '451 Unavailable for legal reasons', 'shongshoy-insights' ),
		);
		echo '<label>' . esc_html__( 'Status', 'shongshoy-insights' ) . '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $code => $label ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $status, $code, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
	}

	private static function redirect_row_action( $action, $label, array $fields, $nonce, $class = '' ) {
		$html = '<form class="ssi-row-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		foreach ( $fields as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		return $html . '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $nonce ) ) . '"><button type="submit" class="button button-small ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	private static function simple_table( array $headers, array $rows, $empty = '', $allow_html = false, $table_class = '', $headers_are_html = false ) {
		$table_class = $table_class ? ' ' . sanitize_html_class( $table_class ) : '';
		$allowed = wp_kses_allowed_html( 'post' );
		if ( ' ssi-404-table' === $table_class ) {
			$allowed['input'] = array( 'class' => true, 'type' => true, 'form' => true, 'name' => true, 'value' => true, 'aria-label' => true );
			$allowed['form'] = array( 'class' => true, 'method' => true, 'action' => true );
			$allowed['button'] = array( 'type' => true, 'class' => true );
		}
		echo '<div class="ssi-table-wrap"><table class="widefat striped ssi-data-table' . esc_attr( $table_class ) . '"><thead><tr>';
		foreach ( $headers as $header ) {
			echo '<th>' . ( $headers_are_html ? wp_kses( $header, $allowed ) : esc_html( $header ) ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="' . esc_attr( count( $headers ) ) . '">' . esc_html( $empty ?: __( 'No data yet.', 'shongshoy-insights' ) ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				echo '<td>' . ( $allow_html ? wp_kses( $cell, $allowed ) : esc_html( (string) $cell ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function sort_direction( $direction ) {
		return 'asc' === strtolower( (string) $direction ) ? 'asc' : 'desc';
	}

	private static function sort_header( $label, $key, array $base_args, $current, $direction, $sort_arg, $direction_arg ) {
		$next_direction = $key === $current && 'desc' === $direction ? 'asc' : 'desc';
		$args           = array_merge( $base_args, array( $sort_arg => $key, $direction_arg => $next_direction ) );
		$url            = add_query_arg( $args, admin_url( 'admin.php' ) );
		$arrow          = '';
		$aria_sort      = '';
		if ( $key === $current ) {
			$arrow     = ' <span class="ssi-sort-indicator" aria-hidden="true">' . ( 'asc' === $direction ? '&#9650;' : '&#9660;' ) . '</span>';
			$aria_sort = ' aria-sort="' . ( 'asc' === $direction ? 'ascending' : 'descending' ) . '"';
		}
		return '<a class="ssi-sort-link" href="' . esc_url( $url ) . '"' . $aria_sort . ' aria-label="' . esc_attr( sprintf( __( 'Sort by %s', 'shongshoy-insights' ), $label ) ) . '">' . esc_html( $label ) . $arrow . '</a>';
	}

}
