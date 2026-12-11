---
{
  "title": "Frontend and WordPress over HTTP and HTTPS: the four combinations",
  "date": "2026-11-23",
  "description": "Which combinations keep the refresh cookie, tested in Chrome with plugin 1.3.0, with the fix for each. Covers localhost, same-site setups, CORS and production.",
  "category": "Cookies and HTTPS",
  "lead": "JWT Auth Pro keeps the refresh token in an HTTP-only cookie. Whether your app stays logged in depends on whether the browser stores that cookie and sends it back, and that depends on the scheme of both sides, not only on WordPress.",
  "applies": "Applies to JuanMa JWT Auth Pro 1.3.0"
}
---

<ul class="post-meta" aria-label="Article details"><li>Tested with JuanMa JWT Auth Pro 1.3.0</li><li>Chrome 156</li><li>Studio and wp-env sites</li></ul>

<section>

<h2 id="short-answer">The short answer</h2>

Your frontend (the SPA or app that calls the REST API) and your WordPress site can each be on HTTP or HTTPS. That gives four combinations. We ran them against real WordPress sites in a real browser and looked at what the browser did with the `wp_jwt_refresh_token` cookie and whether `/jwt/v1/refresh` answered 200. The results below are for plugin 1.3.0.

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Frontend</th><th>WordPress</th><th>Refresh cookie</th><th>What to do</th></tr></thead><tbody><tr><td>HTTPS</td><td>HTTP</td><td><span class="res no">Fails</span></td><td>No cookie setting fixes it. Move WordPress to HTTPS, or run the frontend over HTTP while developing.</td></tr><tr><td>HTTP</td><td>HTTPS</td><td><span class="res ok">Works</span> with <code>SameSite=None; Secure</code></td><td>Works with the defaults in the development and the production environment, as long as the browser allows third-party cookies. Putting the frontend on HTTPS is still the better setup.</td></tr><tr><td>HTTP</td><td>HTTP</td><td><span class="res part">Only same site</span></td><td>On <code>localhost</code> with two ports it works with the defaults (<code>Lax</code>). Two different sites over HTTP cannot keep the cookie.</td></tr><tr><td>HTTPS</td><td>HTTPS</td><td><span class="res ok">Works</span></td><td>Recommended. Works on the same site (<code>Lax</code> in development, <code>Strict</code> in production) and across sites (<code>None; Secure</code>).</td></tr></tbody></table></div>

<div class="callout key"><span class="label">The rule behind the table</span><p>The browser decides on three things: the cookie attributes the plugin sends, whether the frontend and WordPress are the <strong>same site</strong>, and whether both use the <strong>same scheme</strong>. Chrome treats <code>http://localhost</code> and <code>https://localhost</code> as different sites for SameSite, even though the host is identical.</p></div>

<div class="callout"><span class="label">Since 1.3.0: the frontend's origin must be in the CORS list</span><p>Since 1.3.0 the plugin sends CORS headers only for an origin on its allow-list (Settings, JuanMa JWT Auth Pro, General Settings, CORS Allowed Origins, one origin per line, with scheme and port). An empty list denies cross-origin requests. We ran every scenario below with the frontend's origin on the list. With the list empty, a cross-origin browser request fails with <code>TypeError: Failed to fetch</code>, before any cookie is involved. A same-origin setup, such as a dev-server proxy, needs no CORS entry.</p></div>

The login call succeeded in every case below and returned the access token in `data.access_token`. What differed was the refresh cookie. When the browser drops it, the app keeps working until the page reloads and then the session is gone, because `/jwt/v1/refresh` answers `401` with `missing_refresh_token`.

<p class="doc-link">In the docs: <a href="/docs/cors/">CORS reference</a></p>

</section>

<section>

<h2 id="cookie">What the plugin sends</h2>

JWT Auth Pro 1.3.0 builds the cookie from the environment type, then applies saved settings, then `JWT_AUTH_COOKIE_*` constants, then filters. When `WP_ENVIRONMENT_TYPE` is set, that value is used. When it is not set, the plugin looks at the request host: `localhost`, `127.0.0.1`, `::1`, `*.local`, `*.test`, `*.localhost` and `WP_DEBUG` count as development, a host containing `staging`, `dev` or `test` counts as staging, and anything else counts as production. Details: [Environment detection](/docs/cookies/#detection). The SameSite and Secure decision comes from [wp-rest-auth-toolkit 1.3.0](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L178-L209).

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Environment type</th><th>Secure</th><th>SameSite</th><th>Path</th></tr></thead><tbody><tr><td><code>production</code></td><td>Always on</td><td><code>Strict</code>, or <code>None</code> when the request's <code>Origin</code> is a different site and the site is on HTTPS</td><td><code>/wp-json/</code> with pretty permalinks; the home path with plain permalinks</td></tr><tr><td><code>local</code> and <code>development</code></td><td>On when WordPress detects HTTPS (<code>is_ssl()</code>)</td><td><code>Lax</code>, or <code>None</code> when the request's <code>Origin</code> is a different site and the site is on HTTPS</td><td><code>/</code></td></tr><tr><td><code>staging</code></td><td>Always on</td><td><code>Lax</code>, or <code>None</code> in the same cross-site HTTPS case</td><td><code>/</code></td></tr></tbody></table></div>

"A different site" means a different scheme or a different registrable domain. The port does not count, so `http://localhost:5173` and `http://localhost:8884` are the same site. `SameSite=None` is never sent without `Secure`. When `Secure` is false, `None` becomes `Lax` on plain HTTP. If `Secure` is forced on, `None; Secure` is sent as is, and browsers drop it on non-localhost HTTP.

wp-env and WordPress Studio both set the environment type to `local`, so a site you create with either tool uses the development row. See [JWT Auth Pro with wp-env](/blog/jwt-auth-pro-with-wp-env/) and [JWT Auth Pro with WordPress Studio](/blog/jwt-auth-pro-with-wordpress-studio/).

<div class="callout"><span class="label">Since 1.3.0: the refresh cookie</span><p>Since 1.3.0 the development default is <code>Lax</code> on HTTP, a <code>None</code> is paired with <code>Secure</code> or lowered to <code>Lax</code> (<a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L696-L710">pairing rule</a>), and a cross-site HTTPS request gets <code>None; Secure</code> in production too. The plugin's own part is the <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L78-L83">environment defaults</a> and the permalink-aware path.</p></div>

<p class="doc-link">In the docs: <a href="/docs/cookies/">Cookie reference</a></p>

</section>

<section>

<h2 id="same-site">Same site, same scheme</h2>

Two URLs are on the same site when they share the registrable domain. `app.example.com` and `api.example.com` are the same site, and so are `localhost:5173` and `localhost:8888`. `example.com` and `example.net` are not.

The scheme also counts. Chrome compares the scheme as well, so a page on `https://localhost:5174` calling WordPress on `http://localhost:8884` is treated as cross-site for a `Lax` or `Strict` cookie. That is the reason a frontend on HTTPS cannot use a WordPress on HTTP, whatever you configure.

The [MDN page for `Set-Cookie`](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie) documents the attributes. A `SameSite=None` cookie must also be `Secure`.

</section>

<section>

<h2 id="results">The four combinations, tested</h2>

Every row below is a fetch with `credentials: 'include'` from a page served on the first URL, to `/wp-json/jwt/v1/token` and then `/wp-json/jwt/v1/refresh` on the second, on plugin 1.3.0. The "Chrome" column is what Chrome 156 did with the cookie, read from the browser's network events.

### A. Frontend on HTTPS, WordPress on HTTP

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Frontend to WordPress</th><th>Environment and cookie</th><th>Chrome</th></tr></thead><tbody><tr><td><code>https://localhost:5174</code> to <code>http://localhost:8884</code></td><td><code>local</code>: <code>SameSite=Lax</code>, no <code>Secure</code></td><td><span class="res no">Fails</span> Cookie rejected (<code>SchemefulSameSiteLax</code>). Refresh 401.</td></tr><tr><td>Same, with environment type <code>production</code></td><td><code>Secure; SameSite=Strict; Path=/wp-json/</code></td><td><span class="res no">Fails</span> Cookie rejected (<code>SchemefulSameSiteStrict</code>). Refresh 401.</td></tr><tr><td><code>https://localhost:5174</code> to <code>http://jwt-httpcustom.local</code></td><td><code>local</code>: <code>Lax</code>, no <code>Secure</code></td><td><span class="res no">Fails</span> Cookie rejected (<code>SchemefulSameSiteLax</code>). Refresh 401.</td></tr></tbody></table></div>

Mixed content is a second problem for this combination. Chrome lets a fetch from `https://localhost` reach `http://localhost`, because it treats localhost as trustworthy. It blocks the same fetch to `http://foo.test`, a name that resolved to `127.0.0.1`, with the reason `mixed-content`. Do not rely on an HTTP API being reachable from an HTTPS page.

**Fix.** Put WordPress on HTTPS (combination D), or run the frontend over HTTP while you develop (combination C). A production site should never be the HTTP side.

### B. Frontend on HTTP, WordPress on HTTPS

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Frontend to WordPress</th><th>Environment and cookie</th><th>Chrome</th></tr></thead><tbody><tr><td><code>http://localhost:5173</code> to <code>https://jwt-demo.local</code> (cross-site)</td><td><code>local</code>: <code>Secure; SameSite=None</code></td><td><span class="res ok">Works</span> Cookie stored. Refresh 200.</td></tr><tr><td><code>http://app.jwt-demo.local:5173</code> to <code>https://jwt-demo.local</code> (same site, different scheme)</td><td><code>local</code>: <code>Secure; SameSite=None</code></td><td><span class="res ok">Works</span> Cookie stored. Refresh 200.</td></tr><tr><td>Same, with environment type <code>production</code></td><td><code>Secure; SameSite=None; Path=/wp-json/</code></td><td><span class="res ok">Works</span> Cookie stored. Refresh 200.</td></tr></tbody></table></div>

There is no mixed content here: an HTTP page can call an HTTPS API. It works because the request is cross-site (a different scheme counts) and the site is on HTTPS, so the plugin sends `SameSite=None` with `Secure`. A cross-site cookie also depends on the browser allowing third-party cookies.

**Fix.** Serve the frontend over HTTPS. Moving to combination D removes the dependency on `SameSite=None`.

### C. Both on HTTP

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Frontend to WordPress</th><th>Environment and cookie</th><th>Chrome</th></tr></thead><tbody><tr><td><code>http://localhost:5173</code> to <code>http://localhost:8884</code></td><td><code>local</code>: <code>SameSite=Lax</code>, no <code>Secure</code></td><td><span class="res ok">Works</span> Cookie stored. Refresh 200.</td></tr><tr><td>Same, with environment type <code>production</code></td><td><code>Secure; SameSite=Strict; Path=/wp-json/</code></td><td><span class="res ok">Works</span> Chrome accepts a <code>Secure</code> cookie from <code>http://localhost</code>. Refresh 200.</td></tr><tr><td><code>http://localhost:5173</code> to <code>http://jwt-httpcustom.local</code> (cross-site)</td><td><code>local</code>: <code>Lax</code>, no <code>Secure</code></td><td><span class="res no">Fails</span> Cookie rejected (<code>SchemefulSameSiteLax</code>). Refresh 401.</td></tr><tr><td><code>http://app.jwt-httpcustom.local:5173</code> to <code>http://jwt-httpcustom.local</code> (same site)</td><td><code>local</code>: <code>Lax</code>, no <code>Secure</code></td><td><span class="res ok">Works</span> Cookie stored. Refresh 200.</td></tr></tbody></table></div>

A frontend on `localhost:5173` talking to WordPress on `localhost:8884` is the most common local setup. Since 1.3.0 the default is `Lax` and the setup works with no configuration (remember to list the frontend's origin in the CORS setting).

**Fixes, in the order we would try them.**

1.  Keep both sides on `localhost` over HTTP. Tested in Chrome on 1.3.0.
2.  Give the frontend a hostname under the WordPress domain (`app.mysite.local` next to `mysite.local`), which makes them the same site. Tested in Chrome on 1.3.0.
3.  Serve the frontend and `/wp-json` from one origin with a dev-server proxy, so the browser sees a single origin and CORS does not apply. Check the cookie attributes in the login response of your dev server.
4.  Move both to HTTPS (combination D).

### D. Both on HTTPS

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Frontend to WordPress</th><th>Environment and cookie</th><th>Chrome</th></tr></thead><tbody><tr><td><code>https://localhost:5174</code> to <code>https://jwt-demo.local</code> (cross-site)</td><td><code>local</code>: <code>Secure; SameSite=None</code></td><td><span class="res ok">Works</span> Cookie stored. Refresh 200.</td></tr><tr><td><code>https://app.jwt-demo.local:5175</code> to <code>https://jwt-demo.local</code> (same site)</td><td><code>local</code>: <code>Secure; SameSite=Lax</code></td><td><span class="res ok">Works</span> Cookie stored. Refresh 200.</td></tr><tr><td>Same, with environment type <code>production</code></td><td><code>Secure; SameSite=Strict; Path=/wp-json/</code></td><td><span class="res ok">Works</span> Cookie stored. Refresh 200.</td></tr><tr><td><code>https://localhost:5174</code> to <code>https://jwt-demo.local</code>, environment type <code>production</code> (cross-site)</td><td><code>Secure; SameSite=None; Path=/wp-json/</code></td><td><span class="res ok">Works</span> Cookie stored. Refresh 200.</td></tr></tbody></table></div>

This is the combination to aim for, and every row worked on 1.3.0. On the same site, the cookie is first-party: `Lax` in development and `Strict` in production, with no configuration. Across different sites the plugin sends `None; Secure`, which also works in production since 1.3.0. A cross-site cookie depends on third-party cookies being allowed.

**Production setup.** Put the frontend and WordPress under one registrable domain, both on HTTPS, with `WP_ENVIRONMENT_TYPE` set to `production`. That keeps the cookie first-party, so it does not depend on third-party cookie settings, and it is the setup the plugin's production defaults are built for.

</section>

<section>

<h2 id="no-https-production">A production site on HTTP</h2>

With environment type `production` the plugin always sends `Secure`. On a `production` site over plain HTTP in Studio on 1.3.0, login returned 200 and the cookie carried `Secure`. A browser does not keep a `Secure` cookie that arrives over HTTP, except from `localhost` in Chrome and Firefox, so on a real domain `/refresh` answers 401. We confirmed the 401 with curl on 1.3.0, against `http://jwt-httpcustom.local`, a host that is not `localhost`. curl follows the same rule as the browser.

<div class="callout"><span class="label">Since 1.3.0: the plugin warns about it</span><p>Since 1.3.0, a <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-transport-health.php#L80">Site Health test</a> (<code>jmjap_refresh_cookie_https</code>) and an <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-transport-health.php#L50">admin notice</a> warn when a production or staging site is served without HTTPS. We ran the Site Health test on the production site over HTTP and it returned <code>critical</code>, "JWT refresh cookies are dropped on plain HTTP". Since 1.3.0, the failing <code>/jwt/v1/refresh</code> response carries a <code>hint</code> that says the cookie is <code>Secure</code> and the site is on plain HTTP.</p></div>

The check counts the site as HTTPS when `is_ssl()` is true or the home URL is `https`. Behind a proxy that ends TLS, `X-Forwarded-Proto` and `X-Forwarded-Ssl` count only when the `juanma_jwt_auth_pro_trust_forwarded_https` filter returns true or `REMOTE_ADDR` is in the list returned by `juanma_jwt_auth_pro_trusted_proxies`. The cookie's own `Secure` flag follows `is_ssl()`.

Forcing the cookie to be non-`Secure` with `JWT_AUTH_COOKIE_SECURE` would make it stick, and also leaves the refresh token readable on the wire. Do not do that outside a throwaway local setup.

<p class="doc-link">In the docs: <a href="/docs/cookies/#https">Cookies and HTTPS</a></p>

</section>

<section>

<h2 id="reproduce">Check your own setup</h2>

Open your frontend, then paste this into the browser console. Set `api` to your WordPress URL and use a real user.

<div class="term"><div class="term-bar"><span class="title">Console check</span><button class="copy" type="button" data-copy="check-console">Copy</button></div><pre id="check-console">const api = 'https://your-wordpress.example';&#10;const login = await fetch(api + '/wp-json/jwt/v1/token', {&#10;  method: 'POST',&#10;  credentials: 'include',&#10;  headers: { 'Content-Type': 'application/json' },&#10;  body: JSON.stringify({ username: 'demo', password: 'demo-pass' }),&#10;});&#10;console.log('login', login.status);&#10;&#10;const refresh = await fetch(api + '/wp-json/jwt/v1/refresh', {&#10;  method: 'POST',&#10;  credentials: 'include',&#10;});&#10;console.log('refresh', refresh.status, (await refresh.json()).code);</pre></div>

A `200` for both means the cookie round trip works. `refresh 401 missing_refresh_token` means the browser did not store or did not send the cookie. Open the login request in the Network tab and look at the response cookies: Chrome marks a rejected cookie and gives the reason.

<p class="doc-link">In the docs: <a href="/docs/errors/#missing_refresh_token">Errors: missing_refresh_token</a> · <a href="/docs/errors/">Errors</a></p>

</section>

<section>

<h2 id="how-tested">Test setup</h2>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Item</th><th>Status</th></tr></thead><tbody><tr><td>Plugin version</td><td>JuanMa JWT Auth Pro 1.3.0 from WordPress.org, in Studio sites and a wp-env site</td></tr><tr><td>WordPress sites</td><td>Sites created with WordPress Studio 2.4.0 (HTTP on <code>localhost</code>, HTTP on a custom <code>.local</code> domain, HTTPS on a custom <code>.local</code> domain), with environment type <code>local</code> and <code>production</code></td></tr><tr><td>Frontends</td><td>Static pages served on <code>http://localhost:5173</code>, <code>https://localhost:5174</code>, <code>https://app.jwt-demo.local:5175</code> and <code>http://app.jwt-demo.local:5173</code>, the HTTPS ones with a certificate the browser trusted</td></tr><tr><td>Chrome 156</td><td><span class="tag-v">Tested</span> The 14 combinations in the four tables, on 1.3.0, cookie decisions read from the browser's network events.</td></tr><tr><td>Safari</td><td><span class="tag-v">Not tested</span> Chrome and Firefox accept a <code>Secure</code> cookie from <code>http://localhost</code>; do not assume Safari does.</td></tr><tr><td>Browsers that block third-party cookies</td><td><span class="tag-v">Not tested</span> The cross-site rows (B and D) assume third-party cookies are allowed.</td></tr><tr><td>WordPress in a subdirectory</td><td><span class="tag-v">Not tested</span></td></tr></tbody></table></div>

Every scenario ran with the frontend's origin in the plugin's CORS list.

</section>

<section>

<h2 id="next">Next steps</h2>

*   [JWT Auth Pro with wp-env](/blog/jwt-auth-pro-with-wp-env/): a local site, the constants, and HTTPS through a small proxy.
*   [JWT Auth Pro with WordPress Studio](/blog/jwt-auth-pro-with-wordpress-studio/): localhost, `.local` domains and built-in HTTPS.

<p class="doc-link">In the docs: <a href="/docs/cookies/">Cookie reference</a></p>

</section>
