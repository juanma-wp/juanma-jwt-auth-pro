<section>

<a id="cookie"></a>

## The cookie

The refresh token is sent in a cookie named `wp_jwt_refresh_token`. The name is fixed. The cookie is always `HttpOnly`, so JavaScript cannot read it, and it expires after the refresh-token lifetime (30 days by default). `SameSite`, `Secure` and `Path` depend on the environment and the request.

If the browser does not store or send the cookie, `POST /jwt/v1/refresh` answers [`401 missing_refresh_token`](/docs/errors/#missing_refresh_token), usually with a [hint](/docs/endpoints/#refresh-hint).

</section>

<section>

<a id="environments"></a>

## Environment defaults

The plugin picks defaults from the WordPress environment type, then adjusts them for the request:

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Environment</th><th scope="col">Secure</th><th scope="col">SameSite</th><th scope="col">Path</th></tr></thead><tbody><tr><td>production</td><td>Always on.</td><td>Strict, or None when the request comes from a different site and the site is on HTTPS.</td><td><code>/wp-json/</code> with pretty permalinks; the home path with plain permalinks.</td></tr><tr><td>development (<code>local</code>)</td><td>On when WordPress detects HTTPS (<code>is_ssl()</code>).</td><td>Lax, or None in the same cross-site HTTPS case.</td><td><code>/</code></td></tr><tr><td>staging</td><td>Always on.</td><td>Lax, or None in the same cross-site HTTPS case.</td><td><code>/</code></td></tr></tbody></table></div>

`SameSite=None` is never sent without `Secure`. On HTTP, when `Secure` is false, `None` is rewritten to `Lax`, including on localhost. On HTTPS, the plugin turns `Secure` on instead. If `Secure` is forced on over HTTP, `None; Secure` is sent as is, and browsers drop it on non-localhost HTTP.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L69-L113">environment defaults</a>, <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L178-L209">SameSite and Secure rules</a>, <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L696-L710">None and Secure pairing</a></p>

</section>

<section>

<a id="detection"></a>

## Environment detection

If `WP_ENVIRONMENT_TYPE` is set, as a constant or an environment variable, that value is used. `local` counts as development. An unknown value counts as production.

If it is not set, the plugin looks at the request host:

*   **Development**: `localhost`, `127.0.0.1`, `::1`, hosts ending in `.local`, `.test` or `.localhost`, or `WP_DEBUG` on. The port is ignored.
*   **Staging**: a host containing `staging`, `dev` or `test`.
*   **Production**: anything else.

Local tools such as WordPress Studio and wp-env set the environment type to `local`, so their sites use the development defaults. The _Cookie Settings_ tab shows the detected environment and the active cookie settings.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L432-L520">environment detection</a></p>

</section>

<section>

<a id="cross-site"></a>

## Cross-site requests

When the request has an `Origin` header from a different site and the WordPress site is on HTTPS, the cookie is sent as `SameSite=None; Secure` in every environment, because the browser would not send a `Lax` or `Strict` cookie to a cross-site front end.

“A different site” means a different scheme or a different registrable domain. The port does not count, so `http://localhost:5173` and `http://localhost:8884` are the same site, and `app.example.com` and `api.example.com` are the same site. Two sites on plain HTTP cannot keep a cross-site cookie: browsers reject `SameSite=None` without `Secure`.

The front end’s origin must also be on the [CORS allow-list](/docs/cors/), and its requests need `credentials: 'include'`.

</section>

<section>

<a id="https"></a>

## HTTPS

In production and staging the cookie is always `Secure`, so browsers drop it on a plain HTTP site. Serve production over HTTPS. In development, `Secure` is on when WordPress sees HTTPS, and localhost over HTTP works without it.

To decide whether a request is HTTPS, the plugin uses `is_ssl()` and an https home URL. Behind a proxy that ends TLS, `X-Forwarded-Proto` and `X-Forwarded-Ssl` headers are ignored by default, because any client can send them. Opt in with a filter:

*   [`juanma_jwt_auth_pro_trust_forwarded_https`](/docs/hooks/#forwarded-https) returns `true` to trust the headers on every request.
*   [`juanma_jwt_auth_pro_trusted_proxies`](/docs/hooks/#forwarded-https) lists proxy IP addresses (`REMOTE_ADDR`) whose forwarded headers count.

On a site served over plain HTTP, the plugin adds a Site Health test and an admin notice.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L749-L790">HTTPS detection</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-transport-health.php">Site Health test</a></p>

</section>

<section>

<a id="path"></a>

## Path and permalinks

With pretty permalinks the production path is `/wp-json/`, so the browser sends the cookie only to the REST API. With plain permalinks, REST requests go to a path such as `/?rest_route=/jwt/v1/refresh`, which a `/wp-json/` path would not cover, so the plugin uses the home path instead. Development and staging use `/`. The path moves with the REST prefix on subdirectory installs.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L481-L489">auto_path()</a></p>

</section>

<section>

<a id="overrides"></a>

## Overriding the defaults

Settings are applied in this order, and later steps win:

1.  The environment defaults above.
2.  The `JWT_AUTH_COOKIE_SAMESITE`, `JWT_AUTH_COOKIE_SECURE`, `JWT_AUTH_COOKIE_PATH`, `JWT_AUTH_COOKIE_DOMAIN` and `JWT_AUTH_COOKIE_HTTPONLY` constants from `wp-config.php`. `JWT_AUTH_COOKIE_AUTO_DETECT` set to `false` turns the environment defaults off.
3.  The `jwt_auth_cookie_config` filter, then one filter per field, `jwt_auth_cookie_<field>`.
4.  The `juanma_jwt_auth_pro_cookie_samesite` filter, which changes the final `SameSite`.

After that, `SameSite=None` is paired with `Secure` again. The rewrite to `Lax` happens only when `Secure` is false. Forcing `Secure` on leaves `None; Secure` in place, including over HTTP. Filters are listed on [Hooks and filters](/docs/hooks/).

````jwt-example {"id":"cookie-const","title":"wp-config.php"}
// example: keep the cookie on one path and SameSite=Lax
define( 'JWT_AUTH_COOKIE_PATH', '/' );
define( 'JWT_AUTH_COOKIE_SAMESITE', 'Lax' );
````

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L80-L140">override order</a>, <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L277-L330">constants</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/helpers.php#L208-L260">wp_auth_jwt_set_cookie()</a></p>

</section>

<section>

<a id="matrix"></a>

## Tested combinations

What a browser does with the cookie for a front end and a WordPress site on HTTP or HTTPS, tested in Chrome, is in the guide [Frontend and WordPress over HTTP and HTTPS](/blog/frontend-wordpress-http-https/). The short version: HTTPS on both sides always works; an HTTP front end can call an HTTPS site; an HTTPS front end cannot use an HTTP site.

</section>
