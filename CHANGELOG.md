# Changelog


[TODO]
- Generate landing pages using AI and WP connectors.
- Add a grid to a landing page (with infinite scroll or with shortcode).
- Add buttons to the landing page.
- Add forms to the landing page.

## [1.0.0]

First public release, matching the release notes in `readme.txt`. The release date is set on publication. The versions below were internal development builds.

### Added
- Landing pages with custom HTML, CSS and JavaScript, isolated rendering and optional theme integration.
- Domain and path mappings, canonical URL selection, permission controls and multilingual adapters.

### Fixed
- Respect page passwords, preserve backslashes in saved code, and render complete theme documents and isolated page titles.
- Keep canonical URLs consistent and reject duplicate active mapping addresses.
- Reject query strings and fragments in domain-router subpath values before saving.
- Preserve existing HTML, CSS and JavaScript when malformed non-string values are submitted; read corrupt stored values safely.
- Require a server-side confirmation before deleting a domain mapping, with cancellation and a nonce-protected POST that preserves the landing page and its content.
- Match subpath mappings with non-ASCII characters (for example `/città`): requests are decoded before comparison, percent-encoded values are saved decoded instead of truncated, and canonical URLs and copied links are percent-encoded.
- Validate mappings before saving: the target must be an existing page not in the trash; values are limited to 255 characters; hostnames must have valid labels; the root path `/` is rejected; malformed non-text fields are refused without PHP warnings.
- Keep the mapped address when a mapping targets the static front page, instead of being redirected to the home URL by WordPress' canonical redirect.
- Do not declare as canonical a subpath mapping that native content overrides; the page keeps its own permalink.
- Print a document title in the isolated template with WordPress assets when the theme does not support `title-tag`.
- Reject control characters in mapping values, and escape them in debug log messages built from the request.
- Keep the submitted values and the edit mode when a mapping is rejected, and mark the field that caused the error.
- Pass the mapping table name as a `%i` identifier placeholder in every repository query.
- Exit early when a plugin PHP file is requested directly.

### Changed
- In the mapping list, rename "Edit" to "Edit mapping" and add an "Edit page" link to the target page's editor.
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
