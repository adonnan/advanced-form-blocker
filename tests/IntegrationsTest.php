<?php
/**
 * Unit tests for form plugin integrations.
 *
 * @package AdvancedFormBlocker
 */

use AdvancedFormBlocker\Blocklist_Manager;
use AdvancedFormBlocker\Integrations\Fluent_Forms;
use AdvancedFormBlocker\Integrations\Formidable_Forms;
use AdvancedFormBlocker\Integrations\Gravity_Forms;
use AdvancedFormBlocker\Integrations\Ninja_Forms;
use AdvancedFormBlocker\Integrations\WP_Registration;
use PHPUnit\Framework\TestCase;

class IntegrationsTest extends TestCase {

	private $manager;

	protected function setUp(): void {
		Advfb_Test_WP_State::reset();
		$this->manager = new Blocklist_Manager();
		$this->manager->save_blocklist( array( 'blocked.org' ), array( 'nope@example.com' ) );
	}

	public function test_gravity_forms_blocks_single_and_confirmation_email_fields(): void {
		$gf    = new Gravity_Forms( $this->manager );
		$field = (object) array( 'type' => 'email' );

		$res_blocked = $gf->validate_field( array( 'is_valid' => true, 'message' => '' ), 'user@blocked.org', array(), $field );
		$this->assertFalse( $res_blocked['is_valid'] );
		$this->assertNotEmpty( $res_blocked['message'] );

		// Confirmation email array format.
		$res_confirm = $gf->validate_field(
			array( 'is_valid' => true, 'message' => '' ),
			array( '1' => 'nope@example.com', '1.2' => 'nope@example.com' ),
			array(),
			$field
		);
		$this->assertFalse( $res_confirm['is_valid'] );

		$res_allowed = $gf->validate_field( array( 'is_valid' => true, 'message' => '' ), 'ok@clean.com', array(), $field );
		$this->assertTrue( $res_allowed['is_valid'] );
	}

	public function test_ninja_forms_blocks_matching_email(): void {
		$nf   = new Ninja_Forms( $this->manager );
		$data = array(
			'fields' => array(
				array( 'id' => 12, 'value' => 'test@blocked.org' ),
			),
		);

		$out = $nf->validate_submission( $data );
		$this->assertArrayHasKey( 12, $out['errors']['fields'] );
	}

	public function test_fluent_forms_blocks_matching_email(): void {
		$ff    = new Fluent_Forms( $this->manager );
		$error = $ff->validate_email( '', array( 'name' => 'email' ), array( 'email' => 'nope@example.com' ), array(), (object) array() );
		$this->assertNotEmpty( $error );

		$clean = $ff->validate_email( '', array( 'name' => 'email' ), array( 'email' => 'ok@clean.com' ), array(), (object) array() );
		$this->assertSame( '', $clean );
	}

	public function test_formidable_forms_blocks_matching_email(): void {
		$frm    = new Formidable_Forms( $this->manager );
		$field  = (object) array( 'id' => 42, 'type' => 'email' );
		$errors = $frm->validate_field( array(), $field, 'user@blocked.org' );

		$this->assertArrayHasKey( 'field42', $errors );
	}

	public function test_wp_registration_blocks_matching_email(): void {
		$reg    = new WP_Registration( $this->manager );
		$errors = $reg->validate_registration( new WP_Error(), 'newuser', 'user@blocked.org' );

		$this->assertSame( 'advfb_blocked_email', $errors->get_error_code() );
	}
}
