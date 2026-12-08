# JWT authentication diagrams

These diagrams match the current plugin. Each picture shows one happy path. Error codes are in the table under that picture, not inside the drawing.

Colors are the same in every Mermaid and D2 diagram: client blue, plugin yellow, toolkit green, database grey, secrets and errors red.

D2 sources live in [`diagrams/d2/`](diagrams/d2/). Regenerate the SVG, the animated lifecycle SVG, and the GIF with `scripts/build-diagrams.sh` (needs the [D2](https://d2lang.com) binary, `rsvg-convert`, and `ffmpeg`).

## 1. Login

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart TD
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  A["1. Client sends username and password"]:::client
  B["2. POST /jwt/v1/token"]:::plugin
  C["3. wp_authenticate"]:::plugin
  D["4. HS256 JWT, iss wp-rest-auth-jwt"]:::plugin
  E["5. Set cookie wp_jwt_refresh_token"]:::client
  F["6. Store the hash in jwt_refresh_tokens"]:::db
  A --> B --> C --> D --> E --> F
```

| Result | Code | Status |
| --- | --- | --- |
| Username or password missing | `missing_credentials` | 400 |
| `wp_authenticate` fails | `invalid_credentials` | 403 |

The access token header is `typ: JWT`, `alg: HS256`. The payload is `iss` (`wp-rest-auth-jwt`), `sub` (user id as a string), `iat`, `exp`, `jti`, and `roles` on login. The refresh cookie value is a 64-character hex string. The table stores a hash, plus `user_id`, `expires_at`, `ip_address`, `user_agent`, and `token_type` `jwt`.

![Login and refresh](diagrams/login-refresh.svg)

## 2. Bearer passthrough

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart TD
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef toolkit fill:#b2f2bb,stroke:#2f9e44,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  A["1. rest_authentication_errors, priority 20"]:::plugin
  B["2. BearerToken extract"]:::client
  C["3. Peek: HS256, typ JWT or absent, iss wp-rest-auth-jwt"]:::toolkit
  D["4. authenticate_bearer"]:::plugin
  E["5. wp_set_current_user and return true"]:::plugin
  F["Otherwise return the result unchanged"]:::secret
  A --> B --> C --> D --> E
  C --> F
```

| Result | Code | Status |
| --- | --- | --- |
| Secret missing for a token this plugin owns | `jwt_secret_missing` | 500 |
| Bad signature, bad shape, or expired | `invalid_token` | 401 |
| `sub` missing | `invalid_token_subject` | 401 |
| User does not exist | `invalid_token_user` | 401 |

A Bearer token that fails the peek is not this plugin's. OAuth2 Auth Pro, or WordPress, handles it. A protected route with no accepted token is WordPress's own 401.

![Bearer passthrough](diagrams/bearer-passthrough.svg)

## 3. Refresh

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart TD
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef toolkit fill:#b2f2bb,stroke:#2f9e44,color:#1c2b33
  A["1. POST /jwt/v1/refresh with cookie wp_jwt_refresh_token"]:::client
  B["2. RefreshTokenManager validate"]:::toolkit
  C["3. New HS256 access token"]:::plugin
  D["4. If rotation is on, revoke the old row and set a new cookie"]:::plugin
  A --> B --> C --> D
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
  A["1. POST /jwt/v1/logout"]:::client
  B["2. If the cookie is present, set is_revoked"]:::db
  C["3. Clear wp_jwt_refresh_token"]:::plugin
  D["4. 200 Logout successful"]:::client
  A --> B --> C --> D
```

A missing cookie is still a 200. Logout does not invalidate an access token that was already issued.

## 5. Session revocation

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart TD
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef toolkit fill:#b2f2bb,stroke:#2f9e44,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  S["Settings tab sessions"]:::plugin
  P["Profile, owner or edit_users"]:::plugin
  R["DELETE /jwt/v1/sessions"]:::client
  W["wp_set_password"]:::secret
  DB["is_revoked = 1 on jwt rows"]:::db
  AT["Access JWT stays valid until exp"]:::toolkit
  S --> DB
  P --> DB
  R --> DB
  W --> DB
  DB --> AT
```

| Who | What they may do |
| --- | --- |
| `manage_options` | Open Settings → JuanMa JWT Auth Pro → Sessions and list sessions |
| The session owner | Revoke their own sessions on their profile or with REST |
| `edit_users` | Revoke another user's sessions |
| Password change | Revokes that user's jwt refresh rows unless `juanma_jwt_auth_pro_revoke_sessions_on_password_change` returns false |

`DELETE /jwt/v1/sessions/id` returns 404 `jwt_session_not_found` or 403 `jwt_session_forbidden`, and 204 when the row changes.

![Session revocation](diagrams/session-revocation.svg)

## 6. Lifecycle

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart LR
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  A["1. Login"]:::client
  B["2. Authenticated"]:::plugin
  C["3. Refresh"]:::plugin
  D["4. Revoked or logged out"]:::secret
  A --> B --> C --> B
  B --> D
  C --> D
```

The animated SVG plays those steps in a browser. GitHub shows a static frame, so the GIF below is the playback.

![Lifecycle animation](diagrams/lifecycle.gif)

[Animated SVG](diagrams/lifecycle.svg)

A longer version, with the access token staying valid after an admin revoke, is in [animation/lifecycle.gif](animation/lifecycle.gif). Source: [`docs-animation/`](../docs-animation/).

## 7. Architecture

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart TD
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef plugin fill:#ffec99,stroke:#f08c00,color:#1c2b33
  classDef toolkit fill:#b2f2bb,stroke:#2f9e44,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  C["Client"]:::client
  P["JuanMa_JWT_Auth_Pro_Plugin"]:::plugin
  T["JuanmaJwtAuthPro Vendor toolkit"]:::toolkit
  D["{prefix}jwt_refresh_tokens"]:::db
  S["JMJAP_SECRET"]:::secret
  C --> P --> T
  T --> D
  T --> S
```

`JuanMa_JWT_Auth_Pro` calls prefixed `BearerToken`, `JwtStructure`, `Encoder`, `RefreshTokenManager`, `Cookie`, and `Cors`. The refresh secret is the same configured secret: `JMJAP_SECRET`, or else `jwt_auth_pro_settings.secret_key`.

![Architecture](diagrams/architecture.svg)

## 8. What stays secret

```mermaid
%%{init: {'theme':'base','themeVariables': {'lineColor':'#495057','fontFamily':'arial'}}}%%
flowchart LR
  classDef client fill:#a5d8ff,stroke:#1c7ed6,color:#1c2b33
  classDef toolkit fill:#b2f2bb,stroke:#2f9e44,color:#1c2b33
  classDef db fill:#e9ecef,stroke:#868e96,color:#1c2b33
  classDef secret fill:#ffc9c9,stroke:#e03131,color:#1c2b33
  A["Access JWT in the response body"]:::client
  R["Refresh value only in the HttpOnly cookie"]:::client
  H["Database stores the hash"]:::db
  K["JMJAP_SECRET signs HS256"]:::secret
  A --> K
  R --> H
```

Default access TTL is 3600 seconds (`JMJAP_ACCESS_TTL`, then `jwt_auth_pro_settings.access_token_expiry`). Default refresh TTL is 2592000 seconds. In production the cookie is HttpOnly, Secure, `SameSite=Strict`, path `/wp-json/`.
