<section>

<a id="secret"></a>

## Secret

The secret signs the access tokens (HS256). The plugin cannot issue or verify tokens without one, and shows an admin notice while it is missing.

*   Set it with the `JMJAP_SECRET` constant in `wp-config.php`, or in _Settings → JuanMa JWT Auth Pro → JWT Settings_, where _Generate New Secret_ creates one. The constant wins over the saved setting, and the settings field is then read-only.
*   Use 32 or more characters. The settings form refuses to save a shorter secret.
*   The old placeholder value `placeholder-secret-not-configured` counts as no secret.
*   Changing the secret invalidates every access token signed with the old one.

````jwt-example {"id":"cfg-secret","title":"wp-config.php"}
define( 'JMJAP_SECRET', 'replace-with-a-long-random-secret' );
````

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/helpers.php#L133-L151">wp_auth_jwt_configured_secret()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-auth-pro-admin-settings.php#L468-L508">settings validation</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/juanma-jwt-auth-pro.php#L340-L366">admin notice</a></p>

</section>

<section>

<a id="lifetimes"></a>

## Lifetimes

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col"></th><th scope="col">Access token</th><th scope="col">Refresh token</th></tr></thead><tbody><tr><td>Default</td><td>3600 s (1 hour)</td><td>2592000 s (30 days)</td></tr><tr><td>Constant</td><td><code>JMJAP_ACCESS_TTL</code></td><td><code>JMJAP_REFRESH_TTL</code></td></tr><tr><td>Settings field (JWT Settings tab)</td><td>Access Token Expiry</td><td>Refresh Token Expiry</td></tr><tr><td>Range accepted by the settings form</td><td>300 to 86400 s</td><td>3600 to 31536000 s</td></tr></tbody></table></div>

A constant in `wp-config.php` wins over the saved setting. A constant is not clamped to the form’s range: any positive number of seconds is used, and zero or a non-number falls back to the default. The refresh-token lifetime is also the cookie’s expiry.

````jwt-example {"id":"cfg-ttl","title":"wp-config.php"}
define( 'JMJAP_ACCESS_TTL', 900 );       // 15 minutes
define( 'JMJAP_REFRESH_TTL', 1209600 );  // 14 days
````

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L717-L736">access_ttl(), refresh_ttl()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/helpers.php#L163-L172">wp_auth_jwt_resolve_ttl()</a></p>

</section>

<section>

<a id="tabs"></a>

## Settings screen

_Settings → JuanMa JWT Auth Pro_ has these tabs:

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Tab</th><th scope="col">What it has</th></tr></thead><tbody><tr><td>JWT Settings</td><td>The secret, the access-token expiry, the refresh-token expiry, passkeys, email sign-in codes, and the switch that disables password login on <code>POST /token</code>.</td></tr><tr><td>General Settings</td><td><em>Enable Debug Logging</em> and <em>CORS Allowed Origins</em>, one origin per line. See <a href="/docs/cors/">CORS</a>.</td></tr><tr><td>Cookie Settings</td><td>A read-only view of the detected environment and the active cookie settings. Change cookie settings with constants or filters: see <a href="/docs/cookies/#overrides">Cookies</a>.</td></tr><tr><td>API Documentation</td><td>The OpenAPI description of the auth routes.</td></tr><tr><td>Sessions</td><td>Active sessions, for users who can manage options. See <a href="/docs/sessions/">Sessions</a>.</td></tr></tbody></table></div>

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-auth-pro-admin-settings.php#L239-L266">tabs</a>, <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Admin/BaseAdminSettings.php#L90-L130">General Settings fields</a></p>

</section>

<section>

<a id="constants"></a>

## All constants

<div class="tbl-wrap"><table class="tbl brk"><thead><tr><th scope="col">Constant</th><th scope="col">Purpose</th></tr></thead><tbody><tr><td><code>JMJAP_SECRET</code></td><td>The signing secret. See above.</td></tr><tr><td><code>JMJAP_ACCESS_TTL</code></td><td>Access-token lifetime in seconds.</td></tr><tr><td><code>JMJAP_REFRESH_TTL</code></td><td>Refresh-token lifetime in seconds.</td></tr><tr><td><code>JMJAP_EMAIL_OTP</code></td><td>Turn email one-time-code sign-in on or off. Wins over the checkbox. Off when unset.</td></tr><tr><td><code>JMJAP_EMAIL_OTP_TTL</code></td><td>Code lifetime in seconds, clamped to 60–900. Default 600.</td></tr><tr><td><code>JMJAP_EMAIL_OTP_LENGTH</code></td><td><code>6</code> or <code>8</code> digits. Anything else is 6.</td></tr><tr><td><code>JMJAP_DISABLE_PASSWORD_LOGIN</code></td><td>Reject passwords on <code>POST /jwt/v1/token</code>. Passkeys, email codes, refresh, and sessions stay available. <code>wp-login.php</code> is unchanged.</td></tr><tr><td><code>JWT_AUTH_COOKIE_SAMESITE</code></td><td>Cookie <code>SameSite</code>: <code>Lax</code>, <code>Strict</code> or <code>None</code>.</td></tr><tr><td><code>JWT_AUTH_COOKIE_SECURE</code></td><td>Cookie <code>Secure</code> flag.</td></tr><tr><td><code>JWT_AUTH_COOKIE_PATH</code></td><td>Cookie path.</td></tr><tr><td><code>JWT_AUTH_COOKIE_DOMAIN</code></td><td>Cookie domain.</td></tr><tr><td><code>JWT_AUTH_COOKIE_HTTPONLY</code></td><td>Cookie <code>HttpOnly</code> flag.</td></tr><tr><td><code>JWT_AUTH_COOKIE_AUTO_DETECT</code></td><td>Set to <code>false</code> to turn the environment defaults off.</td></tr><tr><td><code>WP_ENVIRONMENT_TYPE</code></td><td>WordPress’s own constant. The cookie defaults follow it: see <a href="/docs/cookies/#detection">Cookies</a>.</td></tr></tbody></table></div>

</section>

<section>

<a id="email-otp"></a>

## Email codes and password login

Email sign-in and the password-login switch live on the JWT Settings tab. Both are off unless you turn them on. A constant in `wp-config.php` wins, and the matching field is then read-only.

````jwt-example {"id":"cfg-otp","title":"wp-config.php"}
define( 'JMJAP_EMAIL_OTP', true );
define( 'JMJAP_EMAIL_OTP_TTL', 600 );
define( 'JMJAP_EMAIL_OTP_LENGTH', 6 );
define( 'JMJAP_DISABLE_PASSWORD_LOGIN', false );
````

Disabling password login does not change the WordPress login screen. It only changes `POST /jwt/v1/token`. If you do that while email codes and passkeys are both off, apps that use this plugin cannot sign in. The settings screen warns about that and still saves the choice. Administrators are not eligible for email codes unless `juanma_jwt_auth_pro_email_otp_user_allowed` returns true. Details and the mail filters are in [Endpoints](/docs/endpoints/#email-otp) and [Hooks](/docs/hooks/).

</section>

<section>

<a id="uninstall"></a>

## Uninstall

Deactivating the plugin keeps its data. Deleting it from the Plugins screen drops the refresh-token table, the passkey tables, and the email-code tables, so every session ends, and deletes the options `jwt_auth_pro_settings`, `jwt_auth_pro_general_settings` and `jwt_auth_cookie_config` and the plugin’s transients.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/uninstall.php">uninstall.php</a></p>

</section>
