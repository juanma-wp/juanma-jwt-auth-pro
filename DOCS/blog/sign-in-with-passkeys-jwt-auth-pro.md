---
{
  "title": "Sign in with passkeys using JWT Auth Pro",
  "date": "2026-12-16",
  "description": "Passkey sign-in in Fieldnote since 1.5.0: enable passkeys, set the relying party ID and origins, register a passkey and sign in without a username from the local demo, manage passkeys in My Account, and handle the errors.",
  "category": "Build a product",
  "lead": "Since 1.5.0, JuanMa JWT Auth Pro can sign a user in with a passkey instead of a password. Fieldnote, the course platform demo, adds a passkey button to its sign-in screen and a Passkeys section to My Account, and gets the same access token and refresh cookie as a password login.",
  "applies": "Applies to JuanMa JWT Auth Pro 1.5.0"
}
---

<ul class="post-meta" aria-label="Article details"><li><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro">JuanMa JWT Auth Pro 1.5.0</a></li><li>React, Vite and WordPress Studio</li><li><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/tree/main/courses-members-area">Fieldnote source</a></li></ul>

<section>

<h2 id="quick-start">Quick start</h2>

Passkeys work when the page that calls the browser and the WordPress site agree on a relying party ID (RP ID). On your own computer, that agreement is `localhost`: WordPress runs in WordPress Studio or Playground, and the Fieldnote app runs on the Vite dev server at `http://localhost:5173`. You need Node.js, npm, Git, a WordPress site on PHP 8.2 or newer, and a browser with passkey support.

1.  **Get the plugin with passkeys.** Since 1.5.0 the plugin includes passkeys and [requires PHP 8.2](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/readme.txt). Install [JuanMa JWT Auth Pro](https://wordpress.org/plugins/juanma-jwt-auth-pro/) 1.5.0 or later from WordPress.org. If WordPress.org still offers an older version, download the [1.5.0 release zip from GitHub](https://github.com/juanma-wp/juanma-jwt-auth-pro/releases/download/1.5.0/juanma-jwt-auth-pro-1.5.0.zip) instead.
2.  **Create the WordPress site.** In WordPress Studio, create a site from [`blueprint-passkeys.json`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/blueprint-passkeys.json) (in the app: _Add site_ and choose the Blueprint file; with the CLI: `studio create --blueprint` and the file or its URL). The [Fieldnote Blueprint](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/blueprint.json) writes the same passkey settings. `blueprint-passkeys.json` installs JuanMa JWT Auth Pro 1.5.0 from its GitHub release zip, and the Fieldnote Blueprint installs it from WordPress.org. Both install the Fieldnote plugin, the sample courses and the CORS allow-list, and set PHP 8.3.
3.  **Make sure the site runs 1.5.0 or later.** In _Plugins_, check the version of JuanMa JWT Auth Pro. If it is older than 1.5.0, upload the 1.5.0 zip in _Plugins, Add New Plugin, Upload Plugin_ and replace the installed copy. The passkey settings stay in the database.
4.  **Check the passkey settings.** In _Settings, JuanMa JWT Auth Pro, JWT Settings_, _Allow passkey registration and sign-in_ is on, _Passkey relying party ID_ is `localhost`, and _Passkey allowed origins_ lists `http://localhost:5173` and `http://localhost:8888`. In _General Settings_, the CORS allowed origins include `http://localhost:5173`.
5.  **Start the app.** Clone the examples repository and start Vite from the Fieldnote folder:

<div class="term"><div class="term-bar"><span class="title">Terminal</span><button class="copy" type="button" data-copy="dev-cmd">Copy</button></div><pre id="dev-cmd">git clone https://github.com/juanma-wp/juanma-jwt-auth-pro-examples&#10;cd juanma-jwt-auth-pro-examples&#10;cd courses-members-area&#10;npm ci&#10;npm run dev</pre></div>

6.  **Register a passkey.** Open `http://localhost:5173`, not `127.0.0.1`, and connect the app to the Studio site. Sign in once with a WordPress username and password, open _Account_, give the passkey a name and choose _Add a passkey_. The browser asks you to verify with a fingerprint, your face or the device PIN.
7.  **Sign in with it.** Sign out. On the sign-in screen, leave _Username for this passkey, optional_ empty and choose _Sign in with a passkey_. Pick the passkey in the browser prompt, and you are signed in.

<figure class="shot"><img src="/assets/blog/sign-in-with-passkeys-jwt-auth-pro/signin-passkey-button.png" width="1280" height="1073" alt="The Fieldnote sign-in screen: the username and password form, and below it the text 'An empty username asks the browser for any passkey saved for this site. A username limits the prompt to that account.', an optional username field and a 'Sign in with a passkey' button." loading="lazy"><figcaption>The sign-in screen with the passkey button under the password form.</figcaption></figure>

To see the session come back after a reload as well, run WordPress on `localhost` too, with the [wp-env path](#wpenv). A Studio site on `fieldnote.wp.local` and the app on `localhost` are different sites, so the browser can drop the refresh cookie on reload, as the [course platform guide](/blog/build-a-course-platform-with-jwt-auth-pro/#quick-cookie) explains for the published demo.

</section>

<section>

<h2 id="what">What passkeys add to Fieldnote</h2>

A passkey is a public key credential. The private key stays with the device or the password manager, and WordPress stores only the public key. Signing in proves possession of the private key, so no password travels to the site. Fieldnote is the members area from [Build a course platform with JWT Auth Pro](/blog/build-a-course-platform-with-jwt-auth-pro/), and its passkey code is in [`src/lib/passkeys.ts`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/tree/main/courses-members-area/src/lib/passkeys.ts).

The plugin registers seven routes under `/wp-json/jwt/v1` ([route registration](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkeys.php#L89-L154)):

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Route</th><th>Who can call it</th><th>What it does</th></tr></thead><tbody><tr><td><code>POST /passkeys/register/options</code></td><td>Signed-in user</td><td>Returns the options for <a href="https://developer.mozilla.org/en-US/docs/Web/API/CredentialsContainer/create"><code>navigator.credentials.create()</code></a></td></tr><tr><td><code>POST /passkeys/register/verify</code></td><td>Signed-in user</td><td>Checks the new credential and stores it with its name</td></tr><tr><td><code>POST /passkeys/login/options</code></td><td>Anyone</td><td>Returns the options for <a href="https://developer.mozilla.org/en-US/docs/Web/API/CredentialsContainer/get"><code>navigator.credentials.get()</code></a>. An optional <code>username</code> limits the prompt to one account</td></tr><tr><td><code>POST /passkeys/login/verify</code></td><td>Anyone</td><td>Checks the signature and returns the same body and <code>wp_jwt_refresh_token</code> cookie as <code>POST /token</code></td></tr><tr><td><code>GET /passkeys</code></td><td>Signed-in user</td><td>Lists the user's passkeys</td></tr><tr><td><code>PATCH /passkeys/{id}</code></td><td>Signed-in user</td><td>Renames one, with body <code>{ "name": "Phone" }</code> (<code>POST</code> is an alias)</td></tr><tr><td><code>DELETE /passkeys/{id}</code></td><td>Signed-in user</td><td>Revokes one</td></tr></tbody></table></div>

The signed-in routes accept the Bearer access token. A passkey sign-in issues a JWT session only: [the shared session code does not call `wp_set_auth_cookie()`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L231-L240), so no WordPress login cookie is created.

After `login/verify` succeeds, Fieldnote puts the result into the same session as a password login. [`establishSession()`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/session.ts#L84-L89) keeps the access token in memory, and the refresh cookie is already in the browser:

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/context/AuthContext.tsx L87-L92</span><button class="copy" type="button" data-copy="session-code">Copy</button></div><pre id="session-code">async function loginWithPasskey(username?: string) {&#10;  const next = establishSession(await passkeyLogin(username))&#10;  userRef.current = next&#10;  setCookieNotice(null)&#10;  setUser(next)&#10;}</pre></div>

The plugin chooses these ceremony options ([registration](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkey-ceremony.php#L101-L107), [sign-in](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkey-ceremony.php#L129-L132)):

*   **User verification is required.** [User verification](https://www.w3.org/TR/webauthn-3/#user-verification) is "the technical process by which an authenticator locally authorizes" the operation, for example with a PIN or a fingerprint. The plugin sends `userVerification: 'required'` for both ceremonies.
*   **Registration asks for a discoverable credential.** `residentKey: 'required'` makes a [discoverable credential](https://www.w3.org/TR/webauthn-3/#discoverable-credential), one that "is discoverable and usable in authentication ceremonies where the Relying Party does not provide any credential IDs". That is what lets the sign-in work with an empty username.
*   **Attestation is `none`.** [Attestation](https://www.w3.org/TR/webauthn-3/#attestation) is evidence about the authenticator's origin. With [`none`](https://www.w3.org/TR/webauthn-3/#dom-attestationconveyancepreference-none), "the Relying Party is not interested in authenticator attestation".
*   **A challenge is single-use and lasts 120 seconds.** The plugin [deletes the challenge row when it is first used](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkey-repository.php#L522-L556) and rejects it after it expires or when it belongs to the other ceremony.

</section>

<section>

<h2 id="settings">Enable passkeys and set the RP ID and origins</h2>

Passkeys are off by default. The settings are keys of the option `jwt_auth_pro_settings`, and each one has a field on the _JWT Settings_ tab:

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Setting field</th><th>Option key</th><th>Constant that overrides it</th><th>When empty</th></tr></thead><tbody><tr><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-auth-pro-admin-settings.php#L494-L509">Passkeys: <em>Allow passkey registration and sign-in</em></a></td><td><code>passkeys_enabled</code></td><td><code>JMJAP_PASSKEYS</code></td><td>Off</td></tr><tr><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-auth-pro-admin-settings.php#L514-L528">Passkey relying party ID</a></td><td><code>passkey_rp_id</code></td><td><code>JMJAP_PASSKEY_RP_ID</code></td><td>The hostname of the site home URL</td></tr><tr><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-auth-pro-admin-settings.php#L542-L556">Passkey allowed origins</a></td><td><code>passkey_origins</code></td><td><code>JMJAP_PASSKEY_ORIGINS</code></td><td>The origins of the home and site URLs</td></tr><tr><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-auth-pro-admin-settings.php#L532-L537">Passkey relying party name</a></td><td><code>passkey_rp_name</code></td><td>None</td><td>The site title</td></tr></tbody></table></div>

A constant wins over the saved value, and when one is set the matching field is read-only. The origins are written one per line, as `scheme://host[:port]` without a path. The plugin [keeps only origins whose host is the RP ID or a subdomain of it](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkey-config.php#L158-L167) and whose scheme is HTTPS, or HTTP on localhost.

The same values in `wp-config.php`:

<div class="term"><div class="term-bar"><span class="title">wp-config.php</span><button class="copy" type="button" data-copy="constants-code">Copy</button></div><pre id="constants-code">define( 'JMJAP_PASSKEYS', true );&#10;define( 'JMJAP_PASSKEY_RP_ID', 'localhost' );&#10;define( 'JMJAP_PASSKEY_ORIGINS', "http://localhost:5173\nhttp://localhost:8888" );</pre></div>

The Blueprints write the settings into the database in a `runPHP` step, so a site made from one starts with passkeys on for the local app:

<div class="term"><div class="term-bar"><span class="title">courses-members-area/blueprint-passkeys.json L51-L54</span><button class="copy" type="button" data-copy="blueprint-code">Copy</button></div><pre id="blueprint-code">{&#10;  "step": "runPHP",&#10;  "code": "&lt;?php require_once '/wordpress/wp-load.php'; $settings = get_option( 'jwt_auth_pro_settings', array() ); if ( ! is_array( $settings ) ) { $settings = array(); } if ( empty( $settings['secret_key'] ) || strlen( $settings['secret_key'] ) &lt; 32 ) { $settings['secret_key'] = wp_generate_password( 64, false ); } $settings['access_token_expiry'] = $settings['access_token_expiry'] ?? 3600; $settings['refresh_token_expiry'] = $settings['refresh_token_expiry'] ?? 2592000; $settings['passkeys_enabled'] = 1; $settings['passkey_rp_id'] = 'localhost'; $settings['passkey_origins'] = 'http://localhost:5173' . chr(10) . 'http://localhost:8888'; update_option( 'jwt_auth_pro_settings', $settings ); flush_rewrite_rules( true );"&#10;},</pre></div>

The passkey origin list and the CORS allow-list are separate settings. CORS decides whether the browser lets the app read the REST responses. The passkey list decides which page origins may complete a ceremony. The local app needs its origin on both.

</section>

<section>

<h2 id="register">Register a passkey</h2>

Registration needs a signed-in user, so Fieldnote offers it in _Account_. It takes two requests with the browser prompt in between. [`registerPasskey()`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/passkeys.ts#L104-L109) sends them through the app's API client, which [adds the Bearer header](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/http.ts#L41-L49):

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/lib/passkeys.ts L104-L109</span><button class="copy" type="button" data-copy="register-code">Copy</button></div><pre id="register-code">export async function registerPasskey(name: string): Promise&lt;PasskeyRecord&gt; {&#10;  const options = await api.post(wpRest('/jwt/v1/passkeys/register/options'), {})&#10;  const credential = await createCredential(toCreationOptions(publicKeyOf(options)))&#10;  const created = await api.post(wpRest('/jwt/v1/passkeys/register/verify'), attestationPayload(credential, name))&#10;  return mapPasskey(unwrap(created))&#10;}</pre></div>

1.  `POST /passkeys/register/options` returns `data.publicKey` with the challenge, the RP, the user handle, the algorithms and the credentials the account already has, in `excludeCredentials`.
2.  The JSON holds binary fields as base64url text, so [`toCreationOptions()`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/passkeys.ts#L200-L224) decodes `challenge`, `user.id` and each excluded credential id into bytes before calling `navigator.credentials.create()`.
3.  The browser asks the user to verify and creates the key pair.
4.  `POST /passkeys/register/verify` receives the credential id, the name, the transports, and `clientDataJSON` and `attestationObject` encoded back to base64url ([`attestationPayload()`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/passkeys.ts#L271-L284)). The plugin stores the public key and returns the new passkey record.

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/lib/passkeys.ts L271-L284</span><button class="copy" type="button" data-copy="attestation-code">Copy</button></div><pre id="attestation-code">function attestationPayload(credential: PublicKeyCredential, name: string): Record&lt;string, unknown&gt; {&#10;  const response = credential.response as AuthenticatorAttestationResponse&#10;  const transports = typeof response.getTransports === 'function' ? response.getTransports() : []&#10;  return {&#10;    id: credential.id,&#10;    type: credential.type,&#10;    name: name.trim(),&#10;    transports,&#10;    response: {&#10;      clientDataJSON: bytesToBase64url(response.clientDataJSON),&#10;      attestationObject: bytesToBase64url(response.attestationObject),&#10;    },&#10;  }&#10;}</pre></div>

<figure class="shot"><img src="/assets/blog/sign-in-with-passkeys-jwt-auth-pro/account-passkeys.png" width="1280" height="1687" alt="Fieldnote My Account for Maya Chen: the profile form, and below it a Passkeys section with a Name field, an 'Add a passkey' button, two saved passkeys named 'Studio laptop' each with Rename and Remove buttons and the line 'Added 12/16/2026, 9:47:48 AM · Not used yet · internal', and the message 'Passkey saved.'." loading="lazy"><figcaption>The Passkeys section in My Account, right after a passkey was saved.</figcaption></figure>

</section>

<section>

<h2 id="signin">Sign in with a passkey</h2>

Sign-in is public. [`loginWithPasskey()`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/passkeys.ts#L96-L102) sends the username only when the person typed one:

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/lib/passkeys.ts L96-L102</span><button class="copy" type="button" data-copy="login-code">Copy</button></div><pre id="login-code">export async function loginWithPasskey(username?: string): Promise&lt;{ token: TokenBundle; user: SessionUser }&gt; {&#10;  const trimmed = username?.trim() ?? ''&#10;  const options = await postPublic('/jwt/v1/passkeys/login/options', trimmed ? { username: trimmed } : {})&#10;  const credential = await getCredential(toRequestOptions(publicKeyOf(options)))&#10;  const verified = await postPublic('/jwt/v1/passkeys/login/verify', assertionPayload(credential))&#10;  return sessionFrom(verified)&#10;}</pre></div>

*   **No username: discoverable sign-in.** The options carry no `allowCredentials`, and the browser offers the passkeys it has for this RP ID.
*   **A username or email: one account.** When that account has passkeys, the options include `allowCredentials` with their ids ([options for one account](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkeys.php#L426-L462)). A username that matches no account still gets options, so the response does not say whether the account exists.

The request uses `credentials: 'include'`, so the browser stores the `wp_jwt_refresh_token` cookie that `login/verify` sets. The body is the same as the one from `POST /token`, with `data.access_token`, `expires_in` and `user`. The assertion sent to `login/verify` holds the credential id and four response fields:

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/lib/passkeys.ts L257-L269</span><button class="copy" type="button" data-copy="assertion-code">Copy</button></div><pre id="assertion-code">function assertionPayload(credential: PublicKeyCredential): Record&lt;string, unknown&gt; {&#10;  const response = credential.response as AuthenticatorAssertionResponse&#10;  return {&#10;    id: credential.id,&#10;    type: credential.type,&#10;    response: {&#10;      clientDataJSON: bytesToBase64url(response.clientDataJSON),&#10;      authenticatorData: bytesToBase64url(response.authenticatorData),&#10;      signature: bytesToBase64url(response.signature),&#10;      userHandle: response.userHandle ? bytesToBase64url(response.userHandle) : null,&#10;    },&#10;  }&#10;}</pre></div>

After that, the session behaves like a password session: the access token stays in memory, a 401 triggers one refresh, and a reload asks `POST /jwt/v1/refresh` for a new access token with the cookie.

<figure class="shot"><img src="/assets/blog/sign-in-with-passkeys-jwt-auth-pro/session-after-reload.png" width="1280" height="900" alt="Fieldnote after a reload: the header shows Maya Chen, Student, and a Sign out button, so the session was restored." loading="lazy"><figcaption>After a passkey sign-in and a reload, Maya is still signed in through the refresh cookie.</figcaption></figure>

</section>

<section>

<h2 id="base64url">The base64url helpers</h2>

WebAuthn works with binary values: the challenge, the credential ids, the user handle and the signatures. JSON cannot carry bytes, so the plugin sends and expects them as unpadded base64url, the URL-safe alphabet of [RFC 4648, Section 5](https://www.rfc-editor.org/rfc/rfc4648.html#section-5): `-` and `_` instead of `+` and `/`, and no `=` padding. The browser APIs want `ArrayBuffer` values, so the app converts in both directions in [`src/lib/base64url.ts`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/base64url.ts):

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/lib/base64url.ts L15-L39</span><button class="copy" type="button" data-copy="b64-code">Copy</button></div><pre id="b64-code">export function bytesToBase64url(buffer: ArrayBuffer | Uint8Array): string {&#10;  const bytes = buffer instanceof Uint8Array ? buffer : new Uint8Array(buffer)&#10;  let binary = ''&#10;  for (let index = 0; index &lt; bytes.length; index += CHUNK) {&#10;    const slice = bytes.subarray(index, index + CHUNK)&#10;    binary += String.fromCharCode(...slice)&#10;  }&#10;  return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '')&#10;}&#10;&#10;export function base64urlToBytes(value: string): Uint8Array {&#10;  const trimmed = value.trim().replace(/=+$/g, '')&#10;  if (trimmed === '') return new Uint8Array()&#10;  if (!/^[A-Za-z0-9_-]+$/.test(trimmed)) {&#10;    throw new Error('Value is not unpadded base64url')&#10;  }&#10;  const padded = trimmed.replace(/-/g, '+').replace(/_/g, '/')&#10;  const pad = '='.repeat((4 - (padded.length % 4)) % 4)&#10;  const binary = atob(padded + pad)&#10;  const bytes = new Uint8Array(binary.length)&#10;  for (let index = 0; index &lt; binary.length; index += 1) {&#10;    bytes[index] = binary.charCodeAt(index)&#10;  }&#10;  return bytes&#10;}</pre></div>

`atob` and `btoa` read and write standard base64 as binary strings, one character per byte. The helpers swap the two URL-safe characters and the padding, and `bytesToBase64url` converts the bytes in chunks so a large buffer does not overflow the argument list of `String.fromCharCode`. Browsers that support [`PublicKeyCredential.parseCreationOptionsFromJSON()`](https://developer.mozilla.org/en-US/docs/Web/API/PublicKeyCredential/parseCreationOptionsFromJSON_static) can do this conversion themselves.

</section>

<section>

<h2 id="manage">Manage passkeys in My Account</h2>

The [Passkeys section](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/components/PasskeyManager.tsx) lists the signed-in user's passkeys with the date each was added, when it was last used and its transports. Each row can be renamed or removed, and removal asks for a second click to confirm. The three calls are:

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/lib/passkeys.ts L111-L125</span><button class="copy" type="button" data-copy="manage-code">Copy</button></div><pre id="manage-code">export async function listPasskeys(): Promise&lt;PasskeyRecord[]&gt; {&#10;  const body = await api.get(wpRest('/jwt/v1/passkeys'))&#10;  const data = unwrap(body)&#10;  const rows = Array.isArray(data.passkeys) ? data.passkeys : []&#10;  return rows.map(mapPasskey)&#10;}&#10;&#10;export async function renamePasskey(id: number, name: string): Promise&lt;PasskeyRecord&gt; {&#10;  const body = await api.patch(wpRest(`/jwt/v1/passkeys/${id}`), { name })&#10;  return mapPasskey(unwrap(body))&#10;}&#10;&#10;export async function deletePasskey(id: number): Promise&lt;void&gt; {&#10;  await api.delete(wpRest(`/jwt/v1/passkeys/${id}`))&#10;}</pre></div>

The `id` in these routes is the row id the list returns, not the credential id the browser uses. A rename with an empty name returns `invalid_passkey_name` (400). An id that is not one of the user's passkeys returns `passkey_not_found` (404). An account can keep [10 passkeys by default](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkey-config.php#L222-L231), and the next registration returns `passkey_limit` (400).

The same list is on the WordPress profile screen, where the account owner, or an administrator with `edit_users`, can [rename a passkey and save the profile, or revoke it](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkeys.php#L651-L697). That screen works even when passkey sign-in is off.

</section>

<section>

<h2 id="errors">Error handling</h2>

Errors come from two places: the browser prompt and the plugin. Fieldnote turns both into one sentence with [`passkeyErrorMessage()`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/passkey-status.ts#L176-L220).

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Error</th><th>Status</th><th>When</th><th>What Fieldnote shows</th></tr></thead><tbody><tr><td><code>NotAllowedError</code> from the browser</td><td>None</td><td>The prompt was closed or timed out</td><td>The passkey prompt was closed</td></tr><tr><td><code>SecurityError</code> from the browser</td><td>None</td><td>The RP ID does not match the page</td><td>The relying party does not match the page address</td></tr><tr><td><code>InvalidStateError</code> from the browser</td><td>None</td><td>The authenticator already has a passkey listed in <code>excludeCredentials</code></td><td>This passkey is already registered on this account</td></tr><tr><td><code>passkey_challenge</code></td><td>400</td><td>The challenge expired, was already used, or belongs to the other ceremony</td><td>Start the sign-in again</td></tr><tr><td><code>passkey_origin</code></td><td>400</td><td>The page origin is not on the passkey origin list</td><td>This page address is not allowed to use passkeys for this WordPress site</td></tr><tr><td><code>passkey_insecure_origin</code></td><td>400</td><td>None of the configured origins is HTTPS or <code>http://localhost</code></td><td>The same message</td></tr><tr><td><code>passkeys_disabled</code></td><td>403</td><td>Passkeys are off</td><td>Passkeys are turned off on this WordPress site</td></tr><tr><td><code>invalid_credentials</code></td><td>403</td><td>The passkey is unknown or revoked, the signature fails, or the account does not match</td><td>That passkey does not match an account on this site</td></tr><tr><td><code>passkey_rate_limited</code></td><td>429</td><td>More than <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkey-config.php#L190-L199">20 passkey requests from one address in 300 seconds</a> by default, counted separately for registration and sign-in</td><td>Wait a few minutes and try again</td></tr><tr><td><code>passkey_not_configured</code></td><td>500</td><td>The site has no valid RP ID or no origins</td><td>The passkey could not be verified</td></tr></tbody></table></div>

Before it shows the button, Fieldnote checks whether this page can use passkeys at all. [`assessPasskeys()`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/passkeys.ts#L45-L69) calls `POST /passkeys/login/options` once per site, reads `publicKey.rpId` from the answer, and [compares it with the page host](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/passkey-status.ts#L49-L55). When the button cannot work, the app hides it and shows a note, and the password form stays available.

<figure class="shot"><img src="/assets/blog/sign-in-with-passkeys-jwt-auth-pro/pages-passkey-explanation.png" width="1280" height="1026" alt="The Fieldnote sign-in screen built for GitHub Pages: under the password form, a note says 'This hosted demo cannot use passkeys. A passkey is tied to the WordPress relying party (fieldnote.wp.local), and this page is http://localhost:5174, so the browser would reject the ceremony. Password sign-in still works.' with a link 'How to run passkeys locally'." loading="lazy"><figcaption>The GitHub Pages build, served here from a local port and connected to a site whose RP ID is <code>fieldnote.wp.local</code>. The passkey button is replaced by an explanation.</figcaption></figure>

</section>

<section>

<h2 id="rp-id">Why the RP ID ties passkeys to a domain</h2>

The [WebAuthn specification defines the RP ID](https://www.w3.org/TR/webauthn-3/#rp-id) as "a valid domain string identifying the WebAuthn Relying Party", and says "a public key credential can only be used for authentication with the same entity (as identified by RP ID) it was registered with". The same section allows a caller to choose the RP ID "as long as the caller-specified RP ID value is a registrable domain suffix of or is equal to the caller's origin's effective domain". It also gives `http://localhost:8000` as a valid origin because it is localhost.

Three consequences follow:

*   **The page decides, not the WordPress host.** The browser compares the RP ID with the host of the page that calls `navigator.credentials`. A WordPress site can be on another host, as long as the RP ID fits the page.
*   **A page on another registrable domain cannot use the passkey.** The published Fieldnote app is on `juanma-wp.github.io`. A WordPress site on `fieldnote.wp.local` or on a `wpcomstaging.com` preview has an RP ID that is not `github.io` or one of its parents, so the browser refuses. The app shows the note above instead of the button.
*   **Changing the RP ID changes which passkeys work.** A passkey registered for `localhost` is not offered for `example.com`.

The API also needs a [secure context](https://developer.mozilla.org/en-US/docs/Web/Security/Secure_Contexts). The plugin accepts HTTPS origins, and HTTP only on `localhost` and the loopback addresses ([`is_secure_origin()`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkey-config.php#L306-L317)). `127.0.0.1` is a secure context, but it is not the host `localhost`, so open the app as `http://localhost:5173`.

</section>

<section>

<h2 id="production">Production on the same registrable domain</h2>

In production, put the front end and WordPress on the same registrable domain. The passkey is then bound to a domain you control, and the refresh cookie is first-party.

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Setup</th><th>Relying party ID</th><th>Allowed origins</th></tr></thead><tbody><tr><td>App and WordPress on <code>example.com</code></td><td><code>example.com</code> (the default)</td><td><code>https://example.com</code> (the default)</td></tr><tr><td>App on <code>app.example.com</code>, WordPress on <code>example.com</code> or <code>api.example.com</code></td><td><code>example.com</code></td><td><code>https://app.example.com</code> and the WordPress origin</td></tr><tr><td>Local app on Vite, WordPress in Studio or wp-env</td><td><code>localhost</code></td><td><code>http://localhost:5173</code>, plus <code>http://localhost:8888</code> for wp-env</td></tr></tbody></table></div>

Set the parent domain as the RP ID when the app is on a subdomain, because the page host must be the RP ID or a subdomain of it. `notexample.com` does not match `example.com`. Add the app's origin to the CORS allow-list as well. The localhost values written by the Blueprints are for local development, so replace them before the site goes live.

</section>

<section>

<h2 id="wpenv">WordPress on localhost with wp-env</h2>

With wp-env, WordPress is at `http://localhost:8888` and the app at `http://localhost:5173`. Both are `localhost`, so the refresh cookie is same-site and a reload keeps the session. `npm run demo` installs JWT Auth Pro 1.3.0, so point wp-env at the 1.5.0 release zip in `courses-members-area/.wp-env.override.json`, which Git ignores:

<div class="term"><div class="term-bar"><span class="title">courses-members-area/.wp-env.override.json</span><button class="copy" type="button" data-copy="override-code">Copy</button></div><pre id="override-code">{&#10;  "plugins": [&#10;    "../juanma-jwt-auth-pro-1.5.0.zip",&#10;    "./wordpress/fieldnote-courses"&#10;  ]&#10;}</pre></div>

From `courses-members-area/`, run `npm run wp:start` and `npm run wp:seed`, then `npm run dev`, and connect the app to `http://localhost:8888`. The [seed](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/scripts/seed.sh#L33-L41) turns passkeys on with RP ID `localhost` and the origins `http://localhost:5173` and `http://localhost:8888`. The Docker-only demo accounts are listed in the [README](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/README.md#alternative-docker-and-wp-env).

</section>

<section>

<h2 id="limits">Limits</h2>

*   **A passkey is registered only by a signed-in user.** A new user signs in with a password first, then adds a passkey in _Account_.
*   **The GitHub Pages demo cannot use passkeys** against a WordPress site on another registrable domain. It explains why and keeps password sign-in.
*   **A reload keeps the session only when the refresh cookie survives.** With WordPress on another site, such as a Studio `.local` domain, the browser can drop the cross-site cookie.
*   **Removing a passkey stops future sign-ins with it.** [The plugin marks the passkey as revoked](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkey-repository.php#L377-L388), and [sign-in rejects a revoked passkey](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.5.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-passkeys.php#L494-L497).

</section>