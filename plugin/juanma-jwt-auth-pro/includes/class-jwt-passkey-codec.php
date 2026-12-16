<?php
/**
 * Base64url helpers for WebAuthn payloads.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encode and decode the unpadded base64url values WebAuthn uses.
 */
class JuanMa_JWT_Passkey_Codec {

	/**
	 * Encode raw bytes as unpadded base64url.
	 *
	 * @param string $raw Binary string.
	 * @return string
	 */
	public static function base64url_encode( string $raw ): string {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
	}

	/**
	 * Decode an unpadded base64url string.
	 *
	 * @param string $data Base64url text.
	 * @return string|null Raw bytes, or null when the text is not base64url.
	 */
	public static function base64url_decode( string $data ) {
		if ( '' === $data || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/', $data ) ) {
			return null;
		}

		$padded = strtr( $data, '-_', '+/' );
		$mod    = strlen( $padded ) % 4;
		if ( 0 !== $mod ) {
			$padded .= str_repeat( '=', 4 - $mod );
		}

		$raw = base64_decode( $padded, true );
		if ( false === $raw ) {
			return null;
		}

		return $raw;
	}
}
