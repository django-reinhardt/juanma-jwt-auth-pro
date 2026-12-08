# JWT authentication diagrams

Diagrams of JuanMa JWT Auth Pro as it behaves on current `main`. Names match the source: classes, routes, options, filters, the refresh cookie, headers, and JWT claims.

Mermaid blocks render on GitHub. The SVG under each of the three overview sections is an export of an editable Excalidraw file in [`diagrams/excalidraw/`](diagrams/excalidraw/). Open that `.excalidraw` file at [excalidraw.com](https://excalidraw.com) (menu → Open) or in the Excalidraw editor extension, edit it, then export SVG again if you want the picture in this file to match.

## Login: `POST /jwt/v1/token`

`JuanMa_JWT_Auth_Pro::issue_token()` handles `POST /wp-json/jwt/v1/token`. An `OPTIONS` request is answered by `JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cors` and does not issue a token.

```mermaid
sequenceDiagram
    participant Client
    participant Route as POST /jwt/v1/token
    participant Auth as JuanMa_JWT_Auth_Pro
    participant WP as wp_authenticate
    participant RT as RefreshTokenManager
    participant DB as {prefix}jwt_refresh_tokens

    Client->>Route: username, password
    Route->>Auth: issue_token()
    alt username or password empty
        Auth-->>Client: 400 missing_credentials
    else wp_authenticate returns WP_Error
        Auth-->>Client: 403 invalid_credentials
    else user is valid
        Auth->>Auth: generate_access_token()
        Note over Auth: HS256 JWT<br/>iss wp-rest-auth-jwt<br/>sub, iat, exp, jti, roles
        Auth->>RT: store(user id, 64-char hex refresh token, expiry)
        RT->>DB: token_hash, user_id, expires_at,<br/>created_at, is_revoked 0, token_type jwt,<br/>ip_address, user_agent
        Auth->>Client: Set-Cookie wp_jwt_refresh_token
        Auth-->>Client: 200 success, data.access_token,<br/>token_type Bearer, expires_in, user
    end
```

The access token is built by `wp_auth_jwt_encode()`, which uses the prefixed `Encoder`. The header is `typ: JWT`, `alg: HS256`. The payload always has `iss` (`JuanMa_JWT_Auth_Pro::ISSUER`, `wp-rest-auth-jwt`), `sub` (user id as a string), `iat`, `exp`, and `jti` (16-character hex). Login also adds `roles`.

`expires_in` is the access TTL. `JMJAP_ACCESS_TTL` wins, then `jwt_auth_pro_settings.access_token_expiry`, then 3600 seconds. The refresh cookie lifetime uses `JMJAP_REFRESH_TTL`, then `jwt_auth_pro_settings.refresh_token_expiry`, then 2592000 seconds (30 days).

The signing secret is `JMJAP_SECRET` when that constant is a non-placeholder string. Otherwise it is `jwt_auth_pro_settings.secret_key`. A placeholder secret is treated as unset.

The refresh value stored in `{wpdb prefix}jwt_refresh_tokens` is a hash from `Token\Hasher`, not the raw token. `IpResolver` and `UserAgent` fill `ip_address` and `user_agent`. The cookie name is `wp_jwt_refresh_token`. It is HttpOnly. In production the toolkit cookie defaults are `Secure`, `SameSite=Strict`, and path `/wp-json/`. Development and staging use different Secure, SameSite, and path defaults. `juanma_jwt_auth_pro_cookie_samesite` can replace SameSite. Saved option `jwt_auth_cookie_config` and constants `JWT_AUTH_COOKIE_*` are applied by `JuanMa_JWT_Auth_Pro_Cookie_Config`.

![Login and refresh](diagrams/auth-refresh.svg)

## Request validation and Bearer passthrough

Both this plugin and OAuth2 Auth Pro hook `rest_authentication_errors` at priority 20. `JuanMa_JWT_Auth_Pro_Plugin::maybe_auth_bearer()` does not reject a Bearer token it does not own.

```mermaid
sequenceDiagram
    participant Client
    participant REST as rest_authentication_errors
    participant Plugin as JuanMa_JWT_Auth_Pro_Plugin
    participant Peek as JwtStructure::peek
    participant Auth as authenticate_bearer

    Client->>REST: Authorization Bearer, or no Authorization
    REST->>Plugin: maybe_auth_bearer(result) priority 20
    alt result is already non-empty
        Plugin-->>REST: return result unchanged
    else header is not Bearer
        Plugin-->>REST: return result unchanged
    else peek is not a JWT object, alg is not HS256,<br/>typ is present and not JWT, or iss is not wp-rest-auth-jwt
        Plugin-->>REST: return result unchanged
        Note over REST: OAuth2 Auth Pro or WordPress decides
    else token is structurally this plugin's
        Plugin->>Auth: authenticate_bearer()
        alt secret missing
            Auth-->>Client: 500 jwt_secret_missing
        else signature, expiry, or shape fails decode
            Auth-->>Client: 401 invalid_token
        else sub is missing
            Auth-->>Client: 401 invalid_token_subject
        else user does not exist
            Auth-->>Client: 401 invalid_token_user
        else signature and claims are valid
            Auth->>Auth: wp_set_current_user
            Auth-->>REST: true
        end
    end
```

Ownership is only the unverified header and payload: `alg` is `HS256`, `typ` is `JWT` or absent, and `iss` is `wp-rest-auth-jwt`. `JwtStructure::peek()` does not check the signature or `exp`. A foreign JWT, an OAuth2 Auth Pro access token, or any other Bearer value is left unchanged. A protected WordPress route then returns its own 401 when nobody has authenticated.

`GET /jwt/v1/verify` reads the `Authorization` header on the REST request, calls `authenticate_bearer()` for a Bearer token, and otherwise requires `wp_get_current_user()`. There is no separate `token_expired` code. Expired and bad signatures both become `invalid_token`.

![Bearer passthrough](diagrams/bearer-passthrough.svg)

## Refresh, rotation, and reuse

`POST /jwt/v1/refresh` reads the cookie with `JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\Cookie::get('wp_jwt_refresh_token')`. It does not take the refresh token from the JSON body.

```mermaid
sequenceDiagram
    participant Client
    participant Auth as JuanMa_JWT_Auth_Pro
    participant RT as RefreshTokenManager
    participant DB as {prefix}jwt_refresh_tokens

    Client->>Auth: POST /jwt/v1/refresh<br/>Cookie wp_jwt_refresh_token
    alt cookie missing
        Auth-->>Client: 401 missing_refresh_token
    else validate() finds no active row
        Auth-->>Client: 401 invalid_refresh_token
    else user id has no user
        Auth-->>Client: 401 invalid_user
    else row is active
        Auth->>Auth: new HS256 access token
        alt filter juanma_jwt_auth_pro_rotate_refresh_token is true
            Auth->>RT: rotate(old, new 64-char hex, user, expiry)
            RT->>DB: old row is_revoked = 1
            RT->>DB: insert new hash, issued_at = now
            Auth->>Client: Set-Cookie wp_jwt_refresh_token = new value
        else filter returns false
            Note over Auth: same refresh cookie stays valid
        end
        Auth-->>Client: 200 data.access_token, expires_in
    end
```

`validate()` loads a row only when `token_hash` matches, `expires_at` is still in the future, `is_revoked` is 0, and `token_type` is `jwt`. A rotated or revoked cookie fails that query. The response is `invalid_refresh_token` with status 401. The plugin does not revoke the user's other sessions when an old refresh token is presented again.

Rotation is on unless `juanma_jwt_auth_pro_rotate_refresh_token` returns false. `RefreshTokenManager::rotate()` revokes the presented token, then `store()`s the new one. The new row's metadata includes `issued_at`.

## Logout

`POST /jwt/v1/logout` always returns 200 with message `Logout successful`. If `wp_jwt_refresh_token` is present, `revoke()` sets `is_revoked` to 1 on that hash. The cookie is then cleared by setting it to an empty value that expires in the past (`wp_auth_jwt_delete_cookie()`). A missing cookie is still a successful logout. Logout does not invalidate an access token that was already issued.

```mermaid
sequenceDiagram
    participant Client
    participant Auth as JuanMa_JWT_Auth_Pro
    participant DB as {prefix}jwt_refresh_tokens

    Client->>Auth: POST /jwt/v1/logout<br/>Cookie wp_jwt_refresh_token optional
    alt cookie present
        Auth->>DB: is_revoked = 1 for that hash
    else cookie absent
        Note over Auth: nothing to revoke
    end
    Auth->>Client: clear wp_jwt_refresh_token
    Auth-->>Client: 200 Logout successful
```

## Session revocation

Revocation changes refresh-token rows (`is_revoked = 1`, or `revokeAllUserTokens()` for every `jwt` row of that user). `POST /jwt/v1/refresh` then returns 401 `invalid_refresh_token` for those cookies. An access JWT that was already issued stays valid until its `exp`. The Sessions screen says that. The table has no last-used column, so the admin list shows "Not recorded".

```mermaid
flowchart TD
    subgraph screen ["Settings → JuanMa JWT Auth Pro → Sessions"]
        Tab["tab=sessions on page juanma-jwt-auth-pro"]
        Cap["manage_options required for the tab<br/>settings page itself requires activate_plugins"]
        List["listActive page of rows:<br/>user, created_at, expires_at, ip_address, user_agent"]
        One["Revoke one id"]
        All["Revoke all for a user id"]
        Bulk["Bulk action revoke"]
    end
    subgraph profile ["Profile and user-edit"]
        Own["show_user_profile: the user revokes their own rows"]
        Admin["edit_user_profile: edit_users can revoke that user"]
    end
    subgraph rest ["REST jwt/v1/sessions"]
        Get["GET /sessions<br/>own rows, or all rows when manage_options"]
        GetUser["GET /sessions?user=<id><br/>self, edit_users, or manage_options"]
        DelOne["DELETE /sessions/&lt;id&gt;<br/>owner or edit_users, else 403 jwt_session_forbidden"]
        DelAll["DELETE /sessions<br/>current user, or ?user= when allowed"]
    end
    subgraph password ["Password change"]
        Hook["action wp_set_password"]
        Filter["filter juanma_jwt_auth_pro_revoke_sessions_on_password_change<br/>default true"]
        RevokeAll["revokeAllUserTokens(user id)"]
    end
    Tab --> Cap --> List
    List --> One
    List --> All
    List --> Bulk
    Own --> RevokeAll
    Admin --> RevokeAll
    Get --> List
    DelOne --> One
    DelAll --> RevokeAll
    Hook --> Filter --> RevokeAll
    One --> DB["is_revoked = 1 on that active jwt row"]
    RevokeAll --> DB2["is_revoked = 1 on every jwt row for the user"]
```

`DELETE /jwt/v1/sessions/<id>` returns 404 `jwt_session_not_found` when `findById()` misses the row or the row is already revoked, and 204 when `revokeActiveById()` updates it. Listing or revoking another user without the capability returns 403 `jwt_session_forbidden`. The route callback is only registered for a logged-in user (`is_user_logged_in`).

## Session lifecycle

```mermaid
stateDiagram-v2
    [*] --> Anonymous
    Anonymous --> Authenticated: POST /jwt/v1/token 200<br/>access JWT plus wp_jwt_refresh_token
    Anonymous --> Anonymous: 400 missing_credentials<br/>or 403 invalid_credentials
    Authenticated --> Authenticated: Bearer accepted<br/>wp_set_current_user, filter returns true
    Authenticated --> Anonymous: POST /jwt/v1/logout<br/>refresh row revoked, cookie cleared
    Authenticated --> Refreshing: client calls POST /jwt/v1/refresh
    Refreshing --> Authenticated: active row, new access token<br/>rotation replaces the cookie
    Refreshing --> Anonymous: 401 missing_refresh_token,<br/>invalid_refresh_token, or invalid_user
    Authenticated --> Anonymous: refresh row revoked<br/>admin, profile, REST, or password change
    note right of Authenticated
        Issued access JWTs stay valid until exp
        even after the refresh row is revoked
    end note
```

## Component architecture

```mermaid
flowchart LR
    subgraph client ["Client"]
        App["SPA or app<br/>Authorization: Bearer access token<br/>Cookie: wp_jwt_refresh_token"]
    end
    subgraph plugin ["Plugin"]
        Main["JuanMa_JWT_Auth_Pro_Plugin"]
        Auth["JuanMa_JWT_Auth_Pro"]
        Sessions["JuanMa_JWT_Sessions<br/>JuanMa_JWT_Session_Policy<br/>JuanMa_JWT_Sessions_List_Table"]
        Settings["JM_JWTAuthPro\\JuanMa_JWT_Auth_Pro_Admin_Settings"]
        Cookies["JuanMa_JWT_Auth_Pro_Cookie_Config"]
    end
    subgraph toolkit ["Strauss prefix JuanmaJwtAuthPro\\Vendor\\"]
        Bearer["Http\\BearerToken"]
        Peek["JWT\\JwtStructure"]
        Encoder["JWT\\Encoder"]
        Manager["Token\\RefreshTokenManager<br/>Token\\Hasher Token\\Generator"]
        Http["Http\\Cookie Http\\Cors Http\\CookieConfig"]
        Meta["Security\\IpResolver Security\\UserAgent"]
    end
    subgraph storage ["Storage"]
        Table["{prefix}jwt_refresh_tokens"]
        Secret["JMJAP_SECRET or<br/>jwt_auth_pro_settings.secret_key"]
    end
    App --> Main
    Main --> Auth
    Main --> Sessions
    Main --> Settings
    Auth --> Bearer
    Auth --> Peek
    Auth --> Encoder
    Auth --> Manager
    Auth --> Http
    Cookies --> Http
    Manager --> Meta
    Manager --> Table
    Encoder --> Secret
    Manager --> Secret
```

`JuanMa_JWT_Auth_Pro_Plugin` loads `vendor-prefixed/autoload.php` and constructs `JuanMa_JWT_Auth_Pro` with `RefreshTokenManager` for `{prefix}jwt_refresh_tokens`, the configured secret, and token type `jwt`. Routes live under the REST namespace `jwt/v1`: `/token`, `/refresh`, `/logout`, `/verify`, `/openapi`, `/sessions`, and `/sessions/<id>`.

![Architecture](diagrams/architecture.svg)

## Security model

```mermaid
flowchart TB
    subgraph access ["Access token"]
        JWT["HS256 JWT in the response body<br/>client holds it, often in memory"]
        Short["exp from JMJAP_ACCESS_TTL<br/>or jwt_auth_pro_settings.access_token_expiry<br/>default 3600 seconds"]
        Sig["Signature checked only after<br/>the token is recognised as this plugin's"]
    end
    subgraph refresh ["Refresh token"]
        Raw["64-character hex in cookie wp_jwt_refresh_token"]
        Flags["HttpOnly<br/>production: Secure, SameSite=Strict, path /wp-json/"]
        Hash["Database stores Hasher output, not the raw token"]
        Long["expires_at from JMJAP_REFRESH_TTL<br/>or refresh_token_expiry, default 30 days"]
        Once["Rotation sets is_revoked on the used row<br/>reuse is 401 invalid_refresh_token"]
    end
    JWT --> Short
    JWT --> Sig
    Raw --> Flags
    Raw --> Hash
    Raw --> Long
    Raw --> Once
```

What this plugin does not do: it does not keep an access-token denylist, and it does not revoke every refresh session when a rotated cookie is sent again. Password changes revoke that user's `jwt` refresh rows only when `juanma_jwt_auth_pro_revoke_sessions_on_password_change` is left at its default, `true`.
