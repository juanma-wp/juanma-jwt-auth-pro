<section>

<a id="accepted"></a>

## What is accepted

`POST /wp-json/jwt/v1/token` takes `username` and `password`. The `username` field accepts either the account’s WordPress username or its email address. The `password` must be the account’s normal WordPress password.

Since 1.3.1, a WordPress **application password** is rejected at this endpoint with `403 invalid_credentials`, the same response as a wrong password. The plugin does this for the login call only: it turns off WordPress’s application-password check while it verifies the credentials, and refuses the login if an application password still authenticated.

When password sign-in is disabled, the endpoint returns `403 password_login_disabled` and does not check the password at all. That switch is off unless `JMJAP_DISABLE_PASSWORD_LOGIN` or the settings checkbox turns it on. Email codes, passkeys, refresh, and sessions are separate routes and keep working. See [Email sign-in codes](/docs/endpoints/#email-otp).

</section>

<section>

<a id="results"></a>

## Results

Each case, sent with curl to the endpoint on WordPress sites over HTTP and over HTTPS:

<div class="tbl-wrap"><table class="tbl "><thead><tr><th scope="col">Request</th><th scope="col">Result</th></tr></thead><tbody><tr><td><code>username</code> = username, <code>password</code> = the normal password</td><td><code>200</code>, access token in the body</td></tr><tr><td><code>username</code> = email address, <code>password</code> = the normal password</td><td><code>200</code></td></tr><tr><td><code>username</code> = username or email, <code>password</code> = an application password, over HTTP</td><td><code>403 invalid_credentials</code></td></tr><tr><td><code>username</code> = username or email, <code>password</code> = an application password, over HTTPS</td><td><code>403 invalid_credentials</code></td></tr><tr><td>Wrong password</td><td><code>403 invalid_credentials</code>, the same body as an application password</td></tr><tr><td><code>username</code> or <code>password</code> left out</td><td><code>400 rest_missing_callback_param</code></td></tr><tr><td><code>username</code> and <code>password</code> sent as empty strings</td><td><code>400 missing_credentials</code></td></tr></tbody></table></div>

The rejection does not depend on the environment type: the same `403` came back with `WP_ENVIRONMENT_TYPE` set to `local` and to `production`. WordPress shows an application password in groups of four characters, and it was rejected both with and without the spaces. The full test setup is in the [WordPress Studio guide](/blog/jwt-auth-pro-with-wordpress-studio/#credentials).

All error bodies are on [Errors](/docs/errors/).

</section>

<section>

<a id="basic-auth"></a>

## Application passwords elsewhere

Application passwords keep working for HTTP Basic Auth on other WordPress REST routes, exactly as in core. For example, the same application password that gets `403` at `/jwt/v1/token` returns `200` as Basic Auth on `GET /wp/v2/users/me`, where WordPress has application passwords available.

````jwt-example {"id":"cred-basic","title":"Basic Auth with an application password"}
curl -s -u 'demo:abcd efgh ijkl mnop qrst uvwx' \
  https://example.com/wp-json/wp/v2/users/me
````

<p class="src"><span>Source</span> <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L261-L292">authenticate_for_token()</a>, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.4.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L177-L240">issue_token()</a></p>

</section>
