# Changelog

All notable changes to JWT Auth Pro WP REST API will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed
- The WordPress.org listing now shows the three screenshots that ship with the plugin.

## [1.6.0] - 2026-12-20

### Added
- Email one-time-code sign-in on `jwt/v1`. An existing user can request a numeric code at `POST /otp/request` and exchange it at `POST /otp/verify` for the same access token and refresh cookie as `POST /jwt/v1/token`. That login does not create a WordPress auth cookie, and the plugin does not create accounts. A code is 6 digits by default (or 8), lasts 10 minutes (clamped to 1–15 minutes), and is stored only as an HMAC. A code works once. Five wrong guesses invalidate it. `/otp/request` returns the same `200` when the address is unknown, the user is not allowed, or the mailer fails, so the endpoint does not reveal who has an account. Accounts that can `manage_options`, including administrators, are excluded unless `juanma_jwt_auth_pro_email_otp_user_allowed` returns true. Email sign-in is off until enabled in settings. `JMJAP_EMAIL_OTP` in `wp-config.php` wins over the checkbox. Refresh-token rows record `auth_method` `email_otp`, and rotation keeps it.
- Optional switch to disable password login on `POST /jwt/v1/token`. `JMJAP_DISABLE_PASSWORD_LOGIN` in `wp-config.php`, or the matching settings checkbox, makes that route return `403 password_login_disabled` without checking the password. Passkeys, email codes, refresh, and sessions keep working. `wp-login.php` is unchanged. The settings screen warns when password login is off and neither email codes nor passkeys are on.

### Changed
- The plugin site publishes a passkeys sign-in guide: enable passkeys, set the relying party ID and origins, register a passkey, sign in without a username, manage passkeys, and handle the errors.

### Fixed
- The release zip now lints on PHP 8.2. After Strauss, the prefixed `symfony/polyfill-uuid` `bootstrap85.php` constants are rewritten to `define()` so WordPress.org's PHP lint accepts the package. The zip build runs `php -l` on every PHP file.

## [1.5.0] - 2026-12-16

### Added
- Passkeys (WebAuthn / FIDO2) on `jwt/v1`. An authenticated user can register passkeys, then sign in at `POST /passkeys/login/verify` (including usernameless discoverable credentials) and receive the same access token and refresh cookie as `POST /jwt/v1/token`. That login does not create a WordPress auth cookie. Challenges are single-use, origin and RP ID are checked, signature counters use compare-and-set, and attempts are rate limited. Revoked passkeys are rejected. Refresh-token rows record `auth_method` and `passkey_id`, and rotation keeps them. Passkeys are off until enabled in settings. Users can list, rename, and revoke passkeys over REST or on their profile. Ceremonies use `web-auth/webauthn-lib` 5.3 (Strauss-prefixed as `JuanmaJwtAuthPro\Vendor`). Attestation is `none` only. The stored public key is the COSE key from that library. Passkeys have not been released, so there is no migration. The COSE key bytes stored by the unreleased 4.9 code are the same format.

### Changed
- **Breaking:** the plugin requires PHP 8.2. PHP 8.1 and older will not load it. WordPress 6.2 remains the minimum. `web-auth/webauthn-lib` 5.3 needs PHP 8.2 and does not require a newer WordPress. This picks up the fixes for the 4.9.3 security advisories, including the CBOR denial of service and the packed/TPM attestation forgery.

## [1.4.2] - 2026-12-12

### Changed
- The readme and the plugin header now link the plugin site, its documentation, guides and examples. The plugin homepage is `https://jwt-auth-pro.juanma.codes/` and the readme no longer carries a donate link. No change to plugin behavior.

## [1.4.1] - 2026-12-11

### Fixed
- The OpenAPI endpoint now uses the site's REST API URL in Swagger and reports the current plugin version. The README links to a Playground preview that installs the published plugin from WordPress.org.
- The OpenAPI document describes WordPress REST errors as `{ code, message, data: { status } }`, notes that `POST /token` accepts an email and rejects application passwords, and documents `DELETE /jwt/v1/sessions`. The served `info.version` is still replaced with `JMJAP_VERSION` when the spec is requested.
- Cookie docs no longer say that `SameSite=None` is always rewritten to `Lax` on HTTP. That rewrite happens only when `Secure` is false. If `Secure` is forced on, `None; Secure` is sent as is.
- The raw OpenAPI files now report version 1.4.1, and the cookie guide clarifies that HTTPS can turn `Secure` on rather than downgrade `None` to `Lax`.

## [1.4.0] - 2026-12-10

### Changed
- Revoking every session of a user also invalidates the access tokens issued to that user before then. This covers the Sessions screen, the user profile, `DELETE /jwt/v1/sessions`, and a password change. Those tokens get 401 `token_revoked` instead of working until they expire. The user's next login works normally. Revoking a single session and `POST /jwt/v1/logout` are unchanged: the access token stays valid until it expires.
- Access tokens carry a `tgen` claim, a random value stored in user meta (`jmjap_token_generation`) that changes on each full revocation. The value is set the first time a user's sessions are revoked or their password is set, which includes creating the user. Tokens issued before updating have no claim and stay valid until that user's first revocation, so updating does not log anyone out. The check reads user meta that WordPress already loads with the user, so it adds no database query.
- Return false from `juanma_jwt_auth_pro_revoke_access_tokens` (arguments: `$revoke`, `$user_id`) to keep the previous behavior.

## [1.3.1] - 2026-12-09

### Changed
- `POST /jwt/v1/token` accepts only the account password, sent as the username or the email. A WordPress application password is rejected with 403 `invalid_credentials`, including when the request is a real REST request and core would otherwise accept that password. Application passwords are unchanged for the rest of WordPress, including HTTP Basic Auth on other REST routes. A site that currently sends an application password to `/jwt/v1/token` must use the account password for that call.

## [1.3.0] - 2026-12-08

### Added
- **Refresh session management** (Settings → JuanMa JWT Auth Pro → Sessions): administrators (`manage_options`) can list active refresh-token sessions (user, created, expiry, IP address, user agent) and revoke one session, every session for a user, or a bulk selection. Last use is not stored. A user can revoke their own sessions on their profile. An account with `edit_users` can revoke another user's sessions from the user-edit screen.
- **Session REST routes**: `GET` and `DELETE /jwt/v1/sessions`, and `DELETE /jwt/v1/sessions/<id>`, follow the same rules. Listing every session requires `manage_options`. Revoking another user's session requires `edit_users`.
- **Bearer passthrough**: a Bearer token is authenticated only when it is this plugin's JWT (three segments, `alg` HS256, `typ` JWT or omitted, issuer `wp-rest-auth-jwt`). Any other Bearer value is left for the next authentication plugin.
- **HTTPS warning**: a Site Health test and an admin notice when production or staging is served without HTTPS. An https home URL counts as HTTPS. `X-Forwarded-Proto` and `X-Forwarded-Ssl` count only when `juanma_jwt_auth_pro_trust_forwarded_https` is true or `REMOTE_ADDR` is in `juanma_jwt_auth_pro_trusted_proxies`. A forwarded `http` value does not downgrade `is_ssl()`.
- **Authentication diagrams** redrawn from the current routes: login, refresh and rotation, rejected reuse, admin revoke, logout, and Bearer passthrough (Mermaid, D2, isometric art, and a lifecycle animation).
- **RFC notes** for RFC 9700 and RFC 7009 rewritten to match the code, including the recommendations this plugin does not follow.

### Changed
- Revoking a refresh session makes the next `POST /jwt/v1/refresh` return 401. An access token that was already issued stays valid until it expires (one hour by default).
- Changing a password revokes that user's refresh sessions. Return false from `juanma_jwt_auth_pro_revoke_sessions_on_password_change` to keep them.
- Production dependency `wp-rest-auth/auth-toolkit` is `^1.3.0`, locked at tag `v1.3.0` (`7f895ef`). Strauss prefixes that release as `JuanmaJwtAuthPro\Vendor`, so this plugin can run beside another plugin that bundles the same toolkit.
- SameSite, Secure, and environment detection come from toolkit 1.3.0. This plugin no longer replaces those decisions or the toolkit's registrable-domain list. Development HTTP uses `SameSite=Lax` without `Secure`. `SameSite=None; Secure` is used only for cross-site HTTPS. Unset `WP_ENVIRONMENT_TYPE` no longer hides localhost detection.
- CORS follows toolkit 1.3.0. The `Cors` class removes WordPress core's `rest_send_cors_headers`, which reflected any `Origin` with credentials. `Access-Control-Allow-Origin` and credentials are sent only for origins in CORS Allowed Origins (`jwt_auth_pro_general_settings[cors_allowed_origins]`). An empty list denies cross-origin requests. A bare `*` is ignored. A `*` inside a host matches exactly one DNS label. The scheme and port must match exactly. A front end that calls the API from another origin must be added to that list after updating to 1.3.0, or the browser blocks the request.
- Production cookie `Path` is `/wp-json/` with pretty permalinks. Plain permalinks use the home path (`/`, or the subdirectory), because `/wp-json/` is not sent to `/?rest_route=`.
- Tested up to WordPress 7.2 in `readme.txt`. Plugin Check rejects that field in the plugin header when the readme already declares it.

### Fixed
- Saved access and refresh lifetimes in Settings are honored. `JMJAP_ACCESS_TTL` and `JMJAP_REFRESH_TTL` in `wp-config.php` still take priority. The plugin no longer defines those constants on load.
- Admin secret generation uses `crypto.getRandomValues`. The placeholder secret is rejected, and a settings save merges onto the stored option so a short secret cannot wipe it.
- `POST /jwt/v1/refresh` includes a developer hint when the refresh cookie was not sent because of `Secure` on plain HTTP, a cross-site HTTP setup, or a cookie `Path` that does not cover `?rest_route=`.
- README and readme.txt use the settings menu **Settings → JuanMa JWT Auth Pro** and the `JMJAP_SECRET`, `JMJAP_ACCESS_TTL`, and `JMJAP_REFRESH_TTL` constants. There is no `JWT_AUTH_DEBUG` constant; `WP_DEBUG` logs cookie decisions.

## [1.2.1] - 2025-12-09

### Security
- **Database Security Enhancements**:
  - Replaced `esc_sql()` with proper table name validation for database identifiers
  - Enhanced database query security with prepared statements throughout the codebase
  - Added proper validation for table names to prevent SQL injection vulnerabilities
  - Refactored database queries for refresh tokens with improved security measures

### Fixed
- **Plugin Review Fixes** (merged from branch `fix/plugin-review-nov-9`):
  - Fixed table name validation in `deactivate()` method to remove unnecessary whitespace
  - Corrected inline script and style enqueuing to use WordPress best practices
  - Moved inline JavaScript and CSS to external files (`assets/admin.js` and `assets/admin.css`)
  - Fixed nonce verification and security checks in admin settings

### Changed
- **Code Quality Improvements**:
  - Replaced hardcoded version strings with `JMJAP_VERSION` constant for consistency
  - Refactored plugin class names from generic naming to JuanMa JWT Auth Pro branding
  - Updated all constant references throughout the codebase (e.g., `JWT_AUTH_PRO_*` to `JMJAP_*`)
  - Updated `.wp-env.json` configuration with new constant names
  - Updated PHPStan configuration to include new constants
  - Improved test suite with updated constant references

### Improved
- **Admin Interface**:
  - Extracted inline styles and scripts to dedicated asset files for better maintainability
  - Enhanced admin settings page with proper WordPress script/style enqueueing
  - Improved tab navigation with proper nonce verification

### Developer Experience
- Removed unnecessary files from `.distignore`
- Updated bootstrap files for unit and integration tests with new constants
- Improved helper functions with updated constant references

## [1.2.0] - 2025-11-06

### Changed
- **Plugin Rebranding**: Complete transition from "JWT Auth Pro WP REST API" to "JuanMa JWT Auth Pro"
  - Updated author information and package references across the codebase
  - Refactored plugin name and namespace for improved clarity and consistency
  - Updated all internal class names and constants to match new branding

### Improved
- **Architecture Refactoring**:
  - Enhanced autoloading configuration for improved performance
  - Refactored JWT secret handling and admin settings initialization
  - Improved dependency management with local development configuration
  - Updated namespace usage in JWT Admin Settings class
  - Refactored option handling for better consistency

### Added
- **Developer Experience**:
  - Added `.wp-env.override.json` to gitignore for improved environment management
  - Enhanced toolkit management in composer.json with clean-up script
  - Improved debugging capabilities and consistency checks

## [1.1.0] - 2025-10-03

### Fixed
- **Code Quality Improvements**: Complete PHPCS linting compliance
  - Fixed all inline comment formatting across codebase (added proper punctuation)
  - Standardized comment style for better maintainability
  - Removed obsolete test files (`test-cookie-settings.php`, `test-cookie-save.php`)
- **Admin Settings Enhancements**:
  - Fixed inline script/style enqueuing to follow WordPress standards
  - Converted inline scripts to use `wp_enqueue_script()`, `wp_enqueue_style()`, and `wp_add_inline_script()`
  - Fixed nonce verification handling for tab navigation
  - Replaced short ternary operators with explicit ternary expressions for better compatibility
- **Cookie Configuration**:
  - Enhanced environment detection to work with PHP 7.4 (replaced `str_ends_with()` and `str_contains()` with compatible alternatives)
  - Improved cookie path detection for proper cleanup across environments
  - Fixed `strpos()` usage for better PHP compatibility

### Changed
- **Documentation**: Updated inline code documentation for clarity
- **Code Standards**: All code now passes PHPCS WordPress-Extra ruleset
- **Compatibility**: Improved PHP 7.4 compatibility throughout the codebase

## [1.0.0] - 2025-09-30

### Added
- **OpenAPI Specification**: Complete API documentation with Swagger UI integration
  - Interactive API documentation tab in admin settings
  - OpenAPI 3.0 spec endpoint at `/wp-json/jwt/v1/openapi`
  - Full documentation of all authentication endpoints
- **Environment-Aware Cookie Configuration**: Automatic security settings based on environment
  - `JWT_Cookie_Config` class for intelligent cookie management
  - Auto-detection of development, staging, and production environments
  - Configurable SameSite, Secure, Path, and Domain attributes
  - Admin UI for cookie configuration with real-time preview
  - Support for cross-domain and same-domain scenarios
- **Comprehensive Documentation**:
  - Cookie configuration guide with troubleshooting scenarios
  - RFC 7009 (Token Revocation) compliance documentation
  - RFC 9700 (OAuth 2.0 Security Best Practices) compliance documentation
- **Enhanced Security Features**:
  - HTTPOnly cookies for refresh tokens (XSS protection)
  - Automatic token rotation on refresh
  - IP address and user agent tracking
  - Configurable token expiration times
- **CI/CD Improvements**:
  - PHPStan static analysis workflow with memory optimization
  - Unit and integration test workflows
  - PHPCS linting workflow
  - Comprehensive test coverage badges

### Changed
- **Major Refactoring**: Renamed from "WP REST Auth JWT" to "JWT Auth Pro"
  - Updated all configuration constants (e.g., `JWT_AUTH_PRO_SECRET`, `JWT_AUTH_PRO_ACCESS_TTL`)
  - Improved naming consistency across codebase
  - Enhanced plugin description to highlight refresh token security
- **Dependency Integration**:
  - Integrated `wp-rest-auth/auth-toolkit` package for enhanced JWT handling
  - Refactored JWT encoding/decoding to use toolkit's `Encoder` class
  - Improved CORS handling with toolkit's `Cors` class
- **Code Quality**:
  - Fixed all PHPCS linting errors across codebase
  - Standardized inline comment formatting
  - Removed obsolete test files
  - Enhanced inline documentation for better maintainability
- **Admin Interface**:
  - Reorganized settings tabs (JWT Settings, General Settings, Cookie Settings, API Docs, Help)
  - Improved UI with real-time configuration preview
  - Added environment detection display
  - Enhanced help documentation with usage examples

### Fixed
- CORS origin validation in cross-domain requests
- Cookie path detection for proper cleanup
- Memory optimization in PHPStan analysis
- Inline script/style enqueuing to follow WordPress standards

### Security
- Implemented secure HTTPOnly cookie storage for refresh tokens
- Short-lived access tokens (default: 1 hour)
- Long-lived refresh tokens (default: 30 days) with rotation
- Protection against XSS attacks via HTTPOnly cookies
- Protection against MITM attacks via Secure flag
- CSRF protection via SameSite cookie attribute
- Token revocation capabilities

### Documentation
- Added comprehensive README.md with features and installation guide
- Created detailed cookie configuration guide with troubleshooting
- Added RFC compliance documentation
- Included visual authentication flow diagram
- Enhanced inline code documentation

### Developer Experience
- Added build script for WordPress.org deployment (`build-plugin.sh`)
- Improved PHPUnit test coverage
- Enhanced CI workflows for better code quality
- Added .gitignore entries for build artifacts

## Planned

### Planned Features
- OAuth2 authorization flow support
- Scoped permissions system
- Third-party app authorization
- API proxy for enhanced security
- Multi-site support
- REST API rate limiting

---

## Version History

### Pre-1.0.0 Development
- Initial JWT authentication implementation
- Database schema for refresh tokens
- Basic REST API endpoints
- WordPress plugin architecture setup
- Unit and integration testing framework

---

## Upgrade Notes

### Upgrading to 1.0.0

**Breaking Changes:**
- Configuration constants renamed:
  - `JWT_SECRET` → `JWT_AUTH_PRO_SECRET`
  - `JWT_ACCESS_TTL` → `JWT_AUTH_PRO_ACCESS_TTL`
  - `JWT_REFRESH_TTL` → `JWT_AUTH_PRO_REFRESH_TTL`

**Migration Steps:**
1. Update `wp-config.php` with new constant names
2. Clear cookie configuration cache (handled automatically)
3. Review cookie settings in admin panel
4. Test authentication flow in your environment

**New Features:**
- Configure cookie settings via admin panel
- View API documentation via Swagger UI
- Environment-aware security settings

---

## Links
- [GitHub Repository](https://github.com/juanma-wp/jwt-auth-pro-wp-rest-api)
- [Author Website](https://juanma.codes)
- [WordPress Plugin Directory](https://wordpress.org/plugins/jwt-auth-pro-wp-rest-api/) _(pending)_

---

## Support

For issues, questions, or contributions:
- Open an issue on [GitHub](https://github.com/juanma-wp/jwt-auth-pro-wp-rest-api/issues)
- Review documentation in the `/DOCS` directory
- Check the Help tab in plugin settings

[Unreleased]: https://github.com/juanma-wp/juanma-jwt-auth-pro/compare/1.4.1...HEAD
[1.4.1]: https://github.com/juanma-wp/juanma-jwt-auth-pro/compare/1.4.0...1.4.1
[1.4.0]: https://github.com/juanma-wp/juanma-jwt-auth-pro/compare/1.3.1...1.4.0
[1.3.1]: https://github.com/juanma-wp/juanma-jwt-auth-pro/compare/1.3.0...1.3.1
[1.3.0]: https://github.com/juanma-wp/juanma-jwt-auth-pro/compare/1.2.1...1.3.0
