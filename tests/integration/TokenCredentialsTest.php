<?php
/**
 * Which credentials POST /jwt/v1/token accepts.
 *
 * The route passes username and password to wp_authenticate(). Core will also
 * accept a WordPress application password when the request is an API request:
 * REST_REQUEST or XMLRPC_REQUEST is defined, or application_password_is_api_request
 * returns true. rest_api_loaded() defines REST_REQUEST for an HTTP /wp-json/
 * request before dispatch. rest_do_request() does not define it.
 *
 * The token endpoint turns that flag off for its own wp_authenticate() call,
 * including when a real REST request has already defined REST_REQUEST. An
 * application password is then the same 403 invalid_credentials as a wrong
 * password. Basic Auth on other REST routes still uses core.
 *
 * @package JM_JWTAuthPro
 */

/**
 * Token endpoint credential coverage.
 */
class TokenCredentialsTest extends WP_UnitTestCase {

	const PASSWORD = 'Normal-Password-9';

	/**
	 * Build a fresh REST server and drop credential filters left by a test.
	 */
	public function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->clear_credential_state();
	}

	/**
	 * Restore filters, Basic Auth variables, and the current user.
	 */
	public function tearDown(): void {
		$this->clear_credential_state();

		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tearDown();
	}

	/**
	 * A normal WordPress password with the account login issues a token.
	 */
	public function testUsernameAndPasswordIssuesToken(): void {
		$user     = $this->create_login_user();
		$response = $this->post_token( $user['login'], self::PASSWORD );

		$this->assert_token_issued( $response, $user['id'] );
	}

	/**
	 * The same password with the account email in the username field.
	 *
	 * The route sanitizes username with sanitize_user(). REST passes the
	 * request object as the second argument, so strict mode is on. Strict
	 * mode still allows "@" and ".". wp_authenticate() then accepts the email
	 * through wp_authenticate_email_password().
	 */
	public function testEmailAsUsernameIssuesToken(): void {
		$user = $this->create_login_user();
		$seen = null;
		$capture = static function ( $result, $username ) use ( &$seen ) {
			$seen = $username;
			return $result;
		};
		add_filter( 'authenticate', $capture, 1, 3 );

		try {
			$response = $this->post_token( $user['email'], self::PASSWORD );
		} finally {
			remove_filter( 'authenticate', $capture, 1 );
		}

		$this->assertSame( $user['email'], $seen );
		$this->assert_token_issued( $response, $user['id'] );
	}

	/**
	 * Application password on a dispatched request that core does not treat as an API request.
	 *
	 * rest_do_request() does not define REST_REQUEST, so core would already
	 * skip the application password. The endpoint still returns 403.
	 */
	public function testApplicationPasswordRejectedWhenDispatchIsNotAnApiRequest(): void {
		$this->allow_application_passwords();
		$this->assertTrue( wp_is_application_passwords_available() );
		$this->assertFalse( defined( 'REST_REQUEST' ) );
		$this->assertFalse( $this->core_treats_request_as_application_password_api() );

		$user     = $this->create_login_user();
		$app      = $this->create_application_password( $user['id'] );
		$response = $this->post_token( $user['login'], $app['password'] );

		$this->assert_error( $response, 403, 'invalid_credentials' );
	}

	/**
	 * Application password when the request is an API request, as a real /wp-json/ call is.
	 *
	 * application_password_is_api_request is what core sets from REST_REQUEST.
	 * The token endpoint still rejects the application password, and the
	 * account password still issues a token. The API-request flag is still
	 * true afterwards, so the endpoint's block did not leak.
	 */
	public function testApplicationPasswordRejectedWhenRequestIsAnApiRequest(): void {
		$this->allow_application_passwords();
		$this->mark_request_as_api();
		$this->assertTrue( wp_is_application_passwords_available() );
		$this->assertTrue( $this->core_treats_request_as_application_password_api() );

		$user = $this->create_login_user();
		$app  = $this->create_application_password( $user['id'] );

		$rejected = $this->post_token( $user['login'], $app['password'] );
		$this->assert_error( $rejected, 403, 'invalid_credentials' );
		$this->assertTrue( $this->core_treats_request_as_application_password_api() );

		$normal = $this->post_token( $user['login'], self::PASSWORD );
		$this->assert_token_issued( $normal, $user['id'] );
	}

	/**
	 * Application password with the account email in the username field.
	 */
	public function testApplicationPasswordRejectedWhenEmailIsTheUsername(): void {
		$this->allow_application_passwords();
		$this->mark_request_as_api();

		$user     = $this->create_login_user();
		$app      = $this->create_application_password( $user['id'] );
		$response = $this->post_token( $user['email'], $app['password'] );

		$this->assert_error( $response, 403, 'invalid_credentials' );
		$this->assertTrue( $this->core_treats_request_as_application_password_api() );
	}

	/**
	 * wp_is_application_passwords_available false, even on an API request.
	 *
	 * The application password is rejected. The account password still issues
	 * a token.
	 */
	public function testApplicationPasswordRejectedWhenAvailabilityFilterDisablesThem(): void {
		$user = $this->create_login_user();
		$this->allow_application_passwords();
		$app = $this->create_application_password( $user['id'] );
		$this->block_application_passwords();
		$this->mark_request_as_api();

		$this->assertFalse( wp_is_application_passwords_available() );
		$this->assertTrue( $this->core_treats_request_as_application_password_api() );

		$rejected = $this->post_token( $user['login'], $app['password'] );
		$this->assert_error( $rejected, 403, 'invalid_credentials' );

		$normal = $this->post_token( $user['login'], self::PASSWORD );
		$this->assert_token_issued( $normal, $user['id'] );
	}

	/**
	 * The same application password still authenticates Basic Auth on a normal REST route.
	 *
	 * GET /wp/v2/users/me goes through core's determine_current_user callback,
	 * wp_validate_application_password(). The token endpoint's block is not
	 * active there. The check runs before and after a rejected /token call.
	 */
	public function testApplicationPasswordStillAuthenticatesRestBasicAuth(): void {
		$this->allow_application_passwords();
		$this->mark_request_as_api();

		$user = $this->create_login_user();
		$app  = $this->create_application_password( $user['id'] );

		$before = $this->basic_auth_me( $user['login'], $app['password'] );
		$this->assert_basic_auth_user( $before, $user['id'] );

		$rejected = $this->post_token( $user['login'], $app['password'] );
		$this->assert_error( $rejected, 403, 'invalid_credentials' );
		$this->assertTrue( $this->core_treats_request_as_application_password_api() );

		$after = $this->basic_auth_me( $user['login'], $app['password'] );
		$this->assert_basic_auth_user( $after, $user['id'] );

		$normal = $this->post_token( $user['login'], self::PASSWORD );
		$this->assert_token_issued( $normal, $user['id'] );
	}

	/**
	 * A wrong password for a real account is 403 invalid_credentials.
	 */
	public function testWrongPasswordReturns403InvalidCredentials(): void {
		$user     = $this->create_login_user();
		$response = $this->post_token( $user['login'], 'not-the-password' );

		$this->assert_error( $response, 403, 'invalid_credentials' );
	}

	/**
	 * Empty username or password is the plugin's missing_credentials check.
	 *
	 * Fields that are absent from the JSON body never reach issue_token().
	 * Core's required-argument check returns 400 rest_missing_callback_param
	 * first. Empty strings are present, so the callback returns 400
	 * missing_credentials.
	 */
	public function testMissingAndEmptyCredentials(): void {
		$omitted = $this->post_token_body( array() );
		$this->assert_error( $omitted, 400, 'rest_missing_callback_param' );

		$empty = $this->post_token_body(
			array(
				'username' => '',
				'password' => '',
			)
		);
		$this->assert_error( $empty, 400, 'missing_credentials' );

		$no_password = $this->post_token_body(
			array(
				'username' => 'someone',
				'password' => '',
			)
		);
		$this->assert_error( $no_password, 400, 'missing_credentials' );

		$no_username = $this->post_token_body(
			array(
				'username' => '',
				'password' => self::PASSWORD,
			)
		);
		$this->assert_error( $no_username, 400, 'missing_credentials' );
	}

	/**
	 * Default core flag for application-password checks, including filters.
	 *
	 * @return bool
	 */
	private function core_treats_request_as_application_password_api(): bool {
		$default = ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST );
		return (bool) apply_filters( 'application_password_is_api_request', $default );
	}

	/**
	 * Force the availability filter on.
	 */
	private function allow_application_passwords(): void {
		remove_filter( 'wp_is_application_passwords_available', array( $this, 'filter_application_passwords_off' ) );
		add_filter( 'wp_is_application_passwords_available', array( $this, 'filter_application_passwords_on' ) );
	}

	/**
	 * Force the availability filter off.
	 */
	private function block_application_passwords(): void {
		remove_filter( 'wp_is_application_passwords_available', array( $this, 'filter_application_passwords_on' ) );
		add_filter( 'wp_is_application_passwords_available', array( $this, 'filter_application_passwords_off' ) );
	}

	/**
	 * Match the flag rest_api_loaded() produces by defining REST_REQUEST.
	 */
	private function mark_request_as_api(): void {
		add_filter( 'application_password_is_api_request', array( $this, 'filter_request_is_api' ) );
	}

	/**
	 * Availability filter callback.
	 *
	 * @return bool
	 */
	public function filter_application_passwords_on(): bool {
		return true;
	}

	/**
	 * Availability filter callback.
	 *
	 * @return bool
	 */
	public function filter_application_passwords_off(): bool {
		return false;
	}

	/**
	 * API-request filter callback.
	 *
	 * @return bool
	 */
	public function filter_request_is_api(): bool {
		return true;
	}

	/**
	 * Remove filters, Basic Auth credentials, and the refresh cookie.
	 */
	private function clear_credential_state(): void {
		remove_filter( 'wp_is_application_passwords_available', array( $this, 'filter_application_passwords_on' ) );
		remove_filter( 'wp_is_application_passwords_available', array( $this, 'filter_application_passwords_off' ) );
		remove_filter( 'application_password_is_api_request', array( $this, 'filter_request_is_api' ) );
		unset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] );
		unset( $_COOKIE[ JuanMa_JWT_Auth_Pro::REFRESH_COOKIE_NAME ] );
		unset( $_SERVER['HTTP_COOKIE'] );
		wp_set_current_user( 0 );
	}

	/**
	 * Create a subscriber with a known password.
	 *
	 * @return array{id: int, login: string, email: string}
	 */
	private function create_login_user(): array {
		$login   = 'cred' . strtolower( wp_generate_password( 8, false, false ) );
		$email   = $login . '@example.com';
		$user_id = $this->factory()->user->create(
			array(
				'user_login' => $login,
				'user_pass'  => self::PASSWORD,
				'user_email' => $email,
				'role'       => 'subscriber',
			)
		);

		return array(
			'id'    => (int) $user_id,
			'login' => $login,
			'email' => $email,
		);
	}

	/**
	 * Create an application password and return the spaced form a user copies.
	 *
	 * @param int $user_id User ID.
	 * @return array{password: string, uuid: string}
	 */
	private function create_application_password( int $user_id ): array {
		$created = WP_Application_Passwords::create_new_application_password(
			$user_id,
			array(
				'name' => 'JWT token ' . $user_id,
			)
		);
		if ( is_wp_error( $created ) ) {
			$this->fail( $created->get_error_code() . ': ' . $created->get_error_message() );
		}

		return array(
			'password' => WP_Application_Passwords::chunk_password( $created[0] ),
			'uuid'     => $created[1]['uuid'],
		);
	}

	/**
	 * GET /wp/v2/users/me with HTTP Basic Auth using an application password.
	 *
	 * The current user is cleared first, which is what serve_request() does,
	 * so determine_current_user runs and core can apply the application password.
	 *
	 * @param string $login    Account login.
	 * @param string $password Application password, spaces allowed.
	 * @return WP_REST_Response
	 */
	private function basic_auth_me( $login, $password ): WP_REST_Response {
		$_SERVER['PHP_AUTH_USER'] = $login;
		$_SERVER['PHP_AUTH_PW']   = $password;
		wp_set_current_user( 0 );
		$GLOBALS['current_user'] = null;

		return $this->dispatch( new WP_REST_Request( 'GET', '/wp/v2/users/me' ) );
	}

	/**
	 * POST /jwt/v1/token with a JSON body.
	 *
	 * @param string|null $username Username field, or null to omit it.
	 * @param string|null $password Password field, or null to omit it.
	 * @return WP_REST_Response
	 */
	private function post_token( $username, $password ): WP_REST_Response {
		$body = array();
		if ( null !== $username ) {
			$body['username'] = $username;
		}
		if ( null !== $password ) {
			$body['password'] = $password;
		}
		return $this->post_token_body( $body );
	}

	/**
	 * POST /jwt/v1/token with an explicit JSON object.
	 *
	 * @param array<string, string> $body JSON object.
	 * @return WP_REST_Response
	 */
	private function post_token_body( array $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/jwt/v1/token' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		return $this->dispatch( $request );
	}

	/**
	 * Dispatch through rest_get_server(), the same path as rest_do_request().
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	private function dispatch( WP_REST_Request $request ): WP_REST_Response {
		$response = rest_do_request( $request );
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		return $response;
	}

	/**
	 * Assert a token response for this user.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param int              $user_id  Expected user ID.
	 */
	private function assert_token_issued( WP_REST_Response $response, int $user_id ): void {
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertNotEmpty( $data['data']['access_token'] );
		$this->assertSame( 'Bearer', $data['data']['token_type'] );
		$this->assertSame( $user_id, (int) $data['data']['user']['id'] );
	}

	/**
	 * Assert Basic Auth reached /wp/v2/users/me as this user.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param int              $user_id  Expected user ID.
	 */
	private function assert_basic_auth_user( WP_REST_Response $response, int $user_id ): void {
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( $user_id, (int) $data['id'] );
	}

	/**
	 * Assert an error response code and status.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param int              $status   HTTP status.
	 * @param string           $code     Error code.
	 */
	private function assert_error( WP_REST_Response $response, int $status, string $code ): void {
		$this->assertSame( $status, $response->get_status() );
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( $code, $data['code'] );
	}
}
