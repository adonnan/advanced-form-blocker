<?php
/**
 * Formidable Forms integration.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\Integrations;

use AdvancedFormBlocker\Blocklist_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks matching email submissions in Formidable Forms.
 *
 * @since 2.0.0
 */
class Formidable_Forms implements Integration_Interface {

	/**
	 * Blocklist manager instance.
	 *
	 * @var Blocklist_Manager
	 */
	private $blocklist_manager;

	/**
	 * Constructor.
	 *
	 * @since 2.0.0
	 *
	 * @param Blocklist_Manager $blocklist_manager Blocklist manager.
	 */
	public function __construct( Blocklist_Manager $blocklist_manager ) {
		$this->blocklist_manager = $blocklist_manager;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'formidable_forms';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Formidable Forms', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Validates email fields on Formidable Forms submissions.', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available() {
		return class_exists( 'FrmAppHelper' ) || class_exists( 'FrmHooksController' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_filter( 'frm_validate_field_entry', array( $this, 'validate_field' ), 10, 3 );
	}

	/**
	 * Validates a Formidable Forms email field entry.
	 *
	 * @since 2.0.0
	 *
	 * @param array  $errors       Existing field errors.
	 * @param object $posted_field Field object.
	 * @param mixed  $posted_value Submitted field value.
	 * @return array Modified errors array.
	 */
	public function validate_field( $errors, $posted_field, $posted_value ) {
		if ( ! is_object( $posted_field ) || ! isset( $posted_field->type, $posted_field->id ) || 'email' !== $posted_field->type ) {
			return $errors;
		}

		if ( ! is_string( $posted_value ) || '' === trim( $posted_value ) ) {
			return $errors;
		}

		$email = trim( $posted_value );
		$check = $this->blocklist_manager->check_email( $email, $this->get_slug() );

		if ( ! empty( $check['blocked'] ) ) {
			$reason                                = isset( $check['reason'] ) ? (string) $check['reason'] : 'email';
			$rule                                  = isset( $check['matched_rule'] ) ? (string) $check['matched_rule'] : '';
			$errors[ 'field' . $posted_field->id ] = $this->blocklist_manager->get_blocked_message( $reason, $email, $this->get_slug() );

			$this->blocklist_manager->record_blocked_event( $this->get_slug(), $reason, $rule, $email );
		}

		return $errors;
	}
}
