<section>

<a id="filters"></a>

## Filters

The plugin exposes filters only. It has no public actions and no PHP API meant for other code. Add filters in a plugin or a must-use plugin, not in the theme.

<div class="tbl-wrap"><table class="tbl brk"><thead><tr><th scope="col">Filter</th><th scope="col">Default</th><th scope="col">Effect</th><th scope="col">Source</th></tr></thead><tbody><tr><td><code>juanma_jwt_auth_pro_rotate_refresh_token</code></td><td><code>true</code></td><td>Return <code>false</code> to keep the same refresh token on refresh. <a href="/docs/refresh-tokens-and-rotation/#rotation">Rotation</a>.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L341">class-auth-jwt.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_revoke_sessions_on_password_change</code> <span class="tag-v">since 1.3.0</span></td><td><code>true</code></td><td>Return <code>false</code> to keep a user’s sessions after a password change. Receives the user ID. <a href="/docs/sessions/#password">Sessions</a>.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L165">class-jwt-sessions.php</a></td></tr><tr><td><a id="revoke-access-tokens"></a><code>juanma_jwt_auth_pro_revoke_access_tokens</code> <span class="tag-v">since 1.4.0</span></td><td><code>true</code></td><td>Return <code>false</code> to keep access tokens valid after revoking every session or changing a password. Receives the boolean and the user ID. <a href="/docs/refresh-tokens-and-rotation/#access">Access tokens and revocation</a>.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L712">class-auth-jwt.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_user_data</code></td><td>the formatted user</td><td>Change the <code>user</code> object returned by <code>/token</code> and <code>/verify</code>. Receives the data, the <code>WP_User</code> and whether sensitive fields are included.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/helpers.php#L325-L331">helpers.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_cookie_samesite</code></td><td>from the cookie settings</td><td>Change the final <code>SameSite</code>. It is paired with <code>Secure</code> again afterwards. <a href="/docs/cookies/#overrides">Cookies</a>.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/helpers.php#L223-L229">helpers.php</a></td></tr><tr><td><code>jwt_auth_cookie_config</code></td><td>the cookie settings array</td><td>Change the whole cookie configuration. Runs after the constants.</td><td><a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L110-L130">CookieConfig.php</a></td></tr><tr><td><code>jwt_auth_cookie_&lt;field&gt;</code></td><td>the field’s value</td><td>One filter per cookie field, such as <code>jwt_auth_cookie_path</code>. Receives the value and the full configuration.</td><td><a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Http/CookieConfig.php#L110-L130">CookieConfig.php</a></td></tr><tr><td><code>jwt_auth_cookie_environment_defaults</code></td><td>the environment defaults</td><td>Change the defaults for an environment, for example the path. Receives the defaults and the environment name.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L108">class-jwt-cookie-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_trust_forwarded_https</code></td><td><code>false</code></td><td>Return <code>true</code> to count <code>X-Forwarded-Proto</code> and <code>X-Forwarded-Ssl</code> as HTTPS.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L764-L769">class-jwt-cookie-config.php</a></td></tr><tr><td><code>juanma_jwt_auth_pro_trusted_proxies</code></td><td><code>[]</code></td><td>A list of proxy IP addresses (<code>REMOTE_ADDR</code>) whose forwarded HTTPS headers count.</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L774-L790">class-jwt-cookie-config.php</a></td></tr></tbody></table></div>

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
````

</section>

<div class="next-prev"><a href="/docs/cors/"><small>Previous</small>CORS</a><span></span></div>
