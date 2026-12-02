<?php
/**
 * Theme-independent modern language switcher for Shongshoy.
 *
 * @package Polylang
 */

defined( 'ABSPATH' ) || exit;

final class Shongshoy_Polylang_Language_Switcher {
	const OPTION_NAME = 'shongshoy_polylang_language_switcher';
	const PAGE_SLUG   = 'shongshoy-polylang-language-switcher';

	/**
	 * Registers frontend renderers and the admin settings page.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_shortcode' ) );
		add_action( 'widgets_init', array( __CLASS__, 'register_widget' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_floating' ), 30 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 45 );
			add_action( 'admin_post_shongshoy_save_language_switcher', array( __CLASS__, 'save' ) );
		}
	}

	/**
	 * Returns safe saved settings with upgrade-compatible defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION_NAME, array() );
		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Registers the manual placement shortcode.
	 *
	 * @return void
	 */
	public static function register_shortcode() {
		add_shortcode( 'shongshoy_language_switcher', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Registers the lightweight stylesheet.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style(
			'shongshoy-polylang-language-switcher',
			plugin_dir_url( POLYLANG_FILE ) . 'assets/language-switcher.css',
			array(),
			SHONGSHOY_POLYLANG_CORE_VERSION
		);

		$settings = self::settings();
		if ( 'manual' !== $settings['placement'] ) {
			wp_enqueue_style( 'shongshoy-polylang-language-switcher' );
		}
	}

	/**
	 * Renders the globally configured floating placement.
	 *
	 * @return void
	 */
	public static function render_floating() {
		$settings = self::settings();
		if ( 'manual' === $settings['placement'] ) {
			return;
		}

		echo self::render( array( 'placement' => $settings['placement'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array $attributes Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $attributes = array() ) {
		$attributes = shortcode_atts(
			array(
				'layout' => '',
				'format' => '',
				'align'  => '',
			),
			(array) $attributes,
			'shongshoy_language_switcher'
		);

		return self::render( $attributes );
	}

	/**
	 * Builds accessible switcher markup from Polylang's public API.
	 *
	 * @param array $overrides Per-instance display overrides.
	 * @return string
	 */
	public static function render( array $overrides = array() ) {
		if ( ! function_exists( 'pll_the_languages' ) ) {
			return '';
		}

		$settings  = self::settings();
		$layout    = isset( $overrides['layout'] ) && in_array( $overrides['layout'], array( 'segmented', 'dropdown' ), true ) ? $overrides['layout'] : $settings['layout'];
		$format    = isset( $overrides['format'] ) && in_array( $overrides['format'], array( 'code', 'flag_code', 'flag_name' ), true ) ? $overrides['format'] : $settings['format'];
		$placement = isset( $overrides['placement'] ) ? sanitize_key( $overrides['placement'] ) : 'inline';
		$align     = isset( $overrides['align'] ) && in_array( $overrides['align'], array( 'left', 'center', 'right' ), true ) ? $overrides['align'] : 'left';
		$languages = Shongshoy_Polylang_Bridge::switcher_data(
			array(
				'raw'                    => 1,
				'echo'                   => 0,
				'hide_if_empty'          => 0,
				'hide_current'           => 'dropdown' === $layout ? 0 : ( empty( $settings['show_current'] ) ? 1 : 0 ),
				'hide_if_no_translation' => empty( $settings['hide_untranslated'] ) ? 0 : 1,
				'show_flags'             => 0,
				'show_names'             => 1,
			)
		);

		if ( ! is_array( $languages ) || count( $languages ) < 1 ) {
			return '';
		}

		wp_enqueue_style( 'shongshoy-polylang-language-switcher' );

		$placement_class = in_array( $placement, array( 'floating_top_left', 'floating_top_right', 'floating_bottom_left', 'floating_bottom_right' ), true ) ? ' is-' . $placement : ' is-inline is-align-' . $align;
		$class           = 'ss-pll-language-switcher is-' . $layout . $placement_class;
		$label           = __( 'Choose language', 'polylang' );

		if ( 'dropdown' === $layout ) {
			return self::dropdown_markup( $languages, $format, $settings, $class, $label );
		}

		$items = array();
		foreach ( $languages as $language ) {
			$item = self::language_link( $language, $format, $settings );
			if ( '' !== $item ) {
				$items[] = $item;
			}
		}

		if ( ! $items ) {
			return '';
		}

		return '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label ) . '"><div class="ss-pll-language-switcher__segments">' . implode( '', $items ) . '</div></nav>';
	}

	/**
	 * Builds the native-details dropdown layout without frontend JavaScript.
	 *
	 * @param array  $languages Raw Polylang language entries.
	 * @param string $format Display format.
	 * @param array  $settings Saved settings.
	 * @param string $class Wrapper classes.
	 * @param string $label Accessible label.
	 * @return string
	 */
	private static function dropdown_markup( array $languages, $format, array $settings, $class, $label ) {
		$current = null;
		$items   = array();
		foreach ( $languages as $language ) {
			if ( ! empty( $language['current_lang'] ) ) {
				$current = $language;
				if ( empty( $settings['show_current'] ) ) {
					continue;
				}
			}
			$item = self::language_link( $language, $format, $settings );
			if ( '' !== $item ) {
				$items[] = $item;
			}
		}

		if ( ! $items ) {
			return '';
		}
		if ( ! is_array( $current ) ) {
			$current = reset( $languages );
		}

		$summary = self::language_content( $current, $format, $settings );
		return '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label ) . '"><details><summary aria-label="' . esc_attr( $label ) . '">' . $summary . '<span class="ss-pll-language-switcher__chevron" aria-hidden="true"></span></summary><div class="ss-pll-language-switcher__menu">' . implode( '', $items ) . '</div></details></nav>';
	}

	/**
	 * Builds one language link.
	 *
	 * @param array  $language Raw language entry.
	 * @param string $format Display format.
	 * @param array  $settings Saved settings.
	 * @return string
	 */
	private static function language_link( $language, $format, array $settings ) {
		if ( ! is_array( $language ) || empty( $language['url'] ) || empty( $language['slug'] ) ) {
			return '';
		}

		$slug       = sanitize_key( $language['slug'] );
		$is_current = ! empty( $language['current_lang'] );
		$classes    = 'ss-pll-language-switcher__link is-' . $slug;
		if ( $is_current ) {
			$classes .= ' is-current';
		}
		if ( ! empty( $language['no_translation'] ) ) {
			$classes .= ' is-home-fallback';
		}

		$name = isset( $language['name'] ) ? sanitize_text_field( $language['name'] ) : strtoupper( $slug );
		return sprintf(
			'<a class="%1$s" href="%2$s" hreflang="%3$s" lang="%3$s" aria-label="%4$s"%5$s>%6$s</a>',
			esc_attr( $classes ),
			esc_url( $language['url'] ),
			esc_attr( isset( $language['locale'] ) ? str_replace( '_', '-', $language['locale'] ) : $slug ),
			esc_attr( $name ),
			$is_current ? ' aria-current="page"' : '',
			self::language_content( $language, $format, $settings )
		);
	}

	/**
	 * Builds the visible flag/name/code content.
	 *
	 * @param array  $language Raw language entry.
	 * @param string $format Display format.
	 * @param array  $settings Saved settings.
	 * @return string
	 */
	private static function language_content( $language, $format, array $settings ) {
		$slug = isset( $language['slug'] ) ? sanitize_key( $language['slug'] ) : '';
		$name = isset( $language['name'] ) ? sanitize_text_field( $language['name'] ) : strtoupper( $slug );
		$code = empty( $settings['uppercase_codes'] ) ? $slug : strtoupper( $slug );
		$flag = '';
		if ( 'code' !== $format && ! empty( $language['flag'] ) ) {
			$flag = '<img class="ss-pll-language-switcher__flag" src="' . esc_url( $language['flag'] ) . '" alt="" width="20" height="14" loading="lazy" decoding="async">';
		}

		$text = 'flag_name' === $format ? $name : $code;
		return $flag . '<span class="ss-pll-language-switcher__text">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Registers a widget for any theme widget area.
	 *
	 * @return void
	 */
	public static function register_widget() {
		if ( class_exists( 'Shongshoy_Polylang_Language_Switcher_Widget' ) ) {
			register_widget( 'Shongshoy_Polylang_Language_Switcher_Widget' );
		}
	}

	/**
	 * Adds the settings screen under Languages.
	 *
	 * @return void
	 */
	public static function admin_menu() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		add_submenu_page( 'mlang', __( 'Modern Language Switcher', 'polylang' ), __( 'Language Switcher', 'polylang' ), 'manage_options', self::PAGE_SLUG, array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Saves only the switcher's owned option.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the language switcher.', 'polylang' ) );
		}
		check_admin_referer( 'shongshoy_save_language_switcher' );
		if ( ! isset( $_POST['switcher'] ) || ! is_array( $_POST['switcher'] ) ) {
			wp_die( esc_html__( 'Invalid language switcher settings.', 'polylang' ) );
		}
		$submitted = self::sanitize( wp_unslash( $_POST['switcher'] ) );
		if ( ! update_option( self::OPTION_NAME, $submitted, false ) && get_option( self::OPTION_NAME ) !== $submitted ) {
			wp_die( esc_html__( 'The language switcher settings could not be saved.', 'polylang' ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE_SLUG, 'updated' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Renders switcher settings and a live visual sample.
	 *
	 * @return void
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the language switcher.', 'polylang' ) );
		}
		$settings = self::settings();
		?>
		<div class="wrap ss-pll-switcher-settings">
			<h1><?php esc_html_e( 'Modern Language Switcher', 'polylang' ); ?></h1>
			<p><?php esc_html_e( 'Use an accessible switcher independently of the navigation menu. Manual mode preserves your current layout until you deliberately place the shortcode or widget.', 'polylang' ); ?></p>
			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Language switcher settings saved.', 'polylang' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="shongshoy_save_language_switcher">
				<?php wp_nonce_field( 'shongshoy_save_language_switcher' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="ss-pll-placement"><?php esc_html_e( 'Placement', 'polylang' ); ?></label></th><td>
						<select id="ss-pll-placement" name="switcher[placement]">
							<?php foreach ( self::placements() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['placement'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Manual mode outputs nothing automatically. Use the widget, template function, or shortcode shown below.', 'polylang' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="ss-pll-layout"><?php esc_html_e( 'Layout', 'polylang' ); ?></label></th><td><select id="ss-pll-layout" name="switcher[layout]"><option value="segmented" <?php selected( $settings['layout'], 'segmented' ); ?>><?php esc_html_e( 'Segmented control', 'polylang' ); ?></option><option value="dropdown" <?php selected( $settings['layout'], 'dropdown' ); ?>><?php esc_html_e( 'Compact dropdown', 'polylang' ); ?></option></select></td></tr>
					<tr><th scope="row"><label for="ss-pll-format"><?php esc_html_e( 'Labels', 'polylang' ); ?></label></th><td><select id="ss-pll-format" name="switcher[format]"><option value="code" <?php selected( $settings['format'], 'code' ); ?>><?php esc_html_e( 'BN / EN codes', 'polylang' ); ?></option><option value="flag_code" <?php selected( $settings['format'], 'flag_code' ); ?>><?php esc_html_e( 'Flag + code', 'polylang' ); ?></option><option value="flag_name" <?php selected( $settings['format'], 'flag_name' ); ?>><?php esc_html_e( 'Flag + language name', 'polylang' ); ?></option></select></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Behavior', 'polylang' ); ?></th><td>
						<input type="hidden" name="switcher[show_current]" value="0"><label><input type="checkbox" name="switcher[show_current]" value="1" <?php checked( ! empty( $settings['show_current'] ) ); ?>> <?php esc_html_e( 'Show the current language', 'polylang' ); ?></label><br>
						<label><input type="checkbox" name="switcher[hide_untranslated]" value="1" <?php checked( ! empty( $settings['hide_untranslated'] ) ); ?>> <?php esc_html_e( 'Hide a language when the current page has no translation', 'polylang' ); ?></label><br>
						<input type="hidden" name="switcher[uppercase_codes]" value="0"><label><input type="checkbox" name="switcher[uppercase_codes]" value="1" <?php checked( ! empty( $settings['uppercase_codes'] ) ); ?>> <?php esc_html_e( 'Use uppercase language codes', 'polylang' ); ?></label>
					</td></tr>
				</table>
				<?php submit_button( __( 'Save language switcher', 'polylang' ) ); ?>
			</form>
			<div class="card" style="max-width:760px"><h2><?php esc_html_e( 'Manual placement', 'polylang' ); ?></h2><p><code>[shongshoy_language_switcher]</code></p><p><code>&lt;?php echo shongshoy_polylang_language_switcher(); ?&gt;</code></p><p><?php esc_html_e( 'After placing the new switcher, remove the old Polylang language item from Appearance → Menus to avoid showing two switchers.', 'polylang' ); ?></p></div>
		</div>
		<?php
	}

	/**
	 * Sanitizes the full option object.
	 *
	 * @param array $values Submitted or stored values.
	 * @return array
	 */
	private static function sanitize( array $values ) {
		$placement = isset( $values['placement'] ) ? sanitize_key( $values['placement'] ) : 'manual';
		$layout    = isset( $values['layout'] ) ? sanitize_key( $values['layout'] ) : 'segmented';
		$format    = isset( $values['format'] ) ? sanitize_key( $values['format'] ) : 'code';

		return array(
			'placement'        => array_key_exists( $placement, self::placements() ) ? $placement : 'manual',
			'layout'           => in_array( $layout, array( 'segmented', 'dropdown' ), true ) ? $layout : 'segmented',
			'format'           => in_array( $format, array( 'code', 'flag_code', 'flag_name' ), true ) ? $format : 'code',
			'show_current'     => array_key_exists( 'show_current', $values ) ? ( empty( $values['show_current'] ) ? 0 : 1 ) : 1,
			'hide_untranslated'=> empty( $values['hide_untranslated'] ) ? 0 : 1,
			'uppercase_codes'  => array_key_exists( 'uppercase_codes', $values ) ? ( empty( $values['uppercase_codes'] ) ? 0 : 1 ) : 1,
		);
	}

	/**
	 * Allowed automatic placements.
	 *
	 * @return array
	 */
	private static function placements() {
		return array(
			'manual'                => __( 'Manual only (no automatic output)', 'polylang' ),
			'floating_top_left'     => __( 'Floating: top left', 'polylang' ),
			'floating_top_right'    => __( 'Floating: top right', 'polylang' ),
			'floating_bottom_left'  => __( 'Floating: bottom left', 'polylang' ),
			'floating_bottom_right' => __( 'Floating: bottom right', 'polylang' ),
		);
	}
}

if ( class_exists( 'WP_Widget' ) ) {
	final class Shongshoy_Polylang_Language_Switcher_Widget extends WP_Widget {
		public function __construct() {
			parent::__construct( 'shongshoy_polylang_switcher', __( 'Shongshoy Language Switcher', 'polylang' ), array( 'description' => __( 'Modern accessible language switcher using the global Shongshoy settings.', 'polylang' ) ) );
		}

		public function widget( $args, $instance ) {
			$title = isset( $instance['title'] ) ? apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base ) : '';
			echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $title ) {
				echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo Shongshoy_Polylang_Language_Switcher::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		public function form( $instance ) {
			$title = isset( $instance['title'] ) ? $instance['title'] : '';
			echo '<p><label for="' . esc_attr( $this->get_field_id( 'title' ) ) . '">' . esc_html__( 'Title:', 'polylang' ) . '</label><input class="widefat" id="' . esc_attr( $this->get_field_id( 'title' ) ) . '" name="' . esc_attr( $this->get_field_name( 'title' ) ) . '" type="text" value="' . esc_attr( $title ) . '"></p>';
		}

		public function update( $new_instance, $old_instance ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			return array( 'title' => isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '' );
		}
	}
}

if ( ! function_exists( 'shongshoy_polylang_language_switcher' ) ) {
	/**
	 * Returns modern language switcher markup for theme templates.
	 *
	 * @param array $args Optional layout, format and alignment overrides.
	 * @return string
	 */
	function shongshoy_polylang_language_switcher( $args = array() ) {
		return Shongshoy_Polylang_Language_Switcher::render( is_array( $args ) ? $args : array() );
	}
}

Shongshoy_Polylang_Language_Switcher::init();
