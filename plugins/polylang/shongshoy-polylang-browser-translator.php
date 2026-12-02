<?php
/**
 * On-device browser translation assistant for post drafts.
 *
 * Translation runs in the administrator's browser. The server only reads the
 * saved source post and creates a draft after an explicit confirmation.
 *
 * @package Polylang
 */

defined( 'ABSPATH' ) || exit;

final class Shongshoy_Polylang_Browser_Translator {
	const NONCE_ACTION = 'shongshoy_polylang_browser_translate_';
	const LOCK_PREFIX  = 'sspll_draft_';
	const MAX_CONTENT  = 2097152;

	/**
	 * Registers editor-only hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ), 30 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_shongshoy_polylang_browser_translation_source', array( __CLASS__, 'ajax_source' ) );
		add_action( 'wp_ajax_shongshoy_polylang_browser_translation_create_draft', array( __CLASS__, 'ajax_create_draft' ) );
		add_action( 'wp_ajax_shongshoy_polylang_cloud_translation_support', array( __CLASS__, 'ajax_cloud_support' ) );
		add_action( 'wp_ajax_shongshoy_polylang_cloud_translation_chunk', array( __CLASS__, 'ajax_cloud_chunk' ) );
	}

	/**
	 * Adds the assistant to translated post types.
	 *
	 * @return void
	 */
	public static function add_meta_boxes() {
		if ( ! class_exists( 'Shongshoy_Polylang_Bridge' ) ) {
			return;
		}

		$post_types = get_post_types( array( 'show_ui' => true ), 'names' );
		foreach ( $post_types as $post_type ) {
			if ( 'attachment' === $post_type || ! Shongshoy_Polylang_Bridge::is_translated_post_type( $post_type ) ) {
				continue;
			}

			add_meta_box(
				'shongshoy-polylang-browser-translator',
				__( 'Translation Assistant', 'polylang' ),
				array( __CLASS__, 'render_meta_box' ),
				$post_type,
				'normal',
				'default'
			);
		}
	}

	/**
	 * Renders the editor assistant.
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public static function render_meta_box( $post ) {
		if ( ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$source_lang  = Shongshoy_Polylang_Bridge::get_post_language( $post->ID );
		$languages    = Shongshoy_Polylang_Bridge::language_details();
		$translations = Shongshoy_Polylang_Bridge::get_post_translations( $post->ID );
		$available    = array_diff_key( $languages, $translations );
		unset( $available[ $source_lang ] );

		echo '<div class="ss-pll-translator" data-ss-pll-translator>';
		self::render_source_freshness( $post );
		if ( ! $post->ID || 'auto-draft' === $post->post_status || '' === $source_lang ) {
			echo '<p>' . esc_html__( 'Save the source post and assign its language before starting a browser translation.', 'polylang' ) . '</p></div>';
			return;
		}

		if ( ! empty( $translations ) ) {
			echo '<div class="ss-pll-translator__existing"><strong>' . esc_html__( 'Linked translations:', 'polylang' ) . '</strong> ';
			$links = array();
			foreach ( $translations as $lang => $translation_id ) {
				if ( (int) $translation_id === (int) $post->ID ) {
					continue;
				}
				$label   = isset( $languages[ $lang ]['name'] ) ? $languages[ $lang ]['name'] : strtoupper( $lang );
				$edit_url = get_edit_post_link( $translation_id, 'raw' );
				if ( $edit_url ) {
					$links[] = '<a href="' . esc_url( $edit_url ) . '">' . esc_html( $label ) . '</a>';
				}
			}
			echo wp_kses_post( $links ? implode( ', ', $links ) : esc_html__( 'None', 'polylang' ) );
			echo '</div>';
		}

		if ( empty( $available ) ) {
			echo '<p>' . esc_html__( 'This post already has a linked translation in every configured language.', 'polylang' ) . '</p></div>';
			return;
		}
		?>
		<div class="ss-pll-translator__controls">
			<?php $provider = Shongshoy_Polylang_Translation_Settings::get()['provider']; ?>
			<label for="ss-pll-editor-provider"><?php esc_html_e( 'Provider', 'polylang' ); ?></label>
			<select id="ss-pll-editor-provider" data-ss-pll-provider>
				<option value="browser" <?php selected( $provider, 'browser' ); ?>>Browser Translator</option>
				<option value="cloudflare" <?php selected( $provider, 'cloudflare' ); ?>>Cloudflare AI · M2M100</option>
			</select>
			<label for="ss-pll-translation-target"><strong><?php esc_html_e( 'Translate to', 'polylang' ); ?></strong></label>
			<select id="ss-pll-translation-target" data-ss-pll-target>
				<?php foreach ( $available as $lang => $language ) : ?>
					<option value="<?php echo esc_attr( $lang ); ?>"><?php echo esc_html( $language['name'] . ' (' . $lang . ')' ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="button" data-ss-pll-check><?php esc_html_e( 'Check support', 'polylang' ); ?></button>
			<button type="button" class="button button-primary" data-ss-pll-translate><?php esc_html_e( 'Translate saved content', 'polylang' ); ?></button>
			<button type="button" class="button" data-ss-pll-cancel hidden><?php esc_html_e( 'Cancel', 'polylang' ); ?></button>
			<button type="button" class="button" data-ss-pll-resume hidden><?php esc_html_e( 'Resume translation', 'polylang' ); ?></button>
		</div>
		<fieldset class="ss-pll-translator__scope">
			<legend><strong><?php esc_html_e( 'Translate fields', 'polylang' ); ?></strong></legend>
			<label><input type="checkbox" value="title" data-ss-pll-scope checked> <?php esc_html_e( 'Title', 'polylang' ); ?></label>
			<label><input type="checkbox" value="excerpt" data-ss-pll-scope checked> <?php esc_html_e( 'Excerpt', 'polylang' ); ?></label>
			<label><input type="checkbox" value="content" data-ss-pll-scope checked> <?php esc_html_e( 'Content', 'polylang' ); ?></label>
			<?php if ( class_exists( 'Shongshoy_Polylang_Translation_Settings' ) ) : ?>
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=' . Shongshoy_Polylang_Translation_Settings::PAGE_SLUG ) ); ?>"><?php esc_html_e( 'Configure terminology and safety', 'polylang' ); ?></a>
			<?php endif; ?>
		</fieldset>
		<p class="description"><?php esc_html_e( 'Browser translation stays on-device. Cloudflare sends text parts through WordPress to the configured Worker and may use paid quota. Neither provider publishes automatically.', 'polylang' ); ?></p>
		<div class="ss-pll-translator__status" data-ss-pll-status role="status" aria-live="polite"></div>
		<progress class="ss-pll-translator__progress" data-ss-pll-progress max="100" value="0" hidden></progress>
		<div class="ss-pll-translator__preview" data-ss-pll-preview hidden>
			<p><label for="ss-pll-translated-title"><strong><?php esc_html_e( 'Translated title', 'polylang' ); ?></strong></label></p>
			<input type="text" id="ss-pll-translated-title" class="widefat" data-ss-pll-title>
			<p><label for="ss-pll-translated-excerpt"><strong><?php esc_html_e( 'Translated excerpt', 'polylang' ); ?></strong></label></p>
			<textarea id="ss-pll-translated-excerpt" class="widefat" rows="4" data-ss-pll-excerpt></textarea>
			<p><label for="ss-pll-translated-content"><strong><?php esc_html_e( 'Translated content', 'polylang' ); ?></strong></label></p>
			<textarea id="ss-pll-translated-content" class="widefat code" rows="16" data-ss-pll-content></textarea>
			<div class="ss-pll-translator__quality" data-ss-pll-quality role="status" aria-live="polite"></div>
			<p class="description"><?php esc_html_e( 'Review names, quotations, citations, shortcodes, block markup and specialist terminology before creating the draft.', 'polylang' ); ?></p>
			<p><button type="button" class="button button-primary" data-ss-pll-create><?php esc_html_e( 'Create linked draft', 'polylang' ); ?></button></p>
		</div>
		<?php
		echo '</div>';
	}

	/**
	 * Shows whether a browser-created translation still matches its saved source.
	 * Older drafts without a fingerprint fall back to their creation timestamp.
	 *
	 * @param WP_Post $post Current translated post.
	 * @return void
	 */
	private static function render_source_freshness( WP_Post $post ) {
		$source_value = get_post_meta( $post->ID, '_shongshoy_translation_source_post', true );
		$source_id = is_scalar( $source_value ) ? absint( $source_value ) : 0;
		if ( ! $source_id || $source_id === (int) $post->ID ) {
			return;
		}

		if ( ! current_user_can( 'read_post', $source_id ) ) {
			return;
		}
		$source = get_post( $source_id );
		if ( ! $source instanceof WP_Post || 'trash' === $source->post_status ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The source post recorded for this translation is missing or in the trash.', 'polylang' ) . '</p></div>';
			return;
		}

		$stored_fingerprint = get_post_meta( $post->ID, '_shongshoy_translation_source_fingerprint', true );
		$stored_fingerprint = is_string( $stored_fingerprint ) ? $stored_fingerprint : '';
		$is_stale           = '' !== $stored_fingerprint && ! hash_equals( $stored_fingerprint, self::source_fingerprint( $source ) );
		$verified           = '' !== $stored_fingerprint;
		if ( '' === $stored_fingerprint ) {
			$created_value = get_post_meta( $post->ID, '_shongshoy_translation_created_at', true );
			$created  = is_string( $created_value ) && '' !== $created_value ? strtotime( $created_value ) : false;
			$modified = strtotime( $source->post_modified_gmt . ' UTC' );
			$is_stale = $created && $modified && $modified > $created;
			$verified = $created && $modified;
		}

		$source_link = get_edit_post_link( $source_id, 'raw' );
		if ( $is_stale ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Source content changed after this translation was created.', 'polylang' ) . '</strong> ' . esc_html__( 'Review the linked translation before publishing or updating it.', 'polylang' );
		} elseif ( $verified ) {
			echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Translation source is unchanged.', 'polylang' ) . '</strong>';
		} else {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Translation source freshness could not be verified. Review the source post.', 'polylang' ) . '</strong>';
		}
		if ( $source_link ) {
			echo ' <a href="' . esc_url( $source_link ) . '">' . esc_html__( 'Open source post', 'polylang' ) . '</a>';
		}
		echo '</p></div>';
	}

	/**
	 * Loads assets only on supported post edit screens.
	 *
	 * @param string $hook_suffix Current admin hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || ! class_exists( 'Shongshoy_Polylang_Bridge' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || empty( $screen->post_type ) || ! Shongshoy_Polylang_Bridge::is_translated_post_type( $screen->post_type ) ) {
			return;
		}

		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $post_id ) {
			return;
		}

		$asset_url = plugin_dir_url( POLYLANG_FILE ) . 'assets/';
		wp_enqueue_style( 'shongshoy-polylang-browser-translator', $asset_url . 'browser-translator.css', array(), SHONGSHOY_POLYLANG_CORE_VERSION );
		wp_enqueue_script( 'shongshoy-polylang-browser-translator', $asset_url . 'browser-translator.js', array(), SHONGSHOY_POLYLANG_CORE_VERSION, true );
		wp_localize_script(
			'shongshoy-polylang-browser-translator',
			'ShongshoyPolylangBrowserTranslator',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION . $post_id ),
				'postId'  => $post_id,
				'provider' => Shongshoy_Polylang_Translation_Settings::get()['provider'],
				'strings' => array(
					'checking'         => __( 'Checking browser translation support...', 'polylang' ),
					'unsupported'      => __( 'This browser does not provide the built-in Translator API. Use a supported desktop browser or translate manually.', 'polylang' ),
					'unavailable'      => __( 'Translation is unavailable for this language pair in this browser.', 'polylang' ),
					'download'         => __( 'The browser needs to download its language model. Translation will remain on this device.', 'polylang' ),
					'ready'            => __( 'Browser translation is ready.', 'polylang' ),
					'loading'          => __( 'Loading the saved source post...', 'polylang' ),
					'translating'      => __( 'Translating saved content...', 'polylang' ),
					'cancelled'        => __( 'Translation cancelled. No draft was created.', 'polylang' ),
					'previewReady'     => __( 'Translation preview is ready. Review it before creating the draft.', 'polylang' ),
					'qualityPassed'     => __( 'Integrity checks passed.', 'polylang' ),
					'qualityBlocked'    => __( 'Draft creation is blocked until critical integrity errors are resolved.', 'polylang' ),
					'structureChanged'  => __( 'Protected Gutenberg, HTML, shortcode or URL structure changed.', 'polylang' ),
					'arabicChanged'     => __( 'One or more protected Arabic quotations changed.', 'polylang' ),
					'footnotesChanged'  => __( 'A Shongshoy footnote delimiter changed.', 'polylang' ),
					'bengaliResidue'    => __( 'Bengali characters remain in the English preview:', 'polylang' ),
					'bengaliResidueExamples' => __( 'Examples:', 'polylang' ),
					'protectedBengali'  => __( 'Bengali remains in protected code (kept intentionally; review the inline glossary setting):', 'polylang' ),
					'contextFallback'   => __( 'Some passages used protected-fragment translation. Review their sentence flow:', 'polylang' ),
					'emptyTranslation'  => __( 'The browser returned an empty translation. The source was not changed.', 'polylang' ),
					'oldLabel'          => __( 'A Bengali translation or meaning label remains in the English preview.', 'polylang' ),
					'repeatedWords'     => __( 'Possible repeated English words were detected.', 'polylang' ),
					'joinedWords'       => __( 'Possible words joined without a space were detected:', 'polylang' ),
					'creating'         => __( 'Creating the linked draft...', 'polylang' ),
					'created'          => __( 'Linked draft created.', 'polylang' ),
					'genericError'     => __( 'The translation could not be completed.', 'polylang' ),
					'emptyTitle'       => __( 'Add a translated title before creating the draft.', 'polylang' ),
					'editDraft'        => __( 'Edit draft', 'polylang' ),
				),
			)
		);
	}

	/**
	 * Returns saved source content to an authorized editor.
	 *
	 * @return void
	 */
	public static function ajax_source() {
		$context = self::request_context();
		if ( is_wp_error( $context ) ) {
			self::send_error( $context );
		}

		$post = $context['post'];
		$provider = isset( $_POST['provider'] ) && is_string( $_POST['provider'] ) && in_array( $_POST['provider'], array( 'browser', 'cloudflare' ), true ) ? $_POST['provider'] : Shongshoy_Polylang_Translation_Settings::get()['provider'];
		$settings = Shongshoy_Polylang_Translation_Settings::get();
		$cloud = Shongshoy_Polylang_Cloud_Translator::status();
		wp_send_json_success(
			array(
				'provider'        => $provider,
				'cloud'           => array( 'configured' => $cloud['configured'], 'revision' => $cloud['revision'], 'chunkSize' => $settings['cloud_chunk_size'] ),
				'sourceLanguage'  => $context['source_language'],
				'targetLanguage'  => $context['target_language'],
				'targetSlug'      => $context['target_slug'],
				'sourceSignature' => self::source_signature( $post ),
				'title'           => (string) $post->post_title,
				'excerpt'         => (string) $post->post_excerpt,
				'content'         => (string) $post->post_content,
				'profile'         => class_exists( 'Shongshoy_Polylang_Translation_Settings' ) ? Shongshoy_Polylang_Translation_Settings::browser_profile( $context['source_language'], $context['target_language'] ) : array(),
			)
		);
	}

	private static function cloud_context() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { return new WP_Error( 'method', __( 'Use a POST translation request.', 'polylang' ) ); }
		$context = self::request_context(); if ( is_wp_error( $context ) ) { return $context; }
		$signature = isset( $_POST['source_signature'] ) && is_string( $_POST['source_signature'] ) ? wp_unslash( $_POST['source_signature'] ) : '';
		$revision = isset( $_POST['connection_revision'] ) && is_string( $_POST['connection_revision'] ) ? wp_unslash( $_POST['connection_revision'] ) : '';
		$status = Shongshoy_Polylang_Cloud_Translator::status();
		if ( ! hash_equals( self::source_signature( $context['post'] ), $signature ) || ! hash_equals( $status['revision'], $revision ) ) { return new WP_Error( 'changed', __( 'The source or Cloudflare connection changed. Load the source again; old partial results cannot be combined.', 'polylang' ) ); }
		return $context;
	}

	public static function ajax_cloud_support() {
		$context = self::cloud_context(); if ( is_wp_error( $context ) ) { self::send_error( $context ); }
		$result = Shongshoy_Polylang_Cloud_Translator::call();
		if ( is_wp_error( $result ) ) { self::send_error( $result ); }
		$source = Shongshoy_Polylang_Cloud_Translator::language( $context['source_language'] );
		$target = Shongshoy_Polylang_Cloud_Translator::language( $context['target_language'] );
		if ( ! in_array( $source, $result['languages'] ?? array(), true ) || ! in_array( $target, $result['languages'] ?? array(), true ) ) { self::send_error( new WP_Error( 'language', __( 'The translation Worker does not support this language pair.', 'polylang' ) ) ); }
		wp_send_json_success( array( 'available' => true ) );
	}

	public static function ajax_cloud_chunk() {
		$context = self::cloud_context(); if ( is_wp_error( $context ) ) { self::send_error( $context ); }
		$text = isset( $_POST['text'] ) && is_string( $_POST['text'] ) ? wp_unslash( $_POST['text'] ) : null;
		if ( null === $text ) { self::send_error( new WP_Error( 'text', __( 'A text part is required.', 'polylang' ) ) ); }
		global $wpdb;
		$lock = 'sspll_cloud_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix . '|' . get_current_user_id() ), 0, 35 );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) { self::send_error( new WP_Error( 'busy', __( 'Another translation part is running for this account. Wait and resume.', 'polylang' ) ) ); }
		try { $result = Shongshoy_Polylang_Cloud_Translator::call( $text, $context['source_language'], $context['target_language'] ); }
		finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
		if ( is_wp_error( $result ) ) { self::send_error( $result ); }
		wp_send_json_success( array( 'translatedText' => $result ) );
	}

	/**
	 * Creates a new draft and links it to the source translation group.
	 *
	 * @return void
	 */
	public static function ajax_create_draft() {
		$context = self::request_context();
		if ( is_wp_error( $context ) ) {
			self::send_error( $context );
		}

		$lock = self::acquire_lock();
		if ( is_wp_error( $lock ) ) {
			self::send_error( $lock );
		}

		try {
			$result = self::create_linked_draft( $context );
		} finally {
			// Do not leave a stale lock behind if a WordPress callback throws.
			self::release_lock( $lock );
		}

		if ( is_wp_error( $result ) ) {
			self::send_error( $result );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Validates the common AJAX request data.
	 *
	 * @return array|WP_Error
	 */
	private static function request_context() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! is_user_logged_in() ) {
			return new WP_Error( 'forbidden', __( 'Sign in and submit the translation tools from the post editor.', 'polylang' ) );
		}
		foreach ( array( 'post_id', 'nonce', 'target_lang' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && ! is_scalar( $_POST[ $key ] ) ) { return new WP_Error( 'invalid_request', __( 'Invalid translation request. Reload the editor and try again.', 'polylang' ) ); }
		}
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$nonce   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$target  = isset( $_POST['target_lang'] ) ? sanitize_key( wp_unslash( $_POST['target_lang'] ) ) : '';

		if ( ! $post_id || ! wp_verify_nonce( $nonce, self::NONCE_ACTION . $post_id ) ) {
			return new WP_Error( 'invalid_nonce', __( 'The translation request expired. Reload the editor and try again.', 'polylang' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || wp_is_post_revision( $post_id ) || in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) ) {
			return new WP_Error( 'invalid_source', __( 'The source post could not be found.', 'polylang' ) );
		}

		if ( ! current_user_can( 'read_post', $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to translate this post.', 'polylang' ) );
		}

		if ( strlen( $post->post_title ) > 5000 || strlen( $post->post_content ) > self::MAX_CONTENT || strlen( $post->post_excerpt ) > self::MAX_CONTENT ) {
			return new WP_Error( 'source_too_large', __( 'The source exceeds the translation assistant limit.', 'polylang' ) );
		}

		$post_type = get_post_type_object( $post->post_type );
		if ( ! $post_type || ! Shongshoy_Polylang_Bridge::is_translated_post_type( $post->post_type ) ) {
			return new WP_Error( 'unsupported_post_type', __( 'This post type is not configured for translation.', 'polylang' ) );
		}

		$create_capability = isset( $post_type->cap->create_posts ) ? $post_type->cap->create_posts : $post_type->cap->edit_posts;
		if ( ! current_user_can( $create_capability ) ) {
			return new WP_Error( 'cannot_create', __( 'You are not allowed to create this type of post.', 'polylang' ) );
		}

		$languages   = Shongshoy_Polylang_Bridge::language_details();
		$source_lang = Shongshoy_Polylang_Bridge::get_post_language( $post_id );
		if ( ! $source_lang || ! isset( $languages[ $source_lang ], $languages[ $target ] ) || $source_lang === $target ) {
			return new WP_Error( 'invalid_language_pair', __( 'Choose a different configured target language.', 'polylang' ) );
		}

		if ( Shongshoy_Polylang_Bridge::get_translated_post_id( $post_id, $target ) ) {
			return new WP_Error( 'translation_exists', __( 'A linked translation already exists for the selected language.', 'polylang' ) );
		}

		return array(
			'post'            => $post,
			'source_slug'     => $source_lang,
			'target_slug'     => $target,
			'source_language' => self::browser_language_code( $languages[ $source_lang ] ),
			'target_language' => self::browser_language_code( $languages[ $target ] ),
		);
	}

	/**
	 * Selects a browser-compatible BCP 47 language code.
	 *
	 * @param array $language Language details.
	 * @return string
	 */
	private static function browser_language_code( array $language ) {
		$slug = isset( $language['slug'] ) ? str_replace( '_', '-', strtolower( sanitize_text_field( $language['slug'] ) ) ) : '';
		if ( preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $slug ) ) {
			return $slug;
		}

		$value = ! empty( $language['w3c'] ) ? $language['w3c'] : ( ! empty( $language['locale'] ) ? $language['locale'] : $slug );
		return str_replace( '_', '-', sanitize_text_field( $value ) );
	}

	/**
	 * Inserts, assigns and links the translated draft.
	 *
	 * @param array $context Validated request context.
	 * @return array|WP_Error
	 */
	private static function create_linked_draft( array $context ) {
		foreach ( array( 'source_signature', 'title', 'excerpt', 'content' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && ! is_string( $_POST[ $key ] ) ) { return new WP_Error( 'invalid_request', __( 'Invalid translated content. Reload the editor and try again.', 'polylang' ) ); }
		}
		clean_post_cache( $context['post']->ID );
		$source = get_post( $context['post']->ID );
		if ( ! $source instanceof WP_Post || in_array( $source->post_status, array( 'auto-draft', 'trash' ), true ) || ! current_user_can( 'edit_post', $source->ID ) ) {
			return new WP_Error( 'forbidden', __( 'The source can no longer be edited.', 'polylang' ) );
		}
		$target    = $context['target_slug'];
		$signature = isset( $_POST['source_signature'] ) ? sanitize_text_field( wp_unslash( $_POST['source_signature'] ) ) : '';
		$title     = isset( $_POST['title'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['title'] ) ) ) : '';
		$excerpt   = isset( $_POST['excerpt'] ) ? wp_unslash( $_POST['excerpt'] ) : '';
		$content   = isset( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : '';

		if ( ! $signature || ! hash_equals( self::source_signature( $source ), $signature ) ) {
			return new WP_Error( 'source_changed', __( 'The source post changed after translation started. Reload the saved content and translate it again.', 'polylang' ) );
		}
		if ( Shongshoy_Polylang_Bridge::get_translated_post_id( $source->ID, $target ) ) {
			return new WP_Error( 'translation_exists', __( 'A linked translation already exists for the selected language.', 'polylang' ) );
		}

		if ( '' === $title ) {
			return new WP_Error( 'empty_title', __( 'A translated title is required.', 'polylang' ) );
		}
		if ( strlen( $title ) > 5000 || strlen( $content ) > self::MAX_CONTENT || strlen( $excerpt ) > self::MAX_CONTENT ) {
			return new WP_Error( 'translation_too_large', __( 'The translated draft is larger than the safe import limit.', 'polylang' ) );
		}

		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$content = wp_kses_post( $content );
			$excerpt = wp_kses_post( $excerpt );
		}

		$profile = Shongshoy_Polylang_Translation_Settings::browser_profile( $context['source_language'], $context['target_language'] );
		$integrity_warnings = self::translation_integrity_warnings( $source, $title, $excerpt, $content, $profile );
		if ( $integrity_warnings ) {
			return new WP_Error(
				'translation_integrity_failed',
				__( 'The draft was not created because protected source structure changed: ', 'polylang' ) . implode( ' ', $integrity_warnings )
			);
		}

		$existing = Shongshoy_Polylang_Bridge::get_post_translations( $source->ID );
		foreach ( $existing as $id ) {
			if ( ! current_user_can( 'edit_post', $id ) ) {
				return new WP_Error( 'forbidden_relationship', __( 'Ask an editor with access to the existing translations to link this draft.', 'polylang' ) );
			}
		}
		$type = get_post_type_object( $source->post_type );
		if ( ! $type || ! current_user_can( $type->cap->create_posts ) || Shongshoy_Polylang_Bridge::get_post_language( $source->ID ) !== $context['source_slug'] ) {
			return new WP_Error( 'source_changed', __( 'The source language or creation permissions changed.', 'polylang' ) );
		}
		$author = current_user_can( $type->cap->edit_others_posts ) ? (int) $source->post_author : get_current_user_id();
		$parent = $source->post_parent ? Shongshoy_Polylang_Bridge::get_translated_post_id( $source->post_parent, $target ) : 0;
		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => $source->post_type,
					'post_status'    => 'draft',
					'post_title'     => $title,
					'post_excerpt'   => $excerpt,
					'post_content'   => $content,
					'post_author'    => $author,
					'post_parent'    => (int) $parent,
					'menu_order'     => (int) $source->menu_order,
					'comment_status' => $source->comment_status,
					'ping_status'    => $source->ping_status,
				)
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		if ( ! Shongshoy_Polylang_Bridge::set_post_language( $new_id, $target ) ) {
			self::rollback_draft( $new_id );
			return new WP_Error( 'language_assignment_failed', __( 'The draft was not created because its language could not be verified.', 'polylang' ) );
		}

		$translations = Shongshoy_Polylang_Bridge::get_post_translations( $source->ID );
		if ( $translations !== $existing || isset( $translations[ $target ] ) || ! get_post( $source->ID ) || self::source_signature( get_post( $source->ID ) ) !== $signature ) {
			self::rollback_draft( $new_id );
			return new WP_Error( 'source_changed', __( 'The source or its translations changed while creating the draft.', 'polylang' ) );
		}
		$translations[ $context['source_slug'] ] = (int) $source->ID;
		$translations[ $target ]                 = (int) $new_id;
		$relationship_check = Shongshoy_Polylang_Bridge::validate_post_translation_relationship( $translations );
		if ( is_wp_error( $relationship_check ) || ! Shongshoy_Polylang_Bridge::save_post_translations( $translations ) ) {
			self::rollback_draft( $new_id );
			return is_wp_error( $relationship_check ) ? $relationship_check : new WP_Error( 'relationship_failed', __( 'The draft was rolled back because the translation relationship could not be verified.', 'polylang' ) );
		}

		$warnings = array_merge( $integrity_warnings, self::copy_taxonomies( $source, $new_id, $target ) );
		self::copy_shared_meta( $source->ID, $new_id, $target );
		update_post_meta( $new_id, '_shongshoy_translation_source_post', (int) $source->ID );
		update_post_meta( $new_id, '_shongshoy_translation_source_fingerprint', self::source_fingerprint( $source ) );
		update_post_meta( $new_id, '_shongshoy_translation_source_modified_gmt', (string) $source->post_modified_gmt );
		update_post_meta( $new_id, '_shongshoy_translation_source_language', sanitize_key( $context['source_slug'] ) );
		update_post_meta( $new_id, '_shongshoy_translation_target_language', sanitize_key( $target ) );
		update_post_meta( $new_id, '_shongshoy_translation_provider', isset( $_POST['provider'] ) && 'cloudflare' === $_POST['provider'] ? 'cloudflare-m2m100' : 'browser-on-device' );
		update_post_meta( $new_id, '_shongshoy_translation_created_at', gmdate( 'c' ) );

		do_action( 'shongshoy_polylang_browser_translation_draft_created', $new_id, $source->ID, $target );

		return array(
			'postId'  => (int) $new_id,
			'editUrl' => get_edit_post_link( $new_id, 'raw' ),
			'warnings' => $warnings,
		);
	}

	/**
	 * Fingerprints the exact saved fields being translated.
	 *
	 * @param WP_Post $post Source post.
	 * @return string
	 */
	private static function source_signature( WP_Post $post ) {
		return hash_hmac( 'sha256', self::source_fingerprint( $post ), wp_salt( 'nonce' ) );
	}

	/**
	 * Creates a deterministic saved-content fingerprint for later freshness checks.
	 *
	 * @param WP_Post $post Source post.
	 * @return string
	 */
	private static function source_fingerprint( WP_Post $post ) {
		$value = implode(
			'|',
			array(
				(int) $post->ID,
				(string) $post->post_modified_gmt,
				(string) $post->post_title,
				(string) $post->post_excerpt,
				(string) $post->post_content,
			)
		);
		return hash( 'sha256', $value );
	}

	/**
	 * Detects protected source material changed in the submitted preview.
	 *
	 * @param WP_Post $source Source post.
	 * @param string  $title Translated title.
	 * @param string  $excerpt Translated excerpt.
	 * @param string  $content Translated content.
	 * @param array   $profile Server-validated language and glossary profile.
	 * @return string[]
	 */
	private static function translation_integrity_warnings( WP_Post $source, $title, $excerpt, $content, array $profile = array() ) {
		$warnings = array();
		$pairs    = array(
			array( (string) $source->post_excerpt, (string) $excerpt ),
			array( (string) $source->post_content, (string) $content ),
		);

		foreach ( $pairs as $pair ) {
			$source_tokens = self::protected_structure( $pair[0] );
			$target_tokens = self::protected_structure( $pair[1] );
			$matches = count( $source_tokens ) === count( $target_tokens );
			foreach ( $source_tokens as $index => $token ) {
				$received = $target_tokens[ $index ] ?? null;
				if ( $token !== $received && Shongshoy_Polylang_Translation_Settings::inline_code_translation( $token, $profile ) !== $received ) {
					$matches = false;
					break;
				}
			}
			if ( ! $matches ) {
				$warnings[] = __( 'Gutenberg, HTML, shortcode, URL or footnote structure does not match the source.', 'polylang' );
			}
			if ( self::citation_envelope_count( $pair[0] ) !== self::citation_envelope_count( $pair[1] ) ) {
				$warnings[] = __( 'A Shongshoy footnote delimiter changed.', 'polylang' );
			}
		}

		$settings = class_exists( 'Shongshoy_Polylang_Translation_Settings' ) ? Shongshoy_Polylang_Translation_Settings::get() : array( 'preserve_arabic' => 1 );
		if ( ! empty( $settings['preserve_arabic'] ) ) {
			$source_arabic = self::arabic_runs( implode( "\n", array( $source->post_title, $source->post_excerpt, $source->post_content ) ) );
			$target_arabic = self::arabic_runs( implode( "\n", array( $title, $excerpt, $content ) ) );
			if ( $source_arabic !== $target_arabic ) {
				$warnings[] = __( 'Protected Arabic text does not match the source.', 'polylang' );
			}
		}

		return array_values( array_unique( $warnings ) );
	}

	/**
	 * Extracts structure that translation is not permitted to modify.
	 *
	 * @param string $value Source or translated field.
	 * @return string[]
	 */
	private static function protected_structure( $value ) {
		preg_match_all(
			'/(?:<!--[\s\S]*?-->|<script\b[^>]*>[\s\S]*?<\/script\s*>|<style\b[^>]*>[\s\S]*?<\/style\s*>|<pre\b[^>]*>[\s\S]*?<\/pre\s*>|<code\b[^>]*>[\s\S]*?<\/code\s*>|<textarea\b[^>]*>[\s\S]*?<\/textarea\s*>|<template\b[^>]*>[\s\S]*?<\/template\s*>|<svg\b[^>]*>[\s\S]*?<\/svg\s*>|<math\b[^>]*>[\s\S]*?<\/math\s*>|<noscript\b[^>]*>[\s\S]*?<\/noscript\s*>|<iframe\b[^>]*>[\s\S]*?<\/iframe\s*>|<object\b[^>]*>[\s\S]*?<\/object\s*>|<\/?[A-Za-z][^>]*>|' . Shongshoy_Polylang_Translation_Settings::shortcode_pattern() . '|https?:\/\/[^\s<>"\']+|&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]+);)/iu',
			(string) $value,
			$matches
		);

		$tokens = isset( $matches[0] ) ? $matches[0] : array();
		return $tokens;
	}

	/**
	 * Counts complete Shongshoy citation envelopes without treating an ordinary
	 * parenthesis pair in translated prose as a citation delimiter.
	 *
	 * @param string $value Source or translated field.
	 * @return int
	 */
	private static function citation_envelope_count( $value ) {
		$count = preg_match_all( '/\(\([\s\S]*?\)\)/u', (string) $value, $matches );
		return false === $count ? 0 : (int) $count;
	}

	/**
	 * Extracts exact Arabic-script runs for source-to-preview comparison.
	 *
	 * @param string $value Text to inspect.
	 * @return string[]
	 */
	private static function arabic_runs( $value ) {
		$arabic = '[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]';
		preg_match_all( '/' . $arabic . '+(?:[\s\x{200C}\x{200D}.,،؛؟:"\'“”‘’()\[\]{}\-–—]+' . $arabic . '+)*/u', (string) $value, $matches );
		return isset( $matches[0] ) ? $matches[0] : array();
	}

	/**
	 * Copies translated public taxonomy terms.
	 *
	 * @param WP_Post $source Source post.
	 * @param int     $target_id Target post ID.
	 * @param string  $target_lang Target language.
	 * @return string[]
	 */
	private static function copy_taxonomies( WP_Post $source, $target_id, $target_lang ) {
		$warnings   = array();
		$taxonomies = get_object_taxonomies( $source->post_type, 'objects' );
		$internal   = array( 'language', 'term_language', 'post_translations', 'term_translations' );

		foreach ( $taxonomies as $taxonomy ) {
			if ( ! is_object( $taxonomy ) || in_array( $taxonomy->name, $internal, true ) || ( empty( $taxonomy->public ) && empty( $taxonomy->show_ui ) ) ) {
				continue;
			}
			if ( ! empty( $taxonomy->cap->assign_terms ) && ! current_user_can( $taxonomy->cap->assign_terms ) ) {
				$warnings[] = sprintf( __( 'Terms for %s were skipped because they cannot be assigned by this user.', 'polylang' ), $taxonomy->label );
				continue;
			}

			$source_terms = wp_get_object_terms( $source->ID, $taxonomy->name, array( 'fields' => 'ids' ) );
			if ( is_wp_error( $source_terms ) || empty( $source_terms ) ) {
				continue;
			}

			$target_terms = array();
			foreach ( $source_terms as $term_id ) {
				if ( Shongshoy_Polylang_Bridge::is_translated_taxonomy( $taxonomy->name ) ) {
					$translated = Shongshoy_Polylang_Bridge::get_translated_term_id( $term_id, $target_lang );
					if ( $translated ) {
						$target_terms[] = $translated;
					} else {
						$warnings[] = sprintf( __( 'A translated %s term was not available and was skipped.', 'polylang' ), $taxonomy->labels->singular_name );
					}
				} else {
					$target_terms[] = (int) $term_id;
				}
			}

			if ( $target_terms ) {
				$result = wp_set_object_terms( $target_id, array_values( array_unique( $target_terms ) ), $taxonomy->name, false );
				if ( is_wp_error( $result ) ) {
					$warnings[] = sprintf( __( 'Terms for %s could not be copied.', 'polylang' ), $taxonomy->label );
				}
			}
		}

		return array_values( array_unique( $warnings ) );
	}

	/**
	 * Copies only metadata that is intended to be shared across languages.
	 *
	 * @param int    $source_id Source post ID.
	 * @param int    $target_id Target post ID.
	 * @param string $target_lang Target language.
	 * @return void
	 */
	private static function copy_shared_meta( $source_id, $target_id, $target_lang ) {
		$keys = array(
			'_thumbnail_id',
			'_wp_page_template',
			'_ss_external_featured_image_url',
			'ss_external_featured_image',
			'_ss_external_featured_image',
			'external_featured_image',
			'featured_image_url',
			'_featured_image_url',
			'_ss_preferred_sources',
		);

		$shared = $keys;
		$keys = (array) apply_filters( 'shongshoy_polylang_browser_translation_copy_meta_keys', $keys, $source_id, $target_id, $target_lang );
		$meta = get_post_meta( $source_id );
		foreach ( array_slice( array_unique( array_map( 'sanitize_key', array_filter( $keys, 'is_string' ) ) ), 0, 40 ) as $key ) {
			if ( empty( $meta[ $key ] ) || ( ! in_array( $key, $shared, true )
				&& ( ! current_user_can( 'edit_post_meta', $source_id, $key ) || ! current_user_can( 'edit_post_meta', $target_id, $key ) ) ) ) {
				continue;
			}
			$values = array();
			foreach ( array_slice( $meta[ $key ], 0, 20 ) as $stored ) {
				$value = Shongshoy_Language_Primitive_Data::decode( $stored );
				if ( null === $value ) {
					continue;
				}
				if ( '_thumbnail_id' === $key ) {
					$id = is_numeric( $value ) ? (int) $value : 0;
					$value = $id > 0 ? Shongshoy_Polylang_Bridge::get_translated_post_id( $id, $target_lang ) ?: $id : 0;
					if ( ! $value || ! wp_attachment_is_image( $value ) || ! current_user_can( 'read_post', $value ) ) {
						continue;
					}
				}
				$values[] = $value;
			}
			if ( ! $values ) {
				continue;
			}
			delete_post_meta( $target_id, $key );
			foreach ( $values as $value ) {
				add_post_meta( $target_id, $key, wp_slash( $value ) );
			}
		}
	}

	/** Serializes short translation-group writes without creating lock options. */
	private static function acquire_lock() {
		global $wpdb;
		$name = self::LOCK_PREFIX . md5( DB_NAME . '|' . $wpdb->posts );
		if ( '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $name ) ) ) {
			return $name;
		}
		return new WP_Error( 'translation_locked', __( 'Another draft is being linked. Try again shortly.', 'polylang' ) );
	}

	private static function release_lock( $lock ) {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}

	/**
	 * Deletes only a draft created during the failed current request.
	 *
	 * @param int $post_id Draft ID.
	 * @return void
	 */
	private static function rollback_draft( $post_id ) {
		$post = get_post( $post_id );
		if ( $post instanceof WP_Post && 'draft' === $post->post_status ) {
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * Sends a consistent JSON error.
	 *
	 * @param WP_Error $error Error object.
	 * @return void
	 */
	private static function send_error( WP_Error $error ) {
		$status = 'forbidden' === $error->get_error_code() ? 403 : 400;
		wp_send_json_error(
			array(
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
			),
			$status
		);
	}
}

Shongshoy_Polylang_Browser_Translator::init();
