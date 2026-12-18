<?php
/**
 * Minimal WordPress stand-ins for the unit suite.
 *
 * The unit job and `composer test-local` run without WordPress. These stubs
 * cover the functions and classes the plugin and tests touch. Integration
 * tests load real WordPress and do not include this file.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error.
	 */
	class WP_Error {
		/**
		 * Error code.
		 *
		 * @var string
		 */
		private $code;

		/**
		 * Error message.
		 *
		 * @var string
		 */
		private $message;

		/**
		 * Error data.
		 *
		 * @var mixed
		 */
		private $data;

		/**
		 * @param string $code    Error code.
		 * @param string $message Error message.
		 * @param mixed  $data    Error data.
		 */
		public function __construct( $code = '', $message = '', $data = array() ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = $data;
		}

		/**
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * @return string
		 */
		public function get_error_message() {
			return $this->message;
		}

		/**
		 * @return mixed
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/**
	 * Minimal WP_REST_Response.
	 */
	class WP_REST_Response {
		/**
		 * Response data.
		 *
		 * @var mixed
		 */
		private $data;

		/**
		 * HTTP status.
		 *
		 * @var int
		 */
		private $status;

		/**
		 * @param mixed $data   Response data.
		 * @param int   $status HTTP status.
		 */
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = (int) $status;
		}

		/**
		 * @return mixed
		 */
		public function get_data() {
			return $this->data;
		}

		/**
		 * @return int
		 */
		public function get_status() {
			return $this->status;
		}
	}
}

if ( ! class_exists( 'wpdb' ) ) {
	/**
	 * In-memory stand-in for $wpdb. Unit tests never talk to MySQL.
	 */
	class wpdb {
		/**
		 * Table prefix.
		 *
		 * @var string
		 */
		public $prefix = 'wp_';

		/**
		 * Last error string.
		 *
		 * @var string
		 */
		public $last_error = '';

		/**
		 * Placeholder so tests can assign $wpdb->query without a dynamic property.
		 *
		 * @var mixed
		 */
		public $query_log = null;

		/**
		 * @return string
		 */
		public function get_charset_collate() {
			return 'utf8mb4_unicode_ci';
		}

		/**
		 * @param string $sql SQL with placeholders.
		 * @return string
		 */
		public function prepare( $sql ) {
			return (string) $sql;
		}

		/**
		 * @param string $sql    SQL.
		 * @param string $output Output format.
		 * @return array<int, mixed>
		 */
		public function get_results( $sql, $output = OBJECT ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
			return array();
		}

		/**
		 * @param string $sql    SQL.
		 * @param string $output Output format.
		 * @return null
		 */
		public function get_row( $sql, $output = OBJECT ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
			return null;
		}

		/**
		 * @param string $sql SQL.
		 * @return null
		 */
		public function get_var( $sql ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
			return null;
		}

		/**
		 * @param string               $table Table name.
		 * @param array<string, mixed> $data  Row data.
		 * @return int
		 */
		public function insert( $table, $data ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
			return 1;
		}

		/**
		 * @param string               $table Table name.
		 * @param array<string, mixed> $data  Row data.
		 * @param array<string, mixed> $where Where clause.
		 * @return int
		 */
		public function update( $table, $data, $where ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
			return 1;
		}

		/**
		 * @param string               $table Table name.
		 * @param array<string, mixed> $where Where clause.
		 * @return int
		 */
		public function delete( $table, $where ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
			return 1;
		}

		/**
		 * @param string $sql SQL.
		 * @return int
		 */
		public function query( $sql ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
			return 0;
		}
	}
}

if ( ! isset( $GLOBALS['wpdb'] ) || ! is_object( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new wpdb();
}

if ( ! isset( $GLOBALS['jmjap_test_filters'] ) ) {
	$GLOBALS['jmjap_test_filters'] = array();
}

if ( ! isset( $GLOBALS['jmjap_test_options'] ) ) {
	$GLOBALS['jmjap_test_options'] = array();
}

if ( ! function_exists( 'jmjap_test_add_hook' ) ) {
	/**
	 * @param string   $tag           Hook name.
	 * @param callable $callback      Callback.
	 * @param int      $priority      Priority.
	 * @param int      $accepted_args Accepted args. Unused; callbacks receive every arg.
	 * @return true
	 */
	function jmjap_test_add_hook( $tag, $callback, $priority = 10, $accepted_args = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		$GLOBALS['jmjap_test_filters'][ $tag ][ (int) $priority ][] = $callback;
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * @param string   $tag           Hook name.
	 * @param callable $callback      Callback.
	 * @param int      $priority      Priority.
	 * @param int      $accepted_args Accepted args.
	 * @return true
	 */
	function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		return jmjap_test_add_hook( $tag, $callback, $priority, $accepted_args );
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * @param string   $tag           Hook name.
	 * @param callable $callback      Callback.
	 * @param int      $priority      Priority.
	 * @param int      $accepted_args Accepted args.
	 * @return true
	 */
	function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		return jmjap_test_add_hook( $tag, $callback, $priority, $accepted_args );
	}
}

if ( ! function_exists( 'remove_all_filters' ) ) {
	/**
	 * @param string   $tag      Hook name.
	 * @param int|bool $priority Priority, or false for every priority.
	 * @return true
	 */
	function remove_all_filters( $tag, $priority = false ) {
		if ( false === $priority ) {
			unset( $GLOBALS['jmjap_test_filters'][ $tag ] );
		} else {
			unset( $GLOBALS['jmjap_test_filters'][ $tag ][ (int) $priority ] );
		}
		return true;
	}
}

if ( ! function_exists( 'has_filter' ) ) {
	/**
	 * @param string $tag      Hook name.
	 * @param mixed  $callback Callback, or false for any callback.
	 * @return int|bool Priority, or false when the hook is missing.
	 */
	function has_filter( $tag, $callback = false ) {
		if ( empty( $GLOBALS['jmjap_test_filters'][ $tag ] ) ) {
			return false;
		}
		if ( false === $callback ) {
			return true;
		}
		foreach ( $GLOBALS['jmjap_test_filters'][ $tag ] as $priority => $callbacks ) {
			foreach ( $callbacks as $registered ) {
				if ( $registered === $callback ) {
					return (int) $priority;
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'has_action' ) ) {
	/**
	 * @param string $tag      Hook name.
	 * @param mixed  $callback Callback, or false for any callback.
	 * @return int|bool
	 */
	function has_action( $tag, $callback = false ) {
		return has_filter( $tag, $callback );
	}
}

if ( ! function_exists( 'is_ssl' ) ) {
	/**
	 * WordPress is_ssl() does not read X-Forwarded-Proto.
	 *
	 * @return bool
	 */
	function is_ssl() {
		if ( isset( $_SERVER['HTTPS'] ) ) {
			$https = strtolower( (string) $_SERVER['HTTPS'] );
			if ( 'on' === $https || '1' === $https ) {
				return true;
			}
		} elseif ( isset( $_SERVER['SERVER_PORT'] ) && '443' === (string) $_SERVER['SERVER_PORT'] ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wp_get_environment_type' ) ) {
	/**
	 * WordPress 5.5+ environment type. Unset values default to production.
	 *
	 * @return string
	 */
	function wp_get_environment_type() {
		$current = '';
		if ( function_exists( 'getenv' ) ) {
			$from_env = getenv( 'WP_ENVIRONMENT_TYPE' );
			if ( is_string( $from_env ) && '' !== $from_env ) {
				$current = $from_env;
			}
		}
		if ( defined( 'WP_ENVIRONMENT_TYPE' ) && WP_ENVIRONMENT_TYPE ) {
			$current = WP_ENVIRONMENT_TYPE;
		}
		$allowed = array( 'local', 'development', 'staging', 'production' );
		if ( ! in_array( $current, $allowed, true ) ) {
			$current = 'production';
		}
		return $current;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * @param string $tag   Hook name.
	 * @param mixed  $value Value to filter.
	 * @return mixed
	 */
	function apply_filters( $tag, $value ) {
		$args = func_get_args();
		array_shift( $args );

		if ( empty( $GLOBALS['jmjap_test_filters'][ $tag ] ) ) {
			return $value;
		}

		ksort( $GLOBALS['jmjap_test_filters'][ $tag ] );
		foreach ( $GLOBALS['jmjap_test_filters'][ $tag ] as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$value   = call_user_func_array( $callback, $args );
				$args[0] = $value;
			}
		}

		return $value;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	/**
	 * @param string $tag Hook name.
	 * @return void
	 */
	function do_action( $tag ) {
		$args = func_get_args();
		array_unshift( $args, null );
		call_user_func_array( 'apply_filters', $args );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * @param mixed $data    Data to encode.
	 * @param int   $options Encode options.
	 * @param int   $depth   Depth.
	 * @return string|false
	 */
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * @param mixed $value Value to unslash.
	 * @return mixed
	 */
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * @param mixed $value Value to sanitize.
	 * @return mixed
	 */
	function sanitize_text_field( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		return trim( wp_strip_all_tags( $value ) );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	/**
	 * @param string $value HTML string.
	 * @return string
	 */
	function wp_strip_all_tags( $value ) {
		return trim( strip_tags( (string) $value ) );
	}
}

if ( ! function_exists( 'add_settings_error' ) ) {
	/**
	 * @param string $setting Setting slug.
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param string $type    Error type.
	 * @return void
	 */
	function add_settings_error( $setting, $code, $message, $type = 'error' ) {
		if ( ! isset( $GLOBALS['jmjap_test_settings_errors'] ) ) {
			$GLOBALS['jmjap_test_settings_errors'] = array();
		}
		$GLOBALS['jmjap_test_settings_errors'][] = array(
			'setting' => $setting,
			'code'    => $code,
			'message' => $message,
			'type'    => $type,
		);
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * @param string $option  Option name.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	function get_option( $option, $default = false ) {
		return array_key_exists( $option, $GLOBALS['jmjap_test_options'] ) ? $GLOBALS['jmjap_test_options'][ $option ] : $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	/**
	 * @param string $option Option name.
	 * @param mixed  $value  Option value.
	 * @return bool
	 */
	function update_option( $option, $value ) {
		$old   = get_option( $option );
		$value = apply_filters( "pre_update_option_{$option}", $value, $option, $old );
		$value = apply_filters( 'pre_update_option', $value, $option, $old );
		$GLOBALS['jmjap_test_options'][ $option ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	/**
	 * @param string $option Option name.
	 * @return bool
	 */
	function delete_option( $option ) {
		unset( $GLOBALS['jmjap_test_options'][ $option ] );
		return true;
	}
}

if ( ! function_exists( 'get_user_meta' ) ) {
	/**
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 * @param bool   $single  Return a single value.
	 * @return mixed
	 */
	function get_user_meta( $user_id, $key = '', $single = false ) {
		$value = $GLOBALS['jmjap_test_user_meta'][ (int) $user_id ][ $key ] ?? null;
		if ( null === $value ) {
			return $single ? '' : array();
		}
		return $single ? $value : array( $value );
	}
}

if ( ! function_exists( 'update_user_meta' ) ) {
	/**
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Meta value.
	 * @return bool
	 */
	function update_user_meta( $user_id, $key, $value ) {
		$GLOBALS['jmjap_test_user_meta'][ (int) $user_id ][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	/**
	 * @param string $transient Transient name.
	 * @return bool
	 */
	function delete_transient( $transient ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return true;
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * @param mixed $thing Value to test.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'is_admin' ) ) {
	/**
	 * @return bool
	 */
	function is_admin() {
		return false;
	}
}

if ( ! function_exists( 'plugin_dir_path' ) ) {
	/**
	 * @param string $file File path.
	 * @return string
	 */
	function plugin_dir_path( $file ) {
		return rtrim( dirname( $file ), '/\\' ) . '/';
	}
}

if ( ! function_exists( 'plugin_dir_url' ) ) {
	/**
	 * @param string $file File path.
	 * @return string
	 */
	function plugin_dir_url( $file ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return 'http://example.com/wp-content/plugins/juanma-jwt-auth-pro/';
	}
}

if ( ! function_exists( 'register_activation_hook' ) ) {
	/**
	 * @param string   $file     Plugin file.
	 * @param callable $callback Callback.
	 * @return void
	 */
	function register_activation_hook( $file, $callback ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	}
}

if ( ! function_exists( 'register_deactivation_hook' ) ) {
	/**
	 * @param string   $file     Plugin file.
	 * @param callable $callback Callback.
	 * @return void
	 */
	function register_deactivation_hook( $file, $callback ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	/**
	 * @param string               $namespace Namespace.
	 * @param string               $route     Route.
	 * @param array<string, mixed> $args      Route args.
	 * @return bool
	 */
	function register_rest_route( $namespace, $route, $args = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		return true;
	}
}

if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	/**
	 * @param string $hook Hook name.
	 * @return int
	 */
	function wp_clear_scheduled_hook( $hook ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return 0;
	}
}

if ( ! function_exists( 'flush_rewrite_rules' ) ) {
	/**
	 * @param bool $hard Hard flush.
	 * @return void
	 */
	function flush_rewrite_rules( $hard = true ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
	}
}

if ( ! function_exists( 'dbDelta' ) ) {
	/**
	 * @param string $queries SQL.
	 * @return array<string, string>
	 */
	function dbDelta( $queries ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return array();
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * @param string $text   Text.
	 * @param string $domain Domain.
	 * @return string
	 */
	function __( $text, $domain = 'default' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		return (string) $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	/**
	 * @param string $text   Text.
	 * @param string $domain Domain.
	 * @return string
	 */
	function esc_html__( $text, $domain = 'default' ) {
		return __( $text, $domain );
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	/**
	 * @param string $text   Text.
	 * @param string $domain Domain.
	 * @return void
	 */
	function esc_html_e( $text, $domain = 'default' ) {
		echo esc_html__( $text, $domain ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * @param string $text Text.
	 * @return string
	 */
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * @param string $text Text.
	 * @return string
	 */
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	/**
	 * @param string $url URL.
	 * @return string
	 */
	function esc_url( $url ) {
		return (string) $url;
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	/**
	 * @param string $path Path.
	 * @return string
	 */
	function admin_url( $path = '' ) {
		return 'http://example.com/wp-admin/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * @param mixed $value Value.
	 * @return int
	 */
	function absint( $value ) {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	/**
	 * @param string $email Email.
	 * @return string
	 */
	function sanitize_email( $email ) {
		$email = trim( (string) $email );
		$valid = filter_var( $email, FILTER_VALIDATE_EMAIL );
		return is_string( $valid ) ? $valid : '';
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	/**
	 * @param string $value Text.
	 * @return string
	 */
	function sanitize_textarea_field( $value ) {
		return trim( (string) $value );
	}
}

if ( ! function_exists( 'get_user_by' ) ) {
	/**
	 * Users from jmjap_test_users when a test sets that list.
	 * Otherwise an id lookup returns a bare user, which bearer tests rely on.
	 *
	 * @param string $field Field.
	 * @param mixed  $value Value.
	 * @return object|false
	 */
	function get_user_by( $field, $value ) {
		if ( isset( $GLOBALS['jmjap_test_users'] ) && is_array( $GLOBALS['jmjap_test_users'] ) ) {
			foreach ( $GLOBALS['jmjap_test_users'] as $user ) {
				if ( ! is_object( $user ) ) {
					continue;
				}
				if ( 'id' === $field && (int) $user->ID === (int) $value ) {
					return $user;
				}
				if ( 'login' === $field && isset( $user->user_login ) && (string) $user->user_login === (string) $value ) {
					return $user;
				}
				if ( 'email' === $field && isset( $user->user_email ) && (string) $user->user_email === (string) $value ) {
					return $user;
				}
			}
			return false;
		}

		if ( 'id' === $field ) {
			$user     = new stdClass();
			$user->ID = (int) $value;
			return $user;
		}

		return false;
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	/**
	 * @return int
	 */
	function get_current_user_id() {
		return isset( $GLOBALS['jmjap_test_current_user_id'] ) ? (int) $GLOBALS['jmjap_test_current_user_id'] : 0;
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	/**
	 * @return bool
	 */
	function is_user_logged_in() {
		return get_current_user_id() > 0;
	}
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
	/**
	 * @return object
	 */
	function wp_get_current_user() {
		$user = get_user_by( 'id', get_current_user_id() );
		return is_object( $user ) ? $user : (object) array( 'ID' => 0 );
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * @param mixed $value Value.
	 * @return int
	 */
	function absint( $value ) {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * @param string $key Key.
	 * @return string
	 */
	function sanitize_key( $key ) {
		$key = strtolower( (string) $key );
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}

if ( ! function_exists( 'user_can' ) ) {
	/**
	 * @param int    $user_id    User ID.
	 * @param string $capability Capability.
	 * @return bool
	 */
	function user_can( $user_id, $capability ) {
		$caps = isset( $GLOBALS['jmjap_user_caps'][ (int) $user_id ] ) ? $GLOBALS['jmjap_user_caps'][ (int) $user_id ] : array();
		return in_array( $capability, $caps, true );
	}
}

if ( ! function_exists( 'wp_set_auth_cookie' ) ) {
	/**
	 * Record WordPress auth-cookie writes. Passkey login must not call this.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $remember Remember.
	 * @param mixed $secure Secure.
	 * @return void
	 */
	function wp_set_auth_cookie( $user_id, $remember = false, $secure = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( ! isset( $GLOBALS['jmjap_auth_cookie_calls'] ) ) {
			$GLOBALS['jmjap_auth_cookie_calls'] = 0;
		}
		++$GLOBALS['jmjap_auth_cookie_calls'];
	}
}
if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * Minimal REST request for unit tests.
	 */
	class WP_REST_Request {
		/**
		 * Parameters.
		 *
		 * @var array<string, mixed>
		 */
		private $params;

		/**
		 * @param array<string, mixed> $params Parameters.
		 */
		public function __construct( $params = array() ) {
			$this->params = is_array( $params ) ? $params : array();
		}

		/**
		 * @param string $key Parameter.
		 * @return mixed
		 */
		public function get_param( $key ) {
			return $this->params[ $key ] ?? null;
		}

		/**
		 * @return array<string, mixed>
		 */
		public function get_params() {
			return $this->params;
		}

		/**
		 * @return array<string, mixed>
		 */
		public function get_json_params() {
			return $this->params;
		}
	}
}

if ( ! function_exists( 'is_email' ) ) {
	/**
	 * @param string $email Email.
	 * @return string|false
	 */
	function is_email( $email ) {
		$valid = sanitize_email( (string) $email );
		return '' === $valid ? false : $valid;
	}
}

if ( ! function_exists( 'wp_mail' ) ) {
	/**
	 * Record outgoing mail. $GLOBALS['jmjap_mail_result'] overrides the return value.
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $message Body.
	 * @return bool
	 */
	function wp_mail( $to, $subject, $message ) {
		if ( ! isset( $GLOBALS['jmjap_mail'] ) || ! is_array( $GLOBALS['jmjap_mail'] ) ) {
			$GLOBALS['jmjap_mail'] = array();
		}
		$GLOBALS['jmjap_mail'][] = array(
			'to'      => (string) $to,
			'subject' => (string) $subject,
			'message' => (string) $message,
		);
		if ( array_key_exists( 'jmjap_mail_result', $GLOBALS ) ) {
			return (bool) $GLOBALS['jmjap_mail_result'];
		}
		return true;
	}
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	/**
	 * @param string $show Field.
	 * @return string
	 */
	function get_bloginfo( $show = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return isset( $GLOBALS['jmjap_test_blogname'] ) ? (string) $GLOBALS['jmjap_test_blogname'] : 'Example';
	}
}

if ( ! function_exists( 'checked' ) ) {
	/**
	 * @param mixed $checked Value.
	 * @param mixed $current Current.
	 * @param bool  $echo    Whether to echo.
	 * @return string
	 */
	function checked( $checked, $current = true, $echo = true ) {
		$result = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
		if ( $echo ) {
			echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		return $result;
	}
}

if ( ! function_exists( 'selected' ) ) {
	/**
	 * @param mixed $selected Value.
	 * @param mixed $current  Current.
	 * @param bool  $echo     Whether to echo.
	 * @return string
	 */
	function selected( $selected, $current = true, $echo = true ) {
		$result = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
		if ( $echo ) {
			echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		return $result;
	}
}

