<?php
/**
 * WordPress Core comments integration.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\Integrations;

use AdvancedFormBlocker\Blocklist_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks comments submitted with a blocked email address or domain.
 *
 * @since 2.0.0
 */
class WP_Comments implements Integration_Interface {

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
		return 'wp_comments';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'WordPress Comments', 'advanced-form-blocker' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Optional: Rejects WordPress comments submitted using blocked emails or domains.', 'advanced-form-blocker' );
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
		add_filter( 'preprocess_comment', array( $this, 'validate_comment' ) );
	}

	/**
	 * Checks comment author email before the comment is saved.
	 *
	 * @since 2.0.0
	 *
	 * @param array $commentdata Comment data array.
	 * @return array Unmodified comment data if allowed.
	 */
	public function validate_comment( $commentdata ) {
		if ( ! is_array( $commentdata ) || empty( $commentdata['comment_author_email'] ) || ! is_string( $commentdata['comment_author_email'] ) ) {
			return $commentdata;
		}

		$email = trim( $commentdata['comment_author_email'] );
		$check = $this->blocklist_manager->check_email( $email, $this->get_slug() );

		if ( ! empty( $check['blocked'] ) ) {
			$reason  = isset( $check['reason'] ) ? (string) $check['reason'] : 'email';
			$rule    = isset( $check['matched_rule'] ) ? (string) $check['matched_rule'] : '';
			$message = $this->blocklist_manager->get_blocked_message( $reason, $email, $this->get_slug() );

			$this->blocklist_manager->record_blocked_event( $this->get_slug(), $reason, $rule, $email );

			wp_die(
				esc_html( $message ),
				esc_html__( 'Comment Submission Blocked', 'advanced-form-blocker' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		return $commentdata;
	}
}
