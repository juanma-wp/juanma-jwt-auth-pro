<?php

/**
 * Plugin Name: JuanMa JWT Auth Pro
 * Description: Modern JWT authentication with refresh tokens for WordPress REST API - built for SPAs and mobile apps
 * Version: 1.6.0
 * Author: Juan Manuel Garrido
 * Author URI: https://juanma.codes
 * Plugin URI: https://jwt-auth-pro.juanma.codes/
 * Text Domain: juanma-jwt-auth-pro
 * Requires at least: 6.2
 * Requires PHP: 8.2
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * JWT Auth Pro - Advanced JWT authentication with secure refresh token architecture
 *
 * Unlike basic JWT plugins that use single long-lived tokens, JWT Auth Pro implements
 * modern OAuth 2.0 best practices with short-lived access tokens and secure refresh tokens.
 * This dramatically improves security for Single Page Applications (SPAs) and mobile apps.
 *
 * Key Security Advantages:
 * - Short-lived JWT access tokens (configurable, default 1 hour)
 * - Secure HTTP-only refresh tokens stored in database
 * - Automatic token rotation and revocation capabilities
 * - Protection against XSS attacks via HTTP-only cookies
 * - Complete token lifecycle management with user session tracking
 * - CORS support optimized for modern web applications
 * - WordPress security standards compliant
 *
 * Perfect for developers building modern applications that require enterprise-grade
 * JWT security without the complexity of full OAuth 2.0 implementations.
 *
 * @package   JM_JWTAuthPro
 * @author    Juan Manuel Garrido
 * @copyright 2025 Juan Manuel Garrido
 * @license   GPL-2.0-or-later
 * @link      https://github.com/juanma-wp/jwt-auth-pro-wp-rest-api
 * @since     1.0.0
 *
 * @wordpress-plugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-jmjap-prefixed-toolkit.php';
if ( ! JMJAP_Prefixed_Toolkit::load( __DIR__ ) ) {
	add_action( 'admin_notices', array( 'JMJAP_Prefixed_Toolkit', 'notice' ) );
	return;
}

define( 'JMJAP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'JMJAP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'JMJAP_VERSION', '1.6.0' );

// Debug: Add a constant to check if plugin is loaded.
if ( ! defined( 'JMJAP_LOADED' ) ) {
	define( 'JMJAP_LOADED', true );
}

/**
 * Main plugin class for JWT Auth Pro.
 *
 * @package JM_JWTAuthPro
 */
class JuanMa_JWT_Auth_Pro_Plugin {




	/**
	 * Auth JWT instance.
	 *
	 * @var JuanMa_JWT_Auth_Pro
	 */
	private $auth_jwt;

	/**
	 * OpenAPI Spec instance.
	 *
	 * @var JuanMa_JWT_Auth_Pro_OpenAPI_Spec
	 */
	private $openapi_spec;

	/**
	 * Passkey ceremonies.
	 *
	 * @var JuanMa_JWT_Passkeys|null
	 */
	private $passkeys = null;

	/**
	 * Email one-time-code sign-in.
	 *
	 * @var JuanMa_JWT_Email_Otp|null
	 */
	private $email_otp = null;


	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
		register_activation_hook( __FILE__, array( $this, 'activate' ) );
		register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );
	}

	/**
	 * Initialize the plugin.
	 */
	public function init(): void {
		$this->load_dependencies();
		$this->setup_constants();
		if ( class_exists( 'JuanMa_JWT_Passkey_Schema' ) && JuanMa_JWT_Passkey_Schema::needs_install() ) {
			$this->create_refresh_tokens_table();
			JuanMa_JWT_Passkey_Schema::install();
		}
		if ( class_exists( 'JuanMa_JWT_Email_Otp_Schema' ) && JuanMa_JWT_Email_Otp_Schema::needs_install() ) {
			JuanMa_JWT_Email_Otp_Schema::install();
		}
		$this->init_components();
		$this->init_hooks();
	}

	/**
	 * Load plugin dependencies.
	 */
	private function load_dependencies(): void {
		// Load non-class files that contain helper functions.
		require_once JMJAP_PLUGIN_DIR . 'includes/helpers.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-auth-pro-admin-settings.php';

		// The JuanMa_JWT_Auth_Pro_Admin_Settings class is namespaced but uses WordPress naming convention.
		// It will be autoloaded via Composer classmap when needed (JM_JWTAuthPro\JuanMa_JWT_Auth_Pro_Admin_Settings).

		// Legacy files without namespaces still need require_once.
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-cookie-config.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-transport-health.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-auth-jwt.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-session-policy.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-sessions.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-openapi-spec.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-passkey-codec.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-passkey-config.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-passkey-repository.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-passkey-rate-limit.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-passkey-ceremony.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-passkeys.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-email-otp-config.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-email-otp-store.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-email-otp-rate-limit.php';
		require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-email-otp.php';
	}

	/**
	 * Setup plugin constants.
	 *
	 * JMJAP_SECRET, JMJAP_ACCESS_TTL, and JMJAP_REFRESH_TTL are honored when a
	 * site defines them in wp-config.php. This method does not define the TTL
	 * constants, so the admin settings apply unless wp-config set them.
	 */
	private function setup_constants(): void {
		// Secret and TTLs are resolved at use time. Defining the TTL constants
		// here would hide the saved admin values for the rest of the request.
	}

	/**
	 * Initialize plugin components.
	 */
	private function init_components(): void {
		// Initialize admin settings.
		if ( is_admin() ) {
			// Check if the base class exists before trying to instantiate.
			if ( class_exists( 'JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Admin\BaseAdminSettings' ) ) {
				new JM_JWTAuthPro\JuanMa_JWT_Auth_Pro_Admin_Settings();
			} else {
				// Log error or show admin notice about missing dependency.
				add_action(
					'admin_notices',
					function () {
						?>
					<div class="notice notice-error">
						<p><?php esc_html_e( 'JWT Auth Pro: Required dependency "wp-rest-auth-toolkit" is not loaded. Please check your installation.', 'juanma-jwt-auth-pro' ); ?></p>
					</div>
						<?php
					}
				);
			}
		}

		$this->auth_jwt     = new JuanMa_JWT_Auth_Pro();
		$this->openapi_spec = new JuanMa_JWT_Auth_Pro_OpenAPI_Spec();
		if ( class_exists( 'JuanMa_JWT_Passkeys' ) ) {
			$this->passkeys = new JuanMa_JWT_Passkeys(
				$this->auth_jwt,
				new JuanMa_JWT_Passkey_Credential_Store(),
				new JuanMa_JWT_Passkey_Challenge_Store()
			);
			$this->passkeys->register_hooks();
		}
		if ( class_exists( 'JuanMa_JWT_Email_Otp' ) ) {
			$this->email_otp = new JuanMa_JWT_Email_Otp( $this->auth_jwt );
		}
	}

	/**
	 * Initialize WordPress hooks.
	 */
	private function init_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_filter( 'rest_authentication_errors', array( $this, 'maybe_auth_bearer' ), 20 );
		JuanMa_JWT_Sessions::register( $this->auth_jwt );

		// Check if JWT secret is configured and show admin notice if not.
		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'check_jwt_secret' ) );
		}

		// Initialize CORS support from the toolkit, and HTTPS cookie warnings.
		$this->init_cors();
		if ( class_exists( 'JuanMa_JWT_Auth_Pro_Cookie_Config' ) ) {
			JuanMa_JWT_Auth_Pro_Cookie_Config::register_hooks();
		}
		if ( class_exists( 'JuanMa_JWT_Auth_Pro_Transport_Health' ) ) {
			JuanMa_JWT_Auth_Pro_Transport_Health::register();
		}
	}

	/**
	 * Initialize CORS support using Cors from auth-toolkit.
	 *
	 * The toolkit is the REST CORS authority: it removes core's
	 * rest_send_cors_headers callback and sends credentialed headers only
	 * for an allowlisted origin. An empty list denies cross-origin
	 * requests. A bare "*" is ignored. A "*" matches one DNS label, and
	 * the scheme and port must match exactly.
	 */
	private function init_cors(): void {
		// Get CORS settings directly from database (lazy loading).
		// Avoid loading admin settings class during initialization.
		$general_settings = get_option( 'jwt_auth_pro_general_settings', array() );
		$allowed_origins  = '';
		if ( is_array( $general_settings ) ) {
			$allowed_origins = $general_settings['cors_allowed_origins'] ?? '';
		}

		// Enable CORS using the toolkit's Cors class.
		if ( class_exists( '\JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors' ) ) {
			\JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::enableForWordPress( $allowed_origins );
		}
	}

	/**
	 * Register REST API routes.
	 */
	public function register_rest_routes(): void {
		$this->auth_jwt->register_routes();
		if ( $this->passkeys instanceof JuanMa_JWT_Passkeys ) {
			$this->passkeys->register_routes();
		}
		if ( $this->email_otp instanceof JuanMa_JWT_Email_Otp ) {
			$this->email_otp->register_routes();
		}
		$this->openapi_spec->register_routes();
	}

	/**
	 * Authenticate a Bearer token only when it belongs to this plugin.
	 *
	 * A token issued by another plugin, or any other unrecognized Bearer
	 * value, is left for the next authentication filter.
	 *
	 * @param mixed $result The current authentication result.
	 * @return mixed Authentication result.
	 */
	public function maybe_auth_bearer( $result ) {
		$token = \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\BearerToken::extract( $this->get_auth_header() );
		$auth  = $this->auth_jwt;

		return \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\BearerToken::apply(
			$result,
			$token,
			static function ( $candidate ) use ( $auth ) {
				return $auth->is_plugin_access_token( $candidate );
			},
			static function ( $candidate ) use ( $auth ) {
				$authenticated = $auth->authenticate_bearer( $candidate );
				if ( is_wp_error( $authenticated ) ) {
					return $authenticated;
				}
				return true;
			}
		);
	}

	/**
	 * Get the authorization header.
	 *
	 * @return string Authorization header value.
	 */
	private function get_auth_header(): string {
		$auth_header = '';

		if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$auth_header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) );
		} elseif ( isset( $_SERVER['Authorization'] ) ) {
			$auth_header = sanitize_text_field( wp_unslash( $_SERVER['Authorization'] ) );
		} elseif ( function_exists( 'apache_request_headers' ) ) {
			$headers     = apache_request_headers();
			$auth_header = $headers['Authorization'] ?? '';
		}

		return $auth_header;
	}

	/**
	 * Activate the plugin.
	 */
	public function activate(): void {
		$this->create_refresh_tokens_table();
		if ( ! class_exists( 'JuanMa_JWT_Passkey_Schema' ) ) {
			require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-passkey-repository.php';
		}
		if ( class_exists( 'JuanMa_JWT_Passkey_Schema' ) ) {
			JuanMa_JWT_Passkey_Schema::install();
		}
		if ( ! class_exists( 'JuanMa_JWT_Email_Otp_Schema' ) ) {
			require_once JMJAP_PLUGIN_DIR . 'includes/class-jwt-email-otp-store.php';
		}
		if ( class_exists( 'JuanMa_JWT_Email_Otp_Schema' ) ) {
			JuanMa_JWT_Email_Otp_Schema::install();
		}
	}

	/**
	 * Deactivate the plugin.
	 *
	 * Following WordPress standards: only clear temporary data on deactivation.
	 * User data and settings are preserved for reactivation.
	 * Complete removal happens via uninstall.php when plugin is deleted.
	 */
	public function deactivate(): void {
		// Clear any scheduled cron jobs for token cleanup.
		wp_clear_scheduled_hook( 'jwt_auth_pro_clean_expired_tokens' );

		// Clear any transients that might have been set.
		delete_transient( 'jwt_auth_pro_version' );

		// Flush rewrite rules to remove any custom endpoints.
		flush_rewrite_rules();
	}

	/**
	 * Create the refresh tokens table.
	 */
	private function create_refresh_tokens_table(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . 'jwt_refresh_tokens';

		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            token_hash varchar(255) NOT NULL,
            expires_at bigint(20) NOT NULL,
            revoked_at bigint(20) DEFAULT NULL,
            issued_at bigint(20) NOT NULL,
            user_agent varchar(500) DEFAULT NULL,
            ip_address varchar(45) DEFAULT NULL,
            created_at bigint(20) DEFAULT NULL,
            is_revoked tinyint(1) DEFAULT 0,
            token_type varchar(50) DEFAULT 'jwt',
            auth_method varchar(20) DEFAULT NULL,
            passkey_id bigint(20) unsigned DEFAULT NULL,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY token_hash (token_hash),
            KEY expires_at (expires_at),
            KEY token_type (token_type)
        ) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Back-compat public wrapper expected by tests.
	 */
	public function create_jwt_tables(): void {
		$this->create_refresh_tokens_table();
	}

	/**
	 * Check if JWT secret is configured.
	 * Shows admin notice if not configured.
	 */
	public function check_jwt_secret(): void {
		// Check if secret is defined in constant.
		if ( defined( 'JMJAP_SECRET' ) && JMJAP_SECRET !== '' ) {
			return;
		}

		// Check if secret is in admin settings (lazy check without loading admin class).
		$jwt_settings = get_option( 'jwt_auth_pro_settings', array() );
		if ( ! empty( $jwt_settings['secret_key'] ) ) {
			return;
		}

		// No secret found - show admin notice.
		add_action( 'admin_notices', array( $this, 'missing_config_notice' ) );
	}

	/**
	 * Display missing configuration notice.
	 */
	public function missing_config_notice(): void {
		$settings_url = admin_url( 'options-general.php?page=juanma-jwt-auth-pro' );
		echo '<div class="notice notice-error"><p>';
		echo '<strong>JuanMa JWT Auth Pro:</strong> JWT Secret Key is required for the plugin to work. ';
		echo '<a href="' . esc_url( $settings_url ) . '">Configure it in the plugin settings</a> ';
		echo 'or define <code>JMJAP_SECRET</code> in your wp-config.php file.';
		echo '</p></div>';
	}
}

if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'JuanMa JWT Auth Pro requires PHP 8.2 or newer.', 'juanma-jwt-auth-pro' );
			echo '</p></div>';
		}
	);
	return;
}

new JuanMa_JWT_Auth_Pro_Plugin();
