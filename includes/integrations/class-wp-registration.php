<?php
/**
 * WordPress Core user registration integration.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\Integrations;

use AdvancedFormBlocker\Blocklist_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks matching email addresses from registering new WordPress user accounts.
 *
 * @since 2.0.0
 */
class WP_Registration implements Integration_Interface {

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
		return 'wp_registration';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'WordPress User Registration', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Optional: Prevents blocked emails and domains from creating new WordPress user accounts.', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available() {
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_filter( 'registration_errors', array( $this, 'validate_registration' ), 10, 3 );
	}

	/**
	 * Validates registration email against the blocklist.
	 *
	 * @since 2.0.0
	 *
	 * @param \WP_Error $errors               Existing registration errors.
	 * @param string    $sanitized_user_login Username.
	 * @param string    $user_email           Submitted email address.
	 * @return \WP_Error Modified errors object.
	 */
	public function validate_registration( $errors, $sanitized_user_login, $user_email ) {
		if ( ! is_string( $user_email ) || '' === trim( $user_email ) ) {
			return $errors;
		}

		$check = $this->blocklist_manager->check_email( $user_email, $this->get_slug() );
		if ( ! empty( $check['blocked'] ) && $errors instanceof \WP_Error ) {
			$reason  = isset( $check['reason'] ) ? (string) $check['reason'] : 'email';
			$rule    = isset( $check['matched_rule'] ) ? (string) $check['matched_rule'] : '';
			$message = $this->blocklist_manager->get_blocked_message( $reason, $user_email, $this->get_slug() );

			$errors->add( 'advfb_blocked_email', $message );
			$this->blocklist_manager->record_blocked_event( $this->get_slug(), $reason, $rule, $user_email );
		}

		return $errors;
	}
}
