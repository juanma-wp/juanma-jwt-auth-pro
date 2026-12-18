<?php
/**
 * PHPUnit bootstrap for unit tests.
 *
 * Loads the plugin's toolkit-backed helpers without a WordPress install so the
 * suite can run from the repo root (local `composer test-local` and the GitHub
 * Actions PHP matrix) and from the wp-env plugin directory.
 *
 * @package   JM_JWTAuthPro
 * @license   GPL-2.0-or-later
 */

require_once __DIR__ . '/bootstrap-paths.php';

$jmjap_paths = jmjap_tests_paths();

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fixtures/wp-stub/' );
}

if ( $jmjap_paths['dev_autoload'] ) {
	require_once $jmjap_paths['dev_autoload'];
}

if ( $jmjap_paths['plugin_autoload'] ) {
	require_once $jmjap_paths['plugin_autoload'];
}

require_once __DIR__ . '/wp-stubs.php';

if ( ! defined( 'JMJAP_SECRET' ) ) {
	define( 'JMJAP_SECRET', 'test-secret-key-for-testing-purposes-only-jwt-never-use-in-production' );
}

// JMJAP_ACCESS_TTL and JMJAP_REFRESH_TTL stay undefined here. They represent
// optional wp-config.php overrides. Defining them would hide the admin TTL tests.

$jmjap_plugin_files = array(
	'includes/helpers.php',
	'includes/class-jwt-passkey-codec.php',
	'includes/class-jwt-passkey-config.php',
	'includes/class-jwt-passkey-repository.php',
	'includes/class-jwt-passkey-rate-limit.php',
	'includes/class-jwt-passkey-ceremony.php',
	'includes/class-jwt-passkeys.php',
	'includes/class-jwt-email-otp-config.php',
	'includes/class-jwt-email-otp-store.php',
	'includes/class-jwt-email-otp-rate-limit.php',
	'includes/class-jwt-email-otp.php',
	'includes/class-auth-jwt.php',
	'includes/class-jwt-cookie-config.php',
	'includes/class-openapi-spec.php',
	'juanma-jwt-auth-pro.php',
);

foreach ( $jmjap_plugin_files as $jmjap_relative ) {
	$jmjap_file = jmjap_tests_plugin_file( $jmjap_relative );
	if ( ! is_readable( $jmjap_file ) ) {
		fwrite( STDERR, "Unit bootstrap could not read {$jmjap_file}\n" );
		exit( 1 );
	}
	require_once $jmjap_file;
}

echo "JWT Auth Pro unit test environment loaded.\n";
echo 'PHP version: ' . PHP_VERSION . "\n";
echo 'Plugin directory: ' . $jmjap_paths['plugin_dir'] . "\n\n";
