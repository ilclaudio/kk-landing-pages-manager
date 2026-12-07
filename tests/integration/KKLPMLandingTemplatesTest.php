<?php
/**
 * Integration tests for the starter templates and their filter.
 *
 * @package KKLPM
 */

/**
 * Verifies the bundled templates offered by WordPress and the kklpm_landing_templates filter.
 */
class KKLPMLandingTemplatesTest extends WP_UnitTestCase {

	/**
	 * Themes and plugins can add and remove templates; what they return is cleaned up.
	 *
	 * @return void
	 */
	public function test_filter_adds_and_removes_templates() {
		$templates = KKLPM_Landing_Templates::get_templates();
		$this->assertSame( array( 'blank', 'product-launch' ), array_keys( $templates ) );
		$this->assertSame( 'Product launch', $templates['product-launch']['label'] );
		$this->assertNotSame( '', $templates['product-launch']['description'] );

		$change = static function ( $templates ) {
			unset( $templates['blank'] );
			$templates['agency-offer'] = array(
				'label' => 'Agency offer',
				'html'  => '<main>Offer</main>',
			);
			$templates['broken']       = 'not a template';
			return $templates;
		};
		add_filter( KKLPM_Landing_Templates::FILTER, $change );

		try {
			$templates = KKLPM_Landing_Templates::get_templates();
		} finally {
			remove_filter( KKLPM_Landing_Templates::FILTER, $change );
		}

		$this->assertSame( array( 'product-launch', 'agency-offer' ), array_keys( $templates ) );
		$this->assertSame( '<main>Offer</main>', $templates['agency-offer']['html'] );
		$this->assertSame( '', $templates['agency-offer']['css'] );
	}
}
