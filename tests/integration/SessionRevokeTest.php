<?php
/**
 * Revoking a refresh session makes /jwt/v1/refresh return 401.
 *
 * @package JM_JWTAuthPro
 */

/**
 * End-to-end refresh revocation.
 */
class SessionRevokeTest extends WP_UnitTestCase {

	/**
	 * Auth handler.
	 *
	 * @var JuanMa_JWT_Auth_Pro
	 */
	private $auth;

	/**
	 * Create the session table and an auth handler.
	 */
	public function setUp(): void {
		parent::setUp();
		$plugin = new JuanMa_JWT_Auth_Pro_Plugin();
		$plugin->activate();
		$this->auth = new JuanMa_JWT_Auth_Pro();
		add_filter( 'juanma_jwt_auth_pro_rotate_refresh_token', '__return_false' );
	}

	/**
	 * A stored refresh token works until that session is revoked.
	 */
	public function testRevokedRefreshTokenReturns401(): void {
		$user_id = $this->factory()->user->create(
			array(
				'user_login' => 'sessionuser',
				'user_pass'  => 'Session-pass-12345',
				'role'       => 'subscriber',
			)
		);
		$token   = wp_auth_jwt_generate_token( 64 );
		$this->assertTrue( $this->auth->store_refresh_token( $user_id, $token, time() + 3600 ) );

		$_COOKIE[ JuanMa_JWT_Auth_Pro::REFRESH_COOKIE_NAME ] = $token;
		$fresh = $this->auth->refresh_access_token( new WP_REST_Request( 'POST', '/jwt/v1/refresh' ) );
		$this->assertInstanceOf( WP_REST_Response::class, $fresh );
		$this->assertSame( 200, $fresh->get_status() );

		$sessions = $this->auth->list_active_sessions( 1, 20, $user_id );
		$this->assertNotEmpty( $sessions['items'] );
		$session_id = (int) $sessions['items'][0]['id'];

		$other = $this->factory()->user->create(
			array(
				'user_login' => 'otheruser',
				'user_pass'  => 'Session-pass-12345',
				'role'       => 'subscriber',
			)
		);
		wp_set_current_user( $other );
		$this->auth->register_routes();
		$forbidden = rest_do_request(
			new WP_REST_Request( 'DELETE', '/jwt/v1/sessions/' . $session_id )
		);
		$this->assertSame( 403, $forbidden->get_status() );
		$this->assertFalse( JuanMa_JWT_Session_Policy::can_revoke( $other, $user_id ) );

		$this->assertTrue( $this->auth->revoke_active_session( $session_id, $user_id ) );
		$revoked = $this->auth->refresh_access_token( new WP_REST_Request( 'POST', '/jwt/v1/refresh' ) );
		$this->assertInstanceOf( WP_Error::class, $revoked );
		$this->assertSame( 401, $revoked->get_error_data()['status'] );
	}
}
