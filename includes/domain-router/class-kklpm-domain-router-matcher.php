<?php
/**
 * Pure matching helpers for the domain router.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Matches incoming requests against configured landing page mappings.
 */
class KKLPM_Domain_Router_Matcher {

	/**
	 * Maximum length of a mapping value, in characters: the size of the `value` database column.
	 *
	 * @var int
	 */
	const MAX_VALUE_LENGTH = 255;

	/**
	 * Normalize a host value for exact matching.
	 *
	 * @param string $host Raw host value, optionally including a port.
	 * @return string
	 */
	public static function normalize_host( $host ) {
		$host = trim( strtolower( (string) $host ) );
		$host = preg_replace( '/:\d+$/', '', $host ) ?? $host; // Keep the value as is if PCRE fails.
		$host = trim( $host, '.' );

		return $host;
	}

	/**
	 * Normalize a request path for exact matching.
	 *
	 * @param string $path Raw path value.
	 * @return string
	 */
	public static function normalize_request_path( $path ) {
		return KKLPM_Path_Utils::normalize_route_path( $path );
	}

	/**
	 * Normalize the raw path of an incoming request for exact matching.
	 *
	 * WordPress keeps `WP::$request` percent-encoded, as the browser sends it, while mapping values are
	 * stored decoded (e.g. `/città`). Decode the request exactly once so both sides use the same form.
	 *
	 * Control characters, and spaces at either end, are encoded again after decoding: normalization would
	 * otherwise trim them and serve `/promo%20` or `/%0Apromo` as `/promo`. Mapping values cannot contain
	 * control characters or start or end with a space, so such a path never matches a subpath mapping.
	 *
	 * @param string $path Raw, percent-encoded request path.
	 * @return string
	 */
	public static function normalize_incoming_request_path( $path ) {
		$decoded = rawurldecode( (string) $path );
		$decoded = preg_replace_callback(
			'/[\x00-\x1F\x7F]|^ +| +$/',
			static function ( $matches ) {
				return rawurlencode( $matches[0] );
			},
			$decoded
		) ?? $decoded; // Keep the value as is if PCRE fails.

		return self::normalize_request_path( $decoded );
	}

	/**
	 * Normalize a mapping value based on its routing type.
	 *
	 * @param string $type  Mapping type.
	 * @param string $value Raw mapping value.
	 * @return string
	 */
	public static function normalize_mapping_value( $type, $value ) {
		if ( 'subpath' === $type ) {
			return self::normalize_request_path( $value );
		}

		return self::normalize_host( $value );
	}

	/**
	 * Validates a raw mapping value before it is persisted.
	 *
	 * @param string $type  Mapping type.
	 * @param string $value Raw mapping value.
	 * @return string|null Error code (`empty`, `scheme`, `control_chars`, `too_long`, `path_format`, `root_path`, `host_format`), or null when valid.
	 */
	public static function validate_mapping_value( $type, $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return 'empty';
		}

		if ( false !== strpos( $value, '://' ) ) {
			return 'scheme';
		}

		// Percent-decoding can turn %00 or %1F into raw control characters: they never belong in a host or path.
		if ( preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return 'control_chars';
		}

		// Measure the value as it is stored: a subpath gains its leading slash when normalized.
		if ( mb_strlen( self::normalize_mapping_value( $type, $value ) ) > self::MAX_VALUE_LENGTH ) {
			return 'too_long';
		}

		if ( 'subpath' === $type ) {
			if ( false !== strpos( $value, '?' ) || false !== strpos( $value, '#' ) ) {
				return 'path_format';
			}

			// Subpath mappings ignore the host: the root path would replace the front page on every host.
			if ( '/' === self::normalize_request_path( $value ) ) {
				return 'root_path';
			}
		}

		if ( ( 'subdomain' === $type || 'external' === $type ) && ! self::is_valid_hostname( $value ) ) {
			return 'host_format';
		}

		return null;
	}

	/**
	 * Whether a value is a valid DNS hostname: dot-separated labels of 1-63 letters, digits or hyphens,
	 * without a hyphen at either end, 253 characters at most. A final dot is accepted, as normalize_host() drops it.
	 *
	 * @param string $value Raw hostname.
	 * @return bool
	 */
	protected static function is_valid_hostname( $value ) {
		$host = rtrim( strtolower( $value ), '.' );

		if ( '' === $host || strlen( $host ) > 253 ) {
			return false;
		}

		foreach ( explode( '.', $host ) as $label ) {
			if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $label ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Find the first matching active mapping for a request.
	 *
	 * @template T of array<string, mixed>
	 *
	 * @param string        $host     Request host.
	 * @param string        $path     Request path.
	 * @param array<int, T> $mappings Candidate mappings.
	 * @return T|null
	 */
	public static function match_request( $host, $path, array $mappings ) {
		$normalized_host = self::normalize_host( $host );
		$normalized_path = self::normalize_request_path( $path );

		foreach ( $mappings as $mapping ) {
			if ( self::mapping_matches( $mapping, $normalized_host, $normalized_path ) ) {
				return $mapping;
			}
		}

		return null;
	}

	/**
	 * Whether a single mapping matches a normalized request.
	 *
	 * @param array<string, mixed> $mapping         Mapping data.
	 * @param string               $normalized_host Normalized request host.
	 * @param string               $normalized_path Normalized request path.
	 * @return bool
	 */
	public static function mapping_matches( array $mapping, $normalized_host, $normalized_path ) {
		if ( empty( $mapping['active'] ) || empty( $mapping['type'] ) || empty( $mapping['value'] ) ) {
			return false;
		}

		$type             = (string) $mapping['type'];
		$normalized_value = self::normalize_mapping_value( $type, $mapping['value'] );

		if ( 'subpath' === $type ) {
			return $normalized_path === $normalized_value;
		}

		if ( 'subdomain' === $type || 'external' === $type ) {
			return $normalized_host === $normalized_value;
		}

		return false;
	}
}
