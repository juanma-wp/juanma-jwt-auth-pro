<section>

<a id="shape"></a>

## Error body

Errors are standard WordPress REST errors. There is no `success` field and no `data.code`:

````jwt-example {"id":"err-shape","title":"Error body"}
{
  "code": "invalid_refresh_token",
  "message": "Invalid or expired refresh token",
  "data": { "status": 401 }
}
````

Match on `code`, not on `message`. `data.status` repeats the HTTP status. `POST /refresh` can add `data.hint`. Successful responses use a [different envelope](/docs/endpoints/#responses).

</section>

<section>

<a id="token"></a>

## POST /token

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Status</th><th scope="col">Code</th><th scope="col">Message</th><th scope="col">Cause</th></tr></thead><tbody><tr><td>400</td><td><code>rest_missing_callback_param</code></td><td>from WordPress</td><td><code>username</code> or <code>password</code> left out.</td></tr><tr><td>400</td><td><code>missing_credentials</code></td><td>Username and password are required</td><td>Either field is an empty string.</td></tr><tr><td>403</td><td><code>invalid_credentials</code></td><td>Invalid username or password</td><td>Wrong credentials, or an application password. See <a href="/docs/credentials/">Credentials</a>.</td></tr><tr><td>403</td><td><code>password_login_disabled</code></td><td>Password sign-in is disabled. Sign in with an email code or a passkey.</td><td>Password login on this route is turned off. The password is not checked. See <a href="/docs/endpoints/#email-otp">Email sign-in codes</a>.</td></tr></tbody></table></div>

</section>

<section>

<a id="otp"></a>

## POST /otp/request and POST /otp/verify

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Status</th><th scope="col">Code</th><th scope="col">Message</th><th scope="col">Cause</th></tr></thead><tbody><tr><td>400</td><td><code>invalid_email</code></td><td>A valid email address is required</td><td>The address is missing or not a single email. Returned by both routes.</td></tr><tr><td>400</td><td><code>rest_missing_callback_param</code></td><td>from WordPress</td><td><code>email</code> left out of a request, or <code>email</code> or <code>code</code> left out of a verify.</td></tr><tr><td>401</td><td><code>invalid_otp</code></td><td>That code is invalid or has expired</td><td>Verify only. The code is wrong, expired, missing, already used, or used up after five failures. Unknown and disallowed addresses get this same body.</td></tr><tr><td>403</td><td><code>email_otp_disabled</code></td><td>Email sign-in is disabled</td><td>The feature is off. Returned for every address.</td></tr><tr><td>429</td><td><code>email_otp_rate_limited</code></td><td>Too many email sign-in attempts. Try again later.</td><td>The 60-second resend cooldown for that address, the per-IP limit, or the limit for that address from this client address.</td></tr><tr><td>500</td><td><code>email_otp_not_configured</code></td><td>Email sign-in is not configured</td><td>No signing secret, so a code cannot be stored. A mail failure is still <code>200</code> and does not leave a usable code.</td></tr></tbody></table></div>

A request that is accepted answers `200` with `data.sent` true. That body does not mean the address has an account, and it is the same body when the mailer fails.

</section>

<section>

<a id="refresh"></a>

## POST /refresh

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Status</th><th scope="col">Code</th><th scope="col">Message</th><th scope="col">Cause</th></tr></thead><tbody><tr><td>401</td><td><a id="missing_refresh_token"></a><code>missing_refresh_token</code></td><td>Refresh token not found, plus a hint when one applies</td><td>No refresh cookie on the request.</td></tr><tr><td>401</td><td><a id="invalid_refresh_token"></a><code>invalid_refresh_token</code></td><td>Invalid or expired refresh token</td><td>The token is unknown, expired or revoked, including one that was already rotated.</td></tr><tr><td>401</td><td><code>invalid_user</code></td><td>User not found</td><td>The token’s user was deleted.</td></tr><tr><td>500</td><td><code>configuration_error</code></td><td>JWT authentication is not properly configured</td><td>The plugin’s refresh-token storage is not available.</td></tr></tbody></table></div>

<a id="missing-refresh-cause"></a>

### Fixing missing\_refresh\_token

The request reached the plugin without the cookie. The login worked, so the browser either dropped the cookie or is not sending it back. Check, in this order:

1.  **The call has `credentials: 'include'`**, on `/token` and on `/refresh`.
2.  **The site is on HTTPS in production.** The cookie is `Secure`, and browsers drop it on HTTP. See [Cookies: HTTPS](/docs/cookies/#https). Behind a proxy, WordPress may think it is on HTTP: see [forwarded HTTPS](/docs/hooks/#forwarded-https).
3.  **The front end is on another origin.** Its origin must be on the [CORS allow-list](/docs/cors/), and both sides need HTTPS: see [cross-site requests](/docs/cookies/#cross-site).
4.  **The site uses plain permalinks** in production. The cookie path may not cover `/?rest_route=`: see [Path and permalinks](/docs/cookies/#path).
5.  **Read `data.hint`.** It names the likeliest cause for this request.

The [HTTP and HTTPS guide](/blog/frontend-wordpress-http-https/#reproduce) shows how to reproduce each case.

</section>

<section>

<a id="verify"></a>

## GET /verify and bearer tokens

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Status</th><th scope="col">Code</th><th scope="col">Message</th><th scope="col">Cause</th></tr></thead><tbody><tr><td>401</td><td><code>not_authenticated</code></td><td>No valid token provided</td><td>No bearer token, so no current user.</td></tr><tr><td>401</td><td><code>invalid_token</code></td><td>Invalid or expired JWT token</td><td>Malformed, wrongly signed, expired or foreign token. Also returned on any route for a token that has this plugin’s shape but fails the checks.</td></tr><tr><td>401</td><td><code>invalid_token_subject</code></td><td>Invalid token subject</td><td>No usable <code>sub</code> claim.</td></tr><tr><td>401</td><td><code>invalid_token_user</code></td><td>User not found</td><td>The token’s user was deleted.</td></tr><tr><td>401</td><td><a id="token_revoked"></a><code>token_revoked</code></td><td>Token has been revoked</td><td>Since 1.4.0, the user’s sessions were revoked account-wide or their password changed after this access token was issued.</td></tr><tr><td>500</td><td><code>jwt_secret_missing</code></td><td>JWT secret not configured</td><td>No secret. See <a href="/docs/configuration/#secret">Settings and constants</a>.</td></tr></tbody></table></div>

`invalid_token` with a token that worked earlier usually means it expired (call `/refresh`) or the secret changed. Details on [GET /verify](/docs/endpoints/#verify).

<a id="token-revoked"></a>

### Handling token\_revoked

`token_revoked` means the token itself is no longer accepted, not just that its refresh session ended. Discard the access token, stop retrying, and send the user to sign in again. Refreshing does not help: the refresh tokens were revoked too, so `POST /refresh` returns `401 invalid_refresh_token`.

This happens after an account-wide revocation: `DELETE /jwt/v1/sessions`, the Sessions screen’s bulk revoke, the user profile action, or a password change. Revoking one session and logout do not produce it. Tokens issued before updating to 1.4.0 have no `tgen` claim and remain valid until the user’s first account-wide revocation. Sites that return `false` from `juanma_jwt_auth_pro_revoke_access_tokens` keep the old behaviour.

</section>

<section>

<a id="sessions"></a>

## Sessions routes

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Status</th><th scope="col">Code</th><th scope="col">Message</th><th scope="col">Cause</th></tr></thead><tbody><tr><td>401</td><td><code>rest_forbidden</code></td><td>Sorry, you are not allowed to do that.</td><td>No authenticated user.</td></tr><tr><td>401</td><td><code>token_revoked</code></td><td>Token has been revoked</td><td>Since 1.4.0, the bearer token was invalidated by an account-wide revocation or password change. Sign in again.</td></tr><tr><td>403</td><td><code>jwt_session_forbidden</code></td><td>You cannot list these sessions. / You cannot revoke this session. / You cannot revoke these sessions.</td><td>The signed-in user is not allowed: see <a href="/docs/endpoints/#sessions-permissions">Who can do what</a>.</td></tr><tr><td>404</td><td><code>jwt_session_not_found</code></td><td>Session not found.</td><td>No active session has that ID (it never existed, or it is already revoked).</td></tr><tr><td>404</td><td><code>rest_no_route</code></td><td>No route was found matching the URL and request method.</td><td>The session ID is not a number.</td></tr></tbody></table></div>

</section>

<section>

<a id="troubleshooting"></a>

## Troubleshooting

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Symptom</th><th scope="col">Look at</th></tr></thead><tbody><tr><td><code>TypeError: Failed to fetch</code> from a browser on another origin</td><td><a href="/docs/cors/">CORS allow-list</a></td></tr><tr><td>Login works, <code>/refresh</code> returns 401 after a reload</td><td><a href="#missing_refresh_token">missing_refresh_token</a></td></tr><tr><td><code>403 invalid_credentials</code> with the right password</td><td><a href="/docs/credentials/">Application passwords</a> are rejected. Use the normal password.</td></tr><tr><td>Tokens are rejected after changing the secret</td><td><a href="/docs/configuration/#secret">Secret</a>: log in again.</td></tr><tr><td>A request returns <code>401 token_revoked</code></td><td><a href="#token_revoked">Account-wide revocation or password change</a>: sign in again; refresh will fail too.</td></tr><tr><td>A single revoked session still calls the API</td><td>Expected: revoking one session leaves its access token valid until it expires. See <a href="/docs/refresh-tokens-and-rotation/#access">the access token after revocation</a>.</td></tr></tbody></table></div>

</section>
