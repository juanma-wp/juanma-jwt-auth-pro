# Email one-time-code sign-in

An existing WordPress user can sign in without a password by requesting a numeric code at `POST /jwt/v1/otp/request` and exchanging it at `POST /jwt/v1/otp/verify`. A successful verify returns the same access token and refresh cookie as `POST /jwt/v1/token` and as a passkey login. The plugin does not create accounts.

Email sign-in is off until an administrator turns it on under **Settings → JuanMa JWT Auth Pro**, or until `JMJAP_EMAIL_OTP` is set in `wp-config.php`. The constant wins over the checkbox. The filter `juanma_jwt_auth_pro_email_otp_enabled` runs after both.

`JMJAP_DISABLE_PASSWORD_LOGIN` (or the **Disable password sign-in on the JWT token endpoint** checkbox) makes `POST /jwt/v1/token` return `403 password_login_disabled` without checking the password. Passkeys, email codes, refresh, and session routes keep working. `wp-login.php` is unchanged, so this does not lock anyone out of wp-admin. The settings screen warns when password login is disabled and neither email codes nor passkeys are enabled, because headless clients would then have no way to obtain a token.

## Endpoints

All routes are under `/wp-json/jwt/v1`. Success uses the plugin envelope (`success`, `message`, `data`). Errors are WordPress REST errors (`code`, `message`, `data.status`). Both routes accept `OPTIONS` for CORS preflight.

| Method | Route | Body | Result |
|--------|-------|------|--------|
| `POST` | `/otp/request` | `{ "email": "ada@example.com" }` | `200` with `data.sent: true` |
| `POST` | `/otp/verify` | `{ "email": "ada@example.com", "code": "048215" }` | Same body and `wp_jwt_refresh_token` cookie as `POST /token` |

`/otp/request` returns that same `200` when the address is unknown or the user is not allowed to use email sign-in. A message is sent only for an allowed existing user. A malformed address is `400 invalid_email`. The feature being off is `403 email_otp_disabled` for every address. The resend cooldown and the IP and email limits are `429 email_otp_rate_limited`.

`/otp/verify` returns one `401 invalid_otp` for a wrong, expired, missing, already used, or exhausted code.

```js
async function requestEmailCode(email) {
  const response = await fetch('/wp-json/jwt/v1/otp/request', {
    method: 'POST',
    credentials: 'include',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email }),
  });
  if (!response.ok) {
    throw await response.json();
  }
  return response.json();
}

async function verifyEmailCode(email, code) {
  const response = await fetch('/wp-json/jwt/v1/otp/verify', {
    method: 'POST',
    credentials: 'include',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email, code }),
  });
  const body = await response.json();
  if (!response.ok) {
    throw body;
  }
  return body.data;
}
```

`data.access_token` is the Bearer token. `credentials: 'include'` stores the refresh cookie. Refresh and logout are unchanged.

## Codes and storage

- The code is 6 digits by default, or 8. Each digit comes from `random_int()`, so a leading zero is kept.
- Lifetime is 600 seconds by default, clamped to 60–900 seconds (1–15 minutes).
- Only `hash_hmac('sha256', code, secret)` is stored, in `{prefix}jmjap_email_otps`. The plaintext is never written to the database, the REST response, or the log.
- A new request marks the user's previous active codes consumed.
- Verify compares the HMAC with `hash_equals()`.
- The winning verify runs `UPDATE ... SET consumed_at = ... WHERE id = ... AND consumed_at IS NULL AND expires_at >= ... AND attempts < ...`. A second caller updates zero rows and gets `401`.
- The fifth wrong guess sets `consumed_at` in the same statement that increments `attempts`.

`{prefix}jmjap_email_otp_limits` holds the row-locked counters. The statements are the same shape as the passkey limiter: increment while the window is open and under the cap, otherwise reset the window, otherwise insert, and one more increment if a concurrent insert won.

Defaults:

| Bucket | Limit | Window |
|--------|-------|--------|
| Resend, per email | 1 | 60 seconds |
| Code requests, per IP | 10 | 15 minutes |
| Code requests, per email and client address | 5 | 15 minutes |
| Verify, per IP | 20 | 15 minutes |
| Verify, per email and client address | 10 | 15 minutes |
| Wrong guesses, per code | 5 | until the code is consumed or expires |

Limits apply before the plugin looks the user up, so an unknown address is limited the same way as a real one. Expired and consumed rows older than a day are deleted on the next request or verify.

The 15-minute request and verify budgets include the client address. One IP can use up its own budget for an address without stopping the account holder, or anyone else, from a different address. Two limits are still shared by every client, and that is the remaining denial-of-service trade-off:

- The resend cooldown is one bucket per address. One client can delay the next email to that address by up to 60 seconds.
- Five wrong guesses invalidate the live code for everyone. A code is single-use, so those guesses cannot be separated by client. The account holder can request a new code after the cooldown.

## Who can sign in

Only an existing user with an email address. Accounts that can `manage_options`, including administrators, are excluded. A mailbox compromise then cannot skip `wp-login.php` protections such as two-factor authentication. Return true from `juanma_jwt_auth_pro_email_otp_user_allowed` to opt an administrator in, or return false to refuse any other account:

```php
add_filter( 'juanma_jwt_auth_pro_email_otp_user_allowed', function ( $allowed, $user ) {
    $roles = isset( $user->roles ) ? (array) $user->roles : array();
    return (bool) array_intersect( $roles, array( 'subscriber', 'customer' ) );
}, 10, 2 );
```

A refused user gets the same request response as an unknown address, and `401 invalid_otp` on verify.

## Mail

The default sender is `wp_mail()`. Filters:

| Filter | Role |
|--------|------|
| `juanma_jwt_auth_pro_email_otp_subject` | Subject. Receives the subject, the user, and the code. |
| `juanma_jwt_auth_pro_email_otp_body` | Body. Receives the body, the user, the code, and the lifetime in seconds. |
| `juanma_jwt_auth_pro_send_otp` | Custom sender. The value passed in is `null`. Return `true` or `false` to skip `wp_mail()`. Return `null` to keep it. |

```php
add_filter( 'juanma_jwt_auth_pro_send_otp', function ( $sent, $user, $code, $subject, $body ) {
    // Hand $code to Postmark, Resend, or another mailer.
    return true;
}, 10, 5 );
```

If the sender returns false, the code just stored is invalidated and the response is still the generic `200`. The failure is written to the error log only when `WP_DEBUG` is on, and the log line does not include the code.

## wp-config.php

```php
define( 'JMJAP_EMAIL_OTP', true );
define( 'JMJAP_EMAIL_OTP_TTL', 600 );    // seconds, clamped to 60–900
define( 'JMJAP_EMAIL_OTP_LENGTH', 6 );   // 6 or 8
define( 'JMJAP_DISABLE_PASSWORD_LOGIN', false );
```

A constant wins over the saved setting. Filters still run after the constant: `juanma_jwt_auth_pro_email_otp_ttl`, `juanma_jwt_auth_pro_email_otp_length`, and `juanma_jwt_auth_pro_disable_password_login`.

The refresh-token row stores `auth_method` `email_otp`. The Sessions screen shows it as "email code". Rotation keeps that value.
