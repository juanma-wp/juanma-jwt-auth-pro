# JWT authentication diagrams

These diagrams match the current plugin. Each picture shows one happy path. Error codes are in the table under that picture, not inside the drawing.

Every diagram uses the same zones, so it is clear where each part runs:

| Zone | Where it runs |
| --- | --- |
| Client | Browser or SPA. The access JWT stays in memory. The browser stores the refresh token in the HttpOnly cookie `wp_jwt_refresh_token`. |
| Server | The web server running WordPress. REST `jwt/v1`, JuanMa JWT Auth Pro, and the Strauss-prefixed toolkit inside the plugin. |
| Database | The WordPress database. Table `{prefix}jwt_refresh_tokens`. |
| Secret | `JMJAP_SECRET` in `wp-config.php`, on the server. |

The client reaches the server over HTTPS. The plugin reads and writes the database. Colors are the same in every diagram: client blue, plugin yellow, toolkit green, database grey, secrets and errors red.

## 1. Login

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart TD
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  subgraph clientZone ["Client · browser / SPA"]
    A["1. Username and password"]:::client
    E["5. Browser stores the HttpOnly cookie"]:::client
  end
  subgraph serverZone ["Server · WordPress"]
    B["2. POST /jwt/v1/token"]:::plugin
    C["3. wp_authenticate"]:::plugin
    D["4. HS256 JWT, iss wp-rest-auth-jwt"]:::plugin
    K["JMJAP_SECRET in wp-config.php"]:::secret
  end
  subgraph dbZone ["WordPress database"]
    F["6. Store the hash in jwt_refresh_tokens"]:::db
  end
  A -->|HTTPS| B --> C --> D
  D --> K
  D -->|HTTPS Set-Cookie| E
  D --> F
  style clientZone fill:#e7f5ff,stroke:#1c7ed6,color:#1c2b33
  style serverZone fill:#fff9db,stroke:#f08c00,color:#1c2b33
  style dbZone fill:#f1f3f5,stroke:#868e96,color:#1c2b33
```

| Result | Code | Status |
| --- | --- | --- |
| Username or password missing | `missing_credentials` | 400 |
| `wp_authenticate` fails | `invalid_credentials` | 403 |

The access token header is `typ: JWT`, `alg: HS256`. The payload is `iss` (`wp-rest-auth-jwt`), `sub` (user id as a string), `iat`, `exp`, `jti`, and `roles` on login. The refresh cookie value is a 64-character hex string. The table stores a hash, plus `user_id`, `expires_at`, `ip_address`, `user_agent`, and `token_type` `jwt`.

## 2. Tokens this plugin did not issue

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart TD
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef toolkit fill:#b2f2bb,stroke:#2f9e44,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  subgraph clientZone ["Client · browser / SPA"]
    H["Authorization: Bearer"]:::client
  end
  subgraph serverZone ["Server · WordPress"]
    A["1. rest_authentication_errors, priority 20"]:::plugin
    B["2. BearerToken extract"]:::toolkit
    C["3. Peek: HS256, typ JWT or absent, iss wp-rest-auth-jwt"]:::toolkit
    D["4. Token issued by this plugin"]:::plugin
    E["5. wp_set_current_user and return true"]:::plugin
    F["Not issued here. Leave the result unchanged."]:::secret
  end
  H -->|HTTPS| A --> B --> C --> D --> E
  C --> F
  style clientZone fill:#e7f5ff,stroke:#1c7ed6,color:#1c2b33
  style serverZone fill:#fff9db,stroke:#f08c00,color:#1c2b33
```

| Result | Code | Status |
| --- | --- | --- |
| Secret missing for a token this plugin owns | `jwt_secret_missing` | 500 |
| Bad signature, bad shape, or expired | `invalid_token` | 401 |
| `sub` missing | `invalid_token_subject` | 401 |
| User does not exist | `invalid_token_user` | 401 |

A Bearer token that fails the peek was not issued by this plugin. The plugin returns the incoming `rest_authentication_errors` result unchanged, and other auth handlers decide. A protected route with no accepted token is WordPress's own 401.

## 3. Refresh

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart TD
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef toolkit fill:#b2f2bb,stroke:#2f9e44,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  subgraph clientZone ["Client · browser / SPA"]
    A["1. Browser sends cookie wp_jwt_refresh_token"]:::client
    D["4. Browser stores the new HttpOnly cookie"]:::client
  end
  subgraph serverZone ["Server · WordPress"]
    B["2. POST /jwt/v1/refresh"]:::plugin
    C["3. Toolkit validates, plugin issues a new HS256 JWT"]:::toolkit
  end
  subgraph dbZone ["WordPress database"]
    E["5. Revoke the old row and store the new hash"]:::db
  end
  A -->|HTTPS| B --> C --> E
  C -->|HTTPS Set-Cookie| D
  style clientZone fill:#e7f5ff,stroke:#1c7ed6,color:#1c2b33
  style serverZone fill:#fff9db,stroke:#f08c00,color:#1c2b33
  style dbZone fill:#f1f3f5,stroke:#868e96,color:#1c2b33
```

| Result | Code | Status |
| --- | --- | --- |
| Cookie missing | `missing_refresh_token` | 401 |
| Unknown, expired, or `is_revoked` | `invalid_refresh_token` | 401 |
| User id has no user | `invalid_user` | 401 |

Rotation is the default. `juanma_jwt_auth_pro_rotate_refresh_token` can turn it off, and then the same cookie stays valid. Reusing a rotated cookie is `invalid_refresh_token`. That does not revoke the user's other rows.

## 4. Logout

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart TD
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  subgraph clientZone ["Client · browser / SPA"]
    A["1. POST /jwt/v1/logout"]:::client
    D["4. Browser drops the cookie"]:::client
  end
  subgraph serverZone ["Server · WordPress"]
    C["3. Clear wp_jwt_refresh_token, return 200"]:::plugin
  end
  subgraph dbZone ["WordPress database"]
    B["2. If the cookie is present, set is_revoked"]:::db
  end
  A -->|HTTPS| B --> C -->|HTTPS| D
  style clientZone fill:#e7f5ff,stroke:#1c7ed6,color:#1c2b33
  style serverZone fill:#fff9db,stroke:#f08c00,color:#1c2b33
  style dbZone fill:#f1f3f5,stroke:#868e96,color:#1c2b33
```

A missing cookie is still a 200. Logout does not invalidate an access token that was already issued. That token stays in client memory until `exp`.

## 5. Session revocation

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart TD
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef toolkit fill:#b2f2bb,stroke:#2f9e44,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  subgraph clientZone ["Client · browser / SPA"]
    R["DELETE /jwt/v1/sessions"]:::client
    AT["Access JWT in memory stays valid until exp"]:::toolkit
  end
  subgraph serverZone ["Server · WordPress"]
    S["Settings, Sessions tab, manage_options"]:::plugin
    P["Profile, owner or edit_users"]:::plugin
    W["wp_set_password"]:::secret
  end
  subgraph dbZone ["WordPress database"]
    DB["is_revoked = 1 on jwt rows"]:::db
  end
  R -->|HTTPS| DB
  S --> DB
  P --> DB
  W --> DB
  DB -.-> AT
  style clientZone fill:#e7f5ff,stroke:#1c7ed6,color:#1c2b33
  style serverZone fill:#fff9db,stroke:#f08c00,color:#1c2b33
  style dbZone fill:#f1f3f5,stroke:#868e96,color:#1c2b33
```

| Who | What they may do |
| --- | --- |
| `manage_options` | Open Settings → JuanMa JWT Auth Pro → Sessions and list sessions |
| The session owner | Revoke their own sessions on their profile or with REST |
| `edit_users` | Revoke another user's sessions |
| Password change | Revokes that user's jwt refresh rows unless `juanma_jwt_auth_pro_revoke_sessions_on_password_change` returns false |

`DELETE /jwt/v1/sessions/id` returns 404 `jwt_session_not_found` or 403 `jwt_session_forbidden`, and 204 when the row changes.

## 6. Lifecycle

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart LR
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  subgraph clientZone ["Client · browser / SPA"]
    A["1. Login"]:::client
    B["2. JWT in memory, cookie in the browser"]:::client
  end
  subgraph serverZone ["Server · WordPress"]
    C["3. Authenticate and refresh"]:::plugin
    S["JMJAP_SECRET in wp-config.php"]:::secret
  end
  subgraph dbZone ["WordPress database"]
    D["4. Rotate or revoke the hash"]:::db
  end
  A -->|HTTPS| C --> B
  C --> S
  C --> D
  style clientZone fill:#e7f5ff,stroke:#1c7ed6,color:#1c2b33
  style serverZone fill:#fff9db,stroke:#f08c00,color:#1c2b33
  style dbZone fill:#f1f3f5,stroke:#868e96,color:#1c2b33
```

The clip below plays the same lifecycle, including access-token expiry, refresh rotation, a rejected reuse (`401 invalid_refresh_token`), an admin revoke that leaves an already issued access JWT valid until `exp`, and logout. Source: [`docs-animation/`](../docs-animation/). The MP4 is [animation/lifecycle.mp4](animation/lifecycle.mp4).

![Token lifecycle](animation/lifecycle.gif)

## 7. Architecture

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart LR
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef toolkit fill:#b2f2bb,stroke:#2f9e44,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  subgraph clientZone ["Client · browser / SPA"]
    C["Browser / SPA\naccess JWT in memory\nHttpOnly refresh cookie"]:::client
  end
  subgraph serverZone ["Server · WordPress"]
    P["REST jwt/v1\nJuanMa_JWT_Auth_Pro"]:::plugin
    T["Prefixed toolkit\ninside the plugin"]:::toolkit
    S["JMJAP_SECRET\nwp-config.php"]:::secret
  end
  subgraph dbZone ["WordPress database"]
    D["{prefix}jwt_refresh_tokens"]:::db
  end
  C -->|HTTPS| P --> T --> D
  P --> S
  style clientZone fill:#e7f5ff,stroke:#1c7ed6,color:#1c2b33
  style serverZone fill:#fff9db,stroke:#f08c00,color:#1c2b33
  style dbZone fill:#f1f3f5,stroke:#868e96,color:#1c2b33
```

`JuanMa_JWT_Auth_Pro` calls prefixed `BearerToken`, `JwtStructure`, `Encoder`, `RefreshTokenManager`, `Cookie`, and `Cors`. The refresh secret is the same configured secret: `JMJAP_SECRET`, or else `jwt_auth_pro_settings.secret_key`.

## 8. What stays secret

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart LR
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  subgraph clientZone ["Client · browser / SPA"]
    A["Access JWT in memory"]:::client
    R["Refresh value only in the HttpOnly cookie"]:::client
  end
  subgraph serverZone ["Server · wp-config.php"]
    K["JMJAP_SECRET signs HS256"]:::secret
  end
  subgraph dbZone ["WordPress database"]
    H["Table stores the hash"]:::db
  end
  K -->|HTTPS response body| A
  R -->|hash written by the plugin| H
  style clientZone fill:#e7f5ff,stroke:#1c7ed6,color:#1c2b33
  style serverZone fill:#fff9db,stroke:#f08c00,color:#1c2b33
  style dbZone fill:#f1f3f5,stroke:#868e96,color:#1c2b33
```

Default access TTL is 3600 seconds (`JMJAP_ACCESS_TTL`, then `jwt_auth_pro_settings.access_token_expiry`). Default refresh TTL is 2592000 seconds. In production the cookie is HttpOnly, Secure, `SameSite=Strict`, path `/wp-json/`.
