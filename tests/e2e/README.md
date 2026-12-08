# End-to-End Tests

End-to-end tests drive a real browser (Playwright, Chromium) through the
WordPress admin and the frontend. They check what a user actually sees and
does, which integration tests cannot cover.

They run **only in Docker**, in an isolated WordPress started by
[wp-env](https://www.npmjs.com/package/@wordpress/env), separate from the
environment of the integration tests.

---

## Requirements

- Docker Desktop (or the Docker engine on Linux), running
- Node.js 22.13 or later and npm
- Composer

Install the tools once, from the plugin root:

```bash
composer install
npm install
npx playwright install chromium
```

---

## Run the suite

From the plugin root:

```bash
composer test:e2e
```

The command checks that Docker answers, starts the E2E environment (it creates
the containers and installs WordPress the first time, then reuses them), and
runs Playwright.

Extra arguments go to Playwright:

```bash
composer test:e2e -- -g "landing page"
```

| Command | What it does |
|---|---|
| `npm run test:e2e:headed` | Runs the suite with a visible browser |
| `npm run test:e2e:ui` | Opens the Playwright UI mode |
| `npm run test:e2e:report` | Opens the HTML report of the last run |

---

## The E2E environment

| Setting | Value |
|---|---|
| Configuration | `.wp-env.e2etest.json` |
| WordPress | 7.1.5, `WP_DEBUG` on, log in `wp-content/debug.log` |
| PHP | 8.3 |
| Site | http://localhost:8892 |
| Administrator | `admin` / `password` (public wp-env defaults, disposable) |

```bash
npm run env:e2e:start     # start the environment without running tests
npm run env:e2e:stop      # stop it (data kept)
npm run env:e2e:destroy   # remove its containers, volumes and images
```

These commands act only on this plugin's E2E environment. Never clean Docker
globally: other projects may have containers and volumes.

On Windows, with the checkout on a Windows drive, run the commands from
PowerShell or Git Bash, not from WSL (see the same note in
[tests/integration/README.md](../integration/README.md#windows)).

---

## How the suite works

- **One worker, no retries.** Tests share one WordPress; a failure must be
  seen, not hidden by a retry.
- **Artifacts of failures only.** Screenshot, trace and page snapshot of a
  failed test are kept in `test-results/`; the HTML report in
  `playwright-report/`. Both are ignored by Git and left out of the ZIP.
- **Session.** The global setup signs in the administrator once and stores
  the session in `tests/e2e/.auth/` (ignored by Git). It also turns off the
  welcome guide of the block editor.
- **Test data.** `tests/e2e/support/fixtures.php` runs through WP-CLI inside
  the environment and creates pages, Domain Router mappings and users. Every
  page of the suite has a slug starting with `kklpm-e2e-` or a title starting
  with `KKLPM E2E`, every mapping a value containing `kklpm-e2e`, every user a
  login starting with `kklpm-e2e-`. The cleanup deletes only those objects and
  the mappings that point to the test pages. It runs after every test, failed
  ones included, and in the global setup, so data left by an interrupted run
  is removed first.
- **Helpers.** `tests/e2e/support/editor.js` opens the Landing Page meta box
  in the block editor, saves a page, signs in another user and provides the
  storage state of an anonymous visitor.
- **Selectors.** By role and label, as a user finds the controls.

---

## Catalog

E2E tests are written only when strictly necessary: the priority is unit,
then integration, then E2E. Each file states at the top which cases
integration tests already cover and what the browser adds.

| File | Test | Purpose |
|---|---|---|
| `specs/smoke.spec.js` | an administrator publishes a landing page that the frontend serves in place of the theme | Block editor: enable Landing Page with HTML, CSS and JavaScript, publish, find the settings again after a reload; frontend: isolated landing with the CSS applied and the script run, no theme markup |
| `specs/landing-content.spec.js` | while Landing Page is enabled the block editor hides the block content behind a notice in the box | One informative notice in the Landing Page box, right under the checkbox, none above the canvas; blocks hidden, title visible; "Show/Hide block content" button in the notice; notice hidden and blocks shown when disabled, hidden again when enabled |
| | on a page without blocks the notice has no button to show them | Button offered only when the page has blocks |
| | the raw fields are code editors whose typed content is saved | Label focuses the editor; keyboard help (Esc, then Tab) read with each editor; resizable editors, HTML the tallest; typing updates the hidden field; lint markers on JavaScript errors, no lint gutter on HTML and CSS; content saved and shown again after a reload |
| | on a new page without title the notice explains why the page cannot be saved yet | Hint "Add a page title to save this page." while Save draft is disabled; gone, and Save draft enabled, once the title is written |
| | leaving with unsaved changes of the Landing Page box asks for confirmation | No "Leave site?" warning without changes; warning after typing in a code editor (the page stays); none after saving; warning after changing an option of the box, none once it is set back |
| | disabling and enabling Landing Page keeps the raw content and switches the frontend | Fields hidden at once when disabled; theme served while disabled; HTML, CSS and JavaScript (backslashes and quotes included) back unchanged when enabled again |
| `specs/landing-templates.spec.js` | a template replaces the raw code only after a confirmation | Nothing chosen at first (empty description, Insert disabled); description of the chosen template; browser confirmation when the fields have code: dismissed keeps them, accepted puts the template in the code editors (focus on HTML) |
| | the New landing page link opens a landing page without the pattern dialog | New administrator (dialog preference on): Pages submenu link opens a page with Landing Page enabled; the "Choose a pattern" dialog, recorded when WordPress mounts it, is closed by the meta box script; notice hint "Start from a template below." while the fields are empty, gone after the insertion; template inserted without confirmation; leaving with the template not saved shows the "Leave site?" warning; a normal new page still shows the dialog |
| | an existing landing page without blocks opens without the pattern dialog | Saved landing without blocks reopened by a user with the dialog preference on: the dialog is mounted and closed by the meta box script |
| `specs/rendering.spec.js` | the WordPress CSS/JS option is unavailable while the theme header/footer is shown | The meta box script disables the option and enables it again |
| `specs/domain-router.spec.js` | an administrator manages a subpath mapping and the site follows each change | Create, edit, disable, enable, delete from the router screen; mapped URL served without changing address, one canonical tag that answers 200 (no redirect); page canonical back to its permalink without mappings |
| `specs/mapping-conflicts.spec.js` | conflicting mappings retain the form and allow an inactive replacement | Actual conflict redirects retain edit/create fields; enabling a replacement fails until the existing mapping is disabled |
| | requests the router does not own › keep the canonical, the redirects and the 404 of WordPress | Non-interference: unrelated page canonical and theme, native redirect from `?page_id=`, unmapped path 404 |
| `specs/permissions.spec.js` | an Editor manages landing pages but cannot reach the Domain Router | Editor: meta box and raw fields usable; router screen missing from the menu and refused by address (403) |
| `specs/accessibility.spec.js` | the Landing Page meta box has no axe violations and works from the keyboard | axe (WCAG 2.x A/AA) on the box, before and after enabling; Space, then Tab through the "Show block content" button of the notice to the next option |
| | the Domain Router screen has no axe violations and works from the keyboard | axe on form and table; form filled and submitted from the keyboard; row action with Enter |
| | the isolated template › adds no axe violations to accessible demo content | Document title and `lang`; axe on the whole served page |
| `specs/host-routing.spec.js` | a subdomain and an external domain serve their landing pages at their own address | Real HTTP with another Host name (Chromium host resolver rule); canonical of the subdomain mapping |

Host routing covers the HTTP path inside the environment. Real DNS records,
TLS certificates and SNI, and a production web server are release checks.

---

## Troubleshooting

**`Docker engine does not answer`**: start Docker Desktop and run the command
again.

**`The wp-env E2E environment does not answer`**: the environment is not
running; `composer test:e2e` starts it.

**`Executable doesn't exist`** (Playwright): run `npx playwright install
chromium`.

**A failed test**: open `npm run test:e2e:report`, or the trace with
`npx playwright show-trace test-results/<test>/trace.zip`.
