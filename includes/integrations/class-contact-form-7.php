<?php
/**
 * Contact Form 7 integration.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\Integrations;

use AdvancedFormBlocker\Blocklist_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks matching email submissions in Contact Form 7.
 *
 * @since 2.0.0
 */
class Contact_Form_7 implements Integration_Interface {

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
		return 'contact_form_7';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Contact Form 7', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Validates email and required email fields on Contact Form 7 submissions.', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available() {
		return defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_filter( 'wpcf7_validate_email', array( $this, 'validate_email' ), 20, 2 );
		add_filter( 'wpcf7_validate_email*', array( $this, 'validate_email' ), 20, 2 );
	}

	/**
	 * Validates a Contact Form 7 email tag.
	 *
	 * @since 2.0.0
	 *
	 * @param object $result WPCF7_Validation object.
	 * @param object $tag    WPCF7_FormTag object.
	 * @return object Modified validation object.
	 */
	public function validate_email( $result, $tag ) {
		if ( ! is_object( $tag ) || empty( $tag->name ) || ! class_exists( 'WPCF7_Submission' ) ) {
			return $result;
		}

		$submission = \WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			return $result;
		}

		$email = $submission->get_posted_data( $tag->name );
		if ( is_array( $email ) ) {
			$email = reset( $email );
		}

		if ( ! is_string( $email ) || '' === trim( $email ) ) {
			return $result;
		}

		$check = $this->blocklist_manager->check_email( $email, $this->get_slug() );
		if ( ! empty( $check['blocked'] ) && is_object( $result ) && method_exists( $result, 'invalidate' ) ) {
			$reason  = isset( $check['reason'] ) ? (string) $check['reason'] : 'email';
			$rule    = isset( $check['matched_rule'] ) ? (string) $check['matched_rule'] : '';
			$message = $this->blocklist_manager->get_blocked_message( $reason, $email, $this->get_slug() );

			$result->invalidate( $tag, $message );
			$this->blocklist_manager->record_blocked_event( $this->get_slug(), $reason, $rule, $email );
		}

		return $result;
	}
}
