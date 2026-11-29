<?php
/**
 * Unit tests for REST_Controller authentication and endpoints.
 *
 * @package AdvancedFormBlocker
 */

use AdvancedFormBlocker\API\REST_Controller;
use AdvancedFormBlocker\Blocklist_Manager;
use PHPUnit\Framework\TestCase;

class RestControllerTest extends TestCase {

	private $manager;
	private $controller;

	protected function setUp(): void {
		Advfb_Test_WP_State::reset();
		$this->manager    = new Blocklist_Manager();
		$this->controller = new REST_Controller( $this->manager );
		update_option( Blocklist_Manager::OPTION_API_KEY, 'super-secret-test-key' );
	}

	public function test_rejects_requests_when_api_is_disabled(): void {
		$request = new WP_REST_Request( array(), array( 'Authorization' => 'Bearer super-secret-test-key' ) );
		$result  = $this->controller->permissions_check( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'advfb_rest_api_disabled', $result->get_error_code() );
	}

	public function test_accepts_bearer_and_custom_header_auth(): void {
		$settings               = Blocklist_Manager::get_default_settings();
		$settings['enable_api'] = true;
		$this->manager->update_settings( $settings );

		$req_bearer = new WP_REST_Request( array(), array( 'Authorization' => 'Bearer super-secret-test-key' ) );
		$this->assertTrue( $this->controller->permissions_check( $req_bearer ) );

		$req_header = new WP_REST_Request( array(), array( 'X-AFB-API-Key' => 'super-secret-test-key' ) );
		$this->assertTrue( $this->controller->permissions_check( $req_header ) );

		$req_wrong = new WP_REST_Request( array(), array( 'Authorization' => 'Bearer wrong-key' ) );
		$err       = $this->controller->permissions_check( $req_wrong );
		$this->assertInstanceOf( WP_Error::class, $err );
		$this->assertSame( 'advfb_rest_invalid_key', $err->get_error_code() );
	}

	public function test_query_param_auth_is_disabled_by_default_and_opt_in(): void {
		$settings               = Blocklist_Manager::get_default_settings();
		$settings['enable_api'] = true;
		$this->manager->update_settings( $settings );

		$req = new WP_REST_Request( array( 'key' => 'super-secret-test-key' ) );
		$err = $this->controller->permissions_check( $req );
		$this->assertInstanceOf( WP_Error::class, $err );
		$this->assertSame( 'advfb_rest_query_auth_disabled', $err->get_error_code() );

		$settings['allow_query_key_auth'] = true;
		$this->manager->update_settings( $settings );
		$this->assertTrue( $this->controller->permissions_check( $req ) );
	}

	public function test_list_and_check_endpoints_return_no_cache_headers(): void {
		$this->manager->save_blocklist( array( 'spam.org' ), array( 'bad@example.com' ) );

		$list_response = $this->controller->get_blocklist_items( new WP_REST_Request() );
		$list_data     = $list_response->get_data();
		$list_headers  = $list_response->get_headers();

		$this->assertSame( array( 'spam.org' ), $list_data['domains'] );
		$this->assertSame( array( 'bad@example.com' ), $list_data['emails'] );
		$this->assertStringContainsString( 'no-store', $list_headers['Cache-Control'] );

		$check_blocked = $this->controller->check_single_email( new WP_REST_Request( array( 'email' => 'x@spam.org' ) ) );
		$this->assertTrue( $check_blocked->get_data()['blocked'] );
		$this->assertSame( 'domain', $check_blocked->get_data()['reason'] );

		$check_allowed = $this->controller->check_single_email( new WP_REST_Request( array( 'email' => 'good@clean.com' ) ) );
		$this->assertFalse( $check_allowed->get_data()['blocked'] );
	}
}
