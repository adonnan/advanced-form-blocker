<?php
/**
 * Contract for form plugin integrations.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Interface implemented by every form integration.
 *
 * @since 2.0.0
 */
interface Integration_Interface {

	/**
	 * Returns the unique slug for this integration.
	 *
	 * @since 2.0.0
	 *
	 * @return string
	 */
	public function get_slug();

	/**
	 * Returns the human-readable name for this integration.
	 *
	 * @since 2.0.0
	 *
	 * @return string
	 */
	public function get_name();

	/**
	 * Returns a short description for the admin integrations screen.
	 *
	 * @since 2.0.0
	 *
	 * @return string
	 */
	public function get_description();

	/**
	 * Returns true if the target plugin or feature is active on this site.
	 *
	 * @since 2.0.0
	 *
	 * @return bool
	 */
	public function is_available();

	/**
	 * Registers WordPress hooks for this integration.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function register();
}
