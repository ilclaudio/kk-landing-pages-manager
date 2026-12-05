=== KK Landing Pages Manager ===
Tags: landing page, custom html, domain mapping
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create landing pages with custom HTML, CSS and JavaScript, isolated templates, and routing through subpaths, subdomains or external domains.

== Description ==

KK Landing Pages Manager turns existing WordPress Pages into landing pages with custom HTML, CSS and JavaScript. It works independently of other plugins.

Use an isolated template to serve your landing content without the active theme's layout. By default, this template does not load assets through wp_head() or wp_footer(). You can optionally load WordPress-enqueued assets or render the landing content through the active theme's header and footer.

The Landing Domain Router serves a landing page through a subpath, subdomain or external domain while retaining the requested address in the browser. All mapped hostnames must reach this same WordPress installation. DNS, web server configuration and HTTPS certificates must be configured separately; the plugin does not provision them.

Features:

* Enable landing pages from the Page editor.
* Store custom HTML, CSS and JavaScript on each landing page.
* Choose an isolated template or the active theme's header and footer.
* Manage active domain and path mappings under Settings > Landing Domain Router.
* Select one active canonical mapping per page; otherwise use the native WordPress permalink.
* Keep native content ahead of a conflicting subpath mapping.
* Respect WordPress visibility and password protection rules.

This is a development version, currently numbered 0.0.1. Content Grid, Infinite Scroll and AI features are planned for future versions and are not included.

= Multilingual behavior =

Without a supported multilingual plugin, the router uses the original page. Polylang support has been checked with native permalinks and subpath mappings. Adapters for WPML, TranslatePress and Weglot are experimental and have not been verified with those plugins.

For mapped requests, ?kklpm_lang=xx can explicitly request a language. If no translation is available, the router falls back to the source page. A translation served through a source page's mapping uses the source page's canonical URL; a directly visited translation uses its own permalink. Mapped URLs do not provide per-language hreflang output.

MultilingualPress is not supported. The router resolves pages within the current site, not across sites in a multisite network.

== Installation ==

1. Upload the landing-pages-manager folder to /wp-content/plugins/, or upload the plugin ZIP through Plugins > Add New > Upload Plugin.
2. Activate KK Landing Pages Manager. Activation creates the mapping table and grants the plugin's capabilities.
3. Edit a Page, open the Landing Page meta box and select Enable Landing Page.
4. Enter your HTML, CSS and JavaScript, then publish or update the Page.
5. To add an alternate address, go to Settings > Landing Domain Router, select a mapping type and target page, enter its value and enable Active.
6. For a subdomain or external domain, configure DNS and your web server to serve this same WordPress installation. For HTTPS, install a certificate covering every served hostname.

Keep WordPress Address and Site Address on the primary site URL. Do not change them for each mapping. Use a host value without a scheme, port or path; start a subpath value with a slash. Follow the permalink convention shown by Copy link in the mapping list.

For Apache on Linux, configure ServerName/ServerAlias and the same DocumentRoot and PHP handler as the primary site. Provision HTTPS for each hostname, for example with Certbot, and keep certificate renewal enabled. Redirect HTTP to HTTPS on the same hostname rather than redirecting all aliases to the primary domain.

On multisite, network activation is refused. Activate the plugin separately on each site that needs it. Automated integration and end-to-end testing currently covers single-site installations.

== Frequently Asked Questions ==

= Does the plugin configure DNS or HTTPS? =

No. Configure DNS, virtual hosts and certificates on your server. An entry in a workstation's hosts file alone does not configure web server routing or certificate trust.

= Who can edit landing pages and domain mappings? =

Administrators and Editors receive the landing-page capability by default. Only Administrators receive the domain-router capability. Normal page editing permissions still apply. Editing raw HTML, CSS and JavaScript also requires WordPress's unfiltered_html capability, which may be restricted by your site or multisite configuration.

= What happens when a mapping is disabled or its target becomes unavailable? =

Disabling or deleting a mapping restores normal WordPress handling of that URL. An active mapping whose target is deleted or no longer enabled as a landing page returns 404. Draft, private and password-protected pages remain subject to WordPress's access rules.

= Which URL is canonical? =

An active mapping marked Canonical takes precedence. Without one, the page uses its native WordPress permalink. The plugin emits a single canonical tag for the landing page. See the multilingual notes above for translated content.

= Does uninstalling delete my content and mappings? =

No. Uninstalling retains landing-page content and the domain-mapping table. It removes the plugin's capabilities from roles on the current site only; it does not perform network-wide cleanup. Back up your database before any manual data removal.

= Are the minimum WordPress and PHP versions fully tested? =

The declared minimum requirements are WordPress 6.2 and PHP 7.4. The current Docker integration and browser test environments use WordPress 7.1.5 and PHP 8.3; verification at the declared minimum versions is still pending.

== Changelog ==

= 0.1.0 =
* Landing-page permission controls and protected-content handling.
* Canonical mapping selection and multilingual adapter handling.
* Domain-router and template fixes, including permalink slash handling and isolated page titles.
* Docker-based integration and browser tests.

= 0.0.1 =
* Initial internal development version; not a public stable release.
