<?php
/**
 * Native Shongshoy account pages.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'customize_register', 'ss_auth_customize_register', 45 );
add_action( 'wp_enqueue_scripts', 'ss_auth_enqueue_assets', 80 );
add_action( 'template_redirect', 'ss_auth_handle_forms', 5 );
add_action( 'show_user_profile', 'ss_auth_profile_fields' );
add_action( 'edit_user_profile', 'ss_auth_profile_fields' );
add_action( 'personal_options_update', 'ss_auth_save_profile_fields' );
add_action( 'edit_user_profile_update', 'ss_auth_save_profile_fields' );
add_shortcode( 'shongshoy_login', 'ss_auth_login_shortcode' );
add_shortcode( 'shongshoy_register', 'ss_auth_register_shortcode' );
add_shortcode( 'shongshoy_account', 'ss_auth_account_shortcode' );

function ss_auth_customize_register( $wp_customize ) {
	if ( ! $wp_customize->get_panel( 'shongshoy_premium_panel' ) ) {
		return;
	}

	$wp_customize->add_section(
		'shongshoy_premium_auth',
		array(
			'title'       => __( 'Login & Registration', 'shongshoy-premium' ),
			'description' => __( 'Modern account pages, profile fields and lightweight bot protection.', 'shongshoy-premium' ),
			'panel'       => 'shongshoy_premium_panel',
		)
	);

	$checkbox = function ( $id, $label, $description, $default = false ) use ( $wp_customize ) {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default,
				'sanitize_callback' => 'shongshoy_premium_sanitize_checkbox',
				'transport'         => 'refresh',
			)
		);
		$wp_customize->add_control(
			$id,
			array(
				'type'        => 'checkbox',
				'label'       => $label,
				'description' => $description,
				'section'     => 'shongshoy_premium_auth',
			)
		);
	};

	$text = function ( $id, $label, $description, $default = '' ) use ( $wp_customize ) {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default,
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'refresh',
			)
		);
		$wp_customize->add_control(
			$id,
			array(
				'type'        => 'text',
				'label'       => $label,
				'description' => $description,
				'section'     => 'shongshoy_premium_auth',
			)
		);
	};

	$url = function ( $id, $label, $description, $default = '' ) use ( $wp_customize ) {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default,
				'sanitize_callback' => 'esc_url_raw',
				'transport'         => 'refresh',
			)
		);
		$wp_customize->add_control(
			$id,
			array(
				'type'        => 'url',
				'label'       => $label,
				'description' => $description,
				'section'     => 'shongshoy_premium_auth',
			)
		);
	};

	$checkbox( 'ss_auth_registration_enabled', __( 'Enable custom registration', 'shongshoy-premium' ), __( 'Turns on the Shongshoy registration form. WordPress users can still be managed from the dashboard.', 'shongshoy-premium' ), true );
	$checkbox( 'ss_auth_require_display_bn', __( 'Require Bangla display name', 'shongshoy-premium' ), __( 'Makes the Bangla display-name field mandatory.', 'shongshoy-premium' ), false );
	$checkbox( 'ss_auth_require_country', __( 'Require country', 'shongshoy-premium' ), __( 'Makes country mandatory during registration.', 'shongshoy-premium' ), true );
	$checkbox( 'ss_auth_require_profession', __( 'Require profession/identity', 'shongshoy-premium' ), __( 'Makes profession or identity mandatory during registration.', 'shongshoy-premium' ), false );
	$checkbox( 'ss_auth_require_topics', __( 'Require topic interests', 'shongshoy-premium' ), __( 'Makes users choose at least one topic interest.', 'shongshoy-premium' ), false );
	$text( 'ss_auth_terms_label', __( 'Agreement checkbox text', 'shongshoy-premium' ), __( 'Shown beside the required agreement checkbox.', 'shongshoy-premium' ), __( 'I agree to the site rules and privacy policy.', 'shongshoy-premium' ) );
	$url( 'ss_auth_login_page_url', __( 'Custom login page URL', 'shongshoy-premium' ), __( 'Used for account links. Example: https://example.com/login/', 'shongshoy-premium' ) );
	$url( 'ss_auth_register_page_url', __( 'Custom registration page URL', 'shongshoy-premium' ), __( 'Used for account links. Example: https://example.com/register/', 'shongshoy-premium' ) );
	$url( 'ss_auth_login_redirect', __( 'After login redirect URL', 'shongshoy-premium' ), __( 'Leave blank to return users to the current page or homepage.', 'shongshoy-premium' ) );
	$url( 'ss_auth_register_redirect', __( 'After registration redirect URL', 'shongshoy-premium' ), __( 'Leave blank to show a success message on the same page.', 'shongshoy-premium' ) );
}

function ss_auth_enqueue_assets() {
	if ( ! ss_auth_should_enqueue_assets() ) {
		return;
	}

	// Layout is loaded as a cacheable asset by the theme bootstrap.
	// Keep the function for compatibility with older templates and custom integrations.
	if ( ! wp_style_is( 'shongshoy-auth-layout', 'enqueued' ) ) {
		wp_register_style( 'shongshoy-auth', false, array(), defined( 'SHONGSHOY_EDITION_VERSION' ) ? SHONGSHOY_EDITION_VERSION : '1.6.13' );
		wp_enqueue_style( 'shongshoy-auth' );
		wp_add_inline_style( 'shongshoy-auth', ss_auth_css() );
	}
}

function ss_auth_should_enqueue_assets() {
	if ( is_page_template( array( 'page-templates/shongshoy-login.php', 'page-templates/shongshoy-register.php' ) ) ) {
		return true;
	}

	if ( ! is_singular() ) {
		return false;
	}

	$post = get_queried_object();
	if ( ! $post instanceof WP_Post ) {
		return false;
	}

	static $includes_auth = array();
	return $includes_auth[ $post->ID ] ??= ( has_shortcode( $post->post_content, 'shongshoy_login' )
		|| has_shortcode( $post->post_content, 'shongshoy_register' )
		|| has_shortcode( $post->post_content, 'shongshoy_account' ) );
}

function ss_auth_css() {
	return '
.ss-auth-wrap{max-width:760px;margin:28px auto;padding:0 14px}
.ss-auth-card{background:#fff;border:1px solid rgba(15,23,42,.08);border-radius:14px;box-shadow:0 18px 46px rgba(15,23,42,.08);overflow:hidden}
.ss-auth-head{padding:26px 28px 18px;background:linear-gradient(135deg,#f8fafc,#eef7f6);border-bottom:1px solid rgba(15,23,42,.08)}
.ss-auth-eyebrow{display:block;margin-bottom:6px;color:#0f766e;font-weight:700;font-size:13px;letter-spacing:0}
.ss-auth-title{margin:0;color:#10201f;font-size:30px;line-height:1.2}
.ss-auth-note{margin:8px 0 0;color:#475569;font-size:15px;line-height:1.65}
.ss-auth-form{display:grid;gap:16px;padding:24px 28px 28px}
.ss-auth-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.ss-auth-field{display:grid;gap:7px}
.ss-auth-field label,.ss-auth-check{color:#223130;font-weight:700;font-size:14px}
.ss-auth-field input,.ss-auth-field textarea,.ss-auth-field select{width:100%;min-height:44px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#10201f;padding:10px 12px;font-size:15px;line-height:1.45}
.ss-auth-field textarea{min-height:94px;resize:vertical}
.ss-auth-field input:focus,.ss-auth-field textarea:focus,.ss-auth-field select:focus{outline:2px solid rgba(14,116,144,.18);border-color:#0e7490}
.ss-auth-required{color:#dc2626}
.ss-auth-check{display:flex;gap:10px;align-items:flex-start;font-weight:600;line-height:1.55}
.ss-auth-check input{margin-top:4px}
.ss-auth-actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.ss-auth-button{border:0;border-radius:999px;background:#0f766e;color:#fff;cursor:pointer;font-weight:800;padding:12px 24px;min-height:44px;box-shadow:0 10px 22px rgba(15,118,110,.2)}
.ss-auth-button:hover{background:#115e59;color:#fff}
.ss-auth-link{color:#0f766e;font-weight:700;text-decoration:none}
.ss-auth-link:hover{text-decoration:underline}
.ss-auth-message{border-radius:10px;margin:18px 28px 0;padding:12px 14px;font-weight:700;line-height:1.55}
.ss-auth-error{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
.ss-auth-success{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}
.ss-auth-profile-list{display:grid;gap:10px;padding:24px 28px 28px;margin:0;list-style:none}
.ss-auth-profile-list strong{color:#10201f}
.ss-auth-profile-wrap{max-width:1060px}
.ss-auth-profile-head{display:grid;grid-template-columns:auto minmax(0,1fr);gap:20px;align-items:center}
.ss-auth-avatar{display:block;width:104px;height:104px;border:4px solid #fff;border-radius:50%;object-fit:cover;box-shadow:0 7px 18px rgba(15,23,42,.14)}
.ss-auth-profile-grid{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(250px,.75fr);gap:20px;padding:24px 28px 28px}
.ss-auth-profile-panel{min-width:0;padding:18px;border:1px solid #dce6ee;border-radius:10px;background:#fff}
.ss-auth-profile-panel h2{margin:0 0 12px;color:#10201f;font-size:20px;line-height:1.3}
.ss-auth-profile-bio{margin:0;color:#475569;line-height:1.8}
.ss-auth-profile-details{display:grid;gap:10px;margin:0;padding:0;list-style:none;color:#475569;line-height:1.55}
.ss-auth-profile-details strong{display:block;color:#10201f;font-size:13px}
.ss-auth-profile-topics{display:flex;flex-wrap:wrap;gap:7px;margin:14px 0 0;padding:0;list-style:none}
.ss-auth-profile-topic{padding:5px 9px;border-radius:999px;background:#e4f2fa;color:#236b98;font-size:12px;font-weight:700}
.ss-auth-profile-stats{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:0 0 18px;padding:0;list-style:none}
.ss-auth-profile-stat{padding:12px;border:1px solid #dce6ee;border-radius:8px;background:#f8fafc}
.ss-auth-profile-stat strong{display:block;color:#10201f;font-size:20px;line-height:1.2}
.ss-auth-profile-stat span{display:block;margin-top:3px;color:#64748b;font-size:12px}
.ss-auth-profile-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:18px}
.ss-auth-profile-actions .ss-auth-button{display:inline-flex;align-items:center;justify-content:center;text-decoration:none}
html.ss-dark-mode .ss-auth-card,html[data-ss-theme="dark"] .ss-auth-card,body.wp-dark-mode-active .ss-auth-card{background:#132230;border-color:rgba(148,163,184,.18);box-shadow:none}
html.ss-dark-mode .ss-auth-head,html[data-ss-theme="dark"] .ss-auth-head,body.wp-dark-mode-active .ss-auth-head{background:linear-gradient(135deg,#15283a,#102824);border-color:rgba(148,163,184,.16)}
html.ss-dark-mode .ss-auth-title,html[data-ss-theme="dark"] .ss-auth-title,body.wp-dark-mode-active .ss-auth-title,html.ss-dark-mode .ss-auth-field label,html[data-ss-theme="dark"] .ss-auth-field label,body.wp-dark-mode-active .ss-auth-field label,html.ss-dark-mode .ss-auth-check,html[data-ss-theme="dark"] .ss-auth-check,body.wp-dark-mode-active .ss-auth-check,html.ss-dark-mode .ss-auth-profile-list strong,html[data-ss-theme="dark"] .ss-auth-profile-list strong,body.wp-dark-mode-active .ss-auth-profile-list strong{color:#e5eef7}
html.ss-dark-mode .ss-auth-note,html[data-ss-theme="dark"] .ss-auth-note,body.wp-dark-mode-active .ss-auth-note{color:#b8c7d8}
html.ss-dark-mode .ss-auth-field input,html.ss-dark-mode .ss-auth-field textarea,html.ss-dark-mode .ss-auth-field select,html[data-ss-theme="dark"] .ss-auth-field input,html[data-ss-theme="dark"] .ss-auth-field textarea,html[data-ss-theme="dark"] .ss-auth-field select,body.wp-dark-mode-active .ss-auth-field input,body.wp-dark-mode-active .ss-auth-field textarea,body.wp-dark-mode-active .ss-auth-field select{background:#0d1b29;border-color:#334155;color:#e5eef7}
html.ss-dark-mode .ss-auth-profile-panel,html[data-ss-theme="dark"] .ss-auth-profile-panel,body.wp-dark-mode-active .ss-auth-profile-panel,html.ss-dark-mode .ss-auth-profile-stat,html[data-ss-theme="dark"] .ss-auth-profile-stat,body.wp-dark-mode-active .ss-auth-profile-stat{border-color:#334155;background:#0d1b29;color:#e5eef7}
html.ss-dark-mode .ss-auth-profile-panel h2,html[data-ss-theme="dark"] .ss-auth-profile-panel h2,body.wp-dark-mode-active .ss-auth-profile-panel h2,html.ss-dark-mode .ss-auth-profile-details strong,html[data-ss-theme="dark"] .ss-auth-profile-details strong,body.wp-dark-mode-active .ss-auth-profile-details strong,html.ss-dark-mode .ss-auth-profile-stat strong,html[data-ss-theme="dark"] .ss-auth-profile-stat strong,body.wp-dark-mode-active .ss-auth-profile-stat strong{color:#e5eef7}
html.ss-dark-mode .ss-auth-profile-bio,html[data-ss-theme="dark"] .ss-auth-profile-bio,body.wp-dark-mode-active .ss-auth-profile-bio,html.ss-dark-mode .ss-auth-profile-details,html[data-ss-theme="dark"] .ss-auth-profile-details,body.wp-dark-mode-active .ss-auth-profile-details{color:#b8c7d8}
html.ss-dark-mode .ss-auth-profile-topic,html[data-ss-theme="dark"] .ss-auth-profile-topic,body.wp-dark-mode-active .ss-auth-profile-topic{background:#20394d;color:#8bd7ff}
@media (max-width:640px){.ss-auth-wrap{margin:14px auto;padding:0 8px}.ss-auth-head{padding:22px 18px 15px}.ss-auth-form{padding:18px}.ss-auth-grid{grid-template-columns:1fr;gap:14px}.ss-auth-title{font-size:25px}.ss-auth-message{margin:14px 18px 0}.ss-auth-profile-head{grid-template-columns:1fr;gap:14px}.ss-auth-profile-grid{grid-template-columns:1fr;padding:18px}.ss-auth-profile-panel{padding:15px}}
';
}

function ss_auth_handle_forms() {
	if ( ss_auth_should_enqueue_assets() ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0', true );
	}
	if ( ! is_string( $_POST['ss_auth_action'] ?? null ) || '' === $_POST['ss_auth_action'] ) {
		return;
	}

	$action = sanitize_key( wp_unslash( $_POST['ss_auth_action'] ) );
	if ( 'login' === $action ) {
		ss_auth_process_login();
	}
	if ( 'register' === $action ) {
		ss_auth_process_registration();
	}
}

function ss_auth_process_login() {
	if ( is_user_logged_in() ) {
		return;
	}

	if ( ss_auth_rate_limit_hit( 'login' ) ) {
		ss_auth_flash( 'login', 'error', __( 'Too many login attempts. Please wait a few minutes and try again.', 'shongshoy-premium' ) );
		return;
	}

	$errors = ss_auth_security_errors( 'ss_auth_login' );
	if ( $errors ) {
		ss_auth_flash( 'login', 'error', $errors );
		return;
	}

	$login    = is_string( $_POST['ss_auth_login'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_auth_login'] ) ) : '';
	$password = is_string( $_POST['ss_auth_password'] ?? null ) ? (string) wp_unslash( $_POST['ss_auth_password'] ) : '';
	$remember = ! empty( $_POST['ss_auth_remember'] );

	if ( '' === $login || '' === $password ) {
		ss_auth_flash( 'login', 'error', __( 'Please enter your email/username and password.', 'shongshoy-premium' ) );
		return;
	}

	$user = wp_signon(
		array(
			'user_login'    => $login,
			'user_password' => $password,
			'remember'      => $remember,
		),
		is_ssl()
	);

	if ( is_wp_error( $user ) ) {
		ss_auth_rate_limit_increment( 'login' );
		ss_auth_flash( 'login', 'error', __( 'Login failed. Please check your details and try again.', 'shongshoy-premium' ) );
		return;
	}

	$redirect = ss_auth_redirect_url( 'ss_auth_login_redirect' );
	wp_safe_redirect( $redirect ? $redirect : home_url( '/' ) );
	exit;
}

function ss_auth_process_registration() {
	if ( is_user_logged_in() ) {
		return;
	}

	if ( ! get_theme_mod( 'ss_auth_registration_enabled', true ) ) {
		ss_auth_flash( 'register', 'error', __( 'Registration is currently closed.', 'shongshoy-premium' ) );
		return;
	}

	if ( ss_auth_rate_limit_hit( 'register' ) ) {
		ss_auth_flash( 'register', 'error', __( 'Too many registration attempts. Please wait a few minutes and try again.', 'shongshoy-premium' ) );
		return;
	}

	$errors = ss_auth_security_errors( 'ss_auth_register' );
	if ( $errors ) {
		ss_auth_flash( 'register', 'error', $errors );
		return;
	}

	$data = ss_auth_registration_data_from_post();
	$validation = ss_auth_validate_registration_data( $data );
	if ( $validation ) {
		ss_auth_rate_limit_increment( 'register' );
		ss_auth_flash( 'register', 'error', $validation );
		return;
	}

	$user_id = wp_insert_user(
		array(
			'user_login'   => $data['username'],
			'user_email'   => $data['email'],
			'user_pass'    => $data['password'],
			'first_name'   => $data['full_name'],
			'display_name' => $data['display_name_bn'] ? $data['display_name_bn'] : $data['full_name'],
			'user_url'     => $data['website'],
			'role'         => 'subscriber',
		)
	);

	if ( is_wp_error( $user_id ) ) {
		ss_auth_rate_limit_increment( 'register' );
		ss_auth_flash( 'register', 'error', $user_id->get_error_message() );
		return;
	}

	ss_auth_save_user_meta( $user_id, $data );

	$redirect = ss_auth_redirect_url( 'ss_auth_register_redirect' );
	if ( $redirect ) {
		wp_safe_redirect( add_query_arg( 'registered', '1', $redirect ) );
		exit;
	}

	ss_auth_flash( 'register', 'success', __( 'Registration complete. You can log in now.', 'shongshoy-premium' ) );
}

function ss_auth_security_errors( $nonce_action ) {
	if ( ss_auth_rate_limit_hit( 'auth' ) ) {
		return __( 'Too many attempts. Please wait a few minutes and try again.', 'shongshoy-premium' );
	}

	$nonce = is_string( $_POST['ss_auth_nonce'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_auth_nonce'] ) ) : '';
	if ( ! $nonce || ! wp_verify_nonce( $nonce, $nonce_action ) ) {
		ss_auth_rate_limit_increment( 'auth' );
		return __( 'Security check failed. Please refresh the page and try again.', 'shongshoy-premium' );
	}

	$honeypot = is_string( $_POST['ss_auth_company'] ?? null ) ? trim( (string) wp_unslash( $_POST['ss_auth_company'] ) ) : '';
	if ( '' !== $honeypot ) {
		ss_auth_rate_limit_increment( 'auth' );
		return __( 'Security check failed. Please try again.', 'shongshoy-premium' );
	}

	if ( ! ss_auth_verify_challenge() ) {
		ss_auth_rate_limit_increment( 'auth' );
		return __( 'Please answer the human check correctly.', 'shongshoy-premium' );
	}

	return '';
}

function ss_auth_registration_data_from_post() {
	return array(
		'full_name'       => is_string( $_POST['ss_auth_full_name'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_auth_full_name'] ) ) : '',
		'display_name_bn' => is_string( $_POST['ss_auth_display_bn'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_auth_display_bn'] ) ) : '',
		'username'        => is_string( $_POST['ss_auth_username'] ?? null ) ? sanitize_user( wp_unslash( $_POST['ss_auth_username'] ), true ) : '',
		'email'           => is_string( $_POST['ss_auth_email'] ?? null ) ? sanitize_email( wp_unslash( $_POST['ss_auth_email'] ) ) : '',
		'password'        => is_string( $_POST['ss_auth_password'] ?? null ) ? (string) wp_unslash( $_POST['ss_auth_password'] ) : '',
		'confirm'         => is_string( $_POST['ss_auth_confirm'] ?? null ) ? (string) wp_unslash( $_POST['ss_auth_confirm'] ) : '',
		'country'         => is_string( $_POST['ss_auth_country'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_auth_country'] ) ) : '',
		'profession'      => is_string( $_POST['ss_auth_profession'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_auth_profession'] ) ) : '',
		'topics'          => isset( $_POST['ss_auth_topics'] ) && is_array( $_POST['ss_auth_topics'] ) ? array_map( 'sanitize_text_field', array_filter( wp_unslash( $_POST['ss_auth_topics'] ), 'is_string' ) ) : array(),
		'bio'             => is_string( $_POST['ss_auth_bio'] ?? null ) ? sanitize_textarea_field( wp_unslash( $_POST['ss_auth_bio'] ) ) : '',
		'website'         => is_string( $_POST['ss_auth_website'] ?? null ) ? esc_url_raw( wp_unslash( $_POST['ss_auth_website'] ) ) : '',
		'agree'           => ! empty( $_POST['ss_auth_agree'] ),
	);
}

function ss_auth_validate_registration_data( $data ) {
	if ( '' === $data['full_name'] || '' === $data['username'] || '' === $data['email'] || '' === $data['password'] || '' === $data['confirm'] ) {
		return __( 'Please fill in all required account fields.', 'shongshoy-premium' );
	}
	if ( username_exists( $data['username'] ) ) {
		return __( 'This username is already taken.', 'shongshoy-premium' );
	}
	if ( ! is_email( $data['email'] ) ) {
		return __( 'Please enter a valid email address.', 'shongshoy-premium' );
	}
	if ( email_exists( $data['email'] ) ) {
		return __( 'An account already exists with this email address.', 'shongshoy-premium' );
	}
	if ( strlen( $data['password'] ) < 8 ) {
		return __( 'Password must be at least 8 characters long.', 'shongshoy-premium' );
	}
	if ( $data['password'] !== $data['confirm'] ) {
		return __( 'Password confirmation does not match.', 'shongshoy-premium' );
	}
	if ( get_theme_mod( 'ss_auth_require_display_bn', false ) && '' === $data['display_name_bn'] ) {
		return __( 'Please enter your Bangla display name.', 'shongshoy-premium' );
	}
	if ( get_theme_mod( 'ss_auth_require_country', true ) && '' === $data['country'] ) {
		return __( 'Please enter your country.', 'shongshoy-premium' );
	}
	if ( get_theme_mod( 'ss_auth_require_profession', false ) && '' === $data['profession'] ) {
		return __( 'Please enter your profession or identity.', 'shongshoy-premium' );
	}
	if ( get_theme_mod( 'ss_auth_require_topics', false ) && empty( $data['topics'] ) ) {
		return __( 'Please choose at least one topic interest.', 'shongshoy-premium' );
	}
	if ( ! $data['agree'] ) {
		return __( 'Please accept the agreement to continue.', 'shongshoy-premium' );
	}

	return '';
}

function ss_auth_save_user_meta( $user_id, $data ) {
	update_user_meta( $user_id, 'ss_display_name_bn', $data['display_name_bn'] );
	update_user_meta( $user_id, 'ss_country', $data['country'] );
	update_user_meta( $user_id, 'ss_profession', $data['profession'] );
	update_user_meta( $user_id, 'ss_topics', array_values( array_unique( $data['topics'] ) ) );
	update_user_meta( $user_id, 'ss_short_bio', $data['bio'] );
}

function ss_auth_login_shortcode() {
	if ( is_user_logged_in() ) {
		return ss_auth_account_markup();
	}

	return ss_auth_form_shell(
		'login',
		__( 'Welcome back', 'shongshoy-premium' ),
		__( 'Log in to continue your Shongshoy account.', 'shongshoy-premium' ),
		ss_auth_login_form()
	);
}

function ss_auth_register_shortcode() {
	if ( is_user_logged_in() ) {
		return ss_auth_account_markup();
	}

	if ( ! get_theme_mod( 'ss_auth_registration_enabled', true ) ) {
		return ss_auth_form_shell( 'register', __( 'Registration Closed', 'shongshoy-premium' ), __( 'New registration is currently unavailable.', 'shongshoy-premium' ), '' );
	}

	return ss_auth_form_shell(
		'register',
		__( 'Create your account', 'shongshoy-premium' ),
		__( 'Join with a few details so your profile fits the community.', 'shongshoy-premium' ),
		ss_auth_register_form()
	);
}

function ss_auth_account_shortcode() {
	return ss_auth_account_markup();
}

function ss_auth_form_shell( $scope, $title, $note, $form ) {
	$message = ss_auth_take_flash( $scope );
	ob_start();
	?>
	<div class="ss-auth-wrap">
		<div class="ss-auth-card">
			<div class="ss-auth-head">
				<span class="ss-auth-eyebrow"><?php esc_html_e( 'Shongshoy Account', 'shongshoy-premium' ); ?></span>
				<h1 class="ss-auth-title"><?php echo esc_html( $title ); ?></h1>
				<p class="ss-auth-note"><?php echo esc_html( $note ); ?></p>
			</div>
			<?php if ( $message ) : ?>
				<div class="ss-auth-message ss-auth-<?php echo esc_attr( $message['type'] ); ?>"><?php echo esc_html( $message['text'] ); ?></div>
			<?php endif; ?>
			<?php echo $form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form HTML is generated and escaped in this module. ?>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

function ss_auth_login_form() {
	$challenge = ss_auth_make_challenge();
	ob_start();
	?>
	<form class="ss-auth-form" method="post" action="">
		<?php wp_nonce_field( 'ss_auth_login', 'ss_auth_nonce' ); ?>
		<input type="hidden" name="ss_auth_action" value="login" />
		<?php ss_auth_challenge_fields( $challenge ); ?>
		<div class="ss-auth-field">
			<label for="ss-auth-login"><?php esc_html_e( 'Email or username', 'shongshoy-premium' ); ?> <span class="ss-auth-required">*</span></label>
			<input id="ss-auth-login" name="ss_auth_login" type="text" autocomplete="username" required />
		</div>
		<div class="ss-auth-field">
			<label for="ss-auth-password"><?php esc_html_e( 'Password', 'shongshoy-premium' ); ?> <span class="ss-auth-required">*</span></label>
			<input id="ss-auth-password" name="ss_auth_password" type="password" autocomplete="current-password" required />
		</div>
		<label class="ss-auth-check"><input type="checkbox" name="ss_auth_remember" value="1" /> <span><?php esc_html_e( 'Keep me logged in', 'shongshoy-premium' ); ?></span></label>
		<?php ss_auth_human_field( $challenge ); ?>
		<div class="ss-auth-actions">
			<button class="ss-auth-button" type="submit"><?php esc_html_e( 'Log In', 'shongshoy-premium' ); ?></button>
			<a class="ss-auth-link" href="<?php echo esc_url( ss_auth_account_url( 'register' ) ); ?>"><?php esc_html_e( 'Create account', 'shongshoy-premium' ); ?></a>
			<a class="ss-auth-link" href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Forgot password?', 'shongshoy-premium' ); ?></a>
		</div>
	</form>
	<?php
	return ob_get_clean();
}

function ss_auth_register_form() {
	$challenge = ss_auth_make_challenge();
	$terms     = get_theme_mod( 'ss_auth_terms_label', __( 'I agree to the site rules and privacy policy.', 'shongshoy-premium' ) );
	$topics    = ss_auth_topic_choices();
	ob_start();
	?>
	<form class="ss-auth-form" method="post" action="">
		<?php wp_nonce_field( 'ss_auth_register', 'ss_auth_nonce' ); ?>
		<input type="hidden" name="ss_auth_action" value="register" />
		<?php ss_auth_challenge_fields( $challenge ); ?>
		<div class="ss-auth-grid">
			<div class="ss-auth-field">
				<label for="ss-auth-full-name"><?php esc_html_e( 'Full name', 'shongshoy-premium' ); ?> <span class="ss-auth-required">*</span></label>
				<input id="ss-auth-full-name" name="ss_auth_full_name" type="text" autocomplete="name" required />
			</div>
			<div class="ss-auth-field">
				<label for="ss-auth-display-bn"><?php esc_html_e( 'Bangla display name', 'shongshoy-premium' ); ?><?php echo get_theme_mod( 'ss_auth_require_display_bn', false ) ? ' <span class="ss-auth-required">*</span>' : ''; ?></label>
				<input id="ss-auth-display-bn" name="ss_auth_display_bn" type="text"<?php ss_auth_required_attr( 'ss_auth_require_display_bn', false ); ?> />
			</div>
			<div class="ss-auth-field">
				<label for="ss-auth-username"><?php esc_html_e( 'Username', 'shongshoy-premium' ); ?> <span class="ss-auth-required">*</span></label>
				<input id="ss-auth-username" name="ss_auth_username" type="text" autocomplete="username" required />
			</div>
			<div class="ss-auth-field">
				<label for="ss-auth-email"><?php esc_html_e( 'Email', 'shongshoy-premium' ); ?> <span class="ss-auth-required">*</span></label>
				<input id="ss-auth-email" name="ss_auth_email" type="email" autocomplete="email" required />
			</div>
			<div class="ss-auth-field">
				<label for="ss-auth-pass-new"><?php esc_html_e( 'Password', 'shongshoy-premium' ); ?> <span class="ss-auth-required">*</span></label>
				<input id="ss-auth-pass-new" name="ss_auth_password" type="password" minlength="8" autocomplete="new-password" required />
			</div>
			<div class="ss-auth-field">
				<label for="ss-auth-confirm"><?php esc_html_e( 'Confirm password', 'shongshoy-premium' ); ?> <span class="ss-auth-required">*</span></label>
				<input id="ss-auth-confirm" name="ss_auth_confirm" type="password" minlength="8" autocomplete="new-password" required />
			</div>
			<div class="ss-auth-field">
				<label for="ss-auth-country"><?php esc_html_e( 'Country', 'shongshoy-premium' ); ?><?php echo get_theme_mod( 'ss_auth_require_country', true ) ? ' <span class="ss-auth-required">*</span>' : ''; ?></label>
				<input id="ss-auth-country" name="ss_auth_country" type="text" autocomplete="country-name"<?php ss_auth_required_attr( 'ss_auth_require_country', true ); ?> />
			</div>
			<div class="ss-auth-field">
				<label for="ss-auth-profession"><?php esc_html_e( 'Profession / identity', 'shongshoy-premium' ); ?><?php echo get_theme_mod( 'ss_auth_require_profession', false ) ? ' <span class="ss-auth-required">*</span>' : ''; ?></label>
				<input id="ss-auth-profession" name="ss_auth_profession" type="text"<?php ss_auth_required_attr( 'ss_auth_require_profession', false ); ?> />
			</div>
		</div>
		<div class="ss-auth-field">
			<label><?php esc_html_e( 'Topic interests', 'shongshoy-premium' ); ?><?php echo get_theme_mod( 'ss_auth_require_topics', false ) ? ' <span class="ss-auth-required">*</span>' : ''; ?></label>
			<div class="ss-auth-topic-grid">
				<?php foreach ( $topics as $value => $label ) : ?>
					<label class="ss-auth-check"><input type="checkbox" name="ss_auth_topics[]" value="<?php echo esc_attr( $value ); ?>" /> <span><?php echo esc_html( $label ); ?></span></label>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="ss-auth-field">
			<label for="ss-auth-website"><?php esc_html_e( 'Website or social profile', 'shongshoy-premium' ); ?></label>
			<input id="ss-auth-website" name="ss_auth_website" type="url" autocomplete="url" />
		</div>
		<div class="ss-auth-field">
			<label for="ss-auth-bio"><?php esc_html_e( 'Short bio', 'shongshoy-premium' ); ?></label>
			<textarea id="ss-auth-bio" name="ss_auth_bio" rows="4"></textarea>
		</div>
		<?php ss_auth_human_field( $challenge ); ?>
		<label class="ss-auth-check"><input type="checkbox" name="ss_auth_agree" value="1" required /> <span><?php echo esc_html( $terms ); ?> <span class="ss-auth-required">*</span></span></label>
		<div class="ss-auth-actions">
			<button class="ss-auth-button" type="submit"><?php esc_html_e( 'Create Account', 'shongshoy-premium' ); ?></button>
			<a class="ss-auth-link" href="<?php echo esc_url( ss_auth_account_url( 'login' ) ); ?>"><?php esc_html_e( 'Already have an account?', 'shongshoy-premium' ); ?></a>
		</div>
	</form>
	<?php
	return ob_get_clean();
}

function ss_auth_make_challenge() {
	$a       = wp_rand( 2, 9 );
	$b       = wp_rand( 2, 9 );
	$created = time();
	$payload = $a . '|' . $b . '|' . $created;

	return array(
		'a'       => $a,
		'b'       => $b,
		'created' => $created,
		'token'   => base64_encode( wp_json_encode( array( 'a' => $a, 'b' => $b, 'created' => $created, 'sig' => wp_hash( $payload . '|ss-auth' ) ) ) ),
	);
}

function ss_auth_required_attr( $theme_mod, $default = false ) {
	if ( get_theme_mod( $theme_mod, $default ) ) {
		echo ' required';
	}
}

function ss_auth_challenge_fields( $challenge ) {
	?>
	<input type="hidden" name="ss_auth_challenge" value="<?php echo esc_attr( $challenge['token'] ); ?>" />
	<input type="text" name="ss_auth_company" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0;height:1px;width:1px" aria-hidden="true" />
	<?php
}

function ss_auth_human_field( $challenge ) {
	?>
	<div class="ss-auth-field">
		<label for="ss-auth-human"><?php printf( esc_html__( 'Human check: %1$d + %2$d = ?', 'shongshoy-premium' ), absint( $challenge['a'] ), absint( $challenge['b'] ) ); ?> <span class="ss-auth-required">*</span></label>
		<input id="ss-auth-human" name="ss_auth_answer" type="number" inputmode="numeric" required />
	</div>
	<?php
}

function ss_auth_verify_challenge() {
	$raw    = is_string( $_POST['ss_auth_challenge'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_auth_challenge'] ) ) : '';
	$answer = is_string( $_POST['ss_auth_answer'] ?? null ) ? absint( $_POST['ss_auth_answer'] ) : -1;
	$decoded = base64_decode( $raw, true );
	if ( ! is_string( $decoded ) ) {
		return false;
	}
	$data = json_decode( $decoded, true );

	if ( ! is_array( $data ) || ! is_int( $data['a'] ?? null ) || ! is_int( $data['b'] ?? null )
		|| ! is_int( $data['created'] ?? null ) || ! is_string( $data['sig'] ?? null ) ) {
		return false;
	}

	$a       = absint( $data['a'] );
	$b       = absint( $data['b'] );
	$created = absint( $data['created'] );
	$payload = $a . '|' . $b . '|' . $created;

	if ( ! hash_equals( (string) $data['sig'], wp_hash( $payload . '|ss-auth' ) ) ) {
		return false;
	}
	if ( time() - $created > 30 * MINUTE_IN_SECONDS || time() - $created < 2 ) {
		return false;
	}

	return $answer === ( $a + $b );
}

function ss_auth_topic_choices() {
	return array(
		'religion'    => __( 'Religion and criticism', 'shongshoy-premium' ),
		'humanism'    => __( 'Humanism', 'shongshoy-premium' ),
		'history'     => __( 'History', 'shongshoy-premium' ),
		'science'     => __( 'Science and rationality', 'shongshoy-premium' ),
		'rights'      => __( 'Human rights', 'shongshoy-premium' ),
		'knowledge'   => __( 'Knowledge base', 'shongshoy-premium' ),
	);
}

function ss_auth_account_markup() {
	if ( ! is_user_logged_in() ) {
		return ss_auth_login_shortcode();
	}

	$user    = wp_get_current_user();
	$profile = function_exists( 'ss_theme_author_profile' ) ? ss_theme_author_profile( $user->ID ) : array();
	$name    = ! empty( $profile['name'] ) ? $profile['name'] : $user->display_name;
	$bio     = isset( $profile['bio'] ) ? $profile['bio'] : '';
	$topics  = isset( $profile['topics'] ) ? (array) $profile['topics'] : array();
	$ui      = function ( $key, $fallback ) {
		return function_exists( 'ss_theme_author_ui' ) ? ss_theme_author_ui( $key, $fallback ) : $fallback;
	};
	$article_count = isset( $profile['articles'] ) ? (int) $profile['articles'] : count_user_posts( $user->ID, 'post', true );
	$opinion_count = isset( $profile['opinions'] ) ? (int) $profile['opinions'] : 0;
	ob_start();
	?>
	<div class="ss-auth-wrap ss-auth-profile-wrap">
		<div class="ss-auth-card">
			<div class="ss-auth-head ss-auth-profile-head">
				<?php echo get_avatar( $user->ID, 104, '', $name, array( 'class' => array( 'ss-auth-avatar' ) ) ); ?>
				<div>
					<span class="ss-auth-eyebrow"><?php echo esc_html( $ui( 'profile_active', 'Shongshoy profile' ) ); ?></span>
					<h1 class="ss-auth-title"><?php echo esc_html( $name ); ?></h1>
					<p class="ss-auth-note"><?php echo esc_html( $ui( 'profile_active_note', 'Your profile is active.' ) ); ?></p>
				</div>
			</div>
			<div class="ss-auth-profile-grid">
				<section class="ss-auth-profile-panel">
					<h2><?php echo esc_html( $ui( 'profile_about', 'About me' ) ); ?></h2>
					<?php if ( $bio ) : ?>
						<div class="ss-auth-profile-bio"><?php echo wp_kses_post( wpautop( $bio ) ); ?></div>
					<?php else : ?>
						<p class="ss-auth-profile-bio"><?php echo esc_html( $ui( 'author_intro', 'Add a short biography from your profile settings.' ) ); ?></p>
					<?php endif; ?>
					<?php if ( ! empty( $topics ) ) : ?>
						<ul class="ss-auth-profile-topics" aria-label="<?php echo esc_attr( $ui( 'author_topics', 'Areas of interest' ) ); ?>">
							<?php foreach ( $topics as $topic ) : ?>
								<li class="ss-auth-profile-topic"><?php echo esc_html( $topic ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
				<aside class="ss-auth-profile-panel">
					<ul class="ss-auth-profile-stats">
						<li class="ss-auth-profile-stat"><strong><?php echo esc_html( number_format_i18n( $article_count ) ); ?></strong><span><?php echo esc_html( $ui( 'profile_articles', 'Articles' ) ); ?></span></li>
						<?php if ( $opinion_count > 0 ) : ?><li class="ss-auth-profile-stat"><strong><?php echo esc_html( number_format_i18n( $opinion_count ) ); ?></strong><span><?php echo esc_html( $ui( 'profile_opinions', 'Opinions' ) ); ?></span></li><?php endif; ?>
					</ul>
					<ul class="ss-auth-profile-details">
						<li><strong><?php esc_html_e( 'Email', 'shongshoy-premium' ); ?></strong><?php echo esc_html( $user->user_email ); ?></li>
						<?php if ( ! empty( $profile['country'] ) ) : ?><li><strong><?php echo esc_html( $ui( 'author_country', 'Country' ) ); ?></strong><?php echo esc_html( $profile['country'] ); ?></li><?php endif; ?>
						<?php if ( ! empty( $profile['profession'] ) ) : ?><li><strong><?php echo esc_html( $ui( 'author_profession', 'Profession / identity' ) ); ?></strong><?php echo esc_html( $profile['profession'] ); ?></li><?php endif; ?>
					</ul>
					<div class="ss-auth-profile-actions">
						<a class="ss-auth-button" href="<?php echo esc_url( admin_url( 'profile.php' ) ); ?>"><?php echo esc_html( $ui( 'profile_edit', 'Edit profile' ) ); ?></a>
						<a class="ss-auth-button" href="<?php echo esc_url( wp_logout_url( get_permalink() ) ); ?>"><?php echo esc_html( $ui( 'profile_logout', 'Log out' ) ); ?></a>
					</div>
				</aside>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

function ss_auth_profile_fields( $user ) {
	$topics = (array) get_user_meta( $user->ID, 'ss_topics', true );
	?>
	<h2><?php esc_html_e( 'Shongshoy Profile', 'shongshoy-premium' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th><label for="ss_display_name_en"><?php esc_html_e( 'English display name', 'shongshoy-premium' ); ?></label></th>
			<td><input type="text" name="ss_display_name_en" id="ss_display_name_en" value="<?php echo esc_attr( get_user_meta( $user->ID, 'ss_display_name_en', true ) ); ?>" class="regular-text" /></td>
		</tr>
		<tr>
			<th><label for="ss_display_name_bn"><?php esc_html_e( 'Bangla display name', 'shongshoy-premium' ); ?></label></th>
			<td><input type="text" name="ss_display_name_bn" id="ss_display_name_bn" value="<?php echo esc_attr( get_user_meta( $user->ID, 'ss_display_name_bn', true ) ); ?>" class="regular-text" /></td>
		</tr>
		<tr>
			<th><label for="ss_country"><?php esc_html_e( 'Country', 'shongshoy-premium' ); ?></label></th>
			<td><input type="text" name="ss_country" id="ss_country" value="<?php echo esc_attr( get_user_meta( $user->ID, 'ss_country', true ) ); ?>" class="regular-text" /></td>
		</tr>
		<tr>
			<th><label for="ss_profession"><?php esc_html_e( 'Profession / identity', 'shongshoy-premium' ); ?></label></th>
			<td><input type="text" name="ss_profession" id="ss_profession" value="<?php echo esc_attr( get_user_meta( $user->ID, 'ss_profession', true ) ); ?>" class="regular-text" /></td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Topic interests', 'shongshoy-premium' ); ?></th>
			<td><input type="text" name="ss_topics" value="<?php echo esc_attr( implode( ', ', $topics ) ); ?>" class="regular-text" /></td>
		</tr>
		<tr>
			<th><label for="ss_short_bio"><?php esc_html_e( 'Short bio', 'shongshoy-premium' ); ?></label></th>
			<td><textarea name="ss_short_bio" id="ss_short_bio" rows="4" class="large-text"><?php echo esc_textarea( get_user_meta( $user->ID, 'ss_short_bio', true ) ); ?></textarea></td>
		</tr>
		<tr>
			<th><label for="ss_author_bio_bn"><?php esc_html_e( 'Bangla author bio', 'shongshoy-premium' ); ?></label></th>
			<td><textarea name="ss_author_bio_bn" id="ss_author_bio_bn" rows="4" class="large-text"><?php echo esc_textarea( get_user_meta( $user->ID, 'ss_author_bio_bn', true ) ); ?></textarea></td>
		</tr>
		<tr>
			<th><label for="ss_author_bio_en"><?php esc_html_e( 'English author bio', 'shongshoy-premium' ); ?></label></th>
			<td><textarea name="ss_author_bio_en" id="ss_author_bio_en" rows="4" class="large-text"><?php echo esc_textarea( get_user_meta( $user->ID, 'ss_author_bio_en', true ) ); ?></textarea></td>
		</tr>
		<tr>
			<th></th>
			<td><?php wp_nonce_field( 'ss_auth_profile_fields', 'ss_auth_profile_nonce' ); ?></td>
		</tr>
	</table>
	<?php
}

function ss_auth_save_profile_fields( $user_id ) {
	if ( ! current_user_can( 'edit_user', $user_id ) ) {
		return false;
	}
	if ( ! is_string( $_POST['ss_auth_profile_nonce'] ?? null ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ss_auth_profile_nonce'] ) ), 'ss_auth_profile_fields' ) ) {
		return false;
	}

	update_user_meta( $user_id, 'ss_display_name_en', is_string( $_POST['ss_display_name_en'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_display_name_en'] ) ) : '' );
	update_user_meta( $user_id, 'ss_display_name_bn', is_string( $_POST['ss_display_name_bn'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_display_name_bn'] ) ) : '' );
	update_user_meta( $user_id, 'ss_country', is_string( $_POST['ss_country'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_country'] ) ) : '' );
	update_user_meta( $user_id, 'ss_profession', is_string( $_POST['ss_profession'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['ss_profession'] ) ) : '' );
	update_user_meta( $user_id, 'ss_topics', is_string( $_POST['ss_topics'] ?? null ) ? array_filter( array_map( 'sanitize_key', wp_parse_list( wp_unslash( $_POST['ss_topics'] ) ) ) ) : array() );
	update_user_meta( $user_id, 'ss_short_bio', is_string( $_POST['ss_short_bio'] ?? null ) ? sanitize_textarea_field( wp_unslash( $_POST['ss_short_bio'] ) ) : '' );
	update_user_meta( $user_id, 'ss_author_bio_bn', is_string( $_POST['ss_author_bio_bn'] ?? null ) ? sanitize_textarea_field( wp_unslash( $_POST['ss_author_bio_bn'] ) ) : '' );
	update_user_meta( $user_id, 'ss_author_bio_en', is_string( $_POST['ss_author_bio_en'] ?? null ) ? sanitize_textarea_field( wp_unslash( $_POST['ss_author_bio_en'] ) ) : '' );

	return true;
}

function ss_auth_flash( $scope, $type, $text ) {
	$GLOBALS['ss_auth_flash'][ $scope ] = array(
		'type' => 'success' === $type ? 'success' : 'error',
		'text' => wp_strip_all_tags( (string) $text ),
	);
}

function ss_auth_take_flash( $scope ) {
	if ( empty( $GLOBALS['ss_auth_flash'][ $scope ] ) ) {
		if ( 'register' === $scope && isset( $_GET['registered'] ) ) {
			return array(
				'type' => 'success',
				'text' => __( 'Registration complete. You can log in now.', 'shongshoy-premium' ),
			);
		}
		return null;
	}

	return $GLOBALS['ss_auth_flash'][ $scope ];
}

function ss_auth_redirect_url( $theme_mod ) {
	$url = get_theme_mod( $theme_mod, '' );
	return $url ? wp_validate_redirect( $url, home_url( '/' ) ) : '';
}

function ss_auth_account_url( $type ) {
	if ( 'register' === $type ) {
		$url = get_theme_mod( 'ss_auth_register_page_url', '' );
		return $url ? $url : wp_registration_url();
	}

	$url = get_theme_mod( 'ss_auth_login_page_url', '' );
	return $url ? $url : wp_login_url();
}

function ss_auth_rate_limit_key( $scope ) {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	return 'ss_auth_' . sanitize_key( $scope ) . '_' . md5( $ip );
}

function ss_auth_rate_limit_hit( $scope ) {
	return absint( get_transient( ss_auth_rate_limit_key( $scope ) ) ) >= 8;
}

function ss_auth_rate_limit_increment( $scope ) {
	$key   = ss_auth_rate_limit_key( $scope );
	$count = absint( get_transient( $key ) );
	set_transient( $key, $count + 1, 15 * MINUTE_IN_SECONDS );
}
