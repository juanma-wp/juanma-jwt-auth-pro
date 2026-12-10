<?php
/**
 * Revoking every session of a user invalidates that user's access tokens.
 *
 * Revoking a single session, or logging out, still leaves an issued access
 * token valid until it expires.
 *
 * @package JM_JWTAuthPro
 */

/**
 * Access-token invalidation through the token generation.
 */
class AccessTokenRevokeTest extends WP_UnitTestCase {

	/**
	 * Auth handler.
	 *
	 * @var JuanMa_JWT_Auth_Pro
	 */
	private $auth;

	/**
	 * Create the session table and an auth handler.
	 */
	public function setUp(): void {
		parent::setUp();
		$plugin = new JuanMa_JWT_Auth_Pro_Plugin();
		$plugin->activate();
		$this->auth = new JuanMa_JWT_Auth_Pro();
	}

	/**
	 * Drop filters added by a test.
	 */
	public function tearDown(): void {
		remove_all_filters( 'juanma_jwt_auth_pro_revoke_access_tokens' );
		parent::tearDown();
	}

	/**
	 * Tokens issued before the update have no generation claim and keep working
	 * until the user's first revocation.
	 */
	public function testLegacyTokenWorksUntilFirstRevocation(): void {
		$user_id = $this->create_user( 'legacy' );
		// Creating a user sets a password, which already stores a generation.
		delete_user_meta( $user_id, JuanMa_JWT_Auth_Pro::TOKEN_GENERATION_META );
		$token = $this->auth->generate_access_token( $user_id );

		$this->assertArrayNotHasKey( JuanMa_JWT_Auth_Pro::TOKEN_GENERATION_CLAIM, $this->payload( $token ) );
		$this->assertInstanceOf( WP_User::class, $this->auth->authenticate_bearer( $token ) );

		$this->auth->revoke_all_sessions( $user_id );
		$this->assert_revoked( $this->auth->authenticate_bearer( $token ) );
	}

	/**
	 * Revoking all sessions rejects older tokens and accepts the next login.
	 */
	public function testRevokeAllSessionsInvalidatesIssuedAccessTokens(): void {
		$user_id = $this->create_user( 'revokeall' );
		$before  = $this->auth->generate_access_token( $user_id );
		$this->assertInstanceOf( WP_User::class, $this->auth->authenticate_bearer( $before ) );

		$this->auth->revoke_all_sessions( $user_id );

		$this->assert_revoked( $this->auth->authenticate_bearer( $before ) );

		// Same second as the revocation: the new token still works.
		$after = $this->auth->generate_access_token( $user_id );
		$this->assertInstanceOf( WP_User::class, $this->auth->authenticate_bearer( $after ) );

		$this->auth->revoke_all_sessions( $user_id );
		$this->assert_revoked( $this->auth->authenticate_bearer( $after ) );
	}

	/**
	 * Only the revoked user's tokens stop working.
	 */
	public function testRevokeAllSessionsLeavesOtherUsersAlone(): void {
		$revoked = $this->create_user( 'revoked' );
		$other   = $this->create_user( 'bystander' );
		$token   = $this->auth->generate_access_token( $other );

		$this->auth->revoke_all_sessions( $revoked );

		$this->assertInstanceOf( WP_User::class, $this->auth->authenticate_bearer( $token ) );
	}

	/**
	 * DELETE /jwt/v1/sessions invalidates the caller's access tokens.
	 */
	public function testRestRevokeAllInvalidatesAccessTokens(): void {
		$user_id = $this->create_user( 'restrevoke' );
		$token   = $this->auth->generate_access_token( $user_id );

		wp_set_current_user( $user_id );
		$this->auth->register_routes();
		$response = rest_do_request( new WP_REST_Request( 'DELETE', '/jwt/v1/sessions' ) );
		$this->assertSame( 204, $response->get_status() );

		$this->assert_revoked( $this->auth->authenticate_bearer( $token ) );
	}

	/**
	 * A password change invalidates the user's access tokens.
	 */
	public function testPasswordChangeInvalidatesAccessTokens(): void {
		$user_id = $this->create_user( 'pwchange' );
		$token   = $this->auth->generate_access_token( $user_id );

		wp_set_password( 'Another-pass-67890', $user_id );

		$this->assert_revoked( $this->auth->authenticate_bearer( $token ) );
	}

	/**
	 * Revoking one session leaves the access token valid until it expires.
	 */
	public function testRevokingOneSessionKeepsAccessToken(): void {
		$user_id = $this->create_user( 'onesession' );
		$refresh = wp_auth_jwt_generate_token( 64 );
		$this->assertTrue( $this->auth->store_refresh_token( $user_id, $refresh, time() + 3600 ) );
		$token = $this->auth->generate_access_token( $user_id );

		$sessions = $this->auth->list_active_sessions( 1, 20, $user_id );
		$this->assertTrue( $this->auth->revoke_active_session( (int) $sessions['items'][0]['id'], $user_id ) );

		$this->assertInstanceOf( WP_User::class, $this->auth->authenticate_bearer( $token ) );
	}

	/**
	 * The filter keeps the previous behavior.
	 */
	public function testFilterKeepsAccessTokensValid(): void {
		add_filter( 'juanma_jwt_auth_pro_revoke_access_tokens', '__return_false' );
		$user_id = $this->create_user( 'filtered' );
		$token   = $this->auth->generate_access_token( $user_id );

		$this->auth->revoke_all_sessions( $user_id );

		$this->assertInstanceOf( WP_User::class, $this->auth->authenticate_bearer( $token ) );
	}

	/**
	 * Extra claims cannot set the generation.
	 */
	public function testExtraClaimsCannotSetGeneration(): void {
		$user_id = $this->create_user( 'forged' );
		$this->auth->revoke_all_sessions( $user_id );
		$current = (string) get_user_meta( $user_id, JuanMa_JWT_Auth_Pro::TOKEN_GENERATION_META, true );

		$token = $this->auth->generate_access_token( $user_id, array( JuanMa_JWT_Auth_Pro::TOKEN_GENERATION_CLAIM => 'forged' ) );

		$this->assertSame( $current, $this->payload( $token )[ JuanMa_JWT_Auth_Pro::TOKEN_GENERATION_CLAIM ] );
	}

	/**
	 * Create a subscriber.
	 *
	 * @param string $login Login name.
	 * @return int User ID.
	 */
	private function create_user( string $login ): int {
		return $this->factory()->user->create(
			array(
				'user_login' => $login,
				'user_pass'  => 'Session-pass-12345',
				'role'       => 'subscriber',
			)
		);
	}

	/**
	 * Decoded payload of a token signed with the configured secret.
	 *
	 * @param string $token JWT.
	 * @return array Payload.
	 */
	private function payload( string $token ): array {
		$payload = wp_auth_jwt_decode( $token, wp_auth_jwt_configured_secret() );
		$this->assertIsArray( $payload );
		return $payload;
	}

	/**
	 * Assert a 401 token_revoked error.
	 *
	 * @param mixed $result authenticate_bearer() result.
	 */
	private function assert_revoked( $result ): void {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'token_revoked', $result->get_error_code() );
		$this->assertSame( 401, $result->get_error_data()['status'] );
	}
}
