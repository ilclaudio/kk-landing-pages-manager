<?php
/**
 * Unit tests for the table of caching plugins of KKLPM_Page_Cache_Purger.
 *
 * @package KKLPM
 */

use PHPUnit\Framework\TestCase;

/**
 * Checks the shape of the supported plugins table; the real plugins are verified by hand.
 */
class KKLPM_Page_Cache_Purger_Test extends TestCase {

	/**
	 * Every entry has a name and a full purge, and each call is one function or one action with valid options.
	 *
	 * @return void
	 */
	public function test_supported_plugins_table_is_well_formed() {
		$plugins = KKLPM_Page_Cache_Purger::get_supported_plugins();

		$this->assertCount( 10, $plugins );

		foreach ( $plugins as $slug => $plugin ) {
			$this->assertMatchesRegularExpression( '/^[a-z0-9-]+$/', $slug );
			$this->assertSame( array(), array_diff( array_keys( $plugin ), array( 'name', 'purge_all', 'purge_url' ) ), $slug );
			$this->assertNotSame( '', $plugin['name'], $slug );
			$this->assertArrayHasKey( 'purge_all', $plugin, $slug );

			foreach ( array( 'purge_all', 'purge_url' ) as $kind ) {
				if ( ! isset( $plugin[ $kind ] ) ) {
					continue;
				}

				$call = $plugin[ $kind ];
				$this->assertSame( array(), array_diff( array_keys( $call ), array( 'function', 'action', 'args', 'batch' ) ), "$slug $kind" );
				$this->assertTrue( isset( $call['function'] ) xor isset( $call['action'] ), "$slug $kind" );
				$this->assertNotSame( '', isset( $call['function'] ) ? $call['function'] : $call['action'], "$slug $kind" );

				if ( isset( $call['args'] ) ) {
					$this->assertSame( array_values( $call['args'] ), $call['args'], "$slug $kind" );
				}

				if ( isset( $call['batch'] ) ) {
					$this->assertSame( 'purge_url', $kind, $slug );
					$this->assertIsBool( $call['batch'], $slug );
				}
			}
		}
	}

	/**
	 * Slugs of the table are kept, because the redirect after clearing reports them.
	 *
	 * @return void
	 */
	public function test_plugin_names_are_found_by_slug() {
		$purger = new KKLPM_Page_Cache_Purger();

		$this->assertSame( 'WP Super Cache', $purger->get_plugin_name( 'wp-super-cache' ) );
		$this->assertSame( '', $purger->get_plugin_name( 'unknown' ) );
	}
}
