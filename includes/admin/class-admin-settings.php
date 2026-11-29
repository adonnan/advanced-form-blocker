<?php
/**
 * Admin settings page, tabbed interface, form handlers, and email test AJAX endpoint.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\Admin;

use AdvancedFormBlocker\API\REST_Controller;
use AdvancedFormBlocker\Blocklist_Manager;
use AdvancedFormBlocker\Integrations\Integration_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Renders and handles the WordPress admin settings screen.
 *
 * @since 2.0.0
 */
class Admin_Settings {

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'advfb-settings';

	/**
	 * Settings API option group name.
	 *
	 * @var string
	 */
	const OPTION_GROUP = 'advfb_settings_group';

	/**
	 * Settings notice slug.
	 *
	 * @var string
	 */
	const NOTICE_SLUG = 'advfb_notices';

	/**
	 * Blocklist manager instance.
	 *
	 * @var Blocklist_Manager
	 */
	private $blocklist_manager;

	/**
	 * Registered integrations keyed by slug.
	 *
	 * @var array<string, Integration_Interface>
	 */
	private $integrations;

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @since 2.0.0
	 *
	 * @param Blocklist_Manager                    $blocklist_manager Blocklist manager instance.
	 * @param array<string, Integration_Interface> $integrations      Registered integrations.
	 */
	public function __construct( Blocklist_Manager $blocklist_manager, array $integrations = array() ) {
		$this->blocklist_manager = $blocklist_manager;
		$this->integrations      = $integrations;

		add_action( 'admin_menu', array( $this, 'add_admin_menu_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		add_action( 'admin_post_advfb_save_blocklist', array( $this, 'handle_save_blocklist' ) );
		add_action( 'admin_post_advfb_import_json', array( $this, 'handle_import_json' ) );
		add_action( 'admin_post_advfb_export_json', array( $this, 'handle_export_json' ) );
		add_action( 'admin_post_advfb_regenerate_api_key', array( $this, 'handle_regenerate_api_key' ) );
		add_action( 'admin_post_advfb_clear_log', array( $this, 'handle_clear_log' ) );
		add_action( 'wp_ajax_advfb_test_email', array( $this, 'handle_ajax_test_email' ) );
	}

	/**
	 * Registers the Settings > Form Blocker submenu page.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function add_admin_menu_page() {
		$this->hook_suffix = (string) add_options_page(
			__( 'Advanced Form Blocker', 'advanced-form-blocker' ),
			__( 'Form Blocker', 'advanced-form-blocker' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Registers plugin settings with the WordPress Settings API.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_GROUP,
			Blocklist_Manager::OPTION_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this->blocklist_manager, 'sanitize_settings' ),
				'default'           => Blocklist_Manager::get_default_settings(),
			)
		);
	}

	/**
	 * Enqueues scoped CSS and JS assets strictly on the plugin settings page.
	 *
	 * @since 2.0.0
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'advfb-admin',
			ADVFB_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			ADVFB_VERSION
		);

		wp_enqueue_script(
			'advfb-admin',
			ADVFB_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			ADVFB_VERSION,
			true
		);

		wp_localize_script(
			'advfb-admin',
			'advfbAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'advfb_test_email_nonce' ),
				'i18n'    => array(
					'show'       => __( 'Show', 'advanced-form-blocker' ),
					'hide'       => __( 'Hide', 'advanced-form-blocker' ),
					'copy'       => __( 'Copy', 'advanced-form-blocker' ),
					'copied'     => __( 'Copied!', 'advanced-form-blocker' ),
					'testing'    => __( 'Checking…', 'advanced-form-blocker' ),
					'enterEmail' => __( 'Please enter an email address to test.', 'advanced-form-blocker' ),
					'testError'  => __( 'Could not complete the test request. Please try again.', 'advanced-form-blocker' ),
					'confirmKey' => __( 'Regenerating the API key will immediately invalidate the current key. Continue?', 'advanced-form-blocker' ),
				),
			)
		);
	}

	/**
	 * Handles saving the in-admin blocklist editor form.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function handle_save_blocklist() {
		$this->verify_admin_post_request( 'advfb_save_blocklist_nonce', 'advfb_save_blocklist_action' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_admin_post_request().
		$raw_domains_text = isset( $_POST['advfb_domains'] ) ? sanitize_textarea_field( wp_unslash( $_POST['advfb_domains'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_admin_post_request().
		$raw_emails_text = isset( $_POST['advfb_emails'] ) ? sanitize_textarea_field( wp_unslash( $_POST['advfb_emails'] ) ) : '';

		$parsed_domains = $this->blocklist_manager->parse_lines( $raw_domains_text );
		$parsed_emails  = $this->blocklist_manager->parse_lines( $raw_emails_text );

		$saved = $this->blocklist_manager->save_blocklist( $parsed_domains, $parsed_emails );

		$skipped_domains = max( 0, count( $parsed_domains ) - count( $saved['domains'] ) );
		$skipped_emails  = max( 0, count( $parsed_emails ) - count( $saved['emails'] ) );
		$total_skipped   = $skipped_domains + $skipped_emails;

		$message = sprintf(
			/* translators: 1: number of domains, 2: number of email addresses */
			__( 'Blocklist saved: %1$d domains and %2$d email addresses active.', 'advanced-form-blocker' ),
			count( $saved['domains'] ),
			count( $saved['emails'] )
		);

		if ( $total_skipped > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: count of invalid or duplicate entries ignored */
				__( '(%d duplicate or invalid entries were skipped.)', 'advanced-form-blocker' ),
				$total_skipped
			);
		}

		$this->redirect_with_notice( 'blocklist', 'blocklist_saved', $message, 'updated' );
	}

	/**
	 * Handles JSON file upload and import.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function handle_import_json() {
		$this->verify_admin_post_request( 'advfb_import_json_nonce', 'advfb_import_json_action' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_admin_post_request().
		$mode = isset( $_POST['advfb_import_mode'] ) ? sanitize_key( wp_unslash( $_POST['advfb_import_mode'] ) ) : 'replace';
		if ( ! in_array( $mode, array( 'replace', 'merge' ), true ) ) {
			$mode = 'replace';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_admin_post_request().
		if ( empty( $_FILES['advfb_json_file'] ) || ! is_array( $_FILES['advfb_json_file'] ) ) {
			$this->redirect_with_notice(
				'tools',
				'no_file',
				__( 'No JSON file was selected for import.', 'advanced-form-blocker' ),
				'warning'
			);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_admin_post_request().
		$file_array = array(
			'name'     => isset( $_FILES['advfb_json_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['advfb_json_file']['name'] ) ) : '',
			'type'     => isset( $_FILES['advfb_json_file']['type'] ) ? sanitize_mime_type( wp_unslash( $_FILES['advfb_json_file']['type'] ) ) : '',
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Temporary upload path validated with is_uploaded_file() in import_uploaded_file().
			'tmp_name' => isset( $_FILES['advfb_json_file']['tmp_name'] ) ? (string) $_FILES['advfb_json_file']['tmp_name'] : '',
			'error'    => isset( $_FILES['advfb_json_file']['error'] ) ? (int) $_FILES['advfb_json_file']['error'] : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $_FILES['advfb_json_file']['size'] ) ? (int) $_FILES['advfb_json_file']['size'] : 0,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = $this->blocklist_manager->import_uploaded_file( $file_array, $mode );

		if ( is_wp_error( $result ) ) {
			$this->redirect_with_notice( 'tools', 'import_error', $result->get_error_message(), 'error' );
		}

		$message = sprintf(
			/* translators: 1: domain count, 2: email count */
			__( 'Blocklist imported successfully (%1$d domains, %2$d emails).', 'advanced-form-blocker' ),
			(int) $result['domains_count'],
			(int) $result['emails_count']
		);

		$this->redirect_with_notice( 'tools', 'import_success', $message, 'updated' );
	}

	/**
	 * Streams the current blocklist as a downloadable blocklist.json file.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function handle_export_json() {
		$this->verify_admin_post_request( 'advfb_export_json_nonce', 'advfb_export_json_action' );

		$json = $this->blocklist_manager->export_json();

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="blocklist.json"' );
		header( 'X-Content-Type-Options: nosniff' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw JSON file download encoded by wp_json_encode().
		echo $json;
		exit;
	}

	/**
	 * Handles REST API key regeneration.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function handle_regenerate_api_key() {
		$this->verify_admin_post_request( 'advfb_regenerate_key_nonce', 'advfb_regenerate_key_action' );

		$this->blocklist_manager->regenerate_api_key();

		$this->redirect_with_notice(
			'api',
			'api_key_regenerated',
			__( 'A new API key has been generated. Update any external integrations using the previous key.', 'advanced-form-blocker' ),
			'updated'
		);
	}

	/**
	 * Handles clearing the recent block log.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function handle_clear_log() {
		$this->verify_admin_post_request( 'advfb_clear_log_nonce', 'advfb_clear_log_action' );

		$this->blocklist_manager->clear_log( false );

		$this->redirect_with_notice(
			'integrations',
			'log_cleared',
			__( 'Recent blocked activity log cleared.', 'advanced-form-blocker' ),
			'updated'
		);
	}

	/**
	 * Handles AJAX requests from the Quick Email Tester widget.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function handle_ajax_test_email() {
		check_ajax_referer( 'advfb_test_email_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to test emails.', 'advanced-form-blocker' ) ),
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via check_ajax_referer() above.
		$raw_email = isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '';
		$email     = sanitize_email( $raw_email );

		if ( '' === $email || ! is_email( $email ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Please enter a valid email address.', 'advanced-form-blocker' ) ),
				400
			);
		}

		$check = $this->blocklist_manager->check_email( $email, 'admin_test' );

		if ( ! empty( $check['blocked'] ) ) {
			$reason  = isset( $check['reason'] ) ? (string) $check['reason'] : 'email';
			$rule    = isset( $check['matched_rule'] ) ? (string) $check['matched_rule'] : '';
			$message = $this->blocklist_manager->get_blocked_message( $reason, $email, 'admin_test' );

			wp_send_json_success(
				array(
					'blocked' => true,
					'summary' => sprintf(
						/* translators: 1: email address, 2: matched rule, 3: reason */
						__( 'BLOCKED: "%1$s" matched rule "%2$s" (%3$s).', 'advanced-form-blocker' ),
						$email,
						$rule,
						$reason
					),
					'message' => $message,
				)
			);
		}

		wp_send_json_success(
			array(
				'blocked' => false,
				'summary' => sprintf(
					/* translators: %s: email address */
					__( 'ALLOWED: "%s" is not blocked by any current rule.', 'advanced-form-blocker' ),
					$email
				),
				'message' => '',
			)
		);
	}

	/**
	 * Renders the main tabbed settings page.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tabs = array(
			'blocklist'    => __( 'Blocklist', 'advanced-form-blocker' ),
			'integrations' => __( 'Integrations & Rules', 'advanced-form-blocker' ),
			'api'          => __( 'REST API', 'advanced-form-blocker' ),
			'tools'        => __( 'Import / Export', 'advanced-form-blocker' ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation slug.
		$requested_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'blocklist';
		$active_tab    = array_key_exists( $requested_tab, $tabs ) ? $requested_tab : 'blocklist';

		$blocklist    = $this->blocklist_manager->get_blocklist();
		$stats        = $this->blocklist_manager->get_stats();
		$active_count = $this->count_active_integrations();
		?>
		<div class="wrap advfb-wrap">
			<h1><?php esc_html_e( 'Advanced Form Blocker', 'advanced-form-blocker' ); ?></h1>

			<?php settings_errors( self::NOTICE_SLUG ); ?>

			<div class="advfb-stats-grid">
				<div class="advfb-stat-card">
					<span class="advfb-stat-value"><?php echo esc_html( number_format_i18n( count( $blocklist['domains'] ) ) ); ?></span>
					<span class="advfb-stat-label"><?php esc_html_e( 'Blocked Domains', 'advanced-form-blocker' ); ?></span>
				</div>
				<div class="advfb-stat-card">
					<span class="advfb-stat-value"><?php echo esc_html( number_format_i18n( count( $blocklist['emails'] ) ) ); ?></span>
					<span class="advfb-stat-label"><?php esc_html_e( 'Blocked Emails', 'advanced-form-blocker' ); ?></span>
				</div>
				<div class="advfb-stat-card">
					<span class="advfb-stat-value"><?php echo esc_html( number_format_i18n( $active_count ) ); ?></span>
					<span class="advfb-stat-label"><?php esc_html_e( 'Active Protections', 'advanced-form-blocker' ); ?></span>
				</div>
				<div class="advfb-stat-card">
					<span class="advfb-stat-value"><?php echo esc_html( number_format_i18n( $stats['total_blocked'] ) ); ?></span>
					<span class="advfb-stat-label"><?php esc_html_e( 'Submissions Blocked', 'advanced-form-blocker' ); ?></span>
				</div>
			</div>

			<?php if ( 0 === $active_count ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php
						esc_html_e(
							'No active form plugin integrations are currently enabled. Install a supported form plugin or enable WordPress Registration / Comments protection in the Integrations & Rules tab.',
							'advanced-form-blocker'
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Advanced Form Blocker Sections', 'advanced-form-blocker' ); ?>">
				<?php foreach ( $tabs as $tab_slug => $tab_label ) : ?>
					<?php
					$tab_url = add_query_arg(
						array(
							'page' => self::PAGE_SLUG,
							'tab'  => $tab_slug,
						),
						admin_url( 'options-general.php' )
					);
					$classes = 'nav-tab' . ( $active_tab === $tab_slug ? ' nav-tab-active' : '' );
					?>
					<a href="<?php echo esc_url( $tab_url ); ?>" class="<?php echo esc_attr( $classes ); ?>">
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="advfb-tab-panel">
				<?php
				if ( 'integrations' === $active_tab ) {
					$this->render_integrations_tab();
				} elseif ( 'api' === $active_tab ) {
					$this->render_api_tab();
				} elseif ( 'tools' === $active_tab ) {
					$this->render_tools_tab();
				} else {
					$this->render_blocklist_tab( $blocklist );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the Blocklist editor and Quick Email Tester tab.
	 *
	 * @since 2.0.0
	 *
	 * @param array{domains: string[], emails: string[]} $blocklist Current blocklist.
	 * @return void
	 */
	private function render_blocklist_tab( array $blocklist ) {
		$domains_text = implode( "\n", $blocklist['domains'] );
		$emails_text  = implode( "\n", $blocklist['emails'] );
		?>
		<div class="advfb-card">
			<h2><?php esc_html_e( 'Edit Blocklist', 'advanced-form-blocker' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Enter one entry per line (or comma-separated). Entries are automatically lowercased, validated, deduplicated, and sorted when saved.', 'advanced-form-blocker' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="advfb_save_blocklist" />
				<?php wp_nonce_field( 'advfb_save_blocklist_action', 'advfb_save_blocklist_nonce' ); ?>

				<div class="advfb-editor-grid">
					<div class="advfb-editor-col">
						<label for="advfb_domains">
							<strong><?php esc_html_e( 'Blocked Domains & Wildcards', 'advanced-form-blocker' ); ?></strong>
						</label>
						<textarea id="advfb_domains" name="advfb_domains" rows="12" class="large-text code" placeholder="<?php esc_attr_e( "spamdomain.com\n*.xyz\nmail.example.org", 'advanced-form-blocker' ); ?>"><?php echo esc_textarea( $domains_text ); ?></textarea>
						<p class="description">
							<?php esc_html_e( 'Supports exact domains (spamdomain.com) and wildcard patterns (*.xyz, *.sub.example.com).', 'advanced-form-blocker' ); ?>
						</p>
					</div>

					<div class="advfb-editor-col">
						<label for="advfb_emails">
							<strong><?php esc_html_e( 'Blocked Email Addresses', 'advanced-form-blocker' ); ?></strong>
						</label>
						<textarea id="advfb_emails" name="advfb_emails" rows="12" class="large-text code" placeholder="<?php esc_attr_e( "spammer@example.com\nunwanted@test.net", 'advanced-form-blocker' ); ?>"><?php echo esc_textarea( $emails_text ); ?></textarea>
						<p class="description">
							<?php esc_html_e( 'Exact email addresses to block (case-insensitive).', 'advanced-form-blocker' ); ?>
						</p>
					</div>
				</div>

				<?php submit_button( __( 'Save Blocklist', 'advanced-form-blocker' ), 'primary', 'advfb_save_blocklist_submit' ); ?>
			</form>
		</div>

		<div class="advfb-card">
			<h2><?php esc_html_e( 'Test an Email Address', 'advanced-form-blocker' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Verify whether an email address will be allowed or blocked under your current rules.', 'advanced-form-blocker' ); ?>
			</p>
			<div class="advfb-test-row">
				<label for="advfb-test-email-input" class="screen-reader-text">
					<?php esc_html_e( 'Email address to test', 'advanced-form-blocker' ); ?>
				</label>
				<input type="email" id="advfb-test-email-input" class="regular-text" placeholder="user@spamdomain.com" />
				<button type="button" id="advfb-test-email-btn" class="button button-secondary">
					<?php esc_html_e( 'Test Email', 'advanced-form-blocker' ); ?>
				</button>
			</div>
			<div id="advfb-test-email-result" class="advfb-test-result" aria-live="polite"></div>
		</div>
		<?php
	}

	/**
	 * Renders the Integrations, Matching Rules, Messages, and Privacy-Safe Log tab.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	private function render_integrations_tab() {
		$settings    = $this->blocklist_manager->get_settings();
		$option_name = Blocklist_Manager::OPTION_SETTINGS;
		$log_entries = $this->blocklist_manager->get_log();
		?>
		<form method="post" action="options.php">
			<?php settings_fields( self::OPTION_GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( $option_name ); ?>[_section]" value="integrations" />

			<div class="advfb-card">
				<h2><?php esc_html_e( 'Form Integrations', 'advanced-form-blocker' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Choose which active form plugins and WordPress core forms should enforce your blocklist.', 'advanced-form-blocker' ); ?>
				</p>

				<table class="widefat striped advfb-integrations-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Integration', 'advanced-form-blocker' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'advanced-form-blocker' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Enabled', 'advanced-form-blocker' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $this->integrations as $slug => $integration ) : ?>
							<?php
							$available = $integration->is_available();
							$enabled   = ! empty( $settings['integrations'][ $slug ] );
							$field_id  = 'advfb-int-' . $slug;
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( $integration->get_name() ); ?></strong>
									<p class="description"><?php echo esc_html( $integration->get_description() ); ?></p>
								</td>
								<td>
									<?php if ( $available ) : ?>
										<span class="advfb-badge advfb-badge-active"><?php esc_html_e( 'Detected', 'advanced-form-blocker' ); ?></span>
									<?php else : ?>
										<span class="advfb-badge advfb-badge-inactive"><?php esc_html_e( 'Not Installed', 'advanced-form-blocker' ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<label for="<?php echo esc_attr( $field_id ); ?>">
										<input
											type="checkbox"
											id="<?php echo esc_attr( $field_id ); ?>"
											name="<?php echo esc_attr( $option_name . '[integrations][' . $slug . ']' ); ?>"
											value="1"
											<?php checked( $enabled ); ?>
										/>
										<span class="screen-reader-text">
											<?php
											echo esc_html(
												sprintf(
													/* translators: %s: integration name */
													__( 'Enable %s integration', 'advanced-form-blocker' ),
													$integration->get_name()
												)
											);
											?>
										</span>
									</label>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="advfb-card">
				<h2><?php esc_html_e( 'Matching Rules & Validation Messages', 'advanced-form-blocker' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Subdomain Matching', 'advanced-form-blocker' ); ?></th>
							<td>
								<label for="advfb_match_subdomains">
									<input
										type="checkbox"
										id="advfb_match_subdomains"
										name="<?php echo esc_attr( $option_name ); ?>[match_subdomains]"
										value="1"
										<?php checked( ! empty( $settings['match_subdomains'] ) ); ?>
									/>
									<?php esc_html_e( 'Automatically block subdomains of blocked domains (e.g., blocking spam.com also blocks mail.spam.com).', 'advanced-form-blocker' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="advfb_blocked_email_message"><?php esc_html_e( 'Blocked Email Message', 'advanced-form-blocker' ); ?></label>
							</th>
							<td>
								<input
									type="text"
									id="advfb_blocked_email_message"
									name="<?php echo esc_attr( $option_name ); ?>[blocked_email_message]"
									value="<?php echo esc_attr( '' !== trim( (string) $settings['blocked_email_message'] ) ? $settings['blocked_email_message'] : Blocklist_Manager::get_default_message( 'email' ) ); ?>"
									class="large-text"
								/>
								<p class="description"><?php esc_html_e( 'Displayed when a submitted email matches a specific blocked email address.', 'advanced-form-blocker' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="advfb_blocked_domain_message"><?php esc_html_e( 'Blocked Domain Message', 'advanced-form-blocker' ); ?></label>
							</th>
							<td>
								<input
									type="text"
									id="advfb_blocked_domain_message"
									name="<?php echo esc_attr( $option_name ); ?>[blocked_domain_message]"
									value="<?php echo esc_attr( '' !== trim( (string) $settings['blocked_domain_message'] ) ? $settings['blocked_domain_message'] : Blocklist_Manager::get_default_message( 'domain' ) ); ?>"
									class="large-text"
								/>
								<p class="description"><?php esc_html_e( 'Displayed when a submitted email matches a blocked domain or wildcard rule.', 'advanced-form-blocker' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Activity Logging', 'advanced-form-blocker' ); ?></th>
							<td>
								<label for="advfb_enable_logging">
									<input
										type="checkbox"
										id="advfb_enable_logging"
										name="<?php echo esc_attr( $option_name ); ?>[enable_logging]"
										value="1"
										<?php checked( ! empty( $settings['enable_logging'] ) ); ?>
									/>
									<?php esc_html_e( 'Record the last 50 blocked events (email rules are masked to avoid storing PII).', 'advanced-form-blocker' ); ?>
								</label>
							</td>
						</tr>
					</tbody>
				</table>

				<?php submit_button( __( 'Save Integrations & Rules', 'advanced-form-blocker' ) ); ?>
			</div>
		</form>

		<?php if ( ! empty( $settings['enable_logging'] ) || ! empty( $log_entries ) ) : ?>
			<div class="advfb-card">
				<div class="advfb-card-header">
					<h2><?php esc_html_e( 'Recent Blocked Activity', 'advanced-form-blocker' ); ?></h2>
					<?php if ( ! empty( $log_entries ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="advfb_clear_log" />
							<?php wp_nonce_field( 'advfb_clear_log_action', 'advfb_clear_log_nonce' ); ?>
							<?php submit_button( __( 'Clear Log', 'advanced-form-blocker' ), 'secondary small', 'submit_clear_log', false ); ?>
						</form>
					<?php endif; ?>
				</div>

				<?php if ( empty( $log_entries ) ) : ?>
					<p class="description"><?php esc_html_e( 'No blocked submissions have been recorded yet.', 'advanced-form-blocker' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Time', 'advanced-form-blocker' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Integration', 'advanced-form-blocker' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Reason', 'advanced-form-blocker' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Matched Rule', 'advanced-form-blocker' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $log_entries as $entry ) : ?>
								<tr>
									<td>
										<?php
										$ts = isset( $entry['timestamp'] ) ? (int) $entry['timestamp'] : 0;
										echo esc_html( $ts > 0 ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : '—' );
										?>
									</td>
									<td><?php echo esc_html( isset( $entry['integration'] ) ? $entry['integration'] : '' ); ?></td>
									<td><?php echo esc_html( isset( $entry['reason'] ) ? $entry['reason'] : '' ); ?></td>
									<td><code><?php echo esc_html( isset( $entry['rule'] ) ? $entry['rule'] : '' ); ?></code></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Renders the REST API configuration and key management tab.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	private function render_api_tab() {
		$settings    = $this->blocklist_manager->get_settings();
		$option_name = Blocklist_Manager::OPTION_SETTINGS;
		$api_key     = $this->blocklist_manager->get_api_key();
		$api_enabled = ! empty( $settings['enable_api'] );
		$list_url    = get_rest_url( null, REST_Controller::PRIMARY_NAMESPACE . '/list' );
		$check_url   = get_rest_url( null, REST_Controller::PRIMARY_NAMESPACE . '/check' );
		$legacy_url  = get_rest_url( null, REST_Controller::LEGACY_NAMESPACE . '/list' );
		?>
		<div class="advfb-card">
			<h2><?php esc_html_e( 'API Access Settings', 'advanced-form-blocker' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Expose your blocklist over an authenticated, read-only REST API so external systems such as HubSpot, Salesforce Account Engagement (Pardot), or custom backends can stay in sync.', 'advanced-form-blocker' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( self::OPTION_GROUP ); ?>
				<input type="hidden" name="<?php echo esc_attr( $option_name ); ?>[_section]" value="api" />

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable REST API', 'advanced-form-blocker' ); ?></th>
							<td>
								<label for="advfb_enable_api">
									<input
										type="checkbox"
										id="advfb_enable_api"
										name="<?php echo esc_attr( $option_name ); ?>[enable_api]"
										value="1"
										<?php checked( $api_enabled ); ?>
									/>
									<?php esc_html_e( 'Allow authenticated external requests to the REST API.', 'advanced-form-blocker' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Legacy Query Auth', 'advanced-form-blocker' ); ?></th>
							<td>
								<label for="advfb_allow_query_key_auth">
									<input
										type="checkbox"
										id="advfb_allow_query_key_auth"
										name="<?php echo esc_attr( $option_name ); ?>[allow_query_key_auth]"
										value="1"
										<?php checked( ! empty( $settings['allow_query_key_auth'] ) ); ?>
									/>
									<?php esc_html_e( 'Allow passing the API key as ?key=... in the URL (legacy compatibility only).', 'advanced-form-blocker' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Recommended: leave this unchecked and send the API key in the "Authorization: Bearer" or "X-AFB-API-Key" HTTP header so secrets are never logged in server access logs.', 'advanced-form-blocker' ); ?>
								</p>
							</td>
						</tr>
					</tbody>
				</table>

				<?php submit_button( __( 'Save API Settings', 'advanced-form-blocker' ) ); ?>
			</form>
		</div>

		<div class="advfb-card">
			<h2><?php esc_html_e( 'API Key & Endpoints', 'advanced-form-blocker' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="advfb-api-key-field"><?php esc_html_e( 'API Key', 'advanced-form-blocker' ); ?></label></th>
						<td>
							<div class="advfb-key-row">
								<input
									type="password"
									id="advfb-api-key-field"
									value="<?php echo esc_attr( $api_key ); ?>"
									readonly
									class="regular-text code"
								/>
								<button type="button" class="button button-secondary" id="advfb-toggle-key-btn">
									<?php esc_html_e( 'Show', 'advanced-form-blocker' ); ?>
								</button>
								<button type="button" class="button button-secondary" data-advfb-copy="advfb-api-key-field">
									<?php esc_html_e( 'Copy', 'advanced-form-blocker' ); ?>
								</button>
							</div>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="advfb-inline-form" id="advfb-regenerate-key-form">
								<input type="hidden" name="action" value="advfb_regenerate_api_key" />
								<?php wp_nonce_field( 'advfb_regenerate_key_action', 'advfb_regenerate_key_nonce' ); ?>
								<?php submit_button( __( 'Regenerate API Key', 'advanced-form-blocker' ), 'secondary', 'submit_regenerate_key', false ); ?>
							</form>
							<p class="description">
								<?php esc_html_e( 'Treat your API key as a server-side secret. Never embed it in public client-side JavaScript.', 'advanced-form-blocker' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Full Blocklist Endpoint', 'advanced-form-blocker' ); ?></th>
						<td>
							<code>GET <?php echo esc_html( $list_url ); ?></code>
							<p class="description">
								<?php
								printf(
									/* translators: %s: legacy endpoint URL */
									esc_html__( 'Legacy v1 alias also supported: %s', 'advanced-form-blocker' ),
									'<code>' . esc_html( $legacy_url ) . '</code>'
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Single-Email Check Endpoint', 'advanced-form-blocker' ); ?></th>
						<td>
							<code>POST <?php echo esc_html( $check_url ); ?></code>
							<p class="description">
								<?php esc_html_e( 'Send JSON {"email": "user@example.com"} to validate a single address without downloading the entire blocklist.', 'advanced-form-blocker' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Example Request (cURL)', 'advanced-form-blocker' ); ?></th>
						<td>
							<pre class="advfb-code-block"><code><?php echo esc_html( 'curl -H "Authorization: Bearer YOUR_API_KEY" "' . $list_url . '"' ); ?></code></pre>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Renders the Import / Export tools tab.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	private function render_tools_tab() {
		$json_preview = $this->blocklist_manager->export_json();
		?>
		<div class="advfb-card">
			<h2><?php esc_html_e( 'Import Blocklist JSON', 'advanced-form-blocker' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Upload a .json file (up to 2 MB) containing "domains" and/or "emails" arrays.', 'advanced-form-blocker' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="advfb_import_json" />
				<?php wp_nonce_field( 'advfb_import_json_action', 'advfb_import_json_nonce' ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="advfb_json_file"><?php esc_html_e( 'JSON File', 'advanced-form-blocker' ); ?></label></th>
							<td>
								<input type="file" name="advfb_json_file" id="advfb_json_file" accept=".json,application/json" required />
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Import Mode', 'advanced-form-blocker' ); ?></th>
							<td>
								<fieldset>
									<label>
										<input type="radio" name="advfb_import_mode" value="merge" checked />
										<?php esc_html_e( 'Merge with existing blocklist (adds new entries without removing current ones)', 'advanced-form-blocker' ); ?>
									</label>
									<br />
									<label>
										<input type="radio" name="advfb_import_mode" value="replace" />
										<?php esc_html_e( 'Replace existing blocklist completely', 'advanced-form-blocker' ); ?>
									</label>
								</fieldset>
							</td>
						</tr>
					</tbody>
				</table>

				<?php submit_button( __( 'Import JSON File', 'advanced-form-blocker' ), 'primary', 'submit_import_json' ); ?>
			</form>
		</div>

		<div class="advfb-card">
			<h2><?php esc_html_e( 'Export Blocklist JSON', 'advanced-form-blocker' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Download your active blocklist as a portable blocklist.json file for backups or syncing across sites.', 'advanced-form-blocker' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="advfb_export_json" />
				<?php wp_nonce_field( 'advfb_export_json_action', 'advfb_export_json_nonce' ); ?>
				<?php submit_button( __( 'Download blocklist.json', 'advanced-form-blocker' ), 'secondary', 'submit_export_json' ); ?>
			</form>

			<h3><?php esc_html_e( 'Current JSON Preview', 'advanced-form-blocker' ); ?></h3>
			<textarea readonly rows="10" class="large-text code"><?php echo esc_textarea( $json_preview ); ?></textarea>
		</div>
		<?php
	}

	/**
	 * Counts integrations that are both detected/available and enabled in settings.
	 *
	 * @since 2.0.0
	 *
	 * @return int Active integration count.
	 */
	private function count_active_integrations() {
		$count = 0;

		foreach ( $this->integrations as $slug => $integration ) {
			if ( $integration->is_available() && $this->blocklist_manager->is_integration_enabled( $slug ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Verifies nonce and manage_options capability for admin-post handlers.
	 *
	 * @since 2.0.0
	 *
	 * @param string $nonce_field  POST field name holding the nonce.
	 * @param string $nonce_action Expected nonce action string.
	 * @return void
	 */
	private function verify_admin_post_request( $nonce_field, $nonce_action ) {
		$nonce = isset( $_POST[ $nonce_field ] ) ? sanitize_key( wp_unslash( $_POST[ $nonce_field ] ) ) : '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, $nonce_action ) ) {
			wp_die( esc_html__( 'Security check failed. Please refresh the page and try again.', 'advanced-form-blocker' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'advanced-form-blocker' ) );
		}
	}

	/**
	 * Stores a settings notice and redirects back to the requested settings tab.
	 *
	 * @since 2.0.0
	 *
	 * @param string $tab     Target tab slug.
	 * @param string $code    Notice code.
	 * @param string $message Notice message.
	 * @param string $type    Notice type ('updated', 'error', 'warning').
	 * @return void
	 */
	private function redirect_with_notice( $tab, $code, $message, $type = 'updated' ) {
		add_settings_error( self::NOTICE_SLUG, $code, $message, $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );

		$redirect_url = add_query_arg(
			array(
				'page'             => self::PAGE_SLUG,
				'tab'              => sanitize_key( $tab ),
				'settings-updated' => 'true',
			),
			admin_url( 'options-general.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}
}
