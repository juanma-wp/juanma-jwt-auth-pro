# Tests

Unit tests live in `tests/unit/` and do not need a database. Integration tests in `tests/integration/` run inside WordPress.

## Requirements

- PHP 8.2+ and Composer
- Node.js 16+ and npm 8+
- Docker, for wp-env

## Commands

```bash
npm install
composer install
```

With wp-env (WordPress 7.1, PHP 8.2, site on port 8891, tests on port 8892):

```bash
composer run env:start   # or: npm run env:start

composer test             # unit + integration + Behat
composer test-unit
composer test-integration

composer run env:stop
```

Without Docker, the unit suite only:

```bash
composer test-local
```

`test-local` is `vendor/bin/phpunit -c phpunit-unit.xml`. It loads `tests/bootstrap-unit.php`, which finds the plugin whether you are at the repo root or inside the wp-env plugin directory.

Integration tests use `phpunit.xml` and `tests/bootstrap-integration.php`. Inside wp-env the WordPress test library is `/wordpress-phpunit/wp-tests`. On the host, set `WP_TESTS_DIR` to a wp-phpunit checkout that contains `wp-tests-config.php`.

## Layout

```
tests/
├── bootstrap-paths.php        # repo-root and wp-env path resolution
├── bootstrap-unit.php         # unit tests, no WordPress
├── bootstrap-integration.php  # WordPress test suite
├── wp-stubs.php               # functions used by the unit suite
├── helpers/TestCase.php
├── unit/
└── integration/
```

## CI

`.github/workflows/unit-tests.yml` runs `composer test-local` across PHP 8.2–8.5. `.github/workflows/integration-tests.yml` starts wp-env and runs `npm test`.
