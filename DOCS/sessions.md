Since 1.3.0

<section>

<a id="what"></a>

## What a session is

A session is an active refresh token: one row in the refresh-token table, created by a login. It records the user, the creation and expiry times, the IP address and the user agent. It is active until it is revoked or expires. Logging in on two devices makes two sessions.

</section>

<section>

<a id="screen"></a>

## The Sessions screen

_Settings → JuanMa JWT Auth Pro → Sessions_ lists active sessions with the user, creation date, expiry, IP address and user agent. It is available to users who can manage options. An admin can revoke one session from its row, or select several and use the bulk action _Revoke_.

The list also has a _Last used_ column. The plugin does not record when a session was last used, so it reads “Not recorded”.

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-auth-pro-admin-settings.php#L239-L266">Sessions tab</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions-list-table.php#L60-L130">list table</a></p>

</section>

<section>

<a id="profile"></a>

## User profile

Each user profile has a “JWT sessions” section. A user sees their own sessions on their profile and can revoke them. A user who can edit other users sees the section on those users’ profiles too.

</section>

<section>

<a id="rest"></a>

## REST routes

The same actions are available over REST, for a front end that wants a “log out other devices” button:

*   [`GET /jwt/v1/sessions`](/docs/endpoints/#sessions-list) lists sessions.
*   [`DELETE /jwt/v1/sessions`](/docs/endpoints/#sessions-revoke-all) revokes all of a user’s sessions.
*   [`DELETE /jwt/v1/sessions/<id>`](/docs/endpoints/#sessions-revoke-one) revokes one.

The permissions are in [Who can do what](/docs/endpoints/#sessions-permissions).

</section>

<section>

<a id="password"></a>

## Password changes

When a user’s password changes, the plugin revokes all of that user’s sessions, so a stolen refresh cookie stops working. The [`juanma_jwt_auth_pro_revoke_sessions_on_password_change`](/docs/hooks/) filter receives `true` and the user ID. Return `false` to keep the sessions.

````jwt-example {"id":"sess-pw-filter","title":"PHP"}
add_filter( 'juanma_jwt_auth_pro_revoke_sessions_on_password_change', '__return_false' );
````

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L160-L171">revoke_on_password_change()</a></p>

</section>

<section>

<a id="limits"></a>

## What revoking does

Revoking **one** session invalidates its refresh token, so the next call to `/refresh` with that cookie returns `401`. An access token already issued stays valid until it expires.

Revoking **every** session of a user, or changing their password, also invalidates that user’s access tokens issued before then, since 1.4.0. Their next request returns `401 token_revoked`; the next `/refresh` returns `401 invalid_refresh_token`. Return `false` from [`juanma_jwt_auth_pro_revoke_access_tokens`](/docs/hooks/#revoke-access-tokens) to keep those access tokens valid until they expire. See [Refresh tokens and rotation](/docs/refresh-tokens-and-rotation/#access).

</section>

<div class="next-prev"><a href="/docs/refresh-tokens-and-rotation/"><small>Previous</small>Refresh tokens and rotation</a><a class="r" href="/docs/configuration/"><small>Next</small>Settings and constants</a></div>
