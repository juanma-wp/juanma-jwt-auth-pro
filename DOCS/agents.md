<section>

<a id="what-it-does"></a>

## Let an agent run the demo

A coding agent can create a local WordPress site with this plugin and exercise the whole token lifecycle — log in, verify, refresh, log out — without a browser and without Docker. Every step is a terminal command with a result the agent can check itself, so you get a pass-or-fail report instead of a screenshot.

Use it to let an agent try the plugin before you adopt it, reproduce a problem on a clean site, or write client code against a real API.

One thing an agent cannot do is inspect the refresh cookie in browser developer tools. That needs a person and a browser: see [Try it in WordPress Studio](/docs/try/).

</section>

<section>

<a id="prompt"></a>

## The prompt

Paste this into your agent. It needs [Node.js](https://nodejs.org/) 22 or later and installs the rest itself.

````jwt-example {"id":"agents-prompt","title":"Prompt"}
Set up a local WordPress site with the JuanMa JWT Auth Pro demo and verify its
token lifecycle from the terminal. Do not use a browser. Report pass or fail for
each expected result.

1. If `studio --version` fails, install the WordPress Studio CLI:
   npm install -g wp-studio

2. Create the demo site. The Blueprint installs the plugin, a signing secret and
   a demo account:
   studio create --path ./jwt-auth-pro-demo --name jwt-auth-pro-demo \
     --blueprint https://raw.githubusercontent.com/juanma-wp/juanma-jwt-auth-pro/main/assets/blueprints/blueprint.json \
     --skip-browser

3. From ./jwt-auth-pro-demo, read the site URL: the siteUrl field of
   `studio status --format json`.

4. Call these routes with curl, reusing one cookie jar for every call, signed in
   as the demo account playground-demo / playground-demo:
   POST /wp-json/jwt/v1/token
   GET  /wp-json/jwt/v1/verify    with Authorization: Bearer <data.access_token>
   POST /wp-json/jwt/v1/refresh
   POST /wp-json/jwt/v1/logout
   POST /wp-json/jwt/v1/refresh   again, to confirm the session is gone

5. Expected results:
   - /token returns 200, a data.access_token, and a Set-Cookie header for
     wp_jwt_refresh_token marked HttpOnly
   - /verify returns 200, data.valid is true and data.user.username is
     playground-demo
   - the first /refresh returns 200 and the cookie value in the jar changes
   - /logout returns 200
   - the second /refresh returns 401 with missing_refresh_token, because logout
     cleared the cookie

Tell me the site URL when you finish. Delete the site with
`studio delete ./jwt-auth-pro-demo` only when I ask for it.
````

The [WordPress Studio CLI](https://wordpress.studio/docs/cli/) runs a site on a bundled PHP binary with SQLite, so there is nothing to install beyond the CLI itself and no container to manage.

</section>

<section>

<a id="commands"></a>

## What the agent runs

The same steps, if you want to follow along or put them in a script. `siteUrl` ends in a slash, so the paths below do not repeat it.

````jwt-example {"id":"agents-curl","title":"Terminal"}
# 1. create the site: plugin, secret and demo account come from the Blueprint
studio create --path ./jwt-auth-pro-demo --name jwt-auth-pro-demo \
  --blueprint https://raw.githubusercontent.com/juanma-wp/juanma-jwt-auth-pro/main/assets/blueprints/blueprint.json \
  --skip-browser
cd jwt-auth-pro-demo

# 2. the site URL, as JSON an agent can parse
SITE=$(studio status --format json | jq -r .siteUrl)

# 3. log in: the refresh cookie goes in the jar, the access token in the body
LOGIN=$(curl -s -c jar.txt -X POST "${SITE}wp-json/jwt/v1/token" \
  -H 'Content-Type: application/json' \
  -d '{"username":"playground-demo","password":"playground-demo"}')
ACCESS_TOKEN=$(printf '%s' "$LOGIN" | jq -r '.data.access_token')

# 4. call the API with the access token
curl -s "${SITE}wp-json/jwt/v1/verify" -H "Authorization: Bearer $ACCESS_TOKEN"

# 5. rotate the refresh token, then end the session
curl -s -b jar.txt -c jar.txt -X POST "${SITE}wp-json/jwt/v1/refresh"
curl -s -b jar.txt -c jar.txt -X POST "${SITE}wp-json/jwt/v1/logout"
curl -s -b jar.txt -X POST "${SITE}wp-json/jwt/v1/refresh"   # 401
````

The commands use [curl](https://curl.se/) and [jq](https://jqlang.org/). `studio wp` runs [WP-CLI](https://wp-cli.org/) against the site if the agent needs to change a setting or read the database.

</section>

<section>

<a id="expected"></a>

## What you should see

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Call</th><th scope="col">Expected result</th></tr></thead><tbody><tr><td><code>POST /token</code></td><td><code>200</code>, with <code>data.access_token</code> in the body and <code>Set-Cookie: wp_jwt_refresh_token=…; HttpOnly</code> in the headers.</td></tr><tr><td><code>GET /verify</code></td><td><code>200</code>, <code>data.valid</code> is <code>true</code> and <code>data.user.username</code> is <code>playground-demo</code>.</td></tr><tr><td><code>POST /refresh</code></td><td><code>200</code>, a new access token, and a different cookie value in the jar: the refresh token was rotated.</td></tr><tr><td><code>POST /logout</code></td><td><code>200</code>, and the cookie is cleared from the jar.</td></tr><tr><td><code>POST /refresh</code> again</td><td><code>401</code> with <code>missing_refresh_token</code>, because logout cleared the cookie. See <a href="/docs/errors/#refresh">the refresh errors</a>.</td></tr></tbody></table></div>

Those five results are the whole point of the run: an agent can assert them without looking at a screen.

</section>

<section>

<a id="no-https"></a>

## Why this works over plain HTTP

WordPress reports a Studio site as a local environment, so the plugin sets the refresh cookie without the `Secure` attribute, and curl stores it and sends it back over `http://localhost`. On a production site that cookie is [always Secure](/docs/cookies/#https) and curl will not send it over HTTP.

Studio can serve a `.local` domain over HTTPS with `studio create --domain … --https`, but adding the domain to your hosts file and trusting the local certificate need your computer’s administrator password, so an agent cannot finish that on its own. See [Studio’s HTTPS setup](https://wordpress.studio/docs/ssl-in-studio/).

</section>

<section>

<a id="limits"></a>

## What this run does not show

A cookie jar is not browser storage. This run proves the refresh cookie is issued, sent back and rotated. It does not show how a browser treats it: `HttpOnly` keeping it away from page JavaScript, or `Secure` over HTTPS. For that, open developer tools and follow [Try it in WordPress Studio](/docs/try/).

The Blueprint installs the release published on [WordPress.org](https://wordpress.org/plugins/juanma-jwt-auth-pro/), not unreleased Git changes.

</section>

<section>

<a id="mcp"></a>

## Tools instead of commands

The Studio CLI also ships an MCP server, so an agent can create, start and query sites as tool calls rather than shell commands. In Claude Code:

````jwt-example {"id":"agents-mcp","title":"Terminal"}
claude mcp add wordpress-studio -- studio mcp
````

Other clients run `studio mcp`. See [Studio for agents](https://wordpress.studio/agents/). The curl steps above do not change: only the site setup moves from commands to tools.

</section>

<section>

<a id="next"></a>

## Next steps

*   [Quick start](/docs/quick-start/#calls): the same calls against your own site, plus the browser version with `credentials: 'include'`.
*   [Endpoints](/docs/endpoints/): request and response for every route.
*   [Errors](/docs/errors/): every error code and what to do about it.
*   [Try it in WordPress Studio](/docs/try/): the browser demo, with the cookie in developer tools.

<div class="callout next"><span class="label">How this page was checked</span><p>The Blueprint created a local site with WordPress Studio CLI 2.5.0, plugin 1.4.2 and WordPress 7.2. The five HTTP results above were reproduced with an HTTP client on December 12, 2026. The displayed curl commands were not rerun in this check.</p></div>

</section>
