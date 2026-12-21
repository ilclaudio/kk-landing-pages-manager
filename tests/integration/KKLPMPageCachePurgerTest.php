<?php
/**
 * Integration tests for the purge of the caching plugins.
 *
 * @package KKLPM
 */

/**
 * Covers detection, full and URL purges, the once-per-request rule and the purge action, with two fake plugins in
 * place of the real ones.
 */
class KKLPMPageCachePurgerTest extends WP_UnitTestCase {

	/**
	 * Calls received by the fake plugins and the purge action.
	 *
	 * @var list<array<int, mixed>>
	 */
	public static $calls = array();

	/**
	 * Resets the calls and hooks the fake action plugin.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		self::$calls = array();
		KKLPM_Domain_Map_Repository::create_table();
		add_action( 'kklpm_test_action_purge_all', array( __CLASS__, 'record_action_purge_all' ) );
		add_action( 'kklpm_test_action_purge_url', array( __CLASS__, 'record_action_purge_url' ) );
		add_action( 'kklpm_purge_page_cache', array( __CLASS__, 'record_purge_action' ), 10, 2 );
	}

	/**
	 * A table with a function plugin (batch URL purge), an action plugin (URL by URL) and a plugin that is missing.
	 *
	 * @param array<string, mixed> $extra Additional entries.
	 * @return KKLPM_Page_Cache_Purger
	 */
	protected function purger( array $extra = array() ) {
		return new KKLPM_Page_Cache_Purger(
			array_merge(
				array(
					'fake-function' => array(
						'name'      => 'Fake Function Cache',
						'purge_all' => array(
							'function' => __CLASS__ . '::function_purge_all',
							'args'     => array( 0 ),
						),
						'purge_url' => array(
							'function' => __CLASS__ . '::function_purge_urls',
							'batch'    => true,
						),
					),
					'fake-action'   => array(
						'name'      => 'Fake Action Cache',
						'purge_all' => array( 'action' => 'kklpm_test_action_purge_all' ),
						'purge_url' => array( 'action' => 'kklpm_test_action_purge_url' ),
					),
					'fake-missing'  => array(
						'name'      => 'Fake Missing Cache',
						'purge_all' => array( 'function' => 'kklpm_test_function_that_does_not_exist' ),
						'purge_url' => array( 'action' => 'kklpm_test_action_without_listeners' ),
					),
				),
				$extra
			)
		);
	}

	/**
	 * Only plugins whose full purge is available count as present.
	 *
	 * @return void
	 */
	public function test_detects_plugins_by_function_or_action_listeners() {
		$this->assertSame(
			array(
				'fake-function' => 'Fake Function Cache',
				'fake-action'   => 'Fake Action Cache',
			),
			$this->purger()->get_available_plugins()
		);
	}

	/**
	 * Present plugins clear everything and the given URLs, then the action receives the URLs and the cleared plugins.
	 *
	 * @return void
	 */
	public function test_purge_clears_present_plugins_and_urls_then_fires_the_action() {
		$purged = $this->purger()->purge( array( 'https://promo.example.org/', 'https://promo.example.org/', '', 'http://example.org/old/' ) );

		$urls = array( 'https://promo.example.org/', 'http://example.org/old/' );
		$this->assertSame( array( 'fake-function', 'fake-action' ), $purged );
		$this->assertSame(
			array(
				array( 'function_purge_all', 0 ),
				array( 'function_purge_urls', $urls ),
				array( 'action_purge_all' ),
				array( 'action_purge_url', 'https://promo.example.org/' ),
				array( 'action_purge_url', 'http://example.org/old/' ),
				array( 'kklpm_purge_page_cache', $urls, array( 'fake-function', 'fake-action' ) ),
			),
			self::$calls
		);
	}

	/**
	 * Within a request the full purge runs once: later calls clear only URLs not cleared before.
	 *
	 * @return void
	 */
	public function test_purge_runs_the_full_purge_once_per_instance() {
		$purger = $this->purger();
		$purger->purge( array( 'https://promo.example.org/' ) );
		self::$calls = array();

		$this->assertSame( array( 'fake-function', 'fake-action' ), $purger->purge( array( 'https://promo.example.org/' ) ) );
		$this->assertSame( array(), self::$calls );

		$purger->purge( array( 'https://promo.example.org/', 'https://new.example.org/' ) );
		$this->assertSame(
			array(
				array( 'function_purge_urls', array( 'https://new.example.org/' ) ),
				array( 'action_purge_url', 'https://new.example.org/' ),
				array( 'kklpm_purge_page_cache', array( 'https://new.example.org/' ), array( 'fake-function', 'fake-action' ) ),
			),
			self::$calls
		);
	}

	/**
	 * A plugin whose purge fails is left out of the result and does not stop the others.
	 *
	 * @return void
	 */
	public function test_failing_plugin_does_not_stop_the_others() {
		$purger = $this->purger(
			array(
				'fake-failing' => array(
					'name'      => 'Fake Failing Cache',
					'purge_all' => array( 'function' => __CLASS__ . '::failing_purge_all' ),
				),
			)
		);

		$this->assertSame( array( 'fake-function', 'fake-action' ), $purger->purge() );
	}

	/**
	 * Mapping URLs come from the router, without duplicates.
	 *
	 * @return void
	 */
	public function test_mapping_urls_use_the_router_urls_without_duplicates() {
		$mappings = array(
			array(
				'type'  => 'subdomain',
				'value' => 'promo.example.org',
			),
			array(
				'type'  => 'subdomain',
				'value' => 'promo.example.org',
			),
			array(
				'type'  => 'subpath',
				'value' => '',
			),
			array(
				'type'  => 'subpath',
				'value' => '/promo',
			),
		);

		$this->assertSame(
			array(
				KKLPM_Domain_Router_Module::build_mapping_url( $mappings[0] ),
				KKLPM_Domain_Router_Module::build_mapping_url( $mappings[3] ),
			),
			KKLPM_Page_Cache_Purger::get_mapping_urls( $mappings )
		);
	}

	/**
	 * Fake full purge of a function plugin.
	 *
	 * @param int $blog_id Configured argument.
	 * @return void
	 */
	public static function function_purge_all( $blog_id ) {
		self::$calls[] = array( 'function_purge_all', $blog_id );
	}

	/**
	 * Fake batch URL purge of a function plugin.
	 *
	 * @param list<string> $urls URLs.
	 * @return void
	 */
	public static function function_purge_urls( $urls ) {
		self::$calls[] = array( 'function_purge_urls', $urls );
	}

	/**
	 * Fake full purge that fails.
	 *
	 * @return void
	 * @throws RuntimeException Always.
	 */
	public static function failing_purge_all() {
		throw new RuntimeException( 'Cache folder not writable.' );
	}

	/**
	 * Listener of the fake full purge action.
	 *
	 * @return void
	 */
	public static function record_action_purge_all() {
		self::$calls[] = array( 'action_purge_all' );
	}

	/**
	 * Listener of the fake URL purge action.
	 *
	 * @param string $url URL.
	 * @return void
	 */
	public static function record_action_purge_url( $url ) {
		self::$calls[] = array( 'action_purge_url', $url );
	}

	/**
	 * Listener of kklpm_purge_page_cache.
	 *
	 * @param list<string> $urls   URLs.
	 * @param list<string> $purged Cleared plugins.
	 * @return void
	 */
	public static function record_purge_action( $urls, $purged ) {
		self::$calls[] = array( 'kklpm_purge_page_cache', $urls, $purged );
	}
}
