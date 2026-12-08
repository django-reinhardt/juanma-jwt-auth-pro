<?php
/**
 * Plugin code must not reference the unprefixed toolkit namespace.
 *
 * @package JM_JWTAuthPro
 */

use PHPUnit\Framework\TestCase;

/**
 * Strauss call sites keep the Vendor prefix.
 */
class NoUnprefixedToolkitTest extends TestCase {

	/**
	 * includes/ and the main plugin file never name the original namespace.
	 */
	public function testPluginPhpDoesNotReferenceUnprefixedToolkit(): void {
		$plugin_dir = jmjap_tests_paths()['plugin_dir'];
		$files      = array( $plugin_dir . '/juanma-jwt-auth-pro.php' );
		$iterator   = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $plugin_dir . '/includes', FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iterator as $file ) {
			if ( $file->isFile() && 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}

		$needle   = 'WPRestAuth\\AuthToolkit';
		$offenders = array();
		foreach ( $files as $file ) {
			$contents = file_get_contents( $file );
			$offset   = 0;
			while ( false !== ( $pos = strpos( $contents, $needle, $offset ) ) ) {
				$before = substr( $contents, max( 0, $pos - 7 ), 7 );
				if ( 'Vendor\\' !== $before ) {
					$offenders[] = $file . ' offset ' . $pos;
				}
				$offset = $pos + strlen( $needle );
			}
		}

		$this->assertSame( array(), $offenders );
	}
}
