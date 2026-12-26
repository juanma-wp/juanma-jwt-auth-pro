<?php
/**
 * Public REST routes use explicit permission callbacks.
 *
 * @package JM_JWTAuthPro
 */

use PHPUnit\Framework\TestCase;

/**
 * Confirms public jwt/v1 routes do not use __return_true.
 */
class PublicPermissionCallbackTest extends TestCase {

	/**
	 * Public route files name a permission callback method.
	 */
	public function test_public_routes_use_explicit_permission_callbacks(): void {
		$files = array(
			'includes/class-auth-jwt.php'     => 'permission_public_auth',
			'includes/class-jwt-email-otp.php' => 'permission_public_otp',
			'includes/class-jwt-passkeys.php'  => 'permission_public_login',
			'includes/class-openapi-spec.php'  => 'permission_public_openapi',
		);

		foreach ( $files as $relative => $method ) {
			$source = file_get_contents( jmjap_tests_plugin_file( $relative ) );
			$this->assertNotFalse( $source, $relative );
			$this->assertStringNotContainsString( '__return_true', $source, $relative );
			$this->assertStringContainsString( $method, $source, $relative );
		}
	}
}
