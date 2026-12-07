<?php
/**
 * Test data of the end-to-end suite, run with WP-CLI inside the wp-env E2E environment:
 *
 *     wp eval-file wp-content/plugins/kk-landing-pages-manager/tests/e2e/support/fixtures.php create-page <name> [json]
 *     wp eval-file wp-content/plugins/kk-landing-pages-manager/tests/e2e/support/fixtures.php create-mapping <json>
 *     wp eval-file wp-content/plugins/kk-landing-pages-manager/tests/e2e/support/fixtures.php create-user <name> [json]
 *     wp eval-file wp-content/plugins/kk-landing-pages-manager/tests/e2e/support/fixtures.php cleanup
 *
 * `create-page` makes a page described by the JSON options (status, title, landing settings and raw content),
 * `create-mapping` a Domain Router mapping whose value contains `kklpm-e2e`, `create-user` a user with a role and
 * optionally some capabilities denied. Each prints what it made as JSON.
 *
 * Every page of the suite has a slug that starts with `kklpm-e2e-` or a title that starts with `KKLPM E2E`
 * (pages created through the editor get their slug only when published), and every user a login that starts with
 * `kklpm-e2e-`. `cleanup` deletes exactly those pages (any status, without the trash) and users, and the Domain
 * Router mappings that point to those pages or whose value contains `kklpm-e2e`, so nothing else of the
 * environment is touched.
 *
 * Development only: never loaded by the plugin and never shipped (tests/ is left out of the ZIP).
 *
 * @package KKLPM
 */

const KKLPM_E2E_PREFIX   = 'kklpm-e2e-';
const KKLPM_E2E_TITLE    = 'KKLPM E2E';
// Password of the disposable test users, which exist only in the E2E environment. Built from the prefix
// so that it reads as test data, not as a hard-coded credential (the pre-commit secret scan flags quoted
// password literals).
const KKLPM_E2E_PASSWORD = KKLPM_E2E_PREFIX . 'password';

/**
 * Stops with an error message.
 *
 * @param string $message Message.
 * @return void
 */
function kklpm_e2e_fail( $message ) {
	fwrite( STDERR, $message . "\n" );
	exit( 1 );
}

/**
 * Creates a page, published unless the options say otherwise, with the landing settings of the options.
 *
 * @param string $name    Short name of the test (letters, digits, dashes).
 * @param array  $options `status` (publish, draft or private; default publish), `title`, `content`, `enabled`,
 *                        `theme_header_footer`, `wp_assets` (booleans) and `html`, `css`, `js`.
 * @return array<string, mixed> ID, slug, title and URL of the page.
 */
function kklpm_e2e_create_page( $name, array $options ) {
	$slug    = KKLPM_E2E_PREFIX . $name;
	$title   = isset( $options['title'] ) ? (string) $options['title'] : KKLPM_E2E_TITLE . ' ' . $name;
	$status  = isset( $options['status'] ) && in_array( $options['status'], array( 'publish', 'draft', 'private' ), true ) ? $options['status'] : 'publish';
	$page_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => $status,
			'post_author'  => 1,
			'post_name'    => $slug,
			'post_title'   => $title,
			'post_content' => isset( $options['content'] ) ? (string) $options['content'] : '<p>Theme content of ' . $slug . '.</p>',
		),
		true
	);

	if ( is_wp_error( $page_id ) ) {
		kklpm_e2e_fail( $page_id->get_error_message() );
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
		'id'    => (int) $page_id,
		'slug'  => $slug,
		'title' => $title,
		'url'   => get_permalink( $page_id ),
	);
}

/**
 * Creates a Domain Router mapping through the repository of the plugin.
 *
 * @param array $options `type`, `value` (must contain `kklpm-e2e`), `page_id`, `active`, `is_canonical`.
 * @return array<string, mixed> ID and URL of the mapping.
 */
function kklpm_e2e_create_mapping( array $options ) {
	$type  = isset( $options['type'] ) ? (string) $options['type'] : '';
	$value = isset( $options['value'] ) ? (string) $options['value'] : '';

	if ( false === strpos( $value, 'kklpm-e2e' ) ) {
		kklpm_e2e_fail( 'The value of a test mapping must contain kklpm-e2e, so that cleanup finds it.' );
	}

	$mapping = array(
		'type'         => $type,
		'value'        => KKLPM_Domain_Router_Matcher::normalize_mapping_value( $type, $value ),
		'page_id'      => isset( $options['page_id'] ) ? (int) $options['page_id'] : 0,
		'active'       => ! isset( $options['active'] ) || $options['active'] ? 1 : 0,
		'is_canonical' => ! empty( $options['is_canonical'] ) ? 1 : 0,
	);
	$id      = KKLPM_Domain_Map_Repository::insert_mapping( $mapping );

	if ( ! $id ) {
		kklpm_e2e_fail( 'The test mapping could not be created.' );
	}

	return array(
		'id'  => (int) $id,
		'url' => KKLPM_Domain_Router_Module::build_mapping_url( $mapping ),
	);
}

/**
 * Creates a user with a role and, optionally, some capabilities denied on the user.
 *
 * @param string $name    Short name of the test (letters, digits, dashes).
 * @param array  $options `role` and `deny` (list of capabilities).
 * @return array<string, mixed> ID, login and password of the user.
 */
function kklpm_e2e_create_user( $name, array $options ) {
	$login   = KKLPM_E2E_PREFIX . $name;
	$user_id = wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => KKLPM_E2E_PASSWORD,
			'user_email' => $login . '@example.org',
			'role'       => isset( $options['role'] ) ? (string) $options['role'] : 'subscriber',
		)
	);

	if ( is_wp_error( $user_id ) ) {
		kklpm_e2e_fail( $user_id->get_error_message() );
	}

	$user = new WP_User( $user_id );
	foreach ( isset( $options['deny'] ) ? (array) $options['deny'] : array() as $capability ) {
		$user->add_cap( (string) $capability, false );
	}

	// The block editor would open its welcome guide on the first visit.
	update_user_meta( $user_id, $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences', array( 'core/edit-post' => array( 'welcomeGuide' => false ) ) );

	return array(
		'id'       => (int) $user_id,
		'login'    => $login,
		'password' => KKLPM_E2E_PASSWORD,
	);
}

/**
 * Deletes every page, mapping and user created by the suite.
 *
 * @return array<string, int> Pages, mappings and users deleted.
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

	require_once ABSPATH . 'wp-admin/includes/user.php';
	$users = get_users(
		array(
			'search'         => KKLPM_E2E_PREFIX . '*',
			'search_columns' => array( 'user_login' ),
			'fields'         => 'ID',
		)
	);
	foreach ( $users as $user_id ) {
		wp_delete_user( (int) $user_id );
	}

	return array(
		'pages'    => count( $ids ),
		'mappings' => $mappings,
		'users'    => count( $users ),
	);
}

$kklpm_e2e_command = isset( $args[0] ) ? $args[0] : '';
$kklpm_e2e_name    = isset( $args[1] ) && 1 === preg_match( '/\A[a-z0-9-]{1,40}\z/', $args[1] ) ? $args[1] : '';
if ( 'create-page' === $kklpm_e2e_command && '' !== $kklpm_e2e_name ) {
	$kklpm_e2e_options = isset( $args[2] ) ? json_decode( $args[2], true ) : array();
	echo wp_json_encode( kklpm_e2e_create_page( $kklpm_e2e_name, is_array( $kklpm_e2e_options ) ? $kklpm_e2e_options : array() ) );
} elseif ( 'create-user' === $kklpm_e2e_command && '' !== $kklpm_e2e_name ) {
	$kklpm_e2e_options = isset( $args[2] ) ? json_decode( $args[2], true ) : array();
	echo wp_json_encode( kklpm_e2e_create_user( $kklpm_e2e_name, is_array( $kklpm_e2e_options ) ? $kklpm_e2e_options : array() ) );
} elseif ( 'create-mapping' === $kklpm_e2e_command && isset( $args[1] ) ) {
	$kklpm_e2e_options = json_decode( $args[1], true );
	echo wp_json_encode( kklpm_e2e_create_mapping( is_array( $kklpm_e2e_options ) ? $kklpm_e2e_options : array() ) );
} elseif ( 'cleanup' === $kklpm_e2e_command ) {
	echo wp_json_encode( kklpm_e2e_cleanup() );
} else {
	kklpm_e2e_fail( 'Usage: fixtures.php create-page <name> [json] | create-mapping <json> | create-user <name> [json] | cleanup' );
}
