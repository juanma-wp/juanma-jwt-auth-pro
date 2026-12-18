# JuanMa JWT Auth Pro

<!-- version-badges: requires=6.2 tested=7.2 php=8.2 -->
[![WordPress](https://img.shields.io/endpoint?url=https%3A%2F%2Fraw.githubusercontent.com%2Fjuanma-wp%2Fjuanma-jwt-auth-pro%2Fbadges%2Fwordpress-minimum.json)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/integration-tests.yml)
[![tested up to](https://img.shields.io/endpoint?url=https%3A%2F%2Fraw.githubusercontent.com%2Fjuanma-wp%2Fjuanma-jwt-auth-pro%2Fbadges%2Fwordpress-tested.json)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/integration-tests.yml)
[![PHP](https://img.shields.io/endpoint?url=https%3A%2F%2Fraw.githubusercontent.com%2Fjuanma-wp%2Fjuanma-jwt-auth-pro%2Fbadges%2Fphp.json)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/unit-tests.yml)
[![WordPress trunk](https://img.shields.io/endpoint?url=https%3A%2F%2Fraw.githubusercontent.com%2Fjuanma-wp%2Fjuanma-jwt-auth-pro%2Fbadges%2Fwordpress-trunk.json)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/integration-tests.yml)

[![Unit Tests](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/unit-tests.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/unit-tests.yml)
[![Integration Tests](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/integration-tests.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/integration-tests.yml)
[![Behat Tests](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/behat-tests.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/behat-tests.yml)
[![PHPCS](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/phpcs.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/phpcs.yml)
[![PHPStan](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/phpstan.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/phpstan.yml)
[![Plugin Check](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/plugin-check.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/plugin-check.yml)
[![GitHub release](https://img.shields.io/github/v/release/juanma-wp/juanma-jwt-auth-pro)](https://github.com/juanma-wp/juanma-jwt-auth-pro/releases/latest)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue)](https://www.gnu.org/licenses/gpl-2.0.html)
[![Website](https://img.shields.io/badge/Website-blue)](https://jwt-auth-pro.juanma.codes/)
[![WordPress.org](https://img.shields.io/badge/-WordPress.org-blue?logo=wordpress&logoColor=white)](https://wordpress.org/plugins/juanma-jwt-auth-pro/)
[![Docs](https://img.shields.io/badge/Docs-blue)](https://jwt-auth-pro.juanma.codes/docs/)

[![Try it in Playground](https://img.shields.io/badge/Try%20it%20in%20Playground-3858e9?logo=wordpress&logoColor=white)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/juanma-wp/juanma-jwt-auth-pro/main/.wordpress-org/blueprints/blueprint.json)

Modern JWT authentication with short-lived access tokens and HTTP-only refresh tokens (with rotation) for the WordPress REST API. Built for SPAs, mobile apps and headless WordPress.

![Login, refresh rotation, rejected reuse, admin revoke, and logout](developer-docs/diagrams/animation/lifecycle.gif)

The browser calls `jwt/v1` over HTTPS. On the WordPress server, the plugin uses the Strauss-prefixed toolkit and `JMJAP_SECRET` from `wp-config.php`. Refresh-token hashes live in the WordPress database. A Bearer token this plugin did not issue is left unchanged for other auth handlers. [Diagrams and the token-lifecycle animation](developer-docs/diagrams.md).

> Available on WordPress.org: https://wordpress.org/plugins/juanma-jwt-auth-pro/

## Features

- Short-lived JWT access tokens (HS256, 1 h default) + refresh tokens in HTTP-only cookies
- Passkeys (WebAuthn / FIDO2): register one or more passkeys while authenticated, then sign in with a passkey instead of a password and receive the same access token and refresh cookie. Off until enabled under **Settings → JuanMa JWT Auth Pro**. See [Passkeys](developer-docs/passkeys.md).
- Email one-time codes: an existing user can request a numeric code and exchange it for the same access token and refresh cookie, without a password and without creating an account. Off until enabled. See [Email OTP](developer-docs/email-otp.md). Password login on `POST /jwt/v1/token` can be turned off separately; passkeys, email codes, refresh, and sessions keep working, and `wp-login.php` is unchanged.
- Refresh token rotation and revocation. **Settings → JuanMa JWT Auth Pro → Sessions** lists active refresh sessions (user, created, expiry, IP, user agent) and can revoke one, all for a user, or a bulk selection. Last use is not stored. Revoking makes `/jwt/v1/refresh` return 401; an already issued access token stays valid until it expires. Revoking all of a user's sessions also invalidates that user's access tokens at once (`juanma_jwt_auth_pro_revoke_access_tokens` turns this off). A password change revokes all of that user's sessions unless `juanma_jwt_auth_pro_revoke_sessions_on_password_change` returns false.
- Configurable CORS allow-list for cross-origin frontends
- Settings page in **Settings → JuanMa JWT Auth Pro**, or via `wp-config.php` constants

## Quick start

1. Install from WordPress.org (or copy `plugin/juanma-jwt-auth-pro/` into `wp-content/plugins/`) and activate.
2. Set a secret (32+ characters) in `wp-config.php`:

   ```php
   define( 'JMJAP_SECRET', 'replace-with-a-long-random-secret' );
   ```

   or generate one in **Settings → JuanMa JWT Auth Pro**.
3. Log in and call the API:

   ```js
   const res = await fetch('/wp-json/jwt/v1/token', {
     method: 'POST',
     headers: { 'Content-Type': 'application/json' },
     credentials: 'include', // store the refresh-token cookie
     body: JSON.stringify({ username, password }),
   });
   const { data } = await res.json();
   const { access_token } = data;

   await fetch('/wp-json/wp/v2/posts', {
     headers: { Authorization: `Bearer ${access_token}` },
   });
   ```

## Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| `POST` | `/wp-json/jwt/v1/token` | Log in with the account password: returns an access token and sets the refresh-token cookie. Optional setting disables this route |
| `POST` | `/wp-json/jwt/v1/otp/request` | Ask for an email sign-in code. The same `200` is returned when the address is unknown |
| `POST` | `/wp-json/jwt/v1/otp/verify` | Finish an email-code login. Same token response and refresh cookie as `/token` |
| `POST` | `/wp-json/jwt/v1/refresh` | Exchange the refresh-token cookie for a new access token (rotates the refresh token) |
| `GET`  | `/wp-json/jwt/v1/verify` | Validate the bearer token and return the current user |
| `POST` | `/wp-json/jwt/v1/logout` | Revoke the refresh token and clear the cookie |
| `POST` | `/wp-json/jwt/v1/passkeys/register/options` | Start passkey registration for the authenticated user |
| `POST` | `/wp-json/jwt/v1/passkeys/register/verify` | Store a passkey for the authenticated user |
| `POST` | `/wp-json/jwt/v1/passkeys/login/options` | Start a passkey login. Omit `username` for usernameless login |
| `POST` | `/wp-json/jwt/v1/passkeys/login/verify` | Finish a passkey login. Same token response and refresh cookie as `/token` |
| `GET` | `/wp-json/jwt/v1/passkeys` | List the current user's passkeys |
| `PATCH` | `/wp-json/jwt/v1/passkeys/<id>` | Rename a passkey. `POST` is an alias |
| `DELETE` | `/wp-json/jwt/v1/passkeys/<id>` | Revoke a passkey |
| `GET` | `/wp-json/jwt/v1/sessions` | List the current user's active refresh sessions. Administrators (`manage_options`) can list every session, or one user with `?user=` |
| `DELETE` | `/wp-json/jwt/v1/sessions/<id>` | Revoke one session. Owners and users with `edit_users` may do this |
| `DELETE` | `/wp-json/jwt/v1/sessions` | Revoke the current user's sessions, or `?user=` when allowed |

The full OpenAPI spec is served at `/wp-json/jwt/v1/openapi` ([`openapi.yml`](openapi.yml)).

## Configuration

```php
// wp-config.php (takes priority over the admin settings)
define( 'JMJAP_SECRET', 'replace-with-a-long-random-secret' );
define( 'JMJAP_ACCESS_TTL', 3600 );      // access token, seconds
define( 'JMJAP_REFRESH_TTL', 2592000 );  // refresh token, seconds (30 days)
define( 'JMJAP_EMAIL_OTP', false );      // email one-time-code sign-in
define( 'JMJAP_DISABLE_PASSWORD_LOGIN', false ); // POST /jwt/v1/token only
```

The refresh cookie is `wp_jwt_refresh_token` (HttpOnly). Development HTTP uses `SameSite=Lax` without `Secure`: another port on the same host is same-site, so a localhost SPA works. `SameSite=None` is sent only together with `Secure`, and only for a cross-site HTTPS request. Production uses `SameSite=Strict`, `Secure`, and `Path=/wp-json/` when pretty permalinks are enabled. Plain permalinks (`?rest_route=`) use `Path=/`, because `/wp-json/` would not match that URL. See [Cookie configuration](developer-docs/cookie-configuration.md).

## Documentation

- [Authentication diagrams](developer-docs/diagrams.md) — login, refresh, Bearer passthrough, revocation
- [Passkeys (WebAuthn)](developer-docs/passkeys.md) — registration, usernameless login, and a minimal `navigator.credentials` client
- [Email one-time codes](developer-docs/email-otp.md) — passwordless sign-in for existing users, and disabling password login on `/token`
- [Development guide (wp-env, tests, linting)](developer-docs/DEVELOPMENT.md)
- [Cookie configuration](developer-docs/cookie-configuration.md) · [CORS and cookies](developer-docs/cors-and-cookies.md)
- [Troubleshooting](developer-docs/TROUBLESHOOTING.md)
- [JavaScript client example](developer-docs/advanced-usage.md)
- [Dependency management (shared `wp-rest-auth-toolkit`)](developer-docs/DEPENDENCY_MANAGEMENT.md)
- [RFC 9700 compliance](developer-docs/RFC-9700-COMPLIANCE.md) · [RFC 7009 compliance](developer-docs/RFC-7009-COMPLIANCE.md)
- [Changelog](CHANGELOG.md)

## Requirements

- WordPress 6.2+ (tested up to 7.2)
- PHP 8.2+
- HTTPS in production and staging. Secure refresh cookies are dropped on plain HTTP. Localhost HTTP works for a same-site frontend, including another port on that host.

## Related

Need OAuth2 authorization flows, scopes or an API proxy? See the companion plugin [OAuth2 Auth Pro](https://github.com/juanma-wp/oauth2-auth-pro-wp-rest-api).

## Contributing

Issues and pull requests are welcome. See [developer-docs/DEVELOPMENT.md](developer-docs/DEVELOPMENT.md) to set up the environment and run the tests.

## License

GPL-2.0-or-later
