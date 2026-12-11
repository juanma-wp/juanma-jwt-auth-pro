<section>

<a id="wordpress-studio"></a>

## Try JWT Auth Pro in WordPress Studio

Create a local WordPress site with the plugin, a signing secret and a demo account already set up. Use this demo to see the real API response and refresh cookie in your browser. WordPress Studio is free; you do not need a hosting plan or a WordPress.com account.

<p><a class="btn" href="https://wp.com/open?deep_link=add-site%3Fblueprint_url%3Dhttps%253A%252F%252Fraw.githubusercontent.com%252Fjuanma-wp%252Fjuanma-jwt-auth-pro%252Fmain%252Fassets%252Fblueprints%252Fblueprint.json" target="_blank" rel="noopener">Open in WordPress Studio ↗</a></p>

<p>Requires <a href="https://wordpress.studio/app/">WordPress Studio</a> installed on your computer. The link opens Studio’s <strong>Add site</strong> dialog with the demo Blueprint selected. Set <strong>Site name</strong> to <code>JuanMa JWT Auth Pro Demo</code>. Expand <strong>Advanced</strong>, set <strong>Domain name</strong> to <code>juanma-jwt-auth-pro-demo.local</code>, and turn on <strong>HTTPS</strong>. Then choose <strong>Add site</strong> to create your copy. Studio installs the latest plugin version published in the <a href="https://wordpress.org/plugins/juanma-jwt-auth-pro/">WordPress.org directory</a>; it does not install unreleased Git changes.</p>

<p>HTTPS lets you inspect the cookie’s <code>Secure</code> attribute as well as <code>HttpOnly</code>. Studio may ask you to trust its local certificate the first time you open the site. See <a href="https://wordpress.studio/docs/ssl-in-studio/">Studio’s HTTPS setup</a>.</p>

<figure class="shot"><img src="/assets/docs/wordpress-studio-demo-settings.png" width="800" height="1812" alt="WordPress Studio Add site dialog with the demo site name, custom domain juanma-jwt-auth-pro-demo.local, and HTTPS enabled in Advanced settings." loading="lazy"><figcaption>In <strong>Add site</strong>, set the demo name and expand <strong>Advanced</strong> to enable the custom HTTPS domain.</figcaption></figure>

<p>Want to try it without installing an app? <a href="https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/juanma-wp/juanma-jwt-auth-pro/main/assets/blueprints/blueprint.json" target="_blank" rel="noopener">Open the Playground demo</a>. Playground runs PHP in WebAssembly and keeps cookies in its own runtime, so use Studio when you want to inspect browser cookie behavior.</p>

</section>

<section>

<a id="get-an-access-token"></a>

## Get an access token and refresh cookie

1. In Studio, wait for the site to finish creating. Open its site menu and choose **Open in → WordPress admin**. Studio opens the dashboard in its built-in browser and signs you in.
2. In Studio’s address bar, choose **Open in browser** (the arrow icon). Use that external browser for the rest of this guide; its developer tools can inspect the API request and cookie. Studio’s built-in browser is not the one to use for these inspection steps.
3. In the external browser, open **Settings → JuanMa JWT Auth Pro → API Documentation**.
4. Expand **POST /token** and choose **Try it out** if needed.
5. Use the demo account:

   * Username: `playground-demo`
   * Password: `playground-demo`

6. Choose **Execute**.

The actual response should be `200` and its JSON should contain `data.access_token`. The refresh token is a browser cookie, not part of that JSON response.

<figure class="shot"><img src="/assets/docs/wordpress-studio-open-in-browser.png" width="1954" height="238" alt="WordPress Studio admin view with the Open in browser arrow button highlighted in its address bar." loading="lazy"><figcaption>Open the admin page in your regular browser before using the browser’s Network and Application developer tools.</figcaption></figure>

</section>

<section>

<a id="inspect-browser-cookie"></a>

## See the cookie in your browser

Open your browser’s developer tools (usually **F12** or **⌘⌥I**) and inspect the request and browser storage:

1. In **Network**, select the **POST /token** request. Under **Headers → Response Headers**, find `Set-Cookie`. This is where the server sends the cookie to the browser.
2. In **Application → Storage → Cookies**, select your Studio site and find `wp_jwt_refresh_token`. Check its **HttpOnly** column. On a site using HTTPS, also check **Secure**.
3. The cookie value is intentionally hidden from page JavaScript, so it will not appear in `document.cookie` or the Swagger response body.

These are browser developer tools; WordPress Studio’s **Database** view below shows the associated session record, not the cookie itself.

</section>

<section>

<a id="verify-the-token"></a>

## Verify the access token

1. Copy `data.access_token` from the actual response body in the request’s **Response** tab.
2. Choose **Authorize** and paste the token into the Bearer authentication field.
3. Expand **GET /verify**, choose **Try it out** if needed, then choose **Execute**.

The response should be `200` with `data.valid: true` and the `playground-demo` user. This confirms the access token works on an authenticated REST route.

</section>

<section>

<a id="try-refresh-and-logout"></a>

## Try refresh and logout

The API Documentation page and the API share the local WordPress site, so the browser sends its refresh cookie on these requests.

* **POST /refresh** takes no body. Execute it to get a new access token; the refresh cookie is rotated.
* **POST /logout** takes no body. Execute it to revoke the refresh token and clear the cookie. A later refresh request should return `401 invalid_refresh_token`.

For other errors, see [Errors](/docs/errors/). For cookie attributes and browser behavior, see [Cookies](/docs/cookies/).

</section>

<section>

<a id="inspect-session-records"></a>

## Inspect session records in the database

Each successful **POST /token** creates a refresh-token session. To inspect its database row in Studio:

1. Return to the WordPress Studio window.
2. Open the site menu and choose **Tools → Database** (or add a **Database** tab in the preview).
3. Open `wp_jwt_refresh_tokens`. If the WordPress table prefix differs, look for a table ending in `_jwt_refresh_tokens`.
4. Find the newest row for the demo user. An active session has `is_revoked` set to `0`; after **POST /logout**, that row is marked `1`. A refresh rotates the token: it revokes the old row and creates a new one.

The table stores a hash in `token_hash`, not the refresh token from the HTTP-only cookie. Useful columns include `user_id`, `issued_at`, `expires_at`, `user_agent`, `ip_address` and `is_revoked`. These records belong to this local demo site; they do not come from or change your own WordPress database. See [Sessions](/docs/sessions/) for the plugin’s session screen and REST routes.

</section>

<section>

<a id="playground-alternative"></a>

## Use the browser-only Playground alternative

Playground is useful for a fast API walkthrough, but it emulates the PHP server in the browser. Its runtime manages cookies separately from the browser’s normal cookie storage, so **Application → Cookies** may not show the refresh cookie as it would on a regular site. Use WordPress Studio for the cookie inspection steps above.

Playground’s Terminal runs PHP snippets or WP-CLI commands; it is not a Bash shell, so it cannot run `curl`. Studio’s **Open in → Terminal** opens a system terminal if you want to make HTTP requests with `curl` against your local site.

</section>
