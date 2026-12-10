<?php
/**
 * Session capability rules.
 *
 * @package JM_JWTAuthPro
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'user_can' ) ) {
	/**
	 * @param int    $user_id User.
	 * @param string $cap     Capability.
	 */
	function user_can( $user_id, $cap ): bool {
		$caps = $GLOBALS['jmjap_user_caps'][ (int) $user_id ] ?? array();
		return in_array( $cap, $caps, true );
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * @param string $cap Capability.
	 */
	function current_user_can( $cap ): bool {
		return user_can( (int) ( $GLOBALS['jmjap_current_user_id'] ?? 0 ), $cap );
	}
}

/**
 * A subscriber cannot revoke another user's session.
 */
class SessionPolicyTest extends TestCase {

	/**
	 * Load the policy once.
	 */
	public static function setUpBeforeClass(): void {
		require_once jmjap_tests_plugin_file( 'includes/class-jwt-session-policy.php' );
	}

	/**
	 * Reset caps.
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['jmjap_user_caps']       = array();
		$GLOBALS['jmjap_current_user_id'] = 0;
	}

	/**
	 * Own sessions are allowed. Someone else's are not, unless edit_users.
	 */
	public function testNonAdminCannotRevokeAnotherUsersSession(): void {
		$GLOBALS['jmjap_user_caps'][4] = array( 'read' );

		$this->assertTrue( JuanMa_JWT_Session_Policy::can_revoke( 4, 4 ) );
		$this->assertFalse( JuanMa_JWT_Session_Policy::can_revoke( 4, 9 ) );
		$this->assertFalse( JuanMa_JWT_Session_Policy::can_list_user( 4, 9 ) );
		$this->assertFalse( JuanMa_JWT_Session_Policy::can_list_all( 4 ) );
		$this->assertFalse( JuanMa_JWT_Session_Policy::can_open_screen() );
	}

	/**
	 * edit_users can revoke any owner. The sessions screen still needs manage_options.
	 */
	public function testEditorCanRevokeButNotOpenTheScreen(): void {
		$GLOBALS['jmjap_user_caps'][2]       = array( 'edit_users' );
		$GLOBALS['jmjap_current_user_id']    = 2;

		$this->assertTrue( JuanMa_JWT_Session_Policy::can_revoke( 2, 9 ) );
		$this->assertTrue( JuanMa_JWT_Session_Policy::can_list_user( 2, 9 ) );
		$this->assertFalse( JuanMa_JWT_Session_Policy::can_open_screen() );
	}

	/**
	 * manage_options opens the screen and can list every session.
	 */
	public function testAdminCanListEverySession(): void {
		$GLOBALS['jmjap_user_caps'][1]    = array( 'manage_options', 'edit_users' );
		$GLOBALS['jmjap_current_user_id'] = 1;

		$this->assertTrue( JuanMa_JWT_Session_Policy::can_open_screen() );
		$this->assertTrue( JuanMa_JWT_Session_Policy::can_list_all( 1 ) );
		$this->assertTrue( JuanMa_JWT_Session_Policy::can_revoke( 1, 9 ) );
	}
}
