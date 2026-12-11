---
{
  "title": "Build a My Account page with connected devices using JWT Auth Pro",
  "date": "2026-12-10",
  "description": "Try Harbor with WordPress Studio: configure HTTPS, JWT Auth Pro and CORS, then list and revoke your refresh sessions from the published React dashboard.",
  "category": "Build a product",
  "lead": "Try Harbor with a local WordPress Studio site and the published React app. List your refresh sessions, revoke one or all, and check what happens to an access token already issued.",
  "applies": "Applies to JuanMa JWT Auth Pro 1.3.0"
}
---

<ul class="post-meta" aria-label="Article details"><li>React, Vite and wp-env</li><li>Quick start requires WordPress Studio</li><li><a href="/examples/harbor-source.zip">Download Harbor source</a></li></ul>

Harbor is a small account dashboard built against JuanMa JWT Auth Pro **1.3.0**. It lists the signed-in user's refresh sessions and lets them revoke one or all. It also makes one detail visible: revoking a refresh session does not invalidate the access JWT already issued.

<section>

<h2 id="quick-start">Quick start</h2>

**Required: [WordPress Studio](https://wordpress.studio/) installed on your computer.** This path uses the [published Harbor app](https://juanma-wp.github.io/juanma-jwt-auth-pro-examples/my-account-devices/) and a WordPress site running in Studio on the same computer. You do not need Node.js, npm, Git, Docker, a hosting plan or a WordPress.com account to try it.

Before starting, have internet access to download the plugin and open Harbor, and permission to add a local domain and trust Studio's certificate on your computer. To test two independent sessions, use two browser profiles or two browsers. Both must trust your Studio site and allow its refresh cookie. Private browsing may block that cookie.

<h3 id="1-create-your-wordpress-site-in-studio">1. Create your WordPress site in Studio</h3>

Open Studio, choose **Add site → Blank site**, and name it **Harbor**. Open **Advanced**. Set **Domain name** to `harbor.wp.local` and turn on **HTTPS**. Under **WordPress credentials**, choose **Change** and set a WordPress username and password you will use later in Harbor. These are your local site's credentials, not a WordPress.com or GitHub login.

Choose **Add site**. Approve the operating system prompt to add the domain, and follow Studio's certificate-trust instructions. On macOS, this includes trusting the Studio CA in Keychain Access. See the [official Studio HTTPS steps](https://wordpress.studio/docs/ssl-in-studio/) for your operating system.

**Check:** open `https://harbor.wp.local` in your browser. The site must load without a certificate warning. Keep Studio and this site running throughout the demo. This address is local to your computer; a browser on another computer or a phone cannot use it.

<h3 id="2-install-and-configure-jwt-auth-pro">2. Install and configure JWT Auth Pro</h3>

In Studio, open **WP Admin** for Harbor. In WordPress, choose **Plugins → Add New Plugin → Upload Plugin**, upload the [JWT Auth Pro 1.3.0 plugin zip](https://downloads.wordpress.org/plugin/juanma-jwt-auth-pro.1.3.0.zip), and activate it. Use this installable plugin zip, rather than GitHub's source-code zip. Harbor needs no companion PHP plugin.

Open **Settings → JuanMa JWT Auth Pro**:

*   In **JWT Settings**, choose **Generate New Secret**, then **Save Changes**. Keep the generated secret in WordPress; Harbor never asks you to copy it. If the screen says `JMJAP_SECRET` already comes from `wp-config.php`, that configured secret takes precedence.
*   In **General Settings**, add `https://juanma-wp.github.io` to **CORS Allowed Origins**, then save. Enter the origin only: no trailing slash and no `/juanma-jwt-auth-pro-examples/` path. If your plugin version shows a CORS enable switch, enable it.

**Check:** the plugin is active, its signing secret is configured, and the saved CORS list contains the origin above. A browser already signed in to wp-admin does not automatically sign in to Harbor.

<h3 id="3-connect-the-published-app">3. Connect the published app</h3>

Open [Harbor on GitHub Pages](https://juanma-wp.github.io/juanma-jwt-auth-pro-examples/my-account-devices/) in a browser on this same computer. On **Connect a site**, enter `https://harbor.wp.local` and choose **Connect**. If your browser requests local-network access for the app, allow it to reach this local site.

Use the WordPress site address, not the app address, a `/wp-admin` address or a REST endpoint. The app checks `/wp-json/` and falls back to `?rest_route=` for plain permalinks. Only the site URL is stored as `harbor.wpUrl`.

**Check:** Harbor shows its sign-in form. Enter the WordPress username and password you set in Studio in step 1. There is no shared Harbor demo account for Studio. After signing in, your name and at least one refresh session should appear.

<h3 id="4-try-session-revocation">4. Try session revocation</h3>

Open the published app in another browser profile on the same computer. Connect it to the same Studio URL and sign in with the same WordPress user. Two tabs in one profile share a cookie and are not independent sessions for this experiment.

In the first browser, choose **Reload sessions**. Choose **Revoke all sessions**, confirm, and immediately choose **Check original access token**. The access JWT should still be accepted until its expiry. Reload the page: the revoked refresh session can no longer restore your login, so Harbor returns to sign-in. This revokes JWT refresh sessions, not your wp-admin login cookie.

<h3 id="if-a-step-does-not-work">If a step does not work</h3>

*   **The Studio URL does not load directly:** start that site in Studio, check its custom domain and HTTPS, and finish certificate trust before returning to Harbor.
*   **The URL loads but Connect fails:** save the CORS origin from step 2, check any local-network permission, and confirm the plugin is active. Harbor displays the underlying connection problem.
*   **Sign-in fails:** use a WordPress user on this Studio site with a known password. Studio's automatic wp-admin login is not a password. Open WP Admin from Studio, go to **Users → Profile**, set a new password and save it, then use that password in Harbor. Check the plugin's signing secret if the error concerns configuration.
*   **Sign-in works but a reload loses it:** the browser may be blocking the cross-site refresh cookie. Check its site-specific cookie settings and the same-site deployment options in the HTTPS guide. Running the frontend on localhost alone does not remove the cross-site cookie requirement. CORS permission alone does not permit cookies.

<h3 id="refresh-cookies-across-sites">Refresh cookies across sites</h3>

GitHub Pages and the Studio domain are different sites. Refresh needs an HTTPS WordPress endpoint and a `SameSite=None; Secure` HttpOnly refresh cookie. The browser sends the cookie with credentialed requests. The plugin chooses these HTTPS cross-site attributes unless cookie constants override them.

Browsers that block third-party cookies may prevent restoration after a successful password login. Use a browser profile that permits the cookie for this test; do not assume every browser will restore the session. For deployment choices and cookie overrides, see the [HTTP and HTTPS guide](https://jwt-auth-pro.juanma.codes/blog/frontend-wordpress-http-https/) and the [cookie reference](https://jwt-auth-pro.juanma.codes/docs/cookies/).

</section>

<section>

<h2 id="what-you-are-building">What you are building</h2>

The account screen shows the user's display name, email and roles, followed by a paginated list of active refresh sessions. Each row shows its ID, user agent, IP address, creation and expiry. Revocation asks for confirmation because the selected row may be this browser's session.

A refresh session is not a unique physical device. A browser can create multiple sessions, and a user agent is descriptive text rather than a reliable device identity. Version 1.3.0 does not expose a current-session marker or last-activity timestamp. Harbor does not infer either from the IP or user agent.

The React app uses a hash router for GitHub Pages. Settings and login are public; the account screen requires authentication. Registration and password reset open native `wp-login.php` pages. WordPress registration must be enabled to create an account. WordPress's redirect rules may leave you on its own host; return to Harbor after setting or resetting your password.

</section>

<section>

<h2 id="the-architecture">The architecture</h2>

The access JWT lives in JavaScript memory. The opaque refresh token lives in the plugin's HttpOnly cookie. The frontend never reads the refresh token or writes either token to localStorage or sessionStorage.

The shared connection package handles site validation and REST URL construction. This example reuses Fieldnote's authentication implementation, with Harbor-specific storage keys, refresh locks and broadcast channel. Concurrent 401 responses share a refresh; the request retries once. Web Locks and BroadcastChannel coordinate refresh rotation across tabs.

Normal account requests use `src/lib/api.ts`. The expiry experiment uses `verifyRequest` directly so it cannot hide the original JWT's expiry behind a refresh.

</section>

<section>

<h2 id="develop-the-frontend-against-your-studio-site">Develop the frontend against your Studio site</h2>

**Required:** the working Studio site from the quick start, Node.js 22.12+ or a newer supported LTS release, npm and Git. Docker is not used in this path. If you download the source archive instead, unzip it with the sibling `packages/wp-connect/` folder intact; that folder is required by the app's imports.

From a terminal, clone the examples repository and start Vite:

<div class="term"><pre><code class="language-bash">git clone https://github.com/juanma-wp/juanma-jwt-auth-pro-examples.git&#10;cd juanma-jwt-auth-pro-examples/my-account-devices&#10;npm ci&#10;npm run dev&#10;</code></pre></div>

Keep this terminal open. Open `http://localhost:5174`, enter your Studio site's HTTPS URL, and connect. In **Settings → JuanMa JWT Auth Pro → General Settings → CORS Allowed Origins**, add `http://localhost:5174` on its own line, keeping the GitHub Pages origin if you still use the published app. These are two different frontend origins and each needs its own allow-list entry. Localhost and the Studio domain are still different sites, so the refresh-cookie restriction still applies. Use the same Studio WordPress credentials as before.

`npm run dev` starts only the frontend. It does not create WordPress, install the plugin or create a user. An empty connection form is expected. Stop Vite with Ctrl+C; start and stop WordPress separately in Studio.

</section>

<section>

<h2 id="alternative-run-wordpress-with-docker-and-wp-env">Alternative: run WordPress with Docker and wp-env</h2>

**Required:** Node.js 22.12+ or a newer supported LTS release, npm, Git, a running Docker engine and Bash. On Windows, run the seed script from a Bash-capable environment. This path creates a separate WordPress site; it does not modify or use your Studio site.

From `my-account-devices/`, after `npm ci`, run:

<div class="term"><pre><code class="language-bash">npm run demo&#10;</code></pre></div>

The command starts WordPress at `http://localhost:8890`, installs JWT Auth Pro 1.3.0, seeds the site, then starts Harbor at `http://localhost:5174` and points it at that WordPress. Ports 8890 and 5174 must be free. Stop the Studio frontend first if it already occupies 5174.

**Docker-only account:** `harbor` / `harbor-local-demo`. These credentials are created by `npm run wp:seed` for this local Docker site and do not exist on Studio or a remote WordPress. The signing constant in `.wp-env.json` is also a development placeholder. Subsequent seed runs keep an existing user's password.

Stop Vite with Ctrl+C, then stop Docker WordPress from the example folder with `npm run wp:stop`. The `wp:start`, `wp:seed` and `test:integration` commands belong to this Docker setup; do not run them to configure Studio.

</section>

<section>

<h2 id="list-only-the-current-user-s-sessions">List only the current user's sessions</h2>

The sessions endpoint treats an administrator differently: without a `user` parameter, an administrator can receive sessions belonging to everyone. An account dashboard should explicitly ask for its own user ID, obtained from the server-verified authenticated user:

<div class="term"><pre><code class="language-ts">api.get(wpRest('/jwt/v1/sessions', {&#10;  user: user.id,&#10;  page: 1,&#10;  per_page: 10,&#10;}))&#10;</code></pre></div>

The response is a plain `{ items, total }` object. It is not the `{ success, data }` envelope used by login. `items` contains the session rows. `created_at` and `expires_at` are Unix seconds, converted to milliseconds for JavaScript dates. `ip_address` and `user_agent` may be absent or empty; the UI labels missing values as not recorded.

The server enforces ownership and permissions. Filtering in React is not an authorization boundary. Harbor never offers an account picker for other users.

</section>

<section>

<h2 id="revoke-one-session-or-all-sessions">Revoke one session or all sessions</h2>

The individual action sends:

<div class="term"><pre><code class="language-ts">await api.delete(wpRest(`/jwt/v1/sessions/${session.id}`))&#10;</code></pre></div>

The account-wide action sends:

<div class="term"><pre><code class="language-ts">await api.delete(wpRest('/jwt/v1/sessions', { user: user.id }))&#10;</code></pre></div>

Both endpoints return **204 No Content**. The client handles that status before attempting to parse JSON. After a successful delete, Harbor resets pagination and reloads the list. Network and permission errors remain visible, and the confirmation stays available for another attempt.

Refresh rotation can replace a session row while this screen is open. If a row has already disappeared, the server can return 404. Reload the list to see the current rows.

</section>

<section>

<h2 id="an-access-token-outlives-revocation">An access token outlives revocation</h2>

Revocation blocks refresh. It does not recall access JWTs that have already been signed. Try this with the local demo:

1.  Sign in in two independent browsers or profiles. Tabs in one profile share the refresh cookie and coordinate tokens, so they are not independent devices.
2.  Reload the list in the first browser. Both logins should have active sessions.
3.  Select **Revoke all sessions** and confirm. This also revokes the first browser's refresh session.
4.  Immediately select **Check original access token**. The server can still accept it until the expiry shown on screen.
5.  Reload the app. Silent refresh now fails and the app requires sign-in again.

The experiment keeps the original JWT only in component memory and calls `GET /jwt/v1/verify` with its Bearer header. It does not refresh or retry. This makes the observed result about that JWT, rather than a replacement token. Normal automatic refresh can also discover revocation and return the user to login before they reload.

Revoking a single row may leave this browser signed in if that row belonged to the other browser. The API does not tell Harbor which row represents the current browser. Changing a password also revokes refresh sessions under the plugin's default policy, while existing access JWTs remain subject to their own expiry.

</section>

<section>

<h2 id="the-cors-allow-list-since-1-3-0">The CORS allow-list since 1.3.0</h2>

The configured origin must match the frontend scheme, host and port. Use `http://localhost:5174` for local development and `https://juanma-wp.github.io` for the Pages deployment. Do not include `/juanma-jwt-auth-pro-examples/my-account-devices/` in the allow-list.

CORS permission does not override cookie policy or authorize access to another user's sessions. Harbor's settings screen checks the site and reports connection problems before login.

</section>

<section>

<h2 id="limits">Limits</h2>

The list describes refresh sessions, not live connections or verified device identities. No last-seen field or current-device badge is available in this API. Revocation blocks renewal; an already issued access JWT can continue working until expiry. Third-party cookie restrictions can prevent cross-site restoration. The quick start requires a running local Studio site; the optional wp-env path requires Docker.

After `npm ci`, run `npm test` and `npm run build` from `my-account-devices/`. These checks need Node and npm, not Studio or Docker. The optional `npm run test:integration` additionally requires `npm run wp:start` and `npm run wp:seed`; it revokes all refresh sessions of the seeded Docker `harbor` account on port 8890 and never targets your configured Studio or remote site. The root manifest registers Harbor for the existing GitHub Pages build. The companion guide is published on the Spacefast site.

</section>

<section>

<h2 id="verification">Verification</h2>

The current example passes 22 automated tests and the combined GitHub Pages build. The startup tests cover the Studio-first empty URL, the Docker launcher’s explicit backend URL, and the published build’s isolation from local backend settings.

The Studio setup steps were checked against the official Studio documentation. The automatic integration check uses Docker; it is not an end-to-end test of the Studio desktop application.

</section>
