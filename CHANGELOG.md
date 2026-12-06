# Changelog

## [Unreleased]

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
