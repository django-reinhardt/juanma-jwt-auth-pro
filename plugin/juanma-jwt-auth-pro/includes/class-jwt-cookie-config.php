<?php
/**
 * JWT Cookie Configuration Class
 *
 * Environment-aware cookie settings for the refresh token. The shared
 * wp-rest-auth-toolkit CookieConfig still supplies constants, filters, and
 * saved options. This class corrects toolkit behavior that browsers reject:
 *
 * - SameSite=None is never emitted without Secure. Chrome rejects that pair
 *   even on localhost (SameSiteNoneInsecure).
 * - Another port on the same host is same-site, so HTTP development uses Lax.
 * - SameSite=None is selected only for a cross-site request over HTTPS.
 * - wp_get_environment_type() defaults to production on WordPress 5.5+, which
 *   made the toolkit skip localhost / .test / WP_DEBUG detection. An explicit
 *   WP_ENVIRONMENT_TYPE still wins. The bare default does not.
 *
 * Toolkit follow-up: CookieConfig::validateConfig() should drop the localhost
 * exception, and detectEnvironment() should not return before the host
 * fallback when WP_ENVIRONMENT_TYPE is unset. Cookie::set() should refuse
 * SameSite=None without Secure. See DOCS/DEPENDENCY_MANAGEMENT.md.
 *
 * @package   JM_JWTAuthPro
 * @author    JuanMa Garrido
 * @copyright 2025 JuanMa Garrido
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\CookieConfig;

/**
 * JWT Cookie Configuration Class.
 */
class JuanMa_JWT_Auth_Pro_Cookie_Config {

	/**
	 * Option name for storing cookie configuration.
	 */
	private const OPTION_NAME = 'jwt_auth_cookie_config';

	/**
	 * Filter prefix for WordPress hooks.
	 */
	private const FILTER_PREFIX = 'jwt_auth_cookie';

	/**
	 * Constant prefix for wp-config.php constants.
	 */
	private const CONSTANT_PREFIX = 'JWT_AUTH_COOKIE';

	/**
	 * Multi-label public suffixes treated as their own site boundary.
	 *
	 * Not a full public-suffix list. Sibling hosts under these suffixes are
	 * cross-site (foo.vercel.app vs bar.vercel.app). Ordinary labels use the
	 * last two (app.example.com and api.example.com are the same site).
	 *
	 * @var string[]
	 */
	private const MULTI_LABEL_SUFFIXES = array(
		'co.uk',
		'org.uk',
		'ac.uk',
		'gov.uk',
		'com.au',
		'net.au',
		'org.au',
		'co.nz',
		'co.jp',
		'com.br',
		'com.mx',
		'github.io',
		'vercel.app',
		'netlify.app',
		'herokuapp.com',
		'pages.dev',
		'workers.dev',
		'azurewebsites.net',
		'wpengine.com',
		'kinsta.cloud',
	);

	/**
	 * Register hooks that keep browser-invalid cookie attributes from shipping.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		self::ensure_filters();
	}

	/**
	 * Get same-site defaults for an environment name.
	 *
	 * These are the static defaults (no Origin header). Runtime selection in
	 * get_config() also looks at HTTPS, cross-site requests, and permalinks.
	 *
	 * @param string $environment Environment name (development, staging, production).
	 * @return array<string, mixed>
	 */
	public static function get_environment_defaults( string $environment = '' ): array {
		if ( '' === $environment ) {
			$environment = self::get_environment();
		}

		$defaults         = CookieConfig::getDefaults();
		$defaults['name'] = JuanMa_JWT_Auth_Pro::REFRESH_COOKIE_NAME;

		switch ( $environment ) {
			case 'development':
				$defaults['samesite'] = 'Lax';
				$defaults['secure']   = false;
				$defaults['path']     = '/';
				$defaults['domain']   = '';
				break;
			case 'staging':
				$defaults['samesite'] = 'Lax';
				$defaults['secure']   = true;
				$defaults['path']     = '/';
				$defaults['domain']   = '';
				break;
			case 'production':
				$defaults['samesite'] = 'Strict';
				$defaults['secure']   = true;
				$defaults['path']     = '/wp-json/';
				$defaults['domain']   = '';
				break;
			case 'base':
			default:
				$defaults['samesite'] = 'Lax';
				$defaults['secure']   = true;
				$defaults['path']     = '/';
				$defaults['domain']   = '';
				break;
		}

		$defaults['httponly'] = true;

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'jwt_auth_cookie_environment_defaults', $defaults, $environment );
			if ( is_array( $filtered ) ) {
				$defaults = $filtered;
			}
		}

		return $defaults;
	}

	/**
	 * Get cookie configuration for the current request.
	 *
	 * Priority, after this class normalizes browser rules:
	 * 1. Constants (JWT_AUTH_COOKIE_*)
	 * 2. Filters (jwt_auth_cookie_config / jwt_auth_cookie_{key})
	 * 3. Saved options (admin panel)
	 * 4. Environment defaults, corrected for WordPress's production default
	 *
	 * SameSite=None without Secure is rewritten even when a constant or filter
	 * asked for it. On HTTPS the Secure flag is turned on. On HTTP SameSite
	 * becomes Lax, which browsers will store.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_config(): array {
		self::ensure_filters();

		$config = CookieConfig::getConfig(
			self::OPTION_NAME,
			self::FILTER_PREFIX,
			self::CONSTANT_PREFIX
		);

		if ( 'auth_session' === ( $config['name'] ?? '' ) ) {
			$config['name'] = JuanMa_JWT_Auth_Pro::REFRESH_COOKIE_NAME;
		}

		return self::finalize_config( $config );
	}

	/**
	 * Adjust auto-detected attributes before per-field filters run.
	 *
	 * Hooked to jwt_auth_cookie_config at priority 1.
	 *
	 * @param mixed $config Configuration from the toolkit.
	 * @return array<string, mixed>
	 */
	public static function filter_config( $config ): array {
		if ( ! is_array( $config ) ) {
			$config = array();
		}

		$environment           = self::get_environment();
		$config['environment'] = $environment;
		$auto_detect           = ! empty( $config['auto_detect'] );
		$config['auto_detect'] = $auto_detect;

		if ( ! $auto_detect ) {
			return $config;
		}

		$attributes = array(
			'samesite' => self::auto_samesite( $environment ),
			'secure'   => self::auto_secure( $environment ),
			'path'     => self::auto_path( $environment ),
		);

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'jwt_auth_cookie_environment_defaults', $attributes, $environment );
			if ( is_array( $filtered ) ) {
				$attributes = $filtered;
			}
		}

		$reserved = array(
			'environment'         => true,
			'auto_detect'         => true,
			'developer_hint'      => true,
			'https'               => true,
			'cross_site'          => true,
			'samesite_downgraded' => true,
		);

		foreach ( $attributes as $key => $value ) {
			if ( ! is_string( $key ) || isset( $reserved[ $key ] ) ) {
				continue;
			}
			if ( self::is_field_locked( $key ) ) {
				continue;
			}
			$config[ $key ] = $value;
		}

		return $config;
	}

	/**
	 * Last-line guard for the toolkit cookie writer.
	 *
	 * Cookie::set() applies wp_rest_auth_cookie_samesite after the plugin has
	 * already paired SameSite with Secure. On plain HTTP, None is coerced to
	 * Lax so the Set-Cookie header stays storeable.
	 *
	 * @param mixed $samesite Proposed SameSite value.
	 * @return string
	 */
	public static function guard_toolkit_samesite( $samesite ): string {
		$samesite = is_string( $samesite ) ? $samesite : 'Lax';
		if ( 'None' === $samesite && ! self::is_https() ) {
			return 'Lax';
		}
		return $samesite;
	}

	/**
	 * Force a browser-legal SameSite and Secure pair.
	 *
	 * @param string $samesite Proposed SameSite value.
	 * @param bool   $secure   Proposed Secure flag.
	 * @return array{samesite: string, secure: bool, downgraded: bool}
	 */
	public static function normalize_samesite_secure( string $samesite, bool $secure ): array {
		$downgraded = false;
		if ( ! in_array( $samesite, array( 'None', 'Lax', 'Strict' ), true ) ) {
			$samesite = 'Lax';
		}
		if ( 'None' === $samesite && ! $secure ) {
			if ( self::is_https() ) {
				$secure = true;
			} else {
				$samesite   = 'Lax';
				$downgraded = true;
			}
		}
		return array(
			'samesite'   => $samesite,
			'secure'     => $secure,
			'downgraded' => $downgraded,
		);
	}

	/**
	 * Update cookie configuration.
	 *
	 * @param array<string, mixed> $config New configuration.
	 * @return bool True on success, false on failure.
	 */
	public static function update_config( array $config ): bool {
		return CookieConfig::updateConfig( $config, self::OPTION_NAME );
	}

	/**
	 * Get default configuration values for the admin panel.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		$defaults         = CookieConfig::getDefaults();
		$defaults['name'] = JuanMa_JWT_Auth_Pro::REFRESH_COOKIE_NAME;
		return $defaults;
	}

	/**
	 * Get the current environment type.
	 *
	 * Explicit WP_ENVIRONMENT_TYPE (constant or environment variable) wins.
	 * `local` is reported as `development`. When that value is unset, WordPress
	 * still returns `production` from wp_get_environment_type(); that default
	 * is ignored so localhost, .local, .test, .localhost, and WP_DEBUG can
	 * select development.
	 *
	 * @return string development, staging, or production.
	 */
	public static function get_environment(): string {
		$explicit = self::explicit_environment_type();
		if ( 'local' === $explicit || 'development' === $explicit ) {
			return 'development';
		}
		if ( 'staging' === $explicit || 'production' === $explicit ) {
			return $explicit;
		}
		return self::detect_from_host();
	}

	/**
	 * Check if current environment is development.
	 *
	 * @return bool
	 */
	public static function is_development(): bool {
		return 'development' === self::get_environment();
	}

	/**
	 * Check if current environment is production.
	 *
	 * @return bool
	 */
	public static function is_production(): bool {
		return 'production' === self::get_environment();
	}

	/**
	 * Clear configuration cache.
	 *
	 * @return void
	 */
	public static function clear_cache(): void {
		CookieConfig::clearCache();
	}

	/**
	 * Whether the current request should be treated as HTTPS.
	 *
	 * WordPress is_ssl() is false behind many TLS-terminating proxies.
	 * X-Forwarded-Proto and an https home URL upgrade the result. A forwarded
	 * http value never downgrades a request WordPress already considers HTTPS.
	 *
	 * @return bool
	 */
	public static function is_https(): bool {
		if ( function_exists( 'is_ssl' ) && is_ssl() ) {
			return true;
		}
		if ( self::forwarded_proto_is_https() ) {
			return true;
		}
		if ( self::configured_site_is_https() ) {
			return true;
		}
		$https = strtolower( self::server_value( 'HTTPS' ) );
		if ( '' !== $https && 'off' !== $https ) {
			return true;
		}
		// Match is_ssl(): a port of 443 counts only when HTTPS is unset.
		return '' === $https && '443' === self::server_value( 'SERVER_PORT' );
	}

	/**
	 * Whether the Origin header is a different schemeful site than this site.
	 *
	 * Ports are ignored. http://localhost:5173 and http://localhost:8884 are
	 * the same site. https://app.example.com and https://api.example.com are
	 * the same site. A missing Origin is treated as same-site.
	 *
	 * @return bool
	 */
	public static function is_cross_site_request(): bool {
		$origin = self::request_origin();
		if ( '' === $origin ) {
			return false;
		}
		$origin_parts = self::parse_origin( $origin );
		if ( null === $origin_parts ) {
			return true;
		}
		$site = self::site_parts();
		if ( $origin_parts['scheme'] !== $site['scheme'] ) {
			return true;
		}
		return self::registrable_domain( $origin_parts['host'] ) !== self::registrable_domain( $site['host'] );
	}

	/**
	 * Whether $origin is this site, including scheme, host, and port.
	 *
	 * @param string $origin Origin header value.
	 * @return bool
	 */
	public static function is_same_origin( string $origin ): bool {
		$origin_parts = self::parse_origin( $origin );
		if ( null === $origin_parts ) {
			return false;
		}
		$site = self::site_parts();
		return $origin_parts['scheme'] === $site['scheme']
			&& $origin_parts['host'] === $site['host']
			&& $origin_parts['port'] === $site['port'];
	}

	/**
	 * Origin request header, or an empty string.
	 *
	 * @return string
	 */
	public static function request_origin(): string {
		return self::server_value( 'HTTP_ORIGIN' );
	}

	/**
	 * Developer-facing explanation when the refresh cookie cannot work.
	 *
	 * @return string Empty when the current request looks storeable.
	 */
	public static function developer_hint(): string {
		$config = self::get_config();
		return isset( $config['developer_hint'] ) ? (string) $config['developer_hint'] : '';
	}

	/**
	 * Error message and hint for a refresh call with no cookie.
	 *
	 * @return array{message: string, hint: string}
	 */
	public static function missing_refresh_error(): array {
		$hint    = self::developer_hint();
		$message = 'Refresh token not found';
		if ( '' !== $hint ) {
			$message .= ' ' . $hint;
		}
		return array(
			'message' => $message,
			'hint'    => $hint,
		);
	}

	/**
	 * Site Health / admin assessment for plain HTTP.
	 *
	 * @return array{status: string, label: string, message: string}
	 */
	public static function https_assessment(): array {
		$environment = self::get_environment();
		if ( self::is_https() ) {
			return array(
				'status'  => 'good',
				'label'   => __( 'JWT refresh cookies can be stored', 'juanma-jwt-auth-pro' ),
				'message' => __( 'This site is served over HTTPS, so a Secure refresh cookie can be stored by the browser.', 'juanma-jwt-auth-pro' ),
			);
		}

		if ( 'production' === $environment || 'staging' === $environment ) {
			return array(
				'status'  => 'critical',
				'label'   => __( 'JWT refresh cookies are dropped on plain HTTP', 'juanma-jwt-auth-pro' ),
				'message' => __( 'Staging and production mark the refresh cookie Secure. Browsers drop that cookie on plain HTTP, so login can succeed and POST /jwt/v1/refresh then returns missing_refresh_token. Serve WordPress over HTTPS. If a reverse proxy terminates TLS, send X-Forwarded-Proto: https or set $_SERVER[\'HTTPS\'] to on.', 'juanma-jwt-auth-pro' ),
			);
		}

		return array(
			'status'  => 'recommended',
			'label'   => __( 'JWT refresh cookies on HTTP are same-site only', 'juanma-jwt-auth-pro' ),
			'message' => __( 'Development over HTTP uses SameSite=Lax without Secure. That works for a SPA on another port of this host, because that is same-site. A cross-site SPA cannot store the refresh cookie until this site is HTTPS: browsers reject SameSite=None without Secure, including on localhost.', 'juanma-jwt-auth-pro' ),
		);
	}

	/**
	 * Attach the browser-legal pair and a hint to a toolkit config array.
	 *
	 * @param array<string, mixed> $config Cookie configuration.
	 * @return array<string, mixed>
	 */
	private static function finalize_config( array $config ): array {
		$samesite   = isset( $config['samesite'] ) && is_string( $config['samesite'] ) ? $config['samesite'] : 'Lax';
		$secure     = self::bool_value( $config['secure'] ?? false );
		$downgraded = false;

		// None is illegal without HTTPS. The toolkit may already have forced
		// Secure=true because it still treats the WordPress default environment
		// as production; that cookie is dropped on plain HTTP. Development
		// falls back to Lax without Secure so same-site HTTP keeps working.
		if ( 'None' === $samesite && ! self::is_https() ) {
			$samesite    = 'Lax';
			$downgraded  = true;
			$environment = isset( $config['environment'] ) ? (string) $config['environment'] : self::get_environment();
			if ( 'development' === $environment && ! self::is_field_locked( 'secure' ) ) {
				$secure = false;
			}
		} else {
			$normalized = self::normalize_samesite_secure( $samesite, $secure );
			$samesite   = $normalized['samesite'];
			$secure     = $normalized['secure'];
			$downgraded = $normalized['downgraded'];
		}

		$config['samesite']            = $samesite;
		$config['secure']              = $secure;
		$config['samesite_downgraded'] = $downgraded;
		$config['https']               = self::is_https();
		$config['cross_site']          = self::is_cross_site_request();
		$config['developer_hint']      = self::build_developer_hint( $config );

		return $config;
	}

	/**
	 * Explain why a browser would drop or withhold the refresh cookie.
	 *
	 * @param array<string, mixed> $config Final cookie configuration.
	 * @return string
	 */
	private static function build_developer_hint( array $config ): string {
		$hints    = array();
		$https    = ! empty( $config['https'] );
		$cross    = ! empty( $config['cross_site'] );
		$secure   = ! empty( $config['secure'] );
		$samesite = isset( $config['samesite'] ) ? (string) $config['samesite'] : '';
		$path     = isset( $config['path'] ) ? (string) $config['path'] : '/';

		if ( ! $https && $secure ) {
			$hints[] = 'The refresh cookie is marked Secure, so browsers drop it on plain HTTP and /jwt/v1/refresh returns missing_refresh_token. Serve this site over HTTPS. Behind a TLS-terminating proxy, send X-Forwarded-Proto: https or set $_SERVER[\'HTTPS\'] to on.';
		} elseif ( ! $https && $cross ) {
			$hints[] = 'This request is cross-site and the site is HTTP. Browsers reject SameSite=None without Secure, so a cross-site refresh cookie cannot be stored. Use HTTPS, or serve the SPA from the same site. Another port on the same host is same-site and works with SameSite=Lax.';
		} elseif ( ! $https && ! empty( $config['samesite_downgraded'] ) ) {
			$hints[] = 'SameSite=None was changed to Lax because the connection is not HTTPS. Browsers reject SameSite=None without Secure, including on localhost.';
		}

		if ( $https && $cross && 'None' !== $samesite ) {
			$hints[] = 'This request is cross-site, but SameSite is ' . $samesite . ', so the browser will not send the refresh cookie. Cross-site SPAs need SameSite=None and Secure. Hosts that share a registrable domain, including sibling subdomains, are same-site and can keep Lax or Strict.';
		}

		if ( self::path_misses_plain_permalink_request( $path ) ) {
			$hints[] = 'Plain permalinks send REST requests to a path such as /?rest_route=/jwt/v1/refresh. The refresh cookie Path is ' . $path . ', so the browser does not include it. Enable pretty permalinks, or set JWT_AUTH_COOKIE_PATH to / (or the subdirectory home path).';
		}

		return implode( ' ', $hints );
	}

	/**
	 * SameSite value for auto-detect mode.
	 *
	 * @param string $environment development, staging, or production.
	 * @return string
	 */
	private static function auto_samesite( string $environment ): string {
		if ( self::is_cross_site_request() && self::is_https() ) {
			return 'None';
		}
		if ( 'production' === $environment ) {
			return 'Strict';
		}
		return 'Lax';
	}

	/**
	 * Secure flag for auto-detect mode.
	 *
	 * Development follows the real scheme so HTTP localhost works. Staging and
	 * production stay Secure so a public HTTP site fails visibly instead of
	 * looking configured.
	 *
	 * @param string $environment development, staging, or production.
	 * @return bool
	 */
	private static function auto_secure( string $environment ): bool {
		if ( 'development' === $environment ) {
			return self::is_https();
		}
		return true;
	}

	/**
	 * Cookie path for auto-detect mode.
	 *
	 * Production uses the REST prefix (/wp-json/, or a subdirectory equivalent)
	 * when pretty permalinks are on. Plain permalinks (?rest_route=) are served
	 * from the home path, which does not start with /wp-json/, so the path is
	 * the home path. Other environments use /.
	 *
	 * @param string $environment development, staging, or production.
	 * @return string
	 */
	private static function auto_path( string $environment ): string {
		if ( 'production' !== $environment ) {
			return '/';
		}
		if ( self::uses_plain_permalinks() ) {
			return self::home_cookie_path();
		}
		return self::pretty_rest_cookie_path();
	}

	/**
	 * Whether the cookie path will not be sent on a plain-permalink REST URL.
	 *
	 * @param string $cookie_path Cookie Path attribute.
	 * @return bool
	 */
	private static function path_misses_plain_permalink_request( string $cookie_path ): bool {
		if ( ! self::uses_plain_permalinks() ) {
			return false;
		}
		$home        = self::home_cookie_path();
		$cookie_path = self::trailing_slash( '' === $cookie_path ? '/' : $cookie_path );
		return 0 !== strpos( $home, $cookie_path );
	}

	/**
	 * Whether pretty permalinks are disabled.
	 *
	 * @return bool
	 */
	private static function uses_plain_permalinks(): bool {
		if ( ! function_exists( 'get_option' ) ) {
			return false;
		}
		$structure = get_option( 'permalink_structure' );
		return ! is_string( $structure ) || '' === $structure;
	}

	/**
	 * Home path with a trailing slash, used as the plain-permalink cookie path.
	 *
	 * @return string
	 */
	private static function home_cookie_path(): string {
		$url = '';
		if ( function_exists( 'home_url' ) ) {
			$url = (string) home_url( '/' );
		} elseif ( function_exists( 'get_option' ) ) {
			$url = (string) get_option( 'home' );
		}
		$path = '';
		if ( '' !== $url ) {
			$parsed = self::parse_url_part( $url, PHP_URL_PATH );
			$path   = is_string( $parsed ) ? $parsed : '';
		}
		if ( '' === $path ) {
			return '/';
		}
		return self::trailing_slash( $path );
	}

	/**
	 * REST cookie path when pretty permalinks are enabled.
	 *
	 * @return string
	 */
	private static function pretty_rest_cookie_path(): string {
		$prefix = 'wp-json';
		if ( function_exists( 'rest_get_url_prefix' ) ) {
			$candidate = (string) rest_get_url_prefix();
			if ( '' !== $candidate ) {
				$prefix = $candidate;
			}
		}
		$base = self::home_cookie_path();
		if ( '/' === $base ) {
			return '/' . trim( $prefix, '/' ) . '/';
		}
		return $base . trim( $prefix, '/' ) . '/';
	}

	/**
	 * Explicit WP_ENVIRONMENT_TYPE, or an empty string when it was not set.
	 *
	 * The WordPress default of production is not explicit.
	 *
	 * @return string
	 */
	private static function explicit_environment_type(): string {
		$value = '';
		if ( function_exists( 'getenv' ) ) {
			$env = getenv( 'WP_ENVIRONMENT_TYPE' );
			if ( is_string( $env ) && '' !== $env ) {
				$value = $env;
			}
		}
		if ( defined( 'WP_ENVIRONMENT_TYPE' ) && is_string( WP_ENVIRONMENT_TYPE ) && '' !== WP_ENVIRONMENT_TYPE ) {
			$value = WP_ENVIRONMENT_TYPE;
		}
		$value   = strtolower( trim( $value ) );
		$allowed = array( 'local', 'development', 'staging', 'production' );
		if ( ! in_array( $value, $allowed, true ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Host and WP_DEBUG detection used when WP_ENVIRONMENT_TYPE is unset.
	 *
	 * @return string
	 */
	private static function detect_from_host(): string {
		$host = self::request_host();
		if (
			in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true )
			|| self::host_ends_with( $host, '.local' )
			|| self::host_ends_with( $host, '.test' )
			|| self::host_ends_with( $host, '.localhost' )
			|| ( defined( 'WP_DEBUG' ) && WP_DEBUG )
		) {
			return 'development';
		}
		if (
			'' !== $host
			&& (
				false !== strpos( $host, 'staging' )
				|| false !== strpos( $host, 'dev' )
				|| false !== strpos( $host, 'test' )
			)
		) {
			return 'staging';
		}
		return 'production';
	}

	/**
	 * Hostname from HTTP_HOST, without a port.
	 *
	 * @return string
	 */
	private static function request_host(): string {
		$parts = self::request_host_parts();
		return $parts['host'];
	}

	/**
	 * Host and port from HTTP_HOST.
	 *
	 * @return array{host: string, port: int|null}
	 */
	private static function request_host_parts(): array {
		$raw = strtolower( self::server_value( 'HTTP_HOST' ) );
		if ( '' === $raw ) {
			return array(
				'host' => '',
				'port' => null,
			);
		}
		if ( '[' === substr( $raw, 0, 1 ) && preg_match( '/^\[([^\]]+)\](?::(\d+))?$/', $raw, $matches ) ) {
			return array(
				'host' => $matches[1],
				'port' => isset( $matches[2] ) ? (int) $matches[2] : null,
			);
		}
		if ( preg_match( '/^(.+):(\d+)$/', $raw, $matches ) && false === strpos( $matches[1], ':' ) ) {
			return array(
				'host' => $matches[1],
				'port' => (int) $matches[2],
			);
		}
		return array(
			'host' => $raw,
			'port' => null,
		);
	}

	/**
	 * Scheme, host, and normalized port for this site.
	 *
	 * @return array{scheme: string, host: string, port: int}
	 */
	private static function site_parts(): array {
		$host          = '';
		$explicit_port = null;
		$url           = '';
		if ( function_exists( 'home_url' ) ) {
			$url = (string) home_url();
		} elseif ( function_exists( 'get_site_url' ) ) {
			$url = (string) get_site_url();
		}
		if ( '' !== $url ) {
			$parts = self::parse_url_components( $url );
			if ( is_array( $parts ) && ! empty( $parts['host'] ) && is_string( $parts['host'] ) ) {
				$host = strtolower( $parts['host'] );
				if ( isset( $parts['port'] ) ) {
					$explicit_port = (int) $parts['port'];
				}
			}
		}
		if ( '' === $host ) {
			$request       = self::request_host_parts();
			$host          = $request['host'];
			$explicit_port = $request['port'];
		}
		$scheme = self::is_https() ? 'https' : 'http';
		return array(
			'scheme' => $scheme,
			'host'   => $host,
			'port'   => self::normalize_port( $scheme, $explicit_port ),
		);
	}

	/**
	 * Parse an absolute URL into scheme, host, and normalized port.
	 *
	 * @param string $url URL or origin.
	 * @return array{scheme: string, host: string, port: int}|null
	 */
	private static function parse_origin( string $url ): ?array {
		$url = trim( $url );
		if ( '' === $url ) {
			return null;
		}
		$parts = self::parse_url_components( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! is_string( $parts['host'] ) ) {
			return null;
		}
		$scheme = strtolower( (string) ( $parts['scheme'] ?? 'http' ) );
		$host   = strtolower( $parts['host'] );
		$port   = isset( $parts['port'] ) ? (int) $parts['port'] : null;
		return array(
			'scheme' => $scheme,
			'host'   => $host,
			'port'   => self::normalize_port( $scheme, $port ),
		);
	}

	/**
	 * Parse a URL with wp_parse_url when WordPress is loaded.
	 *
	 * @param string $url URL.
	 * @return mixed
	 */
	private static function parse_url_components( string $url ) {
		if ( function_exists( 'wp_parse_url' ) ) {
			return wp_parse_url( $url );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return parse_url( $url );
	}

	/**
	 * One component from a URL.
	 *
	 * @param string $url       URL.
	 * @param int    $component PHP_URL_* constant.
	 * @return mixed
	 */
	private static function parse_url_part( string $url, int $component ) {
		if ( function_exists( 'wp_parse_url' ) ) {
			return wp_parse_url( $url, $component );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return parse_url( $url, $component );
	}

	/**
	 * Default 80/443 when the URL omits a port.
	 *
	 * @param string   $scheme URL scheme.
	 * @param int|null $port   Explicit port, or null.
	 * @return int
	 */
	private static function normalize_port( string $scheme, ?int $port ): int {
		if ( null === $port || 0 === $port ) {
			return 'https' === $scheme ? 443 : 80;
		}
		return $port;
	}

	/**
	 * Registrable site for a host. IPs and single labels are returned as-is.
	 *
	 * @param string $host Hostname.
	 * @return string
	 */
	private static function registrable_domain( string $host ): string {
		$host = strtolower( rtrim( $host, '.' ) );
		if ( '' === $host ) {
			return '';
		}
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) || false === strpos( $host, '.' ) ) {
			return $host;
		}
		$labels = explode( '.', $host );
		$count  = count( $labels );
		if ( $count < 2 ) {
			return $host;
		}
		$suffix = $labels[ $count - 2 ] . '.' . $labels[ $count - 1 ];
		if ( in_array( $suffix, self::MULTI_LABEL_SUFFIXES, true ) && $count >= 3 ) {
			return $labels[ $count - 3 ] . '.' . $suffix;
		}
		return $suffix;
	}

	/**
	 * Case-sensitive suffix test that requires a leading dot in $suffix.
	 *
	 * @param string $host   Hostname.
	 * @param string $suffix Suffix including the dot, such as .test.
	 * @return bool
	 */
	private static function host_ends_with( string $host, string $suffix ): bool {
		if ( '' === $host || strlen( $host ) < strlen( $suffix ) ) {
			return false;
		}
		return substr( $host, -strlen( $suffix ) ) === $suffix;
	}

	/**
	 * Whether a constant or a non-auto saved option owns this field.
	 *
	 * @param string $key Configuration key.
	 * @return bool
	 */
	private static function is_field_locked( string $key ): bool {
		$constant = self::CONSTANT_PREFIX . '_' . strtoupper( $key );
		if ( defined( $constant ) ) {
			return true;
		}
		if ( ! function_exists( 'get_option' ) ) {
			return false;
		}
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) || ! array_key_exists( $key, $saved ) ) {
			return false;
		}
		$value = $saved[ $key ];
		if ( is_string( $value ) && 'auto' === strtolower( trim( $value ) ) ) {
			return false;
		}
		return true;
	}

	/**
	 * First X-Forwarded-Proto or X-Forwarded-Ssl token is https.
	 *
	 * @return bool
	 */
	private static function forwarded_proto_is_https(): bool {
		$proto = self::server_value( 'HTTP_X_FORWARDED_PROTO' );
		if ( '' !== $proto ) {
			$first = strtolower( trim( explode( ',', $proto )[0] ) );
			if ( 'https' === $first ) {
				return true;
			}
		}
		$ssl = strtolower( self::server_value( 'HTTP_X_FORWARDED_SSL' ) );
		return 'on' === $ssl;
	}

	/**
	 * Whether the configured home or site URL uses https.
	 *
	 * @return bool
	 */
	private static function configured_site_is_https(): bool {
		$url = '';
		if ( function_exists( 'home_url' ) ) {
			$url = (string) home_url();
		} elseif ( function_exists( 'get_option' ) ) {
			$url = (string) get_option( 'home' );
			if ( '' === $url ) {
				$url = (string) get_option( 'siteurl' );
			}
		}
		if ( '' === $url ) {
			return false;
		}
		$scheme = self::parse_url_part( $url, PHP_URL_SCHEME );
		return is_string( $scheme ) && 'https' === strtolower( $scheme );
	}

	/**
	 * Sanitized $_SERVER value.
	 *
	 * @param string $key Server key.
	 * @return string
	 */
	private static function server_value( string $key ): string {
		if ( ! isset( $_SERVER[ $key ] ) ) {
			return '';
		}
		return trim( (string) sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
	}

	/**
	 * Cast cookie flags that may arrive as strings from saved options.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	private static function bool_value( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_numeric( $value ) ) {
			return (bool) $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( '1', 'true', 'yes', 'on' ), true );
		}
		return false;
	}

	/**
	 * Add a trailing slash without doubling it.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function trailing_slash( string $path ): string {
		if ( function_exists( 'trailingslashit' ) ) {
			return trailingslashit( $path );
		}
		return rtrim( $path, '/\\' ) . '/';
	}

	/**
	 * Register normalization filters once.
	 *
	 * @return void
	 */
	private static function ensure_filters(): void {
		$callback = array( __CLASS__, 'filter_config' );
		if ( ! self::hook_has( 'jwt_auth_cookie_config', $callback ) ) {
			add_filter( 'jwt_auth_cookie_config', $callback, 1 );
		}
		$guard = array( __CLASS__, 'guard_toolkit_samesite' );
		if ( ! self::hook_has( 'wp_rest_auth_cookie_samesite', $guard ) ) {
			add_filter( 'wp_rest_auth_cookie_samesite', $guard, 9999 );
		}
	}

	/**
	 * Whether a hook already includes this callback.
	 *
	 * @param string $tag      Hook name.
	 * @param mixed  $callback Callback.
	 * @return bool
	 */
	private static function hook_has( string $tag, $callback ): bool {
		if ( function_exists( 'has_filter' ) ) {
			return false !== has_filter( $tag, $callback );
		}
		if ( empty( $GLOBALS['jmjap_test_filters'][ $tag ] ) || ! is_array( $GLOBALS['jmjap_test_filters'][ $tag ] ) ) {
			return false;
		}
		foreach ( $GLOBALS['jmjap_test_filters'][ $tag ] as $callbacks ) {
			if ( ! is_array( $callbacks ) ) {
				continue;
			}
			foreach ( $callbacks as $registered ) {
				if ( $registered === $callback ) {
					return true;
				}
			}
		}
		return false;
	}
}
