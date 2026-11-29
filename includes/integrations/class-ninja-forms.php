<?php
/**
 * Ninja Forms integration.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\Integrations;

use AdvancedFormBlocker\Blocklist_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks matching email submissions in Ninja Forms.
 *
 * @since 2.0.0
 */
class Ninja_Forms implements Integration_Interface {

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
		return 'ninja_forms';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Ninja Forms', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Validates submitted email values on Ninja Forms submissions.', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available() {
		return class_exists( 'Ninja_Forms' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_filter( 'ninja_forms_submit_data', array( $this, 'validate_submission' ) );
	}

	/**
	 * Validates email fields within Ninja Forms submission payload.
	 *
	 * @since 2.0.0
	 *
	 * @param array $form_data Ninja Forms submission data array.
	 * @return array Modified form data with any field errors attached.
	 */
	public function validate_submission( $form_data ) {
		if ( ! is_array( $form_data ) || empty( $form_data['fields'] ) || ! is_array( $form_data['fields'] ) ) {
			return $form_data;
		}

		foreach ( $form_data['fields'] as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['id'], $field['value'] ) || ! is_string( $field['value'] ) ) {
				continue;
			}

			$value = trim( $field['value'] );
			if ( '' === $value || false === strpos( $value, '@' ) || ! is_email( $value ) ) {
				continue;
			}

			$check = $this->blocklist_manager->check_email( $value, $this->get_slug() );
			if ( ! empty( $check['blocked'] ) ) {
				$reason  = isset( $check['reason'] ) ? (string) $check['reason'] : 'email';
				$rule    = isset( $check['matched_rule'] ) ? (string) $check['matched_rule'] : '';
				$message = $this->blocklist_manager->get_blocked_message( $reason, $value, $this->get_slug() );

				$form_data['errors']['fields'][ $field['id'] ] = $message;
				$this->blocklist_manager->record_blocked_event( $this->get_slug(), $reason, $rule, $value );
			}
		}

		return $form_data;
	}
}
