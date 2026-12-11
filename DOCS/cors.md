Since 1.3.0

<section>

<a id="allow-list"></a>

## The allow-list

A front end on another origin needs its origin on the plugin’s CORS list. Add one origin per line, with scheme and port, in _Settings → JuanMa JWT Auth Pro → General Settings → CORS Allowed Origins_.

Only a listed origin gets CORS headers. With an empty list, browsers refuse cross-origin requests to the REST API, and a `fetch` fails with `TypeError: Failed to fetch` before any cookie is involved. Same-origin requests, such as a dev-server proxy, need no entry.

The front end must also call with `credentials: 'include'` so the [refresh cookie](/docs/cookies/) is stored and sent.

</section>

<section>

<a id="rules"></a>

## Matching rules

*   The scheme and the port must match exactly: `https://app.example.com` does not match `https://app.example.com:443`.
*   Comparison ignores case and one trailing slash.
*   A line that is only `*` is ignored. It is never reflected and never combined with credentials.
*   A `*` inside a host matches exactly one DNS label. `https://*.example.com` matches `https://app.example.com` and not `https://a.b.example.com`. Each `*` is one label, so `https://*.*.example.com` matches two.

When the allow-list is on, the plugin removes WordPress core’s own REST CORS callback, which reflects any origin, so the list is the only CORS authority for REST responses.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/Cors.php#L1-L28">Cors.php rules</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/juanma-jwt-auth-pro.php#L199-L212">enabling CORS</a></p>

</section>

<section>

<a id="headers"></a>

## Headers sent

For a listed origin, responses and preflight (`OPTIONS`) answers carry:

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Header</th><th scope="col">Value</th></tr></thead><tbody><tr><td><code>Access-Control-Allow-Origin</code></td><td>The request’s origin, not <code>*</code>.</td></tr><tr><td><code>Access-Control-Allow-Credentials</code></td><td><code>true</code></td></tr><tr><td><code>Access-Control-Allow-Methods</code></td><td><code>GET, POST, PUT, DELETE, OPTIONS, PATCH</code></td></tr><tr><td><code>Access-Control-Allow-Headers</code></td><td><code>Authorization, Content-Type, X-Requested-With, X-WP-Nonce</code></td></tr><tr><td><code>Access-Control-Max-Age</code></td><td><code>86400</code></td></tr><tr><td><code>Vary</code></td><td><code>Origin</code></td></tr></tbody></table></div>

Checked with curl: a preflight from a listed origin got these headers, and a request from an origin that is not on the list got no `Access-Control-Allow-Origin` or `Access-Control-Allow-Credentials` header.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/Cors.php#L233-L251">headers</a></p>

</section>

<section>

<a id="cli"></a>

## Setting it from the command line

The list is stored in the `cors_allowed_origins` key of the `jwt_auth_pro_general_settings` option. This WP-CLI command replaces the whole option, so use the settings screen if you changed other general settings:

````jwt-example {"id":"cors-cli","title":"Terminal"}
wp option update jwt_auth_pro_general_settings '{"cors_allowed_origins":"http://localhost:5173\nhttps://app.example.com"}' --format=json
````

The guides show it in context: [WordPress Studio](/blog/jwt-auth-pro-with-wordpress-studio/#frontend) and [HTTP and HTTPS front ends](/blog/frontend-wordpress-http-https/).

</section>

<div class="next-prev"><a href="/docs/configuration/"><small>Previous</small>Settings and constants</a><a class="r" href="/docs/hooks/"><small>Next</small>Hooks and filters</a></div>
