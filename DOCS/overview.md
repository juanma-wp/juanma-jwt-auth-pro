<section>

## Try it in WordPress Studio

Open the preconfigured [WordPress Studio demo](/docs/try/). It creates a local WordPress site with the plugin, a signing secret and a test account already set up. Use the linked guide to make a login request and inspect the refresh cookie in your browser. Studio is free and does not require a WordPress.com account. A [browser-only Playground demo](/docs/try/#playground-alternative) is also available for a quick API walkthrough.

</section>

<section>

<a id="flow"></a>

## The token flow

A front end or app signs a user in with their WordPress username and password, a passkey, or an email one-time code, then calls the REST API with a short-lived access token. When that token expires, a refresh token kept in an HTTP-only cookie gets a new one. All routes live under `/wp-json/jwt/v1`. Email codes and the option to disable password login on `POST /token` are off until you turn them on.

1.  **Log in.** `POST /jwt/v1/token` returns an access token in the response body and sets the refresh-token cookie. [Reference](/docs/endpoints/#token)
2.  **Call the REST API.** Send the access token in the `Authorization: Bearer` header. `GET /jwt/v1/verify` returns the current user. [Reference](/docs/endpoints/#verify)
3.  **Refresh.** `POST /jwt/v1/refresh` exchanges the cookie for a new access token, and replaces the refresh token. [Reference](/docs/endpoints/#refresh)
4.  **Log out.** `POST /jwt/v1/logout` revokes the refresh token and deletes the cookie. [Reference](/docs/endpoints/#logout)

Users, and admins for other users, can also list and revoke sessions: see [the sessions routes](/docs/endpoints/#sessions) and [Sessions](/docs/sessions/).

</section>

<section>

<a id="tokens"></a>

## The two tokens

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col"></th><th scope="col">Access token</th><th scope="col">Refresh token</th></tr></thead><tbody><tr><td>Format</td><td>Signed JWT (HS256) with the claims <code>iss</code>, <code>sub</code>, <code>iat</code>, <code>exp</code>, <code>jti</code>, <code>roles</code> and, since 1.4.0, <code>tgen</code>.</td><td>Random 64-character value. Only a hash is stored, in the <code>jwt_refresh_tokens</code> database table.</td></tr><tr><td>Default lifetime</td><td>1 hour (<code>JMJAP_ACCESS_TTL</code>).</td><td>30 days (<code>JMJAP_REFRESH_TTL</code>).</td></tr><tr><td>Where it lives</td><td>In the login response, at <code>data.access_token</code>. Your app decides where to keep it.</td><td>In the <code>wp_jwt_refresh_token</code> cookie, which JavaScript cannot read.</td></tr><tr><td>Used for</td><td>Every REST API request, in the <code>Authorization: Bearer</code> header.</td><td>Only <code>POST /jwt/v1/refresh</code> and <code>POST /jwt/v1/logout</code>. Replaced on each refresh.</td></tr></tbody></table></div>

Revoking one session stops it from being refreshed, and an access token already issued stays valid until it expires. Revoking every session of a user, or changing their password, also invalidates their access tokens issued before then (since 1.4.0). See [Refresh tokens and rotation](/docs/refresh-tokens-and-rotation/).

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L146-L175">class-auth-jwt.php</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/helpers.php#L163-L172">helpers.php</a></p>

</section>

<section>

<a id="map"></a>

## Where to look

*   [**Try it in WordPress Studio**](/docs/try/) Create a ready-to-use local site, call the API and inspect its refresh cookie.
*   [**Quick start**](/docs/quick-start/) Install, set the secret, make the first calls.
*   [**Use with an AI agent**](/docs/agents/) A prompt that creates a local site and checks the token lifecycle from the terminal.
*   [**Endpoints**](/docs/endpoints/) Every route, with request, response and errors.
*   [**Credentials**](/docs/credentials/) Which passwords `/token` accepts.
*   [**Errors**](/docs/errors/) Error body and every error code by route.
*   [**Cookies**](/docs/cookies/) SameSite, Secure and path in each environment.
*   [**Refresh tokens and rotation**](/docs/refresh-tokens-and-rotation/) Storage, rotation, and what revocation does.
*   [**Sessions**](/docs/sessions/) The Sessions screen, profile section and password changes.
*   [**Settings and constants**](/docs/configuration/) Secret, lifetimes, tabs, uninstall.
*   [**CORS**](/docs/cors/) The allow-list for front ends on another origin.
*   [**Hooks and filters**](/docs/hooks/) Every filter the plugin applies.

Step-by-step setups, with test results, are in the [guides](/blog/): [WordPress Studio](/blog/jwt-auth-pro-with-wordpress-studio/), [wp-env](/blog/jwt-auth-pro-with-wp-env/) and [HTTP and HTTPS front ends](/blog/frontend-wordpress-http-https/).

<div class="callout next"><span class="label">How these pages were written</span><p>Behavior is read from the plugin source, linked at the bottom of each page, and checked with curl against local WordPress sites. Features that arrived after the first release are marked <em>since X.Y.Z</em>.</p></div>

</section>
