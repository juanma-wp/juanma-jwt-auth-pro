<?php
/**
 * Enable pretty permalinks automatically when wp-env starts.
 *
 * @package JM_JWTAuthPro
 */

add_action(
	'init',
	function () {
		$desired_structure = '/%postname%/';
		if ( get_option( 'permalink_structure' ) !== $desired_structure ) {
			update_option( 'permalink_structure', $desired_structure );
			flush_rewrite_rules();
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Local wp-env helper, gated by WP_DEBUG.
				error_log( 'Permalinks updated and flushed.' );
			}
		}
	}
);
