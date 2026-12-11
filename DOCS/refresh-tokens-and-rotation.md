<section>

<a id="storage"></a>

## Storage

The refresh token is a random 64-character value. The plugin stores only a hash of it, in the `{prefix}jwt_refresh_tokens` table, together with the user, the issue and expiry times, whether it is revoked, and the IP address and user agent of the login. The raw value exists only in the cookie.

Every refresh looks the hash up in that table, so revoking a row takes effect on the next refresh. Each row is one [session](/docs/sessions/).

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/juanma-jwt-auth-pro.php#L299-L327">table definition</a>, <a href="https://github.com/juanma-wp/wp-rest-auth-toolkit/blob/v1.3.0/src/Token/RefreshTokenManager.php#L97-L123">RefreshTokenManager</a></p>

</section>

<section>

<a id="rotation"></a>

## Rotation

By default, every successful [`POST /jwt/v1/refresh`](/docs/endpoints/#refresh) issues a new refresh token, revokes the old one and sets a new cookie whose expiry is now plus the refresh-token lifetime. A session therefore stays alive as long as the app keeps refreshing within the lifetime.

Rotation is controlled by the [`juanma_jwt_auth_pro_rotate_refresh_token`](/docs/hooks/) filter, which defaults to `true`. Return `false` to keep the same refresh token and cookie on refresh:

````jwt-example {"id":"rot-filter","title":"PHP"}
add_filter( 'juanma_jwt_auth_pro_rotate_refresh_token', '__return_false' );
````

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L341-L356">refresh_access_token()</a></p>

</section>

<section>

<a id="reuse"></a>

## Reusing a rotated token

A refresh token that was already rotated is revoked, so presenting it again returns `401 invalid_refresh_token`. The plugin does not track token families: the replacement token issued by the rotation stays valid when an old one is replayed.

</section>

<section>

<a id="access"></a>

## The access token after revocation

Access tokens are signed JWTs. The server checks the signature and the `exp` claim. Since 1.4.0 it also compares the `tgen` claim with the user’s current token generation in user meta; that value changes on each account-wide revocation.

Revoking **one** refresh session, or [logging out](/docs/endpoints/#logout), stops that session from being refreshed. An access token already issued stays valid until it expires. Revoking **every** session of a user (the Sessions screen, the user profile, `DELETE /jwt/v1/sessions`, or a password change) also invalidates that user’s access tokens issued before then, since 1.4.0: their next request returns `401 token_revoked`. Return `false` from [`juanma_jwt_auth_pro_revoke_access_tokens`](/docs/hooks/#revoke-access-tokens) to keep them valid until they expire.

Tokens issued before updating to 1.4.0 have no `tgen` claim and stay valid until the user’s first account-wide revocation, so updating does not sign anyone out.

That is why access tokens are short-lived: 1 hour by default, and you can shorten it. Checked with curl on 1.3.x: after logout, `/refresh` with the old cookie returned `401`, and the access token issued before it still passed `/verify`. The [RFC 7009 article](/blog/rfc-7009-compliance/) walks through the test and the 1.4.0 change.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L512-L525">class-auth-jwt.php</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L1-L12">class-jwt-sessions.php</a></p>

</section>

<section>

<a id="lifetimes"></a>

## Lifetimes

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Token</th><th scope="col">Default</th><th scope="col">Constant</th><th scope="col">Settings range</th></tr></thead><tbody><tr><td>Access token</td><td>3600 s (1 hour)</td><td><code>JMJAP_ACCESS_TTL</code></td><td>300 to 86400 s</td></tr><tr><td>Refresh token</td><td>2592000 s (30 days)</td><td><code>JMJAP_REFRESH_TTL</code></td><td>3600 to 31536000 s</td></tr></tbody></table></div>

Details and precedence are on [Settings and constants](/docs/configuration/#lifetimes).

</section>

<div class="next-prev"><a href="/docs/cookies/"><small>Previous</small>Cookies</a><a class="r" href="/docs/sessions/"><small>Next</small>Sessions</a></div>
