# Changelog

## [1.0.2] - Unreleased

First public release, distributed on GitHub.

### Added
- Landing Pages Overview with the plugin logo, a numbered getting-started guide, shortcuts to the list, page creation and Domain Router according to user permissions, and links to the setup guides (Local, XAMPP, Apache) and documentation on GitHub.

### Changed
- The Landing Page list of the Domain Router offers landing pages only, and new mappings or a new target page must be landing pages. The current page of an existing mapping stays selectable, marked "Landing disabled", and saved mappings keep working as before.

### Fixed
- Copy link restores its label after repeated clicks and shows "Copy failed" when the link could not be copied.
- The countdown of the Workshop with registration template stops its timer once the event has ended (templates inserted from this version on).
- Encoded spaces or control characters at the ends of a path (such as `/promo%20`) no longer serve the landing page mapped to `/promo`.
- The Domain Router screen ignores array values in its `edit` and `kklpm_conflict` addresses instead of opening mapping #1.

## [1.0.1] - 2026-12-15

Candidate submitted to the WordPress.org Plugin Directory; not distributed publicly. Earlier versions were internal builds.

### Added
- Landing pages written in HTML, CSS and JavaScript, with code editors, starter templates and three display modes.
- Domain Router: serve a landing page on a subpath, subdomain or external domain, with canonical URL control.
- Separate permissions for landing pages and mappings; Polylang supported, WPML, TranslatePress and Weglot experimental.
