<?php
/**
 * Atomic email OTP attempt limits.
 *
 * A bucket is one action plus one client address or email hash. The SQL
 * limiter updates a single row so two parallel requests cannot both slip
 * under the cap. The statements match JuanMa_JWT_Passkey_Sql_Rate_Limiter.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The interface and its SQL implementation belong together.
// phpcs:disable Generic.Files.OneObjectStructurePerFile
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Decides whether another email OTP attempt is allowed.
 */
interface JuanMa_JWT_Email_Otp_Rate_Limiter {

	/**
	 * Consume one attempt in a bucket.
	 *
	 * @param string $bucket Action and client key.
	 * @param int    $limit  Maximum hits in the open window.
	 * @param int    $window Window length in seconds.
	 * @param int    $now    Unix time.
	 * @return bool True when the attempt is inside the limit.
	 */
	public function allow( string $bucket, int $limit, int $window, int $now ): bool;
}

/**
 * Row-locked counter in {prefix}jmjap_email_otp_limits.
 */
class JuanMa_JWT_Email_Otp_Sql_Rate_Limiter implements JuanMa_JWT_Email_Otp_Rate_Limiter {

	/**
	 * Consume one attempt.
	 *
	 * @param string $bucket Action and client key.
	 * @param int    $limit  Maximum hits in the open window.
	 * @param int    $window Window length in seconds.
	 * @param int    $now    Unix time.
	 * @return bool
	 */
	public function allow( string $bucket, int $limit, int $window, int $now ): bool {
		global $wpdb;

		$table = JuanMa_JWT_Email_Otp_Schema::safe_table( $wpdb->prefix . 'jmjap_email_otp_limits' );
		if ( '' === $table || '' === $bucket || $limit < 1 || $window < 1 ) {
			return false;
		}

		$opened = $now - $window;

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET hits = hits + 1 WHERE bucket = %s AND window_start >= %d AND hits < %d",
				$bucket,
				$opened,
				$limit
			)
		);
		if ( 1 === (int) $updated ) {
			return true;
		}

		$reset = $wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET hits = 1, window_start = %d WHERE bucket = %s AND window_start < %d",
				$now,
				$bucket,
				$opened
			)
		);
		if ( 1 === (int) $reset ) {
			return true;
		}

		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$table}` (bucket, hits, window_start) VALUES (%s, 1, %d)",
				$bucket,
				$now
			)
		);
		if ( 1 === (int) $inserted ) {
			return true;
		}

		// A concurrent insert won. One more increment covers that race.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET hits = hits + 1 WHERE bucket = %s AND window_start >= %d AND hits < %d",
				$bucket,
				$opened,
				$limit
			)
		);

		return 1 === (int) $updated;
	}
}
