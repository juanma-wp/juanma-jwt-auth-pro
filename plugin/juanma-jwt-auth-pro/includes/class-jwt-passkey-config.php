<?php
/**
 * Passkey relying-party settings.
 *
 * RP ID defaults to the hostname of the site home URL. Allowed origins default
 * to the home and site URL origins. A saved value, then a wp-config constant,
 * can replace either. WebAuthn still requires a secure context: HTTPS, or
 * http://localhost.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve whether passkeys are on, and which RP ID and origins to enforce.
 */
class JuanMa_JWT_Passkey_Config {

	const USER_HANDLE_META = 'jmjap_passkey_user_handle';
	const DEFAULT_TTL      = 120;
	const MIN_TTL          = 30;
	const MAX_TTL          = 600;
	const MAX_PASSKEYS     = 10;

	/**
	 * Error when ceremonies must not run, or null when the site is ready.
	 *
	 * @return WP_Error|null
	 */
	public static function configuration_error() {
		if ( ! self::enabled() ) {
			return wp_auth_jwt_error_response(
				'passkeys_disabled',
				'Passkeys are disabled',
				403
			);
		}

		if ( '' === self::rp_id() ) {
			return wp_auth_jwt_error_response(
				'passkey_not_configured',
				'Passkey relying party ID is not configured',
				500
			);
		}

		if ( empty( self::raw_origins() ) ) {
			return wp_auth_jwt_error_response(
				'passkey_not_configured',
				'No passkey origins are configured',
				500
			);
		}

		if ( empty( self::origins() ) ) {
			return wp_auth_jwt_error_response(
				'passkey_insecure_origin',
				'Passkeys require HTTPS, or http://localhost',
				400
			);
		}

		return null;
	}

	/**
	 * Whether passkey ceremonies are enabled.
	 *
	 * JMJAP_PASSKEYS in wp-config.php wins over the admin checkbox.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		$constant = self::constant_bool( 'JMJAP_PASSKEYS' );
		if ( null !== $constant ) {
			$enabled = $constant;
		} else {
			$settings = self::settings();
			$enabled  = ! empty( $settings['passkeys_enabled'] );
		}

		return (bool) apply_filters( 'juanma_jwt_auth_pro_passkeys_enabled', $enabled );
	}

	/**
	 * Relying party ID, or an empty string when none is valid.
	 *
	 * @return string
	 */
	public static function rp_id(): string {
		$configured = '';
		if ( defined( 'JMJAP_PASSKEY_RP_ID' ) && is_string( JMJAP_PASSKEY_RP_ID ) ) {
			$configured = strtolower( trim( JMJAP_PASSKEY_RP_ID ) );
		}

		if ( '' === $configured ) {
			$settings   = self::settings();
			$configured = isset( $settings['passkey_rp_id'] ) ? strtolower( trim( (string) $settings['passkey_rp_id'] ) ) : '';
		}

		if ( '' === $configured || ! self::is_valid_rp_id( $configured ) ) {
			$configured = self::default_rp_id();
		}

		$filtered = apply_filters( 'juanma_jwt_auth_pro_passkey_rp_id', $configured );
		if ( ! is_string( $filtered ) ) {
			return '';
		}

		$filtered = strtolower( trim( $filtered ) );
		if ( ! self::is_valid_rp_id( $filtered ) ) {
			return '';
		}

		return $filtered;
	}

	/**
	 * Human-readable relying party name.
	 *
	 * @return string
	 */
	public static function rp_name(): string {
		$settings = self::settings();
		$name     = isset( $settings['passkey_rp_name'] ) ? sanitize_text_field( (string) $settings['passkey_rp_name'] ) : '';
		if ( '' === $name && function_exists( 'get_bloginfo' ) ) {
			$name = sanitize_text_field( (string) get_bloginfo( 'name' ) );
		}
		if ( '' === $name ) {
			$name = 'WordPress';
		}

		$filtered = apply_filters( 'juanma_jwt_auth_pro_passkey_rp_name', $name );
		if ( ! is_string( $filtered ) || '' === sanitize_text_field( $filtered ) ) {
			$filtered = 'WordPress';
		}

		$filtered = sanitize_text_field( $filtered );
		if ( strlen( $filtered ) > 128 ) {
			$filtered = substr( $filtered, 0, 128 );
		}

		return $filtered;
	}

	/**
	 * Origins that may complete a ceremony.
	 *
	 * Each value is scheme://host[:port], lowercase, without a path. Default
	 * ports are omitted. The host must be the RP ID or a subdomain of it, and
	 * the origin must be a secure context.
	 *
	 * @return string[]
	 */
	public static function origins(): array {
		$allowed = array();
		foreach ( self::raw_origins() as $origin ) {
			if ( self::origin_matches_rp( $origin, self::rp_id() ) && self::is_secure_origin( $origin ) ) {
				$allowed[] = $origin;
			}
		}

		return array_values( array_unique( $allowed ) );
	}

	/**
	 * Challenge lifetime in seconds.
	 *
	 * @return int
	 */
	public static function challenge_ttl(): int {
		$ttl = (int) apply_filters( 'juanma_jwt_auth_pro_passkey_challenge_ttl', self::DEFAULT_TTL );
		if ( $ttl < self::MIN_TTL ) {
			return self::MIN_TTL;
		}
		if ( $ttl > self::MAX_TTL ) {
			return self::MAX_TTL;
		}
		return $ttl;
	}

	/**
	 * How many passkey attempts one client may make in the current window.
	 *
	 * @return int
	 */
	public static function rate_limit(): int {
		$limit = (int) apply_filters( 'juanma_jwt_auth_pro_passkey_rate_limit', 20 );
		if ( $limit < 1 ) {
			return 1;
		}
		if ( $limit > 200 ) {
			return 200;
		}
		return $limit;
	}

	/**
	 * Rate-limit window in seconds.
	 *
	 * @return int
	 */
	public static function rate_window(): int {
		$window = (int) apply_filters( 'juanma_jwt_auth_pro_passkey_rate_window', 300 );
		if ( $window < 30 ) {
			return 30;
		}
		if ( $window > 3600 ) {
			return 3600;
		}
		return $window;
	}

	/**
	 * Maximum credentials stored for one user.
	 *
	 * @return int
	 */
	public static function credential_limit(): int {
		$limit = (int) apply_filters( 'juanma_jwt_auth_pro_passkey_limit', self::MAX_PASSKEYS );
		if ( $limit < 1 ) {
			return 1;
		}
		if ( $limit > 50 ) {
			return 50;
		}
		return $limit;
	}

	/**
	 * Whether this origin string is on the allowlist and matches the RP ID.
	 *
	 * @param string $origin Origin from clientDataJSON.
	 * @return bool
	 */
	public static function origin_allowed( string $origin ): bool {
		$normalized = self::normalize_origin( $origin );
		if ( '' === $normalized ) {
			return false;
		}

		return in_array( $normalized, self::origins(), true );
	}

	/**
	 * A domain RP ID, or localhost.
	 *
	 * IP addresses are not valid RP IDs. The check requires a dot so a value
	 * such as "com" cannot suffix-match unrelated hosts.
	 *
	 * @param string $rp_id Candidate RP ID.
	 * @return bool
	 */
	public static function is_valid_rp_id( string $rp_id ): bool {
		if ( 'localhost' === $rp_id ) {
			return true;
		}
		if ( strlen( $rp_id ) > 253 ) {
			return false;
		}

		return 1 === preg_match( '/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $rp_id );
	}

	/**
	 * Whether the origin host is the RP ID or a subdomain of it.
	 *
	 * The comparison requires a dot before a suffix, so notexample.com does
	 * not match example.com.
	 *
	 * @param string $origin Origin.
	 * @param string $rp_id  RP ID.
	 * @return bool
	 */
	public static function origin_matches_rp( string $origin, string $rp_id ): bool {
		if ( '' === $rp_id || ! self::is_valid_rp_id( $rp_id ) ) {
			return false;
		}

		$host = self::origin_host( $origin );
		if ( '' === $host ) {
			return false;
		}
		if ( $host === $rp_id ) {
			return true;
		}

		$suffix = '.' . $rp_id;
		$length = strlen( $suffix );
		if ( strlen( $host ) <= $length ) {
			return false;
		}

		return substr( $host, -$length ) === $suffix;
	}

	/**
	 * HTTPS, or HTTP on localhost and the IPv4 and IPv6 loopback addresses.
	 *
	 * @param string $origin Origin.
	 * @return bool
	 */
	public static function is_secure_origin( string $origin ): bool {
		$parts = self::parse_origin( $origin );
		if ( null === $parts ) {
			return false;
		}
		if ( 'https' === $parts['scheme'] ) {
			return true;
		}

		return in_array( $parts['host'], array( 'localhost', '127.0.0.1', '::1', '[::1]' ), true );
	}

	/**
	 * Origin as scheme, host, and optional port, or an empty string.
	 *
	 * @param string $url Absolute URL or origin.
	 * @return string
	 */
	public static function normalize_origin( string $url ): string {
		$parts = self::parse_origin( $url );
		if ( null === $parts ) {
			return '';
		}

		$origin = $parts['scheme'] . '://' . $parts['display_host'];
		if ( $parts['port'] > 0 ) {
			$origin .= ':' . $parts['port'];
		}

		return $origin;
	}

	/**
	 * Split an admin textarea or constant into origin strings.
	 *
	 * @param string $text Newlines or commas.
	 * @return string[]
	 */
	public static function parse_origin_list( string $text ): array {
		$pieces = preg_split( '/[\s,]+/', $text );
		if ( ! is_array( $pieces ) ) {
			return array();
		}

		$origins = array();
		foreach ( $pieces as $piece ) {
			$origin = self::normalize_origin( (string) $piece );
			if ( '' !== $origin ) {
				$origins[] = $origin;
			}
		}

		return array_values( array_unique( $origins ) );
	}

	/**
	 * Hostname of the home URL, when it is a valid RP ID.
	 *
	 * @return string
	 */
	private static function default_rp_id(): string {
		$host = self::url_host( self::home_url_string() );
		if ( self::is_valid_rp_id( $host ) ) {
			return $host;
		}
		return '';
	}

	/**
	 * Configured origins before the secure-context and RP ID filters.
	 *
	 * @return string[]
	 */
	private static function raw_origins(): array {
		$text = '';
		if ( defined( 'JMJAP_PASSKEY_ORIGINS' ) && is_string( JMJAP_PASSKEY_ORIGINS ) && '' !== trim( JMJAP_PASSKEY_ORIGINS ) ) {
			$text = JMJAP_PASSKEY_ORIGINS;
		} else {
			$settings = self::settings();
			if ( isset( $settings['passkey_origins'] ) && is_string( $settings['passkey_origins'] ) && '' !== trim( $settings['passkey_origins'] ) ) {
				$text = $settings['passkey_origins'];
			}
		}

		if ( '' !== $text ) {
			$origins = self::parse_origin_list( $text );
		} else {
			$origins = array();
			foreach ( array( self::home_url_string(), self::site_url_string() ) as $url ) {
				$origin = self::normalize_origin( $url );
				if ( '' !== $origin ) {
					$origins[] = $origin;
				}
			}
			$origins = array_values( array_unique( $origins ) );
		}

		$filtered = apply_filters( 'juanma_jwt_auth_pro_passkey_origins', $origins );
		if ( ! is_array( $filtered ) ) {
			return array();
		}

		$clean = array();
		foreach ( $filtered as $origin ) {
			if ( ! is_string( $origin ) ) {
				continue;
			}
			$normalized = self::normalize_origin( $origin );
			if ( '' !== $normalized ) {
				$clean[] = $normalized;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Saved JWT settings.
	 *
	 * @return array<string, mixed>
	 */
	private static function settings(): array {
		$settings = get_option( 'jwt_auth_pro_settings', array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Boolean constant, or null when it is missing or not a boolean-like value.
	 *
	 * @param string $name Constant name.
	 * @return bool|null
	 */
	private static function constant_bool( string $name ) {
		if ( ! defined( $name ) ) {
			return null;
		}

		$value = constant( $name );
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) ) {
			return 1 === $value;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}

		$normalized = strtolower( trim( $value ) );
		if ( in_array( $normalized, array( '1', 'true', 'yes', 'on' ), true ) ) {
			return true;
		}
		if ( in_array( $normalized, array( '0', 'false', 'no', 'off', '' ), true ) ) {
			return false;
		}

		return null;
	}

	/**
	 * Home URL, or an empty string outside WordPress.
	 *
	 * @return string
	 */
	private static function home_url_string(): string {
		if ( function_exists( 'home_url' ) ) {
			return (string) home_url( '/' );
		}
		return '';
	}

	/**
	 * Site URL, or an empty string outside WordPress.
	 *
	 * @return string
	 */
	private static function site_url_string(): string {
		if ( function_exists( 'site_url' ) ) {
			return (string) site_url( '/' );
		}
		return '';
	}

	/**
	 * Host of a URL, lowercase, without a port.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function url_host( string $url ): string {
		$parts = self::parse_url_parts( $url );
		if ( null === $parts || '' === $parts['host'] ) {
			return '';
		}
		return $parts['host'];
	}

	/**
	 * Host from an origin, lowercase, without brackets.
	 *
	 * @param string $origin Origin.
	 * @return string
	 */
	private static function origin_host( string $origin ): string {
		$parts = self::parse_origin( $origin );
		if ( null === $parts ) {
			return '';
		}
		return $parts['host'];
	}

	/**
	 * Parsed origin, or null when the value is not an http(s) origin.
	 *
	 * @param string $url URL or origin.
	 * @return array{scheme:string,host:string,display_host:string,port:int}|null
	 */
	private static function parse_origin( string $url ) {
		$parts = self::parse_url_parts( $url );
		if ( null === $parts ) {
			return null;
		}
		if ( 'http' !== $parts['scheme'] && 'https' !== $parts['scheme'] ) {
			return null;
		}
		if ( '' === $parts['host'] ) {
			return null;
		}

		return $parts;
	}

	/**
	 * Parsed URL parts used to build an origin.
	 *
	 * @param string $url URL.
	 * @return array{scheme:string,host:string,display_host:string,port:int}|null
	 */
	private static function parse_url_parts( string $url ) {
		$url = trim( $url );
		if ( '' === $url ) {
			return null;
		}

		if ( function_exists( 'wp_parse_url' ) ) {
			$parsed = wp_parse_url( $url );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Unit tests run without WordPress.
			$parsed = parse_url( $url );
		}
		if ( ! is_array( $parsed ) || empty( $parsed['host'] ) || empty( $parsed['scheme'] ) ) {
			return null;
		}

		$scheme = strtolower( (string) $parsed['scheme'] );
		$host   = strtolower( trim( (string) $parsed['host'], '.' ) );
		$host   = trim( $host, '[]' );
		$port   = isset( $parsed['port'] ) ? (int) $parsed['port'] : 0;
		if ( ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port ) ) {
			$port = 0;
		}

		$display = $host;
		if ( false !== strpos( $host, ':' ) ) {
			$display = '[' . $host . ']';
		}

		return array(
			'scheme'       => $scheme,
			'host'         => $host,
			'display_host' => $display,
			'port'         => $port,
		);
	}
}
