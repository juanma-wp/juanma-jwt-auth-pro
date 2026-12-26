<?php
/**
 * Rewrite symfony/polyfill-uuid bootstrap85.php so older PHP can parse it.
 *
 * Strauss copies that file into vendor-prefixed. PHP 8.5 marks two constant
 * aliases with a Deprecated attribute. WordPress.org lints the zip with an
 * older PHP, and `#[Deprecated] const` is a parse error before 8.5.
 * bootstrap80.php requires this file on PHP 8.5, so the file stays. The
 * constants keep the names Strauss wrote and the same values, defined with
 * define() when they are not already defined.
 *
 *   php bin/rewrite-uuid-bootstrap85.php --dir plugin/juanma-jwt-auth-pro/vendor-prefixed
 *
 * @package JM_JWTAuthPro
 */

if ( 'cli' !== PHP_SAPI ) {
	fwrite( STDERR, "rewrite-uuid-bootstrap85.php is a CLI script.\n" );
	exit( 1 );
}

$options = getopt( '', array( 'dir:' ) );
if ( empty( $options['dir'] ) ) {
	fwrite( STDERR, "Missing --dir\n" );
	exit( 1 );
}

$dir  = $options['dir'];
$path = rtrim( $dir, '/' ) . '/symfony/polyfill-uuid/bootstrap85.php';

if ( ! is_file( $path ) ) {
	echo "No bootstrap85.php under {$dir}; nothing to rewrite.\n";
	exit( 0 );
}

$source = file_get_contents( $path );
if ( ! is_string( $source ) ) {
	fwrite( STDERR, "Could not read {$path}\n" );
	exit( 1 );
}

if ( ! preg_match( '/#\[\s*\\\\?Deprecated\b/', $source ) ) {
	echo "bootstrap85.php has no Deprecated attributes.\n";
	exit( 0 );
}

$count     = 0;
$rewritten = preg_replace_callback(
	'/#\[\s*\\\\?Deprecated\((?:[^()]|\([^()]*\))*\)\s*\]\s*const\s+([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(-?\d+)\s*;/',
	static function ( array $match ) {
		$name  = $match[1];
		$value = $match[2];
		return "if (!defined('{$name}')) {\n    define('{$name}', {$value});\n}";
	},
	$source,
	-1,
	$count
);

if ( ! is_string( $rewritten ) || $count < 1 || preg_match( '/#\[\s*\\\\?Deprecated\b/', $rewritten ) || preg_match( '/^\s*const\s+/m', $rewritten ) ) {
	fwrite( STDERR, "Could not rewrite {$path} into define() calls.\n" );
	exit( 1 );
}

$note = "\n// The PHP 8.5 Deprecated attribute is omitted so this file parses on PHP 8.2 through 8.4.\n// The constant names and values are unchanged.\n";
if ( false === strpos( $rewritten, 'PHP 8.5 Deprecated attribute is omitted' ) ) {
	$rewritten = preg_replace( '/\?>\s*$/', '', $rewritten );
	$rewritten = rtrim( $rewritten ) . $note;
}

if ( false === file_put_contents( $path, $rewritten ) ) {
	fwrite( STDERR, "Could not write {$path}\n" );
	exit( 1 );
}

exec( 'php -l ' . escapeshellarg( $path ), $output, $code );
if ( 0 !== $code ) {
	fwrite( STDERR, implode( "\n", $output ) . "\n" );
	exit( 1 );
}

echo "Rewrote {$count} constant(s) in {$path}\n";
