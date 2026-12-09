# Cookie configuration

The refresh cookie is always named `wp_jwt_refresh_token` (`JuanMa_JWT_Auth_Pro::REFRESH_COOKIE_NAME`). Login, refresh, and logout pass that name to `wp_auth_jwt_set_cookie()` and read it back with `Cookie::get()`. The cookie expiry is the refresh-token lifetime: `JMJAP_REFRESH_TTL` in `wp-config.php`, otherwise the saved refresh expiry, default 2592000 seconds (30 days). Each login or rotation sets `expires` to now plus that lifetime.

What you can change is the attributes around that cookie: `SameSite`, `Secure`, `Path`, `Domain`, and `HttpOnly`.

## Attributes that are applied

`wp_auth_jwt_set_cookie()` (`includes/helpers.php`) reads `path`, `httponly`, `secure`, and `domain` from `JuanMa_JWT_Auth_Pro_Cookie_Config::get_config()`, then applies `juanma_jwt_auth_pro_cookie_samesite` and pairs `SameSite=None` with `Secure`.

`get_config()` calls toolkit 1.3.0 `CookieConfig::getConfig()`. Later steps override earlier ones:

1. Base defaults (`HttpOnly` true, `Secure` true, `SameSite` `Lax`, path `/`, empty domain).
2. Environment defaults, when auto-detect is on. The `jwt_auth_cookie_environment_defaults` filter can change that slice before it is merged. The permalink-aware path is applied later, in step 5.
3. A stored `jwt_auth_cookie_config` option, for fields that are set and are not `auto`. The Cookie Settings screen is read-only and does not save this option.
4. Constants: `JWT_AUTH_COOKIE_SAMESITE`, `JWT_AUTH_COOKIE_SECURE`, `JWT_AUTH_COOKIE_PATH`, `JWT_AUTH_COOKIE_DOMAIN`, `JWT_AUTH_COOKIE_HTTPONLY`, and `JWT_AUTH_COOKIE_AUTO_DETECT`.
5. The `jwt_auth_cookie_config` filter. This plugin hooks it at priority 1 to set the permalink-aware path when auto-detect is on and `path` is not locked by a constant or a saved option.
6. Per-field filters: `jwt_auth_cookie_samesite`, `jwt_auth_cookie_secure`, `jwt_auth_cookie_path`, `jwt_auth_cookie_domain`, `jwt_auth_cookie_httponly`.
7. Toolkit validation, which pairs `SameSite=None` with `Secure`.

`jwt_auth_cookie_config` and the per-field filters run after constants. A callback at the default priority overrides the matching constant. The plugin's own path adjustment does not: a defined `JWT_AUTH_COOKIE_PATH`, or a saved non-`auto` path, is left as it is. `juanma_jwt_auth_pro_cookie_samesite` runs after `get_config()` and can change `SameSite` again. `None` without `Secure` is still rewritten.

`JWT_AUTH_COOKIE_AUTO_DETECT` set to false skips the environment defaults. You then get the base defaults plus any other constants you set. The permalink path adjustment is skipped as well.

## Constants that do not change the cookie

The toolkit copies these onto the config array. This plugin does not read them when it sets or reads the refresh cookie. Do not set them expecting a different cookie. They are not implemented here.

| Constant | What the code does instead |
| --- | --- |
| `JWT_AUTH_COOKIE_NAME` | Ignored. The name is `wp_jwt_refresh_token`. |
| `JWT_AUTH_COOKIE_LIFETIME` | Ignored. Expiry follows the refresh-token lifetime (`JMJAP_REFRESH_TTL` or the saved refresh expiry). |
| `JWT_AUTH_COOKIE_ENABLED` | Ignored. Nothing checks it before `wp_auth_jwt_set_cookie()`. There is no switch that stops the cookie from being set. |

The same is true of the filters `jwt_auth_cookie_name`, `jwt_auth_cookie_lifetime`, and `jwt_auth_cookie_enabled`. They can change the array returned by `get_config()`. They do not change the `Set-Cookie` header.

## Constants that do change the cookie

```php
// wp-config.php — production, pretty permalinks
define('JWT_AUTH_COOKIE_SAMESITE', 'Strict');
define('JWT_AUTH_COOKIE_SECURE', true);
define('JWT_AUTH_COOKIE_HTTPONLY', true);
define('JWT_AUTH_COOKIE_PATH', '/wp-json/');
define('JWT_AUTH_COOKIE_DOMAIN', '');

// Development: same-site HTTP, including another localhost port
define('JWT_AUTH_COOKIE_SECURE', false);
define('JWT_AUTH_COOKIE_SAMESITE', 'Lax');
```

| Constant | Effect |
| --- | --- |
| `JWT_AUTH_COOKIE_SAMESITE` | `Strict`, `Lax`, or `None`. `None` is sent only with `Secure`. |
| `JWT_AUTH_COOKIE_SECURE` | `Secure` flag. |
| `JWT_AUTH_COOKIE_HTTPONLY` | `HttpOnly` flag. Default `true`. |
| `JWT_AUTH_COOKIE_PATH` | Cookie path. Locks out the automatic permalink path. |
| `JWT_AUTH_COOKIE_DOMAIN` | Cookie domain. Empty means the current host. |
| `JWT_AUTH_COOKIE_AUTO_DETECT` | When `false`, environment defaults and the automatic path are not applied. |

## Filters that change the cookie

```php
add_filter('jwt_auth_cookie_config', function ($config) {
    $config['samesite'] = 'Lax';
    $config['secure'] = true;
    return $config;
});

add_filter('jwt_auth_cookie_samesite', function ($samesite, $config) {
    if ($config['environment'] === 'staging') {
        return 'Lax';
    }
    return $samesite;
}, 10, 2);

// Runs after the toolkit config. None without Secure is rewritten afterwards.
add_filter('juanma_jwt_auth_pro_cookie_samesite', function ($samesite) {
    return $samesite;
});
```

`jwt_auth_cookie_environment_defaults` changes the environment slice before saved options and constants are applied. A later constant or field filter still wins.

To change how long the cookie lasts, set `JMJAP_REFRESH_TTL` or the refresh expiry in **Settings → JuanMa JWT Auth Pro**. Do not use `jwt_auth_cookie_lifetime`.

## Environment detection

wp-rest-auth-toolkit 1.3.0 detects the environment in this order. This plugin uses that result.

1. **Explicit `WP_ENVIRONMENT_TYPE`** (constant or environment variable). `local` is treated as development. This wins over the host, including on localhost.
2. **Host and debug fallback**, used when that value is unset. WordPress 5.5+ still returns `production` from `wp_get_environment_type()` in that case; the toolkit does not treat that default as an explicit choice.
   - Development: `localhost`, `127.0.0.1`, `::1`, `*.local`, `*.test`, `*.localhost`, or `WP_DEBUG`
   - Staging: host contains `staging`, `dev`, or `test`
   - Production: everything else

### Runtime cookie attributes

`SameSite=None` is never sent without `Secure`. Another port on the same host is same-site. Sibling subdomains (`app.example.com` and `api.example.com`) are same-site. `SameSite=None; Secure` is selected only for a cross-site request when the site is HTTPS.

| Environment | Transport | Relationship | SameSite | Secure | Path |
| --- | --- | --- | --- | --- | --- |
| development | HTTP | same-site (including another localhost port) | Lax | no | `/` |
| development | HTTP | cross-site | Lax | no | `/` |
| development | HTTPS | same-site | Lax | yes | `/` |
| development | HTTPS | cross-site | None | yes | `/` |
| staging | HTTP | same-site | Lax | yes | `/` |
| staging | HTTPS | same-site | Lax | yes | `/` |
| staging | HTTPS | cross-site | None | yes | `/` |
| production | HTTP | same-site or cross-site | Strict | yes | `/wp-json/` or `/` |
| production | HTTPS | same-site | Strict | yes | `/wp-json/` or `/` |
| production | HTTPS | cross-site | None | yes | `/wp-json/` or `/` |

Production `Path` is `/wp-json/` (or `/blog/wp-json/` in a subdirectory) when pretty permalinks are on. Plain permalinks (`/?rest_route=`) use the home path, usually `/`, because a `/wp-json/` cookie is not sent to that URL. Staging and development use `/`.

No environment default uses `Path=/wp-json/jwt/v1/`.

Static defaults from `JuanMa_JWT_Auth_Pro_Cookie_Config::get_environment_defaults()` (no `Origin` header) are:

#### Development

```php
'secure'   => false, // runtime follows HTTPS
'samesite' => 'Lax',
'path'     => '/',
```

#### Staging

```php
'secure'   => true,
'samesite' => 'Lax',
'path'     => '/',
```

#### Production

```php
'secure'   => true,
'samesite' => 'Strict',
'path'     => '/wp-json/',
```

There is no `JWT_AUTH_DEBUG` constant. When `WP_DEBUG` is true, `wp_auth_jwt_set_cookie()` logs the cookie name it was given, the path, `Secure`, `SameSite`, and any developer hint via `error_log`.

## Debug logging

There is no `JWT_AUTH_DEBUG` constant. With `WP_DEBUG` enabled, setting the refresh cookie writes lines like:

```
JWT Cookie Debug - Setting cookie: wp_jwt_refresh_token
JWT Cookie Debug - Path: /
JWT Cookie Debug - Secure: false
JWT Cookie Debug - SameSite: Lax
JWT Cookie Debug - Hint: ...
```

A missing refresh cookie on `POST /jwt/v1/refresh` returns `missing_refresh_token` plus the same hint in the error message and in `data.hint`. Production or staging without HTTPS also raises a Site Health test (`jmjap_refresh_cookie_https`) and an admin notice. Development HTTP is a Site Health recommendation, not an admin error, because same-site HTTP still works.

## Examples

### Subdomain cookie sharing

```php
define('JWT_AUTH_COOKIE_DOMAIN', '.example.com');
define('JWT_AUTH_COOKIE_PATH', '/');
```

### Development with HTTPS

```php
define('JWT_AUTH_COOKIE_SECURE', true);
```

### Headless WordPress (SPA on another site)

Cross-site HTTPS needs `SameSite=None` and `Secure`. The plugin selects that pair for a cross-site HTTPS request when auto-detect is on. To force it:

```php
define('JWT_AUTH_COOKIE_SAMESITE', 'None');
define('JWT_AUTH_COOKIE_SECURE', true);
define('JWT_AUTH_COOKIE_DOMAIN', '');
define('JWT_AUTH_COOKIE_PATH', '/');
```

When `Secure` is false, `None` is rewritten to `Lax` (on HTTP, including localhost). If `Secure` is forced on, `None; Secure` is sent as is, and browsers drop it on non-localhost HTTP. A cross-site SPA cannot store the refresh cookie over HTTP.

### Plain permalinks

```php
define('JWT_AUTH_COOKIE_PATH', '/');
```

Use the subdirectory home path when WordPress is not installed at the domain root.

## Validation the cookie actually follows

1. When `Secure` is false, `None` is rewritten to `Lax` (on HTTP, including localhost). If `Secure` is forced on, `None; Secure` is sent as is, and browsers drop it on non-localhost HTTP.
2. `SameSite` must be `Strict`, `Lax`, or `None`. Anything else becomes `Lax`.
3. The cookie name is `wp_jwt_refresh_token`. It is not taken from configuration, and it does not fall back to `auth_session` or `jwtauth_session`.
4. Cookie expiry is the refresh-token lifetime, not a separate cookie lifetime.

## Troubleshooting

### The browser did not store the cookie

1. The name to look for is `wp_jwt_refresh_token`. `JWT_AUTH_COOKIE_NAME` does not rename it.
2. If `Secure` is set, the site must be HTTPS. Production and staging default to `Secure`.
3. Check the browser for SameSite warnings. `None` without `Secure` is not sent.
4. With `WP_DEBUG`, the debug lines above show the path, `Secure`, and `SameSite` that were used.

### The cookie is stored but not sent to `/jwt/v1/refresh`

1. Compare `Path` with the request URL. Pretty permalinks in production use `/wp-json/`. Plain permalinks (`/?rest_route=`) need `/` or the home path.
2. `SameSite=Lax` or `Strict` is not sent on a cross-site request. Cross-site SPAs need `None` and `Secure`.
3. Check `Domain`. An empty domain is host-only.

### The cookie expires sooner or later than expected

Expiry follows `JMJAP_REFRESH_TTL` or **Settings → JuanMa JWT Auth Pro → Refresh token expiry**. `JWT_AUTH_COOKIE_LIFETIME` has no effect. Rotation sets a new expiry of now plus that lifetime.

## Reading the active attributes

```php
$config = JuanMa_JWT_Auth_Pro_Cookie_Config::get_config();
```

`path`, `samesite`, `secure`, `httponly`, and `domain` are the attributes passed to `setcookie`, before `juanma_jwt_auth_pro_cookie_samesite`. `name`, `lifetime`, and `enabled` on this array are not used when the cookie is set. There is no `JWT_Cookie_Config` class.

```php
$env = JuanMa_JWT_Auth_Pro_Cookie_Config::get_environment();
// 'development', 'staging', or 'production'
```

## Further reading

- [CORS and cookies](./cors-and-cookies.md)
- [Troubleshooting](./TROUBLESHOOTING.md)
- [WordPress environment types](https://make.wordpress.org/core/2020/07/24/new-wp_get_environment_type-function-in-wordpress-5-5/)
