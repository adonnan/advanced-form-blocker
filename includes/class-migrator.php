<?php
/**
 * One-time automatic migration from v1.x (afb_* options & uploads JSON) to v2.0.0.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker;

defined( 'ABSPATH' ) || exit;

/**
 * Handles seamless upgrades from Advanced Form Blocker 1.x to 2.0.0.
 *
 * @since 2.0.0
 */
class Migrator {

	/**
	 * Option key tracking the current migrated database version.
	 *
	 * @var string
	 */
	const OPTION_DB_VERSION = 'advfb_db_version';

	/**
	 * Runs pending migrations if the stored database version is older than current.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public static function maybe_migrate() {
		$current_version = get_option( self::OPTION_DB_VERSION, '' );

		if ( is_string( $current_version ) && version_compare( $current_version, ADVFB_DB_VERSION, '>=' ) ) {
			return;
		}

		self::migrate_from_v1();

		update_option( self::OPTION_DB_VERSION, ADVFB_DB_VERSION );
	}

	/**
	 * Migrates legacy v1.0.0 options and uploads/advanced-form-blocker/blocklist.json.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	private static function migrate_from_v1() {
		$legacy_api_key    = get_option( 'afb_api_key', false );
		$legacy_enable_api = get_option( 'afb_enable_api', false );
		$legacy_email_msg  = get_option( 'afb_blocked_email_message', false );
		$legacy_domain_msg = get_option( 'afb_blocked_domain_message', false );

		$has_legacy_options = ( false !== $legacy_api_key || false !== $legacy_enable_api || false !== $legacy_email_msg || false !== $legacy_domain_msg );

		$manager = new Blocklist_Manager();

		// Migrate API key if new key is not already set.
		if ( is_string( $legacy_api_key ) && '' !== $legacy_api_key && '' === $manager->get_api_key() ) {
			update_option( Blocklist_Manager::OPTION_API_KEY, sanitize_text_field( $legacy_api_key ), false );
		}

		// Migrate settings if legacy options exist and new settings option has not been created yet.
		if ( $has_legacy_options && false === get_option( Blocklist_Manager::OPTION_SETTINGS, false ) ) {
			$settings = Blocklist_Manager::get_default_settings();

			if ( is_string( $legacy_email_msg ) && '' !== trim( $legacy_email_msg ) ) {
				$settings['blocked_email_message'] = sanitize_text_field( $legacy_email_msg );
			}

			if ( is_string( $legacy_domain_msg ) && '' !== trim( $legacy_domain_msg ) ) {
				$settings['blocked_domain_message'] = sanitize_text_field( $legacy_domain_msg );
			}

			if ( false !== $legacy_enable_api ) {
				$api_enabled            = ! empty( $legacy_enable_api );
				$settings['enable_api'] = $api_enabled;
				// Preserve ?key= compatibility for upgraded sites that already had the v1 API enabled.
				$settings['allow_query_key_auth'] = $api_enabled;
			}

			$manager->update_settings( $settings );
		}

		// Migrate legacy blocklist.json from wp-content/uploads/advanced-form-blocker/.
		if ( false === get_option( Blocklist_Manager::OPTION_BLOCKLIST, false ) ) {
			$upload_dir = wp_upload_dir();
			if ( isset( $upload_dir['basedir'] ) && is_string( $upload_dir['basedir'] ) ) {
				$legacy_json_path = trailingslashit( $upload_dir['basedir'] ) . 'advanced-form-blocker/blocklist.json';
				if ( file_exists( $legacy_json_path ) ) {
					$raw_json = $manager->read_local_file( $legacy_json_path );
					if ( is_string( $raw_json ) && '' !== trim( $raw_json ) ) {
						$manager->import_json_string( $raw_json, 'replace' );
					}
				}
			}
		}

		// Clear legacy transient.
		delete_transient( 'afb_parsed_blocklist_data' );
	}
}
