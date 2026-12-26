# Revocation inspired by RFC 7009

[RFC 7009](https://www.rfc-editor.org/rfc/rfc7009) defines an OAuth 2.0 token revocation endpoint: the client POSTs the token it wants invalidated, with client authentication, and the authorization server invalidates it. JuanMa JWT Auth Pro does not implement that endpoint.

What it does implement is server-side invalidation of refresh tokens. `POST /wp-json/jwt/v1/logout` revokes the refresh token carried in the `wp_jwt_refresh_token` cookie and clears that cookie. That behavior is inspired by RFC 7009's goal of letting a client tell the server a credential is no longer needed. It is not an RFC 7009 revocation endpoint, and this document does not claim RFC 7009 compliance.

The description matches the code in 1.3.0. Logout and single-row revocation are in release 1.2.1. Password-change revocation and the sessions screen ship in 1.3.0.

## What `/logout` does

The route is registered as `POST` (and `OPTIONS`) on `jwt/v1/logout`, with `permission_callback` set to `permission_public_auth`. That callback returns true because logout validates the refresh cookie in the route callback.

```php
$refresh_token = Cookie::get( self::REFRESH_COOKIE_NAME, '' );

if ( ! empty( $refresh_token ) ) {
    $this->revoke_refresh_token( $refresh_token );
}

wp_auth_jwt_delete_cookie( self::REFRESH_COOKIE_NAME );

return wp_auth_jwt_success_response( array(), 'Logout successful' );
```

`REFRESH_COOKIE_NAME` is `wp_jwt_refresh_token`. `revoke_refresh_token()` hashes the cookie value with HMAC-SHA256 and sets `is_revoked = 1` on the matching `token_type = 'jwt'` row. The return value is ignored: the method still deletes the cookie and still returns HTTP 200 with a JSON body (`success`, empty `data`, message `Logout successful`), including when the cookie was missing or the row was not updated.

Effects:

- The refresh token in the cookie can no longer be used at `POST /jwt/v1/refresh`. Validation requires `is_revoked = 0`, and that lookup is not cached.
- The cookie is cleared.
- Access tokens already issued are unchanged. They remain valid until `exp` (one hour by default). The plugin does not store access tokens, so it cannot mark them revoked.

RFC 7009 [§2.1](https://www.rfc-editor.org/rfc/rfc7009#section-2.1) says that when the revoked token is a refresh token and the server supports access-token revocation, the server SHOULD also invalidate access tokens from the same grant. This plugin does not support access-token revocation. [§3](https://www.rfc-editor.org/rfc/rfc7009#section-3) describes short-lived self-contained access tokens as the alternative, and [§5](https://www.rfc-editor.org/rfc/rfc7009#section-5) says deployments that cannot revoke access tokens must account for the window in which those tokens still work. The one-hour access TTL is that window.

## Why `/logout` is not an RFC 7009 endpoint

RFC 7009 [§2](https://www.rfc-editor.org/rfc/rfc7009#section-2) and [§2.1](https://www.rfc-editor.org/rfc/rfc7009#section-2.1) specify the request. `/logout` differs on each of these points:

| RFC 7009 | `/logout` |
| --- | --- |
| Client POSTs `application/x-www-form-urlencoded` with a required `token` parameter | No `token` parameter. The only credential is the refresh cookie. An access token cannot be submitted for revocation. |
| Optional `token_type_hint` (`access_token` or `refresh_token`). If the hint misses, the server MUST search its other token types | No `token_type_hint`. Only the refresh-token table is updated, and only for `token_type = 'jwt'`. |
| Client authentication as in RFC 6749 §2.3. The server verifies that the token was issued to that client and refuses the request otherwise | No client id, client secret, or other client authentication. The permission callback allows an anonymous caller. Whoever sends the cookie can revoke that refresh token. |
| Revocation endpoint URLs MUST be HTTPS, and the authorization server MUST use TLS ([§2](https://www.rfc-editor.org/rfc/rfc7009#section-2)). Clients MUST verify the URL is HTTPS | No HTTPS check. The route is served on whatever scheme WordPress is using. A non-TLS request is not rejected. |
| HTTP 200 when the token is revoked or when the token is invalid. The response body is ignored ([§2.2](https://www.rfc-editor.org/rfc/rfc7009#section-2.2)) | HTTP 200 with a JSON success body in every case this method handles, including a missing cookie. Clients that only read the status code see success; the body is not the empty revocation response from the spec. |
| Error responses use RFC 6749 §5.2, including `unsupported_token_type` ([§2.2.1](https://www.rfc-editor.org/rfc/rfc7009#section-2.2.1)) | Logout does not return OAuth error codes. |
| Responses that carry tokens or other sensitive information include `Cache-Control: no-store` and `Pragma: no-cache` (RFC 6749 [§5.1](https://www.rfc-editor.org/rfc/rfc6749#section-5.1)) | `/logout` sets neither header. `/token` and `/refresh`, which do return access tokens, do not set them either. |

A production cookie configuration can set the `Secure` flag so browsers withhold `wp_jwt_refresh_token` on plain HTTP. That is a browser cookie attribute, not TLS enforcement on the revocation URL.

## How a refresh token is tracked

Activation creates `{prefix}jwt_refresh_tokens`:

```sql
CREATE TABLE {prefix}jwt_refresh_tokens (
    id bigint(20) NOT NULL AUTO_INCREMENT,
    user_id bigint(20) NOT NULL,
    token_hash varchar(255) NOT NULL,
    expires_at bigint(20) NOT NULL,
    revoked_at bigint(20) DEFAULT NULL,
    issued_at bigint(20) NOT NULL,
    user_agent varchar(500) DEFAULT NULL,
    ip_address varchar(45) DEFAULT NULL,
    created_at bigint(20) DEFAULT NULL,
    is_revoked tinyint(1) DEFAULT 0,
    token_type varchar(50) DEFAULT 'jwt',
    PRIMARY KEY (id),
    KEY user_id (user_id),
    KEY token_hash (token_hash),
    KEY expires_at (expires_at),
    KEY token_type (token_type)
);
```

`token_hash` is HMAC-SHA256 of the raw refresh token, keyed with the signing secret. Revocation updates `is_revoked` to 1. The `revoked_at` column is not written by `revoke()`. Refresh validation rejects a row with `is_revoked = 1`, an `expires_at` in the past, a hash mismatch, or a different `token_type`.

Shipped helpers on the auth class:

- `revoke_refresh_token( string $refresh_token )` — the call `/logout` uses.
- `revoke_user_token( int $user_id, int $token_id )` — sets `is_revoked = 1` on one row when `user_id` matches.
- `get_user_refresh_tokens( int $user_id )` — returns up to 100 rows for that user (revoked and active).

Rotation on refresh also sets `is_revoked = 1` on the presented refresh token before inserting the replacement. Presenting that old value later fails validation. The replacement stays active: there is no family id, and reuse does not revoke the current token. See [RFC-9700-COMPLIANCE.md](RFC-9700-COMPLIANCE.md).

## Password change and session revocation (since 1.3.0)

These ship in 1.3.0 and are not in release 1.2.1.

- Changing a password (`wp_set_password`) revokes every refresh session for that user, unless `juanma_jwt_auth_pro_revoke_sessions_on_password_change` returns false.
- **Settings → JuanMa JWT Auth Pro → Sessions**, the profile screen, and `GET` / `DELETE /wp-json/jwt/v1/sessions` (plus `DELETE /wp-json/jwt/v1/sessions/<id>`) revoke one refresh session or all of them for a user. The list requires `manage_options` to see every user. The owner, or a user with `edit_users`, can revoke.

Same limit as logout: the refresh row is revoked, and access tokens already issued stay valid until `exp`. Last use is not stored.

## Cleanup

`clean_expired_tokens()` deletes refresh-token rows whose `expires_at` is more than seven days ago. The plugin never schedules it. Deactivation and uninstall only call `wp_clear_scheduled_hook( 'jwt_auth_pro_clean_expired_tokens' )`; nothing registers that hook. Revoked rows that have not yet passed that cutoff remain in the table.

## Client sketch

```javascript
await fetch('/wp-json/jwt/v1/logout', {
  method: 'POST',
  credentials: 'include',
});
```

Drop the access token the client is holding. The server will keep accepting it until it expires. Sending `token` or `token_type_hint` has no effect; the route does not read those fields.

## References

- [RFC 7009](https://www.rfc-editor.org/rfc/rfc7009) — OAuth 2.0 Token Revocation. Sections cited above: §2, §2.1, §2.2, §2.2.1, §3, §5.
- [RFC 6749 §5.1](https://www.rfc-editor.org/rfc/rfc6749#section-5.1) — `Cache-Control: no-store` and `Pragma: no-cache` on responses that contain tokens or other sensitive information. This plugin does not set those headers.
- [RFC 9700 §4.14.2](https://www.rfc-editor.org/rfc/rfc9700#section-4.14.2) — refresh-token rotation and optional revocation on logout or password change. See [RFC-9700-COMPLIANCE.md](RFC-9700-COMPLIANCE.md).
