<?php
/**
 * Passkey credential and challenge storage.
 *
 * Credentials live in {prefix}jmjap_passkeys. Challenges live in
 * {prefix}jmjap_passkey_challenges and are deleted on first use.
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
 * Stored WebAuthn credentials.
 */
interface JuanMa_JWT_Passkey_Credential_Repository {

	/**
	 * Insert a credential row.
	 *
	 * @param array<string, mixed> $row Credential fields.
	 * @return int New id, or 0 on failure.
	 */
	public function insert( array $row ): int;

	/**
	 * Find a credential by its base64url id.
	 *
	 * @param string $credential_id_b64 Base64url credential id.
	 * @return array<string, mixed>|null
	 */
	public function find_by_credential_id( string $credential_id_b64 );

	/**
	 * List credentials owned by a user.
	 *
	 * @param int $user_id Owner.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_for_user( int $user_id ): array;

	/**
	 * Find one credential row.
	 *
	 * @param int $id Row id.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id );

	/**
	 * Rename a credential owned by a user.
	 *
	 * @param int    $id      Row id.
	 * @param int    $user_id Owner.
	 * @param string $name    Friendly name.
	 * @return bool
	 */
	public function rename( int $id, int $user_id, string $name ): bool;

	/**
	 * Delete a credential owned by a user.
	 *
	 * @param int $id      Row id.
	 * @param int $user_id Owner.
	 * @return bool
	 */
	public function delete( int $id, int $user_id ): bool;

	/**
	 * Advance the sign count only when it still has the expected value.
	 *
	 * @param int $id           Row id.
	 * @param int $expected     Counter the assertion was checked against.
	 * @param int $next         Counter to store.
	 * @param int $last_used_at Unix time.
	 * @return bool
	 */
	public function compare_and_set_usage( int $id, int $expected, int $next, int $last_used_at ): bool;
}

/**
 * Single-use WebAuthn challenges.
 *
 * User id -1 is a discoverable ceremony. 0 is a username that did not match
 * an account. A positive id is that user.
 */
interface JuanMa_JWT_Passkey_Challenge_Repository {

	/**
	 * Store a challenge until it is consumed or expires.
	 *
	 * @param string $challenge_b64 Base64url challenge.
	 * @param string $ceremony      registration or authentication.
	 * @param int    $user_id       Bound user, 0, or -1.
	 * @param int    $expires_at    Unix time.
	 * @return bool
	 */
	public function put( string $challenge_b64, string $ceremony, int $user_id, int $expires_at ): bool;

	/**
	 * Delete the challenge and return it, once.
	 *
	 * @param string $challenge_b64 Base64url challenge from clientData.
	 * @param string $ceremony      Expected ceremony.
	 * @param int    $now           Unix time.
	 * @return array{challenge:string,ceremony:string,user_id:int}|null
	 */
	public function consume( string $challenge_b64, string $ceremony, int $now );
}

/**
 * Creates the passkey tables.
 */
class JuanMa_JWT_Passkey_Schema {

	const VERSION = '2';
	const OPTION  = 'jmjap_passkeys_schema';

	/**
	 * Whether the passkey tables are behind the plugin.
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
	 * Create or update the passkey tables.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset         = $wpdb->get_charset_collate();
		$credentials     = self::credentials_table();
		$challenges      = self::challenges_table();
		$credentials_sql = "CREATE TABLE {$credentials} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			credential_id_hash char(64) NOT NULL,
			credential_id varchar(1024) NOT NULL,
			public_key text NOT NULL,
			sign_count bigint(20) unsigned NOT NULL DEFAULT 0,
			transports varchar(191) NOT NULL DEFAULT '',
			name varchar(100) NOT NULL DEFAULT '',
			aaguid char(36) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at bigint(20) unsigned NOT NULL,
			last_used_at bigint(20) unsigned NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY credential_id_hash (credential_id_hash),
			KEY user_id (user_id)
		) {$charset};";

		$challenges_sql = "CREATE TABLE {$challenges} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			challenge_hash char(64) NOT NULL,
			challenge varchar(128) NOT NULL,
			ceremony varchar(20) NOT NULL,
			user_id bigint(20) NULL,
			expires_at bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY challenge_hash (challenge_hash),
			KEY expires_at (expires_at)
		) {$charset};";

		dbDelta( $credentials_sql );
		dbDelta( $challenges_sql );

		$limits     = self::safe_table( $wpdb->prefix . 'jmjap_passkey_limits' );
		$limits_sql = "CREATE TABLE {$limits} (
			bucket varchar(191) NOT NULL,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			window_start bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (bucket)
		) {$charset};";
		dbDelta( $limits_sql );
		update_option( self::OPTION, self::VERSION );
	}

	/**
	 * Credentials table name, including the WordPress prefix.
	 *
	 * @return string
	 */
	public static function credentials_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'jmjap_passkeys';
	}

	/**
	 * Challenges table name, including the WordPress prefix.
	 *
	 * @return string
	 */
	public static function challenges_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'jmjap_passkey_challenges';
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
 * Credential rows in wpdb.
 */
class JuanMa_JWT_Passkey_Credential_Store implements JuanMa_JWT_Passkey_Credential_Repository {

	/**
	 * Insert a credential row.
	 *
	 * @param array<string, mixed> $row Credential fields.
	 * @return int
	 */
	public function insert( array $row ): int {
		global $wpdb;

		$table = JuanMa_JWT_Passkey_Schema::safe_table( JuanMa_JWT_Passkey_Schema::credentials_table() );
		if ( '' === $table ) {
			return 0;
		}

		$inserted = $wpdb->insert(
			$table,
			array(
				'user_id'            => (int) $row['user_id'],
				'credential_id_hash' => (string) $row['credential_id_hash'],
				'credential_id'      => (string) $row['credential_id'],
				'public_key'         => (string) $row['public_key'],
				'sign_count'         => (int) $row['sign_count'],
				'transports'         => (string) $row['transports'],
				'name'               => (string) $row['name'],
				'aaguid'             => (string) $row['aaguid'],
				'status'             => 'active',
				'created_at'         => (int) $row['created_at'],
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d' )
		);

		if ( false === $inserted ) {
			return 0;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Find a credential by its base64url id.
	 *
	 * @param string $credential_id_b64 Base64url credential id.
	 * @return array<string, mixed>|null
	 */
	public function find_by_credential_id( string $credential_id_b64 ) {
		$raw = JuanMa_JWT_Passkey_Codec::base64url_decode( $credential_id_b64 );
		if ( null === $raw || '' === $raw ) {
			return null;
		}

		return $this->find_by_hash( hash( 'sha256', $raw ) );
	}

	/**
	 * List credentials owned by a user.
	 *
	 * @param int $user_id Owner.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_for_user( int $user_id ): array {
		global $wpdb;

		$table = JuanMa_JWT_Passkey_Schema::safe_table( JuanMa_JWT_Passkey_Schema::credentials_table() );
		if ( '' === $table ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, user_id, credential_id, public_key, sign_count, transports, name, aaguid, status, created_at, last_used_at FROM %i WHERE user_id = %d AND status = 'active' ORDER BY id DESC",
				$table,
				$user_id
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Find one credential row.
	 *
	 * @param int $id Row id.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ) {
		global $wpdb;

		$table = JuanMa_JWT_Passkey_Schema::safe_table( JuanMa_JWT_Passkey_Schema::credentials_table() );
		if ( '' === $table || $id <= 0 ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, user_id, credential_id, public_key, sign_count, transports, name, aaguid, status, created_at, last_used_at FROM %i WHERE id = %d',
				$table,
				$id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Rename a credential owned by a user.
	 *
	 * @param int    $id      Row id.
	 * @param int    $user_id Owner.
	 * @param string $name    Friendly name.
	 * @return bool
	 */
	public function rename( int $id, int $user_id, string $name ): bool {
		global $wpdb;

		$table = JuanMa_JWT_Passkey_Schema::safe_table( JuanMa_JWT_Passkey_Schema::credentials_table() );
		if ( '' === $table ) {
			return false;
		}

		$updated = $wpdb->update(
			$table,
			array( 'name' => $name ),
			array(
				'id'      => $id,
				'user_id' => $user_id,
			),
			array( '%s' ),
			array( '%d', '%d' )
		);

		return false !== $updated && $updated > 0;
	}

	/**
	 * Delete a credential owned by a user.
	 *
	 * @param int $id      Row id.
	 * @param int $user_id Owner.
	 * @return bool
	 */
	public function delete( int $id, int $user_id ): bool {
		global $wpdb;

		$table = JuanMa_JWT_Passkey_Schema::safe_table( JuanMa_JWT_Passkey_Schema::credentials_table() );
		if ( '' === $table ) {
			return false;
		}

		$updated = $wpdb->update(
			$table,
			array( 'status' => 'revoked' ),
			array(
				'id'      => $id,
				'user_id' => $user_id,
				'status'  => 'active',
			),
			array( '%s' ),
			array( '%d', '%d', '%s' )
		);

		return false !== $updated && $updated > 0;
	}

	/**
	 * Advance the sign count only when it still has the expected value.
	 *
	 * @param int $id           Row id.
	 * @param int $expected     Counter the assertion was checked against.
	 * @param int $next         Counter to store.
	 * @param int $last_used_at Unix time.
	 * @return bool
	 */
	public function compare_and_set_usage( int $id, int $expected, int $next, int $last_used_at ): bool {
		global $wpdb;

		$table = JuanMa_JWT_Passkey_Schema::safe_table( JuanMa_JWT_Passkey_Schema::credentials_table() );
		if ( '' === $table ) {
			return false;
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET sign_count = %d, last_used_at = %d WHERE id = %d AND sign_count = %d AND status = 'active'",
				$table,
				$next,
				$last_used_at,
				$id,
				$expected
			)
		);

		return 1 === (int) $updated;
	}

	/**
	 * Find a credential by the hash of its raw id.
	 *
	 * @param string $hash SHA-256 hex of the raw credential id.
	 * @return array<string, mixed>|null
	 */
	private function find_by_hash( string $hash ) {
		global $wpdb;

		$table = JuanMa_JWT_Passkey_Schema::safe_table( JuanMa_JWT_Passkey_Schema::credentials_table() );
		if ( '' === $table ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, user_id, credential_id, public_key, sign_count, transports, name, aaguid, status, created_at, last_used_at FROM %i WHERE credential_id_hash = %s',
				$table,
				$hash
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}
}

/**
 * Challenge rows in wpdb. consume() deletes the row.
 */
class JuanMa_JWT_Passkey_Challenge_Store implements JuanMa_JWT_Passkey_Challenge_Repository {

	/**
	 * Store a challenge until it is consumed or expires.
	 *
	 * @param string $challenge_b64 Base64url challenge.
	 * @param string $ceremony      registration or authentication.
	 * @param int    $user_id       Bound user, 0, or -1.
	 * @param int    $expires_at    Unix time.
	 * @return bool
	 */
	public function put( string $challenge_b64, string $ceremony, int $user_id, int $expires_at ): bool {
		global $wpdb;

		$table = JuanMa_JWT_Passkey_Schema::safe_table( JuanMa_JWT_Passkey_Schema::challenges_table() );
		$raw   = JuanMa_JWT_Passkey_Codec::base64url_decode( $challenge_b64 );
		if ( '' === $table || null === $raw || '' === $raw ) {
			return false;
		}

		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE expires_at < %d',
				$table,
				time()
			)
		);

		$hash      = hash( 'sha256', $raw );
		$canonical = JuanMa_JWT_Passkey_Codec::base64url_encode( $raw );
		if ( $user_id < 0 ) {
			$inserted = $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (challenge_hash, challenge, ceremony, user_id, expires_at) VALUES (%s, %s, %s, NULL, %d)',
					$table,
					$hash,
					$canonical,
					$ceremony,
					$expires_at
				)
			);
		} else {
			$inserted = $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (challenge_hash, challenge, ceremony, user_id, expires_at) VALUES (%s, %s, %s, %d, %d)',
					$table,
					$hash,
					$canonical,
					$ceremony,
					$user_id,
					$expires_at
				)
			);
		}

		return false !== $inserted && $inserted > 0;
	}

	/**
	 * Delete a matching challenge and return it once.
	 *
	 * @param string $challenge_b64 Base64url challenge from clientData.
	 * @param string $ceremony      Expected ceremony.
	 * @param int    $now           Unix time.
	 * @return array{challenge:string,ceremony:string,user_id:int}|null
	 */
	public function consume( string $challenge_b64, string $ceremony, int $now ) {
		global $wpdb;

		$table = JuanMa_JWT_Passkey_Schema::safe_table( JuanMa_JWT_Passkey_Schema::challenges_table() );
		$raw   = JuanMa_JWT_Passkey_Codec::base64url_decode( $challenge_b64 );
		if ( '' === $table || null === $raw || '' === $raw ) {
			return null;
		}

		$hash = hash( 'sha256', $raw );
		$row  = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, challenge, ceremony, user_id, expires_at FROM %i WHERE challenge_hash = %s AND ceremony = %s',
				$table,
				$hash,
				$ceremony
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		if ( (int) $row['expires_at'] < $now ) {
			$wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) );
			return null;
		}

		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE id = %d AND challenge_hash = %s',
				$table,
				(int) $row['id'],
				$hash
			)
		);
		if ( 1 !== (int) $deleted ) {
			return null;
		}

		$bound = $row['user_id'];
		if ( null === $bound || '' === $bound ) {
			$user_id = -1;
		} else {
			$user_id = (int) $bound;
		}

		return array(
			'challenge' => (string) $row['challenge'],
			'ceremony'  => (string) $row['ceremony'],
			'user_id'   => $user_id,
		);
	}
}
