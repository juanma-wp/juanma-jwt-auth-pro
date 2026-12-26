<?php
/**
 * In-memory wpdb for the email OTP SQL.
 *
 * The unit suite has no MySQL. This double runs the statements the OTP store
 * and rate limiter issue, including the single-row UPDATE that consumes a code.
 *
 * @package JM_JWTAuthPro
 */

/**
 * Enough of $wpdb to execute email OTP queries.
 */
class JMJAP_Email_Otp_Wpdb extends wpdb {

	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Last insert id.
	 *
	 * @var int
	 */
	public $insert_id = 0;

	/**
	 * Last error.
	 *
	 * @var string
	 */
	public $last_error = '';

	/**
	 * Queries after prepare().
	 *
	 * @var string[]
	 */
	public $queries = array();

	/**
	 * Code rows keyed by id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $otps = array();

	/**
	 * Rate-limit rows keyed by bucket.
	 *
	 * @var array<string, array{hits:int,window_start:int}>
	 */
	private $limits = array();

	/**
	 * Next code id.
	 *
	 * @var int
	 */
	private $next_id = 1;

	/**
	 * @return string
	 */
	public function get_charset_collate() {
		return 'utf8mb4_unicode_ci';
	}

	/**
	 * Replace %d and %s the way $wpdb->prepare() does for these queries.
	 *
	 * @param string $sql  SQL with placeholders.
	 * @param mixed  ...$args Values.
	 * @return string
	 */
	public function prepare( $sql, ...$args ) {
		$index = 0;
		$ready = preg_replace_callback(
			'/%(?:%|d|f|s|i)/',
			function ( $match ) use ( &$args, &$index ) {
				if ( '%%' === $match[0] ) {
					return '%';
				}
				if ( ! array_key_exists( $index, $args ) ) {
					throw new RuntimeException( 'Missing prepare argument for ' . $sql );
				}
				$value = $args[ $index ];
				++$index;
				if ( '%d' === $match[0] ) {
					return (string) (int) $value;
				}
				if ( '%f' === $match[0] ) {
					return (string) (float) $value;
				}
				if ( '%i' === $match[0] ) {
					return '`' . str_replace( '`', '', (string) $value ) . '`';
				}
				return "'" . addslashes( (string) $value ) . "'";
			},
			(string) $sql
		);

		return is_string( $ready ) ? $ready : (string) $sql;
	}

	/**
	 * @param string $sql    SQL.
	 * @param string $output Output format.
	 * @return array<string, mixed>|null
	 */
	public function get_row( $sql, $output = OBJECT ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		$sql = $this->normalize( $sql );
		$this->queries[] = $sql;
		if ( 1 !== preg_match( '/^SELECT id, code_hash, attempts, expires_at FROM `[^`]+` WHERE user_id = (\d+) AND consumed_at IS NULL ORDER BY id DESC LIMIT 1$/', $sql, $match ) ) {
			throw new RuntimeException( 'Unhandled get_row: ' . $sql );
		}

		$found = null;
		foreach ( $this->otps as $row ) {
			if ( (int) $row['user_id'] !== (int) $match[1] || null !== $row['consumed_at'] ) {
				continue;
			}
			if ( null === $found || (int) $row['id'] > (int) $found['id'] ) {
				$found = $row;
			}
		}

		return $found;
	}

	/**
	 * @param string $sql SQL.
	 * @return int|false
	 */
	public function query( $sql ) {
		$sql = $this->normalize( $sql );
		$this->queries[] = $sql;
		$this->last_error = '';

		if ( 1 === preg_match( '/^UPDATE `[^`]+` SET hits = hits \+ 1 WHERE bucket = \'([^\']*)\' AND window_start >= (\d+) AND hits < (\d+)$/', $sql, $match ) ) {
			return $this->increment_limit( $this->unquote( $match[1] ), (int) $match[2], (int) $match[3] );
		}

		if ( 1 === preg_match( '/^UPDATE `[^`]+` SET hits = 1, window_start = (\d+) WHERE bucket = \'([^\']*)\' AND window_start < (\d+)$/', $sql, $match ) ) {
			return $this->reset_limit( $this->unquote( $match[2] ), (int) $match[1], (int) $match[3] );
		}

		if ( 1 === preg_match( '/^INSERT INTO `[^`]+` \(bucket, hits, window_start\) VALUES \(\'([^\']*)\', 1, (\d+)\)$/', $sql, $match ) ) {
			return $this->insert_limit( $this->unquote( $match[1] ), (int) $match[2] );
		}

		if ( 1 === preg_match( '/^UPDATE `[^`]+` SET consumed_at = (\d+) WHERE user_id = (\d+) AND consumed_at IS NULL$/', $sql, $match ) ) {
			return $this->invalidate_user( (int) $match[2], (int) $match[1] );
		}

		if ( 1 === preg_match( '/^INSERT INTO `[^`]+` \(user_id, email_hash, code_hash, expires_at, created_at, attempts\) VALUES \((\d+), \'([^\']*)\', \'([^\']*)\', (\d+), (\d+), 0\)$/', $sql, $match ) ) {
			return $this->insert_otp( (int) $match[1], $this->unquote( $match[2] ), $this->unquote( $match[3] ), (int) $match[4], (int) $match[5] );
		}

		if ( 1 === preg_match( '/^UPDATE `[^`]+` SET consumed_at = (\d+) WHERE id = (\d+) AND consumed_at IS NULL AND expires_at >= (\d+) AND attempts < (\d+)$/', $sql, $match ) ) {
			return $this->consume_otp( (int) $match[2], (int) $match[1], (int) $match[3], (int) $match[4] );
		}

		if ( 1 === preg_match( '/^UPDATE `[^`]+` SET consumed_at = CASE WHEN \(attempts \+ 1\) >= (\d+) THEN (\d+) ELSE consumed_at END, attempts = attempts \+ 1 WHERE id = (\d+) AND consumed_at IS NULL AND attempts < (\d+)$/', $sql, $match ) ) {
			return $this->fail_otp( (int) $match[3], (int) $match[1], (int) $match[2], (int) $match[4] );
		}

		if ( 1 === preg_match( '/^UPDATE `[^`]+` SET consumed_at = (\d+) WHERE id = (\d+) AND consumed_at IS NULL AND expires_at < (\d+)$/', $sql, $match ) ) {
			return $this->expire_otp( (int) $match[2], (int) $match[1], (int) $match[3] );
		}

		if ( 1 === preg_match( '/^DELETE FROM `[^`]+` WHERE expires_at < (\d+) OR \(consumed_at IS NOT NULL AND consumed_at < (\d+)\)$/', $sql, $match ) ) {
			return $this->cleanup( (int) $match[1], (int) $match[2] );
		}

		throw new RuntimeException( 'Unhandled query: ' . $sql );
	}

	/**
	 * Stored code rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function otp_rows() {
		return $this->otps;
	}

	/**
	 * @param string $bucket Bucket.
	 * @param int    $opened Oldest window_start that is still open.
	 * @param int    $limit  Cap.
	 * @return int
	 */
	private function increment_limit( $bucket, $opened, $limit ) {
		if ( ! isset( $this->limits[ $bucket ] ) ) {
			return 0;
		}
		$row = $this->limits[ $bucket ];
		if ( $row['window_start'] < $opened || $row['hits'] >= $limit ) {
			return 0;
		}
		$this->limits[ $bucket ]['hits'] = $row['hits'] + 1;
		return 1;
	}

	/**
	 * @param string $bucket Bucket.
	 * @param int    $now    New window start.
	 * @param int    $opened Rows older than this are reset.
	 * @return int
	 */
	private function reset_limit( $bucket, $now, $opened ) {
		if ( ! isset( $this->limits[ $bucket ] ) || $this->limits[ $bucket ]['window_start'] >= $opened ) {
			return 0;
		}
		$this->limits[ $bucket ] = array(
			'hits'         => 1,
			'window_start' => $now,
		);
		return 1;
	}

	/**
	 * @param string $bucket Bucket.
	 * @param int    $now    Window start.
	 * @return int|false
	 */
	private function insert_limit( $bucket, $now ) {
		if ( isset( $this->limits[ $bucket ] ) ) {
			$this->last_error = 'Duplicate entry';
			return false;
		}
		$this->limits[ $bucket ] = array(
			'hits'         => 1,
			'window_start' => $now,
		);
		return 1;
	}

	/**
	 * @param int $user_id Owner.
	 * @param int $now     Consumed time.
	 * @return int
	 */
	private function invalidate_user( $user_id, $now ) {
		$updated = 0;
		foreach ( $this->otps as $id => $row ) {
			if ( (int) $row['user_id'] === $user_id && null === $row['consumed_at'] ) {
				$this->otps[ $id ]['consumed_at'] = $now;
				++$updated;
			}
		}
		return $updated;
	}

	/**
	 * @param int    $user_id    Owner.
	 * @param string $email_hash Email HMAC.
	 * @param string $code_hash  Code HMAC.
	 * @param int    $expires_at Expiry.
	 * @param int    $now        Created time.
	 * @return int
	 */
	private function insert_otp( $user_id, $email_hash, $code_hash, $expires_at, $now ) {
		$id = $this->next_id;
		++$this->next_id;
		$this->insert_id = $id;
		$this->otps[ $id ] = array(
			'id'          => $id,
			'user_id'     => $user_id,
			'email_hash'  => $email_hash,
			'code_hash'   => $code_hash,
			'expires_at'  => $expires_at,
			'created_at'  => $now,
			'consumed_at' => null,
			'attempts'    => 0,
		);
		return 1;
	}

	/**
	 * @param int $id           Row.
	 * @param int $now          Consumed time.
	 * @param int $not_before   Minimum expires_at.
	 * @param int $max_attempts Attempt cap.
	 * @return int
	 */
	private function consume_otp( $id, $now, $not_before, $max_attempts ) {
		if ( ! isset( $this->otps[ $id ] ) ) {
			return 0;
		}
		$row = $this->otps[ $id ];
		if ( null !== $row['consumed_at'] || (int) $row['expires_at'] < $not_before || (int) $row['attempts'] >= $max_attempts ) {
			return 0;
		}
		$this->otps[ $id ]['consumed_at'] = $now;
		return 1;
	}

	/**
	 * @param int $id           Row.
	 * @param int $max_attempts Cap.
	 * @param int $now          Time stored when the cap is reached.
	 * @param int $where_cap    WHERE attempts < this.
	 * @return int
	 */
	private function fail_otp( $id, $max_attempts, $now, $where_cap ) {
		if ( ! isset( $this->otps[ $id ] ) ) {
			return 0;
		}
		$row = $this->otps[ $id ];
		if ( null !== $row['consumed_at'] || (int) $row['attempts'] >= $where_cap ) {
			return 0;
		}
		$attempts = (int) $row['attempts'] + 1;
		$this->otps[ $id ]['attempts'] = $attempts;
		if ( $attempts >= $max_attempts ) {
			$this->otps[ $id ]['consumed_at'] = $now;
		}
		return 1;
	}

	/**
	 * @param int $id  Row.
	 * @param int $now Consumed time.
	 * @param int $now_again Expiry must be older than this.
	 * @return int
	 */
	private function expire_otp( $id, $now, $now_again ) {
		if ( ! isset( $this->otps[ $id ] ) ) {
			return 0;
		}
		$row = $this->otps[ $id ];
		if ( null !== $row['consumed_at'] || (int) $row['expires_at'] >= $now_again ) {
			return 0;
		}
		$this->otps[ $id ]['consumed_at'] = $now;
		return 1;
	}

	/**
	 * @param int $expires_before Delete when expiry is older.
	 * @param int $consumed_before Delete when consumed time is older.
	 * @return int
	 */
	private function cleanup( $expires_before, $consumed_before ) {
		$deleted = 0;
		foreach ( $this->otps as $id => $row ) {
			$expired  = (int) $row['expires_at'] < $expires_before;
			$consumed = null !== $row['consumed_at'] && (int) $row['consumed_at'] < $consumed_before;
			if ( $expired || $consumed ) {
				unset( $this->otps[ $id ] );
				++$deleted;
			}
		}
		return $deleted;
	}

	/**
	 * @param string $sql SQL.
	 * @return string
	 */
	private function normalize( $sql ) {
		$collapsed = preg_replace( '/\s+/', ' ', trim( (string) $sql ) );
		return is_string( $collapsed ) ? $collapsed : trim( (string) $sql );
	}

	/**
	 * @param string $value SQL string contents.
	 * @return string
	 */
	private function unquote( $value ) {
		return stripslashes( $value );
	}
}
