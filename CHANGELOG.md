# Changelog


[TODO]
- Generate landing pages using AI and WP connectors.
- Add a grid to a landing page (with infinite scroll or with shortcode).
- Add buttons to the landing page.
- Add forms to the landing page.

## [1.0.0]
First public release; date set on publication. Earlier versions were internal builds.
### Added
- Landing pages with custom HTML, CSS and JavaScript, isolated rendering and optional theme integration.
- Domain and path mappings, canonical URL selection, permission controls and multilingual adapters.
- Starter templates "Blank" and "Product launch" in the Landing Page box, extensible with the `kklpm_landing_templates` filter.
- "New landing page" link under Pages and on the Plugins screen: a new page with Landing Page enabled, without the pattern dialog.
### Fixed
- Respect page passwords, preserve saved code and handle malformed content safely.
- Fix theme rendering, isolated page titles, canonical URLs and front-page mapping redirects.
- Validate mapping addresses and targets, reject duplicates and support non-ASCII paths.
- Preserve invalid mapping forms, highlight errors and confirm deletion without removing page content.
- Harden database queries, debug logs and direct PHP access.
### Changed
- Add separate "Edit mapping" and "Edit page" links.
- Show which mapping is being edited, with Cancel and a highlighted row, and name the route in save messages.
- Dim inactive mappings in the list and show each status as a labelled badge.
- Flag unpublished target pages and disabled landing pages in the mapping form and list.
- Ask for confirmation in the browser before disabling a mapping.
- While Landing Page is enabled, hide the page content in the editor behind a notice, with a button to show it.
- On a new landing page without a title, explain in the editor that a title is needed to save it.
- Edit HTML, CSS and JavaScript with the WordPress code editor: resizable, with error hints for JavaScript and keyboard help; plain fields are kept when syntax highlighting is disabled in the user profile.
- Use WordPress.org language packs and the `kk-landing-pages-manager` slug and text domain.
- Require WordPress 7.1 and PHP 8.3; exclude network activation and MultilingualPress.

## [0.1.1] - 2026-12-06
### Changed
- Plugin slug and text domain renamed to `kk-landing-pages-manager`; the main file is now `kk-landing-pages-manager.php`. Reactivate the plugin after updating; data is kept.

## [0.1.0] - 2026-12-05
### Added
- Separate permissions, route-management links, canonical selection and multilingual adapters.
- Docker integration and browser tests, setup guides and plugin readme.
### Fixed
- Password protection, saved code, theme rendering, titles and canonical output.
- Mapping targets, trailing slashes, Polylang redirects and duplicate-address handling.
- Edge cases identified by static analysis.
### Changed
- Network activation refused; MultilingualPress excluded from adapter selection.
- Minimum requirements raised to WordPress 7.1 and PHP 8.3.
- Add PHPStan level 8, GitHub Actions CI and release ZIP tooling.

## [DEV-0.0.1] - 2026-07-05
### Added
- First internal development version.
