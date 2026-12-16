# Passkeys

A WordPress user can register one or more passkeys and later sign in with a passkey instead of a password. A successful authentication returns the same access token and refresh cookie as `POST /jwt/v1/token`. The plugin requires PHP 8.2. Ceremonies use `web-auth/webauthn-lib` 5.3, Strauss-prefixed as `JuanmaJwtAuthPro\Vendor`, so the `Webauthn` and `Symfony` classes do not collide with another plugin that ships the same packages. The stored public key is the COSE key from that library. Passkeys have not been released. The COSE bytes stored by the unreleased 4.9 code are the same format, so there is no migration.

Passkeys are off until an administrator turns them on under **Settings → JuanMa JWT Auth Pro**. The ceremonies are `https://` only, except `http://localhost`.

## Endpoints

All routes are under `/wp-json/jwt/v1`. Responses use the plugin envelope (`success`, `message`, `data`) except errors, which are WordPress REST errors (`code`, `message`, `data.status`).

| Method | Route | Auth | Purpose |
|--------|-------|------|---------|
| `POST` | `/passkeys/register/options` | Logged in | `PublicKeyCredentialCreationOptions` |
| `POST` | `/passkeys/register/verify` | Logged in | Store the new passkey |
| `POST` | `/passkeys/login/options` | Public | `PublicKeyCredentialRequestOptions` |
| `POST` | `/passkeys/login/verify` | Public | Same body as `POST /token` on success |
| `GET` | `/passkeys` | Logged in | List the current user's passkeys |
| `PATCH` or `POST` | `/passkeys/<id>` | Logged in | Rename. Body: `{ "name": "Phone" }` |
| `DELETE` | `/passkeys/<id>` | Logged in | Revoke |

Registration and management accept the plugin's Bearer access token. A cookie-authenticated browser session also needs the WordPress REST nonce (`X-WP-Nonce`), which is core REST behavior.

Omit `username` on the authentication options call for a discoverable (usernameless) login. Send `username` (login or email) to bind that challenge to one account. When that account has passkeys, the options include `allowCredentials`. Return false from `juanma_jwt_auth_pro_passkey_allow_credentials` to omit that list.

Binary WebAuthn fields in JSON are unpadded base64url. Decode them to `Uint8Array` before calling `navigator.credentials`, and encode `ArrayBuffer` results back to base64url before posting them.

## Minimal browser client

```js
const b64urlToBytes = (value) => {
  const pad = '='.repeat((4 - (value.length % 4)) % 4);
  const b64 = (value + pad).replace(/-/g, '+').replace(/_/g, '/');
  const bin = atob(b64);
  return Uint8Array.from(bin, (char) => char.charCodeAt(0));
};

const bytesToB64url = (buffer) => {
  const bytes = new Uint8Array(buffer);
  let bin = '';
  bytes.forEach((byte) => {
    bin += String.fromCharCode(byte);
  });
  return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
};

const prepareCreation = (options) => {
  options.publicKey.challenge = b64urlToBytes(options.publicKey.challenge);
  options.publicKey.user.id = b64urlToBytes(options.publicKey.user.id);
  for (const credential of options.publicKey.excludeCredentials || []) {
    credential.id = b64urlToBytes(credential.id);
  }
  return options;
};

const prepareRequest = (options) => {
  options.publicKey.challenge = b64urlToBytes(options.publicKey.challenge);
  for (const credential of options.publicKey.allowCredentials || []) {
    credential.id = b64urlToBytes(credential.id);
  }
  return options;
};

async function registerPasskey(accessToken, name) {
  const optionsResponse = await fetch('/wp-json/jwt/v1/passkeys/register/options', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Authorization: `Bearer ${accessToken}`,
    },
  });
  const optionsJson = await optionsResponse.json();
  if (!optionsResponse.ok) {
    throw optionsJson;
  }

  const credential = await navigator.credentials.create(prepareCreation(optionsJson.data));
  const verifyResponse = await fetch('/wp-json/jwt/v1/passkeys/register/verify', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Authorization: `Bearer ${accessToken}`,
    },
    body: JSON.stringify({
      id: credential.id,
      type: credential.type,
      name,
      transports: credential.response.getTransports ? credential.response.getTransports() : [],
      response: {
        clientDataJSON: bytesToB64url(credential.response.clientDataJSON),
        attestationObject: bytesToB64url(credential.response.attestationObject),
      },
    }),
  });
  const verifyJson = await verifyResponse.json();
  if (!verifyResponse.ok) {
    throw verifyJson;
  }
  return verifyJson.data;
}

async function loginWithPasskey(username) {
  const optionsResponse = await fetch('/wp-json/jwt/v1/passkeys/login/options', {
    method: 'POST',
    credentials: 'include',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(username ? { username } : {}),
  });
  const optionsJson = await optionsResponse.json();
  if (!optionsResponse.ok) {
    throw optionsJson;
  }

  const credential = await navigator.credentials.get(prepareRequest(optionsJson.data));
  const verifyResponse = await fetch('/wp-json/jwt/v1/passkeys/login/verify', {
    method: 'POST',
    credentials: 'include',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      id: credential.id,
      type: credential.type,
      response: {
        clientDataJSON: bytesToB64url(credential.response.clientDataJSON),
        authenticatorData: bytesToB64url(credential.response.authenticatorData),
        signature: bytesToB64url(credential.response.signature),
        userHandle: credential.response.userHandle
          ? bytesToB64url(credential.response.userHandle)
          : null,
      },
    }),
  });
  const verifyJson = await verifyResponse.json();
  if (!verifyResponse.ok) {
    throw verifyJson;
  }
  return verifyJson.data;
}
```

`loginWithPasskey()` with no argument is usernameless. `loginWithPasskey('ada')` is username-first. `data.access_token` is the Bearer token. `credentials: 'include'` stores the refresh cookie, the same cookie `POST /token` sets. Refresh and logout are unchanged.

The relying party ID is the site hostname by default. A passkey is bound to that RP ID and to the page origin. The GitHub Pages demo cannot use passkeys against a site such as `harbor.wp.local`, because the browser's origin is not that host. Try passkeys on `http://localhost` (Vite together with wp-env) or on a frontend that shares the site's registrable domain. A hosted demo is out of scope here.

## Relying party

The RP ID defaults to the hostname of the home URL. Allowed origins default to the home and site URL origins. Each origin's host must be the RP ID or a subdomain of it (`login.example.com` matches `example.com`; `notexample.com` does not). Override them in the settings screen or in `wp-config.php`:

```php
define( 'JMJAP_PASSKEYS', true );
define( 'JMJAP_PASSKEY_RP_ID', 'example.com' );
define( 'JMJAP_PASSKEY_ORIGINS', "https://example.com\nhttps://app.example.com" );
```

A constant wins over the saved value. Filters: `juanma_jwt_auth_pro_passkeys_enabled`, `juanma_jwt_auth_pro_passkey_rp_id`, `juanma_jwt_auth_pro_passkey_origins`, `juanma_jwt_auth_pro_passkey_rp_name`, `juanma_jwt_auth_pro_passkey_challenge_ttl` (30 to 600 seconds, default 120), `juanma_jwt_auth_pro_passkey_limit` (default 10).

On the user's profile, and on the user-edit screen for an account with `edit_users`, passkeys can be renamed (save the profile) or revoked (the Revoke link). That screen still works when sign-in is disabled.

## What the server checks

- The challenge is 32 random bytes, stored only as a hash, deleted on first use, and accepted only for the ceremony that created it.
- `clientDataJSON.type` is `webauthn.create` or `webauthn.get`. `crossOrigin: true` is rejected.
- The origin is compared to the allowlist before the WebAuthn library runs. The library also checks the RP ID hash.
- User presence and user verification are required. Registration asks for a discoverable credential (`residentKey: required`) so usernameless login works.
- Attestation is `none` only. Other attestation formats are rejected. The FIDO metadata service is never called.
- The signature counter must increase when either the stored counter or the new counter is non-zero. A counter that does not increase is an authentication failure (`invalid_credentials`). Counters that stay at 0, which synced passkeys report, are accepted.
- When the assertion includes `userHandle`, it must match the random handle stored for that user. The handle is not the WordPress user id.
