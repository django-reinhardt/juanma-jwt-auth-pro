# JuanMa JWT Auth Pro

[![Unit Tests](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/unit-tests.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/unit-tests.yml) [![Plugin Check](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/plugin-check.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/plugin-check.yml) [![Integration Tests](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/integration-tests.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/integration-tests.yml) [![Behat Tests](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/behat-tests.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/behat-tests.yml) [![PHPCS](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/phpcs.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/phpcs.yml) [![PHPStan](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/phpstan.yml/badge.svg?branch=main)](https://github.com/juanma-wp/juanma-jwt-auth-pro/actions/workflows/phpstan.yml)

[![License: GPL v2+](https://img.shields.io/badge/License-GPL%20v2%2B-blue.svg)](https://www.gnu.org/licenses/old-licenses/gpl-2.0.en.html) [![WordPress 5.6–7.1](https://img.shields.io/badge/WordPress-5.6%E2%80%937.1-blue.svg)](https://wordpress.org) [![PHP >=7.4](https://img.shields.io/badge/PHP-%3E%3D7.4-blue.svg)](https://www.php.net/)

Modern JWT authentication with short-lived access tokens and HTTP-only refresh tokens (with rotation) for the WordPress REST API. Built for SPAs, mobile apps and headless WordPress.

> Available on WordPress.org: https://wordpress.org/plugins/juanma-jwt-auth-pro/

## Features

- Short-lived JWT access tokens (HS256, 1 h default) + refresh tokens in HTTP-only cookies
- Refresh token rotation and revocation, with sessions tracked in the database
- Configurable CORS allow-list for cross-origin frontends
- Settings page in **Settings → JuanMa JWT Auth Pro**, or via `wp-config.php` constants

## Quick start

1. Install from WordPress.org (or copy `plugin/juanma-jwt-auth-pro/` into `wp-content/plugins/`) and activate.
2. Set a secret (32+ characters) in `wp-config.php`:

   ```php
   define( 'JMJAP_SECRET', 'replace-with-a-long-random-secret' );
   ```

   or generate one in **Settings → JuanMa JWT Auth Pro**.
3. Log in and call the API:

   ```js
   const res = await fetch('/wp-json/jwt/v1/token', {
     method: 'POST',
     headers: { 'Content-Type': 'application/json' },
     credentials: 'include', // store the refresh-token cookie
     body: JSON.stringify({ username, password }),
   });
   const { access_token } = await res.json();

   await fetch('/wp-json/wp/v2/posts', {
     headers: { Authorization: `Bearer ${access_token}` },
   });
   ```

## Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| `POST` | `/wp-json/jwt/v1/token` | Log in: returns an access token and sets the refresh-token cookie |
| `POST` | `/wp-json/jwt/v1/refresh` | Exchange the refresh-token cookie for a new access token (rotates the refresh token) |
| `GET`  | `/wp-json/jwt/v1/verify` | Validate the bearer token and return the current user |
| `POST` | `/wp-json/jwt/v1/logout` | Revoke the refresh token and clear the cookie |

The full OpenAPI spec is served at `/wp-json/jwt/v1/openapi` ([`openapi.yml`](openapi.yml)).

## Configuration

```php
// wp-config.php (takes priority over the admin settings)
define( 'JMJAP_SECRET', 'replace-with-a-long-random-secret' );
define( 'JMJAP_ACCESS_TTL', 3600 );      // access token, seconds
define( 'JMJAP_REFRESH_TTL', 2592000 );  // refresh token, seconds (30 days)
```

Cookie attributes (SameSite/Secure/path) and CORS origins are covered in the docs below.

## Documentation

- [Development guide (wp-env, tests, linting)](DOCS/DEVELOPMENT.md)
- [Cookie configuration](DOCS/cookie-configuration.md) · [CORS and cookies](DOCS/cors-and-cookies.md)
- [Troubleshooting](DOCS/TROUBLESHOOTING.md)
- [JavaScript client example](DOCS/advanced-usage.md)
- [Dependency management (shared `wp-rest-auth-toolkit`)](DOCS/DEPENDENCY_MANAGEMENT.md)
- [RFC 9700 compliance](DOCS/RFC-9700-COMPLIANCE.md) · [RFC 7009 compliance](DOCS/RFC-7009-COMPLIANCE.md)
- [Changelog](CHANGELOG.md)

## Requirements

- WordPress 5.6+ (tested up to 7.1)
- PHP 7.4+
- HTTPS in production (required for cross-origin refresh-token cookies)

## Related

Need OAuth2 authorization flows, scopes or an API proxy? See the companion plugin [OAuth2 Auth Pro](https://github.com/juanma-wp/oauth2-auth-pro-wp-rest-api).

## Contributing

Issues and pull requests are welcome. See [DOCS/DEVELOPMENT.md](DOCS/DEVELOPMENT.md) to set up the environment and run the tests.

## License

GPL-2.0-or-later
