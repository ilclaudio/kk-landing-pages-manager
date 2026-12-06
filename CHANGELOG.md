# Changelog


[TODO]
- Generate landing pages using AI and WP connectors.
- Add a grid to a landing page (with infinite scroll or with shortcode).
- Add buttons to the landing page.
- Add forms to the landing page.

## [Unreleased]

Planned first public release: **1.0.0**, matching the release notes prepared in `readme.txt`. The versions below were internal development builds. No public release date has been set.

### Added
- Landing pages with custom HTML, CSS and JavaScript, isolated rendering and optional theme integration.
- Domain and path mappings, canonical URL selection, permission controls and multilingual adapters.

### Fixed
- Respect page passwords, preserve backslashes in saved code, and render complete theme documents and isolated page titles.
- Keep canonical URLs consistent and reject duplicate active mapping addresses.
- Reject query strings and fragments in domain-router subpath values before saving.
- Preserve existing HTML, CSS and JavaScript when malformed non-string values are submitted; read corrupt stored values safely.
- Require a server-side confirmation before deleting a domain mapping, with cancellation and a nonce-protected POST that preserves the landing page and its content.

### Changed
- Use WordPress.org language packs instead of bundled translations and a manual text-domain loader. Keep the POT source for translators.
- Use the `kk-landing-pages-manager` slug and text domain.
- Require WordPress 7.1 and PHP 8.3; refuse network activation and exclude MultilingualPress from adapter selection.

## [0.1.1] - 2026-12-06
### Changed
- Plugin slug and text domain renamed to `kk-landing-pages-manager`; the main file is now `kk-landing-pages-manager.php`. Reactivate the plugin after updating; data is kept.

## [0.1.0] - 2026-12-05
### Added
- Separate permissions for landing pages and domain mappings.
- Quick links to route management.
- Canonical URL selection for mapped pages.
- Multilingual adapters and explicit language selection.
- Docker integration and browser tests; setup guides and plugin readme.
### Fixed
- Password protection and preservation of custom HTML, CSS and JavaScript.
- Theme rendering, isolated page titles and canonical output.
- Missing mapping targets and trailing slashes in mapped URLs.
- Polylang redirects on mapped requests.
- Reject duplicate active addresses, retain conflicting mapping forms and warn about existing duplicates.
- Static-analysis fixes: unavailable page paths, failed path normalization and a landing template without a current post.
### Changed
- Network activation refused; MultilingualPress excluded from adapter selection.
- Minimum requirements raised to WordPress 7.1 and PHP 8.3.
- Development: PHPStan level 8 and `composer check`, GitHub Actions CI, public release ZIP build (`composer build:zip`).

## [DEV-0.0.1] - 2026-07-05
### Added
- First internal development version.
