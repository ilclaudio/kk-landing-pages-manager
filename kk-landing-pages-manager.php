<?php
/**
 * Plugin Name: KK Landing Pages Manager
 * Plugin URI:  https://github.com/ilclaudio/kk-landing-pages-manager
 * Description: Publish hand-coded HTML, CSS and JavaScript landing pages, on their own path, subdomain or external domain.
 * Requires at least: 7.1
 * Requires PHP:      8.3
 * Version:     1.1.0
 * Author:      IoClaudio
 * Author URI:  https://www.claudiobattaglino.it
 * Text Domain: kk-landing-pages-manager
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:  https://github.com/ilclaudio/kk-landing-pages-manager
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

define( 'KKLPM_VERSION', '1.1.0' );
define( 'KKLPM_PLUGIN_FILE', __FILE__ );
define( 'KKLPM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KKLPM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once KKLPM_PLUGIN_DIR . 'includes/utils/class-kklpm-path-utils.php';
require_once KKLPM_PLUGIN_DIR . 'includes/core/class-kklpm-landing-page-meta.php';
require_once KKLPM_PLUGIN_DIR . 'includes/core/class-kklpm-landing-page-view.php';
require_once KKLPM_PLUGIN_DIR . 'includes/core/class-kklpm-landing-templates.php';
require_once KKLPM_PLUGIN_DIR . 'includes/core/class-kklpm-landing-page-module.php';
require_once KKLPM_PLUGIN_DIR . 'includes/core/class-kklpm-landing-pages-admin.php';
require_once KKLPM_PLUGIN_DIR . 'includes/core/class-kklpm-github-updater.php';
require_once KKLPM_PLUGIN_DIR . 'includes/core/class-kklpm-settings-page.php';
require_once KKLPM_PLUGIN_DIR . 'includes/core/class-kklpm-plugin.php';
require_once KKLPM_PLUGIN_DIR . 'includes/domain-router/class-kklpm-domain-map-repository.php';
require_once KKLPM_PLUGIN_DIR . 'includes/domain-router/class-kklpm-domain-router-matcher.php';
require_once KKLPM_PLUGIN_DIR . 'includes/domain-router/class-kklpm-domain-router-module.php';
require_once KKLPM_PLUGIN_DIR . 'includes/domain-router/class-kklpm-page-cache-purger.php';
require_once KKLPM_PLUGIN_DIR . 'includes/domain-router/class-kklpm-domain-router-admin-page.php';
require_once KKLPM_PLUGIN_DIR . 'includes/language-adapters/interface-kklpm-language-adapter.php';
require_once KKLPM_PLUGIN_DIR . 'includes/language-adapters/class-kklpm-language-adapter-null.php';
require_once KKLPM_PLUGIN_DIR . 'includes/language-adapters/class-kklpm-language-adapter-wpml.php';
require_once KKLPM_PLUGIN_DIR . 'includes/language-adapters/class-kklpm-language-adapter-polylang.php';
require_once KKLPM_PLUGIN_DIR . 'includes/language-adapters/class-kklpm-language-adapter-translatepress.php';
require_once KKLPM_PLUGIN_DIR . 'includes/language-adapters/class-kklpm-language-adapter-weglot.php';
require_once KKLPM_PLUGIN_DIR . 'includes/language-adapters/class-kklpm-language-adapter-multilingualpress.php';
require_once KKLPM_PLUGIN_DIR . 'includes/language-adapters/class-kklpm-language-adapter-resolver.php';

register_activation_hook( __FILE__, array( 'KKLPM_Plugin', 'activate' ) );

KKLPM_Plugin::bootstrap();
