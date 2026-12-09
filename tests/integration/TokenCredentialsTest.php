<?php
/**
 * Which credentials POST /jwt/v1/token accepts.
 *
 * The route reads username and password and passes them to wp_authenticate().
 * This plugin does not create or check application passwords itself. Core does,
 * inside wp_authenticate_application_password(), and only when that callback
 * decides the call is an API request.
 *
 * An HTTP hit on /wp-json/ goes through rest_api_loaded(), which defines
 * REST_REQUEST before WP_REST_Server::dispatch(). rest_do_request() and
 * rest_get_server()->dispatch() do not define REST_REQUEST. Core's default
 * for application_password_is_api_request is therefore false during these
 * tests, and an application password is rejected until that filter is true.
 * That filter is the same gate REST_REQUEST flips on a real REST HTTP request.
 *
 * PHPUnit defines PHPUNIT_COMPOSER_INSTALL, and the toolkit's Cookie::set()
 * returns without calling setcookie() in that case. The refresh token is still
 * stored. The revocation test reads the plaintext from RefreshTokenManager::store(),
 * which is the value the endpoint would have placed in the refresh cookie.
 *
 * @package JM_JWTAuthPro
 */

use JuanmaJwtAuthPro\Vendor\WPRestAuth\AuthToolkit\Token\RefreshTokenManager;

/**
 * Token endpoint credential coverage.
 */
class TokenCredentialsTest extends WP_UnitTestCase {

	const PASSWORD = 'Normal-Password-9';

	/**
	 * Auth handler whose refresh-token manager was swapped, if any.
	 *
	 * @var JuanMa_JWT_Auth_Pro|null
	 */
	private $spied_auth = null;

	/**
	 * Refresh-token manager installed by the plugin, restored after a spy.
	 *
	 * @var RefreshTokenManager|null
	 */
	private $original_manager = null;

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
	 * Restore managers, filters, and cookies.
	 */
	public function tearDown(): void {
		$this->restore_refresh_manager();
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
	 * Application password, feature available, request made with rest_do_request().
	 *
	 * dispatch() does not define REST_REQUEST, so core never checks the
	 * application password and the endpoint returns the same 403 as a wrong
	 * password.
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
	 * Same call as a real REST HTTP request, where REST_REQUEST is defined.
	 *
	 * application_password_is_api_request is forced true, which is the value
	 * core computes when REST_REQUEST is true. The application password is
	 * then accepted and a token is issued. The password is sent in the spaced
	 * groups WordPress shows after creation; core strips non-alphanumeric
	 * characters before comparing it.
	 */
	public function testApplicationPasswordAcceptedWhenRequestIsAnApiRequest(): void {
		$this->allow_application_passwords();
		$this->mark_request_as_api();
		$this->assertTrue( wp_is_application_passwords_available() );
		$this->assertTrue( $this->core_treats_request_as_application_password_api() );

		$user     = $this->create_login_user();
		$app      = $this->create_application_password( $user['id'] );
		$response = $this->post_token( $user['login'], $app['password'] );

		$this->assert_token_issued( $response, $user['id'] );
	}

	/**
	 * wp_is_application_passwords_available false, even on an API request.
	 *
	 * The application password is rejected. The account's normal password
	 * still issues a token. The HTTP error stays invalid_credentials; the
	 * endpoint does not forward core's application_passwords_disabled code.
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
	 * A deleted application password cannot mint another token.
	 *
	 * The refresh token issued with that password is not tied to it. Deleting
	 * the application password leaves the refresh session in place, and
	 * POST /jwt/v1/refresh still succeeds with that cookie.
	 */
	public function testRevokedApplicationPasswordCannotIssueTokenRefreshStillWorks(): void {
		$this->allow_application_passwords();
		$this->mark_request_as_api();

		$user = $this->create_login_user();
		$app  = $this->create_application_password( $user['id'] );
		$spy  = $this->spy_on_refresh_tokens();

		$issued = $this->post_token( $user['login'], $app['password'] );
		$this->assert_token_issued( $issued, $user['id'] );
		$this->assertNotEmpty( $spy->plaintexts );
		$refresh_token = $spy->plaintexts[0];

		$auth = $this->plugin_auth();
		$this->assertSame( 1, $auth->list_active_sessions( 1, 20, $user['id'] )['total'] );

		$deleted = WP_Application_Passwords::delete_application_password( $user['id'], $app['uuid'] );
		$this->assertTrue( true === $deleted );
		$this->assertNull( WP_Application_Passwords::get_user_application_password( $user['id'], $app['uuid'] ) );

		$again = $this->post_token( $user['login'], $app['password'] );
		$this->assert_error( $again, 403, 'invalid_credentials' );
		$this->assertSame( 1, $auth->list_active_sessions( 1, 20, $user['id'] )['total'] );

		$_COOKIE[ JuanMa_JWT_Auth_Pro::REFRESH_COOKIE_NAME ] = $refresh_token;
		$refresh = $this->dispatch( new WP_REST_Request( 'POST', '/jwt/v1/refresh' ) );

		$this->assertSame( 200, $refresh->get_status() );
		$data = $refresh->get_data();
		$this->assertTrue( $data['success'] );
		$this->assertNotEmpty( $data['data']['access_token'] );
		$this->assertSame( 'Bearer', $data['data']['token_type'] );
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
	 * Remove filters and the refresh cookie.
	 */
	private function clear_credential_state(): void {
		remove_filter( 'wp_is_application_passwords_available', array( $this, 'filter_application_passwords_on' ) );
		remove_filter( 'wp_is_application_passwords_available', array( $this, 'filter_application_passwords_off' ) );
		remove_filter( 'application_password_is_api_request', array( $this, 'filter_request_is_api' ) );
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
	 * Plugin auth handler that serves the registered routes.
	 *
	 * @return JuanMa_JWT_Auth_Pro
	 */
	private function plugin_auth(): JuanMa_JWT_Auth_Pro {
		$property = new ReflectionProperty( JuanMa_JWT_Sessions::class, 'auth' );
		$property->setAccessible( true );
		$auth = $property->getValue();
		$this->assertInstanceOf( JuanMa_JWT_Auth_Pro::class, $auth );
		return $auth;
	}

	/**
	 * Record plaintext refresh tokens passed to the live auth handler.
	 *
	 * @return JMJAP_TokenEndpointRefreshTokenSpy
	 */
	private function spy_on_refresh_tokens(): JMJAP_TokenEndpointRefreshTokenSpy {
		$auth     = $this->plugin_auth();
		$property = new ReflectionProperty( JuanMa_JWT_Auth_Pro::class, 'refresh_token_manager' );
		$property->setAccessible( true );
		$current  = $property->getValue( $auth );
		$this->assertInstanceOf( RefreshTokenManager::class, $current );

		global $wpdb;
		$spy = new JMJAP_TokenEndpointRefreshTokenSpy(
			$wpdb->prefix . 'jwt_refresh_tokens',
			wp_auth_jwt_configured_secret(),
			'jwt'
		);
		$property->setValue( $auth, $spy );
		$this->spied_auth        = $auth;
		$this->original_manager  = $current;
		return $spy;
	}

	/**
	 * Put the plugin's refresh-token manager back.
	 */
	private function restore_refresh_manager(): void {
		if ( ! $this->spied_auth instanceof JuanMa_JWT_Auth_Pro || ! $this->original_manager instanceof RefreshTokenManager ) {
			return;
		}

		$property = new ReflectionProperty( JuanMa_JWT_Auth_Pro::class, 'refresh_token_manager' );
		$property->setAccessible( true );
		$property->setValue( $this->spied_auth, $this->original_manager );
		$this->spied_auth       = null;
		$this->original_manager = null;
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

/**
 * Records refresh-token plaintexts and stores them with the real manager.
 */
class JMJAP_TokenEndpointRefreshTokenSpy extends RefreshTokenManager {

	/**
	 * Plaintext refresh tokens passed to store(), in order.
	 *
	 * @var array<int, string>
	 */
	public $plaintexts = array();

	/**
	 * Store and keep the plaintext argument.
	 *
	 * @param int    $user_id       User ID.
	 * @param string $refresh_token Plain refresh token.
	 * @param int    $expires_at    Expiration timestamp.
	 * @param array  $metadata      Optional metadata.
	 * @return bool
	 */
	public function store( int $user_id, string $refresh_token, int $expires_at, array $metadata = array() ): bool {
		$this->plaintexts[] = $refresh_token;
		return parent::store( $user_id, $refresh_token, $expires_at, $metadata );
	}
}
