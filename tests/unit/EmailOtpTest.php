<?php
/**
 * Email OTP sign-in, rate limits, and password-login disable.
 *
 * @package JM_JWTAuthPro
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/EmailOtpWpdb.php';

/**
 * Unit tests for passwordless email codes.
 */
class EmailOtpTest extends TestCase {

	/**
	 * Fixed clock.
	 *
	 * @var int
	 */
	private $now = 1700000000;

	/**
	 * OTP service.
	 *
	 * @var JuanMa_JWT_Email_Otp
	 */
	private $otp;

	/**
	 * SQL double.
	 *
	 * @var JMJAP_Email_Otp_Wpdb
	 */
	private $db;

	/**
	 * Subscriber who may receive a code.
	 *
	 * @var object
	 */
	private $user;

	/**
	 * Enable email OTP for ada@example.com and point $wpdb at the SQL double.
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->db            = new JMJAP_Email_Otp_Wpdb();
		$GLOBALS['wpdb']     = $this->db;
		$GLOBALS['jmjap_mail'] = array();
		unset( $GLOBALS['jmjap_mail_result'] );

		update_option(
			'jwt_auth_pro_settings',
			array(
				'email_otp_enabled' => 1,
				'email_otp_ttl'     => 600,
				'email_otp_length'  => 6,
			)
		);

		$this->user               = new stdClass();
		$this->user->ID           = 7;
		$this->user->user_login   = 'ada';
		$this->user->user_email   = 'ada@example.com';
		$this->user->display_name = 'Ada Lovelace';
		$this->user->roles        = array( 'subscriber' );
		$GLOBALS['jmjap_test_users'] = array( $this->user );
		$GLOBALS['jmjap_auth_cookie_calls'] = 0;

		$this->otp = $this->make_otp();
	}

	/**
	 * Restore the stub database and the filters this file adds.
	 */
	protected function tearDown(): void {
		$GLOBALS['wpdb'] = new wpdb();
		delete_option( 'jwt_auth_pro_settings' );
		unset( $GLOBALS['jmjap_test_users'], $GLOBALS['jmjap_mail'], $GLOBALS['jmjap_mail_result'], $GLOBALS['jmjap_user_caps'] );
		unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_REAL_IP'], $_SERVER['HTTP_CLIENT_IP'] );
		$filters = array(
			'juanma_jwt_auth_pro_email_otp_enabled',
			'juanma_jwt_auth_pro_email_otp_ttl',
			'juanma_jwt_auth_pro_email_otp_length',
			'juanma_jwt_auth_pro_email_otp_user_allowed',
			'juanma_jwt_auth_pro_email_otp_subject',
			'juanma_jwt_auth_pro_email_otp_body',
			'juanma_jwt_auth_pro_send_otp',
			'juanma_jwt_auth_pro_disable_password_login',
			'juanma_jwt_auth_pro_email_otp_request_ip_limit',
			'juanma_jwt_auth_pro_email_otp_request_email_limit',
			'juanma_jwt_auth_pro_email_otp_verify_ip_limit',
			'juanma_jwt_auth_pro_email_otp_verify_email_limit',
			'juanma_jwt_auth_pro_email_otp_rate_window',
			'juanma_jwt_auth_pro_email_otp_resend_cooldown',
			'juanma_jwt_auth_pro_email_otp_max_attempts',
		);
		foreach ( $filters as $filter ) {
			remove_all_filters( $filter );
		}
		parent::tearDown();
	}

	/**
	 * Email OTP stays off until an admin enables it.
	 */
	public function testEmailOtpIsDisabledByDefault(): void {
		delete_option( 'jwt_auth_pro_settings' );
		$result = $this->otp->request_code( 'ada@example.com' );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'email_otp_disabled', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
		$this->assertSame( array(), $GLOBALS['jmjap_mail'] );
	}

	/**
	 * A code signs the user in with the same envelope as a password login, once.
	 */
	public function testVerifyIssuesThePasswordTokenResponseOnce(): void {
		$sent = $this->otp->request_code( 'ada@example.com' );
		$this->assertInstanceOf( WP_REST_Response::class, $sent );
		$this->assertTrue( $sent->get_data()['success'] );
		$this->assertTrue( $sent->get_data()['data']['sent'] );
		$this->assertSame( 'If an account can use email sign-in, a code is on its way', $sent->get_data()['message'] );

		$code = $this->last_code();
		$this->assertSame( 1, preg_match( '/^\d{6}$/', $code ) );
		$this->assertStringNotContainsString( $code, (string) wp_json_encode( $sent->get_data() ) );
		$this->code_is_stored_only_as_hmac( $code );

		$response = $this->otp->verify_code( 'Ada@Example.com', $code );
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$direct = ( new JuanMa_JWT_Auth_Pro() )->issue_session_for_user( $this->user );
		$data   = $response->get_data();
		$again  = $direct->get_data();
		$this->assertSame( 'Authentication successful', $data['message'] );
		$this->assertSame( array_keys( $again['data'] ), array_keys( $data['data'] ) );
		$this->assertSame( 'Bearer', $data['data']['token_type'] );
		$this->assertSame( 7, $data['data']['user']['id'] );
		$this->assertSame( 0, $GLOBALS['jmjap_auth_cookie_calls'] );

		$reuse = $this->otp->verify_code( 'ada@example.com', $code );
		$this->assertInstanceOf( WP_Error::class, $reuse );
		$this->assertSame( 'invalid_otp', $reuse->get_error_code() );
		$this->assertSame( 401, $reuse->get_error_data()['status'] );
		$this->assertNotEmpty( $this->queries_containing( 'consumed_at IS NULL AND expires_at >=' ) );
	}

	/**
	 * Two consume calls cannot both succeed, even after both have read the row.
	 */
	public function testConsumeIsSingleUseInSql(): void {
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$rows = array_values( $this->db->otp_rows() );
		$this->assertCount( 1, $rows );

		$store = new JuanMa_JWT_Email_Otp_Sql_Store();
		$this->assertTrue( $store->consume( (int) $rows[0]['id'], $this->now, 5 ) );
		$this->assertFalse( $store->consume( (int) $rows[0]['id'], $this->now, 5 ) );
		$this->assertNull( $store->find_active( 7 ) );
	}

	/**
	 * Unknown, disallowed, and real addresses share one response. Only the real one is mailed.
	 */
	public function testRequestDoesNotRevealWhetherTheAccountExists(): void {
		$editor               = new stdClass();
		$editor->ID           = 8;
		$editor->user_login   = 'ed';
		$editor->user_email   = 'ed@example.com';
		$editor->display_name = 'Ed';
		$editor->roles        = array( 'editor' );
		$GLOBALS['jmjap_test_users'][] = $editor;

		add_filter(
			'juanma_jwt_auth_pro_email_otp_user_allowed',
			static function ( $allowed, $user ) {
				unset( $allowed );
				$roles = isset( $user->roles ) ? (array) $user->roles : array();
				return in_array( 'subscriber', $roles, true );
			},
			10,
			2
		);

		$unknown = $this->otp->request_code( 'nobody@example.com' );
		$blocked = $this->otp->request_code( 'ed@example.com' );
		$allowed = $this->otp->request_code( 'ada@example.com' );

		$this->assertInstanceOf( WP_REST_Response::class, $unknown );
		$this->assertSame( $unknown->get_data(), $blocked->get_data() );
		$this->assertSame( $unknown->get_data(), $allowed->get_data() );
		$this->assertSame( 200, $unknown->get_status() );
		$this->assertCount( 1, $GLOBALS['jmjap_mail'] );
		$this->assertSame( 'ada@example.com', $GLOBALS['jmjap_mail'][0]['to'] );

		$blocked_verify = $this->otp->verify_code( 'ed@example.com', '123456' );
		$missing_verify = $this->otp->verify_code( 'nobody@example.com', '123456' );
		$this->assertInstanceOf( WP_Error::class, $blocked_verify );
		$this->assertSame( 'invalid_otp', $blocked_verify->get_error_code() );
		$this->assertSame( $blocked_verify->get_error_code(), $missing_verify->get_error_code() );
		$this->assertSame( $blocked_verify->get_error_message(), $missing_verify->get_error_message() );
		$this->assertSame( 401, $blocked_verify->get_error_data()['status'] );
	}

	/**
	 * A malformed address is rejected before a code is stored.
	 */
	public function testMalformedEmailIsRejected(): void {
		$result = $this->otp->request_code( 'not-an-email' );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'invalid_email', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertSame( array(), $this->db->otp_rows() );
		$this->assertSame( array(), $GLOBALS['jmjap_mail'] );
	}

	/**
	 * The fifth wrong code invalidates the row. Four wrong codes do not.
	 */
	public function testFifthFailureInvalidatesTheCode(): void {
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$code = $this->last_code();

		for ( $attempt = 1; $attempt <= 4; $attempt++ ) {
			$wrong = $this->otp->verify_code( 'ada@example.com', '000000' );
			$this->assertInstanceOf( WP_Error::class, $wrong );
			$this->assertSame( 'invalid_otp', $wrong->get_error_code() );
		}

		$ok = $this->otp->verify_code( 'ada@example.com', $code );
		$this->assertInstanceOf( WP_REST_Response::class, $ok );

		$this->db = new JMJAP_Email_Otp_Wpdb();
		$GLOBALS['wpdb'] = $this->db;
		$this->otp = $this->make_otp();
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$code = $this->last_code();
		for ( $attempt = 1; $attempt <= 5; $attempt++ ) {
			$this->assertInstanceOf( WP_Error::class, $this->otp->verify_code( 'ada@example.com', '111111' ) );
		}

		$rows = array_values( $this->db->otp_rows() );
		$this->assertNotNull( $rows[0]['consumed_at'] );
		$this->assertSame( 5, (int) $rows[0]['attempts'] );
		$after = $this->otp->verify_code( 'ada@example.com', $code );
		$this->assertInstanceOf( WP_Error::class, $after );
		$this->assertSame( 'invalid_otp', $after->get_error_code() );
		$this->assertSame( 'That code is invalid or has expired', $after->get_error_message() );
	}

	/**
	 * A second request inside 60 seconds is refused. After that, the old code dies.
	 */
	public function testResendCooldownAndRotation(): void {
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$first = $this->last_code();
		$again = $this->otp->request_code( 'ada@example.com' );
		$this->assertInstanceOf( WP_Error::class, $again );
		$this->assertSame( 'email_otp_rate_limited', $again->get_error_code() );
		$this->assertSame( 429, $again->get_error_data()['status'] );
		$this->assertCount( 1, $GLOBALS['jmjap_mail'] );

		$this->now += 61;
		$resent = $this->otp->request_code( 'ada@example.com' );
		$this->assertInstanceOf( WP_REST_Response::class, $resent );
		$second = $this->last_code();
		$this->assertNotSame( $first, $second );

		$stale = $this->otp->verify_code( 'ada@example.com', $first );
		$this->assertInstanceOf( WP_Error::class, $stale );
		$this->assertSame( 'invalid_otp', $stale->get_error_code() );
		$fresh = $this->otp->verify_code( 'ada@example.com', $second );
		$this->assertInstanceOf( WP_REST_Response::class, $fresh );
	}

	/**
	 * One client cannot keep requesting the same address after its budget is spent.
	 */
	public function testPerEmailRequestLimit(): void {
		add_filter(
			'juanma_jwt_auth_pro_email_otp_request_email_limit',
			static function () {
				return 2;
			}
		);

		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$this->now += 61;
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$this->now += 61;
		$blocked = $this->otp->request_code( 'ada@example.com' );
		$this->assertInstanceOf( WP_Error::class, $blocked );
		$this->assertSame( 'email_otp_rate_limited', $blocked->get_error_code() );
		$this->assertCount( 2, $GLOBALS['jmjap_mail'] );
	}

	/**
	 * Spending one client's address budget does not lock the address out for everyone else.
	 */
	public function testEmailBudgetIsPerClientAddress(): void {
		add_filter(
			'juanma_jwt_auth_pro_email_otp_request_email_limit',
			static function () {
				return 1;
			}
		);
		add_filter(
			'juanma_jwt_auth_pro_email_otp_verify_email_limit',
			static function () {
				return 1;
			}
		);

		$this->set_client_ip( '8.8.8.8' );
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$this->now += 61;
		$same_client = $this->otp->request_code( 'ada@example.com' );
		$this->assertInstanceOf( WP_Error::class, $same_client );
		$this->assertSame( 'email_otp_rate_limited', $same_client->get_error_code() );

		$this->set_client_ip( '1.1.1.1' );
		$other_client = $this->otp->request_code( 'ada@example.com' );
		$this->assertInstanceOf( WP_REST_Response::class, $other_client );

		$first_verify = $this->otp->verify_code( 'ada@example.com', '000000' );
		$this->assertInstanceOf( WP_Error::class, $first_verify );
		$this->assertSame( 'invalid_otp', $first_verify->get_error_code() );
		$second_verify = $this->otp->verify_code( 'ada@example.com', '000000' );
		$this->assertInstanceOf( WP_Error::class, $second_verify );
		$this->assertSame( 'email_otp_rate_limited', $second_verify->get_error_code() );

		$this->set_client_ip( '8.8.4.4' );
		$other_verify = $this->otp->verify_code( 'ada@example.com', '000000' );
		$this->assertInstanceOf( WP_Error::class, $other_verify );
		$this->assertSame( 'invalid_otp', $other_verify->get_error_code() );
	}

	/**
	 * One address cannot spend the whole IP budget; a third address is limited too.
	 */
	public function testPerIpRequestLimitAppliesToUnknownAddresses(): void {
		add_filter(
			'juanma_jwt_auth_pro_email_otp_request_ip_limit',
			static function () {
				return 2;
			}
		);

		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'one@example.com' ) );
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'two@example.com' ) );
		$blocked = $this->otp->request_code( 'three@example.com' );
		$this->assertInstanceOf( WP_Error::class, $blocked );
		$this->assertSame( 'email_otp_rate_limited', $blocked->get_error_code() );
		$this->assertSame( array(), $GLOBALS['jmjap_mail'] );
	}

	/**
	 * Verify calls share an IP cap, including calls that will not match a code.
	 */
	public function testVerifyRateLimit(): void {
		add_filter(
			'juanma_jwt_auth_pro_email_otp_verify_ip_limit',
			static function () {
				return 1;
			}
		);

		$first = $this->otp->verify_code( 'ada@example.com', '000000' );
		$this->assertInstanceOf( WP_Error::class, $first );
		$this->assertSame( 'invalid_otp', $first->get_error_code() );
		$second = $this->otp->verify_code( 'other@example.com', '000000' );
		$this->assertInstanceOf( WP_Error::class, $second );
		$this->assertSame( 'email_otp_rate_limited', $second->get_error_code() );
		$this->assertSame( 429, $second->get_error_data()['status'] );
	}

	/**
	 * An expired code is the same 401 as a wrong code, and it cannot be reused.
	 */
	public function testExpiredCodeIsRejected(): void {
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$code    = $this->last_code();
		$wrong   = $this->otp->verify_code( 'ada@example.com', '999999' );
		$this->now += 601;
		$expired = $this->otp->verify_code( 'ada@example.com', $code );
		$this->assertInstanceOf( WP_Error::class, $wrong );
		$this->assertInstanceOf( WP_Error::class, $expired );
		$this->assertSame( $wrong->get_error_code(), $expired->get_error_code() );
		$this->assertSame( $wrong->get_error_message(), $expired->get_error_message() );
		$this->assertSame( 401, $expired->get_error_data()['status'] );
	}

	/**
	 * Old rows are deleted. A live code is kept.
	 */
	public function testCleanupDropsExpiredAndConsumedRows(): void {
		$store = new JuanMa_JWT_Email_Otp_Sql_Store();
		$hash  = str_repeat( 'ab', 32 );
		$old   = $store->insert( 7, $hash, $hash, $this->now - 90000, $this->now - 90000 );
		$this->assertGreaterThan( 0, $old );
		$store->cleanup( $this->now - DAY_IN_SECONDS );
		$this->assertSame( array(), $this->db->otp_rows() );

		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$this->otp->request_code( 'ada@example.com' );
		$this->assertCount( 1, $this->db->otp_rows() );
	}

	/**
	 * A site can replace wp_mail(), and a failed sender does not leave a usable code.
	 */
	public function testCustomSenderHookReplacesWpMail(): void {
		$captured = '';
		add_filter(
			'juanma_jwt_auth_pro_send_otp',
			static function ( $sent, $user, $code, $subject, $body ) use ( &$captured ) {
				unset( $sent, $user, $subject, $body );
				$captured = $code;
				return true;
			},
			10,
			5
		);
		add_filter(
			'juanma_jwt_auth_pro_email_otp_subject',
			static function () {
				return 'Sign in';
			}
		);

		$sent = $this->otp->request_code( 'ada@example.com' );
		$this->assertInstanceOf( WP_REST_Response::class, $sent );
		$this->assertSame( array(), $GLOBALS['jmjap_mail'] );
		$this->assertSame( 1, preg_match( '/^\d{6}$/', $captured ) );
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->verify_code( 'ada@example.com', $captured ) );

		remove_all_filters( 'juanma_jwt_auth_pro_send_otp' );
		$this->db = new JMJAP_Email_Otp_Wpdb();
		$GLOBALS['wpdb'] = $this->db;
		$this->otp = $this->make_otp();
		add_filter(
			'juanma_jwt_auth_pro_send_otp',
			static function () {
				return false;
			}
		);
		$failed = $this->otp->request_code( 'ada@example.com' );
		$plain  = $this->otp->request_code( 'nobody@example.com' );
		$this->assertInstanceOf( WP_REST_Response::class, $failed );
		$this->assertInstanceOf( WP_REST_Response::class, $plain );
		$this->assertSame( 200, $failed->get_status() );
		$this->assertSame( $plain->get_data(), $failed->get_data() );
		$this->assertTrue( $failed->get_data()['data']['sent'] );
		$this->assertNull( ( new JuanMa_JWT_Email_Otp_Sql_Store() )->find_active( 7 ) );
	}

	/**
	 * Subject and body filters see the code, and the default mail contains it.
	 */
	public function testMailFiltersReceiveTheCode(): void {
		$seen_ttl = 0;
		add_filter(
			'juanma_jwt_auth_pro_email_otp_body',
			static function ( $body, $user, $code, $ttl ) use ( &$seen_ttl ) {
				unset( $body, $user );
				$seen_ttl = $ttl;
				return 'Use ' . $code;
			},
			10,
			4
		);

		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$this->assertSame( 600, $seen_ttl );
		$this->assertSame( 'Your Example sign-in code', $GLOBALS['jmjap_mail'][0]['subject'] );
		$this->assertSame( 'Use ' . $this->last_code(), $GLOBALS['jmjap_mail'][0]['message'] );
	}

	/**
	 * TTL and length are clamped, and an eight-digit code is what gets mailed.
	 */
	public function testTtlAndLengthSettings(): void {
		$this->assertSame( 600, JuanMa_JWT_Email_Otp_Config::ttl() );
		$this->assertSame( 6, JuanMa_JWT_Email_Otp_Config::code_length() );

		add_filter(
			'juanma_jwt_auth_pro_email_otp_ttl',
			static function () {
				return 10;
			}
		);
		add_filter(
			'juanma_jwt_auth_pro_email_otp_length',
			static function () {
				return 8;
			}
		);
		$this->assertSame( 60, JuanMa_JWT_Email_Otp_Config::ttl() );
		$this->assertSame( 8, JuanMa_JWT_Email_Otp_Config::code_length() );

		add_filter(
			'juanma_jwt_auth_pro_email_otp_ttl',
			static function () {
				return 99999;
			},
			11
		);
		$this->assertSame( 900, JuanMa_JWT_Email_Otp_Config::ttl() );

		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$this->assertSame( 1, preg_match( '/^\d{8}$/', $this->last_code() ) );
		$short = $this->otp->verify_code( 'ada@example.com', '123456' );
		$this->assertInstanceOf( WP_Error::class, $short );
		$this->assertSame( 'invalid_otp', $short->get_error_code() );
	}

	/**
	 * Code comparison is constant-time and fails closed without a stored hash.
	 */
	public function testCodesMatchUsesHashEquals(): void {
		$hash = JuanMa_JWT_Email_Otp_Config::hash_code( '123456' );
		$this->assertTrue( JuanMa_JWT_Email_Otp_Config::codes_match( '123456', $hash ) );
		$this->assertFalse( JuanMa_JWT_Email_Otp_Config::codes_match( '123455', $hash ) );
		$this->assertFalse( JuanMa_JWT_Email_Otp_Config::codes_match( '123456', null ) );
		$this->assertFalse( JuanMa_JWT_Email_Otp_Config::codes_match( '123456', 'short' ) );
		$this->assertSame( 64, strlen( $hash ) );
	}

	/**
	 * The row-locked limiter resets after its window and rejects a parallel insert race's extra hit.
	 */
	public function testSqlRateLimiterWindow(): void {
		$limiter = new JuanMa_JWT_Email_Otp_Sql_Rate_Limiter();
		$this->assertTrue( $limiter->allow( 'request|ip|abc', 1, 60, $this->now ) );
		$this->assertFalse( $limiter->allow( 'request|ip|abc', 1, 60, $this->now + 10 ) );
		$this->assertTrue( $limiter->allow( 'request|ip|abc', 1, 60, $this->now + 61 ) );
	}

	/**
	 * Password login on /token can be switched off without blocking OTP, passkeys, or refresh.
	 */
	public function testPasswordLoginCanBeDisabledWithoutBlockingOtherSignIn(): void {
		update_option(
			'jwt_auth_pro_settings',
			array(
				'email_otp_enabled'      => 1,
				'passkeys_enabled'       => 1,
				'passkey_rp_id'          => 'example.com',
				'passkey_origins'        => 'https://example.com',
				'disable_password_login' => 1,
			)
		);

		$request = new WP_REST_Request(
			array(
				'username' => 'ada',
				'password' => 'secret',
			)
		);
		$denied = ( new JuanMa_JWT_Auth_Pro() )->issue_token( $request );
		$this->assertInstanceOf( WP_Error::class, $denied );
		$this->assertSame( 'password_login_disabled', $denied->get_error_code() );
		$this->assertSame( 403, $denied->get_error_data()['status'] );
		$this->assertSame( 'Password sign-in is disabled. Sign in with an email code or a passkey.', $denied->get_error_message() );

		$refresh = ( new JuanMa_JWT_Auth_Pro() )->refresh_access_token( new WP_REST_Request( array() ) );
		$this->assertInstanceOf( WP_Error::class, $refresh );
		$this->assertSame( 'missing_refresh_token', $refresh->get_error_code() );

		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->request_code( 'ada@example.com' ) );
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->verify_code( 'ada@example.com', $this->last_code() ) );

		require_once __DIR__ . '/PasskeyFixture.php';
		$passkeys = new JuanMa_JWT_Passkeys(
			new JuanMa_JWT_Auth_Pro(),
			new JMJAP_Memory_Credentials(),
			new JMJAP_Memory_Challenges(),
			null,
			new JMJAP_Memory_Rate_Limiter( 100, 300 )
		);
		$this->assertIsArray( $passkeys->begin_authentication( '' ) );

		$this->assertSame(
			array( 'auth_method' => 'email_otp' ),
			JuanMa_JWT_Auth_Pro::preserved_session_meta( array( 'auth_method' => 'email_otp' ) )
		);
	}

	/**
	 * Settings clamp the lifetime and length, and warn before a passwordless lockout of the API.
	 */
	public function testSettingsClampAndWarn(): void {
		if ( ! class_exists( '\JM_JWTAuthPro\JuanMa_JWT_Auth_Pro_Admin_Settings' ) ) {
			require_once jmjap_tests_plugin_file( 'includes/class-jwt-auth-pro-admin-settings.php' );
		}

		$admin = new JM_JWTAuthPro\JuanMa_JWT_Auth_Pro_Admin_Settings();
		$saved = $admin->sanitize_jwt_settings(
			array(
				'email_otp_enabled'      => '1',
				'email_otp_ttl'          => '5',
				'email_otp_length'       => '7',
				'disable_password_login' => '0',
			)
		);
		$this->assertSame( 1, $saved['email_otp_enabled'] );
		$this->assertSame( 60, $saved['email_otp_ttl'] );
		$this->assertSame( 6, $saved['email_otp_length'] );
		$this->assertSame( 0, $saved['disable_password_login'] );

		$saved = $admin->sanitize_jwt_settings(
			array(
				'email_otp_enabled'      => '0',
				'email_otp_ttl'          => '99999',
				'email_otp_length'       => '8',
				'disable_password_login' => '1',
				'passkeys_enabled'       => '0',
			)
		);
		$this->assertSame( 900, $saved['email_otp_ttl'] );
		$this->assertSame( 8, $saved['email_otp_length'] );
		$this->assertSame( 1, $saved['disable_password_login'] );
		$this->assertNotEmpty( $GLOBALS['jmjap_test_settings_errors'] );

		update_option(
			'jwt_auth_pro_settings',
			array(
				'disable_password_login' => 1,
				'email_otp_enabled'      => 0,
				'passkeys_enabled'       => 0,
			)
		);
		$this->assertNotSame( '', JuanMa_JWT_Email_Otp_Config::passwordless_gap_warning() );

		ob_start();
		$admin->jwt_disable_password_login_field();
		$html = ob_get_clean();
		$this->assertIsString( $html );
		$this->assertStringContainsString( 'Warning:', $html );
		$this->assertStringContainsString( 'wp-admin', $html );

		ob_start();
		$admin->jwt_email_otp_enabled_field();
		$otp_html = ob_get_clean();
		$this->assertIsString( $otp_html );
		$this->assertStringContainsString( 'manage options', $otp_html );
		$this->assertStringContainsString( 'juanma_jwt_auth_pro_email_otp_user_allowed', $otp_html );

		update_option(
			'jwt_auth_pro_settings',
			array(
				'disable_password_login' => 1,
				'email_otp_enabled'      => 1,
			)
		);
		$this->assertSame( '', JuanMa_JWT_Email_Otp_Config::passwordless_gap_warning() );
	}

	/**
	 * Administrators are excluded unless a filter opts them in.
	 */
	public function testAdministratorsAreExcludedUnlessTheFilterAllowsThem(): void {
		$admin               = new stdClass();
		$admin->ID           = 9;
		$admin->user_login   = 'admin';
		$admin->user_email   = 'admin@example.com';
		$admin->display_name = 'Admin';
		$admin->roles        = array( 'administrator' );
		$GLOBALS['jmjap_test_users'][] = $admin;
		$GLOBALS['jmjap_user_caps'][9] = array( 'manage_options' );

		$this->assertFalse( JuanMa_JWT_Email_Otp_Config::user_allowed( $admin ) );
		$this->assertTrue( JuanMa_JWT_Email_Otp_Config::user_allowed( $this->user ) );

		$denied = $this->otp->request_code( 'admin@example.com' );
		$this->assertInstanceOf( WP_REST_Response::class, $denied );
		$this->assertTrue( $denied->get_data()['data']['sent'] );
		$this->assertSame( array(), $GLOBALS['jmjap_mail'] );
		$this->assertNull( ( new JuanMa_JWT_Email_Otp_Sql_Store() )->find_active( 9 ) );

		add_filter(
			'juanma_jwt_auth_pro_email_otp_user_allowed',
			static function ( $allowed, $user ) {
				unset( $allowed );
				return isset( $user->ID ) && 9 === (int) $user->ID;
			},
			10,
			2
		);

		$this->assertTrue( JuanMa_JWT_Email_Otp_Config::user_allowed( $admin ) );
		$this->now += 61;
		$allowed = $this->otp->request_code( 'admin@example.com' );
		$this->assertInstanceOf( WP_REST_Response::class, $allowed );
		$this->assertCount( 1, $GLOBALS['jmjap_mail'] );
		$this->assertSame( 'admin@example.com', $GLOBALS['jmjap_mail'][0]['to'] );
		$this->assertInstanceOf( WP_REST_Response::class, $this->otp->verify_code( 'admin@example.com', $this->last_code() ) );
	}

	/**
	 * A filter can turn the feature off after the checkbox is on.
	 */
	public function testEnabledFilterWins(): void {
		add_filter(
			'juanma_jwt_auth_pro_email_otp_enabled',
			static function () {
				return false;
			}
		);
		$result = $this->otp->request_code( 'ada@example.com' );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'email_otp_disabled', $result->get_error_code() );
	}

	/**
	 * Point the IP resolver at a public address.
	 *
	 * @param string $ip Public IP.
	 */
	private function set_client_ip( string $ip ): void {
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_REAL_IP'], $_SERVER['HTTP_CLIENT_IP'] );
		$_SERVER['REMOTE_ADDR'] = $ip;
	}

	/**
	 * Build the service against the current database double and clock.
	 *
	 * @return JuanMa_JWT_Email_Otp
	 */
	private function make_otp() {
		return new JuanMa_JWT_Email_Otp(
			new JuanMa_JWT_Auth_Pro(),
			new JuanMa_JWT_Email_Otp_Sql_Store(),
			new JuanMa_JWT_Email_Otp_Sql_Rate_Limiter(),
			function () {
				return $this->now;
			}
		);
	}

	/**
	 * Digits from the latest recorded message.
	 *
	 * @return string
	 */
	private function last_code() {
		$this->assertNotEmpty( $GLOBALS['jmjap_mail'] );
		$mail = $GLOBALS['jmjap_mail'][ count( $GLOBALS['jmjap_mail'] ) - 1 ];
		$this->assertSame( 1, preg_match( '/\b(\d{6,8})\b/', $mail['message'], $matches ) );
		return $matches[1];
	}

	/**
	 * The table holds the HMAC and not the digits.
	 *
	 * @param string $code Plaintext code.
	 */
	private function code_is_stored_only_as_hmac( $code ): void {
		$encoded = (string) wp_json_encode( $this->db->otp_rows() );
		$this->assertStringNotContainsString( $code, $encoded );
		$rows = array_values( $this->db->otp_rows() );
		$this->assertSame( JuanMa_JWT_Email_Otp_Config::hash_code( $code ), $rows[0]['code_hash'] );
		$this->assertSame( 64, strlen( $rows[0]['code_hash'] ) );
	}

	/**
	 * Prepared statements that include a snippet.
	 *
	 * @param string $snippet SQL fragment.
	 * @return string[]
	 */
	private function queries_containing( $snippet ) {
		return array_values(
			array_filter(
				$this->db->queries,
				static function ( $sql ) use ( $snippet ) {
					return false !== strpos( $sql, $snippet );
				}
			)
		);
	}
}
