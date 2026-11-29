<?php
/**
 * Plugin Name:       Advanced Form Blocker
 * Plugin URI:        https://advancedformblocker.com
 * Description:       Block unwanted form submissions by email address, domain, subdomain, or wildcard across popular WordPress form plugins, with a secure REST API for CRM syncing.
 * Version:           2.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Andrew Donnan
 * Author URI:        https://andrewdonnan.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       advanced-form-blocker
 *
 * @package AdvancedFormBlocker
 */

defined( 'ABSPATH' ) || exit;

define( 'ADVFB_VERSION', '2.0.0' );
define( 'ADVFB_DB_VERSION', '2.0.0' );
define( 'ADVFB_PLUGIN_FILE', __FILE__ );
define( 'ADVFB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ADVFB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ADVFB_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once ADVFB_PLUGIN_DIR . 'includes/class-blocklist-manager.php';
require_once ADVFB_PLUGIN_DIR . 'includes/class-migrator.php';
require_once ADVFB_PLUGIN_DIR . 'includes/integrations/interface-integration.php';
require_once ADVFB_PLUGIN_DIR . 'includes/integrations/class-gravity-forms.php';
require_once ADVFB_PLUGIN_DIR . 'includes/integrations/class-contact-form-7.php';
require_once ADVFB_PLUGIN_DIR . 'includes/integrations/class-wpforms.php';
require_once ADVFB_PLUGIN_DIR . 'includes/integrations/class-ninja-forms.php';
require_once ADVFB_PLUGIN_DIR . 'includes/integrations/class-fluent-forms.php';
require_once ADVFB_PLUGIN_DIR . 'includes/integrations/class-formidable-forms.php';
require_once ADVFB_PLUGIN_DIR . 'includes/integrations/class-wp-registration.php';
require_once ADVFB_PLUGIN_DIR . 'includes/integrations/class-wp-comments.php';
require_once ADVFB_PLUGIN_DIR . 'includes/api/class-rest-controller.php';
require_once ADVFB_PLUGIN_DIR . 'includes/admin/class-admin-settings.php';
require_once ADVFB_PLUGIN_DIR . 'includes/class-plugin.php';

/**
 * Returns the main Advanced Form Blocker plugin instance.
 *
 * @since 2.0.0
 *
 * @return \AdvancedFormBlocker\Plugin
 */
function advfb_plugin() {
	return \AdvancedFormBlocker\Plugin::instance();
}

/**
 * Runs plugin activation tasks.
 *
 * @since 2.0.0
 *
 * @return void
 */
function advfb_activate_plugin() {
	\AdvancedFormBlocker\Migrator::maybe_migrate();
	\AdvancedFormBlocker\Plugin::activate();
}
register_activation_hook( __FILE__, 'advfb_activate_plugin' );

/**
 * Runs plugin deactivation cleanup.
 *
 * @since 2.0.0
 *
 * @return void
 */
function advfb_deactivate_plugin() {
	\AdvancedFormBlocker\Plugin::deactivate();
}
register_deactivation_hook( __FILE__, 'advfb_deactivate_plugin' );

/**
 * Initializes the plugin after all plugins are loaded.
 *
 * @since 2.0.0
 *
 * @return void
 */
function advfb_init_plugin() {
	advfb_plugin()->init();
}
add_action( 'plugins_loaded', 'advfb_init_plugin', 20 );
