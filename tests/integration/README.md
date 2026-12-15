# Integration Tests

Integration tests use `WP_UnitTestCase` and boot a real WordPress. They check
that the plugin works inside WordPress, not only as isolated PHP code.

They run **only in Docker**, in an isolated WordPress started by
[wp-env](https://www.npmjs.com/package/@wordpress/env). Unit tests run locally
instead: see [tests/unit/README.md](../unit/README.md).

---

## What they cover

- plugin bootstrap inside WordPress
- hooks and filters
- the Domain Router table and stored data
- conflicting active addresses, inactive replacements, canonical safety and write locking
- template loading and rendering of landing pages
- capabilities, options and post meta

---

## Requirements

- Docker Desktop (or the Docker engine on Linux), running
- Node.js 22.13 or later and npm
- Composer

Install the tools once, from the plugin root:

```bash
composer install
npm install
```

---

## Run the suite

From the plugin root:

```bash
composer test:integration
```

The command:

1. checks that Docker answers;
2. starts the test environment: it creates the containers and installs
   WordPress the first time, then reuses them;
3. creates the dedicated database `kklpm_wordpress_test`;
4. runs PHPUnit inside the container, on a single site.

Multisite is not part of the suite.

The first run downloads images and WordPress and takes a few minutes; later
runs take less than a minute.

Extra arguments go to PHPUnit:

```bash
composer test:integration -- --filter Canonical
```

On Windows, Composer passes the arguments through `cmd`, which reads `|` as a
pipe. For a filter with alternatives, call the runner directly:

```bash
node tests/bin/integration.mjs --filter '^(KKLPMDomainRouterModuleTest|KKLPMLandingPageModuleTest)'
```

The command exits with the status of PHPUnit, so a failure is never reported
as success. `composer test:all` runs the unit suite and then this suite; the
E2E suite runs only with `composer test:e2e`.

---

## The test environment

| Setting | Value |
|---|---|
| Configuration | `.wp-env.inttest.json` |
| WordPress | 7.1.5 (the minimum supported version), automatic core updates off |
| PHP | 8.3 |
| Site | http://localhost:8893 |
| Test database | `kklpm_wordpress_test` (MySQL server of the environment) |
| Test framework configuration | `tests/integration/wp-tests-config.php` |

The configuration holds only the defaults of wp-env, no secrets.

```bash
npm run env:tests:start     # start the environment without running tests
npm run env:tests:stop      # stop it (data kept)
npm run env:tests:destroy   # remove its containers, volumes and images
```

These commands act only on this plugin's environment. Never clean Docker
globally: other projects may have containers and volumes.

### Windows

wp-env names the environment after the path of the plugin. A checkout on a
Windows drive has two paths, `C:\...` from Windows and `/mnt/c/...` from WSL,
so running from both would create two environments on the same port.

On Windows, run the commands from **PowerShell or Git Bash**. The runner
refuses to start from WSL on a Windows drive. The `env:tests:*` commands are
not guarded, so do not run them from WSL either.

Linux and macOS have a single path and need nothing special. The same applies
to WSL when the checkout lives in its own file system (for example
`~/projects`).

---

## Safety

The WordPress test framework drops every table of the database it uses.
`tests/bootstrap-integration.php` therefore:

- loads the test configuration first, and refuses to run (exit code 1) unless
  `DB_NAME` is `kklpm_wordpress_test`;
- exits with code 1 when the WordPress test library is missing, so a suite
  that did not run never looks green.

---

## Troubleshooting

**`Docker engine does not answer`**: start Docker Desktop and run the command
again.

**`WordPress test library ... WP_TESTS_DIR is not set`**: PHPUnit was started
outside the container. Use `composer test:integration`.

**`This checkout is on a Windows drive`**: you are in WSL. Run the command from
PowerShell or Git Bash.

**Port 8893 already in use**: another environment, or a duplicate created from
the other side of WSL, holds the port. List the containers with
`docker ps --filter name=kk-landing-pages-manager`. Remove a duplicate with
`npm run env:tests:destroy`, run from the side (Windows or WSL) that created
it.

**No tests executed**: integration test files must end with `Test.php`.
