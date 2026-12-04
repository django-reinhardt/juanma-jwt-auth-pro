<?php
/**
 * Stand-in for wp-admin/includes/upgrade.php used by unit tests that call activate().
 *
 * @package JM_JWTAuthPro
 */

if ( ! function_exists( 'dbDelta' ) ) {
	/**
	 * Pretend to apply a dbDelta schema.
	 *
	 * @param string $queries SQL to apply.
	 * @return array<string, string>
	 */
	function dbDelta( $queries ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return array();
	}
}
