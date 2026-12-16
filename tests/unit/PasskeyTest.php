<?php
/**
 * Passkey ceremony, relying-party checks, and token issuance.
 *
 * @package JM_JWTAuthPro
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/PasskeyFixture.php';

/**
 * Unit tests for WebAuthn passkeys.
 */
class PasskeyTest extends TestCase {

	/**
	 * @var JMJAP_Memory_Credentials
	 */
	private $credentials;

	/**
	 * @var JMJAP_Memory_Challenges
	 */
	private $challenges;

	/**
	 * @var JuanMa_JWT_Passkeys
	 */
	private $passkeys;

	/**
	 * @var object
	 */
	private $user;

	/**
	 * Enable passkeys for https://example.com and a subscriber named ada.
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->credentials = new JMJAP_Memory_Credentials();
		$this->challenges  = new JMJAP_Memory_Challenges();
		$this->passkeys    = new JuanMa_JWT_Passkeys(
			new JuanMa_JWT_Auth_Pro(),
			$this->credentials,
			$this->challenges,
			null,
			new JMJAP_Memory_Rate_Limiter( 100, 300 )
		);

		update_option(
			'jwt_auth_pro_settings',
			array(
				'passkeys_enabled' => 1,
				'passkey_rp_id'    => 'example.com',
				'passkey_origins'  => 'https://example.com',
			)
		);

		$this->user               = new stdClass();
		$this->user->ID           = 7;
		$this->user->user_login   = 'ada';
		$this->user->user_email   = 'ada@example.com';
		$this->user->display_name = 'Ada Lovelace';
		$this->user->roles        = array( 'subscriber' );
		$GLOBALS['jmjap_test_users'] = array( $this->user );
		$GLOBALS['jmjap_test_user_meta'] = array();
	}

	/**
	 * Reset options and filters touched by a test.
	 */
	protected function tearDown(): void {
		delete_option( 'jwt_auth_pro_settings' );
		unset( $GLOBALS['jmjap_test_users'] );
		remove_all_filters( 'juanma_jwt_auth_pro_passkeys_enabled' );
		remove_all_filters( 'juanma_jwt_auth_pro_passkey_rp_id' );
		remove_all_filters( 'juanma_jwt_auth_pro_passkey_origins' );
		remove_all_filters( 'juanma_jwt_auth_pro_passkey_allow_credentials' );
		parent::tearDown();
	}

	/**
	 * Passkeys stay off until an admin enables them.
	 */
	public function testPasskeysAreDisabledByDefault(): void {
		delete_option( 'jwt_auth_pro_settings' );
		$result = $this->passkeys->begin_authentication( '' );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'passkeys_disabled', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
	}

	/**
	 * The RP ID suffix check requires a dot, and only secure origins are kept.
	 */
	public function testRelyingPartyOriginRules(): void {
		$this->assertTrue( JuanMa_JWT_Passkey_Config::origin_matches_rp( 'https://example.com', 'example.com' ) );
		$this->assertTrue( JuanMa_JWT_Passkey_Config::origin_matches_rp( 'https://login.example.com', 'example.com' ) );
		$this->assertFalse( JuanMa_JWT_Passkey_Config::origin_matches_rp( 'https://notexample.com', 'example.com' ) );
		$this->assertFalse( JuanMa_JWT_Passkey_Config::origin_matches_rp( 'https://example.com.evil.test', 'example.com' ) );
		$this->assertFalse( JuanMa_JWT_Passkey_Config::is_valid_rp_id( 'com' ) );
		$this->assertFalse( JuanMa_JWT_Passkey_Config::is_valid_rp_id( '127.0.0.1' ) );
		$this->assertTrue( JuanMa_JWT_Passkey_Config::is_valid_rp_id( 'localhost' ) );

		$GLOBALS['jmjap_test_home_url'] = 'http://example.com';
		update_option(
			'jwt_auth_pro_settings',
			array(
				'passkeys_enabled' => 1,
				'passkey_rp_id'    => 'example.com',
				'passkey_origins'  => 'http://example.com',
			)
		);
		$error = JuanMa_JWT_Passkey_Config::configuration_error();
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'passkey_insecure_origin', $error->get_error_code() );

		update_option(
			'jwt_auth_pro_settings',
			array(
				'passkeys_enabled' => 1,
				'passkey_rp_id'    => 'localhost',
				'passkey_origins'  => 'http://localhost:8888',
			)
		);
		$this->assertNull( JuanMa_JWT_Passkey_Config::configuration_error() );
		$this->assertSame( 'localhost', JuanMa_JWT_Passkey_Config::rp_id() );
		$this->assertContains( 'http://localhost:8888', JuanMa_JWT_Passkey_Config::origins() );
		unset( $GLOBALS['jmjap_test_home_url'] );
	}

	/**
	 * An invalid saved RP ID is rejected and the previous value is kept.
	 */
	public function testSettingsRejectAnInvalidRelyingPartyId(): void {
		$this->assertTrue( class_exists( 'JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Admin\BaseAdminSettings' ) );
		if ( ! class_exists( '\JM_JWTAuthPro\JuanMa_JWT_Auth_Pro_Admin_Settings' ) ) {
			require_once jmjap_tests_plugin_file( 'includes/class-jwt-auth-pro-admin-settings.php' );
		}

		update_option(
			'jwt_auth_pro_settings',
			array(
				'secret_key'    => 'stored-secret-value-that-is-at-least-32-chars',
				'passkey_rp_id' => 'example.com',
			)
		);
		$admin  = new JM_JWTAuthPro\JuanMa_JWT_Auth_Pro_Admin_Settings();
		$saved  = $admin->sanitize_jwt_settings(
			array(
				'secret_key'    => 'stored-secret-value-that-is-at-least-32-chars',
				'passkey_rp_id' => 'https://example.com/path',
				'passkeys_enabled' => '1',
				'passkey_origins'  => "https://example.com\nnot a url",
			)
		);

		$this->assertSame( 'example.com', $saved['passkey_rp_id'] );
		$this->assertSame( 1, $saved['passkeys_enabled'] );
		$this->assertSame( 'https://example.com', $saved['passkey_origins'] );
		$this->assertNotEmpty( $GLOBALS['jmjap_test_settings_errors'] );
	}

	/**
	 * Registration and usernameless login issue the same token envelope as a password login.
	 */
	public function testDiscoverableLoginIssuesThePasswordTokenResponse(): void {
		$client   = new JMJAP_Passkey_Client( 'example.com', 'https://example.com' );
		$options  = $this->passkeys->begin_registration( 7 );
		$this->assertIsArray( $options );
		$this->assertArrayHasKey( 'publicKey', $options );
		$this->assertSame( 'example.com', $options['publicKey']['rp']['id'] );
		$this->assertSame( 'required', $options['publicKey']['authenticatorSelection']['residentKey'] );
		$this->assertSame( 'required', $options['publicKey']['authenticatorSelection']['userVerification'] );
		$this->assertSame( 'none', $options['publicKey']['attestation'] );
		$this->assertArrayNotHasKey( 'extensions', $options['publicKey'] );

		$registered = $this->passkeys->finish_registration( 7, $client->register( $options['publicKey']['challenge'], 0, 'Laptop' ) );
		$this->assertIsArray( $registered );
		$this->assertSame( 'Laptop', $registered['name'] );
		$this->assertSame( array( 'internal', 'hybrid' ), $registered['transports'] );
		$this->assertArrayNotHasKey( 'public_key', $registered );

		$auth_options = $this->passkeys->begin_authentication( '' );
		$this->assertIsArray( $auth_options );
		$this->assertArrayNotHasKey( 'allowCredentials', $auth_options['publicKey'] );

		$handle   = JuanMa_JWT_Passkey_Codec::base64url_decode( (string) get_user_meta( 7, JuanMa_JWT_Passkey_Config::USER_HANDLE_META, true ) );
		$response = $this->passkeys->finish_authentication( $client->authenticate( $auth_options['publicKey']['challenge'], 1, $handle ) );
		$this->assertInstanceOf( WP_REST_Response::class, $response );

		$direct = ( new JuanMa_JWT_Auth_Pro() )->issue_session_for_user( $this->user );
		$data   = $response->get_data();
		$again  = $direct->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertSame( 'Authentication successful', $data['message'] );
		$this->assertSame( array_keys( $again['data'] ), array_keys( $data['data'] ) );
		$this->assertSame( 'Bearer', $data['data']['token_type'] );
		$this->assertSame( 7, $data['data']['user']['id'] );
		$this->assertNotEmpty( $data['data']['access_token'] );

		$claims = wp_auth_jwt_decode( $data['data']['access_token'], JMJAP_SECRET );
		$this->assertSame( 'wp-rest-auth-jwt', $claims['iss'] );
		$this->assertSame( '7', $claims['sub'] );
		$this->assertSame( array( 'subscriber' ), $claims['roles'] );
	}

	/**
	 * Username-first login lists that user's credential and rejects someone else's.
	 */
	public function testUsernameFirstLoginBindsTheChallengeToTheUser(): void {
		$ada   = new JMJAP_Passkey_Client( 'example.com', 'https://example.com' );
		$grace = new JMJAP_Passkey_Client( 'example.com', 'https://example.com' );
		$this->register_client( $ada, 7 );

		$other               = new stdClass();
		$other->ID           = 8;
		$other->user_login   = 'grace';
		$other->user_email   = 'grace@example.com';
		$other->display_name = 'Grace';
		$other->roles        = array( 'subscriber' );
		$GLOBALS['jmjap_test_users'][] = $other;
		$this->register_client( $grace, 8 );

		$options = $this->passkeys->begin_authentication( 'ada@example.com' );
		$this->assertIsArray( $options );
		$this->assertCount( 1, $options['publicKey']['allowCredentials'] );
		$this->assertSame( $ada->credential_id(), $options['publicKey']['allowCredentials'][0]['id'] );
		$this->assertContains( 'hybrid', $options['publicKey']['allowCredentials'][0]['transports'] );

		$rejected = $this->passkeys->finish_authentication( $grace->authenticate( $options['publicKey']['challenge'], 1 ) );
		$this->assertInstanceOf( WP_Error::class, $rejected );
		$this->assertSame( 'invalid_credentials', $rejected->get_error_code() );
		$this->assertSame( 403, $rejected->get_error_data()['status'] );

		$unknown = $this->passkeys->begin_authentication( 'nobody' );
		$this->assertIsArray( $unknown );
		$this->assertArrayNotHasKey( 'allowCredentials', $unknown['publicKey'] );
		$unknown_result = $this->passkeys->finish_authentication( $ada->authenticate( $unknown['publicKey']['challenge'], 2 ) );
		$this->assertInstanceOf( WP_Error::class, $unknown_result );
		$this->assertSame( 'invalid_credentials', $unknown_result->get_error_code() );
	}

	/**
	 * A challenge is single-use, short-lived, and bound to one ceremony.
	 */
	public function testChallengeIsSingleUseAndCeremonyBound(): void {
		$client  = new JMJAP_Passkey_Client( 'example.com', 'https://example.com' );
		$options = $this->passkeys->begin_registration( 7 );
		$payload = $client->register( $options['publicKey']['challenge'] );

		$auth = $this->passkeys->finish_authentication( $payload );
		$this->assertInstanceOf( WP_Error::class, $auth );
		$this->assertSame( 'invalid_passkey', $auth->get_error_code() );

		$registered = $this->passkeys->finish_registration( 7, $payload );
		$this->assertIsArray( $registered );
		$again = $this->passkeys->finish_registration( 7, $payload );
		$this->assertInstanceOf( WP_Error::class, $again );
		$this->assertSame( 'passkey_challenge', $again->get_error_code() );

		$login          = $this->passkeys->begin_authentication( '' );
		$wrong_ceremony = $this->passkeys->finish_registration( 7, $client->register( $login['publicKey']['challenge'] ) );
		$this->assertInstanceOf( WP_Error::class, $wrong_ceremony );
		$this->assertSame( 'passkey_challenge', $wrong_ceremony->get_error_code() );

		$assertion = $client->authenticate( $login['publicKey']['challenge'], 1 );
		$this->assertInstanceOf( WP_REST_Response::class, $this->passkeys->finish_authentication( $assertion ) );
		$replay = $this->passkeys->finish_authentication( $assertion );
		$this->assertInstanceOf( WP_Error::class, $replay );
		$this->assertSame( 'passkey_challenge', $replay->get_error_code() );

		$expired = $this->passkeys->begin_authentication( '' );
		$this->challenges->expire_all();
		$stale = $this->passkeys->finish_authentication( $client->authenticate( $expired['publicKey']['challenge'], 2 ) );
		$this->assertInstanceOf( WP_Error::class, $stale );
		$this->assertSame( 'passkey_challenge', $stale->get_error_code() );
	}

	/**
	 * A repeated sign count is rejected. A zero counter, used by synced passkeys, is not.
	 */
	public function testSignCountCloneCheckAllowsZeroCounters(): void {
		$client = new JMJAP_Passkey_Client( 'example.com', 'https://example.com' );
		$this->register_client( $client, 7 );

		$first = $this->authenticate_count( $client, 1 );
		$this->assertInstanceOf( WP_REST_Response::class, $first );
		$cloned = $this->authenticate_count( $client, 1 );
		$this->assertInstanceOf( WP_Error::class, $cloned );
		$this->assertSame( 'invalid_credentials', $cloned->get_error_code() );
		$next = $this->authenticate_count( $client, 2 );
		$this->assertInstanceOf( WP_REST_Response::class, $next );

		$synced = new JMJAP_Passkey_Client( 'example.com', 'https://example.com' );
		$this->register_client( $synced, 7 );
		$this->assertInstanceOf( WP_REST_Response::class, $this->authenticate_count( $synced, 0 ) );
		$this->assertInstanceOf( WP_REST_Response::class, $this->authenticate_count( $synced, 0 ) );
	}

	/**
	 * The wrong origin is rejected, and a mismatched user handle is rejected.
	 */
	public function testOriginAndUserHandleAreChecked(): void {
		$client = new JMJAP_Passkey_Client( 'example.com', 'https://example.com' );
		$this->register_client( $client, 7 );

		$options = $this->passkeys->begin_authentication( 'ada' );
		$bad     = $this->passkeys->finish_authentication(
			$client->authenticate( $options['publicKey']['challenge'], 1, null, 'https://evil.example' )
		);
		$this->assertInstanceOf( WP_Error::class, $bad );
		$this->assertSame( 'passkey_origin', $bad->get_error_code() );

		$options = $this->passkeys->begin_authentication( '' );
		$handle  = $this->passkeys->finish_authentication(
			$client->authenticate( $options['publicKey']['challenge'], 1, random_bytes( 32 ) )
		);
		$this->assertInstanceOf( WP_Error::class, $handle );
		$this->assertSame( 'invalid_credentials', $handle->get_error_code() );
	}

	/**
	 * The owner can list, rename, and revoke. Another user cannot.
	 */
	public function testOwnerCanListRenameAndRevoke(): void {
		$client = new JMJAP_Passkey_Client( 'example.com', 'https://example.com' );
		$saved  = $this->register_client( $client, 7, 'Office key' );
		$this->assertSame( 'Office key', $saved['name'] );

		$renamed = $this->passkeys->rename_credential( 7, (int) $saved['id'], 'Phone' );
		$this->assertIsArray( $renamed );
		$this->assertSame( 'Phone', $renamed['name'] );
		$this->assertInstanceOf( WP_Error::class, $this->passkeys->rename_credential( 8, (int) $saved['id'], 'Stolen' ) );
		$this->assertInstanceOf( WP_Error::class, $this->passkeys->rename_credential( 7, (int) $saved['id'], '   ' ) );

		$GLOBALS['jmjap_test_current_user_id'] = 7;
		$listed                             = $this->passkeys->rest_list( new WP_REST_Request() );
		$this->assertSame( 'Phone', $listed->get_data()['data']['passkeys'][0]['name'] );

		$this->assertInstanceOf( WP_Error::class, $this->passkeys->delete_credential( 8, (int) $saved['id'] ) );
		$this->assertTrue( true === $this->passkeys->delete_credential( 7, (int) $saved['id'] ) );
		$gone = $this->authenticate_count( $client, 1 );
		$this->assertInstanceOf( WP_Error::class, $gone );
		$this->assertSame( 'invalid_credentials', $gone->get_error_code() );
	}

	/**
	 * The prefixed WebAuthn library is the one the ceremony loads.
	 */
	public function testPrefixedWebAuthnLibraryIsLoadable(): void {
		$this->assertTrue( class_exists( 'JuanmaJwtAuthPro\Vendor\Webauthn\AuthenticatorAttestationResponseValidator' ) );
		$this->assertTrue( class_exists( 'JuanmaJwtAuthPro\Vendor\Symfony\Component\Uid\Uuid' ) );
		$this->assertFalse( class_exists( 'Webauthn\AuthenticatorAttestationResponseValidator' ) );
		$this->assertFalse( class_exists( 'Symfony\Component\Uid\Uuid' ) );
		$this->assertFalse( class_exists( 'lbuchs\WebAuthn\WebAuthn' ) );
	}

	/**
	 * Login does not open a WordPress cookie session, and a revoked passkey cannot sign in.
	 */
	public function testPasskeyLoginDoesNotSetAWordPressAuthCookieAndRejectsRevokedKeys(): void {
		$GLOBALS['jmjap_auth_cookie_calls'] = 0;
		$client                             = new JMJAP_Passkey_Client( 'example.com', 'https://example.com' );
		$saved                              = $this->register_client( $client, 7 );
		$this->assertInstanceOf( WP_REST_Response::class, $this->authenticate_count( $client, 1 ) );
		$this->assertSame( 0, $GLOBALS['jmjap_auth_cookie_calls'] );

		$this->assertTrue( true === $this->passkeys->delete_credential( 7, (int) $saved['id'] ) );
		$revoked = $this->authenticate_count( $client, 2 );
		$this->assertInstanceOf( WP_Error::class, $revoked );
		$this->assertSame( 'invalid_credentials', $revoked->get_error_code() );
		$this->assertSame( 0, $GLOBALS['jmjap_auth_cookie_calls'] );
	}

	/**
	 * Rotation keeps the sign-in method and passkey id from the current row.
	 */
	public function testRefreshRotationPreservesPasskeyMetadata(): void {
		$meta = JuanMa_JWT_Auth_Pro::preserved_session_meta(
			array(
				'auth_method' => 'passkey',
				'passkey_id'  => '15',
				'user_agent'  => 'ignore-me',
			)
		);
		$this->assertSame(
			array(
				'auth_method' => 'passkey',
				'passkey_id'  => 15,
			),
			$meta
		);
		$this->assertSame(
			array( 'auth_method' => 'password' ),
			JuanMa_JWT_Auth_Pro::preserved_session_meta( array( 'auth_method' => 'password' ) )
		);
	}

	/**
	 * The attempt counter stops the next ceremony after the cap.
	 */
	public function testLoginIsRateLimited(): void {
		$this->passkeys = new JuanMa_JWT_Passkeys(
			new JuanMa_JWT_Auth_Pro(),
			$this->credentials,
			$this->challenges,
			null,
			new JMJAP_Memory_Rate_Limiter( 1, 300 )
		);
		$first = $this->passkeys->begin_authentication( '' );
		$this->assertIsArray( $first );
		$second = $this->passkeys->begin_authentication( '' );
		$this->assertInstanceOf( WP_Error::class, $second );
		$this->assertSame( 'passkey_rate_limited', $second->get_error_code() );
		$this->assertSame( 429, $second->get_error_data()['status'] );
	}

	/**
	 * Register and return the public summary.
	 *
	 * @param JMJAP_Passkey_Client $client  Authenticator.
	 * @param int                  $user_id Owner.
	 * @param string               $name    Name.
	 * @return array<string, mixed>
	 */
	private function register_client( JMJAP_Passkey_Client $client, $user_id, $name = 'Laptop' ) {
		$options = $this->passkeys->begin_registration( $user_id );
		$this->assertIsArray( $options );
		$result = $this->passkeys->finish_registration( $user_id, $client->register( $options['publicKey']['challenge'], 0, $name ) );
		$this->assertIsArray( $result );
		return $result;
	}

	/**
	 * One authentication assertion at a sign count.
	 *
	 * @param JMJAP_Passkey_Client $client     Authenticator.
	 * @param int                  $sign_count Counter.
	 * @return WP_REST_Response|WP_Error
	 */
	private function authenticate_count( JMJAP_Passkey_Client $client, $sign_count ) {
		$options = $this->passkeys->begin_authentication( '' );
		$this->assertIsArray( $options );
		return $this->passkeys->finish_authentication( $client->authenticate( $options['publicKey']['challenge'], $sign_count ) );
	}
}
