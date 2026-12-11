---
{
  "title": "JWT Auth Pro with wp-env",
  "date": "2026-11-26",
  "description": "A .wp-env.json with the plugin and its constants, the cookie you get over HTTP, and how to add HTTPS with a small TLS proxy.",
  "category": "Local development",
  "lead": "wp-env gives you a disposable local WordPress from one JSON file. This guide installs JWT Auth Pro in it, sets the secret and cookie constants, shows the refresh cookie you get, and adds HTTPS in front when you need it.",
  "applies": "Applies to JuanMa JWT Auth Pro 1.3.0"
}
---

<ul class="post-meta" aria-label="Article details"><li>Tested with JuanMa JWT Auth Pro 1.3.0</li><li>@wordpress/env 12.3.0</li><li>Node 24</li></ul>

<section>

<h2 id="setup">What you need</h2>

*   Node.js and npm. wp-env runs on Docker by default; it also has two experimental runtimes that do not need Docker (`--runtime=php` and `--runtime=playground`).
*   A project folder for the config. Nothing else is required.

The steps below use the experimental PHP runtime (`wp-env start --runtime=php`). The Docker runtime writes its `wp-config.php` from the same configuration code.

</section>

<section>

<h2 id="config">1. The project files</h2>

Create a folder with this `.wp-env.json`. The plugin comes straight from the WordPress.org download URL, and the `config` block becomes `define()` lines in `wp-config.php`.

<div class="term"><div class="term-bar"><span class="title">.wp-env.json</span><button class="copy" type="button" data-copy="wpenv-json">Copy</button></div><pre id="wpenv-json">{&#10;  "testsEnvironment": false,&#10;  "plugins": [&#10;    "https://downloads.wordpress.org/plugin/juanma-jwt-auth-pro.latest-stable.zip"&#10;  ],&#10;  "config": {&#10;    "JMJAP_SECRET": "replace-me-with-a-long-random-string-of-32-plus-characters"&#10;  }&#10;}</pre></div>

`JMJAP_SECRET` signs the access tokens. Without it, login fails with a server error. Use your own long random string. The plugin also accepts the secret from its settings page, but a constant keeps it out of the database.

The `testsEnvironment` line only silences a deprecation warning printed by wp-env 12.3.0. wp-env names the plugin folder after the zip file, so you will see `juanma-jwt-auth-pro.latest-stable` in the plugins list. That is harmless. To work on a local copy of the plugin instead, replace the URL with a path such as `"./plugin/juanma-jwt-auth-pro"`.

<p class="doc-link">In the docs: <a href="/docs/configuration/#secret">Settings and constants</a></p>

</section>

<section>

<h2 id="start">2. Start it</h2>

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="wpenv-start">Copy</button></div><pre id="wpenv-start">npx @wordpress/env start&#10;# no Docker? use the experimental PHP runtime:&#10;npx @wordpress/env start --runtime=php</pre></div>

The site comes up at `http://localhost:8888`. The administrator is `admin` with the password `password`. Change the port with `"port"` in the config or with the `WP_ENV_PORT` variable. Stop it with `npx @wordpress/env stop`, and remove everything with `npx @wordpress/env destroy`.

wp-env writes `WP_ENVIRONMENT_TYPE` as `local` in the generated `wp-config.php`. We read that in the generated file. That matters: JWT Auth Pro picks its cookie defaults from the environment type, and `local` selects the development defaults.

</section>

<section>

<h2 id="login">3. Log in and refresh with curl</h2>

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="wpenv-curl">Copy</button></div><pre id="wpenv-curl"># log in; the refresh token goes into the cookie jar&#10;curl -i -c jar.txt -X POST http://localhost:8888/wp-json/jwt/v1/token \&#10;  -H 'Content-Type: application/json' \&#10;  -d '{"username":"admin","password":"password"}'&#10;&#10;# the access token is in data.access_token&#10;TOKEN=$(curl -s -X POST http://localhost:8888/wp-json/jwt/v1/token \&#10;  -H 'Content-Type: application/json' \&#10;  -d '{"username":"admin","password":"password"}' | jq -r .data.access_token)&#10;&#10;# call the API as that user&#10;curl -H "Authorization: Bearer $TOKEN" http://localhost:8888/wp-json/jwt/v1/verify&#10;&#10;# trade the cookie for a new access token&#10;curl -i -b jar.txt -c jar.txt -X POST http://localhost:8888/wp-json/jwt/v1/refresh</pre></div>

The first request answers `200` with a `Set-Cookie: wp_jwt_refresh_token=…` header, and the body holds `data.access_token`. `/jwt/v1/verify` returns the user, and the refresh request returns a new access token. After `POST /wp-json/jwt/v1/logout`, refreshing with the old cookie answers `401`.

The `password` is the user's normal WordPress password, and `username` can also be the account's email address. Since 1.3.1, an application password is rejected here with `403 invalid_credentials`. [Which credentials the endpoint accepts](/blog/jwt-auth-pro-with-wordpress-studio/#credentials) lists the results.

<p class="doc-link">In the docs: <a href="/docs/endpoints/#token">Login reference</a> · <a href="/docs/endpoints/#refresh">Refresh reference</a> · <a href="/docs/credentials/">Credentials reference</a></p>

</section>

<section>

<h2 id="cookie">4. The cookie you get over HTTP</h2>

These are the `Set-Cookie` attributes we saw from `http://localhost:8888` with the config above, on 1.3.0.

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Request</th><th>Cookie attributes</th></tr></thead><tbody><tr><td>Login from curl or from a page on <code>http://localhost:8888</code></td><td><code>Path=/; HttpOnly; SameSite=Lax</code>, no <code>Secure</code></td></tr><tr><td>Login with an <code>Origin</code> header of another port, <code>http://localhost:5173</code></td><td><code>Path=/; HttpOnly; SameSite=Lax</code>, no <code>Secure</code></td></tr><tr><td>Environment type set to <code>production</code></td><td><code>Path=/wp-json/; Secure; HttpOnly; SameSite=Strict</code></td></tr></tbody></table></div>

The second row is what a single-page app on `localhost:5173` triggers. Another port of `localhost` is the same site, so the `Lax` cookie is stored and sent, and `/jwt/v1/refresh` keeps working after a reload. The [decision matrix article](/blog/frontend-wordpress-http-https/) shows the browser results.

<div class="callout"><span class="label">Since 1.3.0</span><p>Since 1.3.0, <code>SameSite=None</code> is sent only with <code>Secure</code>, on a cross-site HTTPS request (<a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L178-L209">defaults</a>), and a <code>None</code> without <code>Secure</code> is <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L696-L710">turned into <code>Lax</code></a> on plain HTTP.</p></div>

<div class="callout"><span class="label">Since 1.3.0: CORS allowed origins</span><p>A page on another origin, such as <code>http://localhost:5173</code>, also needs that origin in <strong>Settings → JuanMa JWT Auth Pro → General Settings → CORS Allowed Origins</strong>, one per line, with scheme and port. Since 1.3.0 the plugin sends CORS headers only for a listed origin, and an empty list denies cross-origin requests. With an empty list, a browser request from another origin fails with <code>TypeError: Failed to fetch</code>, before any cookie is involved. The request in the table above is from curl, which ignores CORS, so its cookie does not depend on the list. A bare <code>*</code> is ignored, and <code>https://*.example.com</code> matches one subdomain level.</p></div>

<h3 id="production">Preview the production cookie</h3>

To see what production will send, set the environment type in `config` and restart:

<div class="term"><div class="term-bar"><span class="title">.wp-env.json (config block)</span><button class="copy" type="button" data-copy="wpenv-prod">Copy</button></div><pre id="wpenv-prod">"config": {&#10;  "JMJAP_SECRET": "replace-me-with-a-long-random-string-of-32-plus-characters",&#10;  "WP_ENVIRONMENT_TYPE": "production"&#10;}</pre></div>

Login then sends `Secure; SameSite=Strict; Path=/wp-json/` even over HTTP, which we checked in wp-env on 1.3.0. On `http://localhost`, Chrome still stores a `Secure` cookie (Chrome 156). On any other HTTP host a browser will not, and since 1.3.0 the plugin says so in Site Health and in an admin notice for production and staging, and adds a hint to the `/jwt/v1/refresh` error.

<p class="doc-link">In the docs: <a href="/docs/cookies/">Cookie reference</a> · <a href="/docs/cors/">CORS reference</a></p>

</section>

<section>

<h2 id="https">5. Add HTTPS</h2>

wp-env has no HTTPS option of its own that we could find in its documentation. The approach that worked: a small TLS proxy in front of wp-env that adds `X-Forwarded-Proto: https`, plus a must-use plugin that tells WordPress about it. Without the second part, `is_ssl()` stays false and the development cookie has no `Secure` flag. The cookie's `Secure` flag follows `is_ssl()`, not the forwarded header itself: since 1.3.0 the plugin's own HTTPS check, which feeds the warning and the refresh hint, counts `X-Forwarded-Proto` only when the `juanma_jwt_auth_pro_trust_forwarded_https` filter returns true or `REMOTE_ADDR` is in `juanma_jwt_auth_pro_trusted_proxies`.

### The must-use plugin

Save it as `mu-plugins/x-forwarded-proto.php`.

<div class="term"><div class="term-bar"><span class="title">mu-plugins/x-forwarded-proto.php</span><button class="copy" type="button" data-copy="wpenv-mu">Copy</button></div><pre id="wpenv-mu">&lt;?php&#10;/**&#10; * Plugin Name: Trust X-Forwarded-Proto (local development only)&#10; * Description: Tells WordPress the request is HTTPS when a local TLS proxy says so.&#10; */&#10;if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) &amp;&amp; false !== strpos( $_SERVER['HTTP_X_FORWARDED_PROTO'], 'https' ) ) {&#10;	$_SERVER['HTTPS'] = 'on';&#10;}</pre></div>

Mount the folder by adding a `mappings` block to `.wp-env.json`:

<div class="term"><div class="term-bar"><span class="title">.wp-env.json (add this block)</span><button class="copy" type="button" data-copy="wpenv-map">Copy</button></div><pre id="wpenv-map">"mappings": {&#10;  "wp-content/mu-plugins": "./mu-plugins"&#10;}</pre></div>

Only use this snippet on a local site. It trusts a header that any client can send, so a public site must only trust it from its own proxy.

### The TLS proxy

Save this as `tls-proxy.mjs`. It needs Node 18 or later and no packages.

<div class="term"><div class="term-bar"><span class="title">tls-proxy.mjs</span><button class="copy" type="button" data-copy="wpenv-proxy">Copy</button></div><pre id="wpenv-proxy">// Minimal local TLS proxy for wp-env.&#10;// Usage: node tls-proxy.mjs cert.pem key.pem 8443 8888&#10;import https from 'node:https';&#10;import http from 'node:http';&#10;import fs from 'node:fs';&#10;&#10;const [, , certFile, keyFile, listenPort, targetPort] = process.argv;&#10;&#10;https&#10;  .createServer({ cert: fs.readFileSync(certFile), key: fs.readFileSync(keyFile) }, (req, res) =&gt; {&#10;    const headers = { ...req.headers, 'x-forwarded-proto': 'https' };&#10;    const upstream = http.request(&#10;      { host: 'localhost', port: Number(targetPort), method: req.method, path: req.url, headers },&#10;      (r) =&gt; {&#10;        res.writeHead(r.statusCode, r.headers);&#10;        r.pipe(res);&#10;      }&#10;    );&#10;    upstream.on('error', () =&gt; { res.writeHead(502); res.end('wp-env is not reachable'); });&#10;    req.pipe(upstream);&#10;  })&#10;  .listen(Number(listenPort), () =&gt; console.log(`https://localhost:${listenPort} -&gt; http://localhost:${targetPort}`));</pre></div>

### Certificate and run

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="wpenv-cert">Copy</button></div><pre id="wpenv-cert"># a self-signed certificate, for a first test&#10;openssl req -x509 -newkey rsa:2048 -nodes -keyout key.pem -out cert.pem -days 30 \&#10;  -subj "/CN=localhost" -addext "subjectAltName=DNS:localhost"&#10;&#10;npx @wordpress/env start --update&#10;node tls-proxy.mjs cert.pem key.pem 8443 8888</pre></div>

Then log in through the proxy: `curl -k -i -X POST https://localhost:8443/wp-json/jwt/v1/token …` with the same body as before.

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Request</th><th>Cookie attributes</th></tr></thead><tbody><tr><td>Through <code>https://localhost:8443</code></td><td><code>Path=/; Secure; HttpOnly; SameSite=Lax</code></td></tr><tr><td>Through <code>https://localhost:8443</code>, <code>Origin: https://localhost:5173</code> (same site: same scheme and host)</td><td><code>Path=/; Secure; HttpOnly; SameSite=Lax</code></td></tr><tr><td>Through <code>https://localhost:8443</code>, <code>Origin: http://localhost:5173</code> (cross-site: another scheme)</td><td><code>Path=/; Secure; HttpOnly; SameSite=None</code></td></tr><tr><td>Straight to <code>http://localhost:8888</code> (no proxy)</td><td><code>Path=/; HttpOnly; SameSite=Lax</code>, no <code>Secure</code></td></tr></tbody></table></div>

With `Secure` present, `SameSite=None` is valid and browsers store the cookie. We also ran it in Chrome 156 on 1.3.0, with the proxy's certificate accepted and both origins in the CORS list: a page on `https://localhost:5174` got the `Lax` cookie and a page on `http://localhost:5173` got the `None` one. Both logged in through `https://localhost:8443`, the cookie was stored, and refresh returned 200.

<div class="callout"><span class="label">Certificate</span><p>A self-signed certificate makes the browser show a warning, and a page calling the API will fail until you trust the certificate. A tool such as <a href="https://github.com/FiloSottile/mkcert">mkcert</a> creates a locally trusted one (<code>mkcert -install</code>, then <code>mkcert localhost</code>). The wp-env docs say you can override <code>WP_HOME</code> and <code>WP_SITEURL</code> in <code>config</code>. Leaving them at <code>http://localhost:8888</code> is enough for the REST API, but WordPress page redirects (such as <code>wp-login.php</code>) can point at the HTTP address.</p></div>

<p class="doc-link">In the docs: <a href="/docs/cookies/#https">Cookies and HTTPS</a> · <a href="/docs/hooks/#forwarded-https">Forwarded HTTPS filters</a></p>

</section>

<section>

<h2 id="troubleshooting">Troubleshooting</h2>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>What you see</th><th>Likely cause</th></tr></thead><tbody><tr><td>Login returns a server error</td><td><code>JMJAP_SECRET</code> is not defined. Check the <code>config</code> block and restart with <code>--update</code>.</td></tr><tr><td>Login works, <code>/refresh</code> returns <code>401 missing_refresh_token</code> in a browser, but works with curl</td><td>The browser rejected or did not send the cookie. Check the scheme of both sides and the <code>SameSite</code> attribute. See the <a href="/blog/frontend-wordpress-http-https/">decision matrix</a>.</td></tr><tr><td>Cookie has no <code>Secure</code> behind your HTTPS proxy</td><td>The must-use plugin is not mounted, or the proxy does not send <code>X-Forwarded-Proto</code>.</td></tr><tr><td>A browser request to WordPress fails with <code>Failed to fetch</code> or a CORS error before any response</td><td>The page's origin is not in <strong>CORS Allowed Origins</strong>. Since 1.3.0 an empty list denies cross-origin requests. Add the origin, with scheme and port.</td></tr></tbody></table></div>

Related constants: `JWT_AUTH_COOKIE_SECURE`, `JWT_AUTH_COOKIE_SAMESITE`, `JWT_AUTH_COOKIE_PATH`, `JWT_AUTH_COOKIE_DOMAIN`, plus `JMJAP_ACCESS_TTL` and `JMJAP_REFRESH_TTL` for token lifetimes in seconds. Since 1.3.0, a lifetime saved in the settings applies unless the matching constant is defined.

<p class="doc-link">In the docs: <a href="/docs/configuration/#secret">Settings and constants</a> · <a href="/docs/errors/#missing_refresh_token">Errors: missing_refresh_token</a> · <a href="/docs/cookies/#https">Cookies and HTTPS</a> · <a href="/docs/cors/">CORS reference</a> · <a href="/docs/configuration/">Settings and constants</a></p>

</section>

<section>

<h2 id="tested">What we tested</h2>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Item</th><th>Status</th></tr></thead><tbody><tr><td>Config, <code>WP_ENVIRONMENT_TYPE</code> = <code>local</code>, secret, constants in <code>wp-config.php</code></td><td><span class="tag-v">Tested</span> wp-env 12.3.0, PHP runtime</td></tr><tr><td>Login, verify, refresh and logout with curl</td><td><span class="tag-v">Tested</span> plugin 1.3.0, downloaded by wp-env from the <code>latest-stable</code> URL</td></tr><tr><td>HTTPS through the TLS proxy and mu-plugin</td><td><span class="tag-v">Tested</span> cookie attributes with curl; browser round trip in Chrome 156 on 1.3.0</td></tr><tr><td>Production cookie in wp-env; plain permalinks with a <code>production</code> environment</td><td><span class="tag-v">Tested</span> production cookie in wp-env with curl. Plain permalinks checked with curl on a Studio site, not in wp-env.</td></tr><tr><td>Docker runtime</td><td><span class="tag-v">Not tested</span></td></tr><tr><td>mkcert, <code>WP_HOME</code> override for HTTPS</td><td><span class="tag-v">Not tested</span></td></tr></tbody></table></div>

<div class="next-prev"><a href="/blog/frontend-wordpress-http-https/"><small>Read next</small>Frontend and WordPress over HTTP and HTTPS</a> <a class="r" href="/blog/jwt-auth-pro-with-wordpress-studio/"><small>Read next</small>JWT Auth Pro with WordPress Studio</a></div>

</section>
