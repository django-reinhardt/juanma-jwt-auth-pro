<?php
/**
 * PHPUnit bootstrap for integration tests.
 *
 * Loads the WordPress test suite (wp-env's /wordpress-phpunit, or a local
 * wp-phpunit install when WP_TESTS_DIR points at one) and the plugin. Paths
 * resolve for both the repo-root layout and the wp-env plugin layout.
 *
 * @package   JM_JWTAuthPro
 * @license   GPL-2.0-or-later
 */

require_once __DIR__ . '/bootstrap-paths.php';

$jmjap_paths = jmjap_tests_paths();

if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) && $jmjap_paths['polyfills'] ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $jmjap_paths['polyfills'] );
}

if ( getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) && ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
	define( 'WP_TESTS_CONFIG_FILE_PATH', getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) );
}

if ( $jmjap_paths['dev_autoload'] ) {
	require_once $jmjap_paths['dev_autoload'];
}

if ( $jmjap_paths['plugin_autoload'] ) {
	require_once $jmjap_paths['plugin_autoload'];
}

$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	if ( is_dir( '/wordpress-phpunit/wp-tests' ) ) {
		$_tests_dir = '/wordpress-phpunit/wp-tests';
	} elseif ( getenv( 'WP_PHPUNIT__DIR' ) && is_readable( getenv( 'WP_PHPUNIT__DIR' ) . '/wp-tests-config.php' ) ) {
		$_tests_dir = getenv( 'WP_PHPUNIT__DIR' );
	} elseif ( is_readable( $jmjap_paths['repo_root'] . '/vendor/wp-phpunit/wp-phpunit/wp-tests-config.php' ) ) {
		$_tests_dir = $jmjap_paths['repo_root'] . '/vendor/wp-phpunit/wp-phpunit';
	} else {
		$_tests_dir = '/wordpress-phpunit/wp-tests';
	}
}

$wp_core_dir = getenv( 'WP_CORE_DIR' );
if ( ! $wp_core_dir ) {
	$wp_core_dir = '/var/www/html';
}

if ( file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	require_once $_tests_dir . '/includes/functions.php';
}

/**
 * Load the plugin inside the WordPress test suite.
 *
 * @return void
 */
function _manually_load_jwt_plugin() {
	if ( ! defined( 'JMJAP_SECRET' ) ) {
		define( 'JMJAP_SECRET', 'test-secret-key-for-testing-purposes-only-never-use-in-production-environment-this-should-be-long-and-random' );
	}

	if ( ! defined( 'JMJAP_ACCESS_TTL' ) ) {
		define( 'JMJAP_ACCESS_TTL', 3600 );
	}

	if ( ! defined( 'JMJAP_REFRESH_TTL' ) ) {
		define( 'JMJAP_REFRESH_TTL', 86400 );
	}

	$paths = jmjap_tests_paths();

	if ( $paths['dev_autoload'] ) {
		require_once $paths['dev_autoload'];
	}

	if ( $paths['plugin_autoload'] ) {
		require_once $paths['plugin_autoload'];
	}

	require $paths['plugin_file'];
}

if ( function_exists( 'tests_add_filter' ) ) {
	tests_add_filter( 'muplugins_loaded', '_manually_load_jwt_plugin' );
}

if ( file_exists( $_tests_dir . '/includes/bootstrap.php' ) ) {
	require $_tests_dir . '/includes/bootstrap.php';
} else {
	echo "Warning: WordPress test library was not found at {$_tests_dir}. Integration tests need wp-env or WP_TESTS_DIR.\n";

	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', rtrim( $wp_core_dir, '/' ) . '/' );
	}

	if ( ! defined( 'WP_DEBUG' ) ) {
		define( 'WP_DEBUG', true );
	}

	_manually_load_jwt_plugin();
}

require_once __DIR__ . '/helpers/TestCase.php';

if ( function_exists( 'rest_get_server' ) ) {
	global $wp_rest_server;
	$wp_rest_server = rest_get_server();
}

if ( function_exists( 'update_option' ) ) {
	update_option(
		'wp_rest_auth_jwt_general_settings',
		array(
			'enable_debug_logging' => true,
			'cors_allowed_origins' => "https://example.com\nhttps://app.example.com",
		)
	);
}

if ( function_exists( 'add_filter' ) ) {
	add_filter(
		'get_avatar_url',
		function () {
			return 'https://example.com/avatar.jpg';
		},
		10,
		1
	);
}

// wp-env runs `wp plugin activate` before PHPUnit. Integration tests expect the
// refresh-token table to exist, so activate once WordPress has loaded.
if ( class_exists( 'JuanMa_JWT_Auth_Pro_Plugin' ) ) {
	$jmjap_plugin = new JuanMa_JWT_Auth_Pro_Plugin();
	$jmjap_plugin->activate();
}

global $wp_version;
$jmjap_wp_version = isset( $wp_version ) ? $wp_version : 'not loaded';
echo "JWT Auth Pro integration test environment loaded.\n";
echo 'WordPress version: ' . $jmjap_wp_version . "\n";
echo 'PHP version: ' . PHP_VERSION . "\n";
echo 'Test directory: ' . $_tests_dir . "\n";
echo 'Plugin file: ' . $jmjap_paths['plugin_file'] . "\n\n";
