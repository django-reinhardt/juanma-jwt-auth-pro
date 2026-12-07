<?php
/**
 * Load the Strauss-prefixed toolkit or leave the plugin inactive.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the Strauss build and explains when it is missing.
 */
class JMJAP_Prefixed_Toolkit {

	/**
	 * Load vendor-prefixed/autoload.php.
	 *
	 * @param string $plugin_dir Plugin directory.
	 * @return bool True when the prefixed autoload was loaded.
	 */
	public static function load( $plugin_dir ) {
		$autoload = rtrim( (string) $plugin_dir, '/\\' ) . '/vendor-prefixed/autoload.php';
		if ( is_readable( $autoload ) ) {
			require_once $autoload;
			return true;
		}
		return false;
	}

	/**
	 * Admin notice when the prefixed toolkit was not built.
	 */
	public static function notice(): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'JuanMa JWT Auth Pro is inactive because vendor-prefixed/autoload.php is missing. Run composer install in the plugin directory.', 'juanma-jwt-auth-pro' );
		echo '</p></div>';
	}
}
