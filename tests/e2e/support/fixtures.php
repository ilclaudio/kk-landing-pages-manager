<?php
/**
 * Test data of the end-to-end suite, run with WP-CLI inside the wp-env E2E environment:
 *
 *     wp eval-file wp-content/plugins/landing-pages-manager/tests/e2e/support/fixtures.php create-page <name> [json]
 *     wp eval-file wp-content/plugins/landing-pages-manager/tests/e2e/support/fixtures.php cleanup
 *
 * `create-page` makes a published page described by the JSON options (title, landing settings and raw content)
 * and prints its ID, slug and URL as JSON.
 *
 * Every page of the suite has a slug that starts with `kklpm-e2e-` or a title that starts with `KKLPM E2E`
 * (pages created through the editor get their slug only when published). `cleanup` deletes exactly those pages,
 * in any status and without the trash, and the Domain Router mappings that point to them or whose value contains
 * `kklpm-e2e`, so nothing else of the environment is touched.
 *
 * Development only: never loaded by the plugin and never shipped (tests/ is left out of the ZIP).
 *
 * @package LandingPageManager
 */

const KKLPM_E2E_PREFIX = 'kklpm-e2e-';
const KKLPM_E2E_TITLE  = 'KKLPM E2E';

/**
 * Creates a published page with the landing settings of the options.
 *
 * @param string $name    Short name of the test (letters, digits, dashes).
 * @param array  $options `title`, `enabled`, `theme_header_footer`, `wp_assets` (booleans) and `html`, `css`, `js`.
 * @return array<string, mixed> ID, slug and URL of the page.
 */
function kklpm_e2e_create_page( $name, array $options ) {
	$slug    = KKLPM_E2E_PREFIX . $name;
	$page_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_author'  => 1,
			'post_name'    => $slug,
			'post_title'   => isset( $options['title'] ) ? (string) $options['title'] : KKLPM_E2E_TITLE . ' ' . $name,
			'post_content' => '<p>Theme content of ' . $slug . '.</p>',
		),
		true
	);

	if ( is_wp_error( $page_id ) ) {
		fwrite( STDERR, $page_id->get_error_message() . "\n" );
		exit( 1 );
	}

	$flags = array(
		'enabled'             => KKLPM_Landing_Page_Meta::ENABLED,
		'theme_header_footer' => KKLPM_Landing_Page_Meta::THEME_HEADER_FOOTER,
		'wp_assets'           => KKLPM_Landing_Page_Meta::WP_ASSETS,
	);
	foreach ( $flags as $option => $meta_key ) {
		if ( isset( $options[ $option ] ) ) {
			update_post_meta( $page_id, $meta_key, $options[ $option ] ? '1' : '0' );
		}
	}

	$contents = array(
		'html' => KKLPM_Landing_Page_Meta::HTML,
		'css'  => KKLPM_Landing_Page_Meta::CSS,
		'js'   => KKLPM_Landing_Page_Meta::JS,
	);
	foreach ( $contents as $option => $meta_key ) {
		if ( isset( $options[ $option ] ) ) {
			update_post_meta( $page_id, $meta_key, wp_slash( (string) $options[ $option ] ) );
		}
	}

	return array(
		'id'   => (int) $page_id,
		'slug' => $slug,
		'url'  => get_permalink( $page_id ),
	);
}

/**
 * Deletes every page and mapping created by the suite.
 *
 * @return array<string, int> Pages and mappings deleted.
 */
function kklpm_e2e_cleanup() {
	global $wpdb;

	$ids = array_map(
		'intval',
		$wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND ( post_name LIKE %s OR post_title LIKE %s )",
				$wpdb->esc_like( KKLPM_E2E_PREFIX ) . '%',
				$wpdb->esc_like( KKLPM_E2E_TITLE ) . '%'
			)
		)
	);

	$mappings = 0;
	foreach ( KKLPM_Domain_Map_Repository::get_all_mappings() as $mapping ) {
		$mapping = (array) $mapping;
		if ( in_array( (int) $mapping['page_id'], $ids, true ) || false !== strpos( (string) $mapping['value'], 'kklpm-e2e' ) ) {
			$mappings += KKLPM_Domain_Map_Repository::delete_mapping( (int) $mapping['id'] ) ? 1 : 0;
		}
	}

	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}

	return array(
		'pages'    => count( $ids ),
		'mappings' => $mappings,
	);
}

$kklpm_e2e_command = isset( $args[0] ) ? $args[0] : '';
if ( 'create-page' === $kklpm_e2e_command && isset( $args[1] ) && 1 === preg_match( '/\A[a-z0-9-]{1,40}\z/', $args[1] ) ) {
	$kklpm_e2e_options = isset( $args[2] ) ? json_decode( $args[2], true ) : array();
	echo wp_json_encode( kklpm_e2e_create_page( $args[1], is_array( $kklpm_e2e_options ) ? $kklpm_e2e_options : array() ) );
} elseif ( 'cleanup' === $kklpm_e2e_command ) {
	echo wp_json_encode( kklpm_e2e_cleanup() );
} else {
	fwrite( STDERR, "Usage: fixtures.php create-page <name> [json] | cleanup\n" );
	exit( 1 );
}
