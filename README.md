# KK Landing Pages Manager

[![CI](https://github.com/ilclaudio/kk-landing-pages-manager/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/ilclaudio/kk-landing-pages-manager/actions/workflows/ci.yml)

Publish hand-coded landing pages from your existing WordPress site. Write the page in HTML, CSS and JavaScript (by hand, from a design tool or with an AI) and serve it on its normal URL, a subpath, a subdomain or an external domain, without a separate WordPress installation.

Typical uses: campaigns, product launches, events and small microsites. The plugin works without other plugins; multilingual integrations are optional.

## Requirements

- WordPress 7.1 or later
- PHP 8.3 or later

## Quick start

1. Download `kk-landing-pages-manager-<version>.zip` from the assets of the [latest release](https://github.com/ilclaudio/kk-landing-pages-manager/releases/latest) (not the “Source code” archives, which contain the development files), upload it through **Plugins → Add New → Upload Plugin**, then activate it.
2. Create a Page named “Promo demo”, open **Landing Page** and check **Enable Landing Page**.
3. Enter `<h1>My first landing page</h1>` in HTML, leave both rendering options unchecked and publish. Raw HTML/CSS/JS editing requires `unfiltered_html`, normally available to Administrators and Editors on single-site WordPress.
4. Under **Landing Pages → Landing Domain Router**, add an active `subpath` mapping with value `/promo` and select that Page. Choose a path not already used by native content.
5. Use **Copy link** in the mapping list, then open the copied address in a private browser window. Expect the heading, the mapped address retained in the browser and no theme header/footer. Follow the slash convention shown by Copy link.

No extra DNS record is needed for this subpath example. For a subdomain or external domain, configure DNS, the web server and HTTPS first; use a hostname without a scheme, port or path. Keep the primary WordPress addresses unchanged.

## Editing a landing page

While **Enable Landing Page** is checked, the editor hides the page's blocks and shows an informational notice in the Landing Page box. **Show block content** lets you inspect existing blocks; they stay saved but are not rendered by the landing template. Disabling the landing page keeps its code and shows the normal theme page again; without block content that page is empty, and its routes stay active. Add a title to save a new page without blocks.

The HTML, CSS and JavaScript fields use the WordPress code editor, with syntax highlighting, search and resizable panels. Error hints are enabled only for JavaScript. Press **Esc**, then **Tab** to move out of an editor. If syntax highlighting is disabled in your WordPress profile, plain text fields are used instead.

Save the page to keep changes to the code or display options. The browser asks for confirmation if you leave with unsaved changes, including an inserted template. Returning the fields to their saved values clears that warning.

To see your changes, save the page and open it with **View Page**. There is no separate preview of unsaved code yet. On a published landing page, the WordPress **Preview** button shows the code last saved, and saved changes are public at once; to try changes first, work on a draft or on a copy of the page.

## Screenshots

![Landing Pages → Overview](assets/screenshots/screenshot-5.png)

**Landing Pages → Overview**: a getting-started guide in six steps, buttons to create and find landing pages and to open the Domain Router, and links to the setup guides and documentation.

| | |
| --- | --- |
| ![Landing Page box in the Page editor](assets/screenshots/screenshot-1.png) | ![Add Mapping form in Landing Pages → Landing Domain Router](assets/screenshots/screenshot-2.png) |
| Landing Page box in the Page editor: enable the landing page, choose the display options and add custom HTML, CSS and JavaScript. | **Landing Pages → Landing Domain Router**: add a subpath, subdomain or external domain mapping and optionally mark it as canonical. |
| ![Mapping list](assets/screenshots/screenshot-3.png) | ![Isolated landing page](assets/screenshots/screenshot-4.png) |
| Mapping list with type, address, target page, canonical flag, status and quick actions such as **Copy link**. | An isolated landing page rendered without the theme layout. |

## Rendering modes

| Mode | Show theme header/footer | Load WordPress CSS/JS | Result |
| --- | --- | --- | --- |
| Isolated | Off | Off | Standalone document with saved HTML/CSS/JS |
| Isolated with WordPress assets | Off | On | Standalone document with `wp_head()` / `wp_footer()` and enqueued assets |
| Theme structure | On | Ignored | Landing content inside the active theme's header and footer |

Raw HTML does not execute blocks or shortcodes. WordPress visibility and password protection still apply.

## Landing Pages menu

The **Landing Pages** menu opens **Overview**: the plugin logo and version, six illustrated steps to create and publish a landing page, links to **New landing page**, **All landing pages**, **Landing Domain Router** and **Settings** according to your permissions, and a Resources box with the setup guides for Local, XAMPP and Apache, the documentation on GitHub, the changelog and the issue tracker. The same destinations remain in the submenu. Landing pages stay WordPress Pages: **All landing pages** opens the **Landing pages** view of the Pages list, and every landing page shows "— Landing page" next to its title. Translations that inherit Enable Landing Page from their source page are included. On the Plugins screen, the plugin row links to **Overview** and **Settings**.

**Landing Pages → New landing page** opens a new Page with Landing Page already enabled. New and existing landing pages skip the WordPress pattern dialog; your preference for other pages is kept.

## Starter templates

In the Landing Page box, select a template under **Start from a template**, then press **Insert template**. The plugin includes seven:

- **Simple call to action**: a headline, a paragraph and a button.
- **Launch with sign-up**: header, hero, three benefits, a sign-up section and a footer.
- **Plugin showcase**: a plugin or an app already available, with screenshot, features, compatibility, optional plans, FAQ and download.
- **Consultant – request a quote**: a professional or a service, with method, sample testimonials and a request for a quote.
- **Workshop with registration**: a workshop with date and time zone, program, speaker, registration and a countdown. The countdown reads `data-start` and `data-end`; after the start it hides the registration.
- **Mobile link card**: a business card for phones with large link buttons.
- **Thank you – next steps**: a confirmation after a form or a purchase.

No template is selected initially. When the fields already contain code, the list is behind **Replace with a template…**. Inserting one fills HTML, CSS and JavaScript and asks for confirmation before replacing existing code. Save the page to keep it. The bundled templates use no external resources and no forms, and keep their styles inside a `.lp` wrapper. Replace example text and the links marked with a `Replace` comment before publishing.

### Adding your own templates

A template is a folder named after its slug (lowercase letters, digits, hyphens and underscores) with:

- `index.html`: the content of the page body (required);
- `style.css` and `script.js`: CSS without a `<style>` tag and JavaScript without a `<script>` tag (optional);
- `template.json`: `label`, `description` and `order` (optional; without it the label comes from the slug, and templates without an order are listed last).

```json
{ "label": "Event", "description": "Date, venue and a registration button.", "order": 30 }
```

Put the folder in `kklpm-templates/` of your child theme or of your theme. Do not add folders to the plugin itself: updates replace it. For a slug, the first folder found wins, in this order: child theme, parent theme, plugin. A folder with the slug of a bundled template replaces it.

Templates contain raw HTML, CSS and JavaScript. They are offered only to users with the `unfiltered_html` capability and are inserted only on their request. The `kklpm_landing_template_paths` filter receives the folders scanned, in order of precedence, and can add or remove one.

```php
add_filter( 'kklpm_landing_template_paths', function ( $paths ) {
	// Before the plugin's own folder, which is always last.
	array_splice( $paths, -1, 0, array( WP_CONTENT_DIR . '/my-landing-templates' ) );
	return $paths;
} );
```

Themes and plugins can also change the list from code with the `kklpm_landing_templates` filter. Slugs use lowercase letters, digits, hyphens and underscores; entries without a label are ignored.

```php
add_filter( 'kklpm_landing_templates', function ( $templates ) {
	$templates['event'] = array(
		'label'       => 'Event',
		'description' => 'Date, venue and a registration button.',
		'html'        => '<div class="lp"><h1>Our event</h1></div>',
		'css'         => '.lp h1 { color: #1d4ed8; }',
		'js'          => '',
	);
	unset( $templates['simple-cta'] );
	return $templates;
} );
```

## Routing and canonical URLs

Only one mapping per normalized address can be active; inactive alternatives are allowed. Conflicts are rejected with a link to the existing mapping. Older duplicates are reported for manual correction.

The mapping screen highlights the route being edited and keeps your entries after a rejected save. Inactive mappings are dimmed and labelled; unpublished target pages and disabled landing mode are flagged. **Disable** asks for confirmation; **Delete** opens a separate confirmation screen and keeps the Page and its content.

Matching is exact. A published native page or post takes precedence over a conflicting subpath; drafts and private content do not. Missing, trashed or non-Page targets return a 404 page. Disabling landing mode on the source keeps the mapping active; the resolved page uses normal theme rendering if it is not a landing page. Disabling the mapping restores normal WordPress handling.

An active mapping marked **Canonical** takes precedence over the page's native permalink. For mapped translations, canonical selection belongs to the source page. See [Routing](DOC/Routing.md) for the full policy.

## Limits

- DNS, virtual hosts and HTTPS certificates require manual configuration.
- Page caches are not cleared for mapped addresses: saving a landing page refreshes only its WordPress permalink in the cache. After changing a landing page with a subpath mapping, clear the page cache. A subdomain or an external domain may be cached in a separate folder per host, which the cache's own clear button can leave untouched: with WP Super Cache, **Delete Cache** empties only the folder of the WordPress address, so delete `wp-content/cache/supercache/<host>/` of the mapped host, or keep that host out of the cache. There you may see the cached copy even while logged in, because the login cookie belongs to the WordPress domain.
- Polylang is verified with native permalinks and subpath mappings. WPML, TranslatePress and Weglot adapters are experimental; MultilingualPress is unsupported.
- Network activation is refused; activate separately on each multisite site. Automated integration and browser tests cover single-site installations.
- Uninstall retains page metadata and mappings; capability cleanup covers roles on the current site only.

## Updates and privacy

New versions are published as [GitHub releases](https://github.com/ilclaudio/kk-landing-pages-manager/releases). WordPress shows them on **Dashboard → Updates** and on the Plugins screen, and installs them with **Update now** or, if you enable it, as an auto-update. Updating keeps the plugin folder, settings, landing pages and mappings.

The plugin contacts GitHub only during the WordPress update check (about twice a day, and when you click **Check again** on **Dashboard → Updates**), never while serving a page to visitors:

| Request | Host | When |
| --- | --- | --- |
| Latest published release | `api.github.com` | Each update check; a valid answer is cached for 12 hours |
| Plugin header at the release tag, for the WordPress and PHP requirements | `raw.githubusercontent.com` | Only when the release is newer than the installed version |
| Release ZIP | `github.com` and GitHub's download servers | Only when you, or an auto-update, install the new version |

These requests send a generic User-Agent, `KK-Landing-Pages-Manager/<version>`, without the address of the site, and no cookies or personal data. GitHub still receives the IP address of the server and the plugin version, under the [GitHub Privacy Statement](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement). Errors and rate limits show no update; WordPress tries again at the next check.

To turn the check off, clear **Check for updates on GitHub** in **Landing Pages → Settings** (requires `update_plugins`; on multisite the setting applies to the whole network), then install new versions manually from the releases page. Code can also set it with the `kklpm_github_updates_enabled` filter, which then disables the checkbox.

A plugin folder that contains `.git` (a Git working copy) is never offered updates, so an update cannot overwrite a development checkout. The `kklpm_is_vcs_checkout` filter can change this.

To update manually, upload the ZIP of the newer release through **Plugins → Add New → Upload Plugin** and choose **Replace current with uploaded**.

The plugin stores no data about visitors and sets no cookies. Uninstalling it removes the update setting and the cached release.

## Translations

The interface is in English. The plugin ships the POT source in `languages/` (text domain `kk-landing-pages-manager`); WordPress loads a compiled translation placed in `wp-content/languages/plugins/`, for example `kk-landing-pages-manager-it_IT.mo`. The plugin is not hosted on WordPress.org, so no language packs are downloaded automatically.

## Documentation

| Guide | Purpose |
| --- | --- |
| [Permissions](DOC/Permissions.md) | Access, raw content editing and uninstall behavior |
| [Routing](DOC/Routing.md) | Matching, fallback, rendering and canonical URLs |
| [Multilingual behavior](DOC/Multilingual.md) | Adapter support, translations and language selection |
| [Apache on Linux](DOC/System%20Configuration%20With%20Apache%20On%20Linux.md) | Server, DNS and public HTTPS configuration |
| [Local on Windows](DOC/System%20Configuration%20On%20Local.md) | Local HTTP setup and routing checks |
| [Local router utility](utils/README.md) | Check and reload Local's nginx after saving HTTP aliases |
| [XAMPP on Windows](DOC/System%20Configuration%20With%20Xampp.md) | Apache virtual hosts and local HTTP checks |

## Development

```bash
composer install
npm install          # wp-env and Playwright, for the Docker test suites

composer check      # Syntax, coding standards, static analysis and unit tests, in this order
composer lint:php   # PHP syntax check (php -l) of every first-party PHP file
composer lint       # PHP_CodeSniffer (WordPress Coding Standards)
composer lint:fix   # Auto-fix what PHPCBF can safely fix
composer phpstan    # PHPStan, level 8 (phpstan.neon.dist)

composer test:unit         # Locally: plain PHPUnit, no WordPress bootstrap
composer test:integration  # In Docker (wp-env): WP_UnitTestCase on a single site
composer test:all          # Unit and integration suites (not E2E)
composer test:e2e          # In Docker (wp-env): Playwright end-to-end tests in Chromium

composer build:zip         # Release ZIP in build/ (clean working tree, runs composer check first)
```

PHPStan analyses the plugin code as PHP 8.3 with the WordPress stubs, without a baseline or ignored errors: fix the code or its PHPDoc instead of suppressing a finding.

Integration and end-to-end tests run only in Docker and need Docker Desktop running; see [tests/integration/README.md](tests/integration/README.md) and [tests/e2e/README.md](tests/e2e/README.md). Unit tests run locally; see [tests/unit/README.md](tests/unit/README.md).

Each Docker suite has its own wp-env environment. The test commands create it on the first run (about a minute and a half) and start it when it is stopped; the commands below manage it by hand and act only on this plugin's environments:

| Suite | Configuration | Site | Start / stop / remove |
|---|---|---|---|
| Integration | `.wp-env.inttest.json` | http://localhost:8893 | `npm run env:tests:start` / `env:tests:stop` / `env:tests:destroy` |
| E2E | `.wp-env.e2etest.json` | http://localhost:8892 | `npm run env:e2e:start` / `env:e2e:stop` / `env:e2e:destroy` |

On Windows, run them from PowerShell or Git Bash, not from WSL on a Windows drive.

### Reload the Local router on Windows

After saving HTTP aliases, run from this directory in PowerShell **as administrator**, using the account that runs Local:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\utils\reload-local-router.ps1
```

The utility finds the running router's nginx executable and checks the configuration before requesting a reload. Add `-CheckOnly` to validate without reloading, or `-WhatIf` to inspect without invoking nginx. It does not edit aliases, `hosts` or certificates. Local may remove manual aliases when it regenerates its configuration; reloading alone does not restore them. See the [utility instructions](utils/README.md) and [Local guide](DOC/System%20Configuration%20On%20Local.md). The `utils/` directory is excluded from the release ZIP.

### Release ZIP

`composer build:zip` writes `build/kk-landing-pages-manager-<version>.zip`, with the folder `kk-landing-pages-manager/` at its root. It packages only files tracked by Git and not listed in `.distignore`, refuses development files and missing required files, and requires the same version in the plugin header, `KKLPM_VERSION`, `readme.txt` (Stable tag) and `VERSION.txt`. It prints the revision and the SHA-256 of the archive. `-- --allow-dirty` builds from an uncommitted working tree (the package may then differ from the revision); `-- --skip-checks` skips `composer check`.

### Continuous integration

GitHub Actions run the same commands (`.github/workflows/`):

| Workflow | When | Jobs |
|---|---|---|
| `ci.yml` | Push to `dev` and `main`, pull requests to `main`, by hand | `composer check` on PHP 8.3 and 8.4; whitespace and conflict markers; Composer and npm audit (high and critical findings block); release ZIP, kept 7 days as an artifact; integration suite on WordPress 7.1.5 and the latest release, after the checks pass; workflow validation (actionlint) |
| `e2e.yml` | By hand only (*Run workflow*, available from `main`) | End-to-end suite in Chromium; report and traces of failed tests kept 7 days |

### Git hooks

The configured pre-commit hook checks staged additions for secrets, lints staged
PHP with `php -l`, then runs the PHP unit suite.
It stops at the first failure without fixing or staging files. Secret diagnostics
show added-line numbers, never matched values. `commit-msg` rejects AI attribution;
the existing message convention remains under 72 characters.

Check hook configuration with `git config --get core.hooksPath` (expected:
`.githooks`). Hook tooling regressions run separately with Python 3, Bash, Git and
PHP CLI; see [tests/hooks/README.md](tests/hooks/README.md).

## License

GPL-2.0-or-later — the same license used by WordPress core. See [LICENSE](LICENSE) for the full text and [CHANGELOG.md](CHANGELOG.md) for release history.
