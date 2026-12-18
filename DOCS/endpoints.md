<section>

<a id="overview"></a>

## All routes

Every route is under `/wp-json/jwt/v1`. With plain permalinks use `/?rest_route=/jwt/v1/…` instead.

The `curl` examples below use a test site with the plugin active, a configured secret and pretty permalinks. Replace the URL and credentials with your own test values. Use HTTPS unless you are working on a local development site. Set `BASE_URL` once (without a trailing slash):

````jwt-example {"id":"ep-setup","title":"Set the site URL"}
BASE_URL="https://example.com"
````

For authenticated requests, copy `data.access_token` from the login response into `ACCESS_TOKEN`. The login command saves the refresh cookie in `cookies.txt`; keep that file private and delete it when finished. The examples change or revoke sessions, so use a test account. See [Quick start](/docs/quick-start/) for setup.

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Route</th><th scope="col">What it does</th></tr></thead><tbody><tr><td><span class="verb post">POST</span><code class="path"><a href="#token">/token</a></code></td><td>Log in with a username or email and the account’s normal password.</td></tr><tr><td><span class="verb post">POST</span><code class="path"><a href="#passkeys">/passkeys/login/verify</a></code></td><td>Log in with a passkey and receive the same tokens as <code>/token</code>.</td></tr><tr><td><span class="verb post">POST</span><code class="path"><a href="#email-otp">/otp/request</a></code></td><td>Ask for an email sign-in code. Unknown addresses get the same response.</td></tr><tr><td><span class="verb post">POST</span><code class="path"><a href="#email-otp">/otp/verify</a></code></td><td>Log in with that code and receive the same tokens as <code>/token</code>.</td></tr><tr><td><span class="verb post">POST</span><code class="path"><a href="#refresh">/refresh</a></code></td><td>Exchange the refresh-token cookie for a new access token.</td></tr><tr><td><span class="verb">GET</span><code class="path"><a href="#verify">/verify</a></code></td><td>Validate the bearer token and return the current user.</td></tr><tr><td><span class="verb post">POST</span><code class="path"><a href="#logout">/logout</a></code></td><td>Revoke the refresh token and delete the cookie.</td></tr><tr><td><span class="verb">GET</span><code class="path"><a href="#sessions-list">/sessions</a></code></td><td>List active sessions.</td></tr><tr><td><span class="verb del">DELETE</span><code class="path"><a href="#sessions-revoke-all">/sessions</a></code></td><td>Revoke all of a user’s sessions.</td></tr><tr><td><span class="verb del">DELETE</span><code class="path"><a href="#sessions-revoke-one">/sessions/&lt;id&gt;</a></code></td><td>Revoke one session.</td></tr></tbody></table></div>

</section>

<section>

<a id="responses"></a>

## Response formats

**Successful responses** from `/token`, `/refresh`, `/verify` and `/logout` are wrapped in an envelope. The payload is in `data`, so the access token is at `data.access_token`:

````jwt-example {"id":"env-ok","title":"Success envelope"}
{
  "success": true,
  "data": { },
  "message": "Authentication successful"
}
````

**Errors** use the standard WordPress REST error shape, not the envelope. There is no `success` field: `code` says what went wrong and `data.status` repeats the HTTP status:

````jwt-example {"id":"env-err","title":"Error body"}
{
  "code": "invalid_credentials",
  "message": "Invalid username or password",
  "data": { "status": 403 }
}
````

**The sessions routes** do not use the envelope either. `GET /sessions` returns `{ items, total }` directly, and the `DELETE` routes return `204` with an empty body.

All error codes are listed on [Errors](/docs/errors/).

</section>

<section>

<a id="token"></a>

## POST `/jwt/v1/token`

Logs a user in. It checks the username (or email) and password with WordPress, creates a session, sets the refresh-token cookie and returns an access token. The account’s normal password is required: [application passwords are rejected](/docs/credentials/).

<a id="token-request"></a>

### Request

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Field</th><th scope="col">Type</th><th scope="col">Notes</th></tr></thead><tbody><tr><td><code>username</code></td><td>string, required</td><td>A WordPress username or the account’s email address. Passed through <code>sanitize_user</code>.</td></tr><tr><td><code>password</code></td><td>string, required</td><td>The account’s normal WordPress password.</td></tr></tbody></table></div>

````jwt-example {"id":"ep-token-req","title":"Request"}
curl -i -c cookies.txt -X POST "$BASE_URL/wp-json/jwt/v1/token" \
  -H "Content-Type: application/json" \
  -d '{"username":"demo","password":"the-account-password"}'
````

Copy `data.access_token` from the JSON response for the Bearer examples:

````jwt-example {"id":"ep-access-token","title":"Set the access token"}
ACCESS_TOKEN="paste-access-token-here"
````

<a id="token-response"></a>

### Response, 200

````jwt-example {"id":"ep-token-res","title":"Response (sample values)"}
{
  "success": true,
  "data": {
    "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9…",
    "token_type": "Bearer",
    "expires_in": 3600,
    "user": {
      "id": 2,
      "username": "demo",
      "email": "demo@example.com",
      "display_name": "demo",
      "first_name": "",
      "last_name": "",
      "registered": "2026-12-08 14:13:27",
      "roles": ["subscriber"],
      "avatar_url": "https://secure.gravatar.com/avatar/…"
    }
  },
  "message": "Authentication successful"
}
````

`expires_in` is the access-token lifetime in seconds. The `user` object can be changed with the [`juanma_jwt_auth_pro_user_data`](/docs/hooks/) filter.

<a id="token-claims"></a>

### Access-token claims

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Claim</th><th scope="col">Value</th></tr></thead><tbody><tr><td><code>iss</code></td><td><code>wp-rest-auth-jwt</code></td></tr><tr><td><code>sub</code></td><td>The user ID, as a string.</td></tr><tr><td><code>iat</code></td><td>Issued-at time, Unix seconds.</td></tr><tr><td><code>exp</code></td><td>Expiry: issued-at plus the access-token lifetime.</td></tr><tr><td><code>jti</code></td><td>A random token ID.</td></tr><tr><td><code>roles</code></td><td>The user’s roles at login.</td></tr><tr><td><code>tgen</code></td><td><span class="tag-v">since 1.4.0</span> The user’s token generation at login. If it no longer matches the stored value, the token is rejected with <code>401 token_revoked</code>.</td></tr></tbody></table></div>

<a id="token-cookie"></a>

### Cookie

The response sets `wp_jwt_refresh_token`, HTTP-only, with the expiry set to now plus the refresh-token lifetime. `SameSite`, `Secure` and `Path` depend on the environment: see [Cookies](/docs/cookies/).

<a id="token-errors"></a>

### Errors

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Status</th><th scope="col">Code</th><th scope="col">When</th></tr></thead><tbody><tr><td>400</td><td><code>rest_missing_callback_param</code></td><td><code>username</code> or <code>password</code> left out (a WordPress core error).</td></tr><tr><td>400</td><td><code>missing_credentials</code></td><td><code>username</code> or <code>password</code> sent as an empty string.</td></tr><tr><td>403</td><td><code>invalid_credentials</code></td><td>Wrong username, email or password, and also an application password.</td></tr><tr><td>403</td><td><code>password_login_disabled</code></td><td>Password sign-in is turned off. The password is not checked. Email codes, passkeys, refresh, and sessions still work. See <a href="#email-otp">Email sign-in codes</a>.</td></tr></tbody></table></div>

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L177-L240">issue_token()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L146-L175">generate_access_token()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L80-L100">route args</a></p>

</section>

<section>

<a id="refresh"></a>

## POST `/jwt/v1/refresh`

Exchanges the refresh-token cookie for a new access token. It needs no body and no `Authorization` header: the browser sends the cookie, so call it with `credentials: 'include'`.

Send the cookie saved at login and update the jar with the rotated cookie:

````jwt-example {"id":"ep-refresh-req","title":"Request"}
curl -i -b cookies.txt -c cookies.txt -X POST "$BASE_URL/wp-json/jwt/v1/refresh"
````

Replace `ACCESS_TOKEN` with the new `data.access_token` if you want to use it in later Bearer requests.

<a id="refresh-response"></a>

### Response, 200

````jwt-example {"id":"ep-refresh-res","title":"Response (sample values)"}
{
  "success": true,
  "data": {
    "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9…",
    "token_type": "Bearer",
    "expires_in": 3600
  },
  "message": "Token refreshed successfully"
}
````

Unlike `/token`, the response has no `user` object. By default the refresh token is also [rotated](/docs/refresh-tokens-and-rotation/#rotation): the old one is revoked and a new cookie is set, with its expiry moved to now plus the refresh-token lifetime. The [`juanma_jwt_auth_pro_rotate_refresh_token`](/docs/hooks/) filter turns rotation off.

<a id="refresh-errors"></a>

### Errors

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Status</th><th scope="col">Code</th><th scope="col">When</th></tr></thead><tbody><tr><td>401</td><td><code>missing_refresh_token</code></td><td>The request had no refresh cookie. The browser dropped it, or never got it. See the hint below.</td></tr><tr><td>401</td><td><code>invalid_refresh_token</code></td><td>The cookie’s token is unknown, expired or revoked (including a refresh token that was already rotated).</td></tr><tr><td>401</td><td><code>invalid_user</code></td><td>The token’s user no longer exists.</td></tr><tr><td>500</td><td><code>configuration_error</code></td><td>The plugin could not load its refresh-token storage.</td></tr></tbody></table></div>

````jwt-example {"id":"ep-refresh-401","title":"Missing cookie, 401"}
{
  "code": "missing_refresh_token",
  "message": "Refresh token not found",
  "data": { "status": 401 }
}
````

<a id="refresh-hint"></a>

### The `hint` field

When the plugin can tell why the browser did not send the cookie, it appends a sentence to `message` and repeats it in `data.hint`. The hints cover these cases:

*   The cookie is `Secure` but the site is on plain HTTP.
*   The request is cross-site and the site is on HTTP, so `SameSite=None` cannot be stored.
*   `SameSite=None` was lowered to `Lax` because the connection is not HTTPS.
*   The request is cross-site but `SameSite` is `Lax` or `Strict`.
*   Plain permalinks send REST requests to a path the cookie’s `Path` does not cover.

Checked with curl on a site with the environment type set to production, served over HTTP:

````jwt-example {"id":"ep-refresh-hint","title":"Missing cookie with a hint, 401 (message shortened)"}
{
  "code": "missing_refresh_token",
  "message": "Refresh token not found The refresh cookie is marked Secure, so browsers drop it on plain HTTP and /jwt/v1/refresh returns missing_refresh_token. Serve this site over HTTPS. …",
  "data": {
    "status": 401,
    "hint": "The refresh cookie is marked Secure, so browsers drop it on plain HTTP and /jwt/v1/refresh returns missing_refresh_token. Serve this site over HTTPS. …"
  }
}
````

Without a hint, `data` has only `status`. More on the causes: [Cookies](/docs/cookies/) and [Errors](/docs/errors/#missing_refresh_token).

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L295-L371">refresh_access_token()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L531-L552">validate_refresh_token()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L443-L478">build_developer_hint()</a></p>

</section>

<section>

<a id="verify"></a>

## GET `/jwt/v1/verify`

Checks the access token in the `Authorization: Bearer` header and returns the current user. Use it to find out whether a stored access token is still good.

````jwt-example {"id":"ep-verify-req","title":"Request"}
curl -i "$BASE_URL/wp-json/jwt/v1/verify" \
  -H "Authorization: Bearer $ACCESS_TOKEN"
````

<a id="verify-response"></a>

### Response, 200

````jwt-example {"id":"ep-verify-res","title":"Response (sample values)"}
{
  "success": true,
  "data": {
    "valid": true,
    "user": {
      "id": 2,
      "username": "demo",
      "email": "demo@example.com",
      "display_name": "demo",
      "first_name": "",
      "last_name": "",
      "registered": "2026-12-08 14:13:27",
      "roles": ["subscriber"],
      "avatar_url": "https://secure.gravatar.com/avatar/…",
      "capabilities": { "read": true, "level_0": true, "subscriber": true }
    }
  },
  "message": "Token is valid"
}
````

This `user` object has the same fields as the one from `/token`, plus `capabilities`.

<a id="verify-errors"></a>

### Errors

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Status</th><th scope="col">Code</th><th scope="col">When</th></tr></thead><tbody><tr><td>401</td><td><code>not_authenticated</code></td><td>No <code>Authorization: Bearer</code> header, so there is no current user. Message: <code>No valid token provided</code>.</td></tr><tr><td>401</td><td><code>invalid_token</code></td><td>The token is not a valid JWT for this site: malformed, wrong signature, expired, or signed by someone else. Message: <code>Invalid or expired JWT token</code>.</td></tr><tr><td>401</td><td><code>invalid_token_subject</code></td><td>The token has no usable <code>sub</code> claim.</td></tr><tr><td>401</td><td><code>invalid_token_user</code></td><td>The token’s user no longer exists.</td></tr><tr><td>401</td><td><code>token_revoked</code></td><td>Since 1.4.0, the user’s sessions were revoked account-wide or their password changed after this token was issued. Message: <code>Token has been revoked</code>.</td></tr><tr><td>500</td><td><code>jwt_secret_missing</code></td><td>No secret is configured.</td></tr></tbody></table></div>

Bodies checked with curl:

````jwt-example {"id":"ep-verify-401a","title":"No token, 401"}
{"code":"not_authenticated","message":"No valid token provided","data":{"status":401}}
````

````jwt-example {"id":"ep-verify-401b","title":"Bad token, 401"}
{"code":"invalid_token","message":"Invalid or expired JWT token","data":{"status":401}}
````

<a id="bearer"></a>

### Bearer tokens on other routes since 1.3.0

The plugin also authenticates access tokens on other WordPress REST routes, so WordPress treats the request as that user. For example, use the `ACCESS_TOKEN` obtained from `/token` to request the current user’s profile:

````jwt-example {"id":"ep-bearer-other-req","title":"Request: current user"}
curl -i "$BASE_URL/wp-json/wp/v2/users/me" \
  -H "Authorization: Bearer $ACCESS_TOKEN"
````

````jwt-example {"id":"ep-bearer-other-res","title":"Response, 200 (abbreviated; sample values)"}
{
  "id": 2,
  "name": "demo"
}
````

WordPress returns the user profile directly, without the plugin’s response envelope. Fields vary by site and permissions. If the access token has been revoked, the same request returns:

````jwt-example {"id":"ep-bearer-other-revoked","title":"Response, 401 (abbreviated)"}
{
  "code": "token_revoked",
  "message": "Token has been revoked",
  "data": { "status": 401 }
}
````

Sign in again to obtain a new token. The plugin only handles a token that looks like its own: HS256, `typ` `JWT`, and `iss` `wp-rest-auth-jwt`. Then:

*   A valid token authenticates the request.
*   A token with that shape but a bad signature, or an expired one, gets `401 invalid_token` on any route.
*   Since 1.4.0, a token whose `tgen` claim no longer matches the user’s stored token generation gets `401 token_revoked` on any route. This happens after every session is revoked or the password changes.
*   A token from another issuer is left alone, so another authentication plugin can handle it. If nothing authenticates the request, the route answers as it would without credentials (for example `401 rest_not_logged_in` on `/wp/v2/users/me`).

`/verify` itself is stricter: it reads the header and treats any Bearer token that is not valid for this site as `invalid_token`.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L398-L427">verify_token()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L457-L498">authenticate_bearer()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L438-L449">is_plugin_access_token()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/juanma-jwt-auth-pro.php#L231-L249">maybe_auth_bearer()</a></p>

</section>

<section>

<a id="logout"></a>

## POST `/jwt/v1/logout`

Revokes the refresh token in the cookie, if there is one, and deletes the cookie. It needs no body and no `Authorization` header, and it always answers 200, even when the request has no cookie.

Send the current refresh cookie and save the cookie deletion:

````jwt-example {"id":"ep-logout-req","title":"Request"}
curl -i -b cookies.txt -c cookies.txt -X POST "$BASE_URL/wp-json/jwt/v1/logout"
````

````jwt-example {"id":"ep-logout-res","title":"Response, 200"}
{
  "success": true,
  "data": [],
  "message": "Logout successful"
}
````

The response also sets `wp_jwt_refresh_token` with `Max-Age=0`, which removes the cookie in the browser.

After logout, `/refresh` with the old cookie returns `401 invalid_refresh_token`. An access token issued before the logout is not revoked: it stays valid until it expires. See [Refresh tokens and rotation](/docs/refresh-tokens-and-rotation/#access).

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L373-L396">logout()</a></p>

</section>

<section>

<a id="sessions"></a>

## Sessions routes since 1.3.0

A session is an active refresh token. These routes list sessions and revoke them. All three need an authenticated request, so send the `Authorization: Bearer` header. Without one they answer `401 rest_forbidden`. They do not use the success envelope. The concepts and the wp-admin screens are on [Sessions](/docs/sessions/).

<a id="sessions-list"></a>

### GET `/jwt/v1/sessions`

List sessions accessible to the authenticated user:

````jwt-example {"id":"ep-sessions-list-req","title":"Request"}
curl -i "$BASE_URL/wp-json/jwt/v1/sessions?page=1&per_page=20" \
  -H "Authorization: Bearer $ACCESS_TOKEN"
````

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Parameter</th><th scope="col">Notes</th></tr></thead><tbody><tr><td><code>user</code></td><td>A user ID. Without it, a user who can manage options sees every user’s sessions, and anyone else sees their own.</td></tr><tr><td><code>page</code></td><td>Page number, starting at 1.</td></tr><tr><td><code>per_page</code></td><td>Items per page. Default 20.</td></tr></tbody></table></div>

````jwt-example {"id":"ep-sessions-list","title":"Response, 200 (sample values)"}
{
  "items": [
    {
      "id": "144",
      "user_id": "2",
      "created_at": "1796821069",
      "expires_at": "1799413069",
      "ip_address": "203.0.113.7",
      "user_agent": "Mozilla/5.0 …"
    }
  ],
  "total": 2
}
````

`id` and `user_id` are strings, and `created_at` and `expires_at` are Unix timestamps in seconds, as strings. `total` counts all active sessions that match, not only the page. A session is active while it is not revoked and has not expired. The plugin does not record when a session was last used.

<a id="sessions-revoke-all"></a>

### DELETE `/jwt/v1/sessions`

Revokes every active session of the current user. With `?user=<id>` it revokes another user’s sessions, if you can edit users. Answers `204` with an empty body. Since 1.4.0, it also invalidates the user’s access tokens issued before the call: those requests return `401 token_revoked`. Return `false` from [`juanma_jwt_auth_pro_revoke_access_tokens`](/docs/hooks/#revoke-access-tokens) to keep them valid until they expire.

This revokes the current user's sessions and can invalidate the Bearer token used for the request. Log in again before making further authenticated requests.

````jwt-example {"id":"ep-sessions-all-req","title":"Request"}
curl -i -X DELETE "$BASE_URL/wp-json/jwt/v1/sessions" \
  -H "Authorization: Bearer $ACCESS_TOKEN"
````

<a id="sessions-revoke-one"></a>

### DELETE `/jwt/v1/sessions/<id>`

Revokes one session by its numeric ID, if it is yours or you can edit users. Answers `204` with an empty body.

Replace `144` with an `id` returned by `GET /sessions`:

````jwt-example {"id":"ep-sessions-one-req","title":"Request"}
curl -i -X DELETE "$BASE_URL/wp-json/jwt/v1/sessions/144" \
  -H "Authorization: Bearer $ACCESS_TOKEN"
````

<a id="sessions-permissions"></a>

### Who can do what

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Action</th><th scope="col">Allowed for</th></tr></thead><tbody><tr><td>List your own sessions</td><td>Any signed-in user.</td></tr><tr><td>List one other user’s sessions (<code>?user=</code>)</td><td>Users who can edit users or manage options.</td></tr><tr><td>List every user’s sessions</td><td>Users who can manage options.</td></tr><tr><td>Revoke your own sessions</td><td>Any signed-in user.</td></tr><tr><td>Revoke another user’s sessions</td><td>Users who can edit users.</td></tr></tbody></table></div>

<a id="sessions-errors"></a>

### Errors

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Status</th><th scope="col">Code</th><th scope="col">When</th></tr></thead><tbody><tr><td>401</td><td><code>rest_forbidden</code></td><td>The request is not authenticated.</td></tr><tr><td>403</td><td><code>jwt_session_forbidden</code></td><td>You may not list these sessions (<em>You cannot list these sessions.</em>), revoke this session (<em>You cannot revoke this session.</em>), or revoke these sessions (<em>You cannot revoke these sessions.</em>).</td></tr><tr><td>404</td><td><code>jwt_session_not_found</code></td><td>No active session has that ID: it does not exist, or it is already revoked. Message: <code>Session not found.</code>.</td></tr><tr><td>404</td><td><code>rest_no_route</code></td><td>The ID in <code>/sessions/&lt;id&gt;</code> is not a number.</td></tr></tbody></table></div>

````jwt-example {"id":"ep-sessions-403","title":"Not yours, 403"}
{"code":"jwt_session_forbidden","message":"You cannot revoke this session.","data":{"status":403}}
````

Revoking **one** session does not end an access token that was already issued: it stays valid until it expires. Checked with curl: a token still passed `/verify` after its single session was revoked. Revoking **every** session is different since 1.4.0: it invalidates the user’s access tokens issued before then, and they return `401 token_revoked`.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L45-L73">class-jwt-sessions.php</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L187-L213">rest_list()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-session-policy.php#L20-L66">class-jwt-session-policy.php</a></p>

</section>

<section>

<a id="email-otp"></a>

## Email sign-in codes

Email codes are off until **Settings → JuanMa JWT Auth Pro** enables them, or `JMJAP_EMAIL_OTP` is set in `wp-config.php`. The constant wins over the checkbox. A successful `POST /otp/verify` returns the same envelope and refresh cookie as `POST /token`. The plugin does not create accounts.

`POST /otp/request` takes `email`. A well-formed address gets `200` with `data.sent` set to `true` whether or not that address belongs to an allowed user, and also when the mailer fails. A code is emailed only when the address is allowed, and a failed send does not leave a usable code. A malformed address is `400 invalid_email`. Another request for the same address within 60 seconds is `429 email_otp_rate_limited`. The longer request and verify budgets are counted per address and client address, so one IP cannot lock that address out for a person connecting from somewhere else. The 60-second cooldown is still one bucket per address: one client can delay the next email by up to a minute. Five wrong guesses still invalidate the live code for everyone, because a code works once.

Accounts that can manage options, including administrators, are not allowed unless `juanma_jwt_auth_pro_email_otp_user_allowed` returns true. That keeps a mailbox compromise from skipping `wp-login.php` protections such as two-factor authentication.

`POST /otp/verify` takes `email` and `code`. The code is 6 digits by default (or 8) and lasts 10 minutes by default (1–15 minutes). It works once. Five wrong guesses invalidate it. A wrong, expired, missing, already used, or exhausted code is the same `401 invalid_otp`. An administrator who has not been opted in gets that same 401.

`JMJAP_DISABLE_PASSWORD_LOGIN`, or the matching checkbox, makes `POST /token` return `403 password_login_disabled` without reading the password. Passkeys, email codes, refresh, and session routes stay available. The WordPress login screen is not affected. The settings screen warns when password login is off and neither email codes nor passkeys are on, because an app would then have no way to sign in.

The repository guide [Email one-time codes](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/developer-docs/email-otp.md) has a minimal `fetch` client and the mail filters.

````jwt-example {"id":"ep-otp-req","title":"Request a code"}
curl -s -X POST "$BASE_URL/wp-json/jwt/v1/otp/request" \
  -H "Content-Type: application/json" \
  -d '{"email":"demo@example.com"}'
````

````jwt-example {"id":"ep-otp-verify","title":"Exchange the code"}
curl -i -c cookies.txt -X POST "$BASE_URL/wp-json/jwt/v1/otp/verify" \
  -H "Content-Type: application/json" \
  -d '{"email":"demo@example.com","code":"048215"}'
````

</section>

<section>

<a id="passkeys"></a>

## Passkeys

Passkeys are off until **Settings → JuanMa JWT Auth Pro** enables them. Registration requires a logged-in user. Authentication is public. A successful `POST /passkeys/login/verify` returns the same envelope and refresh cookie as `POST /token`.

Leave `username` out of `POST /passkeys/login/options` for a usernameless login. Send a username or email to bind the challenge to that account. The browser calls `navigator.credentials.create` and `navigator.credentials.get`. Binary fields in the JSON are unpadded base64url. The repository guide [Passkeys](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/developer-docs/passkeys.md) has a minimal client.

`GET /passkeys` lists the current user's passkeys. `PATCH /passkeys/&lt;id&gt;` renames one (`POST` is an alias). `DELETE /passkeys/&lt;id&gt;` revokes one. The same list, rename, and revoke actions are on the WordPress profile screen.

</section>

<section>

<a id="openapi"></a>

## OpenAPI spec

The plugin serves a machine-readable OpenAPI description of its API at `/wp-json/jwt/v1/openapi`. Retrieve it to inspect the available operations or use it with an OpenAPI-compatible tool. The command displays the HTTP headers and JSON description; it does not authenticate a user or exercise the authentication endpoints. The settings page also has an _API Documentation_ tab. This page is the reference for exact response bodies and error codes.

````jwt-example {"id":"ep-openapi-req","title":"Request"}
curl -i "$BASE_URL/wp-json/jwt/v1/openapi"
````

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-openapi-spec.php#L38-L45">class-openapi-spec.php</a>, <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/Response.php#L25-L80">Response envelope</a></p>

</section>
