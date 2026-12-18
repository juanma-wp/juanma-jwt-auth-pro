# CLAUDE.md

Guidance for Claude Code (and human reviewers) working on this repository.

## What this is

JuanMa JWT Auth Pro: a WordPress plugin that adds JWT authentication to the REST API for SPAs and mobile apps. It issues short-lived HS256 access tokens and long-lived refresh tokens (stored in a custom table, sent as an HttpOnly cookie, rotated on use by default), with session listing and revocation.

## Stack and minimum versions

- PHP >= 8.2 (CI unit tests run 8.2 through 8.5). Do not use syntax newer than 8.2 in plugin code.
- WordPress >= 6.2 (`Requires at least: 6.2`); CI also tests 7.1.x and trunk.
- Shared logic comes from `wp-rest-auth/auth-toolkit`, prefixed with Strauss into `plugin/juanma-jwt-auth-pro/vendor-prefixed/` (namespace `JuanmaJwtAuthPro\Vendor\`). It is built by `composer install` in the plugin directory and is not committed.
- Local environment: `@wordpress/env` (`.wp-env.json`, PHP 8.2).

## Layout

- `plugin/juanma-jwt-auth-pro/` — the shipped plugin.
  - `juanma-jwt-auth-pro.php` — bootstrap, constants (`JMJAP_VERSION`, ...), activation (creates `{prefix}jwt_refresh_tokens`).
  - `includes/class-auth-jwt.php` — token issue/refresh/logout/verify, bearer auth.
  - `includes/class-jwt-sessions.php`, `class-jwt-session-policy.php`, `class-jwt-sessions-list-table.php` — sessions REST routes and admin UI.
  - `includes/class-jwt-cookie-config.php`, `helpers.php` — cookie attributes, secret/TTL resolution.
  - `includes/class-jwt-auth-pro-admin-settings.php`, `class-jwt-transport-health.php`, `class-openapi-spec.php`.
  - `includes/class-jwt-email-otp.php`, `class-jwt-email-otp-config.php`, `class-jwt-email-otp-store.php`, `class-jwt-email-otp-rate-limit.php` — email OTP sign-in.
  - `uninstall.php` — drops the tables and options.
- `tests/unit`, `tests/integration`, `tests/behat` — PHPUnit unit/integration suites and Behat features.
- `bin/` — build, packaging and release scripts. `DOCS/`, `developer-docs/` — documentation.
- `.semgrep/` — custom Semgrep security rules (`security.yml`) and their test file.

## Conventions

- WordPress Coding Standards via `phpcs.xml` (tabs, Yoda conditions, escaping/sanitizing).
- Text domain: `juanma-jwt-auth-pro`.
- Prefixes: constants `JMJAP_*`, classes `JuanMa_JWT_*` / `JMJAP_*`, namespace `JM_JWTAuthPro`, hooks `juanma_jwt_auth_pro_*`, user meta/nonces `jmjap_*`.
- REST namespace: `jwt/v1` (`/token`, `/otp/request`, `/otp/verify`, `/refresh`, `/logout`, `/verify`, `/sessions`, `/sessions/{id}`, passkey routes).
- PHPStan level 6 (`phpstan.neon`).
- Every behavior change needs a test; keep public routes, hooks, constants and options backwards compatible.

## Running checks locally

```sh
composer install && (cd plugin/juanma-jwt-auth-pro && composer install)
vendor/bin/phpcs -d memory_limit=512M                    # PHPCS
vendor/bin/phpstan analyse --memory-limit=1G             # PHPStan
composer test-local                                       # unit tests without Docker (phpunit-unit.xml)
npm ci && npm run env:start                               # wp-env (Docker)
npm run test:unit | test:integration | test:behat         # suites inside wp-env
npm run plugin:check                                      # Plugin Check
```

Semgrep (see `developer-docs/SEMGREP.md`):

```sh
docker run --rm -v "$PWD:/src" -w /src semgrep/semgrep:1.189.0 semgrep scan --config .semgrep/security.yml --metrics=off --disable-version-check --strict --exclude '**/vendor/**' --exclude '**/vendor-dev/**' plugin/ mu-plugins/
```

## Security-sensitive areas (review carefully)

- **Token verification** (`class-auth-jwt.php`): only `HS256` with `typ: JWT` and the plugin issuer is accepted; any change that loosens algorithm, issuer, `exp` or signature checks is critical. Comparisons of secrets/hashes must use `hash_equals`.
- **Signing secret** (`helpers.php`): `JMJAP_SECRET` from wp-config wins over the admin setting; the historical placeholder is treated as unset. Never log or return the secret.
- **Refresh tokens and sessions**: stored in `{prefix}jwt_refresh_tokens` (`token_hash` column) through the toolkit's refresh token manager; rotation, revocation, and the per-user token-generation cutoff (`jmjap_token_generation` user meta) must stay consistent. All SQL must use `$wpdb->prepare()`.
- **Public routes**: `/token`, `/otp/request`, `/otp/verify`, `/refresh`, `/logout`, `/verify` use `permission_callback => '__return_true'` by design, so their callbacks must do all validation. `/otp/request` must not reveal whether an address has an account. `/sessions` requires a logged-in user.
- **Email OTP** (`class-jwt-email-otp*.php`): store only `hash_hmac('sha256', ...)` of the code, compare with `hash_equals`, and consume with a conditional `UPDATE ... WHERE consumed_at IS NULL`. Rate limits use the same row-locked SQL shape as the passkey limiter. The 15-minute email budgets include the client address. Accounts with `manage_options` are excluded unless `juanma_jwt_auth_pro_email_otp_user_allowed` returns true. A mail failure still returns the generic 200. Do not log or return the plaintext code.
- **Cookies and CORS** (`class-jwt-cookie-config.php`, `helpers.php`): HttpOnly/Secure/SameSite defaults, trusted proxies (`juanma_jwt_auth_pro_trusted_proxies`, `juanma_jwt_auth_pro_trust_forwarded_https`).
- **Admin**: settings require `manage_options`; the sessions screen and revocation go through `JuanMa_JWT_Session_Policy` checks plus nonces (`check_admin_referer`). Escape all output.
- **Token leakage**: no tokens in URLs, logs (`error_log` is allowed only behind `WP_DEBUG`), or error messages.
