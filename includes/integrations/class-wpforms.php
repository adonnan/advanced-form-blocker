<?php
/**
 * WPForms integration.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\Integrations;

use AdvancedFormBlocker\Blocklist_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks matching email submissions in WPForms (Lite & Pro).
 *
 * @since 2.0.0
 */
class WPForms implements Integration_Interface {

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
		return 'wpforms';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'WPForms', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Validates email fields on WPForms Lite and WPForms Pro submissions.', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available() {
		return function_exists( 'wpforms' ) || class_exists( 'WPForms' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_action( 'wpforms_process_validate_email', array( $this, 'validate_email' ), 10, 3 );
	}

	/**
	 * Validates a WPForms email field against the blocklist.
	 *
	 * @since 2.0.0
	 *
	 * @param int|string $field_id     Field ID.
	 * @param mixed      $field_submit Submitted field value (string or array with 'primary').
	 * @param array      $form_data    Form settings and metadata.
	 * @return void
	 */
	public function validate_email( $field_id, $field_submit, $form_data ) {
		if ( ! function_exists( 'wpforms' ) || empty( $form_data['id'] ) ) {
			return;
		}

		$email = '';
		if ( is_array( $field_submit ) && isset( $field_submit['primary'] ) && is_string( $field_submit['primary'] ) ) {
			$email = trim( $field_submit['primary'] );
		} elseif ( is_string( $field_submit ) ) {
			$email = trim( $field_submit );
		}

		if ( '' === $email ) {
			return;
		}

		$check = $this->blocklist_manager->check_email( $email, $this->get_slug() );
		if ( ! empty( $check['blocked'] ) ) {
			$reason  = isset( $check['reason'] ) ? (string) $check['reason'] : 'email';
			$rule    = isset( $check['matched_rule'] ) ? (string) $check['matched_rule'] : '';
			$message = $this->blocklist_manager->get_blocked_message( $reason, $email, $this->get_slug() );

			$wpforms_instance = wpforms();
			if ( is_object( $wpforms_instance ) && isset( $wpforms_instance->process ) ) {
				$wpforms_instance->process->errors[ $form_data['id'] ][ $field_id ] = $message;
			}

			$this->blocklist_manager->record_blocked_event( $this->get_slug(), $reason, $rule, $email );
		}
	}
}
