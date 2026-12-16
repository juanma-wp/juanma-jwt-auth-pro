<?php
/**
 * In-memory passkey stores and a local ES256 authenticator for unit tests.
 *
 * @package JM_JWTAuthPro
 */

/**
 * Binary CBOR value.
 */
class JMJAP_Cbor_Bytes {

	/**
	 * @var string
	 */
	public $data;

	/**
	 * @param string $data Bytes.
	 */
	public function __construct( $data ) {
		$this->data = (string) $data;
	}
}

/**
 * Minimal CBOR encoder for the WebAuthn structures these tests build.
 */
class JMJAP_Cbor {

	/**
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function encode( $value ) {
		if ( $value instanceof JMJAP_Cbor_Bytes ) {
			return self::header( 2, strlen( $value->data ) ) . $value->data;
		}
		if ( is_int( $value ) ) {
			if ( $value >= 0 ) {
				return self::header( 0, $value );
			}
			return self::header( 1, -1 - $value );
		}
		if ( is_string( $value ) ) {
			return self::header( 3, strlen( $value ) ) . $value;
		}
		if ( is_array( $value ) ) {
			$body = '';
			foreach ( $value as $item ) {
				$body .= self::encode( $item[0] ) . self::encode( $item[1] );
			}
			return self::header( 5, count( $value ) ) . $body;
		}
		return '';
	}

	/**
	 * @param int $major Major type.
	 * @param int $value Length or integer.
	 * @return string
	 */
	private static function header( $major, $value ) {
		$head = $major << 5;
		if ( $value < 24 ) {
			return chr( $head | $value );
		}
		if ( $value < 256 ) {
			return chr( $head | 24 ) . chr( $value );
		}
		if ( $value < 65536 ) {
			return chr( $head | 25 ) . pack( 'n', $value );
		}
		return chr( $head | 26 ) . pack( 'N', $value );
	}
}

/**
 * Software authenticator that speaks just enough WebAuthn for the plugin.
 */
class JMJAP_Passkey_Client {

	/**
	 * @var \OpenSSLAsymmetricKey|resource
	 */
	private $private;

	/**
	 * @var string
	 */
	private $credential_id;

	/**
	 * @var string
	 */
	private $rp_id;

	/**
	 * @var string
	 */
	private $origin;

	/**
	 * @param string $rp_id  Relying party ID.
	 * @param string $origin Origin.
	 */
	public function __construct( $rp_id, $origin ) {
		$this->rp_id         = (string) $rp_id;
		$this->origin        = (string) $origin;
		$this->credential_id = random_bytes( 16 );
		$this->private       = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_EC,
				'curve_name'       => 'prime256v1',
			)
		);
	}

	/**
	 * @return string
	 */
	public function credential_id() {
		return JuanMa_JWT_Passkey_Codec::base64url_encode( $this->credential_id );
	}

	/**
	 * Registration response for a server challenge.
	 *
	 * @param string $challenge_b64 Base64url challenge.
	 * @param int    $sign_count    Initial counter.
	 * @param string $name          Friendly name.
	 * @return array<string, mixed>
	 */
	public function register( $challenge_b64, $sign_count = 0, $name = 'Laptop' ) {
		$client = $this->client_data( 'webauthn.create', $challenge_b64 );
		$auth   = $this->authenticator_data( true, $sign_count );
		$object = JMJAP_Cbor::encode(
			array(
				array( 'fmt', 'none' ),
				array( 'attStmt', array() ),
				array( 'authData', new JMJAP_Cbor_Bytes( $auth ) ),
			)
		);

		return array(
			'id'          => $this->credential_id(),
			'rawId'       => $this->credential_id(),
			'type'        => 'public-key',
			'name'        => $name,
			'transports'  => array( 'internal', 'hybrid' ),
			'response'    => array(
				'clientDataJSON'    => JuanMa_JWT_Passkey_Codec::base64url_encode( $client ),
				'attestationObject' => JuanMa_JWT_Passkey_Codec::base64url_encode( $object ),
			),
		);
	}

	/**
	 * Assertion for a server challenge.
	 *
	 * @param string      $challenge_b64 Base64url challenge.
	 * @param int         $sign_count    Counter to report.
	 * @param string|null $user_handle   Raw user handle.
	 * @param string|null $origin        Origin override.
	 * @return array<string, mixed>
	 */
	public function authenticate( $challenge_b64, $sign_count, $user_handle = null, $origin = null ) {
		$previous    = $this->origin;
		if ( is_string( $origin ) ) {
			$this->origin = $origin;
		}
		$client      = $this->client_data( 'webauthn.get', $challenge_b64 );
		$this->origin = $previous;
		$auth = $this->authenticator_data( false, $sign_count );
		$der  = '';
		openssl_sign( $auth . hash( 'sha256', $client, true ), $der, $this->private, OPENSSL_ALGO_SHA256 );
		// web-auth/cose-lib expects the COSE signature (raw R||S), not OpenSSL's DER encoding.
		$signature = \JuanmaJwtAuthPro\Vendor\Cose\Algorithm\Signature\ECDSA\ECSignature::fromAsn1( $der, 64 );

		$response = array(
			'clientDataJSON'    => JuanMa_JWT_Passkey_Codec::base64url_encode( $client ),
			'authenticatorData' => JuanMa_JWT_Passkey_Codec::base64url_encode( $auth ),
			'signature'         => JuanMa_JWT_Passkey_Codec::base64url_encode( $signature ),
		);
		if ( is_string( $user_handle ) ) {
			$response['userHandle'] = JuanMa_JWT_Passkey_Codec::base64url_encode( $user_handle );
		}

		return array(
			'id'       => $this->credential_id(),
			'type'     => 'public-key',
			'response' => $response,
		);
	}

	/**
	 * @param string $type           webauthn.create or webauthn.get.
	 * @param string $challenge_b64  Challenge.
	 * @return string
	 */
	private function client_data( $type, $challenge_b64 ) {
		return '{"type":"' . $type . '","challenge":"' . $challenge_b64 . '","origin":"' . $this->origin . '","crossOrigin":false}';
	}

	/**
	 * @param bool $attested   Include attested credential data.
	 * @param int  $sign_count Counter.
	 * @return string
	 */
	private function authenticator_data( $attested, $sign_count ) {
		$flags = $attested ? ( 0x01 | 0x04 | 0x40 ) : ( 0x01 | 0x04 );
		$data  = hash( 'sha256', $this->rp_id, true ) . chr( $flags ) . pack( 'N', $sign_count );
		if ( ! $attested ) {
			return $data;
		}

		$details = openssl_pkey_get_details( $this->private );
		$x       = str_pad( $details['ec']['x'], 32, "\0", STR_PAD_LEFT );
		$y       = str_pad( $details['ec']['y'], 32, "\0", STR_PAD_LEFT );
		$cose    = JMJAP_Cbor::encode(
			array(
				array( 1, 2 ),
				array( 3, -7 ),
				array( -1, 1 ),
				array( -2, new JMJAP_Cbor_Bytes( $x ) ),
				array( -3, new JMJAP_Cbor_Bytes( $y ) ),
			)
		);

		return $data . str_repeat( "\0", 16 ) . pack( 'n', strlen( $this->credential_id ) ) . $this->credential_id . $cose;
	}
}

/**
 * Credential rows kept in memory.
 */
class JMJAP_Memory_Credentials implements JuanMa_JWT_Passkey_Credential_Repository {

	/**
	 * @var array<int, array<string, mixed>>
	 */
	public $rows = array();

	/**
	 * @var int
	 */
	private $next = 1;

	/**
	 * @param array<string, mixed> $row Row.
	 * @return int
	 */
	public function insert( array $row ): int {
		$id             = $this->next++;
		$row['id']           = $id;
		$row['last_used_at'] = null;
		if ( ! isset( $row['status'] ) || '' === $row['status'] ) {
			$row['status'] = 'active';
		}
		$this->rows[ $id ] = $row;
		return $id;
	}

	/**
	 * @param string $credential_id_b64 Credential id.
	 * @return array<string, mixed>|null
	 */
	public function find_by_credential_id( string $credential_id_b64 ) {
		$raw = JuanMa_JWT_Passkey_Codec::base64url_decode( $credential_id_b64 );
		if ( null === $raw ) {
			return null;
		}
		$hash = hash( 'sha256', $raw );
		foreach ( $this->rows as $row ) {
			if ( isset( $row['credential_id_hash'] ) && hash_equals( (string) $row['credential_id_hash'], $hash ) ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * @param int $user_id Owner.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_for_user( int $user_id ): array {
		$found = array();
		foreach ( $this->rows as $row ) {
			$status = isset( $row['status'] ) ? (string) $row['status'] : 'active';
			if ( (int) $row['user_id'] === $user_id && 'active' === $status ) {
				$found[] = $row;
			}
		}
		return $found;
	}

	/**
	 * @param int $id Row id.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ) {
		return isset( $this->rows[ $id ] ) ? $this->rows[ $id ] : null;
	}

	/**
	 * @param int    $id      Row id.
	 * @param int    $user_id Owner.
	 * @param string $name    Name.
	 * @return bool
	 */
	public function rename( int $id, int $user_id, string $name ): bool {
		if ( ! isset( $this->rows[ $id ] ) || (int) $this->rows[ $id ]['user_id'] !== $user_id ) {
			return false;
		}
		$this->rows[ $id ]['name'] = $name;
		return true;
	}

	/**
	 * @param int $id      Row id.
	 * @param int $user_id Owner.
	 * @return bool
	 */
	public function delete( int $id, int $user_id ): bool {
		if ( ! isset( $this->rows[ $id ] ) || (int) $this->rows[ $id ]['user_id'] !== $user_id ) {
			return false;
		}
		if ( isset( $this->rows[ $id ]['status'] ) && 'active' !== $this->rows[ $id ]['status'] ) {
			return false;
		}
		$this->rows[ $id ]['status'] = 'revoked';
		return true;
	}

	/**
	 * Advance the counter only when it still matches the checked value.
	 *
	 * @param int $id           Row id.
	 * @param int $expected     Expected counter.
	 * @param int $next         Next counter.
	 * @param int $last_used_at Time.
	 * @return bool
	 */
	public function compare_and_set_usage( int $id, int $expected, int $next, int $last_used_at ): bool {
		if ( ! isset( $this->rows[ $id ] ) || (int) $this->rows[ $id ]['sign_count'] !== $expected ) {
			return false;
		}
		$this->rows[ $id ]['sign_count']   = $next;
		$this->rows[ $id ]['last_used_at'] = $last_used_at;
		return true;
	}
}

/**
 * Single-use challenges kept in memory.
 */
class JMJAP_Memory_Challenges implements JuanMa_JWT_Passkey_Challenge_Repository {

	/**
	 * @var array<int, array<string, mixed>>
	 */
	public $rows = array();

	/**
	 * @param string $challenge_b64 Challenge.
	 * @param string $ceremony      Ceremony.
	 * @param int    $user_id       Bound user.
	 * @param int    $expires_at    Expiry.
	 * @return bool
	 */
	public function put( string $challenge_b64, string $ceremony, int $user_id, int $expires_at ): bool {
		$raw = JuanMa_JWT_Passkey_Codec::base64url_decode( $challenge_b64 );
		if ( null === $raw || '' === $raw ) {
			return false;
		}
		$this->rows[] = array(
			'challenge'  => JuanMa_JWT_Passkey_Codec::base64url_encode( $raw ),
			'hash'       => hash( 'sha256', $raw ),
			'ceremony'   => $ceremony,
			'user_id'    => $user_id < 0 ? -1 : $user_id,
			'expires_at' => $expires_at,
		);
		return true;
	}

	/**
	 * @param string $challenge_b64 Challenge.
	 * @param string $ceremony      Ceremony.
	 * @param int    $now           Now.
	 * @return array{challenge:string,ceremony:string,user_id:int}|null
	 */
	public function consume( string $challenge_b64, string $ceremony, int $now ) {
		$raw = JuanMa_JWT_Passkey_Codec::base64url_decode( $challenge_b64 );
		if ( null === $raw || '' === $raw ) {
			return null;
		}
		$hash = hash( 'sha256', $raw );
		foreach ( $this->rows as $index => $row ) {
			if ( ! hash_equals( (string) $row['hash'], $hash ) || $row['ceremony'] !== $ceremony ) {
				continue;
			}
			unset( $this->rows[ $index ] );
			if ( (int) $row['expires_at'] < $now ) {
				return null;
			}
			return array(
				'challenge' => (string) $row['challenge'],
				'ceremony'  => (string) $row['ceremony'],
				'user_id'   => (int) $row['user_id'],
			);
		}
		return null;
	}

	/**
	 * Force every stored challenge to be expired.
	 */
	public function expire_all() {
		foreach ( $this->rows as $index => $row ) {
			$this->rows[ $index ]['expires_at'] = time() - 30;
		}
	}
}

/**
 * In-memory attempt counter with the same window rules as the SQL limiter.
 */
class JMJAP_Memory_Rate_Limiter implements JuanMa_JWT_Passkey_Rate_Limiter {

	/**
	 * @var int
	 */
	private $limit;

	/**
	 * @var int
	 */
	private $window;

	/**
	 * @var array<string, array{hits:int,window_start:int}>
	 */
	private $rows = array();

	/**
	 * @param int $limit  Maximum hits per window.
	 * @param int $window Window length in seconds.
	 */
	public function __construct( $limit, $window ) {
		$this->limit  = (int) $limit;
		$this->window = (int) $window;
	}

	/**
	 * @param string $bucket Bucket.
	 * @return bool
	 */
	public function allow( string $bucket ): bool {
		$now    = time();
		$opened = $now - $this->window;
		if ( ! isset( $this->rows[ $bucket ] ) || $this->rows[ $bucket ]['window_start'] < $opened ) {
			$this->rows[ $bucket ] = array(
				'hits'         => 1,
				'window_start' => $now,
			);
			return true;
		}
		if ( $this->rows[ $bucket ]['hits'] >= $this->limit ) {
			return false;
		}
		++$this->rows[ $bucket ]['hits'];
		return true;
	}
}
