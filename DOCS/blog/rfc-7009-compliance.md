---
{
  "title": "RFC 7009 compliance: OAuth 2.0 Token Revocation",
  "date": "2026-12-08",
  "description": "What logout and the 1.3.0 session revocation do, why an access token issued before keeps working until it expires, and how the plugin's logout differs from the RFC 7009 endpoint.",
  "category": "Security standards",
  "lead": "RFC 7009 lets a client tell the server that a token is no longer needed. JWT Auth Pro revokes refresh tokens in a database, which gives logout real effect on the refresh token, while an access token issued earlier stays valid until it expires.",
  "applies": "Applies to JuanMa JWT Auth Pro 1.3.0"
}
---

<ul class="post-meta" aria-label="Article details"><li>Code read at the <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/releases/tag/1.3.0">1.3.0</a> release</li><li><a href="https://www.rfc-editor.org/rfc/rfc7009.html">RFC 7009</a> (August 2013)</li><li>curl tests on a local Studio site with 1.3.0</li></ul>

<section>

<h2 id="what">What RFC 7009 is</h2>

[RFC 7009](https://www.rfc-editor.org/rfc/rfc7009.html), "OAuth 2.0 Token Revocation" (August 2013), defines an [HTTP endpoint at the authorization server](https://www.rfc-editor.org/rfc/rfc7009.html#section-2) where a client sends a token to invalidate it. The [request](https://www.rfc-editor.org/rfc/rfc7009.html#section-2.1) is a POST with the form-encoded parameters `token` and, optionally, `token_type_hint`. The [client authenticates itself](https://www.rfc-editor.org/rfc/rfc7009.html#section-2.1), the [connection must use TLS](https://www.rfc-editor.org/rfc/rfc7009.html#section-2), and the [server answers with HTTP 200](https://www.rfc-editor.org/rfc/rfc7009.html#section-2.2) both when the token was revoked and when the token was invalid.

Two sentences from [RFC 7009](https://www.rfc-editor.org/rfc/rfc7009.html) matter most. First, from [Section 2](https://www.rfc-editor.org/rfc/rfc7009.html#section-2): "Implementations MUST support the revocation of refresh tokens and SHOULD support the revocation of access tokens." Second, from the [security considerations](https://www.rfc-editor.org/rfc/rfc7009.html#section-5): "If the authorization server does not support access token revocation, access tokens will not be immediately invalidated when the corresponding refresh token is revoked."

</section>

<section>

<h2 id="why">Why revocation matters for WordPress</h2>

The access token is a signed JWT. The server checks the signature and the `exp` claim; it does not look anything up. That makes verification fast, and it also means the server cannot withdraw a token that it has already signed. The only way to make a logout or a compromised session stop working immediately would be to check a list of revoked tokens on every request.

The refresh token is different. It is an opaque random value, and the plugin stores a [hash of it](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Token/Hasher.php#L46-L48) in the [`wp_jwt_refresh_tokens` table](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/juanma-jwt-auth-pro.php#L302-L323), with an `is_revoked` column. [Every refresh looks that row up](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Token/RefreshTokenManager.php#L97-L123), so revoking the row takes effect at once. This is how the plugin gives logout meaning: once the refresh token is revoked, the app can no longer get new access tokens.

</section>

<section>

<h2 id="logout">Logout in 1.3.0</h2>

[`POST /wp-json/jwt/v1/logout`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L321-L337) reads the refresh token from the cookie, revokes it if present, deletes the cookie and always answers with success:

<div class="term"><div class="term-bar"><span class="title">plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php</span><button class="copy" type="button" data-copy="logout-code">Copy</button></div><pre id="logout-code">$refresh_token = Cookie::get( self::REFRESH_COOKIE_NAME, '' );&#10;&#10;if ( ! empty( $refresh_token ) ) {&#10;    $this-&gt;revoke_refresh_token( $refresh_token );&#10;}&#10;&#10;// Delete refresh token cookie with environment-aware path detection.&#10;wp_auth_jwt_delete_cookie( self::REFRESH_COOKIE_NAME );&#10;&#10;return wp_auth_jwt_success_response( array(), 'Logout successful' );</pre></div>

We ran the sequence on a local Studio site with plugin 1.3.0:

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="logout-curl">Copy</button></div><pre id="logout-curl"># log in; save the refresh cookie and the access token&#10;curl -s -c jar.txt -X POST http://localhost:8884/wp-json/jwt/v1/token \&#10;  -H 'Content-Type: application/json' \&#10;  -d '{"username":"demo","password":"demo-pass"}' &gt; login.json&#10;cp jar.txt before-logout.txt&#10;&#10;# log out&#10;curl -s -i -b jar.txt -c jar.txt -X POST http://localhost:8884/wp-json/jwt/v1/logout&#10;&#10;# try to refresh with the cookie saved before logout&#10;curl -s -b before-logout.txt -X POST http://localhost:8884/wp-json/jwt/v1/refresh&#10;&#10;# use the access token issued before logout&#10;curl -s -H "Authorization: Bearer $ACCESS_TOKEN" http://localhost:8884/wp-json/jwt/v1/verify</pre></div>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Check</th><th>Result on 1.3.0</th></tr></thead><tbody><tr><td>Logout response</td><td><span class="res ok">200</span> <code>{"success":true,"data":[],"message":"Logout successful"}</code>, and <code>Set-Cookie: wp_jwt_refresh_token=deleted</code> with <code>Max-Age=0</code>. Tested.</td></tr><tr><td>Refresh with the revoked refresh cookie</td><td><span class="res no">401</span> <code>invalid_refresh_token</code>. Tested.</td></tr><tr><td>Access token issued before logout</td><td><span class="res part">Still valid</span> <code>/jwt/v1/verify</code> returned <code>valid: true</code>, and <code>/wp/v2/users/me</code> returned 200. It stays valid until it expires, 1 hour by default. Tested.</td></tr><tr><td>Logout with no cookie at all</td><td><span class="res ok">200</span> "Logout successful". Tested.</td></tr></tbody></table></div>

<p class="doc-link">In the docs: <a href="/docs/endpoints/#logout">Logout reference</a></p>

</section>

<section>

<h2 id="compare">Compared with the RFC 7009 endpoint</h2>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>RFC 7009</th><th>JWT Auth Pro <code>/jwt/v1/logout</code></th></tr></thead><tbody><tr><td><a href="https://www.rfc-editor.org/rfc/rfc7009.html#section-2.1">The request carries the <code>token</code> to revoke, form-encoded, with an optional <code>token_type_hint</code></a></td><td>No token parameter. It revokes the refresh token found in the cookie of the request.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc7009.html#section-2.1">The client authenticates to the endpoint</a></td><td>No client authentication. The cookie is the only input.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc7009.html#section-2">MUST support refresh token revocation</a></td><td>Yes, the refresh token in the cookie is revoked in the database.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc7009.html#section-2">SHOULD support access token revocation</a></td><td>No. Access tokens are stateless and are not revoked.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc7009.html#section-2.2">Server responds 200 for success and for an invalid token</a></td><td>Always 200 "Logout successful", including when there is no cookie.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc7009.html#section-2">Requires TLS</a></td><td>Not enforced by the plugin. Use HTTPS in production. Since 1.3.0, a Site Health test and an admin notice warn when production or staging is served over plain HTTP.</td></tr></tbody></table></div>

So `/logout` achieves the goal of [RFC 7009](https://www.rfc-editor.org/rfc/rfc7009.html) for the refresh token of the current browser, but it is not an [RFC 7009 revocation endpoint](https://www.rfc-editor.org/rfc/rfc7009.html#section-2): you cannot hand it an arbitrary token, and it does not revoke access tokens.

</section>

<section>

<h2 id="sessions">Revoking other sessions (since 1.3.0)</h2>

Since 1.3.0, the plugin has a session layer, `class-jwt-sessions.php`:

*   A **Sessions** tab under Settings, JuanMa JWT Auth Pro, for users with `manage_options`. It lists active refresh sessions (user, created, expiry, IP address, user agent) and can revoke one, every session of a user, or a bulk selection. The table has a "Last used" column that reads "Not recorded": the plugin does not store when a session was last used.
*   A section on the user profile. A user can revoke their own sessions, and an account with `edit_users` can revoke another user's sessions from the user-edit screen.
*   [REST routes](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L48-L73) `GET /jwt/v1/sessions`, `DELETE /jwt/v1/sessions` and `DELETE /jwt/v1/sessions/{id}`. Listing every user's sessions needs `manage_options`; any other logged-in user gets their own. Revoking another user's session needs `edit_users`.
*   A `wp_set_password` hook that revokes all of a user's refresh sessions when their password changes, controlled by the filter [`juanma_jwt_auth_pro_revoke_sessions_on_password_change`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L165) (default true; return false to keep the sessions). [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700.html), [Section 4.14.2](https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14.2), says servers "MAY revoke refresh tokens automatically in case of a security event, such as password change".

<div class="callout"><span class="label">The limit, stated in the code</span><p>The <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L5-L6">header comment of <code>class-jwt-sessions.php</code></a> says: "Revoking a session invalidates its refresh token. An access token that was already issued stays valid until it expires."</p></div>

We tried the routes with curl on 1.3.0, with a subscriber (`demo`) and an administrator:

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="sessions-curl">Copy</button></div><pre id="sessions-curl"># list: an administrator sees every user's sessions, a subscriber only their own&#10;curl -s -H "Authorization: Bearer $ADMIN_TOKEN" http://localhost:8884/wp-json/jwt/v1/sessions&#10;&#10;# revoke one session by id (204 No Content)&#10;curl -s -i -X DELETE -H "Authorization: Bearer $TOKEN" http://localhost:8884/wp-json/jwt/v1/sessions/66&#10;&#10;# the refresh cookie of that session no longer works&#10;curl -s -b jar1.txt -X POST http://localhost:8884/wp-json/jwt/v1/refresh</pre></div>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Check</th><th>Result on 1.3.0</th></tr></thead><tbody><tr><td>Administrator lists sessions</td><td><span class="res ok">200</span> Items with <code>id</code>, <code>user_id</code>, <code>created_at</code>, <code>expires_at</code>, <code>ip_address</code> and <code>user_agent</code>. There is no last-used field. Tested.</td></tr><tr><td>Subscriber lists sessions</td><td><span class="res ok">200</span> Only their own sessions. With <code>?user=</code> set to an administrator: <span class="res no">403</span> <code>jwt_session_forbidden</code>. Tested.</td></tr><tr><td>Subscriber revokes their own session</td><td><span class="res ok">204</span>. Refresh with that session's cookie: <span class="res no">401</span> <code>invalid_refresh_token</code>. Tested.</td></tr><tr><td>Access token issued before the revocation</td><td><span class="res part">Still valid</span> <code>/jwt/v1/verify</code> and <code>/wp/v2/users/me</code> returned 200. Tested.</td></tr><tr><td>Subscriber revokes an administrator's session</td><td><span class="res no">403</span> <code>jwt_session_forbidden</code>. Tested.</td></tr><tr><td>Administrator revokes a subscriber's session</td><td><span class="res ok">204</span>. Refresh with that cookie: <span class="res no">401</span>. Tested.</td></tr><tr><td>Password change (<code>wp user update --user_pass</code>)</td><td>Refresh with the cookie from before: <span class="res no">401</span> <code>invalid_refresh_token</code>. The access token issued before still returned 200. Tested.</td></tr></tbody></table></div>

<p class="doc-link">In the docs: <a href="/docs/sessions/">Sessions reference</a> · <a href="/docs/endpoints/#sessions">Sessions routes</a></p>

</section>

<section>

<h2 id="access">The access token after revocation</h2>

[RFC 7009](https://www.rfc-editor.org/rfc/rfc7009.html), [Section 1](https://www.rfc-editor.org/rfc/rfc7009.html#section-1), says a revocation request "will invalidate the actual token and, if applicable, other tokens based on the same authorization grant". [Section 2](https://www.rfc-editor.org/rfc/rfc7009.html#section-2) says implementations "MUST support the revocation of refresh tokens and SHOULD support the revocation of access tokens". In 1.3.0, the plugin revokes refresh tokens and does not revoke access tokens, so the sentence from its [security considerations](https://www.rfc-editor.org/rfc/rfc7009.html#section-5) applies: access tokens stay valid until they expire.

What you can do about it:

*   **Keep the access token lifetime short.** The default is 3600 seconds. Set it in the plugin settings, or with the `JMJAP_ACCESS_TTL` constant, which [takes priority over the saved value](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L665-L670). Lower it if your app can refresh often and you need revocation to bite sooner.
*   **Clear the access token on the client at logout.** Your app should drop the in-memory token when it calls logout. That does not stop someone who copied it, but it stops your own app from using it.

<p class="doc-link">In the docs: <a href="/docs/refresh-tokens-and-rotation/#access">Refresh tokens and rotation</a></p>

</section>

<section>

<h2 id="summary">Summary</h2>

*   In 1.3.0, logout revokes the refresh token in the cookie and deletes the cookie. 
    
    <span class="res ok">Tested</span>
    
*   The access token issued before logout keeps working until it expires. 
    
    <span class="res ok">Tested</span>
    
*   There is no [RFC 7009-style endpoint](https://www.rfc-editor.org/rfc/rfc7009.html#section-2.1) that takes a token parameter. The plugin has a logout endpoint.
*   Since 1.3.0, refresh sessions can also be revoked from the Sessions screen, over REST, and automatically on a password change. Access tokens already issued still live until they expire. 
    
    <span class="res ok">Tested</span>
    

For the wider picture, see [Modern JWT security best practices in WordPress](/blog/modern-jwt-security-best-practices/) and [the RFC 9700 guide](/blog/rfc-9700-compliance/).

<div class="next-prev"><a href="/blog/rfc-9700-compliance/"><small>Previous</small>RFC 9700 compliance: OAuth 2.0 Security Best Current Practice</a> <a class="r" href="/blog/modern-jwt-security-best-practices/"><small>Overview</small>Modern JWT security best practices in WordPress</a></div>

</section>
