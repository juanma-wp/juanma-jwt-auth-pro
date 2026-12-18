<?php

/**
 * Admin Settings for JWT Auth Pro
 *
 * This class handles the WordPress admin interface for configuring JWT authentication
 * settings with advanced security features including refresh token management.
 * It extends BaseAdminSettings from wp-rest-auth-toolkit to reuse common functionality
 * for general settings and cookie configuration display.
 *
 * The class creates admin pages, registers settings, validates input, and provides
 * methods to retrieve configuration values used throughout the plugin.
 *
 * @package   JM_JWTAuthPro
 * @author    JuanMa Garrido
 * @copyright 2025 JuanMa Garrido
 * @license   GPL-2.0-or-later
 * @since     2.0.0
 *
 * @link      https://github.com/juanma-wp/jwt-auth-pro
 */

namespace JM_JWTAuthPro;

use JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Admin\BaseAdminSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin settings class for JWT Auth Pro plugin.
 * Extends BaseAdminSettings to leverage common settings functionality.
 */
class JuanMa_JWT_Auth_Pro_Admin_Settings extends BaseAdminSettings {



	const OPTION_GROUP            = 'jwt_auth_pro_settings';
	const OPTION_JWT_SETTINGS     = 'jwt_auth_pro_settings';
	const OPTION_GENERAL_SETTINGS = 'jwt_auth_pro_general_settings';
	const OPTION_COOKIE_SETTINGS  = 'jwt_auth_cookie_config';

	/**
	 * Implement abstract methods from BaseAdminSettings
	 */

	/**
	 * Get the option group name for settings.
	 *
	 * @return string The option group name.
	 */
	protected function getOptionGroup(): string {
		return self::OPTION_GROUP;
	}

	/**
	 * Get the general settings option name.
	 *
	 * @return string The general settings option name.
	 */
	protected function getGeneralSettingsOption(): string {
		return self::OPTION_GENERAL_SETTINGS;
	}

	/**
	 * Get the cookie settings option name.
	 *
	 * @return string The cookie settings option name.
	 */
	protected function getCookieSettingsOption(): string {
		return self::OPTION_COOKIE_SETTINGS;
	}

	/**
	 * Get the admin page slug.
	 *
	 * @return string The admin page slug.
	 */
	protected function getPageSlug(): string {
		return 'juanma-jwt-auth-pro';
	}

	/**
	 * Get the cookie configuration class name.
	 *
	 * @return string The cookie configuration class name.
	 */
	protected function getCookieConfigClass(): string {
		return 'JuanMa_JWT_Auth_Pro_Cookie_Config';
	}

	/**
	 * Override to provide the cookie name from Auth_JWT class
	 */
	protected function getCookieName(): ?string {
		if ( class_exists( '\Auth_JWT' ) ) {
			return \Auth_JWT::REFRESH_COOKIE_NAME;
		}
		return 'wp_jwt_refresh_token';
	}

	/**
	 * Override to provide JWT-specific constant prefix
	 */
	protected function getCookieConstantPrefix(): string {
		return 'JWT_AUTH_COOKIE';
	}

	/**
	 * Override to provide JWT-specific filter prefix
	 */
	protected function getCookieFilterPrefix(): string {
		return 'jwt_auth_cookie';
	}

	/**
	 * Constructor. Initialize admin hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_filter( 'wp_redirect', array( $this, 'preserve_tab_on_redirect' ), 10, 2 );
	}

	/**
	 * Add admin menu page.
	 */
	public function add_admin_menu(): void {
		add_options_page(
			'JuanMa JWT Auth Pro Settings',
			'JuanMa JWT Auth Pro',
			'activate_plugins',
			'juanma-jwt-auth-pro',
			array( $this, 'admin_page' )
		);
	}

	/**
	 * Register WordPress settings and fields.
	 */
	public function register_settings(): void {
		// Register JWT-specific settings.
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_JWT_SETTINGS,
			array(
				'sanitize_callback' => array( $this, 'sanitize_jwt_settings' ),
			)
		);

		// JWT Settings Section.
		add_settings_section(
			'jwt_settings',
			'JWT Authentication Settings',
			array( $this, 'jwt_settings_section' ),
			'juanma-jwt-auth-pro-settings'
		);

		add_settings_field(
			'jwt_secret_key',
			'JWT Secret Key',
			array( $this, 'jwt_secret_key_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		add_settings_field(
			'jwt_access_token_expiry',
			'Access Token Expiry (seconds)',
			array( $this, 'jwt_access_token_expiry_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		add_settings_field(
			'jwt_refresh_token_expiry',
			'Refresh Token Expiry (seconds)',
			array( $this, 'jwt_refresh_token_expiry_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		add_settings_field(
			'jwt_passkeys_enabled',
			__( 'Passkeys', 'juanma-jwt-auth-pro' ),
			array( $this, 'jwt_passkeys_enabled_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		add_settings_field(
			'jwt_passkey_rp_id',
			__( 'Passkey relying party ID', 'juanma-jwt-auth-pro' ),
			array( $this, 'jwt_passkey_rp_id_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		add_settings_field(
			'jwt_passkey_rp_name',
			__( 'Passkey relying party name', 'juanma-jwt-auth-pro' ),
			array( $this, 'jwt_passkey_rp_name_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		add_settings_field(
			'jwt_passkey_origins',
			__( 'Passkey allowed origins', 'juanma-jwt-auth-pro' ),
			array( $this, 'jwt_passkey_origins_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		add_settings_field(
			'jwt_email_otp_enabled',
			__( 'Email sign-in code', 'juanma-jwt-auth-pro' ),
			array( $this, 'jwt_email_otp_enabled_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		add_settings_field(
			'jwt_email_otp_ttl',
			__( 'Email code lifetime (seconds)', 'juanma-jwt-auth-pro' ),
			array( $this, 'jwt_email_otp_ttl_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		add_settings_field(
			'jwt_email_otp_length',
			__( 'Email code length', 'juanma-jwt-auth-pro' ),
			array( $this, 'jwt_email_otp_length_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		add_settings_field(
			'jwt_disable_password_login',
			__( 'Password sign-in', 'juanma-jwt-auth-pro' ),
			array( $this, 'jwt_disable_password_login_field' ),
			'juanma-jwt-auth-pro-settings',
			'jwt_settings'
		);

		// Use parent class for General Settings (no duplication!).
		$this->registerGeneralSettings( 'juanma-jwt-auth-pro-general' );

		// Use parent class for Cookie Settings (no duplication!).
		$this->registerCookieSettings( 'juanma-jwt-auth-pro-cookies' );
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_scripts( string $hook ): void {
		if ( 'settings_page_juanma-jwt-auth-pro' !== $hook ) {
			return;
		}

		// Enqueue admin CSS.
		wp_enqueue_style(
			'juanma-jwt-auth-pro-admin',
			plugin_dir_url( __DIR__ ) . 'assets/admin.css',
			array(),
			JMJAP_VERSION
		);

		wp_enqueue_script(
			'juanma-jwt-auth-pro-admin',
			plugin_dir_url( __DIR__ ) . 'assets/admin.js',
			array( 'jquery', 'jquery-ui-tooltip' ),
			JMJAP_VERSION,
			true
		);

		wp_localize_script(
			'juanma-jwt-auth-pro-admin',
			'wpRestAuthJWT',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'jwt_auth_pro_nonce' ),
				'restUrl' => rest_url(),
			)
		);
	}

	/**
	 * Render the admin settings page.
	 */
	public function admin_page(): void {
		// Check for valid admin page access - requires plugin activation permissions.
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'juanma-jwt-auth-pro' ) );
		}

		// For tab navigation, we'll validate the tab parameter directly instead of requiring nonce.
		$allowed_tabs = array( 'jwt', 'general', 'cookies', 'api-docs' );
		if ( current_user_can( 'manage_options' ) ) {
			$allowed_tabs[] = 'sessions';
		}
		$active_tab = 'jwt'; // Default tab.

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab navigation in admin doesn't require nonce.
		if ( isset( $_GET['tab'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab navigation in admin doesn't require nonce.
			$requested_tab = sanitize_text_field( wp_unslash( $_GET['tab'] ) );
			if ( in_array( $requested_tab, $allowed_tabs, true ) ) {
				$active_tab = $requested_tab;
			}
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( '🚀 JuanMa JWT Auth Pro Settings', 'juanma-jwt-auth-pro' ); ?></h1>
			<p class="description"><?php echo esc_html__( 'Modern JWT authentication with secure refresh tokens for WordPress REST API', 'juanma-jwt-auth-pro' ); ?></p>

			<nav class="nav-tab-wrapper">
				<a href="?page=juanma-jwt-auth-pro&tab=jwt" class="nav-tab <?php echo esc_attr( 'jwt' === $active_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'JWT Settings', 'juanma-jwt-auth-pro' ); ?></a>
				<a href="?page=juanma-jwt-auth-pro&tab=general" class="nav-tab <?php echo esc_attr( 'general' === $active_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'General Settings', 'juanma-jwt-auth-pro' ); ?></a>
				<a href="?page=juanma-jwt-auth-pro&tab=cookies" class="nav-tab <?php echo esc_attr( 'cookies' === $active_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Cookie Settings', 'juanma-jwt-auth-pro' ); ?></a>
				<a href="?page=juanma-jwt-auth-pro&tab=api-docs" class="nav-tab <?php echo esc_attr( 'api-docs' === $active_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'API Documentation', 'juanma-jwt-auth-pro' ); ?></a>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a href="?page=juanma-jwt-auth-pro&tab=sessions" class="nav-tab <?php echo esc_attr( 'sessions' === $active_tab ? 'nav-tab-active' : '' ); ?>"><?php esc_html_e( 'Sessions', 'juanma-jwt-auth-pro' ); ?></a>
				<?php endif; ?>
			</nav>

			<?php if ( 'sessions' === $active_tab ) : ?>
				<?php \JuanMa_JWT_Sessions::render_screen(); ?>
			<?php elseif ( 'api-docs' === $active_tab ) : ?>
				<?php $this->render_api_docs_tab(); ?>
			<?php else : ?>
				<form method="post" action="options.php">
					<?php
					settings_fields( self::OPTION_GROUP );

					if ( 'jwt' === $active_tab ) {
						do_settings_sections( 'juanma-jwt-auth-pro-settings' );
						submit_button();
					} elseif ( 'general' === $active_tab ) {
						do_settings_sections( 'juanma-jwt-auth-pro-general' );
						submit_button();
					} elseif ( 'cookies' === $active_tab ) {
						do_settings_sections( 'juanma-jwt-auth-pro-cookies' );
						// No submit button for read-only cookie settings.
					}
					?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the API documentation tab with Swagger UI.
	 */
	private function render_api_docs_tab(): void {
		$openapi_url = rest_url( 'jwt/v1/openapi' );
		?>
		<div class="api-docs-container">
			<div id="swagger-ui"></div>
		</div>
		<?php
		$plugin_url = plugin_dir_url( __DIR__ );
		wp_enqueue_script( 'swagger-ui-bundle', $plugin_url . 'assets/swagger-ui/swagger-ui-bundle.js', array(), '5.10.0', true );
		wp_enqueue_script( 'swagger-ui-preset', $plugin_url . 'assets/swagger-ui/swagger-ui-standalone-preset.js', array( 'swagger-ui-bundle' ), '5.10.0', true );
		wp_enqueue_style( 'swagger-ui-css', $plugin_url . 'assets/swagger-ui/swagger-ui.css', array(), '5.10.0' );

		wp_add_inline_script(
			'swagger-ui-preset',
			sprintf(
				'window.onload = function() {
				window.ui = SwaggerUIBundle({
					url: "%s",
					dom_id: "#swagger-ui",
					deepLinking: true,
					presets: [
						SwaggerUIBundle.presets.apis,
						SwaggerUIStandalonePreset
					],
					plugins: [
						SwaggerUIBundle.plugins.DownloadUrl
					],
					layout: "StandaloneLayout",
					persistAuthorization: true,
					tryItOutEnabled: true
				});
			};',
				esc_url( $openapi_url )
			)
		);
	}


	/**
	 * Section callbacks.
	 */

	/**
	 * Render JWT settings section description.
	 */
	public function jwt_settings_section(): void {
		echo '<p>Configure JWT authentication settings. JWT tokens provide stateless authentication for your WordPress REST API.</p>';
	}

	/**
	 * JWT-specific field callbacks.
	 */

	/**
	 * Render the JWT secret key field.
	 */
	public function jwt_secret_key_field(): void {
		$settings        = get_option( self::OPTION_JWT_SETTINGS, array() );
		$database_secret = '';
		if ( is_array( $settings ) && isset( $settings['secret_key'] ) && is_string( $settings['secret_key'] ) ) {
			$database_secret = wp_auth_jwt_secret_for_display( $settings['secret_key'] );
		}

		// A wp-config constant wins. The historical placeholder is never printed.
		$config_secret = '';
		if ( defined( 'JMJAP_SECRET' ) && is_string( JMJAP_SECRET ) ) {
			$config_secret = wp_auth_jwt_secret_for_display( JMJAP_SECRET );
		}
		$using_config = '' !== $config_secret;

		// Show the active secret (config takes priority).
		$active_secret = $using_config ? $config_secret : $database_secret;

		if ( $using_config ) {
			?>
			<input type="password" id="jwt_secret_key" value="<?php echo esc_attr( $active_secret ); ?>" class="regular-text" readonly />
			<button type="button" id="toggle_jwt_secret" class="button">Show/Hide</button>
			<p class="description">
				<strong>✅ JWT Secret Key is defined in wp-config.php</strong><br>
				This secret key from your wp-config.php file takes priority over database settings.
				To use a different secret, remove the <code>JMJAP_SECRET</code> constant from wp-config.php.
			</p>
			<?php
		} else {
			?>
			<input type="password" id="jwt_secret_key" name="<?php echo esc_attr( self::OPTION_JWT_SETTINGS ); ?>[secret_key]" value="<?php echo esc_attr( $database_secret ); ?>" class="regular-text" />
			<button type="button" id="generate_jwt_secret" class="button">Generate New Secret</button>
			<button type="button" id="toggle_jwt_secret" class="button">Show/Hide</button>
			<p class="description">
				A secure random string used to sign JWT tokens. Generate a new one or enter your own (minimum 32 characters recommended).<br>
				<strong>Tip:</strong> For better security, define <code>JMJAP_SECRET</code> in your wp-config.php file instead.
			</p>
			<?php
		}
	}

	/**
	 * Render the JWT access token expiry field.
	 */
	public function jwt_access_token_expiry_field(): void {
		$settings       = get_option( self::OPTION_JWT_SETTINGS, array() );
		$database_value = $settings['access_token_expiry'] ?? 3600;

		// Check if JMJAP_ACCESS_TTL is defined in wp-config.php.
		$config_value = defined( 'JMJAP_ACCESS_TTL' ) ? JMJAP_ACCESS_TTL : null;
		$using_config = null !== $config_value;

		// Show the active value (config takes priority).
		$active_value = $using_config ? $config_value : $database_value;

		if ( $using_config ) {
			?>
			<input type="number" id="jwt_access_token_expiry" value="<?php echo esc_attr( $active_value ); ?>" min="300" max="86400" readonly />
			<p class="description">
				<strong>✅ Access Token TTL is defined in wp-config.php (<?php echo esc_html( $active_value ); ?> seconds = <?php echo esc_html( human_time_diff( 0, $active_value ) ); ?>)</strong><br>
				This value from your wp-config.php file takes priority over database settings.
			</p>
			<?php
		} else {
			?>
			<input type="number" id="jwt_access_token_expiry" name="<?php echo esc_attr( self::OPTION_JWT_SETTINGS ); ?>[access_token_expiry]" value="<?php echo esc_attr( $database_value ); ?>" min="300" max="86400" />
			<p class="description">
				How long access tokens remain valid in seconds. Default: 3600 (1 hour). Range: 300-86400 seconds.<br>
				<strong>Tip:</strong> Define <code>JMJAP_ACCESS_TTL</code> in wp-config.php for better control.
			</p>
			<?php
		}
	}

	/**
	 * Render the JWT refresh token expiry field.
	 */
	public function jwt_refresh_token_expiry_field(): void {
		$settings       = get_option( self::OPTION_JWT_SETTINGS, array() );
		$database_value = $settings['refresh_token_expiry'] ?? 2592000;

		// Check if JMJAP_REFRESH_TTL is defined in wp-config.php.
		$config_value = defined( 'JMJAP_REFRESH_TTL' ) ? JMJAP_REFRESH_TTL : null;
		$using_config = null !== $config_value;

		// Show the active value (config takes priority).
		$active_value = $using_config ? $config_value : $database_value;

		if ( $using_config ) {
			?>
			<input type="number" id="jwt_refresh_token_expiry" value="<?php echo esc_attr( $active_value ); ?>" min="3600" max="31536000" readonly />
			<p class="description">
				<strong>✅ Refresh Token TTL is defined in wp-config.php (<?php echo esc_html( $active_value ); ?> seconds = <?php echo esc_html( human_time_diff( 0, $active_value ) ); ?>)</strong><br>
				This value from your wp-config.php file takes priority over database settings.
			</p>
			<?php
		} else {
			?>
			<input type="number" id="jwt_refresh_token_expiry" name="<?php echo esc_attr( self::OPTION_JWT_SETTINGS ); ?>[refresh_token_expiry]" value="<?php echo esc_attr( $database_value ); ?>" min="3600" max="31536000" />
			<p class="description">
				How long refresh tokens remain valid in seconds. Default: 2592000 (30 days). Range: 3600-31536000 seconds.<br>
				<strong>Tip:</strong> Define <code>JMJAP_REFRESH_TTL</code> in wp-config.php for better control.
			</p>
			<?php
		}
	}

	/**
	 * Enable or disable passkey ceremonies.
	 */
	public function jwt_passkeys_enabled_field(): void {
		$settings = get_option( self::OPTION_JWT_SETTINGS, array() );
		$enabled  = is_array( $settings ) && ! empty( $settings['passkeys_enabled'] );
		$locked   = defined( 'JMJAP_PASSKEYS' );

		if ( $locked ) {
			echo '<input type="checkbox" id="jwt_passkeys_enabled" ' . checked( $enabled, true, false ) . ' disabled="disabled" /> ';
			echo '<p class="description">' . esc_html__( 'JMJAP_PASSKEYS in wp-config.php overrides this checkbox.', 'juanma-jwt-auth-pro' ) . '</p>';
			return;
		}

		echo '<input type="hidden" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[passkeys_enabled]" value="0" />';
		echo '<label><input type="checkbox" id="jwt_passkeys_enabled" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[passkeys_enabled]" value="1" ' . checked( $enabled, true, false ) . ' /> ';
		echo esc_html__( 'Allow passkey registration and sign-in', 'juanma-jwt-auth-pro' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Off by default. When enabled, an authenticated user can register a passkey and later receive the same JWT tokens as a password login.', 'juanma-jwt-auth-pro' ) . '</p>';
	}

	/**
	 * Relying party ID field.
	 */
	public function jwt_passkey_rp_id_field(): void {
		$settings = get_option( self::OPTION_JWT_SETTINGS, array() );
		$value    = is_array( $settings ) && isset( $settings['passkey_rp_id'] ) ? (string) $settings['passkey_rp_id'] : '';
		$locked   = defined( 'JMJAP_PASSKEY_RP_ID' ) && is_string( JMJAP_PASSKEY_RP_ID ) && '' !== JMJAP_PASSKEY_RP_ID;

		if ( $locked ) {
			echo '<input type="text" id="jwt_passkey_rp_id" class="regular-text" value="' . esc_attr( JMJAP_PASSKEY_RP_ID ) . '" readonly="readonly" />';
			echo '<p class="description">' . esc_html__( 'JMJAP_PASSKEY_RP_ID in wp-config.php overrides this field. It must be a domain, or localhost, with no scheme or port.', 'juanma-jwt-auth-pro' ) . '</p>';
			return;
		}

		echo '<input type="text" id="jwt_passkey_rp_id" class="regular-text" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[passkey_rp_id]" value="' . esc_attr( $value ) . '" placeholder="example.com" />';
		echo '<p class="description">' . esc_html__( 'Leave empty to use the hostname of the site home URL. Browsers require this to match the page that calls navigator.credentials.', 'juanma-jwt-auth-pro' ) . '</p>';
	}

	/**
	 * Relying party display name.
	 */
	public function jwt_passkey_rp_name_field(): void {
		$settings = get_option( self::OPTION_JWT_SETTINGS, array() );
		$value    = is_array( $settings ) && isset( $settings['passkey_rp_name'] ) ? (string) $settings['passkey_rp_name'] : '';
		echo '<input type="text" id="jwt_passkey_rp_name" class="regular-text" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[passkey_rp_name]" value="' . esc_attr( $value ) . '" maxlength="128" />';
		echo '<p class="description">' . esc_html__( 'Shown by the browser during the passkey prompt. Leave empty to use the site title.', 'juanma-jwt-auth-pro' ) . '</p>';
	}

	/**
	 * Allowed WebAuthn origins.
	 */
	public function jwt_passkey_origins_field(): void {
		$settings = get_option( self::OPTION_JWT_SETTINGS, array() );
		$value    = is_array( $settings ) && isset( $settings['passkey_origins'] ) ? (string) $settings['passkey_origins'] : '';
		$locked   = defined( 'JMJAP_PASSKEY_ORIGINS' ) && is_string( JMJAP_PASSKEY_ORIGINS ) && '' !== trim( JMJAP_PASSKEY_ORIGINS );

		if ( $locked ) {
			echo '<textarea id="jwt_passkey_origins" class="large-text" rows="4" readonly="readonly">' . esc_textarea( JMJAP_PASSKEY_ORIGINS ) . '</textarea>';
			echo '<p class="description">' . esc_html__( 'JMJAP_PASSKEY_ORIGINS in wp-config.php overrides this field.', 'juanma-jwt-auth-pro' ) . '</p>';
			return;
		}

		echo '<textarea id="jwt_passkey_origins" class="large-text" rows="4" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[passkey_origins]">' . esc_textarea( $value ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'One origin per line, for example https://example.com. Leave empty to allow the home and site URL origins. HTTPS is required except for http://localhost.', 'juanma-jwt-auth-pro' ) . '</p>';
	}

	/**
	 * Enable or disable email one-time-code sign-in.
	 */
	public function jwt_email_otp_enabled_field(): void {
		$settings = get_option( self::OPTION_JWT_SETTINGS, array() );
		$enabled  = is_array( $settings ) && ! empty( $settings['email_otp_enabled'] );
		$locked   = defined( 'JMJAP_EMAIL_OTP' );

		if ( $locked ) {
			echo '<input type="checkbox" id="jwt_email_otp_enabled" ' . checked( $enabled, true, false ) . ' disabled="disabled" /> ';
			echo '<p class="description">' . esc_html__( 'JMJAP_EMAIL_OTP in wp-config.php overrides this checkbox.', 'juanma-jwt-auth-pro' ) . '</p>';
		} else {
			echo '<input type="hidden" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[email_otp_enabled]" value="0" />';
			echo '<label><input type="checkbox" id="jwt_email_otp_enabled" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[email_otp_enabled]" value="1" ' . checked( $enabled, true, false ) . ' /> ';
			echo esc_html__( 'Allow sign-in with an email code', 'juanma-jwt-auth-pro' ) . '</label>';
			echo '<p class="description">' . esc_html__( 'Off by default. When enabled, an existing user can request a one-time code and receive the same JWT tokens as a password login. New accounts are not created.', 'juanma-jwt-auth-pro' ) . '</p>';
		}

		echo '<p class="description">' . esc_html__( 'Accounts that can manage options, including administrators, cannot use email sign-in unless the juanma_jwt_auth_pro_email_otp_user_allowed filter returns true for them. A mailbox compromise then cannot skip wp-login.php protections such as two-factor authentication.', 'juanma-jwt-auth-pro' ) . '</p>';
	}

	/**
	 * Email code lifetime in seconds.
	 */
	public function jwt_email_otp_ttl_field(): void {
		$settings = get_option( self::OPTION_JWT_SETTINGS, array() );
		$seconds  = is_array( $settings ) && isset( $settings['email_otp_ttl'] ) ? (int) $settings['email_otp_ttl'] : 600;
		$locked   = defined( 'JMJAP_EMAIL_OTP_TTL' );

		if ( $locked ) {
			echo '<input type="number" id="jwt_email_otp_ttl" value="' . esc_attr( (string) (int) JMJAP_EMAIL_OTP_TTL ) . '" readonly="readonly" />';
			echo '<p class="description">' . esc_html__( 'JMJAP_EMAIL_OTP_TTL in wp-config.php overrides this field. The value is seconds, from 60 to 900.', 'juanma-jwt-auth-pro' ) . '</p>';
			return;
		}

		echo '<input type="number" id="jwt_email_otp_ttl" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[email_otp_ttl]" value="' . esc_attr( (string) $seconds ) . '" min="60" max="900" />';
		echo '<p class="description">' . esc_html__( 'How long a sign-in code stays valid, in seconds. Default: 600 (10 minutes). Range: 60–900 (1–15 minutes).', 'juanma-jwt-auth-pro' ) . '</p>';
	}

	/**
	 * Email code length, 6 or 8 digits.
	 */
	public function jwt_email_otp_length_field(): void {
		$settings = get_option( self::OPTION_JWT_SETTINGS, array() );
		$length   = is_array( $settings ) && isset( $settings['email_otp_length'] ) ? (int) $settings['email_otp_length'] : 6;
		if ( 8 !== $length ) {
			$length = 6;
		}
		$locked = defined( 'JMJAP_EMAIL_OTP_LENGTH' );

		if ( $locked ) {
			echo '<input type="number" id="jwt_email_otp_length" value="' . esc_attr( (string) (int) JMJAP_EMAIL_OTP_LENGTH ) . '" readonly="readonly" />';
			echo '<p class="description">' . esc_html__( 'JMJAP_EMAIL_OTP_LENGTH in wp-config.php overrides this field. Use 6 or 8.', 'juanma-jwt-auth-pro' ) . '</p>';
			return;
		}

		echo '<select id="jwt_email_otp_length" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[email_otp_length]">';
		echo '<option value="6" ' . selected( $length, 6, false ) . '>6</option>';
		echo '<option value="8" ' . selected( $length, 8, false ) . '>8</option>';
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Digits in each sign-in code. Default: 6.', 'juanma-jwt-auth-pro' ) . '</p>';
	}

	/**
	 * Disable password login on POST /jwt/v1/token.
	 */
	public function jwt_disable_password_login_field(): void {
		$settings = get_option( self::OPTION_JWT_SETTINGS, array() );
		$disabled = is_array( $settings ) && ! empty( $settings['disable_password_login'] );
		$locked   = defined( 'JMJAP_DISABLE_PASSWORD_LOGIN' );

		if ( $locked ) {
			echo '<input type="checkbox" id="jwt_disable_password_login" ' . checked( $disabled, true, false ) . ' disabled="disabled" /> ';
			echo '<p class="description">' . esc_html__( 'JMJAP_DISABLE_PASSWORD_LOGIN in wp-config.php overrides this checkbox.', 'juanma-jwt-auth-pro' ) . '</p>';
		} else {
			echo '<input type="hidden" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[disable_password_login]" value="0" />';
			echo '<label><input type="checkbox" id="jwt_disable_password_login" name="' . esc_attr( self::OPTION_JWT_SETTINGS ) . '[disable_password_login]" value="1" ' . checked( $disabled, true, false ) . ' /> ';
			echo esc_html__( 'Disable password sign-in on the JWT token endpoint', 'juanma-jwt-auth-pro' ) . '</label>';
			echo '<p class="description">' . esc_html__( 'Off by default. When on, POST /jwt/v1/token rejects passwords. Passkeys, email codes, refresh, and session management keep working. The WordPress login screen (wp-login.php) is not affected, so this does not lock you out of wp-admin.', 'juanma-jwt-auth-pro' ) . '</p>';
		}

		$warning = \JuanMa_JWT_Email_Otp_Config::passwordless_gap_warning();
		if ( '' !== $warning ) {
			echo '<p class="description"><strong>' . esc_html__( 'Warning:', 'juanma-jwt-auth-pro' ) . '</strong> ' . esc_html( $warning ) . '</p>';
		}
	}

	/**
	 * Sanitization callbacks.
	 */
	/**
	 * Sanitize JWT settings input.
	 *
	 * @param array|null $input Raw input values.
	 * @return array Sanitized values.
	 */
	public function sanitize_jwt_settings( $input ): array {
		// Start from the stored option so a partial save cannot drop the secret.
		$existing = get_option( self::OPTION_JWT_SETTINGS, array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		if ( wp_auth_jwt_is_placeholder_secret( $existing['secret_key'] ?? null ) ) {
			$existing['secret_key'] = '';
		}

		// Saving from a different tab submits no JWT fields.
		if ( ! is_array( $input ) || empty( $input ) ) {
			return $existing;
		}

		$sanitized = $existing;

		if ( array_key_exists( 'secret_key', $input ) ) {
			$secret_key = sanitize_text_field( (string) $input['secret_key'] );
			if ( wp_auth_jwt_is_placeholder_secret( $secret_key ) || strlen( $secret_key ) < 32 ) {
				add_settings_error(
					self::OPTION_JWT_SETTINGS,
					'jwt_secret_key',
					'JWT Secret Key must be at least 32 characters long.'
				);
			} else {
				$sanitized['secret_key'] = $secret_key;
			}
		}

		if ( isset( $input['access_token_expiry'] ) ) {
			$expiry                           = intval( $input['access_token_expiry'] );
			$sanitized['access_token_expiry'] = max( 300, min( 86400, $expiry ) );
		}

		if ( isset( $input['refresh_token_expiry'] ) ) {
			$expiry                            = intval( $input['refresh_token_expiry'] );
			$sanitized['refresh_token_expiry'] = max( 3600, min( 31536000, $expiry ) );
		}

		if ( array_key_exists( 'passkeys_enabled', $input ) && ! defined( 'JMJAP_PASSKEYS' ) ) {
			$sanitized['passkeys_enabled'] = empty( $input['passkeys_enabled'] ) ? 0 : 1;
		}

		if ( array_key_exists( 'passkey_rp_id', $input ) && ! ( defined( 'JMJAP_PASSKEY_RP_ID' ) && is_string( JMJAP_PASSKEY_RP_ID ) && '' !== JMJAP_PASSKEY_RP_ID ) ) {
			$rp_id = strtolower( sanitize_text_field( (string) $input['passkey_rp_id'] ) );
			if ( '' === $rp_id || \JuanMa_JWT_Passkey_Config::is_valid_rp_id( $rp_id ) ) {
				$sanitized['passkey_rp_id'] = $rp_id;
			} else {
				add_settings_error(
					self::OPTION_JWT_SETTINGS,
					'passkey_rp_id',
					__( 'Passkey relying party ID must be a domain name, or localhost, with no scheme, port, or path.', 'juanma-jwt-auth-pro' )
				);
			}
		}

		if ( array_key_exists( 'passkey_rp_name', $input ) ) {
			$name = sanitize_text_field( (string) $input['passkey_rp_name'] );
			if ( strlen( $name ) > 128 ) {
				$name = substr( $name, 0, 128 );
			}
			$sanitized['passkey_rp_name'] = $name;
		}

		if ( array_key_exists( 'passkey_origins', $input ) && ! ( defined( 'JMJAP_PASSKEY_ORIGINS' ) && is_string( JMJAP_PASSKEY_ORIGINS ) && '' !== trim( JMJAP_PASSKEY_ORIGINS ) ) ) {
			$raw     = sanitize_textarea_field( (string) $input['passkey_origins'] );
			$origins = \JuanMa_JWT_Passkey_Config::parse_origin_list( $raw );
			$pieces  = preg_split( '/[\s,]+/', trim( $raw ) );
			$pieces  = is_array( $pieces ) ? array_filter( $pieces ) : array();
			if ( count( $pieces ) !== count( $origins ) ) {
				add_settings_error(
					self::OPTION_JWT_SETTINGS,
					'passkey_origins',
					__( 'Some passkey origins were removed because they are not absolute http or https origins.', 'juanma-jwt-auth-pro' )
				);
			}
			$sanitized['passkey_origins'] = implode( "\n", $origins );
		}

		if ( array_key_exists( 'email_otp_enabled', $input ) && ! defined( 'JMJAP_EMAIL_OTP' ) ) {
			$sanitized['email_otp_enabled'] = empty( $input['email_otp_enabled'] ) ? 0 : 1;
		}

		if ( array_key_exists( 'email_otp_ttl', $input ) && ! defined( 'JMJAP_EMAIL_OTP_TTL' ) ) {
			$ttl = (int) $input['email_otp_ttl'];
			if ( $ttl < 60 ) {
				$ttl = 60;
			}
			if ( $ttl > 900 ) {
				$ttl = 900;
			}
			$sanitized['email_otp_ttl'] = $ttl;
		}

		if ( array_key_exists( 'email_otp_length', $input ) && ! defined( 'JMJAP_EMAIL_OTP_LENGTH' ) ) {
			$sanitized['email_otp_length'] = 8 === (int) $input['email_otp_length'] ? 8 : 6;
		}

		if ( array_key_exists( 'disable_password_login', $input ) && ! defined( 'JMJAP_DISABLE_PASSWORD_LOGIN' ) ) {
			$sanitized['disable_password_login'] = empty( $input['disable_password_login'] ) ? 0 : 1;
			if ( 1 === (int) $sanitized['disable_password_login'] && ! self::passwordless_sign_in_will_be_on( $sanitized ) ) {
				add_settings_error(
					self::OPTION_JWT_SETTINGS,
					'disable_password_login',
					__( 'Password sign-in on /jwt/v1/token will be rejected, and neither email codes nor passkeys are enabled. Apps that use this plugin will not be able to sign in. The WordPress login screen is unchanged.', 'juanma-jwt-auth-pro' ),
					'warning'
				);
			}
		}

		return $sanitized;
	}

	/**
	 * Whether the values about to be saved leave a passwordless JWT sign-in on.
	 *
	 * A wp-config constant wins, including when this form does not submit that checkbox.
	 *
	 * @param array<string, mixed> $sanitized Settings after this save.
	 * @return bool
	 */
	private static function passwordless_sign_in_will_be_on( array $sanitized ): bool {
		if ( defined( 'JMJAP_EMAIL_OTP' ) ) {
			$otp = \JuanMa_JWT_Email_Otp_Config::enabled();
		} else {
			$otp = ! empty( $sanitized['email_otp_enabled'] );
		}

		if ( defined( 'JMJAP_PASSKEYS' ) ) {
			$passkeys = \JuanMa_JWT_Passkey_Config::enabled();
		} else {
			$passkeys = ! empty( $sanitized['passkeys_enabled'] );
		}

		return $otp || $passkeys;
	}

	/**
	 * Helper methods to get settings.
	 */
	/**
	 * Get JWT settings with default values.
	 *
	 * @return array JWT settings.
	 */
	public static function get_jwt_settings(): array {
		return get_option(
			self::OPTION_JWT_SETTINGS,
			array(
				'secret_key'             => '',
				'access_token_expiry'    => 3600,
				'refresh_token_expiry'   => 2592000,
				'passkeys_enabled'       => 0,
				'passkey_rp_id'          => '',
				'passkey_rp_name'        => '',
				'passkey_origins'        => '',
				'email_otp_enabled'      => 0,
				'email_otp_ttl'          => 600,
				'email_otp_length'       => 6,
				'disable_password_login' => 0,
			)
		);
	}

	/**
	 * Get general settings.
	 *
	 * @return array General settings array with defaults.
	 */
	public static function get_general_settings(): array {
		return get_option(
			self::OPTION_GENERAL_SETTINGS,
			array(
				'cors_enabled'         => false,
				'cors_allowed_origins' => '',
				'debug_mode'           => false,
			)
		);
	}

	/**
	 * Preserve tab parameter on settings save redirect.
	 *
	 * @param string $location Redirect location.
	 * @param int    $status   HTTP status code.
	 * @return string Modified redirect location.
	 */
	public function preserve_tab_on_redirect( string $location, int $status ): string {
		// Only modify redirects to our settings page.
		if ( false === strpos( $location, 'page=juanma-jwt-auth-pro' ) ) {
			return $location;
		}

		// Check if we have a tab parameter in the referer. Reading referer for tab navigation doesn't require nonce.
		if ( isset( $_POST['_wp_http_referer'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			// Parse URL for tab parameter.
			$referer = wp_unslash( $_POST['_wp_http_referer'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$parts   = wp_parse_url( $referer );
			if ( isset( $parts['query'] ) ) {
				parse_str( $parts['query'], $query );
				if ( isset( $query['tab'] ) ) {
					$location = add_query_arg( 'tab', sanitize_text_field( $query['tab'] ), $location );
				}
			}
		}

		return $location;
	}
}
