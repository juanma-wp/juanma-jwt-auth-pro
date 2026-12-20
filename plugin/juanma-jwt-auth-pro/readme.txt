=== JuanMa JWT Auth Pro ===
Contributors: juanmaguitar
Tags: jwt, authentication, rest-api, security, tokens
Requires at least: 6.2
Tested up to: 7.2
Stable tag: 1.6.0
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

JWT authentication for the WordPress REST API, with short-lived access tokens and refresh tokens in HTTP-only cookies. For headless sites and apps.

== Description ==

**[Documentation](https://jwt-auth-pro.juanma.codes/docs/) · [Guides](https://jwt-auth-pro.juanma.codes/blog/) · [Examples](https://juanma-wp.github.io/juanma-jwt-auth-pro-examples/) · [Try it locally](https://jwt-auth-pro.juanma.codes/docs/try/)**

**JuanMa JWT Auth Pro** lets a front end or app that runs outside WordPress (a headless or decoupled site, a single-page app or a mobile app) log users in with their WordPress username and password, and then call the WordPress REST API as that user.

It keeps that login both secure and convenient: the token your app sends with each request expires quickly, while a second token, kept out of reach of JavaScript, lets the user stay logged in without typing the password again.

= How it works =

* Your app sends the user's username and password to the login endpoint.
* The plugin returns a short-lived **access token** (a JWT, 1 hour by default). Your app sends it with each REST API request in the `Authorization: Bearer <access_token>` header.
* At the same time, the plugin stores a longer-lived **refresh token** (30 days by default) in an **HTTP-only cookie**, which JavaScript cannot read.
* When the access token expires, your app calls the refresh endpoint. The browser sends the cookie, and the plugin returns a new access token. The refresh token is replaced with a new one each time (**rotation**).
* On logout, the refresh token is revoked and the cookie is deleted, so that session can no longer be refreshed.

= Quick start =

1. Install and activate the plugin.
2. Set a secret key used to sign the tokens, either in `wp-config.php`:

    `define( 'JMJAP_SECRET', 'replace-with-a-long-random-secret' );`

    or in **Settings → JuanMa JWT Auth Pro**, where you can generate one.
3. Call the endpoints from your app. Use `credentials: 'include'` in `fetch` so the browser stores and sends the refresh-token cookie.

* `POST /wp-json/jwt/v1/token`: log in with `username` and `password`. Returns an access token and sets the refresh-token cookie.
* `POST /wp-json/jwt/v1/refresh`: get a new access token using the refresh-token cookie.
* `GET /wp-json/jwt/v1/verify`: check the access token and get the current user's info.
* `POST /wp-json/jwt/v1/logout`: revoke the refresh token and delete the cookie.

The plugin's settings page also has an **API Documentation** tab with the full API reference.

The same steps, with the requests written out for `curl` and `fetch`, are in the [Quick start](https://jwt-auth-pro.juanma.codes/docs/quick-start/) on the plugin site.

= Key features =

* Short-lived access tokens and refresh tokens in HTTP-only cookies
* Automatic refresh token rotation
* Configurable token lifetimes, in the settings page or with the `JMJAP_ACCESS_TTL` and `JMJAP_REFRESH_TTL` constants in `wp-config.php`
* CORS settings with a list of allowed origins, for front ends on another domain
* Sessions stored in the database, with the IP address and user agent of each login
* Passkeys (WebAuthn / FIDO2). An authenticated user can register passkeys and later sign in without a password. The successful login returns the same access token and refresh cookie as a password login. Passkeys stay off until you enable them under **Settings → JuanMa JWT Auth Pro**. A JavaScript example is in the plugin repository at `developer-docs/passkeys.md`.
* Email one-time codes. An existing user can request a numeric code and sign in without a password. The plugin does not create accounts. The successful login returns the same access token and refresh cookie. Email sign-in stays off until you enable it under **Settings → JuanMa JWT Auth Pro**. Password login on `POST /wp-json/jwt/v1/token` can be turned off separately; passkeys, email codes, refresh, and sessions keep working, and the WordPress login screen is unchanged.

= Passkeys =

Passkeys are optional. Turn them on in **Settings → JuanMa JWT Auth Pro**. The relying party ID defaults to the hostname of the site home URL, and the allowed origins default to the home and site URL origins. HTTPS is required, except for `http://localhost`.

* `POST /wp-json/jwt/v1/passkeys/register/options` and `POST /wp-json/jwt/v1/passkeys/register/verify` register a passkey for a user who is already authenticated (Bearer token, or a WordPress cookie plus the REST nonce).
* `POST /wp-json/jwt/v1/passkeys/login/options` and `POST /wp-json/jwt/v1/passkeys/login/verify` sign the user in. Leave out `username` for a usernameless passkey. On success the response matches `POST /jwt/v1/token`.
* `GET /wp-json/jwt/v1/passkeys`, `PATCH /wp-json/jwt/v1/passkeys/<id>`, and `DELETE /wp-json/jwt/v1/passkeys/<id>` list, rename, and revoke the current user's passkeys. The same actions are on the user profile screen.

`define( 'JMJAP_PASSKEYS', true );` in `wp-config.php` overrides the checkbox. `JMJAP_PASSKEY_RP_ID` and `JMJAP_PASSKEY_ORIGINS` override the relying party ID and the origin list.

= Documentation, guides and examples =

Everything below lives on the plugin site, [jwt-auth-pro.juanma.codes](https://jwt-auth-pro.juanma.codes/), except the example front ends and the source code.

* [Documentation](https://jwt-auth-pro.juanma.codes/docs/): every endpoint, error code, cookie rule, CORS setting, constant and filter.
* [Quick start](https://jwt-auth-pro.juanma.codes/docs/quick-start/): install, set the secret, and make the first calls with `curl` or `fetch`.
* [Try it in WordPress Studio](https://jwt-auth-pro.juanma.codes/docs/try/): a ready-made local site with a demo account, to see the real API response and inspect the refresh cookie in your browser.
* [Use with an AI agent](https://jwt-auth-pro.juanma.codes/docs/agents/): a prompt that sets that demo up and checks the whole token lifecycle from a terminal.
* [Guides](https://jwt-auth-pro.juanma.codes/blog/): step-by-step setups, front ends on another origin, and the security practices behind the plugin.
* [Examples](https://juanma-wp.github.io/juanma-jwt-auth-pro-examples/): two working apps you can open and then point at your own site — Fieldnote, a course members area, and Harbor, an account screen that lists and revokes connected sessions. [Source](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples).
* [Source code](https://github.com/juanma-wp/juanma-jwt-auth-pro) and [changelog](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/CHANGELOG.md).

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Go to Settings → JuanMa JWT Auth Pro to configure the plugin

= Configuration =

**Via wp-config.php (Recommended for production):**
```php
define('JMJAP_SECRET', 'your-super-secret-key-here');
define('JMJAP_ACCESS_TTL', 3600);      // 1 hour
define('JMJAP_REFRESH_TTL', 2592000);  // 30 days
```

**Via WordPress Admin:**
Go to Settings → JuanMa JWT Auth Pro to configure:
* JWT Secret Key
* Token expiration times
* CORS allowed origins
* Debug logging

== Frequently Asked Questions ==

= How is this different from other JWT plugins? =

JWT Auth Pro implements modern security best practices with short-lived access tokens and secure refresh tokens, unlike basic JWT plugins that use long-lived tokens vulnerable to XSS attacks.

= Is HTTPS required? =

HTTPS is required in production and staging. Those environments mark the refresh cookie `Secure`, and browsers drop that cookie on plain HTTP, so login can succeed and refresh then returns `missing_refresh_token`. An https home URL counts as HTTPS. `X-Forwarded-Proto` and `X-Forwarded-Ssl` are ignored unless `juanma_jwt_auth_pro_trust_forwarded_https` returns true or `REMOTE_ADDR` is listed in `juanma_jwt_auth_pro_trusted_proxies`.

Localhost HTTP is supported for development with `SameSite=Lax` (another port on the same host is same-site). `SameSite=None` is only sent with `Secure`, on cross-site HTTPS. A cross-site SPA cannot store the refresh cookie over plain HTTP.

= Can I use this with mobile apps? =

Yes! JWT Auth Pro is designed specifically for modern applications including mobile apps, SPAs, and API integrations.

= Can users sign in without a password? =

Yes. Passkeys and email one-time codes are both optional and off until you enable them under **Settings → JuanMa JWT Auth Pro**.

Email codes are for accounts that already exist. `POST /wp-json/jwt/v1/otp/request` with an email address sends a short numeric code when that person is allowed to use email sign-in. The same success response is returned when the address is unknown or the mailer fails, so the endpoint does not reveal who has an account. `POST /wp-json/jwt/v1/otp/verify` with the email and the code returns the same access token and refresh cookie as a password login. A code works once.

Administrators, and any account that can manage options, cannot use email sign-in unless the `juanma_jwt_auth_pro_email_otp_user_allowed` filter returns true for them. That keeps a mailbox compromise from skipping the WordPress login screen, including two-factor authentication installed there.

`define( 'JMJAP_EMAIL_OTP', true );` in `wp-config.php` overrides the checkbox. `JMJAP_EMAIL_OTP_TTL` is the lifetime in seconds (60 to 900). `JMJAP_EMAIL_OTP_LENGTH` is 6 or 8.

`define( 'JMJAP_DISABLE_PASSWORD_LOGIN', true );` makes `POST /wp-json/jwt/v1/token` reject passwords. Passkeys, email codes, refresh, and session management keep working. The WordPress login screen (`wp-login.php`) still accepts the account password, so this does not lock you out of wp-admin. Turn on email codes or passkeys before you disable password login for apps, or those apps will have no way to sign in. The settings screen warns about that combination.

= Can users sign in with a passkey? =

Yes, after an administrator enables passkeys under **Settings → JuanMa JWT Auth Pro**. A user who is already logged in registers a passkey from your app (or you manage existing passkeys on the WordPress profile screen). The next sign-in can use the passkey instead of the password and receives the same access token and refresh cookie. The flow is the plugin's REST API, so a headless client calls it with `navigator.credentials`. See the Passkeys section above.

= How do I revoke a user's session? =

Open **Settings → JuanMa JWT Auth Pro → Sessions**. That screen requires `manage_options`. It lists active refresh-token sessions with the user, when the session was created, when it expires, the IP address, and the user agent. Last use is not stored. Revoke one session, revoke every session for a user ID, or use the bulk Revoke action.

On a user's own profile, that user can revoke their sessions. An account with `edit_users` can revoke another user's sessions from the user-edit screen. A subscriber cannot revoke someone else's session.

Revoking one session invalidates its refresh token, so the next `POST /jwt/v1/refresh` returns 401. An access token that was already issued stays valid until it expires (one hour by default).

Revoking every session of a user also invalidates the access tokens issued to that user before then: their next request returns 401 `token_revoked`. Return false from `juanma_jwt_auth_pro_revoke_access_tokens` to keep those access tokens valid until they expire.

Changing a password revokes all of that user's sessions, including their access tokens. Return false from `juanma_jwt_auth_pro_revoke_sessions_on_password_change` to keep them.

`GET` and `DELETE /jwt/v1/sessions`, and `DELETE /jwt/v1/sessions/<id>`, do the same for the current user. Listing or deleting another user's sessions requires an administrator (`manage_options` to list everyone, `edit_users` to revoke).

== Screenshots ==

1. Admin configuration interface
2. Security settings panel
3. Token management dashboard
4. CORS configuration

== Changelog ==

= 1.6.0 =
* Email one-time-code sign-in. An existing user can request a numeric code and sign in without a password. The login returns the same access token and refresh cookie as a password login and does not create a WordPress auth cookie. Email sign-in stays off until enabled under Settings → JuanMa JWT Auth Pro. Accounts that can manage options, including administrators, cannot use email sign-in unless a filter opts them in.
* Password login on POST /jwt/v1/token can be turned off with JMJAP_DISABLE_PASSWORD_LOGIN or the matching settings checkbox. Passkeys, email codes, refresh, and sessions keep working. The WordPress login screen is unchanged.
* The release zip lints on PHP 8.2 so WordPress.org can accept the package.

= 1.5.0 =
* Passkey (WebAuthn) sign-in. An authenticated user can register passkeys and later sign in without a password. The login returns the same access token and refresh cookie as a password login and does not create a WordPress auth cookie. Passkeys stay off until enabled under Settings → JuanMa JWT Auth Pro.
* Requires PHP 8.2. PHP 8.1 and older will not load this plugin.

= 1.4.2 =
* The readme and the plugin header now link the plugin site, its documentation, guides and examples. No change to plugin behavior.

= 1.4.1 =
* The OpenAPI endpoint uses the site's REST API URL in Swagger and reports the current plugin version. The README links to a Playground preview that installs the published plugin from WordPress.org.
* The OpenAPI specification now describes WordPress REST errors, email login and the endpoint for revoking every session. Cookie documentation clarifies when `SameSite=None` changes to `Lax`.

= 1.4.0 =
* Revoking every session of a user (Sessions screen, user profile, `DELETE /jwt/v1/sessions`, or a password change) also invalidates the access tokens issued to that user before then. They return 401 `token_revoked` instead of working until they expire. Revoking a single session or calling `/jwt/v1/logout` is unchanged. Return false from `juanma_jwt_auth_pro_revoke_access_tokens` to keep the previous behavior.

= 1.3.1 =
* `POST /jwt/v1/token` accepts only the account password (username or email). An application password is rejected with 403 invalid_credentials, including on a REST request where core would otherwise allow it. Application passwords still work for other WordPress requests, including REST Basic Auth. Clients that send an application password to this endpoint need to send the account password instead.

= 1.3.0 =
* Sessions screen (Settings → JuanMa JWT Auth Pro → Sessions) to list and revoke refresh-token sessions. The same actions are available on user profiles and via `GET` and `DELETE /jwt/v1/sessions`. Revoking blocks refresh; an access token that was already issued stays valid until it expires. Changing a password revokes that user's refresh sessions.
* Bearer tokens that are not this plugin's JWT are left for other authentication plugins.
* Token lifetimes saved in Settings are honored. `JMJAP_ACCESS_TTL` and `JMJAP_REFRESH_TTL` in `wp-config.php` still take priority.
* SameSite and Secure follow wp-rest-auth-toolkit 1.3.0. Development HTTP uses `SameSite=Lax`. `SameSite=None; Secure` is used only for cross-site HTTPS. The plugin no longer overrides those decisions.
* CORS follows wp-rest-auth-toolkit 1.3.0. Core `rest_send_cors_headers` is removed, so any Origin is no longer reflected with credentials. `Access-Control-Allow-Origin` and credentials are sent only for origins in CORS Allowed Origins (`jwt_auth_pro_general_settings[cors_allowed_origins]`). An empty list denies cross-origin requests. A bare `*` is ignored. A `*` inside a host matches exactly one DNS label. Scheme and port must match exactly. A front end on another origin must be added to that list after updating, or the browser blocks the request.
* Site Health and an admin notice warn when production or staging is not HTTPS. `POST /jwt/v1/refresh` explains a missing cookie when the browser would have dropped it. Forwarded HTTPS headers count only when the site opts in.
* Production cookie path is `/wp-json/` with pretty permalinks, and `/` with plain permalinks.
* Tested up to WordPress 7.2.
* Authentication diagrams redrawn from the current login, refresh, revoke, and Bearer passthrough flows. RFC 9700 and RFC 7009 notes corrected to match the code.

= 1.0.0 =
* Initial release
* JWT authentication with access and refresh tokens
* HTTPOnly cookie support for secure refresh tokens
* Automatic token rotation
* CORS configuration
* Admin interface for plugin configuration
* Database session tracking
* IP and User Agent metadata for enhanced security

== Upgrade Notice ==

= 1.6.0 =
Adds email one-time-code sign-in. Email sign-in stays off until enabled. Password login on the JWT token endpoint can be turned off separately; turn on email codes or passkeys first, or apps will have no way to sign in.

= 1.5.0 =
Adds passkey (WebAuthn) sign-in. Requires PHP 8.2: PHP 8.1 and older will not load this plugin. Check your PHP version before updating.

= 1.4.0 =
Revoking all sessions or changing a password also invalidates previously issued access tokens by default. Affected clients must sign in again.

= 1.3.1 =
Application passwords are no longer accepted at /jwt/v1/token, so use the account password. Basic Auth with application passwords on other routes is unchanged.

= 1.3.0 =
Changing a password now revokes that user's refresh sessions. Saved token lifetimes in Settings apply. Refresh cookies follow toolkit 1.3.0: development HTTP uses SameSite=Lax, and SameSite=None requires HTTPS. Production or staging without HTTPS shows a warning. Cross-origin requests need the front end's origin in CORS Allowed Origins. An empty list denies them. A bare asterisk is ignored. An asterisk inside a host matches exactly one DNS label, and the scheme and port must match exactly.

== Security ==

* **Stateless Authentication** - JWT tokens contain all necessary information
* **HTTPOnly Cookies** - Refresh tokens stored securely, inaccessible to JavaScript
* **Token Rotation** - Refresh tokens automatically rotate on use
* **Configurable Expiration** - Set custom expiration times
* **IP & User Agent Tracking** - Additional security metadata

== Support ==

* [Documentation](https://jwt-auth-pro.juanma.codes/docs/) and [guides](https://jwt-auth-pro.juanma.codes/blog/) on the plugin site, [jwt-auth-pro.juanma.codes](https://jwt-auth-pro.juanma.codes/).
* Questions about using the plugin: the [support forum](https://wordpress.org/support/plugin/juanma-jwt-auth-pro/) for this plugin.
* Bugs and feature requests: [GitHub issues](https://github.com/juanma-wp/juanma-jwt-auth-pro/issues).

== Privacy Policy ==

This plugin stores user session data including IP addresses and user agent strings for security purposes. This data is used solely for authentication and security monitoring.
