# Troubleshooting

Refresh tokens are HTTP-only cookies named `wp_jwt_refresh_token`. The access token is returned in JSON and sent as `Authorization: Bearer`.

## Refresh returns 401

Login succeeds, then `POST /wp-json/jwt/v1/refresh` returns 401 or `missing_refresh_token`.

1. **The WordPress site is HTTP and the browser is not on localhost.** Cross-origin cookies need `SameSite=None`, and browsers only store that cookie when it is also `Secure` (HTTPS). Put WordPress on HTTPS. The frontend may stay on HTTP.
2. **SameSite does not match the request.** Cross-origin frontends need `SameSite=None` with `Secure`. Same-site frontends can use `Lax` or `Strict`. Inspect the `Set-Cookie` header on the login response.
3. **The browser is blocking third-party cookies.** Use the same site (or a subdomain you can treat as first-party), or proxy `/wp-json` through the frontend dev server. See [DEVELOPMENT.md](DEVELOPMENT.md).
4. **The request does not include credentials.** `fetch` needs `credentials: 'include'`. Axios needs `withCredentials: true`.
5. **The origin is not allowed.** In **Settings → JuanMa JWT Auth Pro**, add the exact frontend origin, including scheme and port (`http://localhost:5173`).
6. **The cookie was stored for a different host or path.** In DevTools → Application → Cookies, confirm `wp_jwt_refresh_token` exists for the WordPress host, then compare the `Cookie` request header. Clear site cookies and log in again.

The refresh cookie is not readable from JavaScript. That is the HTTP-only flag. It still shows under Application → Cookies and is sent by the browser.

## CORS errors

The browser reports that the request was blocked by CORS policy.

1. Add the exact origin (scheme, host, and port) under **Settings → JuanMa JWT Auth Pro**.
2. Do not use `*` when the request uses credentials.
3. Confirm the response includes `Access-Control-Allow-Origin` set to that origin and `Access-Control-Allow-Credentials: true`.

Details and client examples: [cors-and-cookies.md](cors-and-cookies.md).

## Local HTTP

On localhost, `*.local`, and `*.test`, or when `WP_DEBUG` is true, the plugin treats the site as development and can set `Secure` to false so HTTP works. That does not apply to a public HTTP host. Production defaults are `Secure` and `SameSite=Strict`.

Override cookie attributes with the `JWT_AUTH_COOKIE_*` constants or the `jwt_auth_cookie_*` filters. See [cookie-configuration.md](cookie-configuration.md).
