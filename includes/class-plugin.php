<?php
/**
 * Main plugin orchestrator and public developer API.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker;

use AdvancedFormBlocker\Admin\Admin_Settings;
use AdvancedFormBlocker\API\REST_Controller;
use AdvancedFormBlocker\Integrations\Contact_Form_7;
use AdvancedFormBlocker\Integrations\Fluent_Forms;
use AdvancedFormBlocker\Integrations\Formidable_Forms;
use AdvancedFormBlocker\Integrations\Gravity_Forms;
use AdvancedFormBlocker\Integrations\Integration_Interface;
use AdvancedFormBlocker\Integrations\Ninja_Forms;
use AdvancedFormBlocker\Integrations\WP_Comments;
use AdvancedFormBlocker\Integrations\WP_Registration;
use AdvancedFormBlocker\Integrations\WPForms;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates plugin initialization, form integrations, REST API, and admin settings.
 *
 * @since 2.0.0
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Blocklist manager instance.
	 *
	 * @var Blocklist_Manager|null
	 */
	private $blocklist_manager = null;

	/**
	 * Registered form integrations keyed by slug.
	 *
	 * @var array<string, Integration_Interface>
	 */
	private $integrations = array();

	/**
	 * Whether init() has already run.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Returns the singleton plugin instance.
	 *
	 * @since 2.0.0
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Runs plugin activation tasks.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public static function activate() {
		$manager = new Blocklist_Manager();

		if ( '' === $manager->get_api_key() ) {
			$manager->regenerate_api_key();
		}

		if ( false === get_option( Blocklist_Manager::OPTION_SETTINGS, false ) ) {
			update_option( Blocklist_Manager::OPTION_SETTINGS, Blocklist_Manager::get_default_settings() );
		}

		if ( false === get_option( Blocklist_Manager::OPTION_BLOCKLIST, false ) ) {
			update_option(
				Blocklist_Manager::OPTION_BLOCKLIST,
				array(
					'domains' => array(),
					'emails'  => array(),
				),
				false
			);
		}
	}

	/**
	 * Runs plugin deactivation cleanup.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public static function deactivate() {
		delete_transient( Blocklist_Manager::TRANSIENT_KEY );
		delete_transient( 'afb_parsed_blocklist_data' );
	}

	/**
	 * Initializes all plugin components.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function init() {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		Migrator::maybe_migrate();

		$this->blocklist_manager = new Blocklist_Manager();
		$this->register_integrations();

		new REST_Controller( $this->blocklist_manager );

		if ( is_admin() ) {
			new Admin_Settings( $this->blocklist_manager, $this->integrations );
			add_filter( 'plugin_action_links_' . ADVFB_PLUGIN_BASENAME, array( $this, 'add_action_links' ) );
		}

		/**
		 * Fires after Advanced Form Blocker has finished initializing.
		 *
		 * @since 2.0.0
		 *
		 * @param Plugin $plugin Main plugin instance.
		 */
		do_action( 'advfb_loaded', $this );
	}

	/**
	 * Returns the Blocklist_Manager instance.
	 *
	 * @since 2.0.0
	 *
	 * @return Blocklist_Manager
	 */
	public function get_blocklist_manager() {
		if ( null === $this->blocklist_manager ) {
			$this->blocklist_manager = new Blocklist_Manager();
		}

		return $this->blocklist_manager;
	}

	/**
	 * Returns all registered form integrations.
	 *
	 * @since 2.0.0
	 *
	 * @return array<string, Integration_Interface>
	 */
	public function get_integrations() {
		return $this->integrations;
	}

	/**
	 * Public helper for developers to check an email address against the blocklist.
	 *
	 * @since 2.0.0
	 *
	 * @param string $email_address Email address to check.
	 * @param string $context       Optional context slug.
	 * @return array{blocked: bool, reason: string|null, matched_rule: string|null}
	 */
	public function check_email( $email_address, $context = 'custom' ) {
		return $this->get_blocklist_manager()->check_email( $email_address, $context );
	}

	/**
	 * Adds a Settings link to the Plugins screen.
	 *
	 * @since 2.0.0
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Modified links.
	 */
	public function add_action_links( $links ) {
		$settings_url  = admin_url( 'options-general.php?page=' . Admin_Settings::PAGE_SLUG );
		$settings_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( $settings_url ),
			esc_html__( 'Settings', 'advanced-form-blocker' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Instantiates and registers active, enabled form integrations.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	private function register_integrations() {
		$default_integrations = array(
			new Gravity_Forms( $this->blocklist_manager ),
			new Contact_Form_7( $this->blocklist_manager ),
			new WPForms( $this->blocklist_manager ),
			new Ninja_Forms( $this->blocklist_manager ),
			new Fluent_Forms( $this->blocklist_manager ),
			new Formidable_Forms( $this->blocklist_manager ),
			new WP_Registration( $this->blocklist_manager ),
			new WP_Comments( $this->blocklist_manager ),
		);

		/**
		 * Filters the list of form integrations registered by Advanced Form Blocker.
		 *
		 * @since 2.0.0
		 *
		 * @param Integration_Interface[] $default_integrations Array of integration instances.
		 * @param Blocklist_Manager       $blocklist_manager    Blocklist manager instance.
		 */
		$integrations = apply_filters( 'advfb_integrations', $default_integrations, $this->blocklist_manager );

		if ( ! is_array( $integrations ) ) {
			return;
		}

		foreach ( $integrations as $integration ) {
			if ( ! ( $integration instanceof Integration_Interface ) ) {
				continue;
			}

			$slug                        = $integration->get_slug();
			$this->integrations[ $slug ] = $integration;

			if ( $integration->is_available() && $this->blocklist_manager->is_integration_enabled( $slug ) ) {
				$integration->register();
			}
		}
	}
}
