# CORS & Cookies

Guidance for SPAs/mobile apps using JWT Auth Pro across origins.

## Client (fetch)

- Include credentials for login/refresh/logout so cookies are sent:

```javascript
await fetch('https://api.example.com/wp-json/jwt/v1/token', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  credentials: 'include',
  body: JSON.stringify({ username, password })
});

await fetch('https://api.example.com/wp-json/jwt/v1/refresh', {
  method: 'POST',
  credentials: 'include'
});
```

- Send access token in Authorization header for API calls:

```javascript
await fetch('https://api.example.com/wp-json/wp/v2/posts', {
  headers: { Authorization: `Bearer ${accessToken}` }
});
```

## Server (CORS headers)

When using cookies cross-site:

- Access-Control-Allow-Origin: https://your-frontend.example
- Access-Control-Allow-Credentials: true
- Access-Control-Allow-Headers: Content-Type, Authorization
- Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS

Notes:
- Allowed origins follow the toolkit rules in the section below. A bare `*` is ignored.
- Ensure OPTIONS preflight is handled and returns the same headers.

## Cookie attributes

- HttpOnly always.
- Same-site HTTP development: `SameSite=Lax`, `Secure` off, `Path=/`. Another localhost port is this case.
- Cross-site HTTPS: `SameSite=None`, `Secure`, because browsers reject `None` without `Secure`.
- Production same-site: `SameSite=Strict`, `Secure`, `Path=/wp-json/` with pretty permalinks, or `Path=/` with `?rest_route=`.
- There is no `JWT_AUTH_DEBUG` constant. `WP_DEBUG` logs the attributes that were set.

## WordPress plugin settings

- Configure allowed origins in plugin settings (Settings → JuanMa JWT Auth Pro).
- Enable debug logging if troubleshooting CORS/cookie issues.

## Allowed origins (toolkit 1.3.0)

The plugin passes **CORS Allowed Origins** to `Cors::enableForWordPress()`. That class removes WordPress core's `rest_send_cors_headers` callback, which otherwise reflects any `Origin` and sends `Access-Control-Allow-Credentials: true`.

- Leave the list empty to deny cross-origin requests. Same-origin requests still work.
- One origin per line. A line that is only `*` is ignored and is never combined with credentials.
- A `*` matches one DNS label. `https://*.example.com` matches `https://app.example.com` and does not match `https://a.b.example.com`, `https://evilexample.com`, `https://example.com.evil.net`, or `https://a.example.com@evil`.
- The scheme and port must match exactly. `https://app.example.com` does not match `https://app.example.com:443`.
- Comparison ignores letter case and one trailing slash. `Vary: Origin` is sent when the request has an `Origin` header.


