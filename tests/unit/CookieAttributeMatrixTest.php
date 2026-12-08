<?php
/**
 * Cookie attribute matrix.
 *
 * Covers environment (local/development vs production) × HTTP/HTTPS ×
 * same-site vs cross-site. Browsers reject SameSite=None without Secure,
 * including on localhost, so that pair must never be returned.
 *
 * @package JM_JWTAuthPro
 */

use PHPUnit\Framework\TestCase;

/**
 * Runtime Set-Cookie attributes for the refresh token.
 */
class CookieAttributeMatrixTest extends TestCase {

	/**
	 * Saved WP_ENVIRONMENT_TYPE, if the process had one.
	 *
	 * @var string|false
	 */
	private $original_environment;

	/**
	 * Saved $_SERVER.
	 *
	 * @var array<string, mixed>
	 */
	private $original_server = array();

	/**
	 * Set up a clean request.
	 */
	protected function setUp(): void {
		parent::setUp();
		if ( ! class_exists( 'JuanMa_JWT_Auth_Pro_Transport_Health' ) ) {
			require_once dirname( __DIR__ ) . '/bootstrap-paths.php';
			require_once jmjap_tests_plugin_file( 'includes/class-jwt-transport-health.php' );
		}
		$this->original_environment = getenv( 'WP_ENVIRONMENT_TYPE' );
		$this->original_server      = $_SERVER;
		putenv( 'WP_ENVIRONMENT_TYPE' );
		$this->reset_request( 'localhost' );
		delete_option( 'jwt_auth_cookie_config' );
		delete_option( 'permalink_structure' );
		JuanMa_JWT_Auth_Pro_Cookie_Config::clear_cache();
	}

	/**
	 * Restore process state.
	 */
	protected function tearDown(): void {
		$_SERVER = $this->original_server;
		if ( false === $this->original_environment || '' === $this->original_environment ) {
			putenv( 'WP_ENVIRONMENT_TYPE' );
		} else {
			putenv( 'WP_ENVIRONMENT_TYPE=' . $this->original_environment );
		}
		delete_option( 'jwt_auth_cookie_config' );
		delete_option( 'permalink_structure' );
		JuanMa_JWT_Auth_Pro_Cookie_Config::clear_cache();
		remove_all_filters( 'jwt_auth_cookie_config' );
		remove_all_filters( 'jwt_auth_cookie_samesite' );
		remove_all_filters( 'jwt_auth_cookie_secure' );
		remove_all_filters( 'jwt_auth_cookie_path' );
		remove_all_filters( 'jwt_auth_cookie_environment_defaults' );
		remove_all_filters( 'juanma_jwt_auth_pro_trust_forwarded_https' );
		remove_all_filters( 'juanma_jwt_auth_pro_trusted_proxies' );
		parent::tearDown();
	}

	/**
	 * WordPress defaults wp_get_environment_type() to production.
	 *
	 * Toolkit 1.3.0 ignores that implicit default, so localhost:8884 is
	 * development for both the toolkit and this plugin.
	 */
	public function testUnsetEnvironmentTypeDoesNotHideLocalhost(): void {
		$this->reset_request( 'localhost:8884', 'off' );

		$this->assertSame( 'production', wp_get_environment_type() );
		$this->assertSame(
			'development',
			\JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Http\CookieConfig::getEnvironment()
		);
		$this->assertSame( 'development', JuanMa_JWT_Auth_Pro_Cookie_Config::get_environment() );
		$this->assertTrue( JuanMa_JWT_Auth_Pro_Cookie_Config::is_development() );
	}

	/**
	 * An explicit production type stays production, even on localhost.
	 */
	public function testExplicitProductionWinsOnLocalhost(): void {
		putenv( 'WP_ENVIRONMENT_TYPE=production' );
		$this->reset_request( 'localhost', 'off' );
		$this->use_pretty_permalinks();

		$config = $this->config();

		$this->assertSame( 'production', $config['environment'] );
		$this->assertSame( 'Strict', $config['samesite'] );
		$this->assertTrue( $config['secure'] );
		$this->assertSame( '/wp-json/', $config['path'] );
		$this->assertNotSame( '', $config['developer_hint'] );
		$this->assertStringContainsString( 'Secure', $config['developer_hint'] );
	}

	/**
	 * `local` is the WordPress name for development.
	 */
	public function testLocalEnvironmentTypeIsDevelopment(): void {
		putenv( 'WP_ENVIRONMENT_TYPE=local' );
		$this->reset_request( 'example.com', 'off' );

		$config = $this->config();

		$this->assertSame( 'development', $config['environment'] );
		$this->assertSame( 'Lax', $config['samesite'] );
		$this->assertFalse( $config['secure'] );
	}

	/**
	 * @dataProvider attributeMatrix
	 * @param string               $label    Scenario name.
	 * @param array<string, mixed> $request  Request setup.
	 * @param array<string, mixed> $expected Cookie attributes.
	 */
	public function testAttributeMatrix( string $label, array $request, array $expected ): void {
		if ( isset( $request['environment'] ) && is_string( $request['environment'] ) ) {
			putenv( 'WP_ENVIRONMENT_TYPE=' . $request['environment'] );
		} else {
			putenv( 'WP_ENVIRONMENT_TYPE' );
		}
		$this->reset_request(
			(string) $request['host'],
			isset( $request['https'] ) ? (string) $request['https'] : ''
		);
		if ( isset( $request['origin'] ) ) {
			$_SERVER['HTTP_ORIGIN'] = $request['origin'];
		}
		if ( ! empty( $request['forwarded_proto'] ) ) {
			$_SERVER['HTTP_X_FORWARDED_PROTO'] = $request['forwarded_proto'];
		}
		if ( ! empty( $request['pretty'] ) ) {
			$this->use_pretty_permalinks();
		}

		$config = $this->config();

		$this->assertSame( $expected['environment'], $config['environment'], $label . ' environment' );
		$this->assertSame( $expected['samesite'], $config['samesite'], $label . ' SameSite' );
		$this->assertSame( $expected['secure'], $config['secure'], $label . ' Secure' );
		$this->assertSame( $expected['path'], $config['path'], $label . ' Path' );
		$this->assertTrue( $config['httponly'], $label . ' HttpOnly' );
		if ( 'None' === $config['samesite'] ) {
			$this->assertTrue( $config['secure'], $label . ' None requires Secure' );
		}
		if ( isset( $expected['hint'] ) ) {
			if ( true === $expected['hint'] ) {
				$this->assertNotSame( '', $config['developer_hint'], $label . ' hint' );
			} else {
				$this->assertSame( '', $config['developer_hint'], $label . ' hint' );
			}
		}
	}

	/**
	 * Scenarios: environment × scheme × same-site/cross-site.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: array<string, mixed>}>
	 */
	public function attributeMatrix(): array {
		return array(
			'same-site HTTP development, other localhost port' => array(
				'dev HTTP same-site port',
				array(
					'host'   => 'localhost:8884',
					'https'  => 'off',
					'origin' => 'http://localhost:5173',
				),
				array(
					'environment' => 'development',
					'samesite'    => 'Lax',
					'secure'      => false,
					'path'        => '/',
					'hint'        => false,
				),
			),
			'cross-site HTTP development' => array(
				'dev HTTP cross-site',
				array(
					'host'   => 'localhost:8884',
					'https'  => 'off',
					'origin' => 'http://spa.test',
				),
				array(
					'environment' => 'development',
					'samesite'    => 'Lax',
					'secure'      => false,
					'path'        => '/',
					'hint'        => true,
				),
			),
			'same-site HTTPS development' => array(
				'dev HTTPS same-site',
				array(
					'host'   => 'localhost',
					'https'  => 'on',
					'origin' => 'https://localhost:5173',
				),
				array(
					'environment' => 'development',
					'samesite'    => 'Lax',
					'secure'      => true,
					'path'        => '/',
					'hint'        => false,
				),
			),
			'cross-site HTTPS development' => array(
				'dev HTTPS cross-site',
				array(
					'host'   => 'wordpress.local',
					'https'  => 'on',
					'origin' => 'https://spa.vercel.app',
				),
				array(
					'environment' => 'development',
					'samesite'    => 'None',
					'secure'      => true,
					'path'        => '/',
					'hint'        => false,
				),
			),
			'same-site HTTP production' => array(
				'production HTTP same-site',
				array(
					'environment' => 'production',
					'host'        => 'example.com',
					'https'       => 'off',
					'origin'      => 'http://example.com',
					'pretty'      => true,
				),
				array(
					'environment' => 'production',
					'samesite'    => 'Strict',
					'secure'      => true,
					'path'        => '/wp-json/',
					'hint'        => true,
				),
			),
			'cross-site HTTP production' => array(
				'production HTTP cross-site',
				array(
					'environment' => 'production',
					'host'        => 'example.com',
					'https'       => 'off',
					'origin'      => 'http://spa.test',
					'pretty'      => true,
				),
				array(
					'environment' => 'production',
					'samesite'    => 'Strict',
					'secure'      => true,
					'path'        => '/wp-json/',
					'hint'        => true,
				),
			),
			'same-site HTTPS production' => array(
				'production HTTPS same-site',
				array(
					'environment' => 'production',
					'host'        => 'example.com',
					'https'       => 'on',
					'origin'      => 'https://example.com',
					'pretty'      => true,
				),
				array(
					'environment' => 'production',
					'samesite'    => 'Strict',
					'secure'      => true,
					'path'        => '/wp-json/',
					'hint'        => false,
				),
			),
			'sibling subdomain is same-site in production' => array(
				'production HTTPS sibling subdomain',
				array(
					'environment' => 'production',
					'host'        => 'api.example.com',
					'https'       => 'on',
					'origin'      => 'https://app.example.com',
					'pretty'      => true,
				),
				array(
					'environment' => 'production',
					'samesite'    => 'Strict',
					'secure'      => true,
					'path'        => '/wp-json/',
					'hint'        => false,
				),
			),
			'cross-site HTTPS production' => array(
				'production HTTPS cross-site',
				array(
					'environment' => 'production',
					'host'        => 'example.com',
					'https'       => 'on',
					'origin'      => 'https://spa.vercel.app',
					'pretty'      => true,
				),
				array(
					'environment' => 'production',
					'samesite'    => 'None',
					'secure'      => true,
					'path'        => '/wp-json/',
					'hint'        => false,
				),
			),
			'plain permalinks use the home path' => array(
				'production plain permalinks',
				array(
					'environment' => 'production',
					'host'        => 'example.com',
					'https'       => 'on',
				),
				array(
					'environment' => 'production',
					'samesite'    => 'Strict',
					'secure'      => true,
					'path'        => '/',
					'hint'        => false,
				),
			),
			'staging HTTP stays Secure' => array(
				'staging HTTP',
				array(
					'environment' => 'staging',
					'host'        => 'staging.example.com',
					'https'       => 'off',
				),
				array(
					'environment' => 'staging',
					'samesite'    => 'Lax',
					'secure'      => true,
					'path'        => '/',
					'hint'        => true,
				),
			),
			'untrusted forwarded https stays HTTP' => array(
				'proxy X-Forwarded-Proto without opt-in',
				array(
					'host'            => 'localhost',
					'https'           => 'off',
					'origin'          => 'https://localhost:5173',
					'forwarded_proto' => 'https',
				),
				array(
					'environment' => 'development',
					'samesite'    => 'Lax',
					'secure'      => false,
					'path'        => '/',
					'hint'        => true,
				),
			),
		);
	}

	/**
	 * .test domains are development when the environment type is not set.
	 */
	public function testTestDomainIsDevelopment(): void {
		$this->reset_request( 'wordpress.test', 'off' );
		$config = $this->config();
		$this->assertSame( 'development', $config['environment'] );
		$this->assertFalse( $config['secure'] );
		$this->assertSame( 'Lax', $config['samesite'] );
	}

	/**
	 * A host containing "staging" is staging when the type is not explicit.
	 */
	public function testStagingHost(): void {
		$this->reset_request( 'staging.example.com', 'on' );
		$config = $this->config();
		$this->assertSame( 'staging', $config['environment'] );
		$this->assertSame( 'Lax', $config['samesite'] );
		$this->assertTrue( $config['secure'] );
	}

	/**
	 * Filters cannot emit SameSite=None without Secure on HTTP.
	 */
	public function testNoneWithoutSecureIsDowngradedOnHttp(): void {
		$this->reset_request( 'localhost', 'off' );
		add_filter(
			'jwt_auth_cookie_samesite',
			static function () {
				return 'None';
			}
		);
		add_filter(
			'jwt_auth_cookie_secure',
			static function () {
				return false;
			}
		);

		$config = $this->config();

		$this->assertSame( 'Lax', $config['samesite'] );
		$this->assertFalse( $config['secure'] );
		$this->assertNotSame( '', $config['developer_hint'] );
	}

	/**
	 * On HTTPS, None is kept and Secure is forced on.
	 */
	public function testNoneForcesSecureOnHttps(): void {
		$this->reset_request( 'localhost', 'on' );
		add_filter(
			'jwt_auth_cookie_samesite',
			static function () {
				return 'None';
			}
		);
		add_filter(
			'jwt_auth_cookie_secure',
			static function () {
				return false;
			}
		);

		$config = $this->config();

		$this->assertSame( 'None', $config['samesite'] );
		$this->assertTrue( $config['secure'] );
	}

	/**
	 * A saved non-auto SameSite is kept. Secure still follows the environment
	 * when it was left on auto.
	 */
	public function testSavedSameSiteIsRespected(): void {
		update_option(
			'jwt_auth_cookie_config',
			array(
				'samesite'    => 'Strict',
				'secure'      => 'auto',
				'path'        => 'auto',
				'auto_detect' => true,
			)
		);
		$this->reset_request( 'localhost', 'off' );

		$config = $this->config();

		$this->assertSame( 'Strict', $config['samesite'] );
		$this->assertFalse( $config['secure'] );
		$this->assertSame( 'development', $config['environment'] );
	}

	/**
	 * Pretty-permalink production path is /wp-json/, not /wp-json/jwt/v1/.
	 */
	public function testProductionPathIsWpJson(): void {
		$defaults = JuanMa_JWT_Auth_Pro_Cookie_Config::get_environment_defaults( 'production' );
		$this->assertSame( '/wp-json/', $defaults['path'] );
		$this->assertSame( 'Strict', $defaults['samesite'] );
		$this->assertTrue( $defaults['secure'] );

		$development = JuanMa_JWT_Auth_Pro_Cookie_Config::get_environment_defaults( 'development' );
		$this->assertSame( 'Lax', $development['samesite'] );
		$this->assertFalse( $development['secure'] );
		$this->assertSame( '/', $development['path'] );
	}

	/**
	 * Locked Path=/wp-json/ does not match ?rest_route= requests.
	 */
	public function testPlainPermalinkPathHint(): void {
		putenv( 'WP_ENVIRONMENT_TYPE=production' );
		update_option(
			'jwt_auth_cookie_config',
			array(
				'path'        => '/wp-json/',
				'auto_detect' => true,
			)
		);
		$this->reset_request( 'example.com', 'on' );

		$config = $this->config();

		$this->assertSame( '/wp-json/', $config['path'] );
		$this->assertStringContainsString( 'rest_route', $config['developer_hint'] );
	}

	/**
	 * X-Forwarded-Proto: http must not downgrade an HTTPS request.
	 */
	public function testForwardedHttpDoesNotDowngrade(): void {
		$this->reset_request( 'localhost', 'on' );
		$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
		$this->assertTrue( JuanMa_JWT_Auth_Pro_Cookie_Config::is_https() );
	}

	/**
	 * Production HTTP is a Site Health failure. Development HTTP is a recommendation.
	 */
	public function testHttpsAssessment(): void {
		putenv( 'WP_ENVIRONMENT_TYPE=production' );
		$this->reset_request( 'example.com', 'off' );
		$production = JuanMa_JWT_Auth_Pro_Cookie_Config::https_assessment();
		$this->assertSame( 'critical', $production['status'] );

		$this->reset_request( 'example.com', 'on' );
		$secure = JuanMa_JWT_Auth_Pro_Cookie_Config::https_assessment();
		$this->assertSame( 'good', $secure['status'] );

		putenv( 'WP_ENVIRONMENT_TYPE' );
		$this->reset_request( 'localhost', 'off' );
		$local = JuanMa_JWT_Auth_Pro_Cookie_Config::https_assessment();
		$this->assertSame( 'recommended', $local['status'] );

		$test = JuanMa_JWT_Auth_Pro_Transport_Health::site_health_test();
		$this->assertSame( 'recommended', $test['status'] );
		$this->assertSame( 'jmjap_refresh_cookie_https', $test['test'] );

		$registered = JuanMa_JWT_Auth_Pro_Transport_Health::register_site_health_test( array() );
		$this->assertArrayHasKey( 'jmjap_refresh_cookie_https', $registered['direct'] );
	}

	/**
	 * The refresh 401 names the Secure-cookie failure on production HTTP.
	 */
	public function testMissingRefreshErrorMentionsHttps(): void {
		putenv( 'WP_ENVIRONMENT_TYPE=production' );
		$this->reset_request( 'example.com', 'off' );
		$this->use_pretty_permalinks();

		$error = JuanMa_JWT_Auth_Pro_Cookie_Config::missing_refresh_error();

		$this->assertStringStartsWith( 'Refresh token not found', $error['message'] );
		$this->assertStringContainsString( 'Secure', $error['hint'] );
		$this->assertStringContainsString( 'juanma_jwt_auth_pro_trust_forwarded_https', $error['hint'] );
		$this->assertStringContainsString( 'missing_refresh_token', $error['message'] );
	}

	/**
	 * Forwarded HTTPS is ignored until a site opts in or names the proxy.
	 */
	public function testForwardedHttpsRequiresOptInOrTrustedProxy(): void {
		$this->reset_request( 'example.com', 'off' );
		$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
		$_SERVER['REMOTE_ADDR']            = '10.0.0.8';
		$this->assertFalse( JuanMa_JWT_Auth_Pro_Cookie_Config::is_https() );

		add_filter(
			'juanma_jwt_auth_pro_trust_forwarded_https',
			static function () {
				return true;
			}
		);
		$this->assertTrue( JuanMa_JWT_Auth_Pro_Cookie_Config::is_https() );
		remove_all_filters( 'juanma_jwt_auth_pro_trust_forwarded_https' );
		$this->assertFalse( JuanMa_JWT_Auth_Pro_Cookie_Config::is_https() );

		$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http, https';
		$_SERVER['HTTP_X_FORWARDED_SSL']   = 'on';
		add_filter(
			'juanma_jwt_auth_pro_trusted_proxies',
			static function () {
				return array( '10.0.0.8' );
			}
		);
		$this->assertTrue( JuanMa_JWT_Auth_Pro_Cookie_Config::is_https() );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
		$this->assertFalse( JuanMa_JWT_Auth_Pro_Cookie_Config::is_https() );

		$_SERVER['HTTP_X_FORWARDED_SSL'] = 'off';
		$_SERVER['REMOTE_ADDR']          = '10.0.0.8';
		$this->assertFalse( JuanMa_JWT_Auth_Pro_Cookie_Config::is_https() );
	}

	/**
	 * An https home URL counts even when the request itself is HTTP.
	 */
	public function testHttpsHomeUrlCountsAsHttps(): void {
		$this->reset_request( 'example.com', 'off' );
		update_option( 'home', 'https://example.com' );
		$this->assertTrue( JuanMa_JWT_Auth_Pro_Cookie_Config::is_https() );
		delete_option( 'home' );
		$this->assertFalse( JuanMa_JWT_Auth_Pro_Cookie_Config::is_https() );
	}

	/**
	 * Read config after clearing the toolkit cache.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		JuanMa_JWT_Auth_Pro_Cookie_Config::clear_cache();
		return JuanMa_JWT_Auth_Pro_Cookie_Config::get_config();
	}

	/**
	 * Replace the request headers used for detection.
	 *
	 * @param string $host  HTTP_HOST value.
	 * @param string $https HTTPS value, or empty to unset it.
	 * @return void
	 */
	private function reset_request( string $host, string $https = '' ): void {
		$_SERVER['HTTP_HOST'] = $host;
		unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_SSL'], $_SERVER['SERVER_PORT'] );
		if ( '' === $https ) {
			unset( $_SERVER['HTTPS'] );
		} else {
			$_SERVER['HTTPS'] = $https;
		}
		JuanMa_JWT_Auth_Pro_Cookie_Config::clear_cache();
	}

	/**
	 * Enable pretty permalinks so production uses /wp-json/.
	 *
	 * @return void
	 */
	private function use_pretty_permalinks(): void {
		update_option( 'permalink_structure', '/%postname%/' );
	}
}
