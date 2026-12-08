<?php
/**
 * Bearer tokens that are not this plugin's JWT pass through.
 *
 * @package JM_JWTAuthPro
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_user_by' ) ) {
	/**
	 * @param string $field Field.
	 * @param mixed  $value Value.
	 * @return object
	 */
	function get_user_by( $field, $value ) {
		$user     = new stdClass();
		$user->ID = (int) $value;
		return $user;
	}
}

if ( ! function_exists( 'wp_set_current_user' ) ) {
	/**
	 * @param int $user_id User ID.
	 * @return int
	 */
	function wp_set_current_user( $user_id ) {
		$GLOBALS['jmjap_current_user_id'] = (int) $user_id;
		return (int) $user_id;
	}
}

/**
 * Foreign, invalid, and valid bearer handling.
 */
class BearerPassthroughTest extends TestCase {

	/**
	 * Plugin instance.
	 *
	 * @var JuanMa_JWT_Auth_Pro_Plugin
	 */
	private $plugin;

	/**
	 * Set up the plugin and a clean header.
	 */
	protected function setUp(): void {
		parent::setUp();
		if ( ! defined( 'JMJAP_PLUGIN_DIR' ) ) {
			define( 'JMJAP_PLUGIN_DIR', jmjap_tests_paths()['plugin_dir'] . '/' );
		}
		unset( $_SERVER['HTTP_AUTHORIZATION'] );
		$GLOBALS['jmjap_current_user_id'] = 0;
		$this->plugin                     = new JuanMa_JWT_Auth_Pro_Plugin();
		$this->plugin->init();
	}

	/**
	 * A token with another issuer is not ours.
	 */
	public function testForeignTokenPassesThrough(): void {
		$encoder = new JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\JWT\Encoder( 'other-secret-not-ours' );
		$token   = $encoder->encode(
			array(
				'iss' => 'someone-else',
				'sub' => '4',
				'exp' => time() + 60,
			)
		);

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
		$this->assertNull( $this->plugin->maybe_auth_bearer( null ) );
		$this->assertSame( 0, $GLOBALS['jmjap_current_user_id'] );
	}

	/**
	 * Garbage and a non-JWT bearer are not ours.
	 */
	public function testGarbageBearerPassesThrough(): void {
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer not-a-token';
		$this->assertNull( $this->plugin->maybe_auth_bearer( null ) );
	}

	/**
	 * Our issuer with a bad signature is a 401, not a passthrough.
	 */
	public function testOwnInvalidTokenIsUnauthorized(): void {
		$encoder = new JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\JWT\Encoder( 'wrong-secret' );
		$token   = $encoder->encode(
			array(
				'iss' => JuanMa_JWT_Auth_Pro::ISSUER,
				'sub' => '4',
				'exp' => time() + 60,
			)
		);

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
		$result                        = $this->plugin->maybe_auth_bearer( null );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 401, $result->get_error_data()['status'] );
	}

	/**
	 * A token this plugin signed sets the user and stops the filter chain.
	 */
	public function testOwnValidTokenAuthenticates(): void {
		$auth  = new JuanMa_JWT_Auth_Pro();
		$token = $auth->generate_access_token( 7 );

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
		$this->assertTrue( $this->plugin->maybe_auth_bearer( null ) );
		$this->assertSame( 7, $GLOBALS['jmjap_current_user_id'] );
	}
}
