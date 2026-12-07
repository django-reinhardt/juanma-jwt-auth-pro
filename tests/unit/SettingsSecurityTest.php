<?php
/**
 * Settings security regressions: TTL source, secret sanitizer, placeholder, generator.
 *
 * @package JM_JWTAuthPro
 */

use PHPUnit\Framework\TestCase;

/**
 * Unit tests for admin TTL, secret storage, and secret generation.
 */
class SettingsSecurityTest extends TestCase {

	/**
	 * Saved secret used by sanitizer tests.
	 *
	 * @var string
	 */
	private $stored_secret = 'stored-secret-value-that-is-at-least-32-chars';

	/**
	 * Set up a stored settings option.
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['jmjap_test_options']['jwt_auth_pro_settings'] = array(
			'secret_key'           => $this->stored_secret,
			'access_token_expiry'  => 3600,
			'refresh_token_expiry' => 2592000,
		);
		$GLOBALS['jmjap_test_settings_errors'] = array();
	}

	/**
	 * Drop settings mutated by a test.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['jmjap_test_options']['jwt_auth_pro_settings'] );
		$GLOBALS['jmjap_test_settings_errors'] = array();
		parent::tearDown();
	}

	/**
	 * Admin TTL applies when wp-config did not define the constant.
	 */
	public function testAdminAccessTtlAppliesWhenConstantIsAbsent(): void {
		$this->assertFalse( defined( 'JMJAP_ACCESS_TTL' ) );

		$GLOBALS['jmjap_test_options']['jwt_auth_pro_settings']['access_token_expiry'] = 1800;

		$this->assertSame( 1800, wp_auth_jwt_resolve_ttl( 'JMJAP_ACCESS_TTL', 1800, 3600 ) );

		$auth  = new JuanMa_JWT_Auth_Pro();
		$token = $auth->generate_access_token( 7 );
		$claims = wp_auth_jwt_decode( $token, JMJAP_SECRET );

		$this->assertIsArray( $claims );
		$this->assertSame( 1800, (int) $claims['exp'] - (int) $claims['iat'] );
	}

	/**
	 * A defined constant wins over the saved admin value.
	 */
	public function testWpConfigTtlConstantWinsOverAdminSetting(): void {
		if ( ! defined( 'JMJAP_UNIT_TTL_OVERRIDE' ) ) {
			define( 'JMJAP_UNIT_TTL_OVERRIDE', 111 );
		}

		$this->assertSame( 111, wp_auth_jwt_resolve_ttl( 'JMJAP_UNIT_TTL_OVERRIDE', 1800, 3600 ) );
	}

	/**
	 * Missing or non-positive values use the default.
	 */
	public function testTtlFallsBackToDefault(): void {
		$this->assertSame( 3600, wp_auth_jwt_resolve_ttl( 'JMJAP_ACCESS_TTL_UNSET', null, 3600 ) );
		$this->assertSame( 3600, wp_auth_jwt_resolve_ttl( 'JMJAP_ACCESS_TTL_UNSET', 0, 3600 ) );
		$this->assertSame( 3600, wp_auth_jwt_resolve_ttl( 'JMJAP_ACCESS_TTL_UNSET', 'nope', 3600 ) );
	}

	/**
	 * A too-short secret does not replace the stored secret.
	 */
	public function testSanitizerKeepsStoredSecretWhenNewSecretIsTooShort(): void {
		$settings = $this->admin_settings();
		$result   = $settings->sanitize_jwt_settings(
			array(
				'secret_key'           => 'too-short',
				'access_token_expiry'  => 1800,
				'refresh_token_expiry' => 7200,
			)
		);

		$this->assertSame( $this->stored_secret, $result['secret_key'] );
		$this->assertSame( 1800, $result['access_token_expiry'] );
		$this->assertSame( 7200, $result['refresh_token_expiry'] );
		$this->assertNotEmpty( $GLOBALS['jmjap_test_settings_errors'] );
	}

	/**
	 * Saving other fields without a secret keeps the stored secret.
	 */
	public function testSanitizerKeepsStoredSecretWhenSecretIsOmitted(): void {
		$settings = $this->admin_settings();
		$result   = $settings->sanitize_jwt_settings(
			array(
				'access_token_expiry' => 900,
			)
		);

		$this->assertSame( $this->stored_secret, $result['secret_key'] );
		$this->assertSame( 900, $result['access_token_expiry'] );
		$this->assertSame( 2592000, $result['refresh_token_expiry'] );
	}

	/**
	 * A valid new secret replaces the stored one.
	 */
	public function testSanitizerReplacesSecretWhenNewSecretIsLongEnough(): void {
		$new_secret = str_repeat( 'b', 48 );
		$settings   = $this->admin_settings();
		$result     = $settings->sanitize_jwt_settings(
			array(
				'secret_key' => $new_secret,
			)
		);

		$this->assertSame( $new_secret, $result['secret_key'] );
		$this->assertSame( 3600, $result['access_token_expiry'] );
	}

	/**
	 * The placeholder is not stored and does not wipe a real secret.
	 */
	public function testSanitizerRejectsPlaceholderSecret(): void {
		$settings = $this->admin_settings();
		$result   = $settings->sanitize_jwt_settings(
			array(
				'secret_key' => 'placeholder-secret-not-configured',
			)
		);

		$this->assertSame( $this->stored_secret, $result['secret_key'] );
		$this->assertStringNotContainsString( 'placeholder-secret-not-configured', wp_json_encode( $result ) );
	}

	/**
	 * A previously stored placeholder is cleared instead of kept.
	 */
	public function testSanitizerDropsStoredPlaceholder(): void {
		$GLOBALS['jmjap_test_options']['jwt_auth_pro_settings']['secret_key'] = 'placeholder-secret-not-configured';

		$settings = $this->admin_settings();
		$result   = $settings->sanitize_jwt_settings(
			array(
				'access_token_expiry' => 1200,
			)
		);

		$this->assertSame( '', $result['secret_key'] );
		$this->assertSame( 1200, $result['access_token_expiry'] );
	}

	/**
	 * The placeholder is not a signing key and is not printed in the secret field.
	 */
	public function testPlaceholderSecretIsNotUsedOrPrinted(): void {
		$this->assertTrue( wp_auth_jwt_is_placeholder_secret( 'placeholder-secret-not-configured' ) );
		$this->assertSame( '', wp_auth_jwt_secret_for_display( 'placeholder-secret-not-configured' ) );
		$this->assertSame( JMJAP_SECRET, wp_auth_jwt_configured_secret() );

		$GLOBALS['jmjap_test_options']['jwt_auth_pro_settings']['secret_key'] = 'placeholder-secret-not-configured';

		$settings = $this->admin_settings();
		ob_start();
		$settings->jwt_secret_key_field();
		$html = ob_get_clean();

		$this->assertStringNotContainsString( 'placeholder-secret-not-configured', $html );

		$source = file_get_contents( jmjap_tests_plugin_file( 'includes/class-auth-jwt.php' ) );
		$this->assertStringNotContainsString( "\$secret = 'placeholder-secret-not-configured'", $source );
	}

	/**
	 * The admin generator uses Web Crypto and does not call Math.random.
	 */
	public function testAdminSecretGeneratorUsesWebCrypto(): void {
		$js = file_get_contents( jmjap_tests_plugin_file( 'assets/admin.js' ) );

		$this->assertStringContainsString( 'crypto.getRandomValues', $js );
		$this->assertStringNotContainsString( 'Math.random', $js );
	}

	/**
	 * Admin settings object with the toolkit base class loaded.
	 *
	 * @return \JM_JWTAuthPro\JuanMa_JWT_Auth_Pro_Admin_Settings
	 */
	private function admin_settings() {
		$this->assertTrue( class_exists( 'WPRestAuth\AuthToolkit\Admin\BaseAdminSettings' ) );

		return new \JM_JWTAuthPro\JuanMa_JWT_Auth_Pro_Admin_Settings();
	}
}
