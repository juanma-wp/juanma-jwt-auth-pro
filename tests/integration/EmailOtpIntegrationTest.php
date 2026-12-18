<?php
/**
 * Email OTP against the WordPress test database.
 *
 * @package JM_JWTAuthPro
 */

/**
 * Schema, single-use consume, and REST sign-in.
 */
class EmailOtpIntegrationTest extends WP_UnitTestCase {

	/**
	 * Previous JWT settings.
	 *
	 * @var mixed
	 */
	private $previous_settings;

	/**
	 * Install the OTP tables and turn the feature on.
	 */
	public function setUp(): void {
		parent::setUp();

		JuanMa_JWT_Email_Otp_Schema::install();
		$this->previous_settings = get_option( 'jwt_auth_pro_settings', array() );
		$settings                = is_array( $this->previous_settings ) ? $this->previous_settings : array();
		$settings['email_otp_enabled'] = 1;
		$settings['email_otp_ttl']     = 600;
		$settings['email_otp_length']  = 6;
		$settings['disable_password_login'] = 0;
		update_option( 'jwt_auth_pro_settings', $settings );

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	/**
	 * Restore settings and the REST server.
	 */
	public function tearDown(): void {
		remove_all_filters( 'juanma_jwt_auth_pro_send_otp' );
		if ( is_array( $this->previous_settings ) ) {
			update_option( 'jwt_auth_pro_settings', $this->previous_settings );
		} else {
			delete_option( 'jwt_auth_pro_settings' );
		}

		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tearDown();
	}

	/**
	 * The activation schema has the hashed-code columns.
	 */
	public function test_schema_creates_email_otp_tables(): void {
		global $wpdb;

		$otps   = $wpdb->prefix . 'jmjap_email_otps';
		$limits = $wpdb->prefix . 'jmjap_email_otp_limits';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( $otps, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $otps ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( $limits, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $limits ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$columns = $wpdb->get_col( "DESCRIBE `{$otps}`", 0 );
		$this->assertContains( 'code_hash', $columns );
		$this->assertContains( 'consumed_at', $columns );
		$this->assertContains( 'attempts', $columns );
		$this->assertNotContains( 'code', $columns );
	}

	/**
	 * A second consume of the same row updates nothing.
	 */
	public function test_consume_is_atomic_in_mysql(): void {
		$store = new JuanMa_JWT_Email_Otp_Sql_Store();
		$hash  = str_repeat( 'ab', 32 );
		$now   = time();
		$id    = $store->insert( 42, $hash, $hash, $now + 600, $now );
		$this->assertGreaterThan( 0, $id );
		$this->assertTrue( $store->consume( $id, $now, 5 ) );
		$this->assertFalse( $store->consume( $id, $now, 5 ) );
		$this->assertNull( $store->find_active( 42 ) );
	}

	/**
	 * REST request and verify issue a token, and the code cannot be reused.
	 */
	public function test_rest_email_otp_signs_in_once(): void {
		$user_id = self::factory()->user->create(
			array(
				'user_login' => 'otpada',
				'user_email' => 'otpada@example.com',
				'role'       => 'subscriber',
			)
		);
		$code    = '';
		add_filter(
			'juanma_jwt_auth_pro_send_otp',
			static function ( $sent, $user, $plain ) use ( &$code ) {
				unset( $sent, $user );
				$code = $plain;
				return true;
			},
			10,
			3
		);

		$requested = $this->dispatch(
			'/jwt/v1/otp/request',
			array(
				'email' => 'otpada@example.com',
			)
		);
		$this->assertSame( 200, $requested->get_status() );
		$data = $requested->get_data();
		$this->assertTrue( $data['data']['sent'] );
		$this->assertSame( 1, preg_match( '/^\d{6}$/', $code ) );

		$verified = $this->dispatch(
			'/jwt/v1/otp/verify',
			array(
				'email' => 'otpada@example.com',
				'code'  => $code,
			)
		);
		$this->assertSame( 200, $verified->get_status() );
		$body = $verified->get_data();
		$this->assertSame( 'Authentication successful', $body['message'] );
		$this->assertSame( $user_id, $body['data']['user']['id'] );
		$this->assertNotEmpty( $body['data']['access_token'] );

		$reused = $this->dispatch(
			'/jwt/v1/otp/verify',
			array(
				'email' => 'otpada@example.com',
				'code'  => $code,
			)
		);
		$this->assertSame( 401, $reused->get_status() );
		$this->assertSame( 'invalid_otp', $reused->get_data()['code'] );

		$unknown = $this->dispatch(
			'/jwt/v1/otp/request',
			array(
				'email' => 'missing@example.com',
			)
		);
		$this->assertSame( 200, $unknown->get_status() );
		$this->assertSame( $data['data'], $unknown->get_data()['data'] );
	}

	/**
	 * Disabling password login rejects /token and still allows an email code.
	 */
	public function test_password_login_disable_leaves_email_otp_working(): void {
		$settings = get_option( 'jwt_auth_pro_settings', array() );
		$settings['disable_password_login'] = 1;
		$settings['email_otp_enabled']      = 1;
		update_option( 'jwt_auth_pro_settings', $settings );

		$user_id = self::factory()->user->create(
			array(
				'user_login' => 'otppass',
				'user_email' => 'otppass@example.com',
				'user_pass'  => 'Normal-Password-9',
				'role'       => 'subscriber',
			)
		);

		$token = new WP_REST_Request( 'POST', '/jwt/v1/token' );
		$token->set_header( 'Content-Type', 'application/json' );
		$token->set_body(
			wp_json_encode(
				array(
					'username' => 'otppass',
					'password' => 'Normal-Password-9',
				)
			)
		);
		$denied = rest_do_request( $token );
		$this->assertSame( 403, $denied->get_status() );
		$this->assertSame( 'password_login_disabled', $denied->get_data()['code'] );

		$code = '';
		add_filter(
			'juanma_jwt_auth_pro_send_otp',
			static function ( $sent, $user, $plain ) use ( &$code ) {
				unset( $sent, $user );
				$code = $plain;
				return true;
			},
			10,
			3
		);
		$this->dispatch(
			'/jwt/v1/otp/request',
			array(
				'email' => 'otppass@example.com',
			)
		);
		$verified = $this->dispatch(
			'/jwt/v1/otp/verify',
			array(
				'email' => 'otppass@example.com',
				'code'  => $code,
			)
		);
		$this->assertSame( 200, $verified->get_status() );
		$this->assertSame( $user_id, $verified->get_data()['data']['user']['id'] );
	}

	/**
	 * POST a JSON body to an OTP route.
	 *
	 * @param string               $route Route.
	 * @param array<string, mixed> $body  JSON object.
	 * @return WP_REST_Response
	 */
	private function dispatch( $route, array $body ) {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		$response = rest_do_request( $request );
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		return $response;
	}
}
