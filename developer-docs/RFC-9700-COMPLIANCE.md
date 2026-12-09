# RFC 9700 and this plugin

[RFC 9700](https://www.rfc-editor.org/rfc/rfc9700) is the Best Current Practice for OAuth 2.0 security (January 2025). It updates the threat model and advice in [RFC 6749](https://www.rfc-editor.org/rfc/rfc6749), [RFC 6750](https://www.rfc-editor.org/rfc/rfc6750), and [RFC 6819](https://www.rfc-editor.org/rfc/rfc6819). It is guidance for deployments. This plugin follows some of those recommendations, as the checklist at the end records, and leaves the others unimplemented.

JuanMa JWT Auth Pro is a first-party login for WordPress apps (a headless site, SPA, or mobile app that belongs to the same site). It is not a general-purpose OAuth authorization server. The notes below describe where the 1.3.0 code follows RFC 9700, where it only partly follows a recommendation, and where it does not. Release 1.2.1 does not include the session-administration and password-change behavior; that code ships in 1.3.0.

## Login is the resource owner password credentials grant

`POST /wp-json/jwt/v1/token` takes `username` and `password` and calls `wp_authenticate()`. That is the resource owner password credentials grant from RFC 6749.

RFC 9700 [§2.4](https://www.rfc-editor.org/rfc/rfc9700#section-2.4) says this grant **MUST NOT** be used. It exposes the resource owner's credentials to the client, widens the places those credentials can leak, and does not fit multi-step or WebAuthn sign-in.

This plugin keeps the grant on purpose. The client is a first-party WordPress app signing in to its own site, and the WordPress username and password are the account that app already uses. That is a deliberate trade-off against §2.4, not an implementation of the authorization code grant. There is no client registration, no authorization endpoint, and no PKCE.

## Access tokens

`JuanMa_JWT_Auth_Pro::generate_access_token()` issues an HS256 JWT (HMAC-SHA256) signed with the configured secret (`JMJAP_SECRET` in `wp-config.php`, otherwise the secret saved in settings). The payload is:

| Claim | Value |
| --- | --- |
| `iss` | `wp-rest-auth-jwt` (`JuanMa_JWT_Auth_Pro::ISSUER`) |
| `sub` | User ID, as a string |
| `iat`, `exp` | Issued-at and expiry, Unix time |
| `jti` | Random string, 16 bytes from `wp_auth_jwt_generate_token()` |
| `roles` | Added by login and refresh: `array_values( $user->roles )` |

Bearer authentication (`maybe_auth_bearer()` then `authenticate_bearer()`) accepts a token when all of the following hold:

- Header `alg` is `HS256` and `typ` is `JWT` (a missing `typ` is treated as `JWT`).
- `iss` is `wp-rest-auth-jwt`.
- The HMAC matches and `exp` is still in the future.
- `sub` is the ID of an existing user.

The request then runs as that WordPress user, with that user's capabilities. The `roles` claim is not read during authentication, and it does not reduce what the user can do.

Default lifetime is 3600 seconds (one hour). `JMJAP_ACCESS_TTL` in `wp-config.php` wins over the **Access token expiry** setting (`jwt_auth_pro_settings['access_token_expiry']`). A missing or non-positive value falls back to 3600 seconds. See `wp_auth_jwt_resolve_ttl()`.

RFC 9700 [§4.14](https://www.rfc-editor.org/rfc/rfc9700#section-4.14) describes refresh tokens as a way to issue access tokens with a short lifetime and a reduced scope. The one-hour default is this plugin's short lifetime. Reduced scope is not implemented; see the limitations below.

RFC 9700 [§2.2.1](https://www.rfc-editor.org/rfc/rfc9700#section-2.2.1) and [§4.10.1](https://www.rfc-editor.org/rfc/rfc9700#section-4.10.1) recommend sender-constrained access tokens (mutual TLS or DPoP) so a stolen access token cannot be replayed by another sender. This plugin does not do that. A bearer who has the JWT can use it until `exp`.

## Refresh tokens and rotation

Login stores an opaque refresh token (64 random bytes) and sets the HTTP cookie `wp_jwt_refresh_token` (`JuanMa_JWT_Auth_Pro::REFRESH_COOKIE_NAME`). The database stores an HMAC-SHA256 of the token, not the raw value, in `{prefix}jwt_refresh_tokens` with `token_type = 'jwt'`.

`POST /wp-json/jwt/v1/refresh` reads that cookie and, when the filter allows it, rotates the token:

```php
if ( apply_filters( 'juanma_jwt_auth_pro_rotate_refresh_token', true ) ) {
    $new_refresh_token = wp_auth_jwt_generate_token( 64 );
    $refresh_expires   = $now + $this->refresh_ttl();
    $this->rotate_refresh_token( $refresh_token, $new_refresh_token, (int) $user->ID, $refresh_expires );
    wp_auth_jwt_set_cookie(
        self::REFRESH_COOKIE_NAME,
        $new_refresh_token,
        $refresh_expires
    );
}
```

The filter name is `juanma_jwt_auth_pro_rotate_refresh_token`. Returning false keeps the same refresh token and still issues a new access token. The default is `true`.

Rotation marks the presented row `is_revoked = 1` and inserts a new row. Validation of a later refresh requires a matching hash, `expires_at` in the future, `is_revoked = 0`, and `token_type = 'jwt'`. That query is not cached. A refresh token that rotation has already invalidated therefore fails with `invalid_refresh_token` (HTTP 401), the same error used for an unknown or expired token.

The table has no family or grant identifier linking a revoked token to the replacement rotation just stored. Presenting the invalidated token does not revoke the currently active token of that chain. RFC 9700 [§2.2.2](https://www.rfc-editor.org/rfc/rfc9700#section-2.2.2) and [§4.14.2](https://www.rfc-editor.org/rfc/rfc9700#section-4.14.2) tell a public client to use sender-constrained refresh tokens or rotation, and they describe rotation as retaining enough information that presentation of an invalidated refresh token causes the authorization server to revoke the active refresh token. This plugin implements rotation and rejects the reused value. It does not revoke the active replacement. Sender-constraining (mutual TLS or DPoP) is not implemented either.

Default refresh lifetime is 2592000 seconds (30 days), from `JMJAP_REFRESH_TTL` or the **Refresh token expiry** setting (`refresh_token_expiry`), with the same precedence as the access TTL. Each rotation sets `expires_at` to the time of that refresh plus the TTL. There is no last-used column, so there is no separate inactivity timer. [§4.14.2](https://www.rfc-editor.org/rfc/rfc9700#section-4.14.2) says refresh tokens SHOULD expire after a period of client inactivity; the absolute `expires_at` is the only expiry.

[§4.14.2](https://www.rfc-editor.org/rfc/rfc9700#section-4.14.2) also says issued refresh tokens MUST be bound to the scope and resource servers the resource owner consented to. This plugin does not issue scopes or an audience, and a refresh token is not bound to either.

## Refresh-token cookie

The refresh token is set with `wp_auth_jwt_set_cookie()`, which takes attributes from `JuanMa_JWT_Auth_Pro_Cookie_Config::get_config()`. With auto-detection left on, the toolkit defaults are:

| Environment | `Secure` | `SameSite` | `Path` |
| --- | --- | --- | --- |
| Production | `true` | `Strict` | `/wp-json/` |
| Staging | `true` | `Lax` | `/` |
| Development | Follows HTTPS | `None` when `Origin` differs in scheme, host, or port and the site is a loopback host or the request is HTTPS; otherwise `Lax` | `/` |

`HttpOnly` defaults to `true`. The cookie name used by login, refresh, and logout is `wp_jwt_refresh_token`.

Resolution order inside the toolkit, later steps overriding earlier ones:

1. Base defaults (`HttpOnly` true, `Secure` true, `SameSite` `Lax`, path `/`, empty domain).
2. The environment row above, when auto-detect is on.
3. The saved option `jwt_auth_cookie_config`.
4. `JWT_AUTH_COOKIE_*` constants that are applied to the cookie: `JWT_AUTH_COOKIE_SECURE`, `JWT_AUTH_COOKIE_SAMESITE`, `JWT_AUTH_COOKIE_PATH`, `JWT_AUTH_COOKIE_DOMAIN`, `JWT_AUTH_COOKIE_HTTPONLY`, and `JWT_AUTH_COOKIE_AUTO_DETECT`. The toolkit also copies `JWT_AUTH_COOKIE_NAME`, `JWT_AUTH_COOKIE_LIFETIME`, and `JWT_AUTH_COOKIE_ENABLED` onto the config array. Login, refresh, and logout do not use those three. The cookie name is `wp_jwt_refresh_token`, expiry is the refresh-token lifetime, and the cookie is set whether or not `enabled` is true.
5. Filters `jwt_auth_cookie_config` and `jwt_auth_cookie_{field}`. These run after constants, so a filter overrides a constant for the same field. `jwt_auth_cookie_name`, `jwt_auth_cookie_lifetime`, and `jwt_auth_cookie_enabled` change only the config array.

`wp_auth_jwt_set_cookie()` then applies `juanma_jwt_auth_pro_cookie_samesite` to the `SameSite` value. `SameSite=None` is sent only with `Secure`. When `Secure` is false, `None` is rewritten to `Lax` (on HTTP, including localhost). If `Secure` is forced on, `None; Secure` is sent as is, and browsers drop it on non-localhost HTTP.

These attributes keep the refresh token out of JavaScript when `HttpOnly` stays on, and they keep the browser from sending it on plain HTTP when `Secure` is on. The REST routes themselves do not refuse a non-TLS request. RFC 9700 [§2.6](https://www.rfc-editor.org/rfc/rfc9700#section-2.6) is about authorization-server metadata, end-to-end TLS to the resource server, and authorization **responses** (redirect URIs). It does not specify this cookie. This plugin does not issue OAuth authorization responses.

## Logout

`POST /wp-json/jwt/v1/logout` reads `wp_jwt_refresh_token`, marks that row `is_revoked = 1` when the cookie is present, and deletes the cookie. The response is the JSON success body `Logout successful`. An access token that was already issued stays valid until `exp`. Logout does not require a client id or any other client authentication; possession of the cookie is enough, and the route's permission callback allows anonymous requests.

RFC 9700 [§4.14.2](https://www.rfc-editor.org/rfc/rfc9700#section-4.14.2) says an authorization server MAY revoke refresh tokens on logout at the authorization server. Logout does that for the one refresh token in the cookie.

Details of how `/logout` differs from an [RFC 7009](https://www.rfc-editor.org/rfc/rfc7009) revocation endpoint are in [RFC-7009-COMPLIANCE.md](RFC-7009-COMPLIANCE.md).

## Password change and session revocation (since 1.3.0)

Release 1.2.1 can revoke the refresh token presented to `/logout`, and it exposes `revoke_refresh_token()` and `revoke_user_token()` for a single stored row. It has no sessions screen and no password-change hook.

In 1.3.0, `JuanMa_JWT_Sessions` adds:

- **Settings → JuanMa JWT Auth Pro → Sessions** (`manage_options`): list active refresh sessions (user, created time, expiry, IP, user agent) and revoke one session, every session for a user, or a bulk selection. Last use is not stored.
- Profile and user-edit screens, so the account owner can revoke their own sessions. `edit_users` can revoke another user's sessions.
- `GET` and `DELETE /wp-json/jwt/v1/sessions`, and `DELETE /wp-json/jwt/v1/sessions/<id>`.
- `wp_set_password` → `revoke_on_password_change()`, which revokes every refresh session for that user unless `juanma_jwt_auth_pro_revoke_sessions_on_password_change` returns false. The filter receives `( $revoke, $user_id )` and defaults to true.

Revoking a session sets that refresh row to `is_revoked = 1`. The next `POST /jwt/v1/refresh` for that cookie returns 401. Access tokens already issued stay valid until they expire. [§4.14.2](https://www.rfc-editor.org/rfc/rfc9700#section-4.14.2) lists password change as one security event on which the server MAY revoke refresh tokens. That hook ships in 1.3.0, not in 1.2.1.

## Stored session metadata

Each refresh-token row can store `user_agent` and `ip_address`, captured when the row is inserted, plus `issued_at` and `created_at`. The columns are for the session list and for operators inspecting the table. The plugin does not score them or block a login from them.

## Expired-row cleanup

`JuanMa_JWT_Auth_Pro::clean_expired_tokens()` deletes rows whose `expires_at` is more than seven days in the past (`RefreshTokenManager::cleanExpired()`). Nothing in the plugin calls that method on a schedule. Deactivation and uninstall call `wp_clear_scheduled_hook( 'jwt_auth_pro_clean_expired_tokens' )`, and no code registers that hook or calls `wp_schedule_event()` for it. Expired and revoked rows stay in the table until something else deletes them.

## Not implemented / limitations

- **§2.4 resource owner password credentials.** Login is that grant, kept as a first-party trade-off. See above.
- **§2.2.1 / §4.10.1 sender-constrained access tokens.** No mutual TLS and no DPoP. Access tokens are bearer JWTs until `exp`.
- **§2.2.2 / §4.14.2 refresh-token replay.** Rotation (on by default) invalidates the presented refresh token and rejects it later. The active replacement is not revoked, and there is no family id to find it. Refresh tokens are not sender-constrained.
- **§2.3 privilege and audience restriction.** No `aud` claim is issued, and bearer authentication does not check an audience. No `scope` and no `resource` parameter. The `roles` claim is informational. `jti` is written into the access token and authentication ignores it, so it does not detect replay.
- **§2.5 client authentication.** No client credentials on token, refresh, or logout.
- **§4.14.2 scope binding and inactivity.** Refresh tokens are not bound to a scope or resource server. Expiry is the absolute TTL (reset when rotation issues a new token), not a separate inactivity window.
- **Access-token revocation.** Refresh-token revocation does not invalidate JWTs that were already issued.
- **Cleanup.** `clean_expired_tokens()` is not scheduled.
- **§2.6.** No authorization-server metadata document, and no OAuth redirect response to protect. Cookie flags are configuration, not a §2.6 control. [§4.5](https://www.rfc-editor.org/rfc/rfc9700#section-4.5) is authorization-code injection; this plugin has no authorization code.

## Recommendation checklist

| RFC 9700 | Recommendation | This plugin |
| --- | --- | --- |
| §2.2.1, §4.10.1 | Sender-constrain access tokens | Not implemented. Short-lived bearer JWT. |
| §2.2.2, §4.14.2 | Sender-constrain refresh tokens, or rotate them and revoke the active token when an invalidated one is presented | Partial. Rotation is the default and a reused refresh token is rejected. The active replacement is not revoked. No sender-constraining. |
| §2.3 | Minimum privileges; audience and scope checks | Not implemented. No `aud`. `roles` is not enforced. `jti` is not checked. |
| §2.4 | Do not use the resource owner password credentials grant | Deliberate trade-off for first-party WordPress apps. |
| §2.5 | Authenticate clients when practical | Not implemented. |
| §4.14 | Short-lived access tokens, refresh tokens kept confidential | Followed for lifetime (1 hour default) and for storing the refresh token as an HMAC in an HttpOnly cookie. Scope is not reduced. |
| §4.14.2 | MAY revoke refresh tokens on logout and on password change | Logout revokes the refresh cookie (shipped in 1.2.1). Password change revokes that user's refresh sessions in 1.3.0, not in 1.2.1. |
| §4.14.2 | SHOULD expire refresh tokens after inactivity | Partial. Absolute `expires_at` only. Last use is not stored. |

## Configuration

```php
define( 'JMJAP_SECRET', 'replace-with-a-long-random-secret' );
define( 'JMJAP_ACCESS_TTL', 3600 );      // seconds
define( 'JMJAP_REFRESH_TTL', 2592000 );  // seconds
```

There are no constants named `JWT_AUTH_ACCESS_TTL` or `JWT_AUTH_REFRESH_TTL`. Cookie attributes that change the refresh cookie use `JWT_AUTH_COOKIE_SECURE`, `JWT_AUTH_COOKIE_SAMESITE`, `JWT_AUTH_COOKIE_PATH`, `JWT_AUTH_COOKIE_DOMAIN`, `JWT_AUTH_COOKIE_HTTPONLY`, and `JWT_AUTH_COOKIE_AUTO_DETECT`. `JWT_AUTH_COOKIE_NAME`, `JWT_AUTH_COOKIE_LIFETIME`, and `JWT_AUTH_COOKIE_ENABLED` do not change the cookie that is set.

Filters that exist:

| Filter | Default | Role |
| --- | --- | --- |
| `juanma_jwt_auth_pro_rotate_refresh_token` | `true` | Turn refresh-token rotation off by returning false. |
| `juanma_jwt_auth_pro_cookie_samesite` | Value from cookie config | Final `SameSite` on the refresh cookie. |
| `juanma_jwt_auth_pro_user_data` | Formatted user array | Adjust the user object in JSON responses. |
| `jwt_auth_cookie_config`, `jwt_auth_cookie_{field}` | Cookie config | Toolkit cookie overrides. |
| `juanma_jwt_auth_pro_revoke_sessions_on_password_change` | `true` | Since 1.3.0. Return false to keep refresh sessions after a password change. |

## Client sketch

```javascript
const base = '/wp-json/jwt/v1';

async function login(username, password) {
  const response = await fetch(`${base}/token`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'include',
    body: JSON.stringify({ username, password }),
  });
  if (!response.ok) {
    throw new Error('Login failed');
  }
  const body = await response.json();
  return body.data.access_token;
}

async function refresh() {
  const response = await fetch(`${base}/refresh`, {
    method: 'POST',
    credentials: 'include',
  });
  if (!response.ok) {
    throw new Error('Refresh failed');
  }
  const body = await response.json();
  return body.data.access_token;
}

async function logout() {
  await fetch(`${base}/logout`, { method: 'POST', credentials: 'include' });
}
```

`credentials: 'include'` is what sends and stores the refresh cookie. Discard the access token in the client on logout; the server still accepts that JWT until `exp`.

## References

- [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700) — Best Current Practice for OAuth 2.0 Security. Sections cited above: §2.2.1, §2.2.2, §2.3, §2.4, §2.5, §2.6, §4.5, §4.10.1, §4.14, §4.14.2.
- [RFC 6749](https://www.rfc-editor.org/rfc/rfc6749) — OAuth 2.0 Authorization Framework (resource owner password credentials grant).
- [RFC 7009](https://www.rfc-editor.org/rfc/rfc7009) — Token revocation. See [RFC-7009-COMPLIANCE.md](RFC-7009-COMPLIANCE.md) for what `/logout` does and does not implement.
