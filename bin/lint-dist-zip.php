<?php
/**
 * Run php -l on every PHP file in a distributable zip.
 *
 * WordPress.org's SVN pre-commit hook lints the zip with an older PHP than
 * the one that produced it. This check uses whichever php is on PATH, which
 * CI sets to 8.2.
 *
 *   php bin/lint-dist-zip.php --zip build/juanma-jwt-auth-pro.zip
 *
 * @package JM_JWTAuthPro
 */

if ( 'cli' !== PHP_SAPI ) {
	fwrite( STDERR, "lint-dist-zip.php is a CLI script.\n" );
	exit( 1 );
}

$options = getopt( '', array( 'zip:' ) );
if ( empty( $options['zip'] ) ) {
	fwrite( STDERR, "Missing --zip\n" );
	exit( 1 );
}

$zip_path = $options['zip'];
if ( ! is_file( $zip_path ) ) {
	fwrite( STDERR, "Zip not found: {$zip_path}\n" );
	exit( 1 );
}

if ( ! class_exists( 'ZipArchive' ) ) {
	fwrite( STDERR, "PHP zip extension is required.\n" );
	exit( 1 );
}

$zip = new ZipArchive();
if ( true !== $zip->open( $zip_path ) ) {
	fwrite( STDERR, "Could not open {$zip_path}\n" );
	exit( 1 );
}

$tmp = sys_get_temp_dir() . '/jmjap-zip-lint-' . bin2hex( random_bytes( 8 ) );
if ( ! mkdir( $tmp, 0700, true ) ) {
	fwrite( STDERR, "Could not create {$tmp}\n" );
	exit( 1 );
}

if ( ! $zip->extractTo( $tmp ) ) {
	$zip->close();
	fwrite( STDERR, "Could not extract {$zip_path}\n" );
	exit( 1 );
}
$zip->close();

$files = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $tmp, FilesystemIterator::SKIP_DOTS )
);

$checked = 0;
$failed  = array();
foreach ( $files as $file ) {
	if ( ! $file->isFile() || '.php' !== substr( $file->getFilename(), -4 ) ) {
		continue;
	}
	$path   = $file->getPathname();
	$output = array();
	$code   = 0;
	exec( 'php -l ' . escapeshellarg( $path ) . ' 2>&1', $output, $code );
	++$checked;
	if ( 0 !== $code ) {
		$relative = substr( $path, strlen( $tmp ) + 1 );
		$failed[] = $relative . "\n" . implode( "\n", $output );
	}
}

remove_tree( $tmp );

if ( 0 === $checked ) {
	fwrite( STDERR, "No PHP files found in {$zip_path}\n" );
	exit( 1 );
}

if ( $failed ) {
	fwrite( STDERR, 'php -l failed for ' . count( $failed ) . ' file(s) on PHP ' . PHP_VERSION . ":\n\n" . implode( "\n\n", $failed ) . "\n" );
	exit( 1 );
}

echo "php -l passed for {$checked} PHP files on PHP " . PHP_VERSION . ".\n";

/**
 * Delete a directory created for this lint run.
 *
 * @param string $dir Directory.
 */
function remove_tree( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $items as $item ) {
		if ( $item->isDir() ) {
			rmdir( $item->getPathname() );
		} else {
			unlink( $item->getPathname() );
		}
	}
	rmdir( $dir );
}
