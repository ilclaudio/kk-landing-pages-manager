<?php
/**
 * PHP syntax check (`php -l`) of every first-party PHP file of the plugin, tests and tooling included.
 *
 * Usage: php bin/php-lint.php [file ...]
 * Without arguments it walks the plugin directory, skipping dependencies, caches, reports and private
 * folders. Exit code 0 when every file is valid, 1 otherwise. Non-interactive (CI-ready).
 *
 * @package LandingPageManager
 */

$kklpm_root     = dirname( __DIR__ );
$kklpm_excluded = array(
	'.git',
	'.agents',
	'.claude',
	'.codex',
	'.codex-tmp',
	'.composer-cache',
	'.composer-home',
	'DEV',
	'build',
	'node_modules',
	'playwright-report',
	'test-results',
	'tmp',
	'vendor',
);
$kklpm_files    = array_slice( $argv, 1 );

if ( array() === $kklpm_files ) {
	$kklpm_iterator = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $kklpm_root, FilesystemIterator::SKIP_DOTS ),
			static function ( SplFileInfo $file ) use ( $kklpm_root, $kklpm_excluded ): bool {
				$relative = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $kklpm_root ) + 1 ) );
				if ( $file->isDir() ) {
					return ! in_array( $relative, $kklpm_excluded, true );
				}
				return 'php' === strtolower( $file->getExtension() );
			}
		)
	);
	foreach ( $kklpm_iterator as $kklpm_file ) {
		$kklpm_files[] = $kklpm_file->getPathname();
	}
	sort( $kklpm_files );
}

$kklpm_failed = 0;
foreach ( $kklpm_files as $kklpm_file ) {
	$kklpm_output = array();
	exec( escapeshellarg( PHP_BINARY ) . ' -l ' . escapeshellarg( $kklpm_file ) . ' 2>&1', $kklpm_output, $kklpm_status );
	if ( 0 !== $kklpm_status ) {
		++$kklpm_failed;
		fwrite( STDERR, implode( PHP_EOL, $kklpm_output ) . PHP_EOL );
	}
}

printf( "php -l: %d file(s) checked, %d with errors.\n", count( $kklpm_files ), $kklpm_failed );
exit( 0 === $kklpm_failed ? 0 : 1 );
