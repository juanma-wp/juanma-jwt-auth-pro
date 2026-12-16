<?php
/**
 * WebAuthn ceremony wrapper around the prefixed web-auth/webauthn-lib.
 *
 * The library checks the attestation or assertion signature, the RP ID hash,
 * user presence, user verification, and the signature counter. This class
 * still applies the site's exact origin allowlist first. Attestation is
 * "none" only, so no attestation statement is verified and the FIDO metadata
 * service is never called. A counter that stays at 0 is accepted by the
 * library before this plugin's compare-and-set.
 *
 * web-auth/webauthn-lib 4.9 reads rpId on creation options, which do not
 * declare that property, and then falls through to rp->id. The warning is
 * ignored for that property only.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use JuanmaJwtAuthPro\Vendor\Symfony\Component\Uid\Uuid;
use JuanmaJwtAuthPro\Vendor\Webauthn\AttestationStatement\AttestationObjectLoader;
use JuanmaJwtAuthPro\Vendor\Webauthn\AttestationStatement\AttestationStatementSupportManager;
use JuanmaJwtAuthPro\Vendor\Webauthn\AuthenticatorAssertionResponse;
use JuanmaJwtAuthPro\Vendor\Webauthn\AuthenticatorAssertionResponseValidator;
use JuanmaJwtAuthPro\Vendor\Webauthn\AuthenticatorAttestationResponse;
use JuanmaJwtAuthPro\Vendor\Webauthn\AuthenticatorAttestationResponseValidator;
use JuanmaJwtAuthPro\Vendor\Webauthn\AuthenticatorSelectionCriteria;
use JuanmaJwtAuthPro\Vendor\Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use JuanmaJwtAuthPro\Vendor\Webauthn\Exception\CounterException;
use JuanmaJwtAuthPro\Vendor\Webauthn\PublicKeyCredentialCreationOptions;
use JuanmaJwtAuthPro\Vendor\Webauthn\PublicKeyCredentialDescriptor;
use JuanmaJwtAuthPro\Vendor\Webauthn\PublicKeyCredentialLoader;
use JuanmaJwtAuthPro\Vendor\Webauthn\PublicKeyCredentialParameters;
use JuanmaJwtAuthPro\Vendor\Webauthn\PublicKeyCredentialRequestOptions;
use JuanmaJwtAuthPro\Vendor\Webauthn\PublicKeyCredentialRpEntity;
use JuanmaJwtAuthPro\Vendor\Webauthn\PublicKeyCredentialSource;
use JuanmaJwtAuthPro\Vendor\Webauthn\PublicKeyCredentialUserEntity;
use JuanmaJwtAuthPro\Vendor\Webauthn\TrustPath\EmptyTrustPath;

// The WebAuthn library's public objects use the spec's camelCase names.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

/**
 * Build WebAuthn options and verify browser responses.
 */
class JuanMa_JWT_Passkey_Ceremony {

	const LIBRARY = 'JuanmaJwtAuthPro\\Vendor\\Webauthn\\AuthenticatorAttestationResponseValidator';

	/**
	 * PublicKeyCredentialCreationOptions for an authenticated user.
	 *
	 * @param string             $user_handle  Raw user handle, 1 to 64 bytes.
	 * @param string             $user_name    Account login.
	 * @param string             $display_name Account display name.
	 * @param array<int, string> $exclude_ids  Raw credential ids to exclude.
	 * @return array<string, mixed>|WP_Error
	 */
	public function creation_options( string $user_handle, string $user_name, string $display_name, array $exclude_ids ) {
		if ( ! $this->library_ready() ) {
			return $this->not_installed();
		}

		$challenge = random_bytes( 32 );
		$encoded   = JuanMa_JWT_Passkey_Codec::base64url_encode( $challenge );
		$exclude   = array();
		foreach ( $exclude_ids as $raw ) {
			if ( ! is_string( $raw ) || '' === $raw ) {
				continue;
			}
			$exclude[] = array(
				'type' => 'public-key',
				'id'   => JuanMa_JWT_Passkey_Codec::base64url_encode( $raw ),
			);
		}

		$public_key = array(
			'rp'                     => array(
				'name' => JuanMa_JWT_Passkey_Config::rp_name(),
				'id'   => JuanMa_JWT_Passkey_Config::rp_id(),
			),
			'user'                   => array(
				'name'        => $user_name,
				'id'          => JuanMa_JWT_Passkey_Codec::base64url_encode( $user_handle ),
				'displayName' => '' !== $display_name ? $display_name : $user_name,
			),
			'challenge'              => $encoded,
			'pubKeyCredParams'       => array(
				array(
					'type' => 'public-key',
					'alg'  => -7,
				),
				array(
					'type' => 'public-key',
					'alg'  => -257,
				),
			),
			'timeout'                => JuanMa_JWT_Passkey_Config::challenge_ttl() * 1000,
			'attestation'            => 'none',
			'authenticatorSelection' => array(
				'residentKey'        => 'required',
				'requireResidentKey' => true,
				'userVerification'   => 'required',
			),
		);
		if ( ! empty( $exclude ) ) {
			$public_key['excludeCredentials'] = $exclude;
		}

		return array( 'publicKey' => $public_key );
	}

	/**
	 * PublicKeyCredentialRequestOptions.
	 *
	 * @param array<int, array<string, mixed>> $credentials        Credentials to allow. Empty for discoverable login.
	 * @param bool                             $include_allow_list Whether to send allowCredentials.
	 * @return array<string, mixed>|WP_Error
	 */
	public function request_options( array $credentials, bool $include_allow_list ) {
		if ( ! $this->library_ready() ) {
			return $this->not_installed();
		}

		$public_key = array(
			'challenge'        => JuanMa_JWT_Passkey_Codec::base64url_encode( random_bytes( 32 ) ),
			'timeout'          => JuanMa_JWT_Passkey_Config::challenge_ttl() * 1000,
			'rpId'             => JuanMa_JWT_Passkey_Config::rp_id(),
			'userVerification' => 'required',
		);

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
				$public_key['allowCredentials'] = $allow;
			}
		}

		return array( 'publicKey' => $public_key );
	}

	/**
	 * Verify a registration response.
	 *
	 * The stored public key is the COSE key bytes, base64url encoded. This
	 * branch has not shipped credentials, so older PEM rows are not migrated.
	 *
	 * @param array<string, mixed> $payload       Browser credential JSON.
	 * @param string               $challenge_raw Challenge bytes issued by this site.
	 * @param string               $user_handle   Raw user handle sent in the creation options.
	 * @return array{credential_id:string,public_key:string,sign_count:int,aaguid:string}|WP_Error
	 */
	public function verify_registration( array $payload, string $challenge_raw, string $user_handle ) {
		$client_data = $this->client_data_bytes( $payload );
		if ( is_wp_error( $client_data ) ) {
			return $client_data;
		}
		$client = $this->assert_client_data( $client_data, 'webauthn.create' );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		if ( ! $this->library_ready() ) {
			return $this->not_installed();
		}

		try {
			$credential = $this->load_credential( $payload );
			$response   = $credential->response;
			if ( ! $response instanceof AuthenticatorAttestationResponse ) {
				return wp_auth_jwt_error_response( 'invalid_passkey', 'The passkey response is not valid', 400 );
			}

			$options = $this->creation_options_object( $challenge_raw, $user_handle );
			$source  = $this->without_rpid_notice(
				static function () use ( $response, $options ) {
					$factory = new CeremonyStepManagerFactory();
					$factory->setSecuredRelyingPartyId( array( 'localhost' ) );
					$validator = AuthenticatorAttestationResponseValidator::create(
						null,
						null,
						null,
						null,
						null,
						$factory->creationCeremony()
					);
					return $validator->check( $response, $options, JuanMa_JWT_Passkey_Config::rp_id() );
				}
			);
		} catch ( \Throwable $exception ) {
			return $this->library_error( $exception, $this->failure_code( $exception ) );
		}

		if ( ! $source instanceof PublicKeyCredentialSource || '' === $source->credentialPublicKey ) {
			return wp_auth_jwt_error_response( 'passkey_rejected', 'The passkey could not be verified', 400 );
		}

		return array(
			'credential_id' => $source->publicKeyCredentialId,
			'public_key'    => JuanMa_JWT_Passkey_Codec::base64url_encode( $source->credentialPublicKey ),
			'sign_count'    => $source->counter,
			'aaguid'        => $source->aaguid->toRfc4122(),
		);
	}

	/**
	 * Verify an assertion.
	 *
	 * @param array<string, mixed> $payload          Browser credential JSON.
	 * @param string               $public_key_b64   Stored COSE key, base64url.
	 * @param string               $credential_id_b64 Stored credential id, base64url.
	 * @param string               $user_handle      Raw user handle.
	 * @param string               $challenge_raw    Challenge bytes issued by this site.
	 * @param int                  $previous_counter Stored counter.
	 * @param string               $aaguid           Stored AAGUID, or empty.
	 * @return array{sign_count:int}|WP_Error
	 */
	public function verify_assertion( array $payload, string $public_key_b64, string $credential_id_b64, string $user_handle, string $challenge_raw, int $previous_counter, string $aaguid ) {
		$client_data = $this->client_data_bytes( $payload );
		if ( is_wp_error( $client_data ) ) {
			return $client_data;
		}
		$client = $this->assert_client_data( $client_data, 'webauthn.get' );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		if ( ! $this->library_ready() ) {
			return $this->not_installed();
		}

		$cose = JuanMa_JWT_Passkey_Codec::base64url_decode( $public_key_b64 );
		$id   = JuanMa_JWT_Passkey_Codec::base64url_decode( $credential_id_b64 );
		if ( ! is_string( $cose ) || '' === $cose || ! is_string( $id ) || '' === $id ) {
			return wp_auth_jwt_error_response( 'invalid_credentials', 'Invalid credentials', 403 );
		}

		try {
			$credential = $this->load_credential( $payload );
			$response   = $credential->response;
			if ( ! $response instanceof AuthenticatorAssertionResponse ) {
				return wp_auth_jwt_error_response( 'invalid_passkey', 'The passkey response is not valid', 400 );
			}

			$uuid    = '' !== $aaguid ? $aaguid : '00000000-0000-0000-0000-000000000000';
			$source  = PublicKeyCredentialSource::create(
				$id,
				'public-key',
				array(),
				'none',
				EmptyTrustPath::create(),
				Uuid::fromString( $uuid ),
				$cose,
				$user_handle,
				$previous_counter
			);
			$options = PublicKeyCredentialRequestOptions::create(
				$challenge_raw,
				JuanMa_JWT_Passkey_Config::rp_id(),
				array( PublicKeyCredentialDescriptor::create( 'public-key', $id ) ),
				AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
				$this->timeout_ms()
			);
			$updated = $this->without_rpid_notice(
				static function () use ( $source, $response, $options, $user_handle ) {
					$factory = new CeremonyStepManagerFactory();
					$factory->setSecuredRelyingPartyId( array( 'localhost' ) );
					$validator  = AuthenticatorAssertionResponseValidator::create(
						null,
						null,
						null,
						null,
						null,
						$factory->requestCeremony()
					);
					$identified = '' !== $user_handle ? $user_handle : null;
					return $validator->check( $source, $response, $options, JuanMa_JWT_Passkey_Config::rp_id(), $identified );
				}
			);
		} catch ( \Throwable $exception ) {
			return $this->library_error( $exception, $this->failure_code( $exception ) );
		}

		if ( ! $updated instanceof PublicKeyCredentialSource ) {
			return wp_auth_jwt_error_response( 'passkey_rejected', 'The passkey could not be verified', 400 );
		}

		return array( 'sign_count' => $updated->counter );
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
	 * Whether the prefixed library can be loaded.
	 *
	 * @return bool
	 */
	private function library_ready(): bool {
		return class_exists( self::LIBRARY );
	}

	/**
	 * Library missing from the prefixed build.
	 *
	 * @return WP_Error
	 */
	private function not_installed() {
		return wp_auth_jwt_error_response(
			'passkey_not_configured',
			'Passkey support is not installed',
			500
		);
	}

	/**
	 * Decode clientDataJSON from the browser payload.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return string|WP_Error
	 */
	private function client_data_bytes( array $payload ) {
		$encoded = '';
		if ( isset( $payload['response'] ) && is_array( $payload['response'] ) && isset( $payload['response']['clientDataJSON'] ) && is_string( $payload['response']['clientDataJSON'] ) ) {
			$encoded = $payload['response']['clientDataJSON'];
		} elseif ( isset( $payload['clientDataJSON'] ) && is_string( $payload['clientDataJSON'] ) ) {
			$encoded = $payload['clientDataJSON'];
		}
		$raw = JuanMa_JWT_Passkey_Codec::base64url_decode( $encoded );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return wp_auth_jwt_error_response( 'invalid_passkey', 'The passkey response is not valid', 400 );
		}
		return $raw;
	}

	/**
	 * Browser JSON the library loader accepts.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return array<string, mixed>
	 */
	private function credential_json( array $payload ): array {
		$response = array();
		if ( isset( $payload['response'] ) && is_array( $payload['response'] ) ) {
			$response = $payload['response'];
		}
		foreach ( array( 'clientDataJSON', 'attestationObject', 'authenticatorData', 'signature', 'userHandle' ) as $key ) {
			if ( ! isset( $response[ $key ] ) && isset( $payload[ $key ] ) && is_string( $payload[ $key ] ) ) {
				$response[ $key ] = $payload[ $key ];
			}
		}

		$id = '';
		if ( isset( $payload['id'] ) && is_string( $payload['id'] ) ) {
			$id = $payload['id'];
		} elseif ( isset( $payload['rawId'] ) && is_string( $payload['rawId'] ) ) {
			$id = $payload['rawId'];
		}
		$raw_id = $id;
		if ( isset( $payload['rawId'] ) && is_string( $payload['rawId'] ) && '' !== $payload['rawId'] ) {
			$raw_id = $payload['rawId'];
		}

		return array(
			'id'       => $id,
			'rawId'    => $raw_id,
			'type'     => 'public-key',
			'response' => $response,
		);
	}

	/**
	 * Load a browser credential with the non-serializer loader.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return \JuanmaJwtAuthPro\Vendor\Webauthn\PublicKeyCredential
	 */
	private function load_credential( array $payload ) {
		$manager = AttestationStatementSupportManager::create();
		$loader  = PublicKeyCredentialLoader::create( AttestationObjectLoader::create( $manager ) );
		return $loader->loadArray( $this->credential_json( $payload ) );
	}

	/**
	 * Creation options matching the challenge and user handle already issued.
	 *
	 * @param string $challenge_raw Challenge bytes.
	 * @param string $user_handle   Raw user handle.
	 * @return PublicKeyCredentialCreationOptions
	 */
	private function creation_options_object( string $challenge_raw, string $user_handle ) {
		$exclude = array();
		return PublicKeyCredentialCreationOptions::create(
			PublicKeyCredentialRpEntity::create( JuanMa_JWT_Passkey_Config::rp_name(), JuanMa_JWT_Passkey_Config::rp_id() ),
			PublicKeyCredentialUserEntity::create( 'user', $user_handle, 'user' ),
			$challenge_raw,
			array(
				PublicKeyCredentialParameters::createPk( -7 ),
				PublicKeyCredentialParameters::createPk( -257 ),
			),
			AuthenticatorSelectionCriteria::create(
				null,
				AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
				AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
				true
			),
			PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
			$exclude,
			$this->timeout_ms()
		);
	}

	/**
	 * Challenge lifetime in milliseconds.
	 *
	 * @return int
	 */
	private function timeout_ms(): int {
		return JuanMa_JWT_Passkey_Config::challenge_ttl() * 1000;
	}

	/**
	 * Run a library check, ignoring the undefined rpId warning on creation options.
	 *
	 * @param callable $callback Library call.
	 * @return mixed
	 */
	private function without_rpid_notice( callable $callback ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- web-auth/webauthn-lib 4.9 warns when creation options have no rpId property, then uses rp->id.
		set_error_handler(
			static function ( $severity, $message ) {
				unset( $severity );
				if ( is_string( $message ) && false !== strpos( $message, 'Undefined property' ) && false !== strpos( $message, 'rpId' ) ) {
					return true;
				}
				return false;
			},
			E_WARNING | E_DEPRECATED
		);
		try {
			return $callback();
		} finally {
			restore_error_handler();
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
	 * Map a library failure to a public error code.
	 *
	 * @param \Throwable $exception Library exception.
	 * @return string
	 */
	private function failure_code( \Throwable $exception ): string {
		if ( $exception instanceof CounterException ) {
			return 'invalid_credentials';
		}
		$message = $exception->getMessage();
		if ( false !== stripos( $message, 'counter' ) || false !== stripos( $message, 'user handle' ) ) {
			return 'invalid_credentials';
		}
		if ( false !== stripos( $message, 'origin' ) || false !== stripos( $message, 'rpid' ) || false !== stripos( $message, 'https' ) ) {
			return 'passkey_origin';
		}
		return 'passkey_rejected';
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
