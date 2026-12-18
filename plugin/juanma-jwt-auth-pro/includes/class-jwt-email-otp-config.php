<?php
/**
 * Email one-time-code settings.
 *
 * Email sign-in is off until an administrator enables it. JMJAP_EMAIL_OTP in
 * wp-config.php wins over the checkbox, and the filter runs after both.
 * JMJAP_DISABLE_PASSWORD_LOGIN is the companion switch for POST /jwt/v1/token.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve email OTP and password-login settings.
 */
class JuanMa_JWT_Email_Otp_Config {

	const DEFAULT_TTL      = 600;
	const MIN_TTL          = 60;
	const MAX_TTL          = 900;
	const DEFAULT_LENGTH   = 6;
	const DEFAULT_ATTEMPTS = 5;
	const MIN_ATTEMPTS     = 1;
	const MAX_ATTEMPTS     = 10;
	const RESEND_COOLDOWN  = 60;
	const MIN_COOLDOWN     = 10;
	const MAX_COOLDOWN     = 300;
	const DEFAULT_WINDOW   = 900;
	const MIN_WINDOW       = 30;
	const MAX_WINDOW       = 3600;

	/**
	 * Whether email OTP sign-in is enabled.
	 *
	 * JMJAP_EMAIL_OTP in wp-config.php wins over the admin checkbox.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		$constant = self::constant_bool( 'JMJAP_EMAIL_OTP' );
		if ( null !== $constant ) {
			$enabled = $constant;
		} else {
			$settings = self::settings();
			$enabled  = ! empty( $settings['email_otp_enabled'] );
		}

		return (bool) apply_filters( 'juanma_jwt_auth_pro_email_otp_enabled', $enabled );
	}

	/**
	 * Whether POST /jwt/v1/token must reject passwords.
	 *
	 * JMJAP_DISABLE_PASSWORD_LOGIN in wp-config.php wins over the checkbox.
	 * Passkeys, email codes, refresh, and session routes are unchanged.
	 *
	 * @return bool
	 */
	public static function password_login_disabled(): bool {
		$constant = self::constant_bool( 'JMJAP_DISABLE_PASSWORD_LOGIN' );
		if ( null !== $constant ) {
			$disabled = $constant;
		} else {
			$settings = self::settings();
			$disabled = ! empty( $settings['disable_password_login'] );
		}

		return (bool) apply_filters( 'juanma_jwt_auth_pro_disable_password_login', $disabled );
	}

	/**
	 * Warning when password login is off and no passwordless JWT sign-in is on.
	 *
	 * The WordPress login screen is a different entry point, so this does not
	 * lock wp-admin. It does leave headless clients with no way to obtain a token.
	 *
	 * @return string Empty when the combination is safe.
	 */
	public static function passwordless_gap_warning(): string {
		if ( ! self::password_login_disabled() ) {
			return '';
		}

		$passkeys = class_exists( 'JuanMa_JWT_Passkey_Config' ) && JuanMa_JWT_Passkey_Config::enabled();
		if ( self::enabled() || $passkeys ) {
			return '';
		}

		return __( 'Password sign-in on /jwt/v1/token is disabled, and neither email codes nor passkeys are enabled. Apps that use this plugin will not be able to sign in. The WordPress login screen is unchanged.', 'juanma-jwt-auth-pro' );
	}

	/**
	 * Code lifetime in seconds, clamped to 1–15 minutes.
	 *
	 * @return int
	 */
	public static function ttl(): int {
		if ( defined( 'JMJAP_EMAIL_OTP_TTL' ) && is_numeric( JMJAP_EMAIL_OTP_TTL ) ) {
			$value = (int) JMJAP_EMAIL_OTP_TTL;
		} else {
			$settings = self::settings();
			$value    = isset( $settings['email_otp_ttl'] ) ? (int) $settings['email_otp_ttl'] : self::DEFAULT_TTL;
		}

		$ttl = (int) apply_filters( 'juanma_jwt_auth_pro_email_otp_ttl', $value );
		return self::clamp( $ttl, self::MIN_TTL, self::MAX_TTL );
	}

	/**
	 * Digit count, 6 or 8.
	 *
	 * @return int
	 */
	public static function code_length(): int {
		if ( defined( 'JMJAP_EMAIL_OTP_LENGTH' ) && is_numeric( JMJAP_EMAIL_OTP_LENGTH ) ) {
			$value = (int) JMJAP_EMAIL_OTP_LENGTH;
		} else {
			$settings = self::settings();
			$value    = isset( $settings['email_otp_length'] ) ? (int) $settings['email_otp_length'] : self::DEFAULT_LENGTH;
		}

		$length = (int) apply_filters( 'juanma_jwt_auth_pro_email_otp_length', $value );
		return 8 === $length ? 8 : self::DEFAULT_LENGTH;
	}

	/**
	 * Failed verifies allowed for one code before it is invalidated.
	 *
	 * @return int
	 */
	public static function max_attempts(): int {
		$attempts = (int) apply_filters( 'juanma_jwt_auth_pro_email_otp_max_attempts', self::DEFAULT_ATTEMPTS );
		return self::clamp( $attempts, self::MIN_ATTEMPTS, self::MAX_ATTEMPTS );
	}

	/**
	 * Minimum seconds between code requests for one email.
	 *
	 * @return int
	 */
	public static function resend_cooldown(): int {
		$cooldown = (int) apply_filters( 'juanma_jwt_auth_pro_email_otp_resend_cooldown', self::RESEND_COOLDOWN );
		return self::clamp( $cooldown, self::MIN_COOLDOWN, self::MAX_COOLDOWN );
	}

	/**
	 * Window for the IP and email request/verify counters.
	 *
	 * @return int
	 */
	public static function rate_window(): int {
		$window = (int) apply_filters( 'juanma_jwt_auth_pro_email_otp_rate_window', self::DEFAULT_WINDOW );
		return self::clamp( $window, self::MIN_WINDOW, self::MAX_WINDOW );
	}

	/**
	 * Code requests allowed per IP in the rate window.
	 *
	 * @return int
	 */
	public static function request_ip_limit(): int {
		$limit = (int) apply_filters( 'juanma_jwt_auth_pro_email_otp_request_ip_limit', 10 );
		return self::clamp( $limit, 1, 100 );
	}

	/**
	 * Code requests allowed for one email from one client address.
	 *
	 * @return int
	 */
	public static function request_email_limit(): int {
		$limit = (int) apply_filters( 'juanma_jwt_auth_pro_email_otp_request_email_limit', 5 );
		return self::clamp( $limit, 1, 50 );
	}

	/**
	 * Verify calls allowed per IP in the rate window.
	 *
	 * @return int
	 */
	public static function verify_ip_limit(): int {
		$limit = (int) apply_filters( 'juanma_jwt_auth_pro_email_otp_verify_ip_limit', 20 );
		return self::clamp( $limit, 1, 200 );
	}

	/**
	 * Verify calls allowed for one email from one client address.
	 *
	 * @return int
	 */
	public static function verify_email_limit(): int {
		$limit = (int) apply_filters( 'juanma_jwt_auth_pro_email_otp_verify_email_limit', 10 );
		return self::clamp( $limit, 1, 50 );
	}

	/**
	 * Whether this existing user may receive a code and sign in with one.
	 *
	 * Accounts that can manage options are excluded, so a mailbox compromise
	 * cannot skip wp-login.php protections such as two-factor authentication.
	 * The filter receives that decision and the user. Return true to allow an
	 * administrator. New accounts are never created.
	 *
	 * @param mixed $user User from get_user_by(), or false.
	 * @return bool
	 */
	public static function user_allowed( $user ): bool {
		if ( ! is_object( $user ) || ! isset( $user->ID ) || (int) $user->ID <= 0 ) {
			return false;
		}
		if ( ! isset( $user->user_email ) || ! is_string( $user->user_email ) || '' === $user->user_email ) {
			return false;
		}

		$allowed = ! self::can_manage_options( $user );
		return (bool) apply_filters( 'juanma_jwt_auth_pro_email_otp_user_allowed', $allowed, $user );
	}

	/**
	 * Whether the account can manage options.
	 *
	 * @param object $user Account.
	 * @return bool
	 */
	private static function can_manage_options( $user ): bool {
		$user_id = (int) $user->ID;
		if ( function_exists( 'user_can' ) ) {
			return user_can( $user_id, 'manage_options' );
		}
		if ( isset( $user->allcaps ) && is_array( $user->allcaps ) && ! empty( $user->allcaps['manage_options'] ) ) {
			return true;
		}

		$roles = isset( $user->roles ) ? (array) $user->roles : array();
		return in_array( 'administrator', $roles, true );
	}

	/**
	 * Numeric code. Each digit comes from random_int(), so leading zeros are kept.
	 *
	 * @return string
	 */
	public static function generate_code(): string {
		$length = self::code_length();
		$code   = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$code .= (string) random_int( 0, 9 );
		}
		return $code;
	}

	/**
	 * HMAC of a code. The plaintext code is never stored.
	 *
	 * @param string $code Digits.
	 * @return string
	 */
	public static function hash_code( string $code ): string {
		return hash_hmac( 'sha256', $code, wp_auth_jwt_configured_secret() );
	}

	/**
	 * HMAC of a normalized email, used as a rate-limit key.
	 *
	 * @param string $email Lowercase email.
	 * @return string
	 */
	public static function hash_email( string $email ): string {
		return hash_hmac( 'sha256', strtolower( trim( $email ) ), wp_auth_jwt_configured_secret() );
	}

	/**
	 * Constant-time code check.
	 *
	 * A missing or malformed stored hash is compared against a stand-in so the
	 * caller still spends a hash_equals(). The result is false in that case.
	 *
	 * @param string      $code        Submitted digits.
	 * @param string|null $stored_hash Hex HMAC, or null when there is no code.
	 * @return bool
	 */
	public static function codes_match( string $code, ?string $stored_hash ): bool {
		$actual   = self::hash_code( $code );
		$expected = self::comparable_hash( $stored_hash, $actual );
		$equal    = hash_equals( $expected, $actual );

		return $equal && is_string( $stored_hash ) && self::is_hash( $stored_hash );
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
	 * Clamp an integer to an inclusive range.
	 *
	 * @param int $value Value.
	 * @param int $min   Minimum.
	 * @param int $max   Maximum.
	 * @return int
	 */
	private static function clamp( int $value, int $min, int $max ): int {
		if ( $value < $min ) {
			return $min;
		}
		if ( $value > $max ) {
			return $max;
		}
		return $value;
	}

	/**
	 * A 64-character hex HMAC.
	 *
	 * @param string|null $hash Candidate.
	 * @return bool
	 */
	private static function is_hash( ?string $hash ): bool {
		return is_string( $hash ) && 64 === strlen( $hash ) && ctype_xdigit( $hash );
	}

	/**
	 * Stored hash when it is well formed, otherwise a same-length stand-in.
	 *
	 * @param string|null $stored_hash Stored HMAC.
	 * @param string      $actual      HMAC of the submitted code.
	 * @return string
	 */
	private static function comparable_hash( ?string $stored_hash, string $actual ): string {
		if ( is_string( $stored_hash ) && self::is_hash( $stored_hash ) ) {
			return $stored_hash;
		}

		$stand_in = hash_hmac( 'sha256', 'otp-missing', wp_auth_jwt_configured_secret() );
		if ( strlen( $stand_in ) === strlen( $actual ) ) {
			return $stand_in;
		}

		return $actual;
	}
}
