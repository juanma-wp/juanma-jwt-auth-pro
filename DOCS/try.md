<section>

<a id="playground"></a>

## Try JWT Auth Pro in Playground

This separate WordPress site opens in your browser with JWT Auth Pro installed, a signing secret configured and a test account ready. You do not need a WordPress host, local setup or a real account, and the demo does not touch your own site.

<p><a class="btn" href="https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/juanma-wp/juanma-jwt-auth-pro/main/assets/blueprints/blueprint.json" target="_blank" rel="noopener">Open the Playground demo ↗</a></p>

The blueprint installs the latest version published in the [WordPress.org plugin directory](https://wordpress.org/plugins/juanma-jwt-auth-pro/). It does not install code that is only on a Git branch or in an unreleased change. Playground may autosave the site in this browser; choose **New Playground** in its bottom toolbar for a clean copy. Use the demo password below only in Playground.

</section>

<section>

<a id="get-an-access-token"></a>

## Get an access token

1. Open the Playground demo. It signs you in to WordPress and opens **JuanMa JWT Auth Pro → API Documentation**. If it opens another screen, choose that tab in the plugin settings.
2. Expand **POST /token**. If the request editor is not already open, choose **Try it out**.
3. Replace the sample username and password with the test account:

   * Username: `playground-demo`
   * Password: `playground-demo`

4. Choose **Execute**.

The response should be `200` and its JSON body should contain `data.access_token`. The browser stores the refresh token in an HTTP-only cookie; JavaScript and the page cannot read it.

</section>

<section>

<a id="verify-the-token"></a>

## Verify the token

1. Copy `data.access_token` from the login response.
2. Choose **Authorize** and paste the token into the Bearer authentication field.
3. Expand **GET /verify**. If the request editor is not already open, choose **Try it out**, then choose **Execute**.

The response should be `200` with `data.valid: true` and the `playground-demo` user. This confirms the access token works on an authenticated REST route.

</section>

<section>

<a id="try-refresh-and-logout"></a>

## Try refresh and logout

The API Documentation page and the API are on the same Playground site, so the browser sends the refresh cookie on these requests.

* **POST /refresh** takes no body. Execute it to get a new access token; the refresh cookie is rotated.
* **POST /logout** takes no body. Execute it to revoke the refresh token and clear the cookie. A later refresh request should return `401 invalid_refresh_token`.

For other errors, see [Errors](/docs/errors/). For the cookie and browser rules, see [Cookies](/docs/cookies/).

</section>

<section>

<a id="inspect-session-records"></a>

## Inspect session records in the database

Each successful **POST /token** creates a refresh-token session. To inspect its database row:

1. In the Playground, open **Database** from the toolbar at the bottom of the screen.
2. Open the table named `wp_jwt_refresh_tokens`. If the WordPress table prefix is different, look for a table ending in `_jwt_refresh_tokens`.
3. Find the newest row for the demo user. An active session has `is_revoked` set to `0`; after **POST /logout**, that row is marked `1`. A refresh rotates the token: it revokes the old row and creates a new one.

The table stores a hash in `token_hash`, not the refresh token from the HTTP-only cookie. Useful columns include `user_id`, `issued_at`, `expires_at`, `user_agent`, `ip_address` and `is_revoked`. These records are for the temporary Playground site; they do not come from or change your own WordPress database. See [Sessions](/docs/sessions/) for the plugin’s session screen and REST routes.

</section>

<section>

<a id="about-playground-terminal"></a>

## About the Playground Terminal

The Terminal in the Playground tools can run PHP snippets or WP-CLI commands; it is not a Bash shell, so you cannot paste a `curl -X POST …` command there. Use **Try it out** above for the first HTTP requests. It sends requests from the same site and lets the browser handle the refresh cookie.

If you want to run the [curl quick start](/docs/quick-start/#calls), use a shell on a WordPress site you control. The Playground site runs in your browser, so its temporary URL is not a replacement for a normal locally hosted or public WordPress site.

</section>
