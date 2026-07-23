<?php
/**
 * Google Search Console URL Inspection API handler.
 *
 * @package GoogleIndexStatusTracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class GIST_API
 *
 * Handles all communication with the Google Search Console URL Inspection API.
 */
class GIST_API {

	/**
	 * URL Inspection API endpoint.
	 */
	const INSPECTION_ENDPOINT = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';

	/**
	 * Map raw Google coverage states to our internal status codes.
	 *
	 * @var array<string, string>
	 */
	private static array $coverage_map = [
		'Submitted and indexed'                    => 'indexed',
		'Indexed, not submitted in sitemap'         => 'indexed',
		'URL is on Google'                          => 'indexed',
		'Crawled - currently not indexed'           => 'crawled_not_indexed',
		'Discovered - currently not indexed'        => 'discovered',
		'Duplicate, Google chose different canonical than user' => 'not_indexed',
		'Duplicate without user-selected canonical' => 'not_indexed',
		'Excluded by noindex tag'                   => 'not_indexed',
		'Blocked by robots.txt'                     => 'not_indexed',
		'Not found (404)'                           => 'not_indexed',
		'Soft 404'                                  => 'not_indexed',
		'Redirect error'                            => 'not_indexed',
		'Server error (5xx)'                        => 'error',
		'Blocked due to unauthorized request (401)' => 'error',
		'Blocked due to access forbidden (403)'     => 'error',
	];

	/**
	 * Get the stored service account data.
	 *
	 * @return array|null Decoded service account or null if not configured.
	 */
	public static function get_service_account(): ?array {
		$json = get_option( 'gist_service_account', '' );
		if ( empty( $json ) ) {
			return null;
		}

		$data = json_decode( $json, true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Get the configured Search Console property URL.
	 *
	 * @return string Property URL (e.g. "sc-domain:example.com").
	 */
	public static function get_property_url(): string {
		$settings = get_option( 'gist_settings', [] );
		return $settings['property_url'] ?? '';
	}

	/**
	 * Test the API connection — verifies credentials and property access.
	 *
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public static function test_connection() {
		$service_account = self::get_service_account();
		if ( null === $service_account ) {
			return new WP_Error( 'gist_no_credentials', __( 'No service account configured. Please upload your Service Account JSON.', 'google-index-status-tracker' ) );
		}

		$property_url = self::get_property_url();
		if ( empty( $property_url ) ) {
			return new WP_Error( 'gist_no_property', __( 'No Search Console property URL configured.', 'google-index-status-tracker' ) );
		}

		// Get access token.
		$token = GIST_JWT::get_access_token( $service_account );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		// Try inspecting the property URL itself to verify access.
		// We use site homepage as test URL.
		$test_url = home_url( '/' );

		// If it's a domain property, derive HTTPS test URL.
		if ( str_starts_with( $property_url, 'sc-domain:' ) ) {
			$domain   = substr( $property_url, 10 );
			$test_url = 'https://' . $domain . '/';
		}

		$response = self::call_inspection_api( $token, $test_url, $property_url );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return true;
	}

	/**
	 * Inspect a single URL via the URL Inspection API.
	 *
	 * @param  string $url          The URL to inspect.
	 * @param  string $property_url The Search Console property URL.
	 * @return array|WP_Error Normalized status array or WP_Error.
	 */
	public static function inspect_url( string $url, string $property_url = '' ) {
		$service_account = self::get_service_account();
		if ( null === $service_account ) {
			return new WP_Error( 'gist_no_credentials', __( 'No service account configured.', 'google-index-status-tracker' ) );
		}

		if ( empty( $property_url ) ) {
			$property_url = self::get_property_url();
		}

		if ( empty( $property_url ) ) {
			return new WP_Error( 'gist_no_property', __( 'No Search Console property URL configured.', 'google-index-status-tracker' ) );
		}

		// Check daily API quota.
		$quota_check = self::check_quota();
		if ( is_wp_error( $quota_check ) ) {
			return $quota_check;
		}

		// Get access token.
		$token = GIST_JWT::get_access_token( $service_account );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$raw = self::call_inspection_api( $token, $url, $property_url );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		// Increment daily counter.
		self::increment_api_counter();

		return self::normalize_response( $raw, $url );
	}

	/**
	 * Make the actual HTTP request to the URL Inspection API.
	 *
	 * @param  string $token        OAuth2 access token.
	 * @param  string $url          URL to inspect.
	 * @param  string $property_url Site URL in Search Console.
	 * @return array|WP_Error Raw API response body or WP_Error.
	 */
	private static function call_inspection_api( string $token, string $url, string $property_url ) {
		$body = wp_json_encode( [
			'inspectionUrl' => $url,
			'siteUrl'       => $property_url,
			'languageCode'  => 'en',
		] );

		$response = wp_remote_post(
			self::INSPECTION_ENDPOINT,
			[
				'timeout' => 20,
				'headers' => [
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				],
				'body'    => $body,
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code         = wp_remote_retrieve_response_code( $response );
		$body_decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		// Handle quota exhaustion.
		if ( 429 === $code ) {
			// Pause queue for 1 hour.
			set_transient( 'gist_api_paused', true, HOUR_IN_SECONDS );
			return new WP_Error( 'gist_quota_exceeded', __( 'Google API quota exceeded. Queue paused for 1 hour.', 'google-index-status-tracker' ) );
		}

		if ( 403 === $code ) {
			// Invalidate cached token.
			$service_account = self::get_service_account();
			if ( $service_account ) {
				delete_transient( 'gist_token_' . md5( $service_account['client_email'] ?? '' ) );
			}
			$msg = $body_decoded['error']['message'] ?? __( 'Access denied. Check service account permissions.', 'google-index-status-tracker' );
			return new WP_Error( 'gist_access_denied', $msg );
		}

		if ( $code < 200 || $code >= 300 ) {
			$msg = $body_decoded['error']['message'] ?? sprintf( __( 'API error: HTTP %d', 'google-index-status-tracker' ), $code );
			return new WP_Error( 'gist_api_error', $msg );
		}

		return $body_decoded ?? [];
	}

	/**
	 * Normalize the raw API response to our internal format.
	 *
	 * @param  array  $raw Raw API response.
	 * @param  string $url Original URL inspected.
	 * @return array Normalized status array.
	 */
	private static function normalize_response( array $raw, string $url ): array {
		$index_result  = $raw['inspectionResult']['indexStatusResult'] ?? [];
		$coverage      = $index_result['coverageState'] ?? '';
		$verdict       = $index_result['verdict'] ?? '';
		$canonical     = $index_result['googleCanonical'] ?? $index_result['userCanonical'] ?? $url;
		$robots_result = $raw['inspectionResult']['mobileUsabilityResult'] ?? [];

		// Determine internal status from coverage state.
		$status = self::$coverage_map[ $coverage ] ?? null;

		// Fallback to verdict if coverage state not in our map.
		if ( null === $status ) {
			$verdict_map = [
				'PASS'               => 'indexed',
				'FAIL'               => 'not_indexed',
				'NEUTRAL'            => 'not_indexed',
				'VERDICT_UNSPECIFIED' => 'pending',
			];
			$status = isset( $verdict_map[ strtoupper( $verdict ) ] ) ? $verdict_map[ strtoupper( $verdict ) ] : 'error';
		}

		return [
			'status'          => $status,
			'coverage_state'  => $coverage ?: $verdict,
			'canonical_url'   => $canonical,
			'last_checked'    => current_time( 'mysql' ),
			'raw_verdict'     => $verdict,
			'crawled_as'      => $index_result['crawledAs'] ?? '',
			'indexing_state'  => $index_result['indexingState'] ?? '',
		];
	}

	/**
	 * Check whether the daily API quota allows another call.
	 *
	 * @return bool|WP_Error True if quota available, WP_Error if exceeded.
	 */
	private static function check_quota() {
		// Check if queue is paused due to rate limiting.
		if ( get_transient( 'gist_api_paused' ) ) {
			return new WP_Error( 'gist_api_paused', __( 'API is paused due to rate limiting. Please try again later.', 'google-index-status-tracker' ) );
		}

		$settings    = get_option( 'gist_settings', [] );
		$daily_limit = (int) ( $settings['daily_api_limit'] ?? 1900 );
		$count       = (int) get_transient( 'gist_daily_api_count' );

		if ( $count >= $daily_limit ) {
			return new WP_Error(
				'gist_daily_limit',
				sprintf(
					/* translators: %d: daily API limit */
					__( 'Daily API limit of %d calls reached. Will reset tomorrow.', 'google-index-status-tracker' ),
					$daily_limit
				)
			);
		}

		return true;
	}

	/**
	 * Increment the daily API call counter.
	 */
	private static function increment_api_counter(): void {
		$count = (int) get_transient( 'gist_daily_api_count' );

		if ( false === get_transient( 'gist_daily_api_count' ) ) {
			set_transient( 'gist_daily_api_count', 1, DAY_IN_SECONDS );
		} else {
			set_transient( 'gist_daily_api_count', $count + 1, DAY_IN_SECONDS );
		}
	}

	/**
	 * Get the current daily API call count.
	 *
	 * @return int Current call count.
	 */
	public static function get_daily_api_count(): int {
		return (int) get_transient( 'gist_daily_api_count' );
	}

	/**
	 * Get the daily API limit from settings.
	 *
	 * @return int Daily limit.
	 */
	public static function get_daily_api_limit(): int {
		$settings = get_option( 'gist_settings', [] );
		return (int) ( $settings['daily_api_limit'] ?? 1900 );
	}
}
