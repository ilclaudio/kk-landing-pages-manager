# Git hook regression checks

Run from the plugin root in WSL:

```sh
python3 -m unittest discover -s tests/hooks -v
```

Requirements: Python 3 (standard library only), Bash, Git and PHP CLI. No WordPress,
database or Composer dependencies are needed. These are tooling checks, separate
from the PHP unit suite; they are not added to pre-commit automatically.

The checks create temporary repositories and stage synthetic fixtures only there.
They never commit, change the project's index or configure hooks. The scanner is
tested with invented values, including assertions that diagnostics do not echo them.
Other cases cover partially staged files, PHP syntax, and AI attribution while
preserving human attribution. Translation catalogs are no longer bundled, so the
former catalog-specific ABSPATH guard is removed; staged PHP syntax checks remain.

The pre-commit hook runs the secret scan, staged PHP syntax and existing PHP unit
suite, stopping at the first failure. Prefix/length checks,
PHPCS and PHPStan automation remain deferred. The documented message convention
remains under 72 characters; this change adds no length gate.
