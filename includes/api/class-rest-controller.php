<?php
/**
 * REST API controller for external blocklist access and email validation.
 *
 * @package AdvancedFormBlocker
 * @since   2.0.0
 */

namespace AdvancedFormBlocker\API;

use AdvancedFormBlocker\Blocklist_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Exposes authenticated, read-only REST API endpoints for CRMs and external forms.
 *
 * @since 2.0.0
 */
class REST_Controller extends \WP_REST_Controller {

	/**
	 * Primary REST namespace.
	 *
	 * @var string
	 */
	const PRIMARY_NAMESPACE = 'advfb/v1';

	/**
	 * Legacy v1.x REST namespace preserved for backwards compatibility.
	 *
	 * @var string
	 */
	const LEGACY_NAMESPACE = 'afb/v1';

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
		$this->namespace         = self::PRIMARY_NAMESPACE;
		$this->rest_base         = 'list';
		$this->blocklist_manager = $blocklist_manager;

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers primary and legacy-compatible REST routes.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	public function register_routes() {
		$list_route_args = array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_blocklist_items' ),
				'permission_callback' => array( $this, 'permissions_check' ),
				'args'                => array(
					'key' => array(
						'required'          => false,
						'type'              => 'string',
						'description'       => __( 'Optional legacy API key query parameter (only accepted when query auth is enabled; prefer Authorization: Bearer or X-AFB-API-Key header).', 'advanced-form-blocker' ),
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			),
			'schema' => array( $this, 'get_public_item_schema' ),
		);

		// Primary endpoint: GET /wp-json/advfb/v1/list.
		register_rest_route( self::PRIMARY_NAMESPACE, '/list', $list_route_args );

		// Legacy v1.x alias: GET /wp-json/afb/v1/list.
		register_rest_route( self::LEGACY_NAMESPACE, '/list', $list_route_args );

		// Single-email validation endpoint: POST /wp-json/advfb/v1/check.
		register_rest_route(
			self::PRIMARY_NAMESPACE,
			'/check',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'check_single_email' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'email' => array(
							'required'          => true,
							'type'              => 'string',
							'format'            => 'email',
							'description'       => __( 'Email address to check against the blocklist.', 'advanced-form-blocker' ),
							'sanitize_callback' => 'sanitize_email',
							'validate_callback' => static function ( $param ) {
								return is_string( $param ) && is_email( $param );
							},
						),
					),
				),
			)
		);
	}

	/**
	 * Authenticates incoming REST requests via HTTP headers or opt-in query parameter.
	 *
	 * Supported headers:
	 * - Authorization: Bearer <API_KEY>
	 * - X-AFB-API-Key: <API_KEY>
	 *
	 * @since 2.0.0
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return bool|\WP_Error True if authorized, WP_Error otherwise.
	 */
	public function permissions_check( \WP_REST_Request $request ) {
		if ( ! (bool) $this->blocklist_manager->get_setting( 'enable_api', false ) ) {
			return new \WP_Error(
				'advfb_rest_api_disabled',
				__( 'API access is disabled.', 'advanced-form-blocker' ),
				array( 'status' => 403 )
			);
		}

		$stored_key = $this->blocklist_manager->get_api_key();
		if ( '' === $stored_key ) {
			return new \WP_Error(
				'advfb_rest_server_key_not_set',
				__( 'API key is not configured on the server.', 'advanced-form-blocker' ),
				array( 'status' => 500 )
			);
		}

		$supplied_key = $this->extract_api_key_from_request( $request );

		if ( '' === $supplied_key ) {
			$has_query_key = is_string( $request->get_param( 'key' ) ) && '' !== $request->get_param( 'key' );
			if ( $has_query_key && ! (bool) $this->blocklist_manager->get_setting( 'allow_query_key_auth', false ) ) {
				return new \WP_Error(
					'advfb_rest_query_auth_disabled',
					__( 'Query parameter authentication is disabled. Send the API key using the "Authorization: Bearer" or "X-AFB-API-Key" HTTP header.', 'advanced-form-blocker' ),
					array( 'status' => 401 )
				);
			}

			return new \WP_Error(
				'advfb_rest_missing_key',
				__( 'API key is missing. Provide it via the "Authorization: Bearer" or "X-AFB-API-Key" HTTP header.', 'advanced-form-blocker' ),
				array( 'status' => 401 )
			);
		}

		if ( ! hash_equals( $stored_key, $supplied_key ) ) {
			return new \WP_Error(
				'advfb_rest_invalid_key',
				__( 'Invalid API key.', 'advanced-form-blocker' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Returns the current blocklist and custom validation messages.
	 *
	 * @since 2.0.0
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response Response object.
	 */
	public function get_blocklist_items( \WP_REST_Request $request ) {
		$list_data = $this->blocklist_manager->get_blocklist();

		$response_data = array(
			'domains'          => $list_data['domains'],
			'emails'           => $list_data['emails'],
			'match_subdomains' => (bool) $this->blocklist_manager->get_setting( 'match_subdomains', true ),
			'messages'         => array(
				'blocked_email'  => $this->blocklist_manager->get_blocked_message( 'email', '', 'rest_api' ),
				'blocked_domain' => $this->blocklist_manager->get_blocked_message( 'domain', '', 'rest_api' ),
			),
		);

		/**
		 * Filters the REST API blocklist response payload.
		 *
		 * @since 2.0.0
		 *
		 * @param array            $response_data Response payload.
		 * @param \WP_REST_Request $request       Current request.
		 */
		$response_data = apply_filters( 'advfb_rest_list_response', $response_data, $request );

		return $this->prepare_secure_response( $response_data );
	}

	/**
	 * Checks a single email address against the blocklist without exposing the full list.
	 *
	 * @since 2.0.0
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response Response object.
	 */
	public function check_single_email( \WP_REST_Request $request ) {
		$email = (string) $request->get_param( 'email' );
		$check = $this->blocklist_manager->check_email( $email, 'rest_api' );

		$blocked = ! empty( $check['blocked'] );
		$reason  = isset( $check['reason'] ) ? $check['reason'] : null;

		$response_data = array(
			'blocked' => $blocked,
			'reason'  => $reason,
			'message' => $blocked ? $this->blocklist_manager->get_blocked_message( (string) $reason, $email, 'rest_api' ) : '',
		);

		return $this->prepare_secure_response( $response_data );
	}

	/**
	 * Returns the JSON schema for the blocklist endpoint.
	 *
	 * @since 2.0.0
	 *
	 * @return array JSON schema array.
	 */
	public function get_public_item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'advfb_blocklist',
			'type'       => 'object',
			'properties' => array(
				'domains'          => array(
					'description' => __( 'Array of blocked domain names and wildcard patterns.', 'advanced-form-blocker' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'context'     => array( 'view' ),
				),
				'emails'           => array(
					'description' => __( 'Array of blocked email addresses.', 'advanced-form-blocker' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'context'     => array( 'view' ),
				),
				'match_subdomains' => array(
					'description' => __( 'Whether subdomains of blocked domains are also blocked.', 'advanced-form-blocker' ),
					'type'        => 'boolean',
					'context'     => array( 'view' ),
				),
				'messages'         => array(
					'description' => __( 'Custom messages for blocked submissions.', 'advanced-form-blocker' ),
					'type'        => 'object',
					'context'     => array( 'view' ),
					'properties'  => array(
						'blocked_email'  => array(
							'description' => __( 'Message shown when a specific email address is blocked.', 'advanced-form-blocker' ),
							'type'        => 'string',
							'context'     => array( 'view' ),
						),
						'blocked_domain' => array(
							'description' => __( 'Message shown when an email domain is blocked.', 'advanced-form-blocker' ),
							'type'        => 'string',
							'context'     => array( 'view' ),
						),
					),
				),
			),
		);
	}

	/**
	 * Extracts the supplied API key from supported headers or (when enabled) query param.
	 *
	 * @since 2.0.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return string Supplied API key or empty string.
	 */
	private function extract_api_key_from_request( \WP_REST_Request $request ) {
		// 1. Authorization: Bearer <token>.
		$auth_header = $request->get_header( 'authorization' );
		if ( is_string( $auth_header ) && preg_match( '/^\s*Bearer\s+(.+)\s*$/i', $auth_header, $matches ) ) {
			return trim( $matches[1] );
		}

		// 2. X-AFB-API-Key: <token>.
		$custom_header = $request->get_header( 'x_afb_api_key' );
		if ( is_string( $custom_header ) && '' !== trim( $custom_header ) ) {
			return trim( $custom_header );
		}

		// 3. Opt-in query parameter (?key=<token>) for legacy CRM scripts.
		if ( (bool) $this->blocklist_manager->get_setting( 'allow_query_key_auth', false ) ) {
			$query_key = $request->get_param( 'key' );
			if ( is_string( $query_key ) && '' !== trim( $query_key ) ) {
				return trim( $query_key );
			}
		}

		return '';
	}

	/**
	 * Wraps response data with strict no-cache / no-index security headers.
	 *
	 * @since 2.0.0
	 *
	 * @param array $data   Response body array.
	 * @param int   $status HTTP status code.
	 * @return \WP_REST_Response
	 */
	private function prepare_secure_response( array $data, $status = 200 ) {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'X-Robots-Tag', 'noindex, nofollow' );

		return $response;
	}
}
