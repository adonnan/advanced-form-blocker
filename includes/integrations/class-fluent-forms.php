<?php
/**
 * Fluent Forms integration.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\Integrations;

use AdvancedFormBlocker\Blocklist_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks matching email submissions in Fluent Forms.
 *
 * @since 2.0.0
 */
class Fluent_Forms implements Integration_Interface {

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
		return 'fluent_forms';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Fluent Forms', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Validates email input fields on Fluent Forms submissions.', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available() {
		return defined( 'FLUENTFORM' ) || defined( 'FLUENTFORM_VERSION' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_filter( 'fluentform/validate_input_item_input_email', array( $this, 'validate_email' ), 10, 5 );
	}

	/**
	 * Validates a Fluent Forms email input item.
	 *
	 * @since 2.0.0
	 *
	 * @param string|array $error_message Existing validation error message (if any).
	 * @param array        $field         Field configuration array.
	 * @param array        $form_data     Submitted form values.
	 * @param array        $fields        All form fields.
	 * @param object       $form          Fluent Forms form object.
	 * @return string|array Validation error message or original value.
	 */
	public function validate_email( $error_message, $field, $form_data, $fields, $form ) {
		if ( ! empty( $error_message ) || ! is_array( $field ) || empty( $field['name'] ) || ! is_array( $form_data ) ) {
			return $error_message;
		}

		$field_name = $field['name'];
		if ( empty( $form_data[ $field_name ] ) || ! is_string( $form_data[ $field_name ] ) ) {
			return $error_message;
		}

		$email = trim( $form_data[ $field_name ] );
		$check = $this->blocklist_manager->check_email( $email, $this->get_slug() );

		if ( ! empty( $check['blocked'] ) ) {
			$reason = isset( $check['reason'] ) ? (string) $check['reason'] : 'email';
			$rule   = isset( $check['matched_rule'] ) ? (string) $check['matched_rule'] : '';

			$this->blocklist_manager->record_blocked_event( $this->get_slug(), $reason, $rule, $email );

			return $this->blocklist_manager->get_blocked_message( $reason, $email, $this->get_slug() );
		}

		return $error_message;
	}
}
