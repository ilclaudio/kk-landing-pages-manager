<?php
/**
 * Builds the release ZIP of the plugin: build/kk-landing-pages-manager-<version>.zip.
 *
 * Usage: composer build:zip [-- --allow-dirty] [-- --skip-checks]
 *
 * Steps:
 * 1. unless --allow-dirty, the working tree must be clean, so the package matches a commit;
 * 2. unless --skip-checks, `composer check` must pass;
 * 3. the files tracked by Git and not excluded by .distignore are selected (local files never tracked,
 *    such as vendor/ or DEV/, can never reach the package);
 * 4. the selection is verified: no development file (safety net independent of .distignore), required
 *    files present, versions aligned;
 * 5. the files are copied to build/kk-landing-pages-manager/ and the ZIP is written with that folder at its
 *    root and forward slashes in every entry name.
 *
 * Exit code 0 on success, 1 on any failure. Non-interactive (CI-ready).
 *
 * @package KKLPM
 */

require_once __DIR__ . '/release-functions.php';

$kklpm_root    = str_replace( '\\', '/', dirname( __DIR__ ) );
$kklpm_options = array_slice( $argv, 1 );

/**
 * Prints an error and stops.
 *
 * @param string $message Error message.
 * @return never
 */
function kklpm_build_fail( string $message ): never {
	fwrite( STDERR, "build:zip: {$message}\n" );
	exit( 1 );
}

/**
 * Removes a folder and its content.
 *
 * @param string $dir Absolute path.
 * @return void
 */
function kklpm_build_remove_dir( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $items as $item ) {
		$item->isDir() && ! $item->isLink() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
	}
	rmdir( $dir );
}

$kklpm_git = 'git -C ' . escapeshellarg( $kklpm_root );

// 1. Clean working tree.
if ( ! in_array( '--allow-dirty', $kklpm_options, true ) ) {
	exec( $kklpm_git . ' status --porcelain 2>&1', $kklpm_status, $kklpm_code );
	if ( 0 !== $kklpm_code ) {
		kklpm_build_fail( 'cannot read the Git status.' );
	}
	if ( array() !== $kklpm_status ) {
		kklpm_build_fail( "the working tree has uncommitted changes; commit them or use --allow-dirty:\n  " . implode( "\n  ", $kklpm_status ) );
	}
}

// 2. Quality gate.
if ( ! in_array( '--skip-checks', $kklpm_options, true ) ) {
	$kklpm_composer = getenv( 'COMPOSER_BINARY' );
	$kklpm_command  = false !== $kklpm_composer && '' !== $kklpm_composer
		? escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $kklpm_composer )
		: 'composer';
	echo "build:zip: running composer check...\n";
	passthru( $kklpm_command . ' --working-dir=' . escapeshellarg( $kklpm_root ) . ' check', $kklpm_code );
	if ( 0 !== $kklpm_code ) {
		kklpm_build_fail( 'composer check failed.' );
	}
}

// 3. Select the files.
$kklpm_distignore = (string) @file_get_contents( $kklpm_root . '/.distignore' );
if ( '' === $kklpm_distignore ) {
	kklpm_build_fail( '.distignore is missing or empty.' );
}
$kklpm_patterns = kklpm_release_parse_distignore( $kklpm_distignore );

exec( $kklpm_git . ' ls-files -z', $kklpm_listing, $kklpm_code );
if ( 0 !== $kklpm_code ) {
	kklpm_build_fail( 'cannot list the files tracked by Git.' );
}
$kklpm_files = array();
foreach ( explode( "\0", implode( "\n", $kklpm_listing ) ) as $kklpm_relative ) {
	if ( '' !== $kklpm_relative && is_file( $kklpm_root . '/' . $kklpm_relative ) && ! kklpm_release_is_excluded( $kklpm_relative, $kklpm_patterns ) ) {
		$kklpm_files[] = $kklpm_relative;
	}
}
sort( $kklpm_files );

// 4. Verify the selection.
$kklpm_forbidden = kklpm_release_forbidden_files( $kklpm_files );
if ( array() !== $kklpm_forbidden ) {
	kklpm_build_fail( "development files would be shipped (add them to .distignore):\n  " . implode( "\n  ", $kklpm_forbidden ) );
}
$kklpm_missing = kklpm_release_missing_files(
	$kklpm_files,
	kklpm_release_required_includes( (string) file_get_contents( $kklpm_root . '/' . KKLPM_RELEASE_SLUG . '.php' ) )
);
if ( array() !== $kklpm_missing ) {
	kklpm_build_fail( "required files are missing:\n  " . implode( "\n  ", $kklpm_missing ) );
}
$kklpm_versions = kklpm_release_versions(
	(string) file_get_contents( $kklpm_root . '/' . KKLPM_RELEASE_SLUG . '.php' ),
	(string) file_get_contents( $kklpm_root . '/readme.txt' ),
	(string) @file_get_contents( $kklpm_root . '/VERSION.txt' )
);
if ( ! kklpm_release_versions_agree( $kklpm_versions ) ) {
	kklpm_build_fail( 'the versions are not aligned: ' . json_encode( $kklpm_versions ) );
}
$kklpm_version = $kklpm_versions['VERSION.txt'];

// 5. Copy the files and write the ZIP.
$kklpm_build_dir = $kklpm_root . '/build';
$kklpm_stage     = $kklpm_build_dir . '/' . KKLPM_RELEASE_SLUG;
kklpm_build_remove_dir( $kklpm_stage );
foreach ( $kklpm_files as $kklpm_relative ) {
	$kklpm_target = $kklpm_stage . '/' . $kklpm_relative;
	if ( ! is_dir( dirname( $kklpm_target ) ) && ! mkdir( dirname( $kklpm_target ), 0777, true ) ) {
		kklpm_build_fail( 'cannot create ' . dirname( $kklpm_target ) );
	}
	if ( ! copy( $kklpm_root . '/' . $kklpm_relative, $kklpm_target ) ) {
		kklpm_build_fail( "cannot copy {$kklpm_relative}" );
	}
}

$kklpm_zip_path = $kklpm_build_dir . '/' . KKLPM_RELEASE_SLUG . '-' . $kklpm_version . '.zip';
if ( is_file( $kklpm_zip_path ) ) {
	unlink( $kklpm_zip_path );
}
$kklpm_zip = new ZipArchive();
if ( true !== $kklpm_zip->open( $kklpm_zip_path, ZipArchive::CREATE | ZipArchive::EXCL ) ) {
	kklpm_build_fail( "cannot create {$kklpm_zip_path}" );
}
$kklpm_zip->addEmptyDir( KKLPM_RELEASE_SLUG );
foreach ( $kklpm_files as $kklpm_relative ) {
	$kklpm_zip->addFile( $kklpm_stage . '/' . $kklpm_relative, KKLPM_RELEASE_SLUG . '/' . $kklpm_relative );
}
if ( ! $kklpm_zip->close() ) {
	kklpm_build_fail( "cannot write {$kklpm_zip_path}" );
}

exec( $kklpm_git . ' rev-parse HEAD 2>&1', $kklpm_head );
printf(
	"build:zip: %d files, version %s, revision %s%s\n  zip:    %s (%d bytes, sha256 %s)\n",
	count( $kklpm_files ),
	$kklpm_version,
	$kklpm_head[0] ?? 'unknown',
	in_array( '--allow-dirty', $kklpm_options, true ) ? ' (working tree, may differ from the revision)' : '',
	$kklpm_zip_path,
	(int) filesize( $kklpm_zip_path ),
	(string) hash_file( 'sha256', $kklpm_zip_path )
);
foreach ( $kklpm_files as $kklpm_relative ) {
	echo "  - {$kklpm_relative}\n";
}
exit( 0 );
