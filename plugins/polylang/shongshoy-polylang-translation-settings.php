<?php
/**
 * Settings and terminology profile for the browser translation assistant.
 *
 * @package Polylang
 */

defined( 'ABSPATH' ) || exit;

final class Shongshoy_Polylang_Translation_Settings {
	const OPTION_NAME = 'shongshoy_polylang_browser_translation_settings';
	const PAGE_SLUG   = 'shongshoy-polylang-translation-settings';
	const SAVE_ACTION = 'shongshoy_polylang_save_translation_settings';

	/**
	 * Registers the settings screen and its authenticated save action.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 31 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( __CLASS__, 'save' ) );
	}

	/**
	 * Returns the complete validated settings object.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION_NAME, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return self::sanitize( wp_parse_args( $saved, self::defaults() ) );
	}

	/**
	 * Defaults are intentionally conservative and preserve source structure.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'provider'                  => 'browser',
			'cloud_chunk_size'          => 240,
			'cloud_daily_characters'    => 500000,
			'profile'                   => 'shongshoy_academic',
			'preserve_arabic'           => 1,
			'translate_citation_text'   => 1,
			'translate_inline_glossary' => 0,
			'block_critical_errors'     => 1,
			'warn_bengali_residue'      => 1,
			'warn_malformed_english'    => 1,
			'chunk_size'                 => 1200,
			'custom_glossary_bn_en'      => '',
			'protected_terms'            => "Shongshoy\nSunan Abu Dawud\nSahih al-Bukhari\nSahih Muslim",
		);
	}

	/**
	 * Returns the browser-safe profile for one language pair.
	 *
	 * @param string $source Source BCP 47 code.
	 * @param string $target Target BCP 47 code.
	 * @return array
	 */
	public static function browser_profile( $source, $target ) {
		$settings       = self::get();
		$source_primary = self::primary_language( $source );
		$target_primary = self::primary_language( $target );
		$glossary       = array();

		if ( 'shongshoy_academic' === $settings['profile'] && 'bn' === $source_primary && 'en' === $target_primary ) {
			$glossary = self::built_in_bn_en_glossary();
		}

		if ( 'bn' === $source_primary && 'en' === $target_primary ) {
			$glossary = array_replace( $glossary, self::parse_glossary( $settings['custom_glossary_bn_en'] ) );
		}

		$glossary = apply_filters( 'shongshoy_polylang_browser_translation_glossary', $glossary, $source_primary, $target_primary );
		$glossary = is_array( $glossary ) ? $glossary : array();

		return array(
			'profile'                 => $settings['profile'],
			'preserveArabic'          => (bool) $settings['preserve_arabic'],
			'translateCitationText'   => (bool) $settings['translate_citation_text'],
			'translateInlineGlossary' => (bool) $settings['translate_inline_glossary'],
			'shortcodeTags'           => self::shortcode_tags(),
			// Structural and Arabic integrity are not optional. Retain the legacy
			// option in storage for a non-destructive upgrade, but never expose a
			// path that can create a corrupted linked draft.
			'blockCriticalErrors'     => true,
			'warnBengaliResidue'      => (bool) $settings['warn_bengali_residue'],
			'warnMalformedEnglish'    => (bool) $settings['warn_malformed_english'],
			'chunkSize'               => (int) $settings['chunk_size'],
			'glossary'                => self::glossary_for_json( $glossary ),
			'protectedTerms'          => self::parse_lines( $settings['protected_terms'], 250 ),
			'sourcePrimaryLanguage'   => $source_primary,
			'targetPrimaryLanguage'   => $target_primary,
		);
	}

	/** Registered shortcodes, not every square-bracketed citation. */
	public static function shortcode_tags() {
		global $shortcode_tags;
		$tags = is_array( $shortcode_tags ) ? array_values( array_filter( array_keys( $shortcode_tags ), static function ( $tag ) {
			return is_string( $tag ) && ! preg_match( '/[<>&\/\[\]\x00-\x20=]/', $tag );
		} ) ) : array();
		return array_slice( $tags, 0, 500 );
	}

	/** Unknown attribute-bearing shortcodes are also retained for disabled plugins. */
	public static function shortcode_pattern() {
		$tags = array_map( static function ( $tag ) { return preg_quote( $tag, '/' ); }, self::shortcode_tags() );
		$registered = $tags ? '\\[\\/?(?:' . implode( '|', $tags ) . ')(?=[\\s\\]\\/])[^\\]\\r\\n]*\\]|' : '';
		return $registered . '\\[\\/[A-Za-z_][A-Za-z0-9_-]*[ \\t]*\\]|\\[\\/?[A-Za-z_][A-Za-z0-9_-]*[ \\t]+[A-Za-z_][A-Za-z0-9_-]*[ \\t]*=[^\\]\\r\\n]*\\]';
	}

	/** Only an exact approved glossary entry may change a prose-only inline code body. */
	public static function inline_code_translation( $token, array $profile ) {
		if ( empty( $profile['translateInlineGlossary'] ) || 'bn' !== ( $profile['sourcePrimaryLanguage'] ?? '' ) || 'en' !== ( $profile['targetPrimaryLanguage'] ?? '' ) ||
			! preg_match( '/^(<code\b[^>]*>)([ \\t]*)([\\x{0980}-\\x{09FF}]+(?:[ \\t]+[\\x{0980}-\\x{09FF}]+)*)([ \\t]*)(<\/code\\s*>)$/iu', (string) $token, $parts ) ) {
			return $token;
		}
		foreach ( $profile['glossary'] ?? array() as $entry ) {
			if ( $parts[3] === $entry['source'] && preg_match( '/^[A-Za-z][A-Za-z0-9 ,.:;!?()\x27\x22-]*$/D', $entry['target'] ) ) {
				return $parts[1] . $parts[2] . $entry['target'] . $parts[4] . $parts[5];
			}
		}
		return $token;
	}

	/**
	 * Provides the built-in Shongshoy Bengali to academic English terminology.
	 *
	 * Longer phrases are retained alongside their components. The browser sorts
	 * matches by length before applying them.
	 *
	 * @return array
	 */
	public static function built_in_bn_en_glossary() {
		return array(
			'ঐতিহাসিক প্রেক্ষাপট ও দার্শনিক পটভূমি' => 'Historical Context and Philosophical Background',
			'ভূমিকাঃ'                    => 'Introduction:',
			'ভূমিকা:'                    => 'Introduction:',
			'ভূমিকা'                     => 'Introduction',
			'উপসংহারঃ'                   => 'Conclusion:',
			'উপসংহার:'                   => 'Conclusion:',
			'উপসংহার'                    => 'Conclusion',
			'আলোচনায় উল্লিখিত ব্যক্তিবর্গ' => 'People mentioned in this discussion',
			'আলোচনায় উল্লিখিত ব্যক্তিবর্গ' => 'People mentioned in this discussion',
			'বাংলা অনুবাদ'                 => 'English translation',
			'বাংলা অর্থ'                   => 'English meaning',
			'হিবা'                        => 'hiba',
			'মূল আরবি'                     => 'Original Arabic',
			'সারসংক্ষেপ'                   => 'Summary',
			'হাদিস বর্ণনা'                 => 'hadith transmission',
			'হাদিসের বর্ণনা'               => 'hadith report',
			'হাদিসের সনদ'                 => 'chain of transmission of the hadith',
			'সহিহ সনদ'                    => 'sound chain of transmission',
			'দুর্বল সনদ'                  => 'weak chain of transmission',
			'সমর্থক সনদ'                  => 'corroborating chain of transmission',
			'সনদ ও মতন'                   => 'chain of transmission and text',
			'সনদে দুর্বলতা'               => 'weakness in the chain of transmission',
			'হাদিসশাস্ত্রের'                => 'hadith studies',
			'হাদিসশাস্ত্র'                 => 'hadith studies',
			'হাদিসতত্ত্বের'                 => 'hadith methodology',
			'হাদিসতত্ত্ব'                  => 'hadith methodology',
			'হাদিসবিশারদ'                  => 'hadith scholar',
			'হাদিসবিশারদদের'               => 'hadith scholars',
			'জারহ–তাদিল'                   => 'narrator criticism and accreditation',
			'জারহ-তাদিল'                   => 'narrator criticism and accreditation',
			'রিওয়ায়াত বিল-মা‘না'           => 'transmission by meaning',
			'রিওয়ায়াত বিল-মা‘না'          => 'transmission by meaning',
			'যিয়াদাতুস সিকাহ'              => 'addition by a reliable narrator',
			'যিয়াদাতুস সিকাহ'              => 'addition by a reliable narrator',
			'মিথ্যাবাদী রাবী'               => 'narrator accused of lying',
			'রাবীদের'                       => 'narrators’',
			'রাবীর'                        => 'narrator’s',
			'রাবীটির'                      => 'the narrator’s',
			'রাবীটি'                       => 'the narrator',
			'রাবীকে'                       => 'the narrator',
			'রাবীরা'                       => 'narrators',
			'রাবী'                         => 'narrator',
			'মুহাদ্দিসদের'                  => 'hadith scholars’',
			'মুহাদ্দিস'                    => 'hadith scholar',
			'মুহাক্কিক'                    => 'critical editor',
			'মতনের'                        => 'text’s',
			'মতন'                          => 'text',
			'গোপন ইল্লত'                   => 'hidden defect',
			'ইল্লত'                        => 'hidden defect',
			'মুদরাজ মতন'                   => 'interpolated text',
			'মুদরাজ'                       => 'interpolated',
			'মুতাওয়াতির'                   => 'mutawatir',
			'মুতাওয়াতির'                  => 'mutawatir',
			'আহাদ'                         => 'ahad',
			'মুরসালুস সাহাবি'               => 'mursal al-sahabi',
			'মুরসাল'                        => 'mursal',
			'মুনকার'                       => 'munkar',
			'মুনকাতি'                      => 'munqati',
			'মাওদু'                        => 'fabricated',
			'জাল হাদিস'                    => 'fabricated hadith',
			'জইফ হাদিস'                    => 'da‘if hadith',
			'জইফ'                          => 'da‘if',
			'সহিহ'                         => 'sahih',
			'হাসান'                        => 'hasan',
			'সিকাহ'                        => 'thiqa',
			'তাদলিস'                       => 'tadlis',
			'রিজাল-গ্রন্থ'                  => 'biographical evaluation works',
			'রিজাল'                        => 'biographical evaluation',
			'আছার'                         => 'athar reports',
			'সীরাত'                        => 'sira',
			'ফিকহ'                         => 'fiqh',
			'শরিয়ত'                       => 'Sharia',
			'শরিয়ত'                       => 'Sharia',
			'কোরআন'                        => 'Qur’an',
			'কুরআন'                        => 'Qur’an',
			'হাদিস'                        => 'hadith',
			'রজম'                          => 'stoning',
			'কিসাস'                        => 'qisas',
			'প্রাপ্তবয়স্কের দুধপান'         => 'adult breastfeeding',
			'প্রাপ্তবয়স্কের দুধপান'        => 'adult breastfeeding',
			'কোরআনে'                       => 'in the Qur’an',
			'কুরআনে'                       => 'in the Qur’an',
			'কোরআনের'                      => 'of the Qur’an',
			'কুরআনের'                      => 'of the Qur’an',
			'সূরা'                         => 'Surah',
			'সুরা'                         => 'Surah',
			'আয়াত'                        => 'verse',
			'আয়াত'                         => 'verse',
			'দেনমোহর প্রথা'                => 'mahr system',
			'দেনমোহর প্রদান'               => 'payment of mahr',
			'দেনমোহর'                      => 'mahr',
			'মোহর'                         => 'mahr',
			'দুধপান'                       => 'breastfeeding',
			'অধ্যায়ঃ'                     => 'Chapter:',
			'অধ্যায়ঃ'                      => 'Chapter:',
			'পরিচ্ছেদঃ'                   => 'Section:',
			'পরিচ্ছেদ:'                   => 'Section:',
			'পরিচ্ছদঃ'                   => 'Section:',
			'হাদিসের মানঃ'                => 'Hadith grading:',
			'হাদিসের মান:'                => 'Hadith grading:',
			'হাদিসের মান'                 => 'Hadith grading',
			'বর্ণনাকারীঃ'                 => 'Narrator:',
			'বর্ণনাকারী:'                 => 'Narrator:',
			'বর্ণনাকারী'                  => 'Narrator',
			'সহীহ মুসলিম'                 => 'Sahih Muslim',
			'সহিহ মুসলিম'                 => 'Sahih Muslim',
			'সহীহ বুখারি'                 => 'Sahih al-Bukhari',
			'সহিহ বুখারি'                 => 'Sahih al-Bukhari',
			'মিশকাতুল মাসাবীহ'            => 'Mishkat al-Masabih',
			'মিশকাতুল মাসাবিহ'            => 'Mishkat al-Masabih',
			'সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম' => 'peace and blessings be upon him',
			'সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম' => 'peace and blessings be upon him',
			'আয়িশা'                        => 'Aisha',
			'আয়িশা'                       => 'Aisha',
			'আবু হুরায়রা'                  => 'Abu Huraira',
			'আবু হুরায়রা'                 => 'Abu Huraira',
			'আল-যাহাবি'                    => 'al-Dhahabi',
			'যাহাবি'                       => 'al-Dhahabi',
			'আল-হাকিম'                     => 'al-Hakim',
			'তিরমিযি'                      => 'al-Tirmidhi',
			'বুখারি'                       => 'al-Bukhari',
			'দারাকুতনি'                    => 'al-Daraqutni',
			'শুয়াইব আল-আরনাউত'             => 'Shu‘ayb al-Arna’ut',
			'শুয়াইব আল-আরনাউত'             => 'Shu‘ayb al-Arna’ut',
			'ইবন হাজার'                    => 'Ibn Hajar',
			'ইবনুস সালাহ'                  => 'Ibn al-Salah',
			'মুহাম্মদ'                     => 'Muhammad',
		);
	}

	/**
	 * Adds the assistant settings page under Tools.
	 *
	 * @return void
	 */
	public static function admin_menu() {
		add_management_page(
			__( 'Translation Settings', 'polylang' ),
			__( 'Translation Assistant', 'polylang' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Saves only the translation assistant option.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage translation settings.', 'polylang' ) );
		}

		check_admin_referer( self::SAVE_ACTION );
		if ( empty( $_POST['translation_settings'] ) || ! is_array( $_POST['translation_settings'] ) || ( isset( $_POST['cloud_connection'] ) && ! is_array( $_POST['cloud_connection'] ) ) ) { wp_die( esc_html__( 'Invalid translation settings. Reload the form and try again.', 'polylang' ), '', array( 'response' => 400 ) ); }
		$submitted = wp_unslash( $_POST['translation_settings'] );
		foreach ( $submitted as $value ) { if ( ! is_scalar( $value ) ) { wp_die( esc_html__( 'Invalid translation settings.', 'polylang' ), '', array( 'response' => 400 ) ); } }
		$connection = isset( $_POST['cloud_connection'] ) && is_array( $_POST['cloud_connection'] ) ? wp_unslash( $_POST['cloud_connection'] ) : array();
		if ( class_exists( 'Shongshoy_Polylang_Cloud_Translator' ) ) {
			$result = Shongshoy_Polylang_Cloud_Translator::save_connection( $connection );
			if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ) ); }
		}
		$sanitized = self::sanitize( $submitted );
		if ( ! update_option( self::OPTION_NAME, $sanitized, false ) && get_option( self::OPTION_NAME ) !== $sanitized ) { wp_die( esc_html__( 'Translation settings could not be saved. Retry later.', 'polylang' ), '', array( 'response' => 500 ) ); }

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE_SLUG,
					'updated' => '1',
				),
				admin_url( 'tools.php' )
			)
		);
		exit;
	}

	/**
	 * Renders the settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::get();
		?>
		<div class="wrap ss-pll-translation-settings">
			<h1><?php esc_html_e( 'Translation Assistant', 'polylang' ); ?></h1>
			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Translation settings saved.', 'polylang' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="ss-pll-provider"><?php esc_html_e( 'Default translation provider', 'polylang' ); ?></label></th>
						<td><select id="ss-pll-provider" name="translation_settings[provider]">
						<option value="browser" <?php selected( $settings['provider'], 'browser' ); ?>><?php esc_html_e( 'Browser Translator (on-device)', 'polylang' ); ?></option>
						<option value="cloudflare" <?php selected( $settings['provider'], 'cloudflare' ); ?>>Cloudflare AI · M2M100 1.2B</option>
						</select></td></tr>
					<?php $cloud = Shongshoy_Polylang_Cloud_Translator::status(); ?>
					<tr><th scope="row"><label for="ss-pll-cloud-url">Worker HTTPS /translate URL</label></th><td>
						<input id="ss-pll-cloud-url" name="cloud_connection[url]" type="url" class="regular-text" value="<?php echo esc_attr( $cloud['url'] ); ?>" placeholder="https://your-translation-worker.workers.dev/translate"></td></tr>
					<tr><th scope="row"><label for="ss-pll-cloud-secret"><?php esc_html_e( 'Translation Worker secret', 'polylang' ); ?></label></th><td>
						<input id="ss-pll-cloud-secret" name="cloud_connection[secret]" type="password" class="regular-text" value="" autocomplete="new-password" <?php disabled( $cloud['constant'] ); ?>>
						<p><?php echo esc_html( $cloud['constant'] ? __( 'Configured in wp-config.php.', 'polylang' ) : ( $cloud['configured'] ? __( 'Stored encrypted. Leave blank to keep it.', 'polylang' ) : __( 'Not configured. Use the same random secret as the translation Worker.', 'polylang' ) ) ); ?></p>
						<?php if ( ! $cloud['constant'] ) : ?><label><input type="checkbox" name="cloud_connection[clear]" value="1"> <?php esc_html_e( 'Clear stored secret', 'polylang' ); ?></label><?php endif; ?>
					</td></tr>
					<tr><th scope="row"><label for="ss-pll-cloud-chunk"><?php esc_html_e( 'Cloudflare part size', 'polylang' ); ?></label></th><td><input id="ss-pll-cloud-chunk" name="translation_settings[cloud_chunk_size]" type="number" min="80" max="300" value="<?php echo (int) $settings['cloud_chunk_size']; ?>"> <?php esc_html_e( 'characters', 'polylang' ); ?></td></tr>
					<tr><th scope="row"><label for="ss-pll-cloud-budget"><?php esc_html_e( 'Site daily Cloudflare character budget (UTC)', 'polylang' ); ?></label></th><td><input id="ss-pll-cloud-budget" name="translation_settings[cloud_daily_characters]" type="number" min="1000" max="5000000" value="<?php echo (int) $settings['cloud_daily_characters']; ?>">
						<p><?php esc_html_e( 'Attempts, including failures, count toward this local budget. It is not a Cloudflare billing cap. Cloudflare processes the submitted text; review confidential drafts before using it.', 'polylang' ); ?></p></td></tr>
					<tr>
						<th scope="row"><label for="ss-pll-profile"><?php esc_html_e( 'Translation profile', 'polylang' ); ?></label></th>
						<td><select id="ss-pll-profile" name="translation_settings[profile]">
							<option value="shongshoy_academic" <?php selected( $settings['profile'], 'shongshoy_academic' ); ?>><?php esc_html_e( 'Shongshoy Academic', 'polylang' ); ?></option>
							<option value="general" <?php selected( $settings['profile'], 'general' ); ?>><?php esc_html_e( 'General translation', 'polylang' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'The academic profile enforces consistent hadith, history, philosophy and critical-analysis terminology for Bengali to English.', 'polylang' ); ?></p></td>
					</tr>
					<?php self::render_checkbox_row( 'preserve_arabic', __( 'Preserve Arabic exactly', 'polylang' ), __( 'Arabic quotations are never sent to the Bengali-to-English translator and must match before a draft can be created.', 'polylang' ), $settings ); ?>
					<?php self::render_checkbox_row( 'translate_citation_text', __( 'Translate citation titles', 'polylang' ), __( 'Keeps footnote wrappers and URLs unchanged while translating their visible Bengali labels.', 'polylang' ), $settings ); ?>
					<?php self::render_checkbox_row( 'translate_inline_glossary', __( 'Translate glossary terms in inline code', 'polylang' ), __( 'Opt in to replace an exact Bengali glossary term inside an inline code tag, such as হিবা. Code blocks, attributes, Arabic and unmatched code remain unchanged.', 'polylang' ), $settings ); ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Integrity gate', 'polylang' ); ?></th>
						<td>
							<input type="hidden" name="translation_settings[block_critical_errors]" value="1">
							<strong><?php esc_html_e( 'Always enabled', 'polylang' ); ?></strong>
							<p class="description"><?php esc_html_e( 'Draft creation is blocked when Gutenberg structure, HTML, URLs, citation envelopes or protected Arabic differ from the source.', 'polylang' ); ?></p>
						</td>
					</tr>
					<?php self::render_checkbox_row( 'warn_bengali_residue', __( 'Warn about Bengali residue', 'polylang' ), __( 'Reports Bengali text that remains in an English preview without blocking deliberate names or quotations.', 'polylang' ), $settings ); ?>
					<?php self::render_checkbox_row( 'warn_malformed_english', __( 'Warn about malformed English', 'polylang' ), __( 'Flags likely joined words such as “Muhammadthe” or “Qur’anone” for manual review without blocking draft creation.', 'polylang' ), $settings ); ?>
					<tr>
						<th scope="row"><label for="ss-pll-chunk-size"><?php esc_html_e( 'Maximum browser translation chunk', 'polylang' ); ?></label></th>
						<td><input id="ss-pll-chunk-size" type="number" min="400" max="1800" step="50" name="translation_settings[chunk_size]" value="<?php echo esc_attr( $settings['chunk_size'] ); ?>"> <?php esc_html_e( 'characters', 'polylang' ); ?>
						<p class="description"><?php esc_html_e( 'The assistant prefers paragraph and sentence boundaries. 900 to 1400 works well for long research articles.', 'polylang' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ss-pll-custom-glossary"><?php esc_html_e( 'Custom Bengali to English glossary', 'polylang' ); ?></label></th>
						<td><textarea id="ss-pll-custom-glossary" class="large-text code" rows="10" name="translation_settings[custom_glossary_bn_en]" placeholder="তাকদীর => predestination (taqdeer)"><?php echo esc_textarea( $settings['custom_glossary_bn_en'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One entry per line: Bengali term => preferred English term. Custom entries override the built-in profile.', 'polylang' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ss-pll-protected-terms"><?php esc_html_e( 'Do-not-translate terms', 'polylang' ); ?></label></th>
						<td><textarea id="ss-pll-protected-terms" class="large-text code" rows="8" name="translation_settings[protected_terms]"><?php echo esc_textarea( $settings['protected_terms'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One exact name or phrase per line. These remain byte-for-byte unchanged.', 'polylang' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save translation settings', 'polylang' ) ); ?>
			</form>
			<p><button type="button" class="button" data-sspll-cloud-test="health"><?php esc_html_e( 'Check Worker connection', 'polylang' ); ?></button>
			<button type="button" class="button" data-sspll-cloud-test="translate"><?php esc_html_e( 'Test Bengali to English (uses quota)', 'polylang' ); ?></button></p>
			<p data-sspll-cloud-result role="status" aria-live="polite"></p>
			<h2><?php esc_html_e( 'Built-in terminology', 'polylang' ); ?></h2>
			<p><?php esc_html_e( 'The Shongshoy Academic profile includes the following protected translations. Add a matching source term above to override one.', 'polylang' ); ?></p>
			<table class="widefat striped" style="max-width:920px"><thead><tr><th><?php esc_html_e( 'Bengali', 'polylang' ); ?></th><th><?php esc_html_e( 'Preferred English', 'polylang' ); ?></th></tr></thead><tbody>
			<?php foreach ( self::built_in_bn_en_glossary() as $source => $target ) : ?>
				<tr><td><?php echo esc_html( $source ); ?></td><td><?php echo esc_html( $target ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		</div>
		<?php
	}

	/**
	 * Sanitizes the complete owned option object.
	 *
	 * @param array $values Submitted or saved values.
	 * @return array
	 */
	private static function sanitize( array $values ) {
		$defaults = self::defaults();
		$profile_value = isset( $values['profile'] ) && is_scalar( $values['profile'] ) ? sanitize_key( (string) $values['profile'] ) : '';
		$profile       = in_array( $profile_value, array( 'shongshoy_academic', 'general' ), true ) ? $profile_value : $defaults['profile'];
		$chunk         = isset( $values['chunk_size'] ) && is_scalar( $values['chunk_size'] ) ? absint( $values['chunk_size'] ) : $defaults['chunk_size'];

		return array(
			'provider'                  => isset( $values['provider'] ) && 'cloudflare' === $values['provider'] ? 'cloudflare' : 'browser',
			'cloud_chunk_size'          => max( 80, min( 300, isset( $values['cloud_chunk_size'] ) && is_scalar( $values['cloud_chunk_size'] ) ? absint( $values['cloud_chunk_size'] ) : 240 ) ),
			'cloud_daily_characters'    => max( 1000, min( 5000000, isset( $values['cloud_daily_characters'] ) && is_scalar( $values['cloud_daily_characters'] ) ? absint( $values['cloud_daily_characters'] ) : 500000 ) ),
			'profile'                   => $profile,
			'preserve_arabic'           => empty( $values['preserve_arabic'] ) ? 0 : 1,
			'translate_citation_text'   => empty( $values['translate_citation_text'] ) ? 0 : 1,
			'translate_inline_glossary' => empty( $values['translate_inline_glossary'] ) ? 0 : 1,
			'block_critical_errors'     => empty( $values['block_critical_errors'] ) ? 0 : 1,
			'warn_bengali_residue'      => empty( $values['warn_bengali_residue'] ) ? 0 : 1,
			'warn_malformed_english'    => empty( $values['warn_malformed_english'] ) ? 0 : 1,
			'chunk_size'                 => max( 400, min( 1800, $chunk ) ),
			'custom_glossary_bn_en'      => self::sanitize_multiline( isset( $values['custom_glossary_bn_en'] ) ? $values['custom_glossary_bn_en'] : '' ),
			'protected_terms'            => self::sanitize_multiline( isset( $values['protected_terms'] ) ? $values['protected_terms'] : '' ),
		);
	}

	private static function sanitize_multiline( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = sanitize_textarea_field( (string) $value );
		if ( strlen( $value ) <= 65535 ) {
			return $value;
		}

		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 32000, 'UTF-8' ) : substr( $value, 0, 32000 );
	}

	private static function parse_glossary( $value ) {
		$entries = array();
		foreach ( self::parse_lines( $value, 250 ) as $line ) {
			$parts = preg_split( '/\s*(?:=>|\t|\|)\s*/u', $line, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}

			$source = trim( wp_strip_all_tags( $parts[0] ) );
			$target = trim( wp_strip_all_tags( $parts[1] ) );
			if ( '' !== $source && '' !== $target && strlen( $source ) <= 400 && strlen( $target ) <= 400 ) {
				$entries[ $source ] = $target;
			}
		}

		return $entries;
	}

	private static function parse_lines( $value, $limit ) {
		$lines = preg_split( '/\R/u', (string) $value );
		$lines = array_map( 'trim', is_array( $lines ) ? $lines : array() );
		$lines = array_filter(
			$lines,
			static function ( $line ) {
				return '' !== $line && 0 !== strpos( $line, '#' ) && strlen( $line ) <= 800;
			}
		);

		return array_slice( array_values( array_unique( $lines ) ), 0, absint( $limit ) );
	}

	private static function glossary_for_json( array $glossary ) {
		$entries = array();
		foreach ( $glossary as $source => $target ) {
			if ( ! is_scalar( $source ) || ! is_scalar( $target ) || strlen( (string) $source ) > 400 || strlen( (string) $target ) > 400 ) {
				continue;
			}
			$entries[] = array(
				'source' => (string) $source,
				'target' => (string) $target,
			);
			if ( count( $entries ) >= 500 ) {
				break;
			}
		}

		return $entries;
	}

	private static function primary_language( $language ) {
		$parts = explode( '-', strtolower( str_replace( '_', '-', sanitize_text_field( $language ) ) ) );
		return sanitize_key( $parts[0] );
	}

	private static function render_checkbox_row( $key, $label, $description, array $settings ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td><label><input type="checkbox" name="translation_settings[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?>> <?php echo esc_html( $description ); ?></label></td>
		</tr>
		<?php
	}
}

Shongshoy_Polylang_Translation_Settings::init();
