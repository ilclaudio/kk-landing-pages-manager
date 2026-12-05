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
  the environment. Every page of the suite has a slug starting with
  `kklpm-e2e-` or a title starting with `KKLPM E2E`. The cleanup deletes only
  those pages and the Domain Router mappings that point to them or contain
  `kklpm-e2e`. It runs after every test, failed ones included, and in the
  global setup, so data left by an interrupted run is removed first.
- **Selectors.** By role and label, as a user finds the controls.

---

## Catalog

| File | Test | Purpose |
|---|---|---|
| `specs/smoke.spec.js` | an administrator publishes a landing page that the frontend serves in place of the theme | Block editor: enable Landing Page with HTML, CSS and JavaScript, publish, find the settings again after a reload; frontend: isolated landing with the CSS applied and the script run, no theme markup |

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
