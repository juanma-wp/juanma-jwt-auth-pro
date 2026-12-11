# Troubleshooting

Refresh tokens are HTTP-only cookies named `wp_jwt_refresh_token`. The access token is returned in JSON and sent as `Authorization: Bearer`.

## Refresh returns 401

Login succeeds, then `POST /wp-json/jwt/v1/refresh` returns 401 or `missing_refresh_token`.

1. **The WordPress site is plain HTTP in production or staging.** The cookie is `Secure`, and browsers drop it. Login can still return an access token. `POST /jwt/v1/refresh` returns `missing_refresh_token` and a hint. Put WordPress on HTTPS, or set `$_SERVER['HTTPS']` to `on`. An https home URL also counts. Forwarded `X-Forwarded-Proto` / `X-Forwarded-Ssl` count only when `juanma_jwt_auth_pro_trust_forwarded_https` returns true or `REMOTE_ADDR` is in `juanma_jwt_auth_pro_trusted_proxies`. Site Health reports this.
2. **SameSite does not match the site.** Another port on the same host is same-site: `SameSite=Lax` is sent, including on credentialed `POST`. A different registrable domain is cross-site and needs `SameSite=None` **and** `Secure` (HTTPS). `SameSite=None` without `Secure` is never emitted; Chrome rejects it even on localhost. Sibling subdomains (`app.example.com` and `api.example.com`) are same-site.
3. **The browser is blocking third-party cookies.** Use the same site (or a subdomain you can treat as first-party), or proxy `/wp-json` through the frontend dev server. See [DEVELOPMENT.md](DEVELOPMENT.md).
4. **The request does not include credentials.** `fetch` needs `credentials: 'include'`. Axios needs `withCredentials: true`.
5. **The origin is not allowed.** In **Settings → JuanMa JWT Auth Pro**, add the exact frontend origin, including scheme and port (`http://localhost:5173`).
6. **The cookie was stored for a different host or path.** In DevTools → Application → Cookies, confirm `wp_jwt_refresh_token` exists for the WordPress host, then compare the `Cookie` request header. Clear site cookies and log in again. Production pretty permalinks use `Path=/wp-json/`. Plain permalinks (`/?rest_route=/jwt/v1/refresh`) need `Path=/` (or the subdirectory home path). A `/wp-json/` cookie is not sent to `/?rest_route=`.

The refresh cookie is not readable from JavaScript. That is the HTTP-only flag. It still shows under Application → Cookies and is sent by the browser.

## CORS errors

The browser reports that the request was blocked by CORS policy.

1. Add the exact origin (scheme, host, and port) under **Settings → JuanMa JWT Auth Pro**.
2. Do not use `*` when the request uses credentials.
3. Confirm the response includes `Access-Control-Allow-Origin` set to that origin and `Access-Control-Allow-Credentials: true`.

Details and client examples: [cors-and-cookies.md](cors-and-cookies.md).

## Local HTTP

When `WP_ENVIRONMENT_TYPE` is unset, toolkit 1.3.0 treats localhost, `*.local`, `*.test`, `*.localhost`, and `WP_DEBUG` as development, so HTTP can set `Secure` to false. WordPress otherwise reports `production` from `wp_get_environment_type()`, and that default is not used. Set `WP_ENVIRONMENT_TYPE` to force production, staging, or development. Production and staging defaults keep `Secure` even on HTTP, which browsers drop; the Site Health test says so. Same-site production HTTPS uses `SameSite=Strict`. Cross-site production HTTPS uses `SameSite=None` and `Secure`.

Override `SameSite`, `Secure`, `Path`, `Domain`, and `HttpOnly` with the matching `JWT_AUTH_COOKIE_*` constants or the `jwt_auth_cookie_*` filters. Those filters run after constants, so a filter at the default priority overrides the matching constant. `JWT_AUTH_COOKIE_NAME`, `JWT_AUTH_COOKIE_LIFETIME`, and `JWT_AUTH_COOKIE_ENABLED` do not change the refresh cookie. See [cookie-configuration.md](cookie-configuration.md).
