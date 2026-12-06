/**
 * Landing Page meta box: shows the code fields only while landing mode is enabled
 * and disables "Load WordPress CSS/JS" while the theme header/footer is used.
 *
 * @package KKLPM
 */

( function () {
	const toggle = document.getElementById( 'kklpm-landing-enabled' );
	const fields = document.getElementById( 'kklpm-landing-fields' );
	const themeHeaderFooterToggle = document.getElementById( 'kklpm-landing-theme-header-footer' );
	const wpAssetsToggle = document.getElementById( 'kklpm-landing-wp-assets' );

	if ( ! toggle || ! fields || ! themeHeaderFooterToggle || ! wpAssetsToggle ) {
		return;
	}

	function syncLandingFieldsVisibility() {
		fields.hidden = ! toggle.checked;
	}

	function syncWpAssetsAvailability() {
		wpAssetsToggle.disabled = themeHeaderFooterToggle.checked;
	}

	toggle.addEventListener( 'change', syncLandingFieldsVisibility );
	themeHeaderFooterToggle.addEventListener( 'change', syncWpAssetsAvailability );
	syncLandingFieldsVisibility();
	syncWpAssetsAvailability();
}() );
