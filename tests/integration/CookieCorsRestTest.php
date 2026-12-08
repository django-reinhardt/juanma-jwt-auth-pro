<?php
/**
 * Integration coverage for refresh-cookie attributes.
 *
 * Runs against the WordPress test suite (wp-env). The unit matrix covers the
 * same decisions without WordPress; this file checks a real
 * wp_get_environment_type() default.
 *
 * @package JM_JWTAuthPro
 */

/**
 * Cookie behavior inside WordPress.
 */
class CookieCorsRestTest extends WP_UnitTestCase {

	/**
	 * Previous WP_ENVIRONMENT_TYPE.
	 *
	 * @var string|false
	 */
	private $original_environment;

	/**
	 * Previous $_SERVER snapshot.
	 *
	 * @var array<string, mixed>
	 */
	private $original_server = array();

	/**
	 * Home URL forced for a single test, or an empty string.
	 *
	 * @var string
	 */
	private $forced_home = '';

	/**
	 * Set up hooks and a clean environment variable.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->original_environment = getenv( 'WP_ENVIRONMENT_TYPE' );
		$this->original_server      = $_SERVER;
		putenv( 'WP_ENVIRONMENT_TYPE' );
		JuanMa_JWT_Auth_Pro_Cookie_Config::clear_cache();
	}

	/**
	 * Restore environment and options touched by the tests.
	 */
	public function tearDown(): void {
		$_SERVER = $this->original_server;
		if ( false === $this->original_environment || '' === $this->original_environment ) {
			putenv( 'WP_ENVIRONMENT_TYPE' );
		} else {
			putenv( 'WP_ENVIRONMENT_TYPE=' . $this->original_environment );
		}
		delete_option( 'jwt_auth_cookie_config' );
		remove_filter( 'home_url', array( $this, 'filter_home_url' ), 10 );
		$this->forced_home = '';
		JuanMa_JWT_Auth_Pro_Cookie_Config::clear_cache();
		parent::tearDown();
	}

	/**
	 * Pin the site URL so cookie detection does not follow the test install.
	 *
	 * @param string $url  Unused filtered URL.
	 * @param string $path Path appended by home_url().
	 * @return string
	 */
	public function filter_home_url( $url, $path = '' ) {
		unset( $url );
		$path = is_string( $path ) ? $path : '';
		return $this->forced_home . $path;
	}

	/**
	 * Skip when wp-config.php already forced an environment type.
	 *
	 * @return void
	 */
	private function require_mutable_environment(): void {
		if ( defined( 'WP_ENVIRONMENT_TYPE' ) && WP_ENVIRONMENT_TYPE ) {
			$this->markTestSkipped( 'WP_ENVIRONMENT_TYPE is defined in wp-config.php.' );
		}
	}

	/**
	 * Unset WP_ENVIRONMENT_TYPE still treats localhost HTTP as development Lax.
	 */
	public function testLocalHttpCookieWhenEnvironmentTypeDefaultsToProduction(): void {
		$this->require_mutable_environment();
		$this->assertSame( 'production', wp_get_environment_type() );

		$this->forced_home = 'http://localhost:8884';
		add_filter( 'home_url', array( $this, 'filter_home_url' ), 10, 2 );
		$_SERVER['HTTP_HOST']   = 'localhost:8884';
		$_SERVER['HTTPS']       = 'off';
		$_SERVER['HTTP_ORIGIN'] = 'http://localhost:5173';
		unset( $_SERVER['HTTP_X_FORWARDED_PROTO'] );
		update_option( 'permalink_structure', '' );
		JuanMa_JWT_Auth_Pro_Cookie_Config::clear_cache();

		$config = JuanMa_JWT_Auth_Pro_Cookie_Config::get_config();

		$this->assertSame( 'development', $config['environment'] );
		$this->assertSame( 'Lax', $config['samesite'] );
		$this->assertFalse( $config['secure'] );
		$this->assertSame( '/', $config['path'] );
		if ( 'None' === $config['samesite'] ) {
			$this->assertTrue( $config['secure'] );
		}
	}

	/**
	 * Explicit production over HTTP keeps Secure and explains the 401.
	 */
	public function testProductionHttpRefreshError(): void {
		$this->require_mutable_environment();
		putenv( 'WP_ENVIRONMENT_TYPE=production' );
		$this->forced_home = 'http://example.com';
		add_filter( 'home_url', array( $this, 'filter_home_url' ), 10, 2 );
		$_SERVER['HTTP_HOST'] = 'example.com';
		$_SERVER['HTTPS']     = 'off';
		unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_X_FORWARDED_PROTO'] );
		update_option( 'permalink_structure', '/%postname%/' );
		JuanMa_JWT_Auth_Pro_Cookie_Config::clear_cache();

		$config = JuanMa_JWT_Auth_Pro_Cookie_Config::get_config();
		$this->assertSame( 'production', $config['environment'] );
		$this->assertTrue( $config['secure'] );
		$this->assertSame( 'Strict', $config['samesite'] );
		$this->assertSame( '/wp-json/', $config['path'] );

		$error = JuanMa_JWT_Auth_Pro_Cookie_Config::missing_refresh_error();
		$this->assertStringContainsString( 'missing_refresh_token', $error['message'] );
		$this->assertStringContainsString( 'HTTPS', $error['hint'] );

		$health = JuanMa_JWT_Auth_Pro_Transport_Health::site_health_test();
		$this->assertSame( 'critical', $health['status'] );
	}
}
