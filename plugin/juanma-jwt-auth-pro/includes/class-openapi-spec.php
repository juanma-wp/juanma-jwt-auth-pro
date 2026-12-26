<?php

/**
 * OpenAPI Specification Generator
 *
 * This class generates the OpenAPI 3.0 specification for the JWT Auth Pro plugin endpoints.
 * It provides a dynamic API documentation that can be consumed by Swagger UI and other OpenAPI tools.
 *
 * @package   JM_JWTAuthPro
 * @author    Juan Manuel Garrido
 * @copyright 2025 Juan Manuel Garrido
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAPI Specification Class.
 *
 * Generates and serves OpenAPI 3.0 specification for JWT endpoints.
 */
class JuanMa_JWT_Auth_Pro_OpenAPI_Spec {

	/**
	 * REST API namespace.
	 */
	private const REST_NAMESPACE = 'jwt/v1';


	/**
	 * Register REST API routes for OpenAPI documentation.
	 */
	public function register_routes(): void {
		// Only register the OpenAPI spec endpoint in REST API.
		register_rest_route(
			self::REST_NAMESPACE,
			'/openapi',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_openapi_spec' ),
				'permission_callback' => array( $this, 'permission_public_openapi' ),
			)
		);
	}

	/**
	 * The OpenAPI document is public API documentation.
	 *
	 * @return true
	 */
	public function permission_public_openapi(): bool {
		return true;
	}

	/**
	 * Get the OpenAPI specification.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function get_openapi_spec( WP_REST_Request $request ): void {
		$yaml_file = JMJAP_PLUGIN_DIR . 'openapi.yml';

		if ( ! file_exists( $yaml_file ) ) {
			status_header( 404 );
			header( 'Content-Type: application/json' );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo wp_json_encode( array( 'error' => 'OpenAPI specification file not found' ) );
			exit;
		}

		// Read and output YAML directly with proper headers.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$yaml_content = file_get_contents( $yaml_file );

		// YAML accepts JSON strings as scalar values, including URLs with query strings.
		$yaml_content = preg_replace_callback(
			'/^  version:.*$/m',
			static function () {
				return '  version: ' . wp_json_encode( JMJAP_VERSION );
			},
			$yaml_content,
			1
		);
		$yaml_content = str_replace(
			'  - url: /wp-json/jwt/v1',
			'  - url: ' . wp_json_encode( untrailingslashit( rest_url( self::REST_NAMESPACE ) ) ),
			$yaml_content
		);

		// Send YAML content directly.
		header( 'Content-Type: application/x-yaml' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $yaml_content;
		exit;
	}
}
