<?php
/**
 * Admin notice and Site Health test for refresh cookies on plain HTTP.
 *
 * @package   JM_JWTAuthPro
 * @author    JuanMa Garrido
 * @copyright 2025 JuanMa Garrido
 * @license   GPL-2.0-or-later
 * @since     1.2.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Surfaces HTTPS problems that make the refresh cookie fail silently.
 */
class JuanMa_JWT_Auth_Pro_Transport_Health {

	/**
	 * Whether hooks were registered.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Register the admin notice and Site Health test.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'register_site_health_test' ) );
	}

	/**
	 * Notice when staging or production is not HTTPS.
	 *
	 * Development HTTP is reported in Site Health only. Same-site HTTP still
	 * works there, so an error notice on every local wp-admin would be noise.
	 *
	 * @return void
	 */
	public static function admin_notice(): void {
		if ( ! class_exists( 'JuanMa_JWT_Auth_Pro_Cookie_Config' ) ) {
			return;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$assessment = JuanMa_JWT_Auth_Pro_Cookie_Config::https_assessment();
		if ( 'critical' !== $assessment['status'] ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo '<strong>' . esc_html__( 'JuanMa JWT Auth Pro:', 'juanma-jwt-auth-pro' ) . '</strong> ';
		echo esc_html( $assessment['message'] );
		echo '</p></div>';
	}

	/**
	 * Add the direct Site Health test.
	 *
	 * @param mixed $tests Existing tests.
	 * @return array<string, mixed>
	 */
	public static function register_site_health_test( $tests ) {
		if ( ! is_array( $tests ) ) {
			$tests = array();
		}
		if ( ! isset( $tests['direct'] ) || ! is_array( $tests['direct'] ) ) {
			$tests['direct'] = array();
		}
		$tests['direct']['jmjap_refresh_cookie_https'] = array(
			'label' => __( 'JWT refresh cookie can be stored by browsers', 'juanma-jwt-auth-pro' ),
			'test'  => array( __CLASS__, 'site_health_test' ),
		);
		return $tests;
	}

	/**
	 * Site Health result for the refresh cookie transport.
	 *
	 * @return array<string, mixed>
	 */
	public static function site_health_test(): array {
		$assessment = class_exists( 'JuanMa_JWT_Auth_Pro_Cookie_Config' )
			? JuanMa_JWT_Auth_Pro_Cookie_Config::https_assessment()
			: array(
				'status'  => 'recommended',
				'label'   => __( 'JWT refresh cookie transport could not be checked', 'juanma-jwt-auth-pro' ),
				'message' => __( 'Cookie configuration is not loaded.', 'juanma-jwt-auth-pro' ),
			);

		return array(
			'label'       => $assessment['label'],
			'status'      => $assessment['status'],
			'badge'       => array(
				'label' => __( 'Security', 'juanma-jwt-auth-pro' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $assessment['message'] ) . '</p>',
			'actions'     => '',
			'test'        => 'jmjap_refresh_cookie_https',
		);
	}
}
