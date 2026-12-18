<section>

<a id="filters"></a>

## Filters

The plugin exposes filters only. It has no public actions and no PHP API meant for other code. Add filters in a plugin or a must-use plugin, not in the theme.

<div class="tbl-wrap"><table class="tbl brk"><thead><tr><th scope="col">Filter</th><th scope="col">Default</th><th scope="col">Effect</th><th scope="col">Source</th></tr></thead><tbody><tr><td><code>juanma_jwt_auth_pro_rotate_refresh_token</code></td><td><code>true</code></td><td>Return <code>false</code> to keep the same refresh token on refresh. <a href="/docs/refresh-tokens-and-rotation/#rotation">Rotation</a>.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L341">class-auth-jwt.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_revoke_sessions_on_password_change</code> <span class="tag-v">since 1.3.0</span></td><td><code>true</code></td><td>Return <code>false</code> to keep a user’s sessions after a password change. Receives the user ID. <a href="/docs/sessions/#password">Sessions</a>.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L165">class-jwt-sessions.php</a></td></tr><tr><td><a id="revoke-access-tokens"></a><code>juanma_jwt_auth_pro_revoke_access_tokens</code> <span class="tag-v">since 1.4.0</span></td><td><code>true</code></td><td>Return <code>false</code> to keep access tokens valid after revoking every session or changing a password. Receives the boolean and the user ID. <a href="/docs/refresh-tokens-and-rotation/#access">Access tokens and revocation</a>.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L712">class-auth-jwt.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_user_data</code></td><td>the formatted user</td><td>Change the <code>user</code> object returned by <code>/token</code> and <code>/verify</code>. Receives the data, the <code>WP_User</code> and whether sensitive fields are included.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/helpers.php#L325-L331">helpers.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_cookie_samesite</code></td><td>from the cookie settings</td><td>Change the final <code>SameSite</code>. It is paired with <code>Secure</code> again afterwards. <a href="/docs/cookies/#overrides">Cookies</a>.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/helpers.php#L223-L229">helpers.php</a></td></tr><tr><td><code>jwt_auth_cookie_config</code></td><td>the cookie settings array</td><td>Change the whole cookie configuration. Runs after the constants.</td><td><a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L110-L130">CookieConfig.php</a></td></tr><tr><td><code>jwt_auth_cookie_&lt;field&gt;</code></td><td>the field’s value</td><td>One filter per cookie field, such as <code>jwt_auth_cookie_path</code>. Receives the value and the full configuration.</td><td><a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L110-L130">CookieConfig.php</a></td></tr><tr><td><code>jwt_auth_cookie_environment_defaults</code></td><td>the environment defaults</td><td>Change the defaults for an environment, for example the path. Receives the defaults and the environment name.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L108">class-jwt-cookie-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_trust_forwarded_https</code></td><td><code>false</code></td><td>Return <code>true</code> to count <code>X-Forwarded-Proto</code> and <code>X-Forwarded-Ssl</code> as HTTPS.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L764-L769">class-jwt-cookie-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_trusted_proxies</code></td><td><code>[]</code></td><td>A list of proxy IP addresses (<code>REMOTE_ADDR</code>) whose forwarded HTTPS headers count.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L774-L790">class-jwt-cookie-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_enabled</code></td><td>the checkbox, or <code>JMJAP_EMAIL_OTP</code></td><td>Return false to turn email sign-in off. Runs after the constant.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_ttl</code></td><td><code>600</code></td><td>Code lifetime in seconds. Clamped to 60–900.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_length</code></td><td><code>6</code></td><td><code>8</code> selects an 8-digit code. Any other value stays 6.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_user_allowed</code></td><td>true, except <code>manage_options</code></td><td>Administrators are excluded. Return true to allow one, or false to refuse anyone else. Receives the candidate user. New accounts are never created.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_subject</code></td><td>the default subject</td><td>Change the mail subject. Receives the subject, the user, and the code.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp.php">class-jwt-email-otp.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_body</code></td><td>the default body</td><td>Change the mail body. Receives the body, the user, the code, and the lifetime in seconds.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp.php">class-jwt-email-otp.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_send_otp</code></td><td><code>null</code></td><td>Return true or false to send the code yourself and skip <code>wp_mail()</code>. Return null to keep <code>wp_mail()</code>. Receives the user, the code, the subject, and the body.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp.php">class-jwt-email-otp.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_disable_password_login</code></td><td>the checkbox, or <code>JMJAP_DISABLE_PASSWORD_LOGIN</code></td><td>Return true to reject passwords on <code>POST /token</code>. Passkeys, email codes, refresh, and sessions are unchanged.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_max_attempts</code></td><td><code>5</code></td><td>Wrong guesses before a code is invalidated. Clamped to 1–10.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_resend_cooldown</code></td><td><code>60</code></td><td>Seconds before the same address can request another code. Clamped to 10–300.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_rate_window</code></td><td><code>900</code></td><td>Window in seconds for the IP and email counters. Clamped to 30–3600.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_request_ip_limit</code></td><td><code>10</code></td><td>Code requests allowed per IP in the window.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_request_email_limit</code></td><td><code>5</code></td><td>Code requests allowed for one address from one client address in the window. A different client is not locked out.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_verify_ip_limit</code></td><td><code>20</code></td><td>Verify calls allowed per IP in the window.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_email_otp_verify_email_limit</code></td><td><code>10</code></td><td>Verify calls allowed for one address from one client address in the window. A different client is not locked out.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/main/plugin/juanma-jwt-auth-pro/includes/class-jwt-email-otp-config.php">class-jwt-email-otp-config.php</a></td></tr></tbody></table></div>

</section>

<section>

<a id="forwarded-https"></a>

## Forwarded HTTPS

Behind a proxy or load balancer that ends TLS, WordPress may see plain HTTP, and the plugin would warn about HTTPS and could pick the wrong cookie settings. The plugin does not trust `X-Forwarded-Proto` and `X-Forwarded-Ssl` by default, because a client can send them. Trust them for all requests, or only from your proxy:

````jwt-example {"id":"hooks-fwd","title":"PHP"}
// trust the forwarded headers on every request
add_filter( 'juanma_jwt_auth_pro_trust_forwarded_https', '__return_true' );

// or trust them only when the request comes from your proxy
add_filter( 'juanma_jwt_auth_pro_trusted_proxies', function () {
    return array( '10.0.0.5' );
} );
````

More on how the cookie depends on HTTPS: [Cookies](/docs/cookies/#https).

</section>

<section>

<a id="examples"></a>

## Examples

````jwt-example {"id":"hooks-ex","title":"PHP"}
// add a field to the user object
add_filter( 'juanma_jwt_auth_pro_user_data', function ( $data, $user ) {
    $data['nickname'] = $user->nickname;
    return $data;
}, 10, 2 );

// keep the same refresh token on refresh (no rotation)
add_filter( 'juanma_jwt_auth_pro_rotate_refresh_token', '__return_false' );

// keep access tokens valid after an account-wide revocation (1.4.0)
add_filter( 'juanma_jwt_auth_pro_revoke_access_tokens', '__return_false' );

// only subscribers may sign in with an email code
add_filter( 'juanma_jwt_auth_pro_email_otp_user_allowed', function ( $allowed, $user ) {
    $roles = isset( $user->roles ) ? (array) $user->roles : array();
    return in_array( 'subscriber', $roles, true );
}, 10, 2 );

// send the code with your own mailer
add_filter( 'juanma_jwt_auth_pro_send_otp', function ( $sent, $user, $code, $subject, $body ) {
    // $code is the plaintext digits. Do not log it.
    return true;
}, 10, 5 );
````

</section>
