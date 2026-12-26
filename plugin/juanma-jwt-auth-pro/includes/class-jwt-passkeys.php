<?php
/**
 * Passkey registration, authentication, and management.
 *
 * Registration and authentication are two-step WebAuthn ceremonies. A
 * successful authentication calls JuanMa_JWT_Auth_Pro::issue_session_for_user()
 * so the access token and refresh cookie match password login.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes and the wp-admin profile section for passkeys.
 */
class JuanMa_JWT_Passkeys {

	const REST_NAMESPACE = 'jwt/v1';

	/**
	 * Token issuer.
	 *
	 * @var JuanMa_JWT_Auth_Pro
	 */
	private $auth;

	/**
	 * Credential store.
	 *
	 * @var JuanMa_JWT_Passkey_Credential_Repository
	 */
	private $credentials;

	/**
	 * Challenge store.
	 *
	 * @var JuanMa_JWT_Passkey_Challenge_Repository
	 */
	private $challenges;

	/**
	 * Ceremony helper.
	 *
	 * @var JuanMa_JWT_Passkey_Ceremony
	 */
	private $ceremony;

	/**
	 * Attempt limiter.
	 *
	 * @var JuanMa_JWT_Passkey_Rate_Limiter
	 */
	private $limiter;

	/**
	 * Wire the token issuer and passkey stores.
	 *
	 * @param JuanMa_JWT_Auth_Pro                      $auth         Token issuer.
	 * @param JuanMa_JWT_Passkey_Credential_Repository $credentials  Credential store.
	 * @param JuanMa_JWT_Passkey_Challenge_Repository  $challenges   Challenge store.
	 * @param JuanMa_JWT_Passkey_Ceremony|null         $ceremony     Ceremony helper.
	 * @param JuanMa_JWT_Passkey_Rate_Limiter|null     $limiter      Attempt limiter.
	 */
	public function __construct( JuanMa_JWT_Auth_Pro $auth, JuanMa_JWT_Passkey_Credential_Repository $credentials, JuanMa_JWT_Passkey_Challenge_Repository $challenges, ?JuanMa_JWT_Passkey_Ceremony $ceremony = null, ?JuanMa_JWT_Passkey_Rate_Limiter $limiter = null ) {
		$this->auth        = $auth;
		$this->credentials = $credentials;
		$this->challenges  = $challenges;
		$this->ceremony    = $ceremony ? $ceremony : new JuanMa_JWT_Passkey_Ceremony();
		$this->limiter     = $limiter ? $limiter : new JuanMa_JWT_Passkey_Sql_Rate_Limiter();
	}

	/**
	 * Profile and revoke hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'handle_admin_revoke' ) );
		add_action( 'show_user_profile', array( $this, 'render_profile' ) );
		add_action( 'edit_user_profile', array( $this, 'render_profile' ) );
		add_action( 'personal_options_update', array( $this, 'save_profile_names' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_profile_names' ) );
	}

	/**
	 * REST routes under jwt/v1.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/passkeys/register/options',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_register_options' ),
				'permission_callback' => array( $this, 'permission_logged_in' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/passkeys/register/verify',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_register_verify' ),
				'permission_callback' => array( $this, 'permission_logged_in' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/passkeys/login/options',
			array(
				'methods'             => array( 'POST', 'OPTIONS' ),
				'callback'            => array( $this, 'rest_authenticate_options' ),
				'permission_callback' => array( $this, 'permission_public_login' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/passkeys/login/verify',
			array(
				'methods'             => array( 'POST', 'OPTIONS' ),
				'callback'            => array( $this, 'rest_authenticate_verify' ),
				'permission_callback' => array( $this, 'permission_public_login' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/passkeys',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_list' ),
				'permission_callback' => array( $this, 'permission_logged_in' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/passkeys/(?P<id>\d+)',
			array(
				array(
					'methods'             => array( 'PATCH', 'POST' ),
					'callback'            => array( $this, 'rest_rename' ),
					'permission_callback' => array( $this, 'permission_logged_in' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'rest_delete' ),
					'permission_callback' => array( $this, 'permission_logged_in' ),
				),
			)
		);
	}

	/**
	 * Logged-in REST permission. Bearer auth has already run.
	 *
	 * @return bool
	 */
	public function permission_logged_in(): bool {
		return is_user_logged_in();
	}

	/**
	 * Public passkey login routes validate the assertion in the callback.
	 *
	 * Login options and verify are unauthenticated by design. See AGENTS.md.
	 *
	 * @return true
	 */
	public function permission_public_login(): bool {
		return true;
	}

	/**
	 * Who may manage this user's passkeys in wp-admin.
	 *
	 * @param int $actor_id Actor.
	 * @param int $owner_id Passkey owner.
	 * @return bool
	 */
	public static function can_manage( int $actor_id, int $owner_id ): bool {
		if ( $actor_id > 0 && $actor_id === $owner_id ) {
			return true;
		}

		return user_can( $actor_id, 'edit_users' );
	}

	/**
	 * REST: registration options for the current user.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_register_options( WP_REST_Request $request ) {
		unset( $request );
		return $this->respond( $this->begin_registration( get_current_user_id() ) );
	}

	/**
	 * REST: verify a registration response.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_register_verify( WP_REST_Request $request ) {
		return $this->respond(
			$this->finish_registration( get_current_user_id(), $this->credential_payload( $request ) ),
			'Passkey registered'
		);
	}

	/**
	 * REST: authentication options, with an optional username.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_authenticate_options( WP_REST_Request $request ) {
		if ( \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::isOptionsRequest() ) {
			return \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::handleOptionsRequest();
		}

		$username = $request->get_param( 'username' );
		return $this->respond( $this->begin_authentication( is_string( $username ) ? $username : '' ) );
	}

	/**
	 * REST: verify an assertion and issue tokens.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_authenticate_verify( WP_REST_Request $request ) {
		if ( \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::isOptionsRequest() ) {
			return \JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors::handleOptionsRequest();
		}

		return $this->finish_authentication( $this->credential_payload( $request ) );
	}

	/**
	 * REST: list the current user's passkeys.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_list( WP_REST_Request $request ) {
		unset( $request );
		return wp_auth_jwt_success_response(
			array( 'passkeys' => $this->public_credentials( get_current_user_id() ) ),
			'Passkeys'
		);
	}

	/**
	 * REST: rename one of the current user's passkeys.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_rename( WP_REST_Request $request ) {
		$id     = (int) $request->get_param( 'id' );
		$name   = $request->get_param( 'name' );
		$result = $this->rename_credential( get_current_user_id(), $id, is_string( $name ) ? $name : '' );
		return $this->respond( $result, 'Passkey renamed' );
	}

	/**
	 * REST: revoke one of the current user's passkeys.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_delete( WP_REST_Request $request ) {
		$id     = (int) $request->get_param( 'id' );
		$result = $this->delete_credential( get_current_user_id(), $id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return wp_auth_jwt_success_response( array(), 'Passkey revoked' );
	}

	/**
	 * Start registration for an authenticated user.
	 *
	 * The friendly name is sent with the verify request, not with these options.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function begin_registration( int $user_id ) {
		$blocked = $this->guard_ceremony( 'register' );
		if ( is_wp_error( $blocked ) ) {
			return $blocked;
		}
		if ( $user_id <= 0 ) {
			return wp_auth_jwt_error_response( 'not_authenticated', 'Authentication required', 401 );
		}

		$user = get_user_by( 'id', $user_id );
		if ( ! is_object( $user ) ) {
			return wp_auth_jwt_error_response( 'invalid_user', 'User not found', 401 );
		}

		$existing = $this->credentials->list_for_user( $user_id );
		if ( count( $existing ) >= JuanMa_JWT_Passkey_Config::credential_limit() ) {
			return wp_auth_jwt_error_response( 'passkey_limit', 'This account has reached the passkey limit', 400 );
		}

		$exclude = array();
		foreach ( $existing as $credential ) {
			if ( empty( $credential['credential_id'] ) || ! is_string( $credential['credential_id'] ) ) {
				continue;
			}
			$raw = JuanMa_JWT_Passkey_Codec::base64url_decode( $credential['credential_id'] );
			if ( is_string( $raw ) && '' !== $raw ) {
				$exclude[] = $raw;
			}
		}

		$display = '';
		if ( isset( $user->display_name ) && is_string( $user->display_name ) && '' !== $user->display_name ) {
			$display = $user->display_name;
		} else {
			$display = (string) $user->user_login;
		}

		$options = $this->ceremony->creation_options(
			$this->user_handle( $user_id ),
			(string) $user->user_login,
			$display,
			$exclude
		);
		if ( is_wp_error( $options ) ) {
			return $options;
		}

		$stored = $this->store_challenge( $options, 'registration', $user_id );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		return $options;
	}

	/**
	 * Finish registration and store the credential.
	 *
	 * @param int                  $user_id User ID.
	 * @param array<string, mixed> $payload Credential JSON from the browser.
	 * @return array<string, mixed>|WP_Error
	 */
	public function finish_registration( int $user_id, array $payload ) {
		$payload = $this->normalize_payload( $payload );
		$blocked = $this->guard_ceremony( 'register' );
		if ( is_wp_error( $blocked ) ) {
			return $blocked;
		}
		if ( $user_id <= 0 ) {
			return wp_auth_jwt_error_response( 'not_authenticated', 'Authentication required', 401 );
		}

		$client_data = $this->binary_field( $payload, 'clientDataJSON' );
		$attestation = $this->binary_field( $payload, 'attestationObject' );
		if ( null === $client_data || null === $attestation ) {
			return wp_auth_jwt_error_response( 'invalid_passkey', 'The passkey response is not valid', 400 );
		}

		$challenge = $this->take_challenge( $client_data, 'registration' );
		if ( is_wp_error( $challenge ) ) {
			return $challenge;
		}
		if ( (int) $challenge['user_id'] !== $user_id ) {
			return wp_auth_jwt_error_response( 'passkey_challenge', 'The passkey challenge is invalid or has expired', 400 );
		}

		$verified = $this->ceremony->verify_registration( $payload, $this->challenge_bytes( $challenge['challenge'] ), $this->user_handle( $user_id ) );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}

		$credential_b64 = JuanMa_JWT_Passkey_Codec::base64url_encode( $verified['credential_id'] );
		if ( null !== $this->credentials->find_by_credential_id( $credential_b64 ) ) {
			return wp_auth_jwt_error_response( 'passkey_exists', 'This passkey is already registered', 409 );
		}

		$presented = $this->presented_credential_id( $payload );
		if ( null !== $presented && ! hash_equals( $credential_b64, $presented ) ) {
			return wp_auth_jwt_error_response( 'invalid_passkey', 'The passkey response is not valid', 400 );
		}

		$name = '';
		if ( isset( $payload['name'] ) && is_string( $payload['name'] ) ) {
			$name = $payload['name'];
		}
		$now = time();
		$id  = $this->credentials->insert(
			array(
				'user_id'            => $user_id,
				'credential_id_hash' => hash( 'sha256', $verified['credential_id'] ),
				'credential_id'      => $credential_b64,
				'public_key'         => $verified['public_key'],
				'sign_count'         => (int) $verified['sign_count'],
				'transports'         => JuanMa_JWT_Passkey_Ceremony::sanitize_transports( isset( $payload['transports'] ) ? $payload['transports'] : array() ),
				'name'               => JuanMa_JWT_Passkey_Ceremony::sanitize_name( $name ),
				'aaguid'             => (string) $verified['aaguid'],
				'created_at'         => $now,
			)
		);
		if ( $id <= 0 ) {
			return wp_auth_jwt_error_response( 'passkey_rejected', 'The passkey could not be stored', 500 );
		}

		return $this->public_credential(
			array(
				'id'           => $id,
				'name'         => JuanMa_JWT_Passkey_Ceremony::sanitize_name( $name ),
				'transports'   => JuanMa_JWT_Passkey_Ceremony::sanitize_transports( isset( $payload['transports'] ) ? $payload['transports'] : array() ),
				'aaguid'       => (string) $verified['aaguid'],
				'created_at'   => $now,
				'last_used_at' => null,
			)
		);
	}

	/**
	 * Start authentication. An empty username is discoverable (usernameless).
	 *
	 * @param string $username Optional account login or email.
	 * @return array<string, mixed>|WP_Error
	 */
	public function begin_authentication( string $username ) {
		$blocked = $this->guard_ceremony( 'login' );
		if ( is_wp_error( $blocked ) ) {
			return $blocked;
		}

		$username = trim( $username );
		$bound    = -1;
		$rows     = array();
		if ( '' !== $username ) {
			$user = $this->user_from_login( $username );
			if ( ! is_object( $user ) ) {
				$bound = 0;
			} else {
				$bound = (int) $user->ID;
				$rows  = $this->credentials->list_for_user( $bound );
			}
		}

		$include = (bool) apply_filters( 'juanma_jwt_auth_pro_passkey_allow_credentials', true, $bound );
		if ( $bound <= 0 ) {
			$rows    = array();
			$include = false;
		}

		$options = $this->ceremony->request_options( $rows, $include );
		if ( is_wp_error( $options ) ) {
			return $options;
		}

		$stored = $this->store_challenge( $options, 'authentication', $bound );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		return $options;
	}

	/**
	 * Verify an assertion and issue the normal token response.
	 *
	 * @param array<string, mixed> $payload Credential JSON from the browser.
	 * @return WP_REST_Response|WP_Error
	 */
	public function finish_authentication( array $payload ) {
		$payload = $this->normalize_payload( $payload );
		$blocked = $this->guard_ceremony( 'login' );
		if ( is_wp_error( $blocked ) ) {
			return $blocked;
		}

		$client_data = $this->binary_field( $payload, 'clientDataJSON' );
		$auth_data   = $this->binary_field( $payload, 'authenticatorData' );
		$signature   = $this->binary_field( $payload, 'signature' );
		if ( null === $client_data || null === $auth_data || null === $signature ) {
			return wp_auth_jwt_error_response( 'invalid_passkey', 'The passkey response is not valid', 400 );
		}

		$challenge = $this->take_challenge( $client_data, 'authentication' );
		if ( is_wp_error( $challenge ) ) {
			return $challenge;
		}

		$credential_b64 = $this->presented_credential_id( $payload );
		if ( null === $credential_b64 ) {
			return wp_auth_jwt_error_response( 'invalid_credentials', 'Invalid credentials', 403 );
		}

		$row = $this->credentials->find_by_credential_id( $credential_b64 );
		if ( ! is_array( $row ) || ! $this->credential_is_active( $row ) ) {
			return wp_auth_jwt_error_response( 'invalid_credentials', 'Invalid credentials', 403 );
		}

		$bound = (int) $challenge['user_id'];
		if ( $bound >= 0 && $bound !== (int) $row['user_id'] ) {
			return wp_auth_jwt_error_response( 'invalid_credentials', 'Invalid credentials', 403 );
		}

		$user_handle = $this->binary_field( $payload, 'userHandle' );
		if ( is_string( $user_handle ) && '' !== $user_handle ) {
			$expected = $this->stored_user_handle( (int) $row['user_id'] );
			if ( null === $expected || ! hash_equals( $expected, $user_handle ) ) {
				return wp_auth_jwt_error_response( 'invalid_credentials', 'Invalid credentials', 403 );
			}
		}

		$verified = $this->ceremony->verify_assertion(
			$payload,
			(string) $row['public_key'],
			(string) $row['credential_id'],
			$this->stored_user_handle( (int) $row['user_id'] ) ?? '',
			$this->challenge_bytes( $challenge['challenge'] ),
			(int) $row['sign_count'],
			isset( $row['aaguid'] ) && is_string( $row['aaguid'] ) ? $row['aaguid'] : ''
		);
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}

		$expected   = (int) $row['sign_count'];
		$sign_count = $expected;
		if ( (int) $verified['sign_count'] > $sign_count ) {
			$sign_count = (int) $verified['sign_count'];
		}
		if ( ! $this->credentials->compare_and_set_usage( (int) $row['id'], $expected, $sign_count, time() ) ) {
			return wp_auth_jwt_error_response( 'invalid_credentials', 'Invalid credentials', 403 );
		}

		$user = get_user_by( 'id', (int) $row['user_id'] );
		if ( ! is_object( $user ) ) {
			return wp_auth_jwt_error_response( 'invalid_credentials', 'Invalid credentials', 403 );
		}

		return $this->auth->issue_session_for_user(
			$user,
			array(
				'auth_method' => 'passkey',
				'passkey_id'  => (int) $row['id'],
			)
		);
	}

	/**
	 * Rename one of the user's passkeys.
	 *
	 * @param int    $user_id Owner.
	 * @param int    $id      Credential row id.
	 * @param string $name    New name.
	 * @return array<string, mixed>|WP_Error
	 */
	public function rename_credential( int $user_id, int $id, string $name ) {
		if ( '' === sanitize_text_field( $name ) ) {
			return wp_auth_jwt_error_response( 'invalid_passkey_name', 'A passkey name is required', 400 );
		}
		$name = JuanMa_JWT_Passkey_Ceremony::sanitize_name( $name );
		if ( ! $this->credentials->rename( $id, $user_id, $name ) ) {
			return wp_auth_jwt_error_response( 'passkey_not_found', 'Passkey not found', 404 );
		}

		$row = $this->credentials->find( $id );
		if ( ! is_array( $row ) ) {
			return wp_auth_jwt_error_response( 'passkey_not_found', 'Passkey not found', 404 );
		}

		return $this->public_credential( $row );
	}

	/**
	 * Revoke one of the user's passkeys.
	 *
	 * @param int $user_id Owner.
	 * @param int $id      Credential row id.
	 * @return true|WP_Error
	 */
	public function delete_credential( int $user_id, int $id ) {
		if ( ! $this->credentials->delete( $id, $user_id ) ) {
			return wp_auth_jwt_error_response( 'passkey_not_found', 'Passkey not found', 404 );
		}
		return true;
	}

	/**
	 * Revoke link from the profile screen.
	 */
	public function handle_admin_revoke(): void {
		if ( ! is_admin() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		if ( ! isset( $_GET['jmjap_revoke_passkey'] ) ) {
			return;
		}

		$passkey_id = absint( wp_unslash( $_GET['jmjap_revoke_passkey'] ) );
		check_admin_referer( 'jmjap_revoke_passkey_' . $passkey_id );

		$row = $this->credentials->find( $passkey_id );
		if ( ! is_array( $row ) ) {
			wp_die( esc_html__( 'Passkey not found.', 'juanma-jwt-auth-pro' ) );
		}

		$owner_id = (int) $row['user_id'];
		if ( ! self::can_manage( get_current_user_id(), $owner_id ) ) {
			wp_die( esc_html__( 'You do not have permission to revoke this passkey.', 'juanma-jwt-auth-pro' ) );
		}

		$this->credentials->delete( $passkey_id, $owner_id );
		wp_safe_redirect( remove_query_arg( array( 'jmjap_revoke_passkey', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Save renamed passkeys when the profile form is submitted.
	 *
	 * Core has already checked the profile nonce.
	 *
	 * @param int $user_id Profile user.
	 */
	public function save_profile_names( $user_id ): void {
		$user_id = (int) $user_id;
		if ( ! self::can_manage( get_current_user_id(), $user_id ) ) {
			return;
		}

		// Core checks the profile update nonce before personal_options_update.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['jmjap_passkey_name'] ) && is_array( $_POST['jmjap_passkey_name'] ) ) {
			$names = map_deep( wp_unslash( $_POST['jmjap_passkey_name'] ), 'sanitize_text_field' );
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			foreach ( $names as $id => $name ) {
				$passkey_id = absint( $id );
				if ( $passkey_id <= 0 || ! is_string( $name ) ) {
					continue;
				}
				$this->credentials->rename( $passkey_id, $user_id, JuanMa_JWT_Passkey_Ceremony::sanitize_name( $name ) );
			}
		}
	}

	/**
	 * Profile section.
	 *
	 * @param WP_User $user Profile user.
	 */
	public function render_profile( $user ): void {
		$owner_id = (int) $user->ID;
		if ( ! self::can_manage( get_current_user_id(), $owner_id ) ) {
			return;
		}

		echo '<h2>' . esc_html__( 'Passkeys', 'juanma-jwt-auth-pro' ) . '</h2>';
		if ( ! JuanMa_JWT_Passkey_Config::enabled() ) {
			echo '<p class="description">' . esc_html__( 'Passkey sign-in is disabled. Existing passkeys can still be renamed or revoked.', 'juanma-jwt-auth-pro' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Passkeys registered for JWT sign-in. Change a name and click Update Profile. Revoke takes effect immediately.', 'juanma-jwt-auth-pro' ) . '</p>';
		}

		$rows = $this->credentials->list_for_user( $owner_id );
		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No passkeys.', 'juanma-jwt-auth-pro' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Name', 'juanma-jwt-auth-pro' ) . '</th>';
		echo '<th>' . esc_html__( 'Created', 'juanma-jwt-auth-pro' ) . '</th>';
		echo '<th>' . esc_html__( 'Last used', 'juanma-jwt-auth-pro' ) . '</th>';
		echo '<th>' . esc_html__( 'Transports', 'juanma-jwt-auth-pro' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'juanma-jwt-auth-pro' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			echo '<tr>';
			echo '<td><input type="text" class="regular-text" name="jmjap_passkey_name[' . esc_attr( (string) $id ) . ']" value="' . esc_attr( (string) $row['name'] ) . '" maxlength="100" /></td>';
			echo '<td>' . esc_html( $this->format_time( isset( $row['created_at'] ) ? (int) $row['created_at'] : 0 ) ) . '</td>';
			$last = isset( $row['last_used_at'] ) && null !== $row['last_used_at'] && '' !== $row['last_used_at'] ? (int) $row['last_used_at'] : 0;
			echo '<td>' . esc_html( $last > 0 ? $this->format_time( $last ) : __( 'Never', 'juanma-jwt-auth-pro' ) ) . '</td>';
			echo '<td>' . esc_html( (string) $row['transports'] ) . '</td>';
			$url = wp_nonce_url(
				add_query_arg( 'jmjap_revoke_passkey', (string) $id ),
				'jmjap_revoke_passkey_' . $id
			);
			echo '<td><a href="' . esc_url( $url ) . '">' . esc_html__( 'Revoke', 'juanma-jwt-auth-pro' ) . '</a></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Refuse a ceremony when passkeys are off, misconfigured, or rate limited.
	 *
	 * @param string $action register or login.
	 * @return true|WP_Error
	 */
	private function guard_ceremony( string $action ) {
		$blocked = JuanMa_JWT_Passkey_Config::configuration_error();
		if ( is_wp_error( $blocked ) ) {
			return $blocked;
		}
		if ( ! $this->limiter->allow( $action . '|' . wp_auth_jwt_get_ip_address() ) ) {
			return wp_auth_jwt_error_response( 'passkey_rate_limited', 'Too many passkey attempts. Try again later.', 429 );
		}
		return true;
	}

	/**
	 * Whether the stored credential may still sign in.
	 *
	 * Revoked and suspended rows stay in the table so the same credential id
	 * cannot be treated as a new registration, and authentication rejects them.
	 *
	 * @param array<string, mixed> $row Stored credential.
	 * @return bool
	 */
	private function credential_is_active( array $row ): bool {
		if ( ! isset( $row['status'] ) || '' === $row['status'] ) {
			return true;
		}
		return 'active' === (string) $row['status'];
	}

	/**
	 * Persist the challenge from freshly built options.
	 *
	 * @param array<string, mixed> $options  Ceremony options.
	 * @param string               $ceremony registration or authentication.
	 * @param int                  $user_id  Bound user.
	 * @return true|WP_Error
	 */
	private function store_challenge( array $options, string $ceremony, int $user_id ) {
		$challenge = '';
		if ( isset( $options['publicKey']['challenge'] ) && is_string( $options['publicKey']['challenge'] ) ) {
			$challenge = $options['publicKey']['challenge'];
		}
		if ( '' === $challenge ) {
			return wp_auth_jwt_error_response( 'passkey_rejected', 'Could not create a passkey challenge', 500 );
		}

		$stored = $this->challenges->put(
			$challenge,
			$ceremony,
			$user_id,
			time() + JuanMa_JWT_Passkey_Config::challenge_ttl()
		);
		if ( ! $stored ) {
			return wp_auth_jwt_error_response( 'passkey_rejected', 'Could not store the passkey challenge', 500 );
		}

		return true;
	}

	/**
	 * Consume the challenge named by clientDataJSON.
	 *
	 * @param string $client_data_json Raw clientDataJSON.
	 * @param string $ceremony         Expected ceremony.
	 * @return array{challenge:string,ceremony:string,user_id:int}|WP_Error
	 */
	private function take_challenge( string $client_data_json, string $ceremony ) {
		$challenge_b64 = JuanMa_JWT_Passkey_Ceremony::challenge_from_client_data( $client_data_json );
		if ( null === $challenge_b64 ) {
			return wp_auth_jwt_error_response( 'invalid_passkey', 'The passkey response is not valid', 400 );
		}

		$stored = $this->challenges->consume( $challenge_b64, $ceremony, time() );
		if ( ! is_array( $stored ) ) {
			return wp_auth_jwt_error_response( 'passkey_challenge', 'The passkey challenge is invalid or has expired', 400 );
		}

		return $stored;
	}

	/**
	 * Decode a stored base64url challenge.
	 *
	 * @param string $challenge_b64 Canonical base64url challenge.
	 * @return string
	 */
	private function challenge_bytes( string $challenge_b64 ): string {
		$raw = JuanMa_JWT_Passkey_Codec::base64url_decode( $challenge_b64 );
		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * Stable per-user handle. Created on first registration.
	 *
	 * @param int $user_id User ID.
	 * @return string Raw handle.
	 */
	private function user_handle( int $user_id ): string {
		$existing = $this->stored_user_handle( $user_id );
		if ( is_string( $existing ) ) {
			return $existing;
		}

		$raw = random_bytes( 32 );
		update_user_meta( $user_id, JuanMa_JWT_Passkey_Config::USER_HANDLE_META, JuanMa_JWT_Passkey_Codec::base64url_encode( $raw ) );
		return $raw;
	}

	/**
	 * Raw user handle from user meta, when it is still valid.
	 *
	 * @param int $user_id User ID.
	 * @return string|null
	 */
	private function stored_user_handle( int $user_id ) {
		$stored = get_user_meta( $user_id, JuanMa_JWT_Passkey_Config::USER_HANDLE_META, true );
		if ( ! is_string( $stored ) || '' === $stored ) {
			return null;
		}
		$raw = JuanMa_JWT_Passkey_Codec::base64url_decode( $stored );
		if ( ! is_string( $raw ) || strlen( $raw ) < 16 || strlen( $raw ) > 64 ) {
			return null;
		}
		return $raw;
	}

	/**
	 * Account by login, then by email.
	 *
	 * @param string $username Login or email.
	 * @return object|null
	 */
	private function user_from_login( string $username ) {
		$user = get_user_by( 'login', $username );
		if ( is_object( $user ) ) {
			return $user;
		}
		if ( function_exists( 'sanitize_email' ) ) {
			$email = sanitize_email( $username );
			if ( is_string( $email ) && '' !== $email ) {
				$user = get_user_by( 'email', $email );
				if ( is_object( $user ) ) {
					return $user;
				}
			}
		}
		return null;
	}

	/**
	 * Browser credential JSON, with response fields lifted up.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function credential_payload( WP_REST_Request $request ): array {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) || empty( $params ) ) {
			$params = $request->get_params();
		}
		if ( ! is_array( $params ) ) {
			return array();
		}

		return $this->normalize_payload( $params );
	}

	/**
	 * Lift navigator.credentials response fields to the top level.
	 *
	 * @param array<string, mixed> $payload Browser credential.
	 * @return array<string, mixed>
	 */
	private function normalize_payload( array $payload ): array {
		if ( isset( $payload['response'] ) && is_array( $payload['response'] ) ) {
			foreach ( $payload['response'] as $key => $value ) {
				if ( ! array_key_exists( $key, $payload ) ) {
					$payload[ $key ] = $value;
				}
			}
		}
		if ( isset( $payload['clientExtensionResults'] ) ) {
			unset( $payload['clientExtensionResults'] );
		}

		return $payload;
	}

	/**
	 * Decode a base64url field from the browser payload.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @param string               $field   Field name.
	 * @return string|null
	 */
	private function binary_field( array $payload, string $field ) {
		if ( ! isset( $payload[ $field ] ) || ! is_string( $payload[ $field ] ) || '' === $payload[ $field ] ) {
			return null;
		}
		return JuanMa_JWT_Passkey_Codec::base64url_decode( $payload[ $field ] );
	}

	/**
	 * Credential id as canonical base64url.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return string|null
	 */
	private function presented_credential_id( array $payload ) {
		$encoded = '';
		if ( isset( $payload['id'] ) && is_string( $payload['id'] ) ) {
			$encoded = $payload['id'];
		} elseif ( isset( $payload['rawId'] ) && is_string( $payload['rawId'] ) ) {
			$encoded = $payload['rawId'];
		}
		$raw = JuanMa_JWT_Passkey_Codec::base64url_decode( $encoded );
		if ( null === $raw || '' === $raw ) {
			return null;
		}
		return JuanMa_JWT_Passkey_Codec::base64url_encode( $raw );
	}

	/**
	 * Public summaries of one user's passkeys.
	 *
	 * @param int $user_id Owner.
	 * @return array<int, array<string, mixed>>
	 */
	private function public_credentials( int $user_id ): array {
		$public = array();
		foreach ( $this->credentials->list_for_user( $user_id ) as $row ) {
			$public[] = $this->public_credential( $row );
		}
		return $public;
	}

	/**
	 * Credential summary without the public key or credential id.
	 *
	 * @param array<string, mixed> $row Stored row.
	 * @return array<string, mixed>
	 */
	private function public_credential( array $row ): array {
		$last = null;
		if ( isset( $row['last_used_at'] ) && null !== $row['last_used_at'] && '' !== $row['last_used_at'] ) {
			$last = (int) $row['last_used_at'];
		}

		$transports = $row['transports'] ?? '';
		if ( ! is_string( $transports ) ) {
			$transports = '';
		}

		return array(
			'id'           => (int) $row['id'],
			'name'         => isset( $row['name'] ) ? (string) $row['name'] : '',
			'transports'   => JuanMa_JWT_Passkey_Ceremony::parse_transports( $transports ),
			'aaguid'       => isset( $row['aaguid'] ) ? (string) $row['aaguid'] : '',
			'created_at'   => isset( $row['created_at'] ) ? (int) $row['created_at'] : 0,
			'last_used_at' => $last,
		);
	}

	/**
	 * Wrap a successful array. Errors pass through.
	 *
	 * @param array<string, mixed>|WP_Error $result  Result.
	 * @param string                        $message Success message.
	 * @return WP_REST_Response|WP_Error
	 */
	private function respond( $result, string $message = 'Passkey options created' ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return wp_auth_jwt_success_response( $result, $message );
	}

	/**
	 * Format a unix time for the profile screen.
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	private function format_time( int $timestamp ): string {
		if ( $timestamp <= 0 ) {
			return '';
		}
		if ( function_exists( 'date_i18n' ) ) {
			$date = (string) get_option( 'date_format', 'Y-m-d' );
			$time = (string) get_option( 'time_format', 'H:i' );
			return date_i18n( $date . ' ' . $time, $timestamp );
		}
		return gmdate( 'Y-m-d H:i', $timestamp );
	}
}
