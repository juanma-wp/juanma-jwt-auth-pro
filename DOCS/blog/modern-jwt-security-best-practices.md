---
{
  "title": "Modern JWT security best practices in WordPress",
  "date": "2026-12-02",
  "description": "Short-lived access tokens, refresh tokens in HttpOnly cookies, rotation and revocation: which standard each practice comes from, which threat it addresses, and what the plugin does.",
  "category": "Security",
  "lead": "JuanMa JWT Auth Pro describes itself as using modern security best practices with short-lived access tokens and secure refresh tokens, unlike setups that keep long-lived tokens where scripts can read them. Those practices are short-lived access tokens, a refresh token in an HttpOnly cookie, refresh token rotation and revocation.",
  "applies": "Applies to JuanMa JWT Auth Pro 1.3.0"
}
---

<ul class="post-meta" aria-label="Article details"><li>Code read at the <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/releases/tag/1.3.0">1.3.0</a> release</li><li>Standards: <a href="https://www.rfc-editor.org/rfc/rfc9700.html">RFC 9700</a>, <a href="https://www.rfc-editor.org/rfc/rfc7009.html">RFC 7009</a>, <a href="https://www.rfc-editor.org/rfc/rfc10017.html">RFC 10017</a>, <a href="https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html#the-localstorage-api">OWASP</a></li></ul>

<section>

<h2 id="claim">The claim</h2>

The claim has two halves. The first is about **lifetimes**: an access token that is valid for a long time is useful to anyone who steals it for the whole of that time. The second is about **storage**: a token that JavaScript can read can be copied by any script that runs on the page.

The plugin's design answers both with two tokens that have different jobs:

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Token</th><th>Default lifetime</th><th>Where it lives</th><th>Used for</th></tr></thead><tbody><tr><td>Access token (a JWT)</td><td>1 hour (<a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L665-L670">3600 seconds</a> unless you change it)</td><td>Returned in the login and refresh response, at <code>data.access_token</code>. Your app decides where to keep it.</td><td>Sent with each REST API request in the <code>Authorization: Bearer</code> header</td></tr><tr><td>Refresh token (an opaque random value)</td><td>30 days (<a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L679-L684">2592000 seconds</a> unless you change it)</td><td>The <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L41"><code>wp_jwt_refresh_token</code></a> cookie, marked <a href="https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie#httponly"><code>HttpOnly</code></a>, so JavaScript cannot read it</td><td>Sent by the browser to <code>/jwt/v1/refresh</code> to get a new access token</td></tr></tbody></table></div>

The pattern it replaces is the "basic JWT" pattern: one token, valid for a long time (often a day or more), stored in `localStorage` or `sessionStorage`.

</section>

<section>

<h2 id="practices">The practices, one by one</h2>

<h3 id="short-access">1. Short-lived access tokens</h3>

**Threat.** A stolen access token works until it expires. The shorter the lifetime, the shorter the window in which a thief can use it.

**Standard.** [RFC 9700 does not set a number of minutes](https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14). It explains the idea in [Section 4.14](https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14): refresh tokens "allow the authorization server to issue access tokens with a short lifetime and reduced scope, thus reducing the potential impact of access token leakage." [RFC 10017](https://www.rfc-editor.org/rfc/rfc10017.html), the best current practice for browser-based applications, says in [Section 5.1.1](https://www.rfc-editor.org/rfc/rfc10017.html#section-5.1.1) that "the recommended defensive strategy to decrease the risk associated with compromised access tokens is to reduce the scope and lifetime of the token."

**In the plugin.** The default is 3600 seconds. Set it in the plugin settings, or with the `JMJAP_ACCESS_TTL` constant in `wp-config.php`, which [wins over the saved value](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L665-L670) (since 1.3.0, a value saved in the settings applies when the constant is not defined). The token is [signed with HS256](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/JWT/Encoder.php#L18) and [carries `iss`, `sub`, `iat`, `exp`, `jti`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L153-L159) and [`roles`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L201-L203). When we logged in on a local site with 1.3.0, `expires_in` was 3600 and `exp` minus `iat` was 3600.

<p class="doc-link">In the docs: <a href="/docs/configuration/">Settings and constants</a> · <a href="/docs/endpoints/#token">Login reference</a></p>

<h3 id="httponly">2. The refresh token in an HttpOnly cookie</h3>

**Threat.** Cross-site scripting (XSS). A script injected into your app can read anything JavaScript can read.

**Standard.** The [OWASP Session Management Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html#the-localstorage-api) says: "Do not store authentication tokens, session IDs, JWTs, refresh tokens, or any credential in `localStorage` or `sessionStorage`", because those APIs are readable by any JavaScript in the origin, and recommends `HttpOnly` cookies or a backend-for-frontend. [RFC 10017](https://www.rfc-editor.org/rfc/rfc10017.html), [Section 8.5](https://www.rfc-editor.org/rfc/rfc10017.html#section-8.5), says `localStorage` "does not protect against unauthorized access from malicious JavaScript".

**In the plugin.** The refresh token is only ever sent as a [cookie](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/helpers.php#L208-L255) with [`HttpOnly`](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie#httponly). The [login response body](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L224-L229) does not contain it. Its cookie attributes (`Secure`, `SameSite`, `Path`) depend on the environment and on HTTPS, which the [HTTPS decision matrix](/blog/frontend-wordpress-http-https/) covers in detail.

<div class="callout key"><span class="label">What HttpOnly does not do</span><p><a href="https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie#httponly">HttpOnly</a> stops a script from <em>reading</em> the refresh token. It does not stop a script from <em>using</em> it: a script on a page that is allowed to send the cookie can call <code>/jwt/v1/refresh</code> with <code>credentials: 'include'</code> and read the new access token from the response. And the access token itself is in your app's memory, where a script that runs on the page can reach it. Short lifetimes limit how long that access token is useful. They do not make the page immune while it is compromised. Preventing XSS in the first place (output encoding, Content Security Policy) is still the first line of defence.</p></div>

<p class="doc-link">In the docs: <a href="/docs/cookies/">Cookie reference</a></p>

<h3 id="rotation">3. Refresh token rotation</h3>

**Threat.** A stolen refresh token is worse than a stolen access token, because it can mint new access tokens for as long as it is valid.

**Standard.** [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700.html), [Section 2.2.2](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.2.2): "Refresh tokens for public clients MUST be sender-constrained or use refresh token rotation as described in Section 4.14." [Section 4.14.2](https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14.2) describes rotation: a new refresh token is issued with every refresh, the previous one is invalidated, and if a compromised token is used by both the attacker and the legitimate client, one of them presents an invalidated token, which informs the server of the breach. In that case "the authorization server ... will revoke the active refresh token."

**In the plugin.** In 1.3.0, rotation is on by default and can be turned off with the filter [`juanma_jwt_auth_pro_rotate_refresh_token`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L289). Each refresh [revokes the old refresh token in the database and stores a new one](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Token/RefreshTokenManager.php#L237-L251). We tested it on 1.3.0: after a refresh, replaying the previous refresh cookie returned `401 invalid_refresh_token`. As of 1.3.0, the plugin does **not** do the second half of the recommendation: when an old, rotated token is presented again, it is rejected, but the current refresh token of that session stays valid. So rotation limits the lifetime of a stolen copy, but it does not alert anyone or end the session. [The RFC 9700 guide](/blog/rfc-9700-compliance/) has the details.

<p class="doc-link">In the docs: <a href="/docs/refresh-tokens-and-rotation/#rotation">Rotation</a> · <a href="/docs/hooks/">Hooks and filters</a></p>

<h3 id="revocation">4. Revocation</h3>

**Threat.** A user logs out, or a session is compromised, and the refresh token is still valid somewhere.

**Standard.** [RFC 7009](https://www.rfc-editor.org/rfc/rfc7009.html) defines a revocation endpoint so clients can tell the server a token is no longer needed. [Section 2 says](https://www.rfc-editor.org/rfc/rfc7009.html#section-2) implementations "MUST support the revocation of refresh tokens and SHOULD support the revocation of access tokens."

**In the plugin.** Refresh tokens are stored as an [HMAC-SHA256 hash](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Token/Hasher.php#L46-L48) in the [`wp_jwt_refresh_tokens` table](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/juanma-jwt-auth-pro.php#L302-L323) with an `is_revoked` flag, and [every validation checks that flag](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Token/RefreshTokenManager.php#L97-L123). [`POST /jwt/v1/logout`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L321-L337) revokes the refresh token in the cookie and deletes the cookie. We confirmed with curl on 1.3.0 that refreshing with the revoked cookie afterwards returns `401 invalid_refresh_token`. The access token issued before logout kept working until it expired.

Since 1.3.0 there are more ways to revoke: a Sessions screen under Settings, JuanMa JWT Auth Pro, a section on the user profile, `GET` and `DELETE` routes under `/jwt/v1/sessions`, and an automatic revocation of the user's refresh sessions when their password changes. We tried the routes and the password change with curl on 1.3.0; each ended the refresh token and left an access token that was already issued valid until it expired. The plugin does not store when a session was last used. [The RFC 7009 guide](/blog/rfc-7009-compliance/) has the results and explains how this differs from the RFC.

<p class="doc-link">In the docs: <a href="/docs/sessions/">Sessions reference</a></p>

<h3 id="https">5. HTTPS</h3>

**Threat.** Tokens and passwords read or modified in transit.

**Standard.** [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700.html), [Section 2.6](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.6), recommends end-to-end TLS between client and resource server. [RFC 7009 requires HTTPS](https://www.rfc-editor.org/rfc/rfc7009.html#section-2) for its revocation endpoint.

**In the plugin.** In 1.3.0, the plugin does not force HTTPS. It sets the cookie's [`Secure`](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie#secure) flag depending on the environment: [always in production and staging](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L178-L209), and [following `is_ssl()` in development](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L661-L667). Since 1.3.0, a [Site Health test](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-transport-health.php#L80) and an [admin notice](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-transport-health.php#L50) warn when production or staging is served over plain HTTP, because browsers drop that `Secure` cookie there. Serve production over HTTPS. The [Studio guide](/blog/jwt-auth-pro-with-wordpress-studio/) and the [wp-env guide](/blog/jwt-auth-pro-with-wp-env/) show how to get HTTPS locally.

<p class="doc-link">In the docs: <a href="/docs/cookies/#https">Cookies and HTTPS</a></p>

</section>

<section>

<h2 id="comparison">Compared with the long-lived token pattern</h2>

The column "Long-lived token in script-readable storage" describes a design in which a single JWT is issued with a long lifetime and kept in browser storage that scripts can read.

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Question</th><th>Long-lived token in script-readable storage</th><th>JWT Auth Pro</th></tr></thead><tbody><tr><td>How long is a stolen token useful?</td><td>Until the long expiry</td><td>Access token: 1 hour by default. Refresh token: cannot be read by scripts.</td></tr><tr><td>Can injected JavaScript copy the long-lived credential?</td><td>Yes, if it is in <code>localStorage</code> or <code>sessionStorage</code></td><td>No for the refresh token (HttpOnly). The access token in memory is still reachable while the page is compromised.</td></tr><tr><td>Can the server end a session?</td><td>A stateless JWT cannot be withdrawn before it expires, unless the server keeps a list</td><td>The refresh token can be revoked: at logout, from the Sessions screen, over REST, or when the password changes. The access token still lives until it expires.</td></tr><tr><td>Is reuse of an old refresh token rejected?</td><td>Not applicable if there is no refresh token</td><td>Yes, through rotation</td></tr></tbody></table></div>

</section>

<section>

<h2 id="honest">Where to be careful</h2>

*   **The access token is a bearer token.** Anyone who has it can use it until it expires. As of 1.3.0, the plugin does not bind it to a sender, which is what [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700.html), [Section 2.2.1](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.2.1), recommends as an option (mutual TLS or DPoP).
*   **Logout ends the refresh token, not the access token.** Tested on 1.3.0: after logout, the access token from before still passed `/jwt/v1/verify`.
*   **The login endpoint takes a username and password** from your app, which is the shape of the OAuth resource owner password credentials grant. [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700.html), [Section 2.4](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.4), says that grant "MUST NOT be used" for OAuth deployments. The plugin is a first-party login for your own WordPress, not a third-party authorization server, but the same caution applies: the app sees the password.

</section>

<section>

<h2 id="guides">The two standards in depth</h2>

*   [RFC 9700 compliance: OAuth 2.0 Security Best Current Practice](/blog/rfc-9700-compliance/)
*   [RFC 7009 compliance: OAuth 2.0 Token Revocation](/blog/rfc-7009-compliance/)

</section>
