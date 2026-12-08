<?php
/**
 * Class that manages the display and processing of the profile form.
 *
 * @package   Charitable/Classes/Charitable_Profile_Form
 * @author    David Bisset
 * @copyright Copyright (c) 2023, WP Charitable LLC
 * @license   http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     1.0.0
 * @version   1.6.51
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Charitable_Profile_Form' ) ) :

	/**
	 * Charitable_Profile_Form
	 *
	 * @since 1.0.0
	 */
	class Charitable_Profile_Form extends Charitable_Form {

		/**
		 * Shortcode parameters.
		 *
		 * @var array
		 */
		protected $shortcode_args;

		/**
		 * @var string
		 */
		protected $nonce_action = 'charitable_user_profile';

		/**
		 * @var string
		 */
		protected $nonce_name = '_charitable_user_profile_nonce';

		/**
		 * Action to be executed upon form submission.
		 *
		 * @var string
		 */
		protected $form_action = 'update_profile';

		/**
		 * The current user.
		 *
		 * @var Charitable_User
		 */
		protected $user;

		/**
		 * Create class object.
		 *
		 * @since 1.0.0
		 *
		 * @param array $args User-defined shortcode attributes.
		 */
		public function __construct( $args = array() ) {
			$this->id             = uniqid();
			$this->shortcode_args = $args;

			/* For backwards-compatibility */
			add_action( 'charitable_form_field', array( $this, 'render_field' ), 10, 6 );

			add_filter( 'charitable_user_fields', array( $this, 'add_avatar_field' ), 10, 2 );
			add_filter( 'charitable_profile_update_values', array( $this, 'save_avatar' ), 10, 3 );
		}

		/**
		 * Return the current user's Charitable_User object.
		 *
		 * @since  1.0.0
		 *
		 * @return Charitable_User
		 */
		public function get_user() {
			if ( ! isset( $this->user ) ) {
				$this->user = new Charitable_User( wp_get_current_user() );
			}

			return $this->user;
		}

		/**
		 * Returns the value of a particular key.
		 *
		 * @since  1.0.0
		 * @version 1.8.9.1
		 *
		 * @param  string $key     The key of the data we are searching for.
		 * @param  string $default Optional. The value that will be used if none is set.
		 * @return mixed
		 */
		public function get_user_value( $key, $default = '' ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			if ( isset( $_POST[ $key ] ) ) {
				return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			$value = $this->get_user_prop_or_default( $key, $default );

			/**
			 * Deprecated filter. Use the filter below instead.
			 *
			 * @deprecated 1.8.0
			 *
			 * @since 1.0.0
			 * @since 1.5.7 Deprecated.
			 *
			 * @param string          $value The value.
			 * @param string          $key   The key of the value.
			 * @param Charitable_User $user  Instance of `Charitable_User`.
			 */
			$value = apply_filters( 'charitable_campaign_submission_user_value', $value, $key, $this->get_user() );

			/**
			 * Filter the set value for a particular key.
			 *
			 * @since 1.5.7
			 *
			 * @param string          $value The value.
			 * @param string          $key   The key of the value.
			 * @param Charitable_User $user  Instance of `Charitable_User`.
			 */
			return apply_filters( 'charitable_profile_value', $value, $key, $this->get_user() );
		}

		/**
		 * Return the core user fields.
		 *
		 * @since  1.0.0
		 *
		 * @return array
		 */
		public function get_user_fields() {
			$user_fields = apply_filters(
				'charitable_user_fields',
				array(
					'username'     => array(
						'type'     => 'paragraph',
						'priority' => '',
						'content'  => sprintf(
							/* translators: %s: username */
							__( 'Username: %s.', 'charitable' ),
							$this->get_user()->user_login
						),
					),
					'first_name'   => array(
						'label'    => __( 'First name', 'charitable' ),
						'type'     => 'text',
						'priority' => 4,
						'required' => true,
						'value'    => $this->get_user_value( 'first_name' ),
					),
					'last_name'    => array(
						'label'    => __( 'Last name', 'charitable' ),
						'type'     => 'text',
						'priority' => 6,
						'required' => true,
						'value'    => $this->get_user_value( 'last_name' ),
					),
					'user_email'   => array(
						'label'    => __( 'Email', 'charitable' ),
						'type'     => 'email',
						'required' => true,
						'priority' => 8,
						'value'    => $this->get_user_value( 'user_email' ),
					),
					'organisation' => array(
						'label'    => __( 'Organization', 'charitable' ),
						'type'     => 'text',
						'priority' => 10,
						'required' => false,
						'value'    => $this->get_user_value( 'organisation' ),
					),
					'description'  => array(
						'label'    => __( 'Bio', 'charitable' ),
						'type'     => 'textarea',
						'required' => false,
						'priority' => 12,
						'value'    => $this->get_user_value( 'description' ),
					),
				),
				$this
			);

			uasort( $user_fields, 'charitable_priority_sort' );

			return $user_fields;
		}

		/**
		 * Return the user's address fields.
		 *
		 * @since  1.0.0
		 *
		 * @return array
		 */
		public function get_address_fields() {
			/**
			 * Filter the list of user address fields.
			 *
			 * @since 1.0.0
			 *
			 * @param array                   $fields The fields in the form.
			 * @param Charitable_Profile_Form $form   The profile form.
			 */
			$address_fields = apply_filters(
				'charitable_user_address_fields',
				array(
					'address'   => array(
						'label'    => __( 'Address', 'charitable' ),
						'type'     => 'text',
						'priority' => 22,
						'required' => false,
						'value'    => $this->get_user_value( 'donor_address' ),
					),
					'address_2' => array(
						'label'    => __( 'Address 2', 'charitable' ),
						'type'     => 'text',
						'priority' => 24,
						'required' => false,
						'value'    => $this->get_user_value( 'donor_address_2' ),
					),
					'city'      => array(
						'label'    => __( 'City', 'charitable' ),
						'type'     => 'text',
						'priority' => 26,
						'required' => false,
						'value'    => $this->get_user_value( 'donor_city' ),
					),
					'state'     => array(
						'label'    => __( 'State', 'charitable' ),
						'type'     => 'text',
						'priority' => 28,
						'required' => false,
						'value'    => $this->get_user_value( 'donor_state' ),
					),
					'postcode'  => array(
						'label'    => __( 'Postcode / ZIP code', 'charitable' ),
						'type'     => 'text',
						'priority' => 30,
						'required' => false,
						'value'    => $this->get_user_value( 'donor_postcode' ),
					),
					'country'   => array(
						'label'    => __( 'Country', 'charitable' ),
						'type'     => 'select',
						'options'  => charitable_get_location_helper()->get_countries(),
						'priority' => 32,
						'required' => false,
						'value'    => $this->get_user_value( 'donor_country', charitable_get_option( 'country' ) ),
					),
					'phone'     => array(
						'label'    => __( 'Phone', 'charitable' ),
						'type'     => 'text',
						'priority' => 34,
						'required' => false,
						'value'    => $this->get_user_value( 'donor_phone' ),
					),
				),
				$this
			);

			uasort( $address_fields, 'charitable_priority_sort' );

			return $address_fields;
		}

		/**
		 * Return the social fields.
		 *
		 * @since  1.0.0
		 *
		 * @return array
		 */
		public function get_social_fields() {
			$social_fields = apply_filters(
				'charitable_user_social_fields',
				array(
					'user_url' => array(
						'label'    => __( 'Your Website', 'charitable' ),
						'type'     => 'url',
						'priority' => 42,
						'required' => false,
						'value'    => $this->get_user_value( 'user_url' ),
					),
					'twitter'  => array(
						'label'    => __( 'Twitter / X', 'charitable' ),
						'type'     => 'text',
						'priority' => 44,
						'required' => false,
						'value'    => $this->get_user_value( 'twitter' ),
					),
					'facebook' => array(
						'label'    => __( 'Facebook', 'charitable' ),
						'type'     => 'text',
						'priority' => 46,
						'required' => false,
						'value'    => $this->get_user_value( 'facebook' ),
					),
				),
				$this
			);

			uasort( $social_fields, 'charitable_priority_sort' );

			return $social_fields;
		}

		/**
		 * Maybe add communication preferences fields.
		 *
		 * @since  1.6.2
		 *
		 * @param  array $fields The existing profile form fields.
		 * @return array
		 */
		public function maybe_get_communication_preferences_fields( $fields ) {
			if ( ! charitable_is_contact_consent_activated() ) {
				return $fields;
			}

			$donor = $this->get_user()->get_donor();

			if ( array_key_exists( 'contact_consent', $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$consent = sanitize_text_field( wp_unslash( $_POST['contact_consent'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			} elseif ( is_null( $donor ) ) {
				$consent = false;
			} else {
				$consent = $donor->contact_consent;
			}

			/**
			 * Filter the communication preferences fields.
			 *
			 * @since 1.6.2
			 *
			 * @param array                   $communication_fields List of fields.
			 * @param Charitable_Profile_Form $form                 Instance of `Charitable_Profile_Form`.
			 */
			$communication_fields = apply_filters(
				'charitable_user_communication_preferences_fields',
				array(
					'contact_consent' => array(
						'type'     => 'checkbox',
						'label'    => charitable_get_option( 'contact_consent_label', __( 'Yes, I am happy for you to contact me via email or phone.', 'charitable' ) ),
						'priority' => 8,
						'required' => false,
						'checked'  => $consent,
					),
				),
				$this
			);

			if ( empty( $communication_fields ) ) {
				return $fields;
			}

			uasort( $fields, 'charitable_priority_sort' );

			return array_merge(
				$fields,
				array(
					'communication_fields' => array(
						'legend'   => __( 'Communication Preferences', 'charitable' ),
						'type'     => 'fieldset',
						'fields'   => $communication_fields,
						'priority' => 60,
					),
				)
			);
		}

		/**
		 * Profile fields to be displayed.
		 *
		 * @since  1.0.0
		 *
		 * @return array[]
		 */
		public function get_fields() {
			$fields = apply_filters(
				'charitable_user_profile_fields',
				array(
					'user_fields'     => array(
						'legend'   => __( 'Your Details', 'charitable' ),
						'type'     => 'fieldset',
						'fields'   => $this->get_user_fields(),
						'priority' => 0,
					),
					'password_fields' => array(
						'legend'   => __( 'Change Your Password', 'charitable' ),
						'type'     => 'fieldset',
						'fields'   => $this->get_password_fields(),
						'priority' => 10,
					),
					'address_fields'  => array(
						'legend'   => __( 'Your Address', 'charitable' ),
						'type'     => 'fieldset',
						'fields'   => $this->get_address_fields(),
						'priority' => 20,
					),
					'social_fields'   => array(
						'legend'   => __( 'Your Social Profiles', 'charitable' ),
						'type'     => 'fieldset',
						'fields'   => $this->get_social_fields(),
						'priority' => 40,
					),
				),
				$this
			);

			$fields = $this->maybe_get_communication_preferences_fields( $fields );

			uasort( $fields, 'charitable_priority_sort' );

			return $fields;
		}

		/**
		 * Retrieve hidden fields.
		 *
		 * @since  1.6.2
		 *
		 * @return array
		 */
		public function get_hidden_fields() {
			return array_merge(
				parent::get_hidden_fields(),
				array(
					'current_email' => $this->get_user()->get_email(),
				)
			);
		}

		/**
		 * The fields displayed on the password form.
		 *
		 * @since  1.4.0
		 *
		 * @return array[]
		 */
		public function get_password_fields() {
			$password_fields = apply_filters(
				'charitable_user_profile_password_fields',
				array(
					'current_pass'     => array(
						'priority' => 2,
						'type'     => 'password',
						'label'    => __( 'Current Password (leave blank to leave unchanged)', 'charitable' ),
						'value'    => '',
						'required' => false,
					),
					'user_pass'        => array(
						'priority' => 4,
						'type'     => 'password',
						'label'    => __( 'New Password (leave blank to leave unchanged)', 'charitable' ),
						'required' => false,
					),
					'user_pass_repeat' => array(
						'priority' => 6,
						'type'     => 'password',
						'label'    => __( 'New Password (again)', 'charitable' ),
						'required' => false,
					),
				),
				$this
			);

			uasort( $password_fields, 'charitable_priority_sort' );

			return $password_fields;
		}

		/**
		 * Update profile after form submission.
		 *
		 * @since  1.0.0
		 *
		 * @return void
		 */
		public static function update_profile() {
			$form = new Charitable_Profile_Form();

			if ( ! $form->validate_nonce() || ! $form->validate_honeypot() ) {
				charitable_get_notices()->add_error( __( 'Unfortunately, we were unable to verify your form submission. Please reload the page and try again.', 'charitable' ) );
				return;
			}

			$user = $form->get_user();

			/* Verify that the user is logged in. */
			if ( 0 == $user->ID ) {
				return;
			}

			$fields = $form->get_merged_fields();

			/**
			 * Filter the profile values.
			 */
			$submitted = apply_filters(
				'charitable_profile_update_values',
				$form->get_submitted_values(),
				$fields,
				$form
			);

			/* Remove the current_pass and user_pass_repeat fields, if set. */
			unset(
				$submitted['current_pass'],
				$submitted['user_pass_repeat']
			);

			/*
			 * An identity field that was not submitted cannot have been validated.
			 *
			 * The checks below read $_POST while the write at the end of this method uses
			 * $submitted, which has already been through the charitable_profile_update_values
			 * filter. A callback on that filter could therefore introduce a password or email
			 * address that is_changing_password() and is_changing_email() never see, and it
			 * would be written without ever being validated. Nothing in Lite does this, but
			 * the filter is public and addons hook it.
			 *
			 * @since 1.8.15.3
			 */
			foreach ( array( 'user_pass', 'user_email' ) as $charitable_identity_field ) {
				if ( ! isset( $_POST[ $charitable_identity_field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
					unset( $submitted[ $charitable_identity_field ] );
				}
			}

			$valid = $form->check_required_fields( $fields );

			if ( $valid && $form->is_changing_password() ) {
				$valid = $form->validate_password_change();
			}

			if ( $valid && $form->is_changing_email() ) {
				$valid = $form->validate_email_change();
			}

			if ( $valid ) {
				$user->update_profile( $submitted, array_keys( $fields ) );

				charitable_get_notices()->add_success( __( 'Your profile has been updated.', 'charitable' ) );

				do_action( 'charitable_profile_updated', $submitted, $fields, $form );
			}
		}

		/**
		 * Check whether the password is being changed.
		 *
		 * @since  1.4.0
		 *
		 * @return boolean
		 */
		public function is_changing_password() {
			/*
			 * Whether a password change is being attempted is decided by the new password
			 * alone. This used to also return false when current_pass was empty, which meant
			 * an omitted current password skipped validate_password_change() entirely -- and
			 * update_profile() still passed user_pass through to wp_update_user(), so the
			 * password changed with no identity check at all. The current password is a
			 * requirement of the change, so it is validated below rather than used to decide
			 * whether to validate.
			 *
			 * @since 1.8.15.3 No longer short-circuits on a missing current password.
			 */

			/*
			 * is_string(), not a (string) cast: user_pass[]=x would otherwise stringify
			 * to "Array" and be treated as a password change.
			 *
			 * A non-empty repeat counts too, even with the new password left blank.
			 * Keying on user_pass alone meant a donor who filled only "New Password
			 * (again)" -- the two boxes render adjacent, and the first is labelled
			 * "leave blank to leave unchanged" -- skipped validate_password_change()
			 * entirely, had user_pass_repeat discarded unread, and was shown a success
			 * notice for a password that never changed. Counting it here sends that
			 * submission through validate_password_change() so it is refused instead of
			 * reported as a success. Note which refusal it gets: with the Current
			 * Password box also blank -- the shape a donor who typed in the wrong box
			 * actually sends -- it stops at the current-password gate and reads "Your
			 * current password is required to change your password", not "New passwords
			 * did not match". Correct to refuse, but it does not point at the box they
			 * used; a clearer message for that specific shape is worth its own change.
			 *
			 * @since 1.8.15.4
			 */

			/*
			 * MissingUnslash is suppressed, not satisfied. WordPress hashes the slashed
			 * password, so a password read for comparison must stay slashed --
			 * wp_unslash() here would make every donor whose password contains a quote
			 * or a backslash fail their own password check. These two values are only
			 * ever tested for emptiness and compared with each other.
			 */
			// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$charitable_new_pass    = isset( $_POST['user_pass'] ) ? $_POST['user_pass'] : null;
			$charitable_repeat_pass = isset( $_POST['user_pass_repeat'] ) ? $_POST['user_pass_repeat'] : null;
			// phpcs:enable

			if ( is_string( $charitable_new_pass ) && '' !== $charitable_new_pass ) {
				return true;
			}

			return is_string( $charitable_repeat_pass ) && '' !== $charitable_repeat_pass;
		}

		/**
		 * Changes a password if the current password is correct and the repeat matches the new password.
		 *
		 * @since  1.4.0
		 * @version 1.8.15.3 A missing current password is refused rather than skipped.
		 *
		 * @return boolean
		 */
		public function validate_password_change() {
			/*
			 * Deliberately NOT wp_unslash()'d.
			 *
			 * wp_magic_quotes() slashes $_POST, and WordPress hashes the slashed string:
			 * edit_user() does `trim( $_POST['pass1'] )` and wp_signon() does
			 * `$_POST['pwd']`, both raw, and wp_update_user() hashes what it is handed.
			 * Core only ever unslashes a password to reject backslashes. So the stored
			 * hash is over the slashed form, and unslashing here before comparing made
			 * wp_check_password() fail for every password containing a quote or a
			 * backslash -- locking that donor out of changing their password or email
			 * through this form permanently, since a password set here would be stored
			 * slashed too.
			 *
			 * @since 1.8.15.3
			 */
			$current_pass = isset( $_POST['current_pass'] ) && is_string( $_POST['current_pass'] ) ? $_POST['current_pass'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

			/* The current password must be supplied. */
			if ( '' === $current_pass ) {
				charitable_get_notices()->add_error( __( 'Your current password is required to change your password.', 'charitable' ) );
				return false;
			}

			/* The current password must be correct. */
			if ( ! wp_check_password( $current_pass, $this->get_user()->user_pass ) ) {
				charitable_get_notices()->add_error( __( 'Current password is incorrect.', 'charitable' ) );
				return false;
			}

			/*
			 * The new password must match the repeat, which is now mandatory.
			 *
			 * This comparison used to sit inside if ( isset( $_POST['user_pass_repeat'] ) ),
			 * so simply omitting the field skipped confirmation altogether and the
			 * password changed on the strength of user_pass alone. That is the same
			 * shape as the current_pass hole closed in 1.8.15.3, and the field is
			 * declared 'required' => false, so check_required_fields() does not catch
			 * its absence either. This function only runs when is_changing_password()
			 * is true, so a repeat is always expected by the time we get here.
			 *
			 * Strict, and both must be strings. Under the previous loose !=, '1e3'
			 * and '1000' compared equal numerically, so a mismatched pair passed and
			 * the donor got a password they never typed. An array for either value
			 * fails here rather than being cast.
			 *
			 * Required only when the form actually offers the field.
			 * charitable_user_profile_password_fields is public, so a site may have
			 * removed the repeat deliberately; demanding a field its own form never
			 * renders would break password changes there outright. Where the field
			 * is present -- which is every stock install -- it is now mandatory.
			 *
			 * Presence is read from the RENDERED fields, not from get_password_fields().
			 * There are two public filters over this fieldset and an earlier revision of
			 * this release consulted only one of them: removing the repeat through the
			 * sibling charitable_user_profile_fields filter left get_password_fields()
			 * still listing it, so the form rendered without the field while the
			 * validator went on demanding it -- which is exactly the lockout this clause
			 * exists to prevent, reached through the other filter.
			 *
			 * get_merged_fields() rather than get_fields()['password_fields']['fields'].
			 * Reading that literal key found the field only while it stayed in a fieldset
			 * of that name, so a site that merged or renamed fieldsets through the same
			 * public filter still rendered the repeat while the validator stopped seeing
			 * it -- dropping the requirement instead of honouring it. Merging flattens
			 * every fieldset, so the field is found wherever it has been put. It is also
			 * the call update_profile() has already made this request, where reading
			 * get_fields() again meant a fourth full rebuild of the fieldset -- and with
			 * it a fourth blocking gravatar lookup, because add_avatar_field() re-fetches
			 * even on a cached hit.
			 *
			 * Read from the field definitions, never from $_POST: deciding this from the
			 * submission would let an attacker drop the confirmation simply by omitting
			 * the field.
			 *
			 * @since 1.8.15.4 The repeat is required rather than optional.
			 */
			$charitable_repeat_offered = array_key_exists( 'user_pass_repeat', $this->get_merged_fields() );

			// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$charitable_repeat_pass = isset( $_POST['user_pass_repeat'] ) ? $_POST['user_pass_repeat'] : null;
			$charitable_new_pass    = isset( $_POST['user_pass'] ) ? $_POST['user_pass'] : '';
			// phpcs:enable

			if ( ! $charitable_repeat_offered && is_null( $charitable_repeat_pass ) ) {
				return true;
			}

			if ( ! is_string( $charitable_repeat_pass )
				|| ! is_string( $charitable_new_pass )
				|| $charitable_repeat_pass !== $charitable_new_pass ) {
				charitable_get_notices()->add_error( __( 'New passwords did not match.', 'charitable' ) );
				return false;
			}

			return true;
		}

		/**
		 * Check whether the email address is being changed.
		 *
		 * @since  1.6.2
		 *
		 * @return boolean
		 */
		public function is_changing_email() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			if ( ! isset( $_POST['user_email'] ) || empty( $_POST['user_email'] ) ) {
				return false;
			}

			$submitted = sanitize_email( wp_unslash( $_POST['user_email'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			/*
			 * Compare against the address actually stored for the account.
			 *
			 * This used to compare user_email against the current_email hidden field, so both
			 * sides of the comparison came from the request. Submitting the two as equal made
			 * this return false, validate_email_change() never ran, and the "this email address
			 * is already in use" check was skipped -- which let an account be repointed at an
			 * existing guest donor's address. Because is_from_current_user() treats a verified
			 * address as proof of identity, that handed over the donor's donations and the
			 * personal details stored against them.
			 *
			 * wp_users.user_email is the right side of the comparison, not get_email(), which
			 * returns the linked donor record's address when one exists. user_email is what
			 * is_from_current_user() compares, so it is what has to be guarded here.
			 *
			 * @since 1.8.15.3 No longer trusts the submitted current_email field.
			 */
			return $submitted !== $this->get_user()->user_email;
		}

		/**
		 * Validate the email change.
		 *
		 * @since  1.6.2
		 * @version 1.8.9.1
		 *
		 * @return boolean
		 */
		public function validate_email_change() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			$user_email = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			if ( empty( $user_email ) ) {
				return false;
			}

			/*
			 * Changing the address a donation receipt and a password reset are sent to is a
			 * change of identity, so it requires the current password. Without this, anyone
			 * holding a donor's session -- a shared or unattended browser, a stolen cookie --
			 * can repoint the account at an address they control and then take it over
			 * permanently through a password reset.
			 *
			 * WordPress core protects its own profile screen by emailing a confirmation link
			 * to the new address. That proves the new address exists, not that the person
			 * asking is the account holder, so it does not close this. The password does.
			 *
			 * @since 1.8.15.3
			 */
			// Not wp_unslash()'d, for the reason given in validate_password_change().
			$current_pass = isset( $_POST['current_pass'] ) && is_string( $_POST['current_pass'] ) ? $_POST['current_pass'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

			if ( '' === $current_pass || ! wp_check_password( $current_pass, $this->get_user()->user_pass ) ) {
				charitable_get_notices()->add_error(
					__( 'Your current password is required to change your email address.', 'charitable' )
				);
				return false;
			}

			if ( 0 != charitable_get_donor_id_by_email( $user_email ) ) {
				charitable_get_notices()->add_error(
					__( 'This email address is already in use.', 'charitable' )
				);
				return false;
			}

			return true;
		}

		/**
		 * Return a user's set value for a particular value, or return the default value.
		 *
		 * @since  1.5.7
		 *
		 * @param  string $key     The property we're getting the value for.
		 * @param  string $default The fallback value.
		 * @return string
		 */
		protected function get_user_prop_or_default( $key, $default ) {
			$user = $this->get_user();

			return $user && $user->has_prop( $key ) ? $user->get( $key ) : $default;
		}

		/**
		 * Add the charitable_user_profile_after_fields hook but fire off a deprecated notice.
		 *
		 * @deprecated 1.4.0
		 * @since  1.4.0
		 *
		 * @return void
		 */
		public static function add_deprecated_charitable_user_profile_after_fields_hook( $form ) {
			if ( ! has_action( 'charitable_user_profile_after_fields' ) ) {
				return;
			}

			charitable_get_deprecated()->doing_it_wrong(
				__METHOD__,
				__( 'charitable_user_profile_after_fields hook has been removed. Use charitable_form_after_fields instead.', 'charitable' ),
				'1.4.0'
			);

			if ( 'Charitable_Profile_Form' == get_class( $form ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
				do_action( 'charitable_user_profile_after_fields', $form );
			}
		}

		/**
		 * Add avatar section to user profile form.
		 *
		 * @param   array[]                 $fields The fields in the form.
		 * @param   Charitable_Profile_Form $form  The profile form object.
		 * @return  array[]
		 * @access  public
		 * @since   1.0.0
		 */
		public function add_avatar_field( $fields, $form ) {
			$user        = $form->get_user();
			$user_avatar = new Charitable_User_Avatar();
			$avatar      = $user_avatar->get_user_avatar( false, $user );

			if ( ! $avatar && charitable_user_has_gravatar( $user->user_email ) ) {
				$avatar = get_avatar( $user->ID, 100 );
			}

			$fields['avatar'] = apply_filters(
				'charitable_user_avatar_field_args',
				array(
					'label'     => __( 'Your Profile Photo', 'charitable' ),
					'type'      => 'picture',
					'uploader'  => true,
					'size'      => 100,
					'value'     => $avatar,
					'priority'  => 14,
					'fullwidth' => true,
				)
			);

			return $fields;
		}

		/**
		 * Upload avatar and add file fields to the submitted fields.
		 *
		 * @param   array                   $submitted The values submitted by the user.
		 * @param   array[]                 $fields    The fields in the form.
		 * @param   Charitable_Profile_Form $form      The profile form object.
		 * @return  array
		 * @access  public
		 * @since   1.0.0
		 */
		public function save_avatar( $submitted, $fields, $form ) {
			$user_id      = (int) $form->get_user()->ID;
			$files_avatar = isset( $_FILES['avatar'] ) ? $_FILES['avatar'] : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$has_upload   = is_array( $files_avatar )
				&& ! empty( $files_avatar['name'] )
				&& UPLOAD_ERR_NO_FILE !== (int) ( $files_avatar['error'] ?? UPLOAD_ERR_NO_FILE );

			if ( $has_upload ) {
				$attachment_id = $form->upload_post_attachment( 'avatar', 0 );

				if ( is_wp_error( $attachment_id ) ) {
					return $submitted;
				}

				$submitted['avatar'] = (int) $attachment_id;

				// Delete the previously stored avatar — only if it belongs to this user.
				// Without this ownership check, a poisoned 'avatar' user-meta value
				// (planted by a no-file submission, see below) would chain into
				// wp_delete_attachment() on an attacker-chosen attachment ID.
				$old_avatar = get_user_meta( $user_id, 'avatar', true );
				if ( ! empty( $old_avatar )
					&& $this->user_owns_attachment( $user_id, (int) $old_avatar ) ) {
					wp_delete_attachment( (int) $old_avatar );
				}

				update_user_meta( $user_id, 'avatar', (int) $attachment_id );

				return $submitted;
			}

			// No file in $_FILES. The avatar uploader (plupload) uploads the image
			// asynchronously and posts the resulting attachment ID as a hidden field
			// value, so the normal "change avatar" flow lands here with the new ID and
			// no $_FILES — we must not reject it.
			//
			// Block meta poisoning: only persist an attachment the submitting user
			// actually owns (a no-op re-save of their current avatar is also allowed).
			// An attacker-supplied ID owned by someone else is discarded so it cannot
			// be stored in user meta and later weaponised into wp_delete_attachment()
			// on a subsequent $_FILES submission.
			$current = (int) get_user_meta( $user_id, 'avatar', true );
			$posted  = array_key_exists( 'avatar', $submitted ) ? $submitted['avatar'] : null;

			// Absent, empty, or non-scalar value means the avatar was cleared. The
			// non-scalar guard blocks array poisoning (e.g. avatar[]=foo would
			// otherwise coerce via (int) to 1 and bypass the ownership check below).
			if ( null === $posted || '' === $posted || ! is_scalar( $posted ) ) {
				/* The picture has been removed. */
				$submitted['avatar'] = '';
				return $submitted;
			}

			$posted = (int) $posted;

			// Discard anything that is neither the current avatar nor an attachment
			// this user owns.
			if ( $posted !== $current && ! $this->user_owns_attachment( $user_id, $posted ) ) {
				$submitted['avatar'] = $current ?: '';
				return $submitted;
			}

			$submitted['avatar'] = $posted;

			return $submitted;
		}

		/**
		 * Verify the given user owns the given attachment.
		 *
		 * @since  1.8.11.2
		 *
		 * @param  int $user_id       The user ID.
		 * @param  int $attachment_id The attachment ID.
		 * @return bool
		 */
		private function user_owns_attachment( $user_id, $attachment_id ) {
			if ( $user_id <= 0 || $attachment_id <= 0 ) {
				return false;
			}

			$attachment = get_post( $attachment_id );

			return $attachment instanceof WP_Post
				&& 'attachment' === $attachment->post_type
				&& (int) $attachment->post_author === (int) $user_id;
		}
	}

endif;
