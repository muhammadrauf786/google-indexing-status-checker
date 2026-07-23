<?php
/**
 * Manual JWT Builder for Google Service Account authentication.
 * No Composer / external dependencies required — uses built-in PHP OpenSSL.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_JWT
 *
 * Builds and signs RS256 JWTs for Google Service Account OAuth2 flow.
 */
class GIST_JWT {

	/**
	 * Google OAuth2 token endpoint.
	 */
	const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

	/**
	 * Google Search Console API scope.
	 */
	const SCOPE_SEARCH_CONSOLE = 'https://www.googleapis.com/auth/webmasters.readonly';

	/**
	 * Token cache transient TTL (55 minutes — Google tokens last 60 min).
	 */
	const TOKEN_CACHE_TTL = 3300;

	/**
	 * Get a valid access token, using cache when available.
	 *
	 * @param  array $service_account Decoded service account JSON as array.
	 * @return string|WP_Error Access token string or WP_Error on failure.
	 */
	public static function get_access_token( array $service_account ) {
		// Build a cache key from the client email (unique per service account).
		$cache_key = 'gist_token_' . md5( $service_account['client_email'] ?? '' );
		$cached    = get_transient( $cache_key );

		if ( ! empty( $cached ) ) {
			return $cached;
		}

		// Build and sign a JWT.
		$jwt = self::build_jwt( $service_account, self::SCOPE_SEARCH_CONSOLE );
		if ( is_wp_error( $jwt ) ) {
			return $jwt;
		}

		// Exchange JWT for access token.
		$response = wp_remote_post(
			self::TOKEN_ENDPOINT,
			[
				'timeout' => 15,
				'body'    => [
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $body['access_token'] ) ) {
			$error = $body['error_description'] ?? $body['error'] ?? __( 'Unknown token error', 'google-index-status-tracker' );
			return new WP_Error( 'gist_token_error', $error );
		}

		$token = $body['access_token'];

		// Cache the token.
		set_transient( $cache_key, $token, self::TOKEN_CACHE_TTL );

		return $token;
	}

	/**
	 * Build a signed RS256 JWT for a Google Service Account.
	 *
	 * @param  array  $service_account Decoded service account JSON array.
	 * @param  string $scope           OAuth2 scope string.
	 * @return string|WP_Error Signed JWT or WP_Error.
	 */
	public static function build_jwt( array $service_account, string $scope ) {
		// Validate required fields.
		foreach ( [ 'client_email', 'private_key', 'token_uri' ] as $field ) {
			if ( empty( $service_account[ $field ] ) ) {
				return new WP_Error(
					'gist_jwt_missing_field',
					/* translators: %s: field name */
					sprintf( __( 'Service account missing field: %s', 'google-index-status-tracker' ), $field )
				);
			}
		}

		$now = time();

		// JWT Header.
		$header = self::base64url_encode( wp_json_encode( [
			'alg' => 'RS256',
			'typ' => 'JWT',
		] ) );

		// JWT Claim Set.
		$claims = self::base64url_encode( wp_json_encode( [
			'iss'   => $service_account['client_email'],
			'scope' => $scope,
			'aud'   => $service_account['token_uri'],
			'iat'   => $now,
			'exp'   => $now + 3600,
		] ) );

		$signing_input = $header . '.' . $claims;

		// Sign with private key using RS256 (SHA-256).
		$private_key = openssl_pkey_get_private( $service_account['private_key'] );
		if ( false === $private_key ) {
			return new WP_Error(
				'gist_jwt_key_error',
				__( 'Could not load private key from service account JSON. Please check the file.', 'google-index-status-tracker' )
			);
		}

		$signature = '';
		$signed     = openssl_sign( $signing_input, $signature, $private_key, OPENSSL_ALGO_SHA256 );

		if ( ! $signed ) {
			return new WP_Error(
				'gist_jwt_sign_error',
				__( 'Failed to sign JWT. OpenSSL error: ' . openssl_error_string(), 'google-index-status-tracker' )
			);
		}

		return $signing_input . '.' . self::base64url_encode( $signature );
	}

	/**
	 * Base64URL-encode a string (RFC 4648).
	 *
	 * @param  string $data Input string.
	 * @return string Base64URL-encoded string.
	 */
	private static function base64url_encode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/**
	 * Validate that an array contains the required service account fields.
	 *
	 * @param  array $data Decoded JSON array.
	 * @return bool|WP_Error True on valid, WP_Error on invalid.
	 */
	public static function validate_service_account( array $data ) {
		if ( ( $data['type'] ?? '' ) !== 'service_account' ) {
			return new WP_Error(
				'gist_invalid_type',
				__( 'Invalid JSON: "type" must be "service_account".', 'google-index-status-tracker' )
			);
		}

		$required = [ 'client_email', 'private_key', 'token_uri', 'project_id' ];
		$missing  = [];

		foreach ( $required as $field ) {
			if ( empty( $data[ $field ] ) ) {
				$missing[] = $field;
			}
		}

		if ( ! empty( $missing ) ) {
			return new WP_Error(
				'gist_missing_fields',
				sprintf(
					/* translators: %s: comma-separated list of missing fields */
					__( 'Service account JSON is missing required fields: %s', 'google-index-status-tracker' ),
					implode( ', ', $missing )
				)
			);
		}

		return true;
	}
}
