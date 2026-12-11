<section>

<a id="install"></a>

## Install

Install and activate the plugin from the [WordPress.org plugin directory](https://wordpress.org/plugins/juanma-jwt-auth-pro/), or copy `plugin/juanma-jwt-auth-pro/` from the [GitHub repository](https://github.com/juanma-wp/juanma-jwt-auth-pro) into `wp-content/plugins/`.

To try it on a preconfigured local site, use the [WordPress Studio demo](/docs/try/). It includes a test user and signing secret. To have a coding agent create the local site and run this curl flow, see [Use JWT Auth Pro with an AI agent](/blog/use-jwt-auth-pro-with-ai-agents/). To configure your own environment, follow the [WordPress Studio](/blog/jwt-auth-pro-with-wordpress-studio/) or [wp-env](/blog/jwt-auth-pro-with-wp-env/) guide.

</section>

<section>

<a id="secret"></a>

## Set the secret

A secret of 32 or more characters signs the access tokens. Without one the plugin shows an admin notice and cannot issue tokens. Define it in `wp-config.php`:

````jwt-example {"id":"qs-config","title":"wp-config.php"}
// required: signs the tokens (32+ characters)
define( 'JMJAP_SECRET', 'replace-with-a-long-random-secret' );

// optional: lifetimes in seconds
define( 'JMJAP_ACCESS_TTL', 3600 );      // 1 hour
define( 'JMJAP_REFRESH_TTL', 2592000 );  // 30 days
````

You can also set the secret, and generate one, in _Settings → JuanMa JWT Auth Pro_. A constant in `wp-config.php` takes priority over the settings page. See [Settings and constants](/docs/configuration/#secret) for the rules.

</section>

<section>

<a id="calls"></a>

## Make the first calls

These [curl](https://curl.se/) commands use a cookie jar so the refresh-token cookie is stored and sent back, and [jq](https://jqlang.org/) to read `data.access_token` from the login response. Replace `SITE`, the username and the password. On a production site use HTTPS: the refresh cookie is [always Secure](/docs/cookies/#https) there, and curl does not send a Secure cookie over HTTP. Without `jq`, copy `data.access_token` from the response by hand.

````jwt-example {"id":"qs-curl","title":"Terminal"}
SITE=https://example.com

# 1. log in: the refresh cookie goes in the jar, the access token in the body
LOGIN=$(curl -s -c jar.txt -X POST "$SITE/wp-json/jwt/v1/token" \
  -H 'Content-Type: application/json' \
  -d '{"username":"demo","password":"the-account-password"}')
ACCESS_TOKEN=$(printf '%s' "$LOGIN" | jq -r '.data.access_token')

# 2. call the API with the access token
curl -s "$SITE/wp-json/jwt/v1/verify" \
  -H "Authorization: Bearer $ACCESS_TOKEN"

# 3. get a new access token with the cookie (the refresh token is replaced)
curl -s -b jar.txt -c jar.txt -X POST "$SITE/wp-json/jwt/v1/refresh"

# 4. log out
curl -s -b jar.txt -c jar.txt -X POST "$SITE/wp-json/jwt/v1/logout"
````

In a browser, use `credentials: 'include'` on every call to these routes so the browser stores and sends the cookie:

````jwt-example {"id":"qs-js","title":"JavaScript"}
// Same origin: leave API empty. A front end on another origin sets the
// WordPress URL, adds its own origin to CORS Allowed Origins, and still
// sends credentials.
const API = ''; // e.g. 'https://example.com'

const res = await fetch(`${API}/wp-json/jwt/v1/token`, {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  credentials: 'include',
  body: JSON.stringify({ username, password }),
});
const { data } = await res.json();
const { access_token } = data;

// later, when the access token expires
const refreshed = await fetch(`${API}/wp-json/jwt/v1/refresh`, {
  method: 'POST',
  credentials: 'include',
});
const next = (await refreshed.json()).data.access_token;
````

If the front end runs on another origin, add that origin to the [CORS allow-list](/docs/cors/) and use the WordPress site’s absolute URL in `API`. CORS permission does not replace the cookie rules: both sides need HTTPS for a cross-site refresh cookie.

On a `401 invalid_token`, call `/refresh` once and retry the request. On a `401 token_revoked` (since 1.4.0), the user’s sessions were revoked account-wide or their password changed: sign in again. The [Errors reference](/docs/errors/#token_revoked) lists both.

</section>

<section>

<a id="next"></a>

## Next steps

*   [Endpoints](/docs/endpoints/): request and response for every route.
*   [Credentials](/docs/credentials/): which passwords `/token` accepts.
*   [Cookies](/docs/cookies/) and [CORS](/docs/cors/): what a browser front end needs.
*   [Errors](/docs/errors/): the error codes and what to do about them.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/juanma-jwt-auth-pro.php#L340-L366">juanma-jwt-auth-pro.php</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-auth-pro-admin-settings.php#L486-L495">class-jwt-auth-pro-admin-settings.php</a></p>

</section>
