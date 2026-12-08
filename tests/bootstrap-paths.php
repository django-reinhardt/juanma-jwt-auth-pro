<?php
/**
 * Resolve plugin, autoload, and polyfill paths for both layouts.
 *
 * Repo root (local PHPUnit and GitHub Actions unit job):
 *   {repo}/tests
 *   {repo}/vendor                         dev dependencies (PHPUnit, polyfills)
 *   {repo}/plugin/juanma-jwt-auth-pro     plugin code and production autoload
 *
 * wp-env (plugin mounted at wp-content/plugins/juanma-jwt-auth-pro):
 *   {plugin}/tests
 *   {plugin}/vendor-dev                   dev dependencies mapped from {repo}/vendor
 *   {plugin}/vendor                       production autoload (wp-rest-auth-toolkit)
 *   {plugin}/juanma-jwt-auth-pro.php
 *
 * @package JM_JWTAuthPro
 */

if ( ! function_exists( 'jmjap_tests_paths' ) ) {
	/**
	 * Locate the plugin directory and the autoloaders for the current layout.
	 *
	 * @return array{
	 *     tests_dir: string,
	 *     repo_root: string,
	 *     plugin_dir: string,
	 *     plugin_file: string,
	 *     dev_autoload: string|null,
	 *     plugin_autoload: string|null,
	 *     polyfills: string|null
	 * }
	 */
	function jmjap_tests_paths() {
		static $paths = null;

		if ( null !== $paths ) {
			return $paths;
		}

		$tests_dir = __DIR__;
		$parent    = dirname( $tests_dir );

		$plugin_main_in_parent = $parent . '/juanma-jwt-auth-pro.php';
		$plugin_main_in_repo   = $parent . '/plugin/juanma-jwt-auth-pro/juanma-jwt-auth-pro.php';

		if ( file_exists( $plugin_main_in_parent ) ) {
			$plugin_dir = $parent;
			$repo_root  = $parent;
		} elseif ( file_exists( $plugin_main_in_repo ) ) {
			$plugin_dir = $parent . '/plugin/juanma-jwt-auth-pro';
			$repo_root  = $parent;
		} else {
			$plugin_dir = $parent;
			$repo_root  = $parent;
		}

		$dev_autoload = null;
		foreach ( array( $plugin_dir . '/vendor-dev/autoload.php', $repo_root . '/vendor/autoload.php' ) as $candidate ) {
			if ( is_readable( $candidate ) ) {
				$dev_autoload = $candidate;
				break;
			}
		}

		$plugin_autoload = null;
		foreach ( array( $plugin_dir . '/vendor-prefixed/autoload.php', $plugin_dir . '/vendor/autoload.php' ) as $candidate ) {
			if ( is_readable( $candidate ) ) {
				$plugin_autoload = $candidate;
				break;
			}
		}

		$polyfills = null;
		foreach ( array(
			$repo_root . '/vendor/yoast/phpunit-polyfills',
			$plugin_dir . '/vendor-dev/yoast/phpunit-polyfills',
			$plugin_dir . '/vendor/yoast/phpunit-polyfills',
		) as $candidate ) {
			if ( is_dir( $candidate ) ) {
				$polyfills = $candidate;
				break;
			}
		}

		$paths = array(
			'tests_dir'       => $tests_dir,
			'repo_root'       => $repo_root,
			'plugin_dir'      => $plugin_dir,
			'plugin_file'     => $plugin_dir . '/juanma-jwt-auth-pro.php',
			'dev_autoload'    => $dev_autoload,
			'plugin_autoload' => $plugin_autoload,
			'polyfills'       => $polyfills,
		);

		return $paths;
	}

	/**
	 * Absolute path to a file inside the plugin directory.
	 *
	 * @param string $relative Path relative to the plugin root.
	 * @return string
	 */
	function jmjap_tests_plugin_file( $relative ) {
		$paths = jmjap_tests_paths();
		return $paths['plugin_dir'] . '/' . ltrim( $relative, '/' );
	}
}
