<?php
/**
 * Class that manages the display and processing of the reset password form.
 *
 * @package   Charitable/Classes/Charitable_Reset_Password_Form
 * @version   1.5.1
 * @author    Rafe Colton, David Bisset
 * @copyright Copyright (c) 2023, WP Charitable LLC
 * @license   http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Charitable_Reset_Password_Form' ) ) :

	/**
	 * Charitable_Reset_Password_Form
	 *
	 * @since 1.4.0
	 */
	class Charitable_Reset_Password_Form extends Charitable_Form {

		/**
		 * @since 1.4.0
		 *
		 * @var   string
		 */
		protected $nonce_action = 'charitable_reset_password';

		/**
		 * @since 1.4.0
		 *
		 * @var   string
		 */
		protected $nonce_name = '_charitable_reset_password_nonce';

		/**
		 * Form action.
		 *
		 * @since 1.4.0
		 *
		 * @var   string
		 */
		protected $form_action = 'reset_password';

		/**
		 * Reset key.
		 *
		 * @since 1.4.0
		 *
		 * @var   string|null
		 */
		protected $key;

		/**
		 * Form action.
		 *
		 * @since 1.4.0
		 *
		 * @var   string|null
		 */
		protected $login;

		/**
		 * Whether the reset key is available.
		 *
		 * @since 1.5.0
		 *
		 * @var   boolean
		 */
		protected $has_key;

		/**
		 * Create class object.
		 *
		 * @since 1.4.0
		 *
		 * @param array $args User-defined shortcode attributes.
		 */
		public function __construct( $args = array() ) {
			$this->id      = uniqid();
			$this->has_key = $this->parse_reset_key();

			/* For backwards-compatibility */
			add_action( 'charitable_form_field', array( $this, 'render_field' ), 10, 6 );
		}

		/**
		 * Return whether the reset key is set correctly.
		 *
		 * If this returns false, the password reset will always fail so we avoid
		 * displaying the form at all.
		 *
		 * @since  1.5.0
		 *
		 * @return boolean
		 */
		public function has_key() {
			return $this->has_key;
		}

		/**
		 * Retrieve hidden fields.
		 *
		 * @since  1.5.0
		 *
		 * @return array
		 */
		public function get_hidden_fields() {
			$fields          = parent::get_hidden_fields();
			$fields['key']   = $this->key;
			$fields['login'] = array(
				'value'        => $this->login,
				'autocomplete' => 'off',
			);
			return $fields;
		}

		/**
		 * Reset password fields to be displayed.
		 *
		 * @since  1.4.0
		 *
		 * @return array
		 */
		public function get_fields() {
			if ( ! $this->has_key ) {
				return array();
			}

			$fields = apply_filters( 'charitable_reset_password_fields', array(
				'pass1' => array(
					'label'    => __( 'New Password', 'charitable' ),
					'type'     => 'password',
					'required' => true,
					'priority' => 10,
					'attrs'    => array(
						'size'         => 20,
						'autocomplete' => 'off',
					),
				),
				'pass2' => array(
					'label'    => __( 'Repeat New Password', 'charitable' ),
					'type'     => 'password',
					'required' => true,
					'priority' => 11,
					'attrs'    => array(
						'size'         => 20,
						'autocomplete' => 'off',
					),
				),
			) );

			uasort( $fields, 'charitable_priority_sort' );

			return $fields;
		}

		/**
		 * Reset the password.
		 *
		 * @since  1.4.0
		 * @version 1.8.9.1
		 *
		 * @return bool|WP_Error True: when finish. WP_Error on error
		 */
		public static function reset_password() {
			$form = new Charitable_Reset_Password_Form();

			if ( ! $form->validate_nonce() || ! $form->validate_honeypot() ) {
				charitable_get_notices()->add_error( __( 'Unfortunately, we were unable to verify your form submission. Please reload the page and try again.', 'charitable' ) );
				return;
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing
			/* The key and login must be set. */
			if ( ! isset( $_POST['key'] ) || ! isset( $_POST['login'] ) ) {
				charitable_get_notices()->add_error( '<strong>ERROR:</strong> Invalid reset key.', 'charitable' );
				return;
			}

			$key   = sanitize_text_field( wp_unslash( $_POST['key'] ) );
			$login = sanitize_text_field( wp_unslash( $_POST['login'] ) );

			$user = check_password_reset_key( $key, $login );

			if ( is_wp_error( $user ) ) {
				charitable_get_notices()->add_errors_from_wp_error( $user );
				return;
			}

			/*
			 * The submitted passwords are read raw, deliberately.
			 *
			 * wp_magic_quotes() slashes $_POST and WordPress hashes the slashed
			 * string: core's own reset handler passes $_POST['pass1'] straight to
			 * reset_password(), and wp_signon() passes $_POST['pwd'] straight
			 * through. So unslashing here stored a hash over the unslashed form
			 * while login kept checking the slashed one, locking out every donor
			 * whose new password contained a quote or a backslash -- the same
			 * defect fixed in the profile form in 1.8.15.3.
			 *
			 * is_string() rather than a (string) cast, so that a `pass1[]=x`
			 * submission becomes '' and is rejected below instead of raising
			 * "Array to string conversion" on PHP 8.
			 *
			 * @since 1.8.15.4
			 */
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Passwords are never sanitized, and must stay slashed: WordPress hashes the slashed value.
			$pass1 = isset( $_POST['pass1'] ) && is_string( $_POST['pass1'] ) ? $_POST['pass1'] : '';
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- As above.
			$pass2 = isset( $_POST['pass2'] ) && is_string( $_POST['pass2'] ) ? $_POST['pass2'] : '';

			/*
			 * One of the passwords was not set, or was submitted empty. isset()
			 * alone accepted an empty string, which reset the account to an empty
			 * password; core requires a non-empty value here too.
			 *
			 * @since 1.8.15.4
			 */
			if ( '' === $pass1 || '' === $pass2 ) {
				charitable_get_notices()->add_error( __( '<strong>ERROR:</strong> You must enter both passwords.', 'charitable' ) );
				return;
			}

			/*
			 * Strict comparison. With ==, PHP compares two numeric strings as
			 * numbers, so "1e3" and "1000" matched and the account was set to
			 * whichever field was read first -- a confirmation box that did not
			 * confirm.
			 *
			 * @since 1.8.15.4
			 */
			if ( $pass1 !== $pass2 ) {
				charitable_get_notices()->add_error( __( '<strong>ERROR:</strong> The two passwords you entered don\'t match.', 'charitable' ) );
				return;
			}

			/*
			 * Enforce the same minimum length the other forms use.
			 *
			 * This handler does not go through Charitable_Form::check_required_fields(),
			 * so it never saw the charitable_minimum_password_length floor: a donor
			 * following a reset link could set a one-character password on an account
			 * that was required to use eight at registration. Reading the filter here
			 * rather than hardcoding 8 keeps a site that has raised or lowered the floor
			 * consistent across all four forms that set a password.
			 *
			 * The password is measured with WordPress's added slashes removed.
			 * wp_magic_quotes() has already escaped every quote and backslash in
			 * $_POST, so strlen() on the raw value counts each of those twice and a
			 * four-character password such as '''' clears an eight-character floor.
			 * Only the measurement is unslashed: $pass1 stays slashed because that is
			 * the value WordPress hashes.
			 *
			 * @since 1.8.15.4
			 */
			$charitable_min_length = apply_filters( 'charitable_minimum_password_length', 8 );

			if ( strlen( wp_unslash( $pass1 ) ) < $charitable_min_length ) {
				charitable_get_notices()->add_error(
					sprintf(
						/* translators: %d is the minimum password length required. */
						__( 'Your password must be at least %d characters long.', 'charitable' ),
						$charitable_min_length
					)
				);
				return;
			}

			/* Parameter checks OK, reset password */
			reset_password( $user, $pass1 );
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			charitable_get_notices()->add_success( __( 'Your password was successfully changed.', 'charitable' ) );

			charitable_get_session()->add_notices();

			wp_safe_redirect( charitable_get_permalink( 'login_page' ) );

			exit();
		}

		/**
		 * Get the reset key and login from the cookie.
		 *
		 * @since  1.4.0
		 * @since  1.5.0 Returns a boolean to indicate whether the key and login are available.
		 * @version 1.8.9.1
		 *
		 * @return boolean True if the reset key is found. False otherwise.
		 */
		protected function parse_reset_key() {
			$this->key   = null;
			$this->login = null;

			if ( ! isset( $_COOKIE[ 'wp-resetpass-' . COOKIEHASH ] ) ) {
				charitable_get_notices()->add_error( __( 'Missing password reset key.', 'charitable' ) );
				return false;
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$cookie = $_COOKIE[ 'wp-resetpass-' . COOKIEHASH ];

			if ( ! strpos( $cookie, ':' ) ) {
				charitable_get_notices()->add_error( __( 'Missing password reset key.', 'charitable' ) );
				return false;
			}

			$cookie_parts        = explode( ':', wp_unslash( $cookie ), 2 );
			list( $login, $key ) = array_map( 'sanitize_text_field', $cookie_parts );
			$user                = check_password_reset_key( $key, $login );

			if ( is_wp_error( $user ) ) {
				charitable_get_notices()->add_errors_from_wp_error( $user );
				Charitable_User_Management::get_instance()->set_reset_cookie();
				return false;
			}

			/* Reset key / login is correct, display reset password form with hidden key / login values */
			$this->key   = $key;
			$this->login = $login;

			return true;
		}
	}

endif;
