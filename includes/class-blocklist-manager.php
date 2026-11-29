<?php
/**
 * Blocklist storage, matching engine, settings, import/export, and privacy-safe logging.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the blocklist, plugin settings, matching logic, and JSON import/export.
 *
 * @since 2.0.0
 */
class Blocklist_Manager {

	/**
	 * Option name for stored blocklist data.
	 *
	 * @var string
	 */
	const OPTION_BLOCKLIST = 'advfb_blocklist';

	/**
	 * Option name for consolidated plugin settings.
	 *
	 * @var string
	 */
	const OPTION_SETTINGS = 'advfb_settings';

	/**
	 * Option name for the REST API key.
	 *
	 * @var string
	 */
	const OPTION_API_KEY = 'advfb_api_key';

	/**
	 * Option name for lightweight aggregate block counters.
	 *
	 * @var string
	 */
	const OPTION_STATS = 'advfb_stats';

	/**
	 * Option name for optional recent block log entries.
	 *
	 * @var string
	 */
	const OPTION_LOG = 'advfb_block_log';

	/**
	 * Transient key for cached parsed blocklist data.
	 *
	 * @var string
	 */
	const TRANSIENT_KEY = 'advfb_blocklist_cache';

	/**
	 * Maximum allowed JSON upload size in bytes (2 MB).
	 *
	 * @var int
	 */
	const MAX_UPLOAD_BYTES = 2097152;

	/**
	 * Maximum number of log entries retained.
	 *
	 * @var int
	 */
	const MAX_LOG_ENTRIES = 50;

	/**
	 * Request-level cache of the normalized blocklist.
	 *
	 * @var array|null
	 */
	private $blocklist_cache = null;

	/**
	 * Request-level cache of merged settings.
	 *
	 * @var array|null
	 */
	private $settings_cache = null;

	/**
	 * Returns default plugin settings.
	 *
	 * Default message strings are stored empty here so translation functions are
	 * never invoked before the `init` hook (WordPress 6.7+ compliance).
	 *
	 * @since 2.0.0
	 *
	 * @return array Default settings array.
	 */
	public static function get_default_settings() {
		return array(
			'blocked_email_message'  => '',
			'blocked_domain_message' => '',
			'match_subdomains'       => true,
			'enable_api'             => false,
			'allow_query_key_auth'   => false,
			'enable_logging'         => false,
			'integrations'           => array(
				'gravity_forms'    => true,
				'contact_form_7'   => true,
				'wpforms'          => true,
				'ninja_forms'      => true,
				'fluent_forms'     => true,
				'formidable_forms' => true,
				'wp_registration'  => false,
				'wp_comments'      => false,
			),
		);
	}

	/**
	 * Returns the translated default validation message for a given block reason.
	 *
	 * Must only be called on or after the `init` hook.
	 *
	 * @since 2.0.0
	 *
	 * @param string $reason Block reason ('email' or 'domain').
	 * @return string Default message string.
	 */
	public static function get_default_message( $reason ) {
		if ( 'domain' === $reason ) {
			return __( 'Submissions from this email domain are not allowed.', 'advanced-form-blocker' );
		}

		return __( 'This email address is not allowed for submission.', 'advanced-form-blocker' );
	}

	/**
	 * Returns merged plugin settings.
	 *
	 * @since 2.0.0
	 *
	 * @param bool $force_refresh Skip request cache when true.
	 * @return array Plugin settings.
	 */
	public function get_settings( $force_refresh = false ) {
		if ( ! $force_refresh && null !== $this->settings_cache ) {
			return $this->settings_cache;
		}

		$defaults = self::get_default_settings();
		$stored   = get_option( self::OPTION_SETTINGS, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$merged = wp_parse_args( $stored, $defaults );

		$stored_integrations    = isset( $stored['integrations'] ) && is_array( $stored['integrations'] ) ? $stored['integrations'] : array();
		$merged['integrations'] = wp_parse_args( $stored_integrations, $defaults['integrations'] );

		$this->settings_cache = $merged;

		return $this->settings_cache;
	}

	/**
	 * Retrieves a single setting value.
	 *
	 * @since 2.0.0
	 *
	 * @param string $key           Setting key.
	 * @param mixed  $default_value Fallback value if key does not exist.
	 * @return mixed Setting value.
	 */
	public function get_setting( $key, $default_value = null ) {
		$settings = $this->get_settings();

		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default_value;
	}

	/**
	 * Checks whether a given form integration is enabled in settings.
	 *
	 * @since 2.0.0
	 *
	 * @param string $slug Integration slug.
	 * @return bool True if enabled.
	 */
	public function is_integration_enabled( $slug ) {
		$settings     = $this->get_settings();
		$integrations = isset( $settings['integrations'] ) && is_array( $settings['integrations'] ) ? $settings['integrations'] : array();

		return ! empty( $integrations[ $slug ] );
	}

	/**
	 * Sanitizes and persists plugin settings.
	 *
	 * @since 2.0.0
	 *
	 * @param array $raw_input Raw submitted settings array.
	 * @return array Sanitized settings array.
	 */
	public function sanitize_settings( $raw_input ) {
		$defaults = self::get_default_settings();
		$current  = $this->get_settings( true );

		if ( ! is_array( $raw_input ) ) {
			return $current;
		}

		$section = isset( $raw_input['_section'] ) ? sanitize_key( $raw_input['_section'] ) : 'all';
		$clean   = $current;

		if ( 'all' === $section || 'messages' === $section || 'integrations' === $section ) {
			if ( isset( $raw_input['blocked_email_message'] ) ) {
				$email_msg                      = sanitize_text_field( $raw_input['blocked_email_message'] );
				$clean['blocked_email_message'] = '' !== $email_msg ? $email_msg : $defaults['blocked_email_message'];
			}

			if ( isset( $raw_input['blocked_domain_message'] ) ) {
				$domain_msg                      = sanitize_text_field( $raw_input['blocked_domain_message'] );
				$clean['blocked_domain_message'] = '' !== $domain_msg ? $domain_msg : $defaults['blocked_domain_message'];
			}

			if ( 'all' === $section || 'integrations' === $section ) {
				$clean['match_subdomains'] = ! empty( $raw_input['match_subdomains'] );
				$clean['enable_logging']   = ! empty( $raw_input['enable_logging'] );

				$submitted_integrations = isset( $raw_input['integrations'] ) && is_array( $raw_input['integrations'] ) ? $raw_input['integrations'] : array();
				$clean_integrations     = array();

				foreach ( array_keys( $defaults['integrations'] ) as $slug ) {
					$clean_integrations[ $slug ] = ! empty( $submitted_integrations[ $slug ] );
				}

				$clean['integrations'] = $clean_integrations;
			}
		}

		if ( 'all' === $section || 'api' === $section ) {
			$clean['enable_api']           = ! empty( $raw_input['enable_api'] );
			$clean['allow_query_key_auth'] = ! empty( $raw_input['allow_query_key_auth'] );
		}

		$this->settings_cache = $clean;

		return $clean;
	}

	/**
	 * Updates plugin settings in the database.
	 *
	 * @since 2.0.0
	 *
	 * @param array $settings Settings array to save.
	 * @return bool True if option value changed.
	 */
	public function update_settings( array $settings ) {
		$this->settings_cache = null;

		return update_option( self::OPTION_SETTINGS, $settings );
	}

	/**
	 * Returns the current REST API key.
	 *
	 * @since 2.0.0
	 *
	 * @return string API key or empty string.
	 */
	public function get_api_key() {
		$key = get_option( self::OPTION_API_KEY, '' );

		return is_string( $key ) ? $key : '';
	}

	/**
	 * Generates and stores a new cryptographically strong API key.
	 *
	 * @since 2.0.0
	 *
	 * @return string Newly generated API key.
	 */
	public function regenerate_api_key() {
		$new_key = wp_generate_password( 48, false, false );
		update_option( self::OPTION_API_KEY, $new_key, false );

		return $new_key;
	}

	/**
	 * Loads the normalized blocklist from cache or the database.
	 *
	 * @since 2.0.0
	 *
	 * @param bool $force_refresh Bypass request and transient cache when true.
	 * @return array{domains: string[], emails: string[]} Normalized blocklist.
	 */
	public function get_blocklist( $force_refresh = false ) {
		if ( ! $force_refresh && null !== $this->blocklist_cache ) {
			return $this->blocklist_cache;
		}

		if ( ! $force_refresh ) {
			$cached = get_transient( self::TRANSIENT_KEY );
			if ( is_array( $cached ) && isset( $cached['domains'], $cached['emails'] ) ) {
				$this->blocklist_cache = $cached;
				return $this->blocklist_cache;
			}
		}

		$stored = get_option( self::OPTION_BLOCKLIST, array() );
		$raw_d  = ( is_array( $stored ) && isset( $stored['domains'] ) && is_array( $stored['domains'] ) ) ? $stored['domains'] : array();
		$raw_e  = ( is_array( $stored ) && isset( $stored['emails'] ) && is_array( $stored['emails'] ) ) ? $stored['emails'] : array();

		$normalized = array(
			'domains' => $this->normalize_domain_list( $raw_d ),
			'emails'  => $this->normalize_email_list( $raw_e ),
		);

		/**
		 * Filters the blocklist data after it is loaded from storage.
		 *
		 * @since 2.0.0
		 *
		 * @param array{domains: string[], emails: string[]} $normalized Blocklist arrays.
		 */
		$normalized = apply_filters( 'advfb_blocklist_data', $normalized );

		if ( ! is_array( $normalized ) ) {
			$normalized = array(
				'domains' => array(),
				'emails'  => array(),
			);
		}

		$normalized['domains'] = isset( $normalized['domains'] ) && is_array( $normalized['domains'] ) ? array_values( $normalized['domains'] ) : array();
		$normalized['emails']  = isset( $normalized['emails'] ) && is_array( $normalized['emails'] ) ? array_values( $normalized['emails'] ) : array();

		$this->blocklist_cache = $normalized;
		set_transient( self::TRANSIENT_KEY, $normalized, HOUR_IN_SECONDS );

		return $this->blocklist_cache;
	}

	/**
	 * Normalizes, deduplicates, sorts, and saves the blocklist to the database.
	 *
	 * @since 2.0.0
	 *
	 * @param array $domains Raw domain entries.
	 * @param array $emails  Raw email entries.
	 * @return array{domains: string[], emails: string[]} Saved blocklist.
	 */
	public function save_blocklist( array $domains, array $emails ) {
		$clean = array(
			'domains' => $this->normalize_domain_list( $domains ),
			'emails'  => $this->normalize_email_list( $emails ),
		);

		update_option( self::OPTION_BLOCKLIST, $clean, false );
		$this->flush_cache();

		/**
		 * Fires after the blocklist is updated.
		 *
		 * @since 2.0.0
		 *
		 * @param array{domains: string[], emails: string[]} $clean Updated blocklist.
		 */
		do_action( 'advfb_blocklist_updated', $clean );

		return $clean;
	}

	/**
	 * Clears in-memory and transient caches.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function flush_cache() {
		$this->blocklist_cache = null;
		$this->settings_cache  = null;
		delete_transient( self::TRANSIENT_KEY );
	}

	/**
	 * Normalizes a single domain or wildcard pattern (e.g., "example.com", "*.xyz").
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $raw Raw domain value.
	 * @return string Normalized domain or empty string if invalid.
	 */
	public function normalize_domain( $raw ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}

		$domain = strtolower( trim( $raw ) );

		if ( '' === $domain ) {
			return '';
		}

		// Strip accidental protocol or leading @ sign.
		$domain = preg_replace( '#^https?://#', '', $domain );
		$domain = ltrim( $domain, '@' );

		// Strip any path, query string, or port.
		$slash_pos = strpos( $domain, '/' );
		if ( false !== $slash_pos ) {
			$domain = substr( $domain, 0, $slash_pos );
		}

		$domain = rtrim( $domain, '.' );

		if ( '' === $domain || strlen( $domain ) > 253 ) {
			return '';
		}

		// Support wildcard prefix like *.xyz or *.spam.example.com.
		$is_wildcard = ( 0 === strpos( $domain, '*.' ) );
		$host        = $is_wildcard ? substr( $domain, 2 ) : $domain;

		if ( '' === $host ) {
			return '';
		}

		// Wildcard can match a single TLD label (*.xyz) or multi-label domain (*.sub.example.com).
		if ( $is_wildcard ) {
			if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $host ) ) {
				return '';
			}
			return '*.' . $host;
		}

		// Standard domain requires at least one dot and valid hostname labels.
		if ( false === strpos( $host, '.' ) ) {
			return '';
		}

		if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $host ) ) {
			return '';
		}

		return $host;
	}

	/**
	 * Normalizes a single email address.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $raw Raw email value.
	 * @return string Normalized email address or empty string if invalid.
	 */
	public function normalize_email( $raw ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}

		$email = strtolower( trim( $raw ) );
		$email = sanitize_email( $email );

		if ( '' === $email || ! is_email( $email ) ) {
			return '';
		}

		return $email;
	}

	/**
	 * Normalizes, deduplicates, and sorts an array of domains.
	 *
	 * @since 2.0.0
	 *
	 * @param array $raw_domains Raw domain values.
	 * @return string[] Clean sorted unique domains.
	 */
	public function normalize_domain_list( array $raw_domains ) {
		$clean = array();

		foreach ( $raw_domains as $entry ) {
			$normalized = $this->normalize_domain( $entry );
			if ( '' !== $normalized ) {
				$clean[ $normalized ] = true;
			}
		}

		$result = array_keys( $clean );
		sort( $result, SORT_STRING );

		return $result;
	}

	/**
	 * Normalizes, deduplicates, and sorts an array of emails.
	 *
	 * @since 2.0.0
	 *
	 * @param array $raw_emails Raw email values.
	 * @return string[] Clean sorted unique emails.
	 */
	public function normalize_email_list( array $raw_emails ) {
		$clean = array();

		foreach ( $raw_emails as $entry ) {
			$normalized = $this->normalize_email( $entry );
			if ( '' !== $normalized ) {
				$clean[ $normalized ] = true;
			}
		}

		$result = array_keys( $clean );
		sort( $result, SORT_STRING );

		return $result;
	}

	/**
	 * Splits textarea input (newlines or commas) into trimmed non-empty strings.
	 *
	 * @since 2.0.0
	 *
	 * @param string $raw_text Raw textarea string.
	 * @return string[] List of raw entries.
	 */
	public function parse_lines( $raw_text ) {
		if ( ! is_string( $raw_text ) || '' === trim( $raw_text ) ) {
			return array();
		}

		$parts = preg_split( '/[\r\n,]+/', $raw_text );
		if ( ! is_array( $parts ) ) {
			return array();
		}

		return array_values(
			array_filter(
				array_map( 'trim', $parts ),
				static function ( $item ) {
					return '' !== $item;
				}
			)
		);
	}

	/**
	 * Checks whether an email address is blocked by the current blocklist.
	 *
	 * @since 2.0.0
	 *
	 * @param string $email_address Email address to evaluate.
	 * @param string $context       Optional context slug (e.g., 'gravity_forms', 'contact_form_7', 'rest_api').
	 * @return array{blocked: bool, reason: string|null, matched_rule: string|null} Match result.
	 */
	public function check_email( $email_address, $context = '' ) {
		$result = array(
			'blocked'      => false,
			'reason'       => null,
			'matched_rule' => null,
		);

		$normalized_email = $this->normalize_email( $email_address );
		if ( '' === $normalized_email ) {
			return $result;
		}

		$list = $this->get_blocklist();

		// 1. Exact email match.
		if ( ! empty( $list['emails'] ) && in_array( $normalized_email, $list['emails'], true ) ) {
			$result = array(
				'blocked'      => true,
				'reason'       => 'email',
				'matched_rule' => $normalized_email,
			);
		} elseif ( ! empty( $list['domains'] ) ) {
			$at_pos = strrpos( $normalized_email, '@' );
			$domain = ( false !== $at_pos ) ? substr( $normalized_email, $at_pos + 1 ) : '';

			if ( '' !== $domain ) {
				// 2. Exact domain match.
				if ( in_array( $domain, $list['domains'], true ) ) {
					$result = array(
						'blocked'      => true,
						'reason'       => 'domain',
						'matched_rule' => $domain,
					);
				} else {
					$match_subdomains = (bool) $this->get_setting( 'match_subdomains', true );

					// 3. Subdomain and wildcard matching.
					foreach ( $list['domains'] as $rule ) {
						if ( 0 === strpos( $rule, '*.' ) ) {
							$suffix = substr( $rule, 1 ); // Includes leading dot, e.g., ".xyz".
							if ( $this->ends_with( $domain, $suffix ) ) {
								$result = array(
									'blocked'      => true,
									'reason'       => 'domain',
									'matched_rule' => $rule,
								);
								break;
							}
						} elseif ( $match_subdomains && $this->ends_with( $domain, '.' . $rule ) ) {
							$result = array(
								'blocked'      => true,
								'reason'       => 'domain',
								'matched_rule' => $rule,
							);
							break;
						}
					}
				}
			}
		}

		/**
		 * Filters the result of evaluating an email address against the blocklist.
		 *
		 * @since 2.0.0
		 *
		 * @param array{blocked: bool, reason: string|null, matched_rule: string|null} $result        Match result.
		 * @param string                                                               $email_address Raw email address checked.
		 * @param string                                                               $context       Integration or caller context.
		 */
		return apply_filters( 'advfb_check_email_result', $result, $email_address, $context );
	}

	/**
	 * Returns the user-facing error message for a blocked submission.
	 *
	 * @since 2.0.0
	 *
	 * @param string $reason        Block reason ('email' or 'domain').
	 * @param string $email_address Optional email address that was blocked.
	 * @param string $context       Optional integration slug.
	 * @return string Error message string.
	 */
	public function get_blocked_message( $reason, $email_address = '', $context = '' ) {
		if ( 'domain' === $reason ) {
			$stored  = (string) $this->get_setting( 'blocked_domain_message', '' );
			$message = '' !== trim( $stored ) ? $stored : self::get_default_message( 'domain' );
		} else {
			$stored  = (string) $this->get_setting( 'blocked_email_message', '' );
			$message = '' !== trim( $stored ) ? $stored : self::get_default_message( 'email' );
		}

		/**
		 * Filters the validation error message shown to a blocked user.
		 *
		 * @since 2.0.0
		 *
		 * @param string $message       Error message text.
		 * @param string $reason        Block reason ('email' or 'domain').
		 * @param string $email_address Email address that triggered the block.
		 * @param string $context       Integration slug.
		 */
		return (string) apply_filters( 'advfb_blocked_message', $message, $reason, $email_address, $context );
	}

	/**
	 * Imports blocklist entries from a raw JSON string.
	 *
	 * @since 2.0.0
	 *
	 * @param string $json_string Raw JSON payload.
	 * @param string $mode        Import mode: 'replace' or 'merge'.
	 * @return array|\WP_Error Import summary array on success, WP_Error on failure.
	 */
	public function import_json_string( $json_string, $mode = 'replace' ) {
		if ( ! is_string( $json_string ) || '' === trim( $json_string ) ) {
			return new \WP_Error(
				'advfb_empty_json',
				__( 'The JSON content is empty.', 'advanced-form-blocker' )
			);
		}

		$decoded = json_decode( $json_string, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return new \WP_Error(
				'advfb_invalid_json',
				__( 'Invalid JSON format. Please provide a valid JSON object with "domains" and/or "emails" arrays.', 'advanced-form-blocker' )
			);
		}

		if ( ! isset( $decoded['domains'] ) && ! isset( $decoded['emails'] ) ) {
			return new \WP_Error(
				'advfb_missing_keys',
				__( 'JSON object must contain at least a "domains" or "emails" array.', 'advanced-form-blocker' )
			);
		}

		$raw_domains = isset( $decoded['domains'] ) && is_array( $decoded['domains'] ) ? $decoded['domains'] : array();
		$raw_emails  = isset( $decoded['emails'] ) && is_array( $decoded['emails'] ) ? $decoded['emails'] : array();

		$clean_domains = $this->normalize_domain_list( $raw_domains );
		$clean_emails  = $this->normalize_email_list( $raw_emails );

		$invalid_domains = count( $raw_domains ) - count( $clean_domains );
		$invalid_emails  = count( $raw_emails ) - count( $clean_emails );

		if ( 'merge' === $mode ) {
			$existing      = $this->get_blocklist( true );
			$clean_domains = array_merge( $existing['domains'], $clean_domains );
			$clean_emails  = array_merge( $existing['emails'], $clean_emails );
		}

		$saved = $this->save_blocklist( $clean_domains, $clean_emails );

		return array(
			'domains_count' => count( $saved['domains'] ),
			'emails_count'  => count( $saved['emails'] ),
			'skipped'       => max( 0, $invalid_domains ) + max( 0, $invalid_emails ),
		);
	}

	/**
	 * Imports a blocklist from an uploaded PHP $_FILES entry.
	 *
	 * @since 2.0.0
	 *
	 * @param array  $file_array Single entry from $_FILES.
	 * @param string $mode       Import mode: 'replace' or 'merge'.
	 * @return array|\WP_Error Import summary array on success, WP_Error on failure.
	 */
	public function import_uploaded_file( array $file_array, $mode = 'replace' ) {
		if ( ! isset( $file_array['error'] ) || UPLOAD_ERR_OK !== (int) $file_array['error'] ) {
			return new \WP_Error(
				'advfb_upload_error',
				__( 'File upload failed. Please try again.', 'advanced-form-blocker' )
			);
		}

		$tmp_name = isset( $file_array['tmp_name'] ) ? (string) $file_array['tmp_name'] : '';
		$name     = isset( $file_array['name'] ) ? sanitize_file_name( (string) $file_array['name'] ) : '';
		$size     = isset( $file_array['size'] ) ? (int) $file_array['size'] : 0;

		if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			return new \WP_Error(
				'advfb_no_file',
				__( 'No valid uploaded file was found.', 'advanced-form-blocker' )
			);
		}

		if ( $size <= 0 || $size > self::MAX_UPLOAD_BYTES ) {
			return new \WP_Error(
				'advfb_file_too_large',
				__( 'The uploaded file is empty or exceeds the 2 MB maximum size limit.', 'advanced-form-blocker' )
			);
		}

		$ext = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( 'json' !== $ext ) {
			return new \WP_Error(
				'advfb_invalid_extension',
				__( 'Invalid file type. Please upload a .json file.', 'advanced-form-blocker' )
			);
		}

		$json_content = $this->read_local_file( $tmp_name );
		if ( false === $json_content ) {
			return new \WP_Error(
				'advfb_file_read_error',
				__( 'Could not read the uploaded JSON file.', 'advanced-form-blocker' )
			);
		}

		return $this->import_json_string( $json_content, $mode );
	}

	/**
	 * Returns the current blocklist formatted as pretty-printed JSON.
	 *
	 * @since 2.0.0
	 *
	 * @return string JSON representation of the blocklist.
	 */
	public function export_json() {
		$encoded = wp_json_encode( $this->get_blocklist(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		return is_string( $encoded ) ? $encoded : "{\n    \"domains\": [],\n    \"emails\": []\n}";
	}

	/**
	 * Records a blocked submission event for statistics and optional privacy-safe logging.
	 *
	 * @since 2.0.0
	 *
	 * @param string $integration_slug Integration identifier.
	 * @param string $reason           Block reason ('email' or 'domain').
	 * @param string $matched_rule     Rule that triggered the block.
	 * @param string $email_address    Optional email address (masked before logging).
	 * @return void
	 */
	public function record_blocked_event( $integration_slug, $reason, $matched_rule, $email_address = '' ) {
		$slug = sanitize_key( $integration_slug );

		$stats = $this->get_stats();
		++$stats['total_blocked'];

		if ( ! isset( $stats['by_integration'][ $slug ] ) ) {
			$stats['by_integration'][ $slug ] = 0;
		}
		++$stats['by_integration'][ $slug ];

		update_option( self::OPTION_STATS, $stats, false );

		if ( (bool) $this->get_setting( 'enable_logging', false ) ) {
			$log = $this->get_log();

			// Mask exact email rules to minimize PII stored in the database.
			$display_rule = ( 'email' === $reason ) ? $this->mask_email( $matched_rule ) : (string) $matched_rule;

			array_unshift(
				$log,
				array(
					'timestamp'   => time(),
					'integration' => $slug,
					'reason'      => sanitize_key( $reason ),
					'rule'        => sanitize_text_field( $display_rule ),
				)
			);

			if ( count( $log ) > self::MAX_LOG_ENTRIES ) {
				$log = array_slice( $log, 0, self::MAX_LOG_ENTRIES );
			}

			update_option( self::OPTION_LOG, $log, false );
		}

		/**
		 * Fires whenever a form submission is blocked by Advanced Form Blocker.
		 *
		 * @since 2.0.0
		 *
		 * @param string $slug          Integration slug that blocked the submission.
		 * @param string $reason        Block reason ('email' or 'domain').
		 * @param string $matched_rule  The blocklist entry that matched.
		 * @param string $email_address Submitted email address.
		 */
		do_action( 'advfb_email_blocked', $slug, $reason, $matched_rule, $email_address );
	}

	/**
	 * Returns aggregate blocked submission statistics.
	 *
	 * @since 2.0.0
	 *
	 * @return array{total_blocked: int, by_integration: array<string, int>} Stats array.
	 */
	public function get_stats() {
		$stats = get_option( self::OPTION_STATS, array() );

		if ( ! is_array( $stats ) ) {
			$stats = array();
		}

		return array(
			'total_blocked'  => isset( $stats['total_blocked'] ) ? (int) $stats['total_blocked'] : 0,
			'by_integration' => isset( $stats['by_integration'] ) && is_array( $stats['by_integration'] ) ? $stats['by_integration'] : array(),
		);
	}

	/**
	 * Returns recent non-PII blocked submission log entries.
	 *
	 * @since 2.0.0
	 *
	 * @return array List of log entries.
	 */
	public function get_log() {
		$log = get_option( self::OPTION_LOG, array() );

		return is_array( $log ) ? $log : array();
	}

	/**
	 * Clears the recent blocked log and optionally resets counters.
	 *
	 * @since 2.0.0
	 *
	 * @param bool $reset_stats Whether to also reset aggregate counters.
	 * @return void
	 */
	public function clear_log( $reset_stats = false ) {
		update_option( self::OPTION_LOG, array(), false );

		if ( $reset_stats ) {
			update_option(
				self::OPTION_STATS,
				array(
					'total_blocked'  => 0,
					'by_integration' => array(),
				),
				false
			);
		}
	}

	/**
	 * Reads a local file via WP_Filesystem.
	 *
	 * @since 2.0.0
	 *
	 * @param string $file_path Absolute path to file.
	 * @return string|false File contents or false on failure.
	 */
	public function read_local_file( $file_path ) {
		if ( ! function_exists( 'WP_Filesystem' ) && defined( 'ABSPATH' ) ) {
			$file_php = ABSPATH . 'wp-admin/includes/file.php';
			if ( file_exists( $file_php ) ) {
				require_once $file_php;
			}
		}

		if ( function_exists( 'WP_Filesystem' ) ) {
			global $wp_filesystem;

			if ( empty( $wp_filesystem ) ) {
				WP_Filesystem();
			}

			if ( is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'get_contents' ) ) {
				return $wp_filesystem->get_contents( $file_path );
			}
		}

		return false;
	}

	/**
	 * Masks the local part of an email address for privacy-safe logs.
	 *
	 * @since 2.0.0
	 *
	 * @param string $email Email address.
	 * @return string Masked email (e.g., "s***@example.com").
	 */
	private function mask_email( $email ) {
		$at_pos = strrpos( $email, '@' );
		if ( false === $at_pos ) {
			return '***';
		}

		$local  = substr( $email, 0, $at_pos );
		$domain = substr( $email, $at_pos );
		$prefix = strlen( $local ) > 0 ? substr( $local, 0, 1 ) : '';

		return $prefix . '***' . $domain;
	}

	/**
	 * PHP 7.4-compatible ends_with helper.
	 *
	 * @since 2.0.0
	 *
	 * @param string $haystack Full string.
	 * @param string $needle   Suffix to check.
	 * @return bool True if $haystack ends with $needle.
	 */
	private function ends_with( $haystack, $needle ) {
		$needle_len = strlen( $needle );
		if ( 0 === $needle_len || $needle_len > strlen( $haystack ) ) {
			return false;
		}

		return substr( $haystack, -$needle_len ) === $needle;
	}
}
