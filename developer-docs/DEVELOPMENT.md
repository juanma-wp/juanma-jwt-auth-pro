# Development Guide

## Setup

Requirements: PHP 7.4+ (CI also runs 8.4 and 8.5), Composer, Node.js 16+ and npm 8+. Docker is required for wp-env.

```bash
npm install
composer install
```

`composer install` also installs the plugin's production dependency (`wp-rest-auth/auth-toolkit`) inside `plugin/juanma-jwt-auth-pro/`.

## Running tests

wp-env uses the WordPress 7.1 branch (`WordPress/WordPress#7.1-branch`), PHP 8.1, port **8891** (site) and **8892** (tests). See `.wp-env.json`.

```bash
# WordPress environment
npm run env:start
# or
composer run env:start

# Inside wp-env: unit tests, integration tests, then Behat
composer test
npm test

composer test-unit
composer test-integration

# Unit tests on the host, without Docker. Covers tests/unit/.
composer test-local
```

Stop or reset the environment with `npm run env:stop`, `npm run env:clean`, and `npm run env:destroy` (`composer run` accepts the same `env:*` script names).

Lint and static analysis:

```bash
composer lint
composer phpstan
```

## Cross-Origin Development Setup

When developing a frontend application (React, Vue, Angular, etc.) on a different port or domain than your WordPress installation, you need to configure CORS and cookie settings properly.

### Quick Setup for Cross-Origin Development

The plugin detects development when `WP_ENVIRONMENT_TYPE` is unset and the host is localhost, `.local`, `.test`, or `.localhost` (or when `WP_DEBUG` is true). Another port on the same host is **same-site**, so the default HTTP development cookie is:

- **SameSite**: `Lax` (sent on same-site requests, including `localhost:5173` → `localhost:8884`)
- **Secure**: `false` on HTTP, `true` on HTTPS
- **HttpOnly**: `true`
- **Path**: `/`

`SameSite=None` without `Secure` is never sent. Browsers reject it, including on localhost. `SameSite=None; Secure` is used only for a cross-site request when the WordPress site itself is HTTPS. A SPA on a different site over plain HTTP cannot store the refresh cookie; use HTTPS or a same-site proxy.

### Example Setup

**Frontend**: `http://localhost:5173` (Vite/React)
**Backend**: `http://localhost:8884` (WordPress)

#### 1. Configure CORS Origins

In your WordPress admin panel, go to:
**Settings → JuanMa JWT Auth Pro → General Settings**

Add your frontend origin to **CORS Allowed Origins**:
```
http://localhost:5173
http://localhost:3000
http://localhost:5174
```

#### 2. That's it!

The plugin automatically:
- Sets `SameSite=Lax` for this same-site HTTP setup (different ports, same host)
- Leaves `Secure` off on HTTP so the browser stores the cookie

### Frontend Configuration

Make sure your frontend includes credentials in requests:

#### Fetch API
```javascript
fetch('http://localhost:8884/wp-json/jwt/v1/refresh', {
  method: 'POST',
  credentials: 'include', // Important: includes cookies
  headers: {
    'Content-Type': 'application/json'
  }
})
```

#### Axios
```javascript
import axios from 'axios';

const api = axios.create({
  baseURL: 'http://localhost:8884/wp-json',
  withCredentials: true // Important: includes cookies
});

// Refresh token
api.post('/jwt/v1/refresh');
```

### Alternative: Proxy Configuration

If you prefer to avoid cross-origin issues entirely, configure your frontend dev server to proxy API requests:

#### Vite
```javascript
// vite.config.js
export default {
  server: {
    proxy: {
      '/wp-json': {
        target: 'http://localhost:8884',
        changeOrigin: true,
        secure: false,
      }
    }
  }
}
```

#### Create React App
```javascript
// package.json
{
  "proxy": "http://localhost:8884"
}
```

#### Next.js
```javascript
// next.config.js
module.exports = {
  async rewrites() {
    return [
      {
        source: '/wp-json/:path*',
        destination: 'http://localhost:8884/wp-json/:path*',
      },
    ]
  },
}
```

With proxy configuration, make requests to `/wp-json/jwt/v1/refresh` instead of the full URL.

### Custom Cookie Configuration

If you need different cookie settings, you can override them in `wp-config.php`:

```php
// Same-site HTTP development. SameSite=None without Secure is rewritten to Lax.
define('JWT_AUTH_COOKIE_SAMESITE', 'Lax');
define('JWT_AUTH_COOKIE_SECURE', false);
define('JWT_AUTH_COOKIE_PATH', '/');
```

Or use filters in your theme/plugin:

```php
add_filter('jwt_auth_cookie_samesite', function () {
    return 'Lax';
});
```

Returning `None` while the site is HTTP is coerced to `Lax`. On HTTPS, `None` is kept and `Secure` is turned on.

### Environment Detection

wp-rest-auth-toolkit 1.3.0 detects the environment in this order:

1. An explicit `WP_ENVIRONMENT_TYPE` constant or environment variable (`local` is development). This wins even on localhost.
2. Otherwise the WordPress 5.5+ default of `production` from `wp_get_environment_type()` is ignored, and:
   - **Development**: localhost, `127.0.0.1`, `::1`, `*.local`, `*.test`, `*.localhost`, or `WP_DEBUG`
   - **Staging**: the host contains `staging`, `dev`, or `test`
   - **Production**: anything else

Set `WP_ENVIRONMENT_TYPE` to `production` on a public site that also defines `WP_DEBUG`.

### Troubleshooting

Cookie, refresh-token, and CORS failures are collected in [TROUBLESHOOTING.md](TROUBLESHOOTING.md).

### Production Considerations

**Important**: These development settings are **NOT suitable for production**!

In production:
- Always use HTTPS. Plain HTTP keeps `Secure`, so browsers drop the cookie. Site Health reports this. An https home URL counts. Forwarded HTTPS headers count only when `juanma_jwt_auth_pro_trust_forwarded_https` returns true or the proxy is listed in `juanma_jwt_auth_pro_trusted_proxies`.
- Same-site frontends get `SameSite=Strict` and `Secure`. Cross-site HTTPS frontends get `SameSite=None` and `Secure`.
- Pretty permalinks use cookie `Path=/wp-json/`. Plain permalinks use `/`.
- Restrict CORS origins to the real frontend domains. Consider a reverse proxy instead of cross-site cookies.

The plugin automatically uses secure settings in production environments.
