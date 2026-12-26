<?php

/**
 * JWT Authentication Handler Class
 *
 * This class handles all JWT token operations including authentication, token generation,
 * validation, and refresh token management. It provides REST API endpoints for user
 * authentication and token management operations.
 *
 * The class implements a secure JWT authentication system with:
 * - Access tokens for API authentication
 * - HTTP-only refresh tokens for enhanced security
 * - Token validation and expiration handling
 * - User session management
 * - Database storage for refresh tokens
 *
 * @package   JM_JWTAuthPro
 * @author    JuanMa Garrido
 * @copyright 2025 JuanMa Garrido
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 *
 * @link      https://github.com/juanma-wp/wp-rest-auth-jwt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cookie;

/**
 * JWT Authentication Handler Class.
 *
 * Handles all JWT token operations including authentication, token generation,
 * validation, and refresh token management.
 */
class JuanMa_JWT_Auth_Pro {

	const ISSUER                 = 'wp-rest-auth-jwt';
	const REFRESH_COOKIE_NAME    = 'wp_jwt_refresh_token';
	private const REST_NAMESPACE = 'jwt/v1';

	/**
	 * User meta holding the current token generation.
	 *
	 * Revoking all of a user's sessions replaces it, so access tokens issued
	 * before then stop working. Empty until the first revocation.
	 */
	const TOKEN_GENERATION_META = 'jmjap_token_generation';

	/**
	 * Access-token claim that carries the token generation.
	 */
	const TOKEN_GENERATION_CLAIM = 'tgen';

	/**
	 * Runs after filters that enable application passwords because REST_REQUEST is set.
	 */
	private const APPLICATION_PASSWORD_BLOCK_PRIORITY = PHP_INT_MAX;

	/**
	 * Refresh token manager instance.
	 *
	 * Null until a real signing secret is configured.
	 *
	 * @var \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Token\RefreshTokenManager|null
	 */
	private $refresh_token_manager = null;

	/**
	 * Constructor - Initialize refresh token manager.
	 */
	public function __construct() {
		global $wpdb;

		$secret = wp_auth_jwt_configured_secret();
		if ( '' === $secret ) {
			return;
		}

		$this->refresh_token_manager = new \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Token\RefreshTokenManager(
			$wpdb->prefix . 'jwt_refresh_tokens',
			$secret,
			'jwt'
		);
	}


	/**
	 * Register REST API routes for JWT authentication.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/token',
			array(
				'methods'             => array( 'POST', 'OPTIONS' ),
				'callback'            => array( $this, 'issue_token' ),
				'permission_callback' => array( $this, 'permission_public_auth' ),
				'args'                => array(
					'username' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_user',
					),
					'password' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/refresh',
			array(
				'methods'             => array( 'POST', 'OPTIONS' ),
				'callback'            => array( $this, 'refresh_access_token' ),
				'permission_callback' => array( $this, 'permission_public_auth' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/logout',
			array(
				'methods'             => array( 'POST', 'OPTIONS' ),
				'callback'            => array( $this, 'logout' ),
				'permission_callback' => array( $this, 'permission_public_auth' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/verify',
			array(
				'methods'             => array( 'GET' ),
				'callback'            => array( $this, 'verify_token' ),
				'permission_callback' => array( $this, 'permission_public_auth' ),
			)
		);

		if ( ! class_exists( 'JuanMa_JWT_Sessions' ) ) {
			require_once __DIR__ . '/class-jwt-sessions.php';
		}
		JuanMa_JWT_Sessions::register_routes( $this );
	}

	/**
	 * Public auth routes validate credentials in the callback, not here.
	 *
	 * Login, refresh, logout, and verify are unauthenticated REST entry points
	 * by design. See AGENTS.md.
	 *
	 * @return true
	 */
	public function permission_public_auth(): bool {
		return true;
	}

	/**
	 * Compatibility: generate an access token for a user id.
	 *
	 * @param int   $user_id      User ID to generate token for.
	 * @param array $extra_claims Optional extra claims to merge into the token.
	 * @return string Generated JWT access token.
	 * @throws \Exception If JWT secret is not configured.
	 */
	public function generate_access_token( int $user_id, array $extra_claims = array() ): string {
		$secret = wp_auth_jwt_configured_secret();
		$ttl    = $this->access_ttl();

		if ( empty( $secret ) ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Gated by WP_DEBUG. The secret is not logged.
				error_log( 'JWT Auth: Secret not configured. Please set JMJAP_SECRET constant or configure in settings.' );
			}
			throw new \Exception( 'JWT secret not configured' );
		}

		$now    = time();
		$claims = array(
			'iss' => self::ISSUER,
			'sub' => (string) $user_id,
			'iat' => $now,
			'exp' => $now + $ttl,
			'jti' => wp_auth_jwt_generate_token( 16 ),
		);
		if ( ! empty( $extra_claims ) ) {
			$claims = array_merge( $claims, $extra_claims );
		}
		unset( $claims[ self::TOKEN_GENERATION_CLAIM ] );
		$generation = $this->token_generation( $user_id );
		if ( '' !== $generation ) {
			$claims[ self::TOKEN_GENERATION_CLAIM ] = $generation;
		}
		return wp_auth_jwt_encode( $claims, $secret );
	}

	/**
	 * Issue a new access token.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error Response or error.
	 */
	public function issue_token( WP_REST_Request $request ) {
		// Handle CORS preflight using toolkit.
		if ( \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::isOptionsRequest() ) {
			return \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::handleOptionsRequest();
		}

		if ( class_exists( 'JuanMa_JWT_Email_Otp_Config' ) && JuanMa_JWT_Email_Otp_Config::password_login_disabled() ) {
			return wp_auth_jwt_error_response(
				'password_login_disabled',
				'Password sign-in is disabled. Sign in with an email code or a passkey.',
				403
			);
		}

		$username = $request->get_param( 'username' );
		$password = $request->get_param( 'password' );

		if ( empty( $username ) || empty( $password ) ) {
			return wp_auth_jwt_error_response(
				'missing_credentials',
				'Username and password are required',
				400
			);
		}

		$user = $this->authenticate_for_token( $username, $password );

		if ( is_wp_error( $user ) ) {
			return wp_auth_jwt_error_response(
				'invalid_credentials',
				'Invalid username or password',
				403
			);
		}

		return $this->issue_session_for_user(
			$user,
			array(
				'auth_method' => 'password',
			)
		);
	}

	/**
	 * Issue the access token and refresh cookie returned by password login.
	 *
	 * This does not call wp_set_auth_cookie(). Passkeys and passwords both
	 * create a JWT session only. $session_meta is stored on the refresh-token
	 * row and copied forward when that refresh token rotates.
	 *
	 * @param WP_User              $user         Authenticated user.
	 * @param array<string, mixed> $session_meta auth_method and optional passkey_id.
	 * @return WP_REST_Response
	 */
	public function issue_session_for_user( $user, array $session_meta = array() ) {
		$now           = time();
		$access_claims = array(
			'roles' => array_values( $user->roles ),
		);
		$access_token  = $this->generate_access_token( (int) $user->ID, $access_claims );

		$access_ttl  = $this->access_ttl();
		$refresh_ttl = $this->refresh_ttl();

		// Generate refresh token.
		$refresh_token   = wp_auth_jwt_generate_token( 64 );
		$refresh_expires = $now + $refresh_ttl;

		// Store refresh token.
		$this->store_refresh_token( (int) $user->ID, $refresh_token, $refresh_expires, $session_meta );

		// Set refresh token as HTTPOnly cookie with environment-aware configuration.
		// Path, httponly, and secure are auto-detected based on environment.
		wp_auth_jwt_set_cookie(
			self::REFRESH_COOKIE_NAME,
			$refresh_token,
			$refresh_expires
		);

		return wp_auth_jwt_success_response(
			array(
				'access_token' => $access_token,
				'token_type'   => 'Bearer',
				'expires_in'   => $access_ttl,
				'user'         => wp_auth_jwt_format_user_data( $user ),
			),
			'Authentication successful'
		);
	}

	/**
	 * Authenticate with the account password, not an application password.
	 *
	 * Core allows an application password when REST_REQUEST or XMLRPC_REQUEST
	 * is set, which a real /wp-json/ request defines before dispatch. The
	 * token endpoint still calls wp_authenticate(), so that check would succeed
	 * here. Returning false from application_password_is_api_request for this
	 * call only makes core skip it. Basic Auth uses wp_validate_application_password()
	 * on other requests, outside this window, and is unchanged.
	 *
	 * The callback is removed before returning. If a later filter of the same
	 * priority turns the flag back on and an application password still
	 * authenticates, this still returns an error. issue_token() reports that
	 * as invalid_credentials.
	 *
	 * @param string $username Account login or email.
	 * @param string $password Account password.
	 * @return WP_User|WP_Error User, or an error when authentication fails.
	 */
	private function authenticate_for_token( $username, $password ) {
		$app_logins_before   = did_action( 'application_password_did_authenticate' );
		$block_app_passwords = static function () {
			return false;
		};
		add_filter(
			'application_password_is_api_request',
			$block_app_passwords,
			self::APPLICATION_PASSWORD_BLOCK_PRIORITY
		);

		try {
			$user = wp_authenticate( $username, $password );
		} finally {
			remove_filter(
				'application_password_is_api_request',
				$block_app_passwords,
				self::APPLICATION_PASSWORD_BLOCK_PRIORITY
			);
		}

		if ( did_action( 'application_password_did_authenticate' ) > $app_logins_before ) {
			return new WP_Error( 'invalid_credentials', 'Invalid username or password' );
		}

		return $user;
	}

	/**
	 * Refresh an access token using a refresh token.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error Response or error.
	 */
	public function refresh_access_token( WP_REST_Request $request ) {
		// Handle CORS preflight using toolkit.
		if ( \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::isOptionsRequest() ) {
			return \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::handleOptionsRequest();
		}

		// Use Cookie::get() which handles both $_COOKIE and HTTP_COOKIE header fallback.
		$refresh_token = Cookie::get( self::REFRESH_COOKIE_NAME, '' );

		if ( empty( $refresh_token ) ) {
			$failure = JuanMa_JWT_Auth_Pro_Cookie_Config::missing_refresh_error();
			$data    = array();
			if ( '' !== $failure['hint'] ) {
				$data['hint'] = $failure['hint'];
			}
			return wp_auth_jwt_error_response(
				'missing_refresh_token',
				$failure['message'],
				401,
				$data
			);
		}

		$token_data = $this->validate_refresh_token( $refresh_token );

		if ( is_wp_error( $token_data ) ) {
			return $token_data;
		}

		$user = get_user_by( 'id', $token_data['user_id'] );
		if ( ! $user ) {
			return wp_auth_jwt_error_response(
				'invalid_user',
				'User not found',
				401
			);
		}

		// Generate new access token.
		$now           = time();
		$access_claims = array(
			'roles' => array_values( $user->roles ),
		);
		$access_token  = $this->generate_access_token( (int) $user->ID, $access_claims );

		// Optionally rotate refresh token for better security.
		if ( apply_filters( 'juanma_jwt_auth_pro_rotate_refresh_token', true ) ) {
			$new_refresh_token = wp_auth_jwt_generate_token( 64 );
			$refresh_expires   = $now + $this->refresh_ttl();

			// Rotate refresh token (revoke old, create new).
			$this->rotate_refresh_token(
				$refresh_token,
				$new_refresh_token,
				(int) $user->ID,
				$refresh_expires,
				self::preserved_session_meta( $token_data )
			);

			// Set new refresh token cookie with environment-aware configuration.
			// Path, httponly, and secure are auto-detected based on environment.
			wp_auth_jwt_set_cookie(
				self::REFRESH_COOKIE_NAME,
				$new_refresh_token,
				$refresh_expires
			);
		}

		return wp_auth_jwt_success_response(
			array(
				'access_token' => $access_token,
				'token_type'   => 'Bearer',
				'expires_in'   => $this->access_ttl(),
			),
			'Token refreshed successfully'
		);
	}

	/**
	 * Logout and revoke refresh token.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response Success response.
	 */
	public function logout( WP_REST_Request $request ): WP_REST_Response {
		// Handle CORS preflight using toolkit.
		if ( \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::isOptionsRequest() ) {
			return \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::handleOptionsRequest();
		}

		// Use Cookie::get() which handles both $_COOKIE and HTTP_COOKIE header fallback.
		$refresh_token = Cookie::get( self::REFRESH_COOKIE_NAME, '' );

		if ( ! empty( $refresh_token ) ) {
			$this->revoke_refresh_token( $refresh_token );
		}

		// Delete refresh token cookie with environment-aware path detection.
		wp_auth_jwt_delete_cookie( self::REFRESH_COOKIE_NAME );

		return wp_auth_jwt_success_response( array(), 'Logout successful' );
	}

	/**
	 * Verify a JWT token.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error Response or error.
	 */
	public function verify_token( WP_REST_Request $request ) {

		// Support bearer header directly on verify.
		$auth_header = $request->get_header( 'Authorization' );
		if ( $auth_header && 0 === stripos( $auth_header, 'Bearer ' ) ) {
			$token       = trim( substr( $auth_header, 7 ) );
			$auth_result = $this->authenticate_bearer( $token );
			if ( is_wp_error( $auth_result ) ) {
				return $auth_result;
			}
		}

		$user = wp_get_current_user();

		if ( ! $user->exists() ) {
			return wp_auth_jwt_error_response(
				'not_authenticated',
				'No valid token provided',
				401
			);
		}

		return wp_auth_jwt_success_response(
			array(
				'valid' => true,
				'user'  => wp_auth_jwt_format_user_data( $user, true ),
			),
			'Token is valid'
		);
	}

	/**
	 * Whether the token is structurally one this plugin issued.
	 *
	 * The signature is not checked here. A matching issuer with a bad
	 * signature is still this plugin's token, and authentication rejects it.
	 *
	 * @param string $token Compact JWT.
	 * @return bool
	 */
	public function is_plugin_access_token( string $token ): bool {
		$peek = \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\JWT\JwtStructure::peek( $token );
		if ( ! is_array( $peek ) ) {
			return false;
		}

		$alg = isset( $peek['header']['alg'] ) ? (string) $peek['header']['alg'] : '';
		$typ = isset( $peek['header']['typ'] ) ? (string) $peek['header']['typ'] : 'JWT';
		$iss = isset( $peek['payload']['iss'] ) ? (string) $peek['payload']['iss'] : '';

		return 'HS256' === $alg && 'JWT' === $typ && self::ISSUER === $iss;
	}

	/**
	 * Authenticate using a bearer token.
	 *
	 * @param string $token The JWT token.
	 * @return WP_User|WP_Error User object or error.
	 */
	public function authenticate_bearer( string $token ) {
		$secret = wp_auth_jwt_configured_secret();

		if ( empty( $secret ) ) {
			return new WP_Error(
				'jwt_secret_missing',
				'JWT secret not configured',
				array( 'status' => 500 )
			);
		}

		$payload = wp_auth_jwt_decode( $token, $secret );

		if ( ! $payload ) {
			return new WP_Error(
				'invalid_token',
				'Invalid or expired JWT token',
				array( 'status' => 401 )
			);
		}

		$user_id = intval( $payload['sub'] ?? 0 );
		if ( ! $user_id ) {
			return new WP_Error(
				'invalid_token_subject',
				'Invalid token subject',
				array( 'status' => 401 )
			);
		}

		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			return new WP_Error(
				'invalid_token_user',
				'User not found',
				array( 'status' => 401 )
			);
		}

		$claimed = isset( $payload[ self::TOKEN_GENERATION_CLAIM ] ) && is_string( $payload[ self::TOKEN_GENERATION_CLAIM ] )
			? $payload[ self::TOKEN_GENERATION_CLAIM ]
			: '';
		if ( ! hash_equals( $this->token_generation( (int) $user->ID ), $claimed ) ) {
			return new WP_Error(
				'token_revoked',
				'Token has been revoked',
				array( 'status' => 401 )
			);
		}

		wp_set_current_user( $user->ID );
		return $user;
	}

	/**
	 * Store a refresh token in the database.
	 *
	 * @param int                  $user_id       User ID to associate with token.
	 * @param string               $refresh_token Raw refresh token.
	 * @param int                  $expires_at    Token expiration timestamp.
	 * @param array<string, mixed> $metadata      auth_method, passkey_id, and issued_at.
	 * @return bool True on success, false on failure.
	 */
	public function store_refresh_token( int $user_id, string $refresh_token, int $expires_at, array $metadata = array() ): bool {
		if ( ! $this->refresh_token_manager ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Gated by WP_DEBUG. Tokens are not logged.
				error_log( 'JWT Auth: Cannot store refresh token - RefreshTokenManager not initialized' );
			}
			return false;
		}
		$metadata['issued_at'] = time();
		return $this->refresh_token_manager->store(
			$user_id,
			$refresh_token,
			$expires_at,
			self::session_meta_for_storage( $metadata )
		);
	}

	/**
	 * Auth method and passkey id copied onto a rotated refresh token.
	 *
	 * @param array<string, mixed> $token_data Current refresh-token row.
	 * @return array<string, mixed>
	 */
	public static function preserved_session_meta( array $token_data ): array {
		$meta = array();
		if ( isset( $token_data['auth_method'] ) ) {
			$meta['auth_method'] = $token_data['auth_method'];
		}
		if ( isset( $token_data['passkey_id'] ) ) {
			$meta['passkey_id'] = $token_data['passkey_id'];
		}
		return self::session_meta_for_storage( $meta );
	}

	/**
	 * Keep only the session fields this plugin stores.
	 *
	 * @param array<string, mixed> $metadata Proposed metadata.
	 * @return array<string, mixed>
	 */
	private static function session_meta_for_storage( array $metadata ): array {
		$stored = array();
		if ( isset( $metadata['issued_at'] ) ) {
			$stored['issued_at'] = (int) $metadata['issued_at'];
		}
		if ( isset( $metadata['auth_method'] ) && is_string( $metadata['auth_method'] ) ) {
			$method = sanitize_key( $metadata['auth_method'] );
			if ( in_array( $method, array( 'password', 'passkey', 'email_otp' ), true ) ) {
				$stored['auth_method'] = $method;
			}
		}
		if ( isset( $metadata['passkey_id'] ) && is_numeric( $metadata['passkey_id'] ) && (int) $metadata['passkey_id'] > 0 ) {
			$stored['passkey_id'] = (int) $metadata['passkey_id'];
		}
		return $stored;
	}

	/**
	 * Validate refresh token.
	 *
	 * @param string $refresh_token The refresh token to validate.
	 * @return array|WP_Error Token data or error if invalid.
	 */
	private function validate_refresh_token( string $refresh_token ) {
		if ( ! $this->refresh_token_manager ) {
			return wp_auth_jwt_error_response(
				'configuration_error',
				'JWT authentication is not properly configured',
				500
			);
		}

		$token_data = $this->refresh_token_manager->validate( $refresh_token );

		if ( ! $token_data ) {
			return wp_auth_jwt_error_response(
				'invalid_refresh_token',
				'Invalid or expired refresh token',
				401
			);
		}

		return $token_data;
	}

	/**
	 * Update an existing refresh token with new values (using token rotation).
	 *
	 * @param string               $old_refresh_token Old refresh token to revoke.
	 * @param string               $new_refresh_token New refresh token value.
	 * @param int                  $user_id           User ID.
	 * @param int                  $expires_at        New expiration timestamp.
	 * @param array<string, mixed> $metadata          Session fields to keep.
	 * @return bool True on success, false on failure.
	 */
	private function rotate_refresh_token( string $old_refresh_token, string $new_refresh_token, int $user_id, int $expires_at, array $metadata = array() ): bool {
		if ( ! $this->refresh_token_manager ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Gated by WP_DEBUG. Tokens are not logged.
				error_log( 'JWT Auth: Cannot rotate refresh token - RefreshTokenManager not initialized' );
			}
			return false;
		}
		$metadata['issued_at'] = time();
		return $this->refresh_token_manager->rotate(
			$old_refresh_token,
			$new_refresh_token,
			$user_id,
			$expires_at,
			self::session_meta_for_storage( $metadata )
		);
	}

	/**
	 * Revoke a refresh token by marking it as revoked.
	 *
	 * @param string $refresh_token Token to revoke.
	 * @return bool True on success, false on failure.
	 */
	public function revoke_refresh_token( string $refresh_token ): bool {
		if ( ! $this->refresh_token_manager ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Gated by WP_DEBUG. Tokens are not logged.
				error_log( 'JWT Auth: Cannot revoke refresh token - RefreshTokenManager not initialized' );
			}
			return false;
		}
		return $this->refresh_token_manager->revoke( $refresh_token );
	}

	/**
	 * Compatibility: expose simple getters for tests.
	 *
	 * @param int $user_id User ID to get tokens for.
	 * @return array List of refresh tokens for the user.
	 */
	public function get_user_refresh_tokens( int $user_id ): array {
		if ( ! $this->refresh_token_manager ) {
			return array();
		}
		return $this->refresh_token_manager->getUserTokens( $user_id, 100 );
	}

	/**
	 * Revoke a specific token for a user.
	 *
	 * @param int $user_id  User ID that owns the token.
	 * @param int $token_id Token record ID to revoke.
	 * @return bool True on success, false on failure.
	 */
	public function revoke_user_token( int $user_id, int $token_id ): bool {
		if ( ! $this->refresh_token_manager ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Gated by WP_DEBUG. Tokens are not logged.
				error_log( 'JWT Auth: Cannot revoke user token - RefreshTokenManager not initialized' );
			}
			return false;
		}
		return $this->refresh_token_manager->revokeById( $user_id, $token_id );
	}

	/**
	 * Active refresh sessions.
	 *
	 * @param int      $page     1-based page.
	 * @param int      $per_page Page size.
	 * @param int|null $user_id  Owner, or null for every user.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function list_active_sessions( int $page = 1, int $per_page = 20, ?int $user_id = null ): array {
		if ( ! $this->refresh_token_manager || ! method_exists( $this->refresh_token_manager, 'listActive' ) ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}
		return $this->attach_session_meta( $this->refresh_token_manager->listActive( $page, $per_page, $user_id ) );
	}

	/**
	 * One session row.
	 *
	 * @param int $token_id Session id.
	 * @return array<string, mixed>|null
	 */
	public function find_session( int $token_id ): ?array {
		if ( ! $this->refresh_token_manager || ! method_exists( $this->refresh_token_manager, 'findById' ) ) {
			return null;
		}
		$row = $this->refresh_token_manager->findById( $token_id );
		if ( ! is_array( $row ) ) {
			return null;
		}
		$with_meta = $this->attach_session_meta(
			array(
				'items' => array( $row ),
				'total' => 1,
			)
		);
		return $with_meta['items'][0];
	}

	/**
	 * Add auth_method and passkey_id, which the toolkit list query does not select.
	 *
	 * @param array{items: array<int, array<string, mixed>>, total: int} $result Session page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	private function attach_session_meta( array $result ): array {
		global $wpdb;

		if ( empty( $result['items'] ) ) {
			return $result;
		}

		$table = $wpdb->prefix . 'jwt_refresh_tokens';
		if ( 1 !== preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
			return $result;
		}

		$ids = array();
		foreach ( $result['items'] as $item ) {
			if ( isset( $item['id'] ) ) {
				$ids[] = (int) $item['id'];
			}
		}
		if ( empty( $ids ) ) {
			return $result;
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom refresh-token table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- IN list is only %d placeholders matching $ids.
				'SELECT id, auth_method, passkey_id FROM %i WHERE id IN (' . $placeholders . ')',
				array_merge( array( $table ), $ids )
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return $result;
		}

		$by_id = array();
		foreach ( $rows as $row ) {
			$by_id[ (int) $row['id'] ] = $row;
		}
		foreach ( $result['items'] as $index => $item ) {
			$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
			if ( ! isset( $by_id[ $id ] ) ) {
				continue;
			}
			$result['items'][ $index ]['auth_method'] = isset( $by_id[ $id ]['auth_method'] ) ? (string) $by_id[ $id ]['auth_method'] : '';
			$result['items'][ $index ]['passkey_id']  = isset( $by_id[ $id ]['passkey_id'] ) && is_numeric( $by_id[ $id ]['passkey_id'] ) ? (int) $by_id[ $id ]['passkey_id'] : null;
		}

		return $result;
	}

	/**
	 * Invalidate one active session.
	 *
	 * @param int      $token_id Session id.
	 * @param int|null $user_id  Owner limit.
	 */
	public function revoke_active_session( int $token_id, ?int $user_id = null ): bool {
		if ( ! $this->refresh_token_manager || ! method_exists( $this->refresh_token_manager, 'revokeActiveById' ) ) {
			return false;
		}
		return $this->refresh_token_manager->revokeActiveById( $token_id, $user_id );
	}

	/**
	 * Invalidate every refresh session for a user, and the access tokens issued before now.
	 *
	 * @param int $user_id Owner.
	 */
	public function revoke_all_sessions( int $user_id ): bool {
		/**
		 * Whether revoking all of a user's sessions also invalidates their access tokens.
		 *
		 * @param bool $revoke  Default true.
		 * @param int  $user_id User whose sessions are revoked.
		 */
		if ( $user_id > 0 && apply_filters( 'juanma_jwt_auth_pro_revoke_access_tokens', true, $user_id ) ) {
			update_user_meta( $user_id, self::TOKEN_GENERATION_META, wp_auth_jwt_generate_token( 16 ) );
		}
		if ( ! $this->refresh_token_manager ) {
			return false;
		}
		return $this->refresh_token_manager->revokeAllUserTokens( $user_id );
	}

	/**
	 * Current token generation for a user, or an empty string before the first revocation.
	 *
	 * @param int $user_id User ID.
	 * @return string Token generation.
	 */
	private function token_generation( int $user_id ): string {
		$generation = get_user_meta( $user_id, self::TOKEN_GENERATION_META, true );
		return is_string( $generation ) ? $generation : '';
	}

	/**
	 * Compatibility: whoami-like endpoint for tests.
	 */
	/**
	 * Check if user is authenticated.
	 *
	 * @param WP_REST_Request|null $request Optional request object.
	 * @return bool True if authenticated, false otherwise.
	 */
	public function whoami( ?WP_REST_Request $request = null ): bool {
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			return false;
		}
		return true;
	}

	/**
	 * Clean up expired tokens from the database.
	 */
	public function clean_expired_tokens(): void {
		if ( ! $this->refresh_token_manager ) {
			return;
		}
		$this->refresh_token_manager->cleanExpired();
	}

	/**
	 * Access-token lifetime in seconds.
	 *
	 * JMJAP_ACCESS_TTL from wp-config.php wins. Otherwise the admin setting is used.
	 *
	 * @return int Lifetime in seconds.
	 */
	private function access_ttl(): int {
		$settings = get_option( 'jwt_auth_pro_settings', array() );
		$option   = is_array( $settings ) ? ( $settings['access_token_expiry'] ?? null ) : null;

		return wp_auth_jwt_resolve_ttl( 'JMJAP_ACCESS_TTL', $option, 3600 );
	}

	/**
	 * Refresh-token lifetime in seconds.
	 *
	 * JMJAP_REFRESH_TTL from wp-config.php wins. Otherwise the admin setting is used.
	 *
	 * @return int Lifetime in seconds.
	 */
	private function refresh_ttl(): int {
		$settings = get_option( 'jwt_auth_pro_settings', array() );
		$option   = is_array( $settings ) ? ( $settings['refresh_token_expiry'] ?? null ) : null;

		return wp_auth_jwt_resolve_ttl( 'JMJAP_REFRESH_TTL', $option, 2592000 );
	}
}
