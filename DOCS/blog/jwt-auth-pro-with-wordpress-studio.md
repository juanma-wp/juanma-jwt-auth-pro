---
{
  "title": "JWT Auth Pro with WordPress Studio",
  "date": "2026-11-29",
  "description": "Localhost and custom .local sites, Studio's built-in HTTPS, the studio commands to set it up, and the cookie each site produces.",
  "category": "Local development",
  "lead": "WordPress Studio is Automattic's local WordPress app and command line tool. It can serve a site on localhost over HTTP, or on a custom .local domain over HTTPS. This guide sets up JWT Auth Pro on both and shows the refresh cookie each gives you.",
  "applies": "Applies to JuanMa JWT Auth Pro 1.3.0"
}
---

<ul class="post-meta" aria-label="Article details"><li>Tested with JuanMa JWT Auth Pro 1.3.0</li><li>WordPress Studio CLI 2.4.0</li><li>Chrome 156</li></ul>

<section>

<h2 id="overview">What Studio gives you</h2>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Site type</th><th>URL</th><th>Environment type</th><th>HTTPS</th></tr></thead><tbody><tr><td>Default site</td><td><code>http://localhost:8881</code> and up, one port per site</td><td><code>local</code></td><td>No</td></tr><tr><td>Custom domain</td><td><code>http://mysite.local</code></td><td><code>local</code></td><td>No</td></tr><tr><td>Custom domain with HTTPS</td><td><code>https://mysite.local</code></td><td><code>local</code></td><td>Yes, built in. HTTP redirects to HTTPS.</td></tr></tbody></table></div>

A custom domain must end in `.local`. Studio writes `WP_ENVIRONMENT_TYPE` as `local` in the site's `wp-config.php`, and we confirmed that `wp_get_environment_type()` returns `local`. JWT Auth Pro picks its cookie defaults from that value, so every Studio site starts on the development defaults.

Studio's own page is [developer.wordpress.com/studio](https://developer.wordpress.com/studio/). We used the command line tool, version 2.4.0. The desktop app creates the same sites from its interface.

</section>

<section>

<h2 id="create">1. Create a site</h2>

For HTTPS, give the site a `.local` domain and turn on HTTPS when you create it:

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="studio-create">Copy</button></div><pre id="studio-create">studio create --name "JWT test" --path ./jwt-test --domain jwt-test.local --https</pre></div>

Studio asks for permission to edit your `hosts` file so the domain resolves, creates a certificate for it, starts the site and prints the URL and the administrator login. For a plain localhost site, leave out `--domain` and `--https`; the site starts on `http://localhost:8881` or the next free port.

The site uses a certificate signed by a Studio certificate authority kept in `~/.studio/certificates/studio-ca.crt`. Until your browser trusts that authority, it will warn on the site. By Studio's documentation Windows trusts it automatically, macOS needs it added in Keychain Access, and Linux needs it trusted by hand. Chrome on Linux accepts the certificate once the authority is imported.

To turn HTTPS on for an existing site, the CLI help includes `studio config set --domain … --https`.

</section>

<section>

<h2 id="plugin">2. Install the plugin and set the secret</h2>

Run these inside the site folder. `studio wp` runs WP-CLI against the site.

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="studio-plugin">Copy</button></div><pre id="studio-plugin">cd jwt-test&#10;&#10;# install and activate the plugin from a downloaded zip&#10;curl -L -o juanma-jwt-auth-pro.zip https://downloads.wordpress.org/plugin/juanma-jwt-auth-pro.1.3.0.zip&#10;studio wp plugin install ./juanma-jwt-auth-pro.zip --activate&#10;&#10;# the secret that signs access tokens&#10;studio wp config set JMJAP_SECRET "replace-me-with-a-long-random-string-of-32-plus-characters"&#10;&#10;# a user to log in with&#10;studio wp user create demo demo@example.com --role=subscriber --user_pass=demo-pass</pre></div>

You can also add the plugin from the site's own **Plugins** screen in wp-admin. We tried `studio wp plugin install juanma-jwt-auth-pro --activate` with the slug, and WP-CLI could not download the package in our test environment, so the commands above install from a zip file. Without `JMJAP_SECRET`, login fails with a server error.

<p class="doc-link">In the docs: <a href="/docs/configuration/#secret">Settings and constants</a></p>

</section>

<section>

<h2 id="cookie">3. The cookie each site gives you</h2>

Logging in with `POST /wp-json/jwt/v1/token` returns the access token in `data.access_token` and sets `wp_jwt_refresh_token`. These are the attributes we measured on 1.3.0. The plugin sends `SameSite=None` only when the request is cross-site (a different scheme or registrable domain; the port does not count) _and_ the site is on HTTPS, and never without `Secure`:

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Site</th><th>Request</th><th>Cookie attributes</th></tr></thead><tbody><tr><td>HTTP on <code>localhost</code></td><td>Same origin, or from a frontend on another port of <code>localhost</code> (<code>http://localhost:5173</code>)</td><td><code>Path=/; HttpOnly; SameSite=Lax</code>, no <code>Secure</code></td></tr><tr><td>HTTP on a <code>.local</code> domain</td><td>From a frontend on <code>http://localhost:5173</code></td><td><code>Path=/; HttpOnly; SameSite=Lax</code>, no <code>Secure</code></td></tr><tr><td>HTTPS on a <code>.local</code> domain</td><td>Same origin, or from a subdomain of the site's domain</td><td><code>Path=/; Secure; HttpOnly; SameSite=Lax</code></td></tr><tr><td>HTTPS on a <code>.local</code> domain</td><td>From a frontend on another site (<code>http://localhost:5173</code> or <code>https://localhost:5174</code>)</td><td><code>Path=/; Secure; HttpOnly; SameSite=None</code></td></tr><tr><td>Any, with environment type <code>production</code></td><td>Same origin, same site, or any request over plain HTTP</td><td><code>Path=/wp-json/; Secure; HttpOnly; SameSite=Strict</code></td></tr><tr><td>HTTPS, with environment type <code>production</code></td><td>From a frontend on another site</td><td><code>Path=/wp-json/; Secure; HttpOnly; SameSite=None</code></td></tr></tbody></table></div>

The HTTPS sites get `Secure` because Studio loads a built-in must-use plugin (`0-https-for-reverse-proxy.php`) that copies `X-Forwarded-Proto` into `$_SERVER['HTTPS']`, so `is_ssl()` returns true. It lives in Studio's own folder, not in your site, so there is nothing to add. Behind another proxy you need the same snippet: see the [wp-env article](/blog/jwt-auth-pro-with-wp-env/#https).

<p class="doc-link">In the docs: <a href="/docs/cookies/">Cookie reference</a></p>

</section>

<section>

<h2 id="frontend">4. A frontend on another port</h2>

A single-page app on `localhost:5173` calling a Studio site is the usual setup. These are the results in Chrome 156 on 1.3.0 for a page calling the REST API with `credentials: 'include'`:

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Frontend</th><th>Studio site</th><th>Refresh cookie</th></tr></thead><tbody><tr><td><code>http://localhost:5173</code></td><td>HTTP on <code>localhost</code></td><td><span class="res ok">Works</span> <code>SameSite=Lax</code>: another port of <code>localhost</code> is the same site. Refresh 200.</td></tr><tr><td><code>https://localhost:5174</code></td><td>HTTP on <code>localhost</code></td><td><span class="res no">Fails</span> The frontend's HTTPS and the site's HTTP are treated as different sites, and the <code>Lax</code> cookie is rejected. Refresh 401.</td></tr><tr><td><code>http://localhost:5173</code></td><td>HTTPS <code>.local</code></td><td><span class="res ok">Works</span> <code>Secure; SameSite=None</code>, refresh 200</td></tr><tr><td><code>https://localhost:5174</code></td><td>HTTPS <code>.local</code></td><td><span class="res ok">Works</span> <code>Secure; SameSite=None</code>, refresh 200</td></tr><tr><td><code>https://app.jwt-demo.local</code> (same site)</td><td>HTTPS <code>.local</code></td><td><span class="res ok">Works</span> <code>Secure; SameSite=Lax</code>, and also with the <code>production</code> environment type (<code>Strict</code>)</td></tr></tbody></table></div>

So on 1.3.0 a localhost HTTP Studio site works with the defaults, and so does an HTTPS `.local` site. Only an HTTPS frontend calling an HTTP site fails.

<div class="callout"><span class="label">Since 1.3.0: development cookie</span><p>Since 1.3.0, <code>SameSite=None</code> is sent only on HTTPS and only for a cross-site request (<a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L178-L209">defaults</a>), and a <code>None</code> without <code>Secure</code> is <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L696-L710">turned into <code>Lax</code> on plain HTTP</a>.</p></div>

<div class="callout"><span class="label">Since 1.3.0: CORS allowed origins</span><p>A frontend on another origin also needs its origin in the plugin's CORS list. Since 1.3.0 the plugin sends CORS headers only for an origin on the list, and an empty list denies cross-origin requests: with the list empty, a browser request from another origin fails with <code>TypeError: Failed to fetch</code>, before any cookie is involved. Add one origin per line under Settings, JuanMa JWT Auth Pro, General Settings, CORS Allowed Origins, or from the command line:</p></div>

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="studio-cors">Copy</button></div><pre id="studio-cors">studio wp option update jwt_auth_pro_general_settings '{"cors_allowed_origins":"http://localhost:5173\nhttps://localhost:5174"}' --format=json</pre></div>

That command replaces the whole `jwt_auth_pro_general_settings` option, so use the settings screen if you changed other general settings. The origin must match exactly, with scheme and port. A bare `*` is ignored, and `https://*.example.com` matches one subdomain level. The [toolkit changelog](https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/CHANGELOG.md) has the rules.

The whole matrix, including both frontends over HTTP and HTTPS and the same-site variants, is in [Frontend and WordPress over HTTP and HTTPS](/blog/frontend-wordpress-http-https/).

<h3 id="same-site">Frontend as a subdomain of the Studio domain</h3>

A frontend on `app.jwt-demo.local` and a site on `jwt-demo.local` are the same site, so the cookie is first-party: `Lax` with the development defaults, and `Strict` with the production defaults, both worked in Chrome when both were on HTTPS. Studio only edits `hosts` for the site's own domain, so add the frontend's name yourself:

<div class="term"><div class="term-bar"><span class="title">hosts file</span><button class="copy" type="button" data-copy="studio-hosts">Copy</button></div><pre id="studio-hosts">127.0.0.1 app.jwt-demo.local</pre></div>

The frontend needs a certificate the browser trusts for that name. Studio's authority only allows names ending in `.local`: we checked its name constraints, and a certificate for `localhost` signed by it fails validation. That means it can vouch for `app.jwt-demo.local` but not for `https://localhost`. For the test we signed a certificate for `app.jwt-demo.local` with Studio's authority key; that is not a Studio feature, so for your own frontend use a tool like [mkcert](https://github.com/FiloSottile/mkcert) and trust both authorities in your browser.

<p class="doc-link">In the docs: <a href="/docs/cors/">CORS reference</a></p>

</section>

<section>

<h2 id="environment">5. Preview production behavior</h2>

To see what the plugin sends on a live site, switch the site's environment type:

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="studio-env">Copy</button></div><pre id="studio-env">studio config set --environment-type production&#10;# and back&#10;studio config set --environment-type local</pre></div>

Studio restarts the site and rewrites `WP_ENVIRONMENT_TYPE`. Login then sends `Secure; SameSite=Strict; Path=/wp-json/`, even on an HTTP Studio site. In Chrome that cookie was still stored on `http://localhost`, and a frontend on `https://localhost` calling the HTTP site lost it. Over HTTP on a `.local` domain a browser is not expected to keep it at all. With curl on 1.3.0 the cookie was dropped there and `/jwt/v1/refresh` answered `401 missing_refresh_token` with a `hint` field that says the cookie is `Secure` and the site is on plain HTTP. Since 1.3.0, the Site Health test reports it as `critical`, and there is also an [admin notice](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-transport-health.php#L50).

On an HTTPS Studio site, a frontend on another site gets `SameSite=None` instead of `Strict`, and keeps it.

Since 1.3.0, with plain permalinks (`/?rest_route=/jwt/v1/refresh`) in `production`, the cookie path is [the home path when plain permalinks are on](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L481-L489). We checked it with curl: the cookie came back with `Path=/` and refresh returned 200.

<p class="doc-link">In the docs: <a href="/docs/cookies/">Cookie reference</a> · <a href="/docs/errors/#missing_refresh_token">Errors: missing_refresh_token</a></p>

</section>

<section>

<h2 id="credentials">6. Which credentials the token endpoint accepts</h2>

Since 1.3.1, `POST /wp-json/jwt/v1/token` accepts only the account's normal WordPress password, with the username or the email address in `username`. An application password is rejected. We sent each case below to the endpoint on Studio sites with WordPress 7.1.5 and plugin 1.3.1, over HTTP (`localhost`) and over HTTPS, and noted the status.

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Request</th><th>Result on 1.3.1</th></tr></thead><tbody><tr><td><code>username</code> = username, <code>password</code> = the normal password</td><td><code>200</code>, access token in the body</td></tr><tr><td><code>username</code> = email address, <code>password</code> = the normal password</td><td><code>200</code></td></tr><tr><td><code>username</code> = username or email, <code>password</code> = an application password, over HTTP</td><td><code>403 invalid_credentials</code></td></tr><tr><td><code>username</code> = username or email, <code>password</code> = an application password, over HTTPS</td><td><code>403 invalid_credentials</code></td></tr><tr><td>Wrong password</td><td><code>403 invalid_credentials</code>, the same body as an application password</td></tr><tr><td><code>username</code> or <code>password</code> left out</td><td><code>400 rest_missing_callback_param</code></td></tr><tr><td><code>username</code> and <code>password</code> sent as empty strings</td><td><code>400 missing_credentials</code></td></tr><tr><td>The same application password as HTTP Basic Auth on <code>GET /wp/v2/users/me</code></td><td><code>200</code>, where WordPress has application passwords available</td></tr></tbody></table></div>

The rejection does not depend on the environment type. We got the same `403` with `WP_ENVIRONMENT_TYPE` set to `local` and to `production`. WordPress shows an application password in groups of four letters and digits; we tried it both with the spaces and without, and both were rejected.

Application passwords still work for HTTP Basic Auth on other WordPress REST routes, exactly as in core. In the last row, the request used the same application password that got `403` at `/jwt/v1/token`.

<p class="doc-link">In the docs: <a href="/docs/credentials/">Credentials reference</a></p>

</section>

<section>

<h2 id="tested">What we tested</h2>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Item</th><th>Status</th></tr></thead><tbody><tr><td>HTTP localhost, HTTP <code>.local</code> and HTTPS <code>.local</code> sites; environment type <code>local</code>; HTTP-to-HTTPS redirect</td><td><span class="tag-v">Tested</span> Studio CLI 2.4.0 on Linux</td></tr><tr><td>Plugin install from a zip (the 1.3.0 zip, with <code>--force</code> over an existing install), <code>studio wp config set</code> and <code>delete</code>, <code>studio config set --environment-type</code></td><td><span class="tag-v">Tested</span> Plugin 1.3.0 zip, Studio CLI 2.4.0</td></tr><tr><td>Cookie results with a frontend on another origin</td><td><span class="tag-v">Tested</span> Chrome 156 on 1.3.0</td></tr><tr><td>Token endpoint with a normal password, an email address and an application password (HTTP and HTTPS, <code>local</code> and <code>production</code>); the same application password as Basic Auth on <code>/wp/v2/users/me</code></td><td><span class="tag-v">Tested</span> Plugin 1.3.1, WordPress 7.1.5, curl, Studio CLI 2.4.0</td></tr><tr><td>Studio desktop app, macOS and Windows certificate trust</td><td><span class="tag-v">Not tested</span> Documentation only</td></tr><tr><td>Installing the plugin by slug with WP-CLI</td><td><span class="tag-v">Failed here</span> Use the zip or wp-admin</td></tr><tr><td><code>studio config set --domain --https</code> on an existing site</td><td><span class="tag-v">Not tested</span></td></tr></tbody></table></div>

<div class="next-prev"><a href="/blog/frontend-wordpress-http-https/"><small>Read next</small>Frontend and WordPress over HTTP and HTTPS</a> <a class="r" href="/blog/jwt-auth-pro-with-wp-env/"><small>Read next</small>JWT Auth Pro with wp-env</a></div>

</section>
