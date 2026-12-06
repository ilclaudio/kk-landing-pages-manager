<?php
/**
 * PHPStan bootstrap: runtime constants that the analysis cannot infer.
 *
 * The plugin constants are defined in kk-landing-pages-manager.php when WordPress loads the plugin;
 * PHPStan does not execute that file, so they are declared here with their types.
 *
 * @package LandingPageManager
 */

define( 'KKLPM_VERSION', '0.0.0' );
define( 'KKLPM_PLUGIN_FILE', dirname( __DIR__, 2 ) . '/kk-landing-pages-manager.php' );
define( 'KKLPM_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'KKLPM_PLUGIN_URL', 'https://example.org/wp-content/plugins/kk-landing-pages-manager/' );
