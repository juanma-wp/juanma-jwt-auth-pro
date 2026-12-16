<?php
/**
 * WebAuthn ceremony wrapper around the prefixed lbuchs/webauthn library.
 *
 * The library checks the attestation or assertion signature, the RP ID hash,
 * user presence, user verification, and the signature counter. This class
 * adds an exact origin allowlist before that, because the library treats the
 * RP ID as a suffix of the host without requiring a dot boundary.
 *
 * Attestation is requested as "none". packed, apple, android-key, tpm and
 * fido-u2f are still accepted when an authenticator sends them. Their
 * signatures are checked locally. The FIDO metadata service is never called,
 * and android-safetynet is not accepted.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The WebAuthn library's public objects use the spec's camelCase names.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

/**
 * Build WebAuthn options and verify browser responses.
 */
class JuanMa_JWT_Passkey_Ceremony {

	const LIBRARY = 'JuanmaJwtAuthPro\\Vendor\\lbuchs\\WebAuthn\\WebAuthn';

	/**
	 * Formats whose signatures the library can check without a network call.
	 *
	 * @var string[]
	 */
	private static $formats = array( 'none', 'packed', 'apple', 'android-key', 'tpm', 'fido-u2f' );

	/**
	 * PublicKeyCredentialCreationOptions for an authenticated user.
	 *
	 * @param string             $user_handle   Raw user handle, 1 to 64 bytes.
	 * @param string             $user_name     Account login.
	 * @param string             $display_name  Account display name.
	 * @param array<int, string> $exclude_ids Raw credential ids to exclude.
	 * @return array<string, mixed>|WP_Error
	 */
	public function creation_options( string $user_handle, string $user_name, string $display_name, array $exclude_ids ) {
		$library = $this->library( JuanMa_JWT_Passkey_Config::rp_name(), JuanMa_JWT_Passkey_Config::rp_id() );
		if ( is_wp_error( $library ) ) {
			return $library;
		}

		try {
			$args = $library->getCreateArgs(
				$user_handle,
				$user_name,
				$display_name,
				JuanMa_JWT_Passkey_Config::challenge_ttl(),
				'required',
				true,
				null,
				$exclude_ids
			);
		} catch ( \Throwable $exception ) {
			return $this->library_error( $exception, 'passkey_rejected' );
		}

		if ( isset( $args->publicKey->extensions ) ) {
			unset( $args->publicKey->extensions );
		}
		$args->publicKey->attestation = 'none';

		$options = $this->to_array( $args );
		if ( ! is_array( $options ) || empty( $options['publicKey']['challenge'] ) ) {
			return wp_auth_jwt_error_response( 'passkey_rejected', 'Could not create a passkey challenge', 500 );
		}

		return $options;
	}

	/**
	 * PublicKeyCredentialRequestOptions.
	 *
	 * @param array<int, array<string, mixed>> $credentials Credentials to allow. Empty for discoverable login.
	 * @param bool                             $include_allow_list Whether to send allowCredentials.
	 * @return array<string, mixed>|WP_Error
	 */
	public function request_options( array $credentials, bool $include_allow_list ) {
		$library = $this->library( JuanMa_JWT_Passkey_Config::rp_name(), JuanMa_JWT_Passkey_Config::rp_id() );
		if ( is_wp_error( $library ) ) {
			return $library;
		}

		$ids = array();
		if ( $include_allow_list ) {
			foreach ( $credentials as $credential ) {
				if ( empty( $credential['credential_id'] ) || ! is_string( $credential['credential_id'] ) ) {
					continue;
				}
				$raw = JuanMa_JWT_Passkey_Codec::base64url_decode( $credential['credential_id'] );
				if ( is_string( $raw ) && '' !== $raw ) {
					$ids[] = $raw;
				}
			}
		}

		try {
			$args = $library->getGetArgs(
				$ids,
				JuanMa_JWT_Passkey_Config::challenge_ttl(),
				true,
				true,
				true,
				true,
				true
			);
		} catch ( \Throwable $exception ) {
			return $this->library_error( $exception, 'passkey_rejected' );
		}

		$options = $this->to_array( $args );
		if ( ! is_array( $options ) || empty( $options['publicKey']['challenge'] ) ) {
			return wp_auth_jwt_error_response( 'passkey_rejected', 'Could not create a passkey challenge', 500 );
		}

		unset( $options['publicKey']['allowCredentials'] );
		if ( $include_allow_list && ! empty( $credentials ) ) {
			$allow = array();
			foreach ( $credentials as $credential ) {
				if ( empty( $credential['credential_id'] ) || ! is_string( $credential['credential_id'] ) ) {
					continue;
				}
				$entry      = array(
					'type' => 'public-key',
					'id'   => $credential['credential_id'],
				);
				$transports = self::parse_transports( isset( $credential['transports'] ) ? (string) $credential['transports'] : '' );
				if ( ! empty( $transports ) ) {
					$entry['transports'] = $transports;
				}
				$allow[] = $entry;
			}
			if ( ! empty( $allow ) ) {
				$options['publicKey']['allowCredentials'] = $allow;
			}
		}

		return $options;
	}

	/**
	 * Verify a registration response.
	 *
	 * @param string $client_data_json   Raw clientDataJSON bytes.
	 * @param string $attestation_object Raw attestationObject bytes.
	 * @param string $challenge_raw      Challenge bytes issued by this site.
	 * @return array{credential_id:string,public_key:string,sign_count:int,aaguid:string}|WP_Error
	 */
	public function verify_registration( string $client_data_json, string $attestation_object, string $challenge_raw ) {
		$client = $this->assert_client_data( $client_data_json, 'webauthn.create' );
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		$library = $this->library( JuanMa_JWT_Passkey_Config::rp_name(), JuanMa_JWT_Passkey_Config::rp_id() );
		if ( is_wp_error( $library ) ) {
			return $library;
		}

		try {
			$data = $library->processCreate(
				$client_data_json,
				$attestation_object,
				$challenge_raw,
				true,
				true,
				false
			);
		} catch ( \Throwable $exception ) {
			return $this->library_error( $exception, 'passkey_rejected' );
		}

		$credential_id = isset( $data->credentialId ) ? (string) $data->credentialId : '';
		$public_key    = isset( $data->credentialPublicKey ) ? (string) $data->credentialPublicKey : '';
		$length        = strlen( $credential_id );
		if ( $length < 16 || $length > 1023 || '' === $public_key ) {
			return wp_auth_jwt_error_response( 'passkey_rejected', 'The passkey could not be verified', 400 );
		}
		if ( false === openssl_pkey_get_public( $public_key ) ) {
			return wp_auth_jwt_error_response( 'passkey_rejected', 'The passkey could not be verified', 400 );
		}

		$counter = isset( $data->signatureCounter ) ? (int) $data->signatureCounter : 0;
		if ( $counter < 0 ) {
			$counter = 0;
		}

		return array(
			'credential_id' => $credential_id,
			'public_key'    => $public_key,
			'sign_count'    => $counter,
			'aaguid'        => self::format_aaguid( isset( $data->AAGUID ) ? (string) $data->AAGUID : '' ),
		);
	}

	/**
	 * Verify an authentication assertion.
	 *
	 * @param string $client_data_json Raw clientDataJSON bytes.
	 * @param string $authenticator_data Raw authenticatorData bytes.
	 * @param string $signature        Raw signature bytes.
	 * @param string $public_key_pem   Stored PEM public key.
	 * @param string $challenge_raw    Challenge bytes issued by this site.
	 * @param int    $prev_sign_count  Stored counter.
	 * @return array{sign_count:int}|WP_Error
	 */
	public function verify_assertion( string $client_data_json, string $authenticator_data, string $signature, string $public_key_pem, string $challenge_raw, int $prev_sign_count ) {
		$client = $this->assert_client_data( $client_data_json, 'webauthn.get' );
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		$library = $this->library( JuanMa_JWT_Passkey_Config::rp_name(), JuanMa_JWT_Passkey_Config::rp_id() );
		if ( is_wp_error( $library ) ) {
			return $library;
		}

		try {
			$library->processGet(
				$client_data_json,
				$authenticator_data,
				$signature,
				$public_key_pem,
				$challenge_raw,
				$prev_sign_count,
				true,
				true
			);
		} catch ( \Throwable $exception ) {
			$code = 'invalid_credentials';
			if ( $exception instanceof \Exception && in_array( (int) $exception->getCode(), array( 4, 5 ), true ) ) {
				$code = 'passkey_origin';
			}
			return $this->library_error( $exception, $code );
		}

		$next = $library->getSignatureCounter();
		if ( ! is_int( $next ) || $next < 0 ) {
			$next = 0;
		}

		return array( 'sign_count' => $next );
	}

	/**
	 * Challenge string inside clientDataJSON.
	 *
	 * @param string $client_data_json Raw clientDataJSON.
	 * @return string|null
	 */
	public static function challenge_from_client_data( string $client_data_json ) {
		$decoded = json_decode( $client_data_json, true );
		if ( ! is_array( $decoded ) || empty( $decoded['challenge'] ) || ! is_string( $decoded['challenge'] ) ) {
			return null;
		}
		return $decoded['challenge'];
	}

	/**
	 * Comma-separated transports to a list of known values.
	 *
	 * @param string $stored Stored transports.
	 * @return string[]
	 */
	public static function parse_transports( string $stored ): array {
		$allowed = array( 'usb', 'nfc', 'ble', 'internal', 'hybrid', 'smart-card' );
		$found   = array();
		foreach ( explode( ',', $stored ) as $transport ) {
			$transport = strtolower( trim( $transport ) );
			if ( in_array( $transport, $allowed, true ) ) {
				$found[] = $transport;
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Sanitize transports from a registration response.
	 *
	 * @param mixed $value List or comma-separated string.
	 * @return string
	 */
	public static function sanitize_transports( $value ): string {
		$items = array();
		if ( is_string( $value ) ) {
			$items = explode( ',', $value );
		} elseif ( is_array( $value ) ) {
			$items = $value;
		}

		$clean = array();
		foreach ( $items as $item ) {
			if ( is_string( $item ) ) {
				$clean[] = $item;
			}
		}

		return implode( ',', self::parse_transports( implode( ',', $clean ) ) );
	}

	/**
	 * 16-byte AAGUID as a UUID string.
	 *
	 * @param string $binary Raw AAGUID.
	 * @return string
	 */
	public static function format_aaguid( string $binary ): string {
		if ( 16 !== strlen( $binary ) ) {
			return '';
		}
		$hex = bin2hex( $binary );
		return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20 );
	}

	/**
	 * Friendly name, or "Passkey".
	 *
	 * @param string $name Requested name.
	 * @return string
	 */
	public static function sanitize_name( string $name ): string {
		$name = sanitize_text_field( $name );
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, 100 );
		} elseif ( strlen( $name ) > 100 ) {
			$name = substr( $name, 0, 100 );
		}
		if ( '' === $name ) {
			return 'Passkey';
		}
		return $name;
	}

	/**
	 * Build the prefixed WebAuthn library for this relying party.
	 *
	 * @param string $rp_name RP name.
	 * @param string $rp_id   RP ID.
	 * @return object|WP_Error
	 */
	private function library( string $rp_name, string $rp_id ) {
		if ( ! class_exists( self::LIBRARY ) ) {
			return wp_auth_jwt_error_response(
				'passkey_not_configured',
				'Passkey support is not installed',
				500
			);
		}

		$buffer = 'JuanmaJwtAuthPro\\Vendor\\lbuchs\\WebAuthn\\Binary\\ByteBuffer';
		if ( class_exists( $buffer ) ) {
			$buffer::$useBase64UrlEncoding = true;
		}

		try {
			$class = self::LIBRARY;
			return new $class( $rp_name, $rp_id, self::$formats, true );
		} catch ( \Throwable $exception ) {
			return $this->library_error( $exception, 'passkey_not_configured' );
		}
	}

	/**
	 * Origin, type, and cross-origin checks before the library runs.
	 *
	 * @param string $client_data_json Raw clientDataJSON.
	 * @param string $expected_type    webauthn.create or webauthn.get.
	 * @return true|WP_Error
	 */
	private function assert_client_data( string $client_data_json, string $expected_type ) {
		$decoded = json_decode( $client_data_json, true );
		if ( ! is_array( $decoded ) ) {
			return wp_auth_jwt_error_response( 'invalid_passkey', 'The passkey response is not valid', 400 );
		}
		if ( ! isset( $decoded['type'] ) || $expected_type !== $decoded['type'] ) {
			return wp_auth_jwt_error_response( 'invalid_passkey', 'The passkey response is not valid', 400 );
		}
		if ( isset( $decoded['crossOrigin'] ) && true === $decoded['crossOrigin'] ) {
			return wp_auth_jwt_error_response( 'passkey_origin', 'The passkey origin is not allowed', 400 );
		}
		$origin = isset( $decoded['origin'] ) && is_string( $decoded['origin'] ) ? $decoded['origin'] : '';
		if ( ! JuanMa_JWT_Passkey_Config::origin_allowed( $origin ) ) {
			return wp_auth_jwt_error_response( 'passkey_origin', 'The passkey origin is not allowed', 400 );
		}

		return true;
	}

	/**
	 * JSON-encode a library value into an array.
	 *
	 * @param object $value Library value.
	 * @return array<string, mixed>|null
	 */
	private function to_array( $value ) {
		$json = wp_json_encode( $value );
		if ( ! is_string( $json ) ) {
			return null;
		}
		$decoded = json_decode( $json, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Map a library failure to a client error without its internal detail.
	 *
	 * @param \Throwable $exception Library exception.
	 * @param string     $code      Public error code.
	 * @return WP_Error
	 */
	private function library_error( \Throwable $exception, string $code ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Gated by WP_DEBUG. The message does not include keys or tokens.
			error_log( 'JuanMa JWT Auth Pro passkey: ' . $exception->getMessage() );
		}

		if ( 'invalid_credentials' === $code ) {
			return wp_auth_jwt_error_response( 'invalid_credentials', 'Invalid credentials', 403 );
		}
		if ( 'passkey_origin' === $code ) {
			return wp_auth_jwt_error_response( 'passkey_origin', 'The passkey origin is not allowed', 400 );
		}
		if ( 'passkey_not_configured' === $code ) {
			return wp_auth_jwt_error_response( 'passkey_not_configured', 'Passkeys are not configured for this site', 500 );
		}

		return wp_auth_jwt_error_response( 'passkey_rejected', 'The passkey could not be verified', 400 );
	}
}
