<?php
/**
 * Email one-time-code storage.
 *
 * Codes live in {prefix}jmjap_email_otps as HMAC-SHA256 hashes. A code is
 * consumed with one UPDATE that matches only an unconsumed row, so two
 * parallel verifies cannot both succeed.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Custom tables cannot use WP_Query. Direct queries are required.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable Generic.Files.OneObjectStructurePerFile

/**
 * Stored email codes.
 */
interface JuanMa_JWT_Email_Otp_Repository {

	/**
	 * Mark every active code for a user as consumed.
	 *
	 * @param int $user_id Owner.
	 * @param int $now     Unix time.
	 */
	public function invalidate_active( int $user_id, int $now ): void;

	/**
	 * Insert a hashed code.
	 *
	 * @param int    $user_id    Owner.
	 * @param string $email_hash HMAC of the normalized email.
	 * @param string $code_hash  HMAC of the code.
	 * @param int    $expires_at Unix time.
	 * @param int    $now        Unix time.
	 * @return int New id, or 0 on failure.
	 */
	public function insert( int $user_id, string $email_hash, string $code_hash, int $expires_at, int $now ): int;

	/**
	 * Latest unconsumed code for a user.
	 *
	 * The row is returned even when it has expired. The caller decides.
	 *
	 * @param int $user_id Owner.
	 * @return array{id:int,code_hash:string,attempts:int,expires_at:int}|null
	 */
	public function find_active( int $user_id );

	/**
	 * Consume a code once, only while it is unconsumed, unexpired, and under the attempt cap.
	 *
	 * @param int $id           Row id.
	 * @param int $now          Unix time.
	 * @param int $max_attempts Attempt cap.
	 * @return bool True when this call consumed the row.
	 */
	public function consume( int $id, int $now, int $max_attempts ): bool;

	/**
	 * Count a failed guess. The fifth failure consumes the row.
	 *
	 * Attempts and consumed_at are updated in one statement. The CASE reads
	 * (attempts + 1) so the cap does not depend on assignment order.
	 *
	 * @param int $id           Row id.
	 * @param int $now          Unix time.
	 * @param int $max_attempts Attempt cap.
	 * @return bool True when a still-active row was updated.
	 */
	public function record_failure( int $id, int $now, int $max_attempts ): bool;

	/**
	 * Consume an unconsumed row that is already expired.
	 *
	 * @param int $id  Row id.
	 * @param int $now Unix time.
	 */
	public function expire( int $id, int $now ): void;

	/**
	 * Delete expired and consumed rows older than the cutoff.
	 *
	 * @param int $cutoff Unix time. Rows older than this are removed.
	 */
	public function cleanup( int $cutoff ): void;
}

/**
 * Creates the email OTP tables.
 */
class JuanMa_JWT_Email_Otp_Schema {

	const VERSION = '1';
	const OPTION  = 'jmjap_email_otp_schema';

	/**
	 * Whether the email OTP tables are behind the plugin.
	 *
	 * @return bool
	 */
	public static function needs_install(): bool {
		return self::VERSION !== (string) get_option( self::OPTION, '' );
	}

	/**
	 * Create tables when this version has not been installed.
	 */
	public static function maybe_install(): void {
		if ( self::needs_install() ) {
			self::install();
		}
	}

	/**
	 * Create or update the email OTP tables.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$otps    = self::otps_table();
		$limits  = self::safe_table( $wpdb->prefix . 'jmjap_email_otp_limits' );
		$sql     = "CREATE TABLE {$otps} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			email_hash char(64) NOT NULL,
			code_hash char(64) NOT NULL,
			expires_at bigint(20) unsigned NOT NULL,
			created_at bigint(20) unsigned NOT NULL,
			consumed_at bigint(20) unsigned DEFAULT NULL,
			attempts smallint(5) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY email_hash (email_hash),
			KEY expires_at (expires_at)
		) {$charset};";

		$limits_sql = "CREATE TABLE {$limits} (
			bucket varchar(191) NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			window_start bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (bucket)
		) {$charset};";

		dbDelta( $sql );
		dbDelta( $limits_sql );
		update_option( self::OPTION, self::VERSION );
	}

	/**
	 * Codes table name, including the WordPress prefix.
	 *
	 * @return string
	 */
	public static function otps_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'jmjap_email_otps';
	}

	/**
	 * Table name safe to interpolate after a prefix check.
	 *
	 * @param string $table Table name.
	 * @return string Empty when the name is not a bare identifier.
	 */
	public static function safe_table( string $table ): string {
		if ( 1 !== preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
			return '';
		}
		return $table;
	}
}

/**
 * Code rows in wpdb.
 */
class JuanMa_JWT_Email_Otp_Sql_Store implements JuanMa_JWT_Email_Otp_Repository {

	/**
	 * Mark every active code for a user as consumed.
	 *
	 * @param int $user_id Owner.
	 * @param int $now     Unix time.
	 */
	public function invalidate_active( int $user_id, int $now ): void {
		global $wpdb;

		$table = $this->table();
		if ( '' === $table || $user_id <= 0 ) {
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET consumed_at = %d WHERE user_id = %d AND consumed_at IS NULL',
				$table,
				$now,
				$user_id
			)
		);
	}

	/**
	 * Insert a hashed code.
	 *
	 * @param int    $user_id    Owner.
	 * @param string $email_hash HMAC of the normalized email.
	 * @param string $code_hash  HMAC of the code.
	 * @param int    $expires_at Unix time.
	 * @param int    $now        Unix time.
	 * @return int
	 */
	public function insert( int $user_id, string $email_hash, string $code_hash, int $expires_at, int $now ): int {
		global $wpdb;

		$table = $this->table();
		if ( '' === $table || $user_id <= 0 || 64 !== strlen( $code_hash ) ) {
			return 0;
		}

		$inserted = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (user_id, email_hash, code_hash, expires_at, created_at, attempts) VALUES (%d, %s, %s, %d, %d, 0)',
				$table,
				$user_id,
				$email_hash,
				$code_hash,
				$expires_at,
				$now
			)
		);
		if ( 1 !== (int) $inserted ) {
			return 0;
		}

		return isset( $wpdb->insert_id ) ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Latest unconsumed code for a user.
	 *
	 * @param int $user_id Owner.
	 * @return array{id:int,code_hash:string,attempts:int,expires_at:int}|null
	 */
	public function find_active( int $user_id ) {
		global $wpdb;

		$table = $this->table();
		if ( '' === $table || $user_id <= 0 ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, code_hash, attempts, expires_at FROM %i WHERE user_id = %d AND consumed_at IS NULL ORDER BY id DESC LIMIT 1',
				$table,
				$user_id
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) || ! isset( $row['id'], $row['code_hash'] ) ) {
			return null;
		}

		return array(
			'id'         => (int) $row['id'],
			'code_hash'  => (string) $row['code_hash'],
			'attempts'   => isset( $row['attempts'] ) ? (int) $row['attempts'] : 0,
			'expires_at' => isset( $row['expires_at'] ) ? (int) $row['expires_at'] : 0,
		);
	}

	/**
	 * Consume a code once.
	 *
	 * @param int $id           Row id.
	 * @param int $now          Unix time.
	 * @param int $max_attempts Attempt cap.
	 * @return bool
	 */
	public function consume( int $id, int $now, int $max_attempts ): bool {
		global $wpdb;

		$table = $this->table();
		if ( '' === $table || $id <= 0 ) {
			return false;
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET consumed_at = %d WHERE id = %d AND consumed_at IS NULL AND expires_at >= %d AND attempts < %d',
				$table,
				$now,
				$id,
				$now,
				$max_attempts
			)
		);

		return 1 === (int) $updated;
	}

	/**
	 * Count a failed guess and invalidate the code on the last allowed failure.
	 *
	 * @param int $id           Row id.
	 * @param int $now          Unix time.
	 * @param int $max_attempts Attempt cap.
	 * @return bool
	 */
	public function record_failure( int $id, int $now, int $max_attempts ): bool {
		global $wpdb;

		$table = $this->table();
		if ( '' === $table || $id <= 0 ) {
			return false;
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET consumed_at = CASE WHEN (attempts + 1) >= %d THEN %d ELSE consumed_at END, attempts = attempts + 1 WHERE id = %d AND consumed_at IS NULL AND attempts < %d',
				$table,
				$max_attempts,
				$now,
				$id,
				$max_attempts
			)
		);

		return 1 === (int) $updated;
	}

	/**
	 * Consume an unconsumed row that is already expired.
	 *
	 * @param int $id  Row id.
	 * @param int $now Unix time.
	 */
	public function expire( int $id, int $now ): void {
		global $wpdb;

		$table = $this->table();
		if ( '' === $table || $id <= 0 ) {
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET consumed_at = %d WHERE id = %d AND consumed_at IS NULL AND expires_at < %d',
				$table,
				$now,
				$id,
				$now
			)
		);
	}

	/**
	 * Delete expired and consumed rows older than the cutoff.
	 *
	 * @param int $cutoff Unix time.
	 */
	public function cleanup( int $cutoff ): void {
		global $wpdb;

		$table = $this->table();
		if ( '' === $table || $cutoff <= 0 ) {
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE expires_at < %d OR (consumed_at IS NOT NULL AND consumed_at < %d)',
				$table,
				$cutoff,
				$cutoff
			)
		);
	}

	/**
	 * Codes table, or an empty string when the name is not safe.
	 *
	 * @return string
	 */
	private function table(): string {
		return JuanMa_JWT_Email_Otp_Schema::safe_table( JuanMa_JWT_Email_Otp_Schema::otps_table() );
	}
}
