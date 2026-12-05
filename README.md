# KK Landing Pages Manager

A standalone WordPress plugin that turns any page into a landing page with an isolated template and flexible domain routing — no dependency on third-party plugins.

## Description

When a page is enabled as a landing page, the plugin serves an isolated HTML document instead of the active theme's template. By default it does not call `wp_head()` / `wp_footer()`, so no theme or third-party CSS/JS loads unless you explicitly opt in. The page's HTML, CSS, and JavaScript are managed as free-form content stored on the page itself.

The **Domain Router** lets a landing page be reached through a subdomain, a subpath, or an entirely external domain, while keeping the original URL in the browser — no redirect is involved. The plugin only handles the WordPress-side routing (DNS and web server setup are configured separately, see Usage below); a mapping pointing to a deleted or disabled page falls back to a 404 instead of silently serving the wrong content.

When the same landing page is reachable through multiple hosts, one mapping can be marked as **canonical**. The plugin resolves a single canonical URL for it — always from the mapped source page, even when a multilingual adapter serves a translated version — and emits exactly one `<link rel="canonical">` tag, integrating with WordPress core's own canonical output instead of printing a second one. Without a canonical mapping, it falls back to the page's native permalink.

Multilingual support follows an **adapter-first** model: KKLPM ships one adapter per supported plugin (WPML, Polylang, TranslatePress, Weglot), each able to detect whether its own plugin is active. MultilingualPress is not supported in 1.0.0: it keeps each language on a separate multisite site, while the router only resolves pages on the current site, so its adapter is never selected (not even through the priority filter) and the plugin behaves as on a single-language site. At runtime only the adapter matching whichever plugin is actually active on the site is used — the others are simply not selected, not deleted or disabled. If none of them is active, a built-in Null adapter keeps routing behaving exactly as in a single-language site. See [DOC/GestioneMultilingua.md](DOC/GestioneMultilingua.md) for the full behavior (Italian).

## Requirements

- WordPress 6.2 or later
- PHP 7.4 or later
- No dependency on other plugins

## Installation

1. Upload the plugin folder to `wp-content/plugins/`, or install the packaged ZIP through the WordPress admin (**Plugins → Add New → Upload Plugin**).
2. Activate the plugin. Its database table for domain mappings and its default capabilities are set up automatically on activation.

## Usage

**Enable a landing page**
1. Edit a Page and open the **Landing Page** meta box.
2. Check **Enable Landing Page**.
3. Fill in the HTML, CSS, and JavaScript fields (raw, unescaped content; requires the `unfiltered_html` capability, available to Administrators by default).
4. Optionally enable **Show theme header/footer** and/or **Load WordPress CSS/JS** if the page needs the active theme's chrome or WordPress's own enqueued assets.

**Route a custom domain to the page**
1. Go to **Settings → Landing Domain Router**, or use the **Manage routes** link on the Plugins list or inside the Landing Page meta box.
2. Add a mapping: choose a type (subdomain, subpath, or external domain), a value, and the target page.
3. Optionally mark one mapping as **canonical** (see above) when this page has more than one mapped host.
4. Configure DNS and your web server so requests for that host reach this WordPress installation — the plugin does not automate DNS or virtual host setup.

Setup and routing checks: [Local on Windows](DOC/System%20Configuration%20On%20Local.md),
[XAMPP on Windows](DOC/System%20Configuration%20With%20Xampp.md),
or [Apache on Linux](DOC/System%20Configuration%20With%20Apache%20On%20Linux.md).

In the standard admin flow, the router does not expose a per-mapping language field: multilingual resolution is adapter-driven, not based on manually creating one route per language. A visitor can still request a specific language explicitly, or a landing page can offer a manual language switcher, via the `?kklpm_lang=xx` parameter — see [DOC/GestioneMultilingua.md](DOC/GestioneMultilingua.md) for the pattern.

## Permissions

Access is controlled by two capabilities: `kklpm_manage_landing_pages` (Administrator, Editor) and `kklpm_manage_domain_router` (Administrator only). See [DOC/Permissions.md](DOC/Permissions.md) for the full model, including how raw HTML/CSS/JS access is separately gated by WordPress's `unfiltered_html` capability.

## Development

```bash
composer install
npm install          # wp-env and Playwright, for the Docker test suites

composer lint        # PHP_CodeSniffer (WordPress Coding Standards)
composer lint:fix    # Auto-fix what PHPCBF can safely fix

composer test:unit         # Locally: plain PHPUnit, no WordPress bootstrap
composer test:integration  # In Docker (wp-env): WP_UnitTestCase on a single site
composer test:all          # Unit and integration suites (not E2E)
composer test:e2e          # In Docker (wp-env): Playwright end-to-end tests in Chromium
```

Integration and end-to-end tests run only in Docker and need Docker Desktop running; see [tests/integration/README.md](tests/integration/README.md) and [tests/e2e/README.md](tests/e2e/README.md). Unit tests run locally; see [tests/unit/README.md](tests/unit/README.md).

Each Docker suite has its own wp-env environment. The test commands create it on the first run (about a minute and a half) and start it when it is stopped; the commands below manage it by hand and act only on this plugin's environments:

| Suite | Configuration | Site | Start / stop / remove |
|---|---|---|---|
| Integration | `.wp-env.inttest.json` | http://localhost:8893 | `npm run env:tests:start` / `env:tests:stop` / `env:tests:destroy` |
| E2E | `.wp-env.e2etest.json` | http://localhost:8892 | `npm run env:e2e:start` / `env:e2e:stop` / `env:e2e:destroy` |

On Windows, run them from PowerShell or Git Bash, not from WSL on a Windows drive.

### Git hooks

The configured pre-commit hook checks staged additions for secrets, lints staged
PHP with `php -l`, checks staged translation guards, then runs the PHP unit suite.
It stops at the first failure without fixing or staging files. Secret diagnostics
show added-line numbers, never matched values. `commit-msg` rejects AI attribution;
the existing message convention remains under 72 characters.

Check hook configuration with `git config --get core.hooksPath` (expected:
`.githooks`). Hook tooling regressions run separately with Python 3, Bash, Git and
PHP CLI; see [tests/hooks/README.md](tests/hooks/README.md).

## License

GPL-2.0-or-later — the same license used by WordPress core. See [LICENSE](LICENSE) for the full text and [CHANGELOG.md](CHANGELOG.md) for release history.
