<?php
/**
 * Integration tests for the Polylang language adapter.
 *
 * Polylang itself is not bootstrapped inside WP_UnitTestCase; instead these
 * tests exercise the adapter against the guarded pll_*() shims defined in
 * tests/bootstrap-integration.php, the same technique already used for ACF.
 *
 * @package LandingPageManager
 */

/**
 * Verifies the Polylang adapter wraps the shimmed Polylang functions correctly.
 */
class KKLPMLanguageAdapterPolylangTest extends WP_UnitTestCase {

	/**
	 * Clears shim state before each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->clear_polylang_shim_state();
	}

	/**
	 * Clears shim state after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->clear_polylang_shim_state();
		remove_all_filters( 'pll_check_canonical_url' );

		global $wp;
		unset( $wp->matched_rule );

		parent::tear_down();
	}

	/**
	 * Ensures the adapter is active with the Polylang functions and reads the current and available languages.
	 *
	 * @return void
	 */
	public function test_adapter_reads_languages_from_polylang() {
		$GLOBALS['kklpm_test_pll_current_language'] = 'fr';
		$GLOBALS['kklpm_test_pll_languages_list']   = array( 'it', 'en', 'fr' );

		$adapter = new KKLPM_Language_Adapter_Polylang();

		$this->assertTrue( $adapter->is_active() );
		$this->assertSame( 'fr', $adapter->get_current_language() );
		$this->assertSame( array( 'it', 'en', 'fr' ), $adapter->get_available_languages() );
	}

	/**
	 * Ensures the adapter resolves a translated page ID, and returns null for a language without translation.
	 *
	 * @return void
	 */
	public function test_adapter_resolves_translated_page_id_or_null_without_a_translation() {
		$source_id     = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$translated_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$GLOBALS['kklpm_test_pll_translations'] = array(
			$source_id => array( 'fr' => $translated_id ),
		);

		$adapter = new KKLPM_Language_Adapter_Polylang();

		$this->assertSame( $translated_id, $adapter->get_translated_page_id( $source_id, 'fr' ) );
		$this->assertNull( $adapter->get_translated_page_id( $source_id, 'de' ) );
	}

	/**
	 * Ensures the adapter returns the default-language source page of a translation, and null when the page is
	 * the source itself or has no default-language translation.
	 *
	 * @return void
	 */
	public function test_adapter_resolves_source_page_id_only_for_a_translation_of_another_page() {
		$source_id     = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$translated_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$orphan_id     = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$GLOBALS['kklpm_test_pll_default_language'] = 'en';
		$GLOBALS['kklpm_test_pll_translations']      = array(
			$translated_id => array( 'en' => $source_id ),
			$source_id     => array( 'en' => $source_id ),
		);

		$adapter = new KKLPM_Language_Adapter_Polylang();

		$this->assertSame( $source_id, $adapter->get_source_page_id( $translated_id ) );
		$this->assertNull( $adapter->get_source_page_id( $source_id ) );
		$this->assertNull( $adapter->get_source_page_id( $orphan_id ) );
	}

	/**
	 * Ensures `register()` hooks Polylang's canonical-redirect filter, which is suppressed only for requests
	 * routed by the Domain Router.
	 *
	 * @return void
	 */
	public function test_canonical_redirect_is_suppressed_only_for_routed_requests() {
		global $wp;

		$adapter = new KKLPM_Language_Adapter_Polylang();
		$adapter->register();

		$this->assertNotFalse( has_filter( 'pll_check_canonical_url', array( $adapter, 'maybe_skip_canonical_redirect' ) ) );

		unset( $wp->matched_rule );
		$this->assertSame(
			'https://example.test/it/some-post/',
			$adapter->maybe_skip_canonical_redirect( 'https://example.test/it/some-post/' )
		);

		$wp->matched_rule = KKLPM_Domain_Router_Module::MATCHED_RULE;
		$this->assertFalse( $adapter->maybe_skip_canonical_redirect( 'https://example.test/it/promo/' ) );
	}

	/**
	 * Clears every global used by the Polylang shim functions.
	 *
	 * @return void
	 */
	protected function clear_polylang_shim_state() {
		unset( $GLOBALS['kklpm_test_pll_current_language'] );
		unset( $GLOBALS['kklpm_test_pll_languages_list'] );
		unset( $GLOBALS['kklpm_test_pll_translations'] );
		unset( $GLOBALS['kklpm_test_pll_default_language'] );
	}
}
