<?php
/**
 * Pure helpers of the release build (bin/build-zip.php).
 *
 * No WordPress, no network, no file writes: they are covered by tests/unit/KKLPM_Release_Functions_Test.php.
 *
 * @package KKLPM
 */

/**
 * Slug of the plugin: name of the main file and of the folder at the root of the ZIP.
 */
const KKLPM_RELEASE_SLUG = 'kk-landing-pages-manager';

/**
 * Patterns of a .distignore file.
 *
 * @param string $content Content of the file.
 * @return list<string> Patterns, without comments and blank lines.
 */
function kklpm_release_parse_distignore( string $content ): array {
	$patterns = array();
	foreach ( preg_split( '/\R/', $content ) ?: array() as $line ) {
		$line = trim( $line );
		if ( '' === $line || str_starts_with( $line, '#' ) ) {
			continue;
		}
		$patterns[] = $line;
	}
	return $patterns;
}

/**
 * Whether a path is excluded from the package.
 *
 * An anchored pattern (`/tests`) excludes that path and everything below it; an unanchored pattern
 * (`tests`, `*.log`) is matched as a shell glob against every segment of the path, so it also excludes
 * everything below a matching folder.
 *
 * @param string       $relative Path relative to the plugin root, with forward slashes.
 * @param list<string> $patterns Patterns of .distignore.
 * @return bool
 */
function kklpm_release_is_excluded( string $relative, array $patterns ): bool {
	$relative = trim( str_replace( '\\', '/', $relative ), '/' );
	$segments = explode( '/', $relative );

	foreach ( $patterns as $pattern ) {
		if ( str_starts_with( $pattern, '/' ) ) {
			$anchored = trim( $pattern, '/' );
			if ( $relative === $anchored || str_starts_with( $relative, $anchored . '/' ) ) {
				return true;
			}
			continue;
		}
		foreach ( $segments as $segment ) {
			if ( fnmatch( $pattern, $segment ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Package paths that must never be shipped, whatever .distignore says (safety net).
 *
 * @param list<string> $files Paths relative to the package root.
 * @return list<string> The offending paths.
 */
function kklpm_release_forbidden_files( array $files ): array {
	$forbidden = '#(?:^|/)\.[^/]+'
		. '|^(?:DEV|DOC|SETUP|bin|build|tests|tmp|vendor|node_modules|playwright-report|test-results)(?:/|$)'
		. '|^(?:AGENTS|CLAUDE|README|CHANGELOG)\.md$'
		. '|^(?:VERSION\.txt|composer\.(?:json|lock)|package(?:-lock)?\.json|playwright\.config\.[cm]?[jt]s|phpcs\.xml(?:\.dist)?|phpstan\.neon(?:\.dist)?|phpunit[^/]*\.xml(?:\.dist)?)$'
		. '|(?:^|/)wp-tests-config[^/]*\.php$#i';

	return array_values( array_filter( $files, static fn( string $file ): bool => 1 === preg_match( $forbidden, $file ) ) );
}

/**
 * Files that the main plugin file loads with `require_once KKLPM_PLUGIN_DIR . '<path>';`.
 *
 * A package without one of them fails with a fatal error on activation, so the build requires them all.
 * Commented-out lines and paths not based on KKLPM_PLUGIN_DIR are ignored.
 *
 * @param string $main_content Content of the main plugin file.
 * @return list<string> Paths relative to the plugin root, in file order.
 */
function kklpm_release_required_includes( string $main_content ): array {
	preg_match_all( '/^\s*require_once\s+KKLPM_PLUGIN_DIR\s*\.\s*([\'"])([^\'"]+)\1\s*;/m', $main_content, $matches );

	return array_values( $matches[2] );
}

/**
 * Files that every package must contain.
 *
 * @param list<string> $files          Paths relative to the package root.
 * @param list<string> $extra_required Further required paths, such as the files loaded by the main plugin file.
 * @return list<string> The missing paths.
 */
function kklpm_release_missing_files( array $files, array $extra_required = array() ): array {
	$required = array_merge(
		array(
			KKLPM_RELEASE_SLUG . '.php',
			'uninstall.php',
			'readme.txt',
			'LICENSE',
			'includes/core/class-kklpm-plugin.php',
			'templates/landing-page.php',
		),
		$extra_required
	);

	return array_values( array_unique( array_diff( $required, $files ) ) );
}

/**
 * Value of a `Field: value` line (plugin header or readme.txt header).
 *
 * @param string $content File content.
 * @param string $field   Field name, for example `Version` or `Stable tag`.
 * @return string The value, or an empty string when the field is missing.
 */
function kklpm_release_header_value( string $content, string $field ): string {
	if ( 1 !== preg_match( '/^[ \t\/*#@]*' . preg_quote( $field, '/' ) . ':[ \t]*(.+)$/mi', $content, $match ) ) {
		return '';
	}
	return trim( $match[1] );
}

/**
 * Release versions declared by the plugin files, by source.
 *
 * @param string $main_file Content of the main plugin file.
 * @param string $readme    Content of readme.txt.
 * @param string $version   Content of VERSION.txt.
 * @return array<string, string>
 */
function kklpm_release_versions( string $main_file, string $readme, string $version ): array {
	$constant = preg_match( "/define\( 'KKLPM_VERSION', '([^']+)' \);/", $main_file, $match ) ? $match[1] : '';

	return array(
		'VERSION.txt'           => trim( $version ),
		'plugin header'         => kklpm_release_header_value( $main_file, 'Version' ),
		'KKLPM_VERSION'         => $constant,
		'readme.txt Stable tag' => kklpm_release_header_value( $readme, 'Stable tag' ),
	);
}

/**
 * Whether every source declares the same MAJOR.MINOR.PATCH version.
 *
 * @param array<string, string> $versions Versions by source.
 * @return bool
 */
function kklpm_release_versions_agree( array $versions ): bool {
	$unique = array_unique( array_values( $versions ) );
	return 1 === count( $unique ) && 1 === preg_match( '/^\d+\.\d+\.\d+$/', (string) reset( $unique ) );
}
