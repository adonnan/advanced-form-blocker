<?php
/**
 * PHPUnit bootstrap with lightweight WordPress function/class shims for fast unit testing.
 *
 * @package AdvancedFormBlocker
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'ADVFB_VERSION', '2.0.0' );
define( 'ADVFB_DB_VERSION', '2.0.0' );
define( 'ADVFB_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'ADVFB_PLUGIN_URL', 'https://example.com/wp-content/plugins/advanced-form-blocker/' );
define( 'ADVFB_PLUGIN_BASENAME', 'advanced-form-blocker/advanced-form-blocker.php' );
define( 'HOUR_IN_SECONDS', 3600 );

/**
 * In-memory WordPress test state store.
 */
class Advfb_Test_WP_State {
	/** @var array<string, mixed> */
	public static $options = array();

	/** @var array<string, mixed> */
	public static $transients = array();

	/** @var array<string, array> */
	public static $actions = array();

	/** @var array<string, array> */
	public static $filters = array();

	/** @var array<int, array> */
	public static $fired_actions = array();

	public static function reset() {
		self::$options       = array();
		self::$transients    = array();
		self::$actions       = array();
		self::$filters       = array();
		self::$fired_actions = array();
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $errors = array();
		public $error_data = array();

		public function __construct( $code = '', $message = '', $data = '' ) {
			if ( '' !== $code ) {
				$this->add( $code, $message, $data );
			}
		}

		public function add( $code, $message, $data = '' ) {
			$this->errors[ $code ][] = $message;
			if ( '' !== $data ) {
				$this->error_data[ $code ] = $data;
			}
		}

		public function get_error_code() {
			$codes = array_keys( $this->errors );
			return isset( $codes[0] ) ? $codes[0] : '';
		}

		public function get_error_message( $code = '' ) {
			if ( '' === $code ) {
				$code = $this->get_error_code();
			}
			return isset( $this->errors[ $code ][0] ) ? $this->errors[ $code ][0] : '';
		}

		public function get_error_data( $code = '' ) {
			if ( '' === $code ) {
				$code = $this->get_error_code();
			}
			return isset( $this->error_data[ $code ] ) ? $this->error_data[ $code ] : null;
		}
	}
}

if ( ! class_exists( 'WP_REST_Server' ) ) {
	class WP_REST_Server {
		const READABLE  = 'GET';
		const CREATABLE = 'POST';
	}
}

if ( ! class_exists( 'WP_REST_Controller' ) ) {
	class WP_REST_Controller {
		protected $namespace = '';
		protected $rest_base = '';
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request {
		private $params  = array();
		private $headers = array();

		public function __construct( $params = array(), $headers = array() ) {
			$this->params = $params;
			foreach ( $headers as $k => $v ) {
				$normalized                   = strtolower( str_replace( '-', '_', $k ) );
				$this->headers[ $normalized ] = $v;
			}
		}

		public function get_param( $key ) {
			return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
		}

		public function get_header( $key ) {
			$normalized = strtolower( str_replace( '-', '_', $key ) );
			return isset( $this->headers[ $normalized ] ) ? $this->headers[ $normalized ] : null;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		public $data;
		public $status;
		public $headers = array();

		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}

		public function header( $key, $value ) {
			$this->headers[ $key ] = $value;
		}

		public function get_data() {
			return $this->data;
		}

		public function get_status() {
			return $this->status;
		}

		public function get_headers() {
			return $this->headers;
		}
	}
}

function __( $text, $domain = 'default' ) {
	return $text;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html__( $text, $domain = 'default' ) {
	return esc_html( $text );
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, Advfb_Test_WP_State::$options ) ? Advfb_Test_WP_State::$options[ $name ] : $default;
}

function update_option( $name, $value, $autoload = null ) {
	Advfb_Test_WP_State::$options[ $name ] = $value;
	return true;
}

function delete_option( $name ) {
	unset( Advfb_Test_WP_State::$options[ $name ] );
	return true;
}

function get_transient( $name ) {
	return array_key_exists( $name, Advfb_Test_WP_State::$transients ) ? Advfb_Test_WP_State::$transients[ $name ] : false;
}

function set_transient( $name, $value, $expiration = 0 ) {
	Advfb_Test_WP_State::$transients[ $name ] = $value;
	return true;
}

function delete_transient( $name ) {
	unset( Advfb_Test_WP_State::$transients[ $name ] );
	return true;
}

function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( $defaults, is_array( $args ) ? $args : array() );
}

function sanitize_text_field( $str ) {
	return trim( strip_tags( (string) $str ) );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_file_name( $filename ) {
	return basename( (string) $filename );
}

function sanitize_email( $email ) {
	$email = trim( (string) $email );
	$clean = filter_var( $email, FILTER_SANITIZE_EMAIL );
	return is_string( $clean ) ? $clean : '';
}

function is_email( $email ) {
	return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth );
}

function wp_generate_password( $length = 12, $special_chars = true, $extra_special_chars = false ) {
	return substr( bin2hex( random_bytes( $length ) ), 0, $length );
}

function trailingslashit( $str ) {
	return rtrim( (string) $str, '/\\' ) . '/';
}

function wp_upload_dir() {
	return array(
		'basedir' => sys_get_temp_dir(),
		'baseurl' => 'https://example.com/wp-content/uploads',
	);
}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	Advfb_Test_WP_State::$actions[ $hook ][] = $callback;
}

function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	Advfb_Test_WP_State::$filters[ $hook ][] = $callback;
}

function apply_filters( $hook, $value, ...$args ) {
	return $value;
}

function do_action( $hook, ...$args ) {
	Advfb_Test_WP_State::$fired_actions[] = array( $hook, $args );
}

function register_rest_route( $namespace, $route, $args = array() ) {
	return true;
}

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
