---
{
  "title": "RFC 9700 compliance: OAuth 2.0 Security Best Current Practice",
  "date": "2026-12-05",
  "description": "Which parts of RFC 9700 apply to a JWT refresh-token flow in WordPress, and what the plugin does for each, checked against the code.",
  "category": "Security standards",
  "lead": "RFC 9700 is the IETF's best current practice for OAuth 2.0 security. JWT Auth Pro is not a full OAuth server, so only some of the document applies.",
  "applies": "Applies to JuanMa JWT Auth Pro 1.3.0"
}
---

<ul class="post-meta" aria-label="Article details"><li>Code read at the <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/releases/tag/1.3.0">1.3.0</a> release</li><li><a href="https://www.rfc-editor.org/rfc/rfc9700.html">RFC 9700</a> (January 2025, BCP 240)</li><li>curl tests on a local Studio site with 1.3.0</li></ul>

<section>

<h2 id="what">What RFC 9700 is</h2>

[RFC 9700](https://www.rfc-editor.org/rfc/rfc9700.html), "Best Current Practice for OAuth 2.0 Security" (January 2025, BCP 240), updates and extends the threat model and security advice of [RFC 6749](https://www.rfc-editor.org/rfc/rfc6749.html), [RFC 6750](https://www.rfc-editor.org/rfc/rfc6750.html) and [RFC 6819](https://www.rfc-editor.org/rfc/rfc6819.html). It is written for OAuth deployments: an authorization server, clients, redirect-based flows, and resource servers.

JWT Auth Pro is a login for your own WordPress REST API. Your app sends a username and password to [`POST /wp-json/jwt/v1/token`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L76-L82), gets an access token in `data.access_token`, and gets a refresh token in the `wp_jwt_refresh_token` cookie. There is no authorization code, no redirect and no separate client registration. So the parts of [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700.html) about [redirect-based flows](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.1) are not applicable, and the parts about tokens and refresh tokens are.

</section>

<section>

<h2 id="applies">Which parts apply</h2>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>RFC 9700 section</th><th>Topic</th><th>Applies to JWT Auth Pro?</th></tr></thead><tbody><tr><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.1">2.1</a></td><td>Redirect-based flows, authorization code and implicit grants</td><td>No. There are no redirects or authorization codes.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.2.1">2.2.1</a></td><td>Sender-constrained access tokens</td><td>Partly. Relevant as a mitigation for stolen access tokens; as of 1.3.0, the plugin does not implement sender constraining.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.2.2">2.2.2</a> and <a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14">4.14</a></td><td>Refresh token replay prevention and protection</td><td>Yes. This is the core of the plugin's refresh design.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.3">2.3</a></td><td>Access token privilege restriction</td><td>Partly.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.4">2.4</a></td><td>Resource owner password credentials grant</td><td>Yes, as a caution: the login endpoint takes a username and password.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.5">2.5</a></td><td>Client authentication</td><td>No. There is no OAuth client to authenticate.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-4.1">4.1</a> to <a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-4.8">4.8</a></td><td>Redirect URI validation, mix-up, code injection, PKCE downgrade</td><td>No.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-4.10">4.10</a></td><td>Misuse of stolen access tokens</td><td>Partly.</td></tr><tr><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.6">2.6</a> and <a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-4.13">4.13</a></td><td>TLS</td><td>Yes, in the sense that production must be served over HTTPS.</td></tr></tbody></table></div>

</section>

<section>

<h2 id="refresh">Refresh token protection (Sections 2.2.2 and 4.14)</h2>

[Section 2.2.2](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.2.2) says refresh tokens for public clients "MUST be sender-constrained or use refresh token rotation as described in Section 4.14." A browser app cannot keep a secret, so it is a [public client](https://www.rfc-editor.org/rfc/rfc6749.html#section-2.1) in this sense. [Section 4.14.2](https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14.2) describes rotation: the server issues a new refresh token with every refresh response and invalidates the previous one, and if an invalidated token is presented, the server revokes the active refresh token.

### What the code does

In `refresh_access_token()`, rotation is guarded by a filter that defaults to true:

<div class="term"><div class="term-bar"><span class="title">plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php (simplified)</span><button class="copy" type="button" data-copy="rot-code">Copy</button></div><pre id="rot-code">// Optionally rotate refresh token for better security.&#10;if ( apply_filters( 'juanma_jwt_auth_pro_rotate_refresh_token', true ) ) {&#10;    $new_refresh_token = wp_auth_jwt_generate_token( 64 );&#10;    $refresh_expires   = $now + $this-&gt;refresh_ttl();&#10;&#10;    // Rotate refresh token (revoke old, create new).&#10;    $this-&gt;rotate_refresh_token( $refresh_token, $new_refresh_token, (int) $user-&gt;ID, $refresh_expires );&#10;    wp_auth_jwt_set_cookie( self::REFRESH_COOKIE_NAME, $new_refresh_token, $refresh_expires );&#10;}</pre></div>

The toolkit's [`RefreshTokenManager::rotate()`](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Token/RefreshTokenManager.php#L237-L251) revokes the old row and inserts a new one. [Validation](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Token/RefreshTokenManager.php#L97-L123) looks up the hash and requires `is_revoked = 0` and an unexpired row, and the toolkit's comment says validation is deliberately not cached so that revocation takes effect immediately.

### What we ran

Against a local Studio site with plugin 1.3.0:

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="rot-curl">Copy</button></div><pre id="rot-curl"># 1. log in, keep the refresh cookie&#10;curl -s -c jar.txt -X POST http://localhost:8884/wp-json/jwt/v1/token \&#10;  -H 'Content-Type: application/json' \&#10;  -d '{"username":"demo","password":"demo-pass"}'&#10;cp jar.txt old.txt&#10;&#10;# 2. refresh: the cookie is replaced by a new one&#10;curl -s -b jar.txt -c jar.txt -X POST http://localhost:8884/wp-json/jwt/v1/refresh&#10;&#10;# 3. replay the cookie saved before the refresh&#10;curl -s -b old.txt -X POST http://localhost:8884/wp-json/jwt/v1/refresh&#10;# -&gt; {"code":"invalid_refresh_token", ...}  HTTP 401&#10;&#10;# 4. use the current cookie&#10;curl -s -b jar.txt -X POST http://localhost:8884/wp-json/jwt/v1/refresh&#10;# -&gt; HTTP 200</pre></div>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Step</th><th>Result</th></tr></thead><tbody><tr><td>Replay the refresh token from before the rotation</td><td><span class="res no">401</span> <code>invalid_refresh_token</code>. Tested.</td></tr><tr><td>Use the current refresh token after that replay</td><td><span class="res ok">200</span>. The current token was not revoked. Tested.</td></tr></tbody></table></div>

**Verdict.** In 1.3.0, the plugin rotates refresh tokens and rejects reuse of a rotated token. It does not detect the reuse as a sign of theft and does not revoke the active token of that session, which is the breach-response part of [Section 4.14.2](https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14.2). Rotation here shortens the useful life of a stolen copy; it is not an alarm.

There is another limit, described in [RFC 10017](https://www.rfc-editor.org/rfc/rfc10017.html), [Section 5.1.2 (persistent token theft)](https://www.rfc-editor.org/rfc/rfc10017.html#section-5.1.2): if the attacker keeps stealing the tokens on a continuous basis, rotation alone does not end the attack. For the plugin, the refresh token is in an HttpOnly cookie, so a script cannot read its value, but HttpOnly does not stop a script from using the cookie, as [the overview guide](/blog/modern-jwt-security-best-practices/#httponly) explains.

<p class="doc-link">In the docs: <a href="/docs/refresh-tokens-and-rotation/#rotation">Rotation</a> · <a href="/docs/hooks/">Hooks and filters</a></p>

</section>

<section>

<h2 id="access">Access tokens (Sections 2.2.1 and 4.10)</h2>

[Section 2.2.1](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.2.1) says authorization and resource servers "SHOULD use mechanisms for sender-constraining access tokens", such as mutual TLS or DPoP, "to prevent misuse of stolen and leaked access tokens."

In 1.3.0, the plugin issues bearer tokens. Whoever holds the token can use it, until `exp`. The plugin's mitigation is a short default lifetime of [3600 seconds](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L665-L670) (configurable in the settings, or with the `JMJAP_ACCESS_TTL` constant), which reduces the impact but does not bind the token to a sender. The `jti` claim is [generated for each token](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L158), but nothing in the code checks it or keeps a list of used IDs, so it does not prevent replay.

<p class="doc-link">In the docs: <a href="/docs/endpoints/#verify">Verify reference</a></p>

</section>

<section>

<h2 id="privilege">Privilege restriction (Section 2.3)</h2>

[Section 2.3](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.3) says the privileges of an access token "SHOULD be restricted to the minimum required", and in particular that access tokens "SHOULD be audience-restricted to a specific resource server". The plugin [puts the user's WordPress `roles` in the token](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L201-L203) and does not add an `aud` claim or scopes. In 1.3.0, authorization is decided by WordPress capabilities when the request is handled. So this recommendation is not implemented as audience restriction; the practical limit is the user's role.

</section>

<section>

<h2 id="password">Password credentials (Section 2.4)</h2>

[Section 2.4](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.4) says the resource owner password credentials grant "MUST NOT be used", because it exposes the user's credentials to the client. [`POST /jwt/v1/token`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L178-L179) accepts `username` and `password` in the request body, so your frontend handles the password. For a first-party app on your own site this is the common pattern, but it is not what [RFC 9700 recommends](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.4) for OAuth deployments, and it rules out some multi-step login methods.

</section>

<section>

<h2 id="tls">TLS (Section 2.6)</h2>

[Section 2.6](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.6) recommends end-to-end TLS. In 1.3.0, the plugin does not enforce HTTPS on its endpoints: login over plain HTTP in the `production` environment still answered 200 when we tried it. It sets the [`Secure`](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie#secure) attribute of the refresh cookie depending on the environment: [always on in production and staging](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L178-L209), and [following `is_ssl()` in development](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L661-L667). Since 1.3.0, a [Site Health test](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-transport-health.php#L80) and an [admin notice](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-transport-health.php#L50) warn when a production or staging site is not served over HTTPS (we ran the Site Health test and got `critical` on a production site over HTTP). Serve production over HTTPS, and see the [HTTPS decision matrix](/blog/frontend-wordpress-http-https/) for what happens otherwise.

<p class="doc-link">In the docs: <a href="/docs/cookies/#https">Cookies and HTTPS</a></p>

</section>

<section>

<h2 id="summary">Summary</h2>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Practice</th><th>RFC 9700</th><th>Plugin 1.3.0</th></tr></thead><tbody><tr><td>Refresh token rotation</td><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.2.2">2.2.2</a>, <a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14.2">4.14.2</a></td><td>Yes, on by default. Tested.</td></tr><tr><td>Revoke the active token when a rotated one is reused</td><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14.2">4.14.2</a></td><td>No. The reuse is rejected, the session continues. Tested.</td></tr><tr><td>Revoke refresh tokens on a security event such as a password change</td><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14.2">4.14.2</a> ("MAY")</td><td>Yes since 1.3.0. Logout revokes that one cookie. A password change revokes all of the user's refresh sessions (default; a filter turns it off), and the Sessions screen and REST routes revoke on demand. Tested. See <a href="/blog/rfc-7009-compliance/">the RFC 7009 guide</a>.</td></tr><tr><td>Short-lived access tokens</td><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14">4.14</a> (rationale)</td><td>1 hour default, configurable.</td></tr><tr><td>Sender-constrained access tokens</td><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.2.1">2.2.1</a></td><td>No. Bearer tokens.</td></tr><tr><td>Audience-restricted access tokens</td><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.3">2.3</a></td><td>No <code>aud</code> claim.</td></tr><tr><td>Avoid the password grant</td><td><a href="https://www.rfc-editor.org/rfc/rfc9700.html#section-2.4">2.4</a></td><td>Login takes username and password.</td></tr></tbody></table></div>

As of 1.3.0, JWT Auth Pro follows the refresh-token recommendations of [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700.html) in part, and does not implement sender constraining or audience restriction. It is not an OAuth authorization server.

<div class="next-prev"><a href="/blog/modern-jwt-security-best-practices/"><small>Overview</small>Modern JWT security best practices in WordPress</a> <a class="r" href="/blog/rfc-7009-compliance/"><small>Read next</small>RFC 7009 compliance: OAuth 2.0 Token Revocation</a></div>

</section>
