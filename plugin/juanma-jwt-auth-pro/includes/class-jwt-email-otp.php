<?php
/**
 * Passwordless email one-time-code sign-in.
 *
 * POST /jwt/v1/otp/request sends a numeric code to an existing user.
 * POST /jwt/v1/otp/verify checks it once and calls
 * JuanMa_JWT_Auth_Pro::issue_session_for_user(), so the access token and
 * refresh cookie match password and passkey login. Unknown and disallowed
 * addresses get the same response as a real send.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes for email OTP sign-in.
 */
class JuanMa_JWT_Email_Otp {

	const REST_NAMESPACE = 'jwt/v1';

	/**
	 * Token issuer.
	 *
	 * @var JuanMa_JWT_Auth_Pro
	 */
	private $auth;

	/**
	 * Code store.
	 *
	 * @var JuanMa_JWT_Email_Otp_Repository
	 */
	private $store;

	/**
	 * Attempt limiter.
	 *
	 * @var JuanMa_JWT_Email_Otp_Rate_Limiter
	 */
	private $limiter;

	/**
	 * Clock. Tests pass a callable. Production uses time().
	 *
	 * @var callable|null
	 */
	private $clock;

	/**
	 * Wire the token issuer, code store, and limiter.
	 *
	 * @param JuanMa_JWT_Auth_Pro                    $auth    Token issuer.
	 * @param JuanMa_JWT_Email_Otp_Repository|null   $store   Code store.
	 * @param JuanMa_JWT_Email_Otp_Rate_Limiter|null $limiter Attempt limiter.
	 * @param callable|null                          $clock   Unix time source.
	 */
	public function __construct( JuanMa_JWT_Auth_Pro $auth, ?JuanMa_JWT_Email_Otp_Repository $store = null, ?JuanMa_JWT_Email_Otp_Rate_Limiter $limiter = null, ?callable $clock = null ) {
		$this->auth    = $auth;
		$this->store   = $store ? $store : new JuanMa_JWT_Email_Otp_Sql_Store();
		$this->limiter = $limiter ? $limiter : new JuanMa_JWT_Email_Otp_Sql_Rate_Limiter();
		$this->clock   = $clock;
	}

	/**
	 * REST routes under jwt/v1.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/otp/request',
			array(
				'methods'             => array( 'POST', 'OPTIONS' ),
				'callback'            => array( $this, 'rest_request' ),
				'permission_callback' => array( $this, 'permission_public_otp' ),
				'args'                => array(
					'email' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/otp/verify',
			array(
				'methods'             => array( 'POST', 'OPTIONS' ),
				'callback'            => array( $this, 'rest_verify' ),
				'permission_callback' => array( $this, 'permission_public_otp' ),
				'args'                => array(
					'email' => array(
						'required' => true,
						'type'     => 'string',
					),
					'code'  => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);
	}

	/**
	 * Public OTP routes validate the email and code in the callback.
	 *
	 * These routes are unauthenticated by design and must not reveal whether
	 * an address has an account. See AGENTS.md.
	 *
	 * @return true
	 */
	public function permission_public_otp(): bool {
		return true;
	}

	/**
	 * REST: ask for a sign-in code.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_request( WP_REST_Request $request ) {
		if ( \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::isOptionsRequest() ) {
			return \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::handleOptionsRequest();
		}

		$email = $request->get_param( 'email' );
		return $this->request_code( is_string( $email ) ? $email : '' );
	}

	/**
	 * REST: exchange a code for the normal token response.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_verify( WP_REST_Request $request ) {
		if ( \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::isOptionsRequest() ) {
			return \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::handleOptionsRequest();
		}

		$email = $request->get_param( 'email' );
		$code  = $request->get_param( 'code' );
		return $this->verify_code( is_string( $email ) ? $email : '', is_string( $code ) ? $code : '' );
	}

	/**
	 * Send a code, or the same success response when no code is sent.
	 *
	 * @param string $email Address from the client.
	 * @return WP_REST_Response|WP_Error
	 */
	public function request_code( string $email ) {
		if ( ! JuanMa_JWT_Email_Otp_Config::enabled() ) {
			return $this->disabled_error();
		}

		$normalized = $this->normalize_email( $email );
		if ( null === $normalized ) {
			return $this->invalid_email();
		}

		if ( '' === wp_auth_jwt_configured_secret() ) {
			return $this->not_configured();
		}

		$now = $this->now();
		$this->store->cleanup( $now - DAY_IN_SECONDS );

		$email_hash = JuanMa_JWT_Email_Otp_Config::hash_email( $normalized );
		$limited    = $this->limit_request( $email_hash, $now );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$user = get_user_by( 'email', $normalized );
		if ( ! is_object( $user ) || ! JuanMa_JWT_Email_Otp_Config::user_allowed( $user ) ) {
			return $this->sent_response();
		}

		$code = JuanMa_JWT_Email_Otp_Config::generate_code();
		$this->store->invalidate_active( (int) $user->ID, $now );
		$id = $this->store->insert(
			(int) $user->ID,
			$email_hash,
			JuanMa_JWT_Email_Otp_Config::hash_code( $code ),
			$now + JuanMa_JWT_Email_Otp_Config::ttl(),
			$now
		);
		if ( $id <= 0 || ! $this->deliver( $user, $code ) ) {
			if ( $id > 0 ) {
				$this->store->invalidate_active( (int) $user->ID, $now );
			}
			$this->log_delivery_failure( (int) $user->ID );
			return $this->sent_response();
		}

		return $this->sent_response();
	}

	/**
	 * Check a code and issue a session.
	 *
	 * Invalid, expired, missing, and exhausted codes share one 401.
	 *
	 * @param string $email Address from the client.
	 * @param string $code  Digits from the client.
	 * @return WP_REST_Response|WP_Error
	 */
	public function verify_code( string $email, string $code ) {
		if ( ! JuanMa_JWT_Email_Otp_Config::enabled() ) {
			return $this->disabled_error();
		}

		$normalized = $this->normalize_email( $email );
		if ( null === $normalized ) {
			return $this->invalid_email();
		}

		if ( '' === wp_auth_jwt_configured_secret() ) {
			return $this->not_configured();
		}

		$now = $this->now();
		$this->store->cleanup( $now - DAY_IN_SECONDS );

		$email_hash = JuanMa_JWT_Email_Otp_Config::hash_email( $normalized );
		$limited    = $this->limit_verify( $email_hash, $now );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$length   = JuanMa_JWT_Email_Otp_Config::code_length();
		$shape_ok = $this->code_shape_ok( $code, $length );
		$user     = get_user_by( 'email', $normalized );
		$allowed  = is_object( $user ) && JuanMa_JWT_Email_Otp_Config::user_allowed( $user );
		$row      = ( $shape_ok && $allowed ) ? $this->store->find_active( (int) $user->ID ) : null;
		$stored   = is_array( $row ) ? $row['code_hash'] : null;
		$matches  = JuanMa_JWT_Email_Otp_Config::codes_match( $shape_ok ? trim( $code ) : str_repeat( '0', $length ), $stored );

		if ( ! $shape_ok || ! $allowed || ! is_array( $row ) || ! $matches ) {
			if ( is_array( $row ) && $shape_ok && (int) $row['expires_at'] < $now ) {
				$this->store->expire( (int) $row['id'], $now );
			} elseif ( is_array( $row ) && $shape_ok && (int) $row['expires_at'] >= $now ) {
				$this->store->record_failure( (int) $row['id'], $now, JuanMa_JWT_Email_Otp_Config::max_attempts() );
			}
			return $this->invalid_code();
		}

		if ( (int) $row['expires_at'] < $now ) {
			$this->store->expire( (int) $row['id'], $now );
			return $this->invalid_code();
		}

		if ( ! is_object( $user ) || ! $this->store->consume( (int) $row['id'], $now, JuanMa_JWT_Email_Otp_Config::max_attempts() ) ) {
			return $this->invalid_code();
		}

		return $this->auth->issue_session_for_user(
			$user,
			array(
				'auth_method' => 'email_otp',
			)
		);
	}

	/**
	 * Lowercase address, or null when it is not a single email.
	 *
	 * @param string $email Raw address.
	 * @return string|null
	 */
	private function normalize_email( string $email ) {
		$email = strtolower( trim( $email ) );
		if ( '' === $email || strlen( $email ) > 254 ) {
			return null;
		}

		$sanitized = sanitize_email( $email );
		if ( ! is_string( $sanitized ) || '' === $sanitized || strtolower( $sanitized ) !== $email ) {
			return null;
		}
		if ( function_exists( 'is_email' ) && ! is_email( $sanitized ) ) {
			return null;
		}

		return $sanitized;
	}

	/**
	 * Whether the submitted code is exactly the configured number of digits.
	 *
	 * Oversized input is rejected before it is hashed.
	 *
	 * @param string $code   Submitted code.
	 * @param int    $length Expected length.
	 * @return bool
	 */
	private function code_shape_ok( string $code, int $length ): bool {
		$code = trim( $code );
		if ( strlen( $code ) !== $length || $length < 1 || $length > 8 ) {
			return false;
		}

		return 1 === preg_match( '/^\d+$/', $code );
	}

	/**
	 * IP, per-address-and-IP, and resend limits for a code request.
	 *
	 * The address budget includes the client address, so one IP cannot spend
	 * another client's budget for that mailbox. The resend cooldown stays one
	 * bucket per address. Applied before the user lookup so an unknown address
	 * is limited too.
	 *
	 * @param string $email_hash HMAC of the address.
	 * @param int    $now        Unix time.
	 * @return true|WP_Error
	 */
	private function limit_request( string $email_hash, int $now ) {
		$ip = $this->ip_hash();
		if ( ! $this->limiter->allow( 'request|ip|' . $ip, JuanMa_JWT_Email_Otp_Config::request_ip_limit(), JuanMa_JWT_Email_Otp_Config::rate_window(), $now ) ) {
			return $this->rate_limited();
		}
		if ( ! $this->limiter->allow( 'request|email|' . $email_hash . '|' . $ip, JuanMa_JWT_Email_Otp_Config::request_email_limit(), JuanMa_JWT_Email_Otp_Config::rate_window(), $now ) ) {
			return $this->rate_limited();
		}
		if ( ! $this->limiter->allow( 'cooldown|email|' . $email_hash, 1, JuanMa_JWT_Email_Otp_Config::resend_cooldown(), $now ) ) {
			return $this->rate_limited();
		}

		return true;
	}

	/**
	 * IP and per-address-and-IP limits for a verify call.
	 *
	 * @param string $email_hash HMAC of the address.
	 * @param int    $now        Unix time.
	 * @return true|WP_Error
	 */
	private function limit_verify( string $email_hash, int $now ) {
		$ip = $this->ip_hash();
		if ( ! $this->limiter->allow( 'verify|ip|' . $ip, JuanMa_JWT_Email_Otp_Config::verify_ip_limit(), JuanMa_JWT_Email_Otp_Config::rate_window(), $now ) ) {
			return $this->rate_limited();
		}
		if ( ! $this->limiter->allow( 'verify|email|' . $email_hash . '|' . $ip, JuanMa_JWT_Email_Otp_Config::verify_email_limit(), JuanMa_JWT_Email_Otp_Config::rate_window(), $now ) ) {
			return $this->rate_limited();
		}

		return true;
	}

	/**
	 * Stable hash of the client address. The raw address is not the bucket key.
	 *
	 * @return string
	 */
	private function ip_hash(): string {
		return hash( 'sha256', wp_auth_jwt_get_ip_address() );
	}

	/**
	 * Hand the code to a custom mailer, or to wp_mail().
	 *
	 * The juanma_jwt_auth_pro_send_otp filter receives null. Return true or false
	 * to skip wp_mail(). Return null to keep the default sender.
	 *
	 * @param object $user Account.
	 * @param string $code Plaintext code. It is not logged.
	 * @return bool
	 */
	private function deliver( $user, string $code ): bool {
		$ttl     = JuanMa_JWT_Email_Otp_Config::ttl();
		$minutes = max( 1, (int) ceil( $ttl / 60 ) );
		$site    = 'WordPress';
		if ( function_exists( 'get_bloginfo' ) ) {
			$site = sanitize_text_field( (string) get_bloginfo( 'name' ) );
		}
		if ( '' === $site ) {
			$site = 'WordPress';
		}

		$subject = sprintf(
			/* translators: %s: site name. */
			__( 'Your %s sign-in code', 'juanma-jwt-auth-pro' ),
			$site
		);
		$body = sprintf(
			/* translators: 1: numeric sign-in code, 2: lifetime in minutes. */
			__( "Your sign-in code is %1\$s.\n\nIt expires in %2\$d minutes. If you did not request it, you can ignore this email.\n", 'juanma-jwt-auth-pro' ),
			$code,
			$minutes
		);

		$filtered_subject = apply_filters( 'juanma_jwt_auth_pro_email_otp_subject', $subject, $user, $code );
		$filtered_body    = apply_filters( 'juanma_jwt_auth_pro_email_otp_body', $body, $user, $code, $ttl );
		if ( is_string( $filtered_subject ) && '' !== trim( $filtered_subject ) ) {
			$subject = $filtered_subject;
		}
		if ( is_string( $filtered_body ) ) {
			$body = $filtered_body;
		}

		$sent = apply_filters( 'juanma_jwt_auth_pro_send_otp', null, $user, $code, $subject, $body );
		if ( null !== $sent ) {
			return (bool) $sent;
		}
		if ( ! function_exists( 'wp_mail' ) || ! isset( $user->user_email ) || ! is_string( $user->user_email ) ) {
			return false;
		}

		return (bool) wp_mail( $user->user_email, $subject, $body );
	}

	/**
	 * Record that a code could not be stored or sent.
	 *
	 * Only when WP_DEBUG is on. The message has the user id and never the code.
	 *
	 * @param int $user_id Account.
	 */
	private function log_delivery_failure( int $user_id ): void {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug only, and the code is not included.
		error_log( 'JuanMa JWT Auth Pro: email sign-in code could not be sent for user ' . $user_id );
	}

	/**
	 * Generic success body. It does not say whether an account exists.
	 *
	 * @return WP_REST_Response
	 */
	private function sent_response() {
		return wp_auth_jwt_success_response(
			array(
				'sent' => true,
			),
			'If an account can use email sign-in, a code is on its way'
		);
	}

	/**
	 * Email sign-in is switched off.
	 *
	 * @return WP_Error
	 */
	private function disabled_error() {
		return wp_auth_jwt_error_response(
			'email_otp_disabled',
			'Email sign-in is disabled',
			403
		);
	}

	/**
	 * The address is not a single email.
	 *
	 * @return WP_Error
	 */
	private function invalid_email() {
		return wp_auth_jwt_error_response(
			'invalid_email',
			'A valid email address is required',
			400
		);
	}

	/**
	 * No signing secret, so a code cannot be stored.
	 *
	 * @return WP_Error
	 */
	private function not_configured() {
		return wp_auth_jwt_error_response(
			'email_otp_not_configured',
			'Email sign-in is not configured',
			500
		);
	}

	/**
	 * Same 401 for a bad, expired, missing, or exhausted code.
	 *
	 * @return WP_Error
	 */
	private function invalid_code() {
		return wp_auth_jwt_error_response(
			'invalid_otp',
			'That code is invalid or has expired',
			401
		);
	}

	/**
	 * IP, email, or resend limit.
	 *
	 * @return WP_Error
	 */
	private function rate_limited() {
		return wp_auth_jwt_error_response(
			'email_otp_rate_limited',
			'Too many email sign-in attempts. Try again later.',
			429
		);
	}

	/**
	 * Unix time from the injected clock, or time().
	 *
	 * @return int
	 */
	private function now(): int {
		if ( null !== $this->clock ) {
			return (int) call_user_func( $this->clock );
		}
		return time();
	}
}
