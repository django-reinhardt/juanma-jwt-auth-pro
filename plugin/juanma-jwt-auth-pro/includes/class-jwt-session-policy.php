<?php
/**
 * Who may list or revoke JWT refresh sessions.
 *
 * @package JM_JWTAuthPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capability checks for session administration.
 */
class JuanMa_JWT_Session_Policy {

	/**
	 * The Settings → Sessions screen.
	 */
	public static function can_open_screen(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * List one user's sessions.
	 *
	 * @param int $actor_id User performing the request.
	 * @param int $owner_id Session owner.
	 */
	public static function can_list_user( int $actor_id, int $owner_id ): bool {
		if ( $actor_id > 0 && $actor_id === $owner_id ) {
			return true;
		}

		return user_can( $actor_id, 'edit_users' ) || user_can( $actor_id, 'manage_options' );
	}

	/**
	 * List every user's sessions.
	 *
	 * @param int $actor_id User performing the request.
	 */
	public static function can_list_all( int $actor_id ): bool {
		return user_can( $actor_id, 'manage_options' );
	}

	/**
	 * Revoke a session that belongs to $owner_id.
	 *
	 * @param int $actor_id User performing the request.
	 * @param int $owner_id Session owner.
	 */
	public static function can_revoke( int $actor_id, int $owner_id ): bool {
		if ( $actor_id > 0 && $actor_id === $owner_id ) {
			return true;
		}

		return user_can( $actor_id, 'edit_users' );
	}
}
