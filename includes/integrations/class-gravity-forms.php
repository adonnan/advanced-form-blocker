<?php
/**
 * Gravity Forms integration.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\Integrations;

use AdvancedFormBlocker\Blocklist_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks matching email submissions in Gravity Forms.
 *
 * @since 2.0.0
 */
class Gravity_Forms implements Integration_Interface {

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
		return 'gravity_forms';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Gravity Forms', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Validates email fields (including email confirmation fields) on Gravity Forms submissions.', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available() {
		return class_exists( 'GFCommon' ) || class_exists( 'GFForms' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_filter( 'gform_field_validation', array( $this, 'validate_field' ), 10, 4 );
	}

	/**
	 * Validates a Gravity Forms email field against the blocklist.
	 *
	 * @since 2.0.0
	 *
	 * @param array  $result Validation result array ('is_valid', 'message').
	 * @param mixed  $value  Submitted field value (string or array when confirmation is enabled).
	 * @param array  $form   Current form object array.
	 * @param object $field  Current GF_Field object.
	 * @return array Modified validation result.
	 */
	public function validate_field( $result, $value, $form, $field ) {
		if ( empty( $result['is_valid'] ) || ! is_object( $field ) ) {
			return $result;
		}

		$is_email_field = (
			( isset( $field->type ) && 'email' === $field->type ) ||
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Gravity Forms GF_Field::$inputType property.
			( isset( $field->inputType ) && 'email' === $field->inputType )
		);

		if ( ! $is_email_field ) {
			return $result;
		}

		$email = '';
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( is_string( $item ) && '' !== trim( $item ) ) {
					$email = trim( $item );
					break;
				}
			}
		} elseif ( is_string( $value ) ) {
			$email = trim( $value );
		}

		if ( '' === $email ) {
			return $result;
		}

		$check = $this->blocklist_manager->check_email( $email, $this->get_slug() );
		if ( ! empty( $check['blocked'] ) ) {
			$reason             = isset( $check['reason'] ) ? (string) $check['reason'] : 'email';
			$rule               = isset( $check['matched_rule'] ) ? (string) $check['matched_rule'] : '';
			$result['is_valid'] = false;
			$result['message']  = $this->blocklist_manager->get_blocked_message( $reason, $email, $this->get_slug() );

			$this->blocklist_manager->record_blocked_event( $this->get_slug(), $reason, $rule, $email );
		}

		return $result;
	}
}
