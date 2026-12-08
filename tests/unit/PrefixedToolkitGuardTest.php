<?php
/**
 * Missing prefixed autoload must not fatal the plugin.
 *
 * @package JM_JWTAuthPro
 */

use PHPUnit\Framework\TestCase;

/**
 * The plugin stays inert and shows an admin notice without the Strauss build.
 */
class PrefixedToolkitGuardTest extends TestCase {

	/**
	 * A copy of the plugin file with no vendor-prefixed directory does not boot.
	 */
	public function testMissingPrefixedAutoloadShowsNoticeAndStaysInert(): void {
		$dir = sys_get_temp_dir() . '/jmjap-missing-' . uniqid( '', true );
		mkdir( $dir );
		mkdir( $dir . '/includes' );
		copy( jmjap_tests_plugin_file( 'juanma-jwt-auth-pro.php' ), $dir . '/juanma-jwt-auth-pro.php' );
		copy( jmjap_tests_plugin_file( 'includes/class-jmjap-prefixed-toolkit.php' ), $dir . '/includes/class-jmjap-prefixed-toolkit.php' );

		$runner = $dir . '/run.php';
		file_put_contents(
			$runner,
			<<<'PHP'
<?php
define( 'ABSPATH', '/tmp/wp/' );
$GLOBALS['hooks'] = array();
function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['hooks'][ $tag ][] = $callback;
	return true;
}
function esc_html__( $text, $domain = 'default' ) {
	return $text;
}
$GLOBALS['constructed'] = false;
function register_activation_hook( $file, $callback ) {
	$GLOBALS['constructed'] = true;
	return true;
}
function register_deactivation_hook( $file, $callback ) {
	return true;
}
require $argv[1];
echo $GLOBALS['constructed'] ? "booted\n" : "inert\n";
if ( empty( $GLOBALS['hooks']['admin_notices'] ) ) {
	fwrite( STDERR, "no notice\n" );
	exit( 1 );
}
ob_start();
foreach ( $GLOBALS['hooks']['admin_notices'] as $callback ) {
	call_user_func( $callback );
}
$notice = ob_get_clean();
if ( false === strpos( $notice, 'vendor-prefixed/autoload.php' ) ) {
	fwrite( STDERR, "notice missing text\n" );
	exit( 1 );
}
echo "notice-ok\n";
PHP
		);

		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $runner ) . ' ' . escapeshellarg( $dir . '/juanma-jwt-auth-pro.php' );
		exec( $command . ' 2>&1', $output, $code );
		$text = implode( "\n", $output );

		$this->assertSame( 0, $code, $text );
		$this->assertStringContainsString( 'inert', $text );
		$this->assertStringContainsString( 'notice-ok', $text );
	}

	/**
	 * The loader reports success only when the prefixed autoload exists.
	 */
	public function testLoadPrefixedToolkitRejectsAnEmptyDirectory(): void {
		$dir = sys_get_temp_dir() . '/jmjap-empty-' . uniqid( '', true );
		mkdir( $dir );

		$this->assertFalse( JMJAP_Prefixed_Toolkit::load( $dir ) );
		$this->assertTrue( JMJAP_Prefixed_Toolkit::load( jmjap_tests_paths()['plugin_dir'] ) );
	}
}
