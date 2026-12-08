<?php
/**
 * Donation form model class.
 *
 * @package   Charitable/Classes/Charitable_Donation_Form
 * @author    David Bisset
 * @copyright Copyright (c) 2023, WP Charitable LLC
 * @license   http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     1.0.0
 * @version   1.6.60
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Charitable_Donation_Form' ) ) :

	/**
	 * Charitable_Donation_Form
	 *
	 * @since  1.0.0
	 */
	class Charitable_Donation_Form extends Charitable_Form implements Charitable_Donation_Form_Interface {

		/**
		 * The current campaign.
		 *
		 * @since 1.0.0
		 *
		 * @var   Charitable_Campaign
		 */
		protected $campaign;

		/**
		 * The current user, or false if the user is not logged in.
		 *
		 * @since 1.0.0
		 *
		 * @var   Charitable_User|false
		 */
		protected $user;

		/**
		 * Form fields.
		 *
		 * @since 1.0.0
		 *
		 * @var   array
		 */
		protected $form_fields;

		/**
		 * Nonce action.
		 *
		 * @since 1.0.0
		 *
		 * @var   string
		 */
		protected $nonce_action = 'charitable_donation';

		/**
		 * Nonce name.
		 *
		 * @since 1.0.0
		 *
		 * @var   string
		 */
		protected $nonce_name = '_charitable_donation_nonce';

		/**
		 * Action to be executed upon form submission.
		 *
		 * @since 1.0.0
		 *
		 * @var   string
		 */
		protected $form_action = 'make_donation';

		/**
		 * Value to indicate whether the user has all required fields filled out.
		 *
		 * @since 1.0.0
		 *
		 * @var   boolean
		 */
		protected $user_has_required_fields;

		/**
		 * Flag thrown when the form submission has been validated.
		 *
		 * @since 1.0.0
		 *
		 * @var   boolean
		 */
		protected $validated = false;

		/**
		 * Whether the form submission is valid.
		 *
		 * @since 1.0.0
		 *
		 * @var   boolean
		 */
		protected $valid;

		/**
		 * Cached merged fields array.
		 *
		 * @since 1.0.0
		 *
		 * @var   array
		 */
		protected $merged_fields;

		/**
		 * Create a donation form object.
		 *
		 * @since 1.0.0
		 * @since 1.5.0 $campaign argument became optional. Previously it was required.
		 * @since 1.8.2 Added minimum donation amount notice display option.
		 *
		 * @param Charitable_Campaign|null $campaign Optional. Campaign receiving the donation, or NULL if
		 *                                           the campaign will be selected in the form.
		 */
		public function __construct( Charitable_Campaign $campaign = null ) {
			$this->campaign = $campaign;
			$this->id       = uniqid();

			// paypal_commerce_connection_check() registers the filters that hide
			// PayPal Commerce from the donor-facing gateway list when no seller
			// is connected, and that swap the no-active-gateways notice for a
			// donor-friendly fallback. Both filters must register BEFORE
			// setup_payment_fields() evaluates the active-gateway count — that
			// branch only fires (and thus only triggers the friendly fallback)
			// when the gateway count drops to zero, which depends on the filter
			// already being wired.
			$this->paypal_commerce_connection_check();
			$this->setup_payment_fields();
			$this->check_test_mode();
			$this->stripe_key_check();
			$this->square_connection_check();

			/* For backwards-compatibility */
			add_action( 'charitable_form_field', array( $this, 'render_field' ), 10, 6 );
			/* added in 1.7.0.4 */
			if ( 'below_donation_title' === charitable_get_option( 'donation_form_minimal_amount_notice_display', false ) ) {
				add_action( 'charitable_after_donation_amount_wrapper_header', array( $this, 'minimum_max_donation_amount_notice' ), 10, 2 );
			} elseif ( 'above_donation_title' === charitable_get_option( 'donation_form_minimal_amount_notice_display', false ) || 'after_donation_title' === charitable_get_option( 'donation_form_minimal_amount_notice_display', false ) ) {
				add_action( 'charitable_before_donation_amount_wrapper_header', array( $this, 'minimum_max_donation_amount_notice' ), 10, 2 );
			}
		}

		/**
		 * Returns the campaign associated with this donation form object.
		 *
		 * @since  1.0.0
		 * @since  1.5.0 May now return NULL when the donation form was set up without a campaign.
		 *
		 * @return Charitable_Campaign|null
		 */
		public function get_campaign() {
			return $this->campaign;
		}

		/**
		 * Return the form template, which is the look. Right now, the default is false with "minimal as the beta.
		 *
		 * @since  1.8.3.5
		 *
		 * @return string
		 */
		public function get_form_template() {
			return charitable_get_option( 'donation_form_template', false );
		}

		/**
		 * Return the current user.
		 *
		 * @since  1.0.0
		 *
		 * @return Charitable_User|false Object if the user is logged in. False otherwise.
		 */
		public function get_user() {
			if ( ! isset( $this->user ) ) {
				$user       = wp_get_current_user();
				$this->user = $user->ID ? new Charitable_User( $user ) : false;
			}

			return $this->user;
		}

		/**
		 * Returns the set value for a particular user field.
		 *
		 * @since  1.0.0
		 * @version 1.8.9.1
		 *
		 * @param  string $key     The field key.
		 * @param  string $default Optional. The value that will be used if none is set.
		 * @return mixed
		 */
		public function get_user_value( $key, $default = '' ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			if ( isset( $_POST[ $key ] ) ) {
				return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			$donation_id = $this->get_validated_donation_id();

			if ( $donation_id ) {
				$donation = charitable_get_donation( $donation_id );
				$value    = $donation->get_donor()->get_donor_meta( $key );

				if ( $value ) {
					return $value;
				}
			}

			if ( ! $this->get_user() || ! $this->get_user()->has_prop( $key ) ) {
				return $default;
			}

			return $this->get_user()->get( $key );
		}

		/**
		 * Returns the fields related to the person making the donation.
		 *
		 * @since  1.0.0
		 *
		 * @return array
		 */
		public function get_user_fields() {
			/**
			 * Filter the donor fields.
			 *
			 * @since 1.0.0
			 *
			 * @param array                    $fields Set of donor fields.
			 * @param Charitable_Donation_Form $form   Instance of `Charitable_Donation_Form`.
			 */
			$fields = apply_filters( 'charitable_donation_form_user_fields', $this->get_sanitized_donation_fields( 'user' ), $this );
			$fields = $this->hide_non_required_user_fields( $fields );

			uasort( $fields, 'charitable_priority_sort' );

			return $fields;
		}

		/**
		 * Returns the fields related to the person making the donation.
		 *
		 * @since  1.6.0
		 *
		 * @return array
		 */
		public function get_meta_fields() {
			/**
			 * Filter the meta fields.
			 *
			 * @since 1.6.0
			 *
			 * @param array                    $fields Set of meta fields.
			 * @param Charitable_Donation_Form $form   Instance of `Charitable_Donation_Form`.
			 */
			$fields = apply_filters( 'charitable_donation_form_meta_fields', $this->get_sanitized_donation_fields( 'meta' ), $this );

			uasort( $fields, 'charitable_priority_sort' );

			return $fields;
		}

		/**
		 * Return donation fields for a particular section.
		 *
		 * @since  1.6.0
		 * @since  1.6.1 Changed access to public.
		 *
		 * @param  string $section The section of the donation form we need fields for.
		 * @return array
		 */
		public function get_sanitized_donation_fields( $section ) {
			$fields = charitable()->donation_fields()->get_donation_form_fields( $section );

			if ( empty( $fields ) ) {
				return array();
			}

			$keys = array_keys( $fields );

			return array_combine(
				$keys,
				array_map( array( $this, 'set_field_value' ), wp_list_pluck( $fields, 'donation_form' ), $keys )
			);
		}

		/**
		 * Only show the required user fields if that option was enabled by the site admin.
		 *
		 * @since  1.2.0
		 *
		 * @param  array $fields The user fields.
		 * @return array[]
		 */
		public function hide_non_required_user_fields( $fields ) {
			if ( ! charitable_get_option( 'donation_form_minimal_fields', false ) ) {
				return $fields;
			}

			return array_filter( $fields, array( $this, 'filter_required_fields' ) );
		}

		/**
		 * Return fields used for account creation.
		 *
		 * By default, this just returns the password field. You can include a username
		 * field with ...
		 *
		 * @since  1.0.0
		 *
		 * @return array
		 */
		public function get_user_account_fields() {
			$account_fields = array(
				'user_pass' => array(
					'label'                 => __( 'Password', 'charitable' ),
					'type'                  => 'password',
					'priority'              => 4,
					'required'              => true,
					'requires_registration' => true,
					'data_type'             => 'user',
				),
			);

			if ( apply_filters( 'charitable_donor_usernames', false ) ) {
				$account_fields['user_login'] = array(
					'label'                 => __( 'Username', 'charitable' ),
					'type'                  => 'text',
					'priority'              => 2,
					'required'              => true,
					'requires_registration' => true,
					'data_type'             => 'user',
				);
			}

			return $account_fields;
		}

		/**
		 * Returns the donation fields.
		 *
		 * @since  1.0.0
		 *
		 * @return array[]
		 */
		public function get_donation_fields() {
			$fields = array(
				'donation_amount' => array(
					'type'     => 'donation-amount',
					'priority' => 4,
					'required' => false,
				),
			);

			/**
			 * Filter the donation amount fields.
			 *
			 * @since 1.0.0
			 *
			 * @param array                    $fields The list of fields.
			 * @param Charitable_Donation_Form $form   Instance of `Charitable_Donation_Form`.
			 */
			$fields = apply_filters( 'charitable_donation_form_donation_fields', $fields, $this );

			uasort( $fields, 'charitable_priority_sort' );

			return $fields;
		}

		/**
		 * Return the donation form fields.
		 *
		 * @since  1.0.0
		 * @version 1.8.3.5
		 *
		 * @return array[]
		 */
		public function get_fields() {
			$fields = array(
				'donation_fields' => array(
					'legend'         => _x( 'Your Donation', 'donation form amount section header', 'charitable' ),
					'type'           => 'donation-amount-wrapper',
					'fields'         => $this->get_donation_fields(),
					'priority'       => 20,
					'multi_currency' => true,
				),
				'details_fields'  => array(
					'legend'   => __( 'Details', 'charitable' ),
					'type'     => 'details-fields',
					'class'    => 'fieldset',
					'priority' => 40,
					'fields'   => array(
						'donor_fields' => array(
							'type'     => 'donor-fields',
							'fields'   => $this->get_user_fields(),
							'priority' => 44,
						),
						'meta_fields'  => array(
							'type'     => 'meta-fields',
							'fields'   => $this->get_meta_fields(),
							'priority' => 48,
						),
					),
				),
			);

			$fields = $this->maybe_add_terms_conditions_fields( $fields );

			$fields = $this->maybe_add_minimum_donation_amount( $fields );

			/**
			 * Filter the donation form fields.
			 *
			 * @since 1.0.0
			 *
			 * @param array                    $fields The donation form fields.
			 * @param Charitable_Donation_Form $form   This instance of `Charitable_Donation_Form`.
			 */
			$fields = apply_filters( 'charitable_donation_form_fields', $fields, $this );

			uasort( $fields, 'charitable_priority_sort' );

			return $fields;
		}

		/**
		 * Add payment fields to the donation form if necessary.
		 *
		 * @since  1.0.0
		 *
		 * @param  array[] $fields All existing fields in the donation form.
		 * @return array[]
		 */
		public function add_payment_fields( $fields ) {
			$gateways_helper    = charitable_get_helper( 'gateways' );
			$default_gateway    = $gateways_helper->get_default_gateway();
			$gateways           = array();
			$has_gateway_fields = false;

			foreach ( $gateways_helper->get_active_gateways() as $gateway_id => $gateway_class ) {
				$gateway        = new $gateway_class();
				$gateway_fields = $this->add_credit_card_fields( array(), $gateway );

				/**
				 * Filter the gateway fields.
				 *
				 * @since 1.0.0
				 *
				 * @param array              $gateway_fields List of gateway fields.
				 * @param Charitable_Gateway $gateway        Instance of `Charitable_Gateway`.
				 */
				$gateway_fields          = apply_filters( 'charitable_donation_form_gateway_fields', $gateway_fields, $gateway );
				$has_gateway_fields      = $has_gateway_fields || ! empty( $gateway_fields );
				$gateways[ $gateway_id ] = array(
					'label'  => $gateway->get_label(),
					'fields' => $gateway_fields,
				);
			}

			/* Add the payment section if there are gateway fields to be filled out. */
			if ( $has_gateway_fields || count( $gateways ) > 1 ) {
				$fields['payment_fields'] = array(
					'type'     => 'gateway-fields',
					'legend'   => __( 'Payment', 'charitable' ),
					'default'  => $default_gateway,
					'gateways' => $gateways,
					'priority' => 60,
				);
			}

			return $fields;
		}

		/**
		 * Include a paragraph showing the currently set donation
		 * amount before the amount form, if one is set.
		 *
		 * @since  1.4.14
		 * @since  1.5.0 $fields argument deprecated and return
		 *               type changed to string.
		 *
		 * @return string
		 */
		public function maybe_show_current_donation_amount() {
			if ( ! $this->get_campaign() ) {
				return '';
			}

			$amount = $this->get_campaign()->get_donation_amount_in_session();

			if ( ! $amount ) {
				$content = charitable_template_from_session_content(
					'donation_form_current_amount_text',
					array(
						'campaign_id' => $this->get_campaign()->ID,
						'form_id'     => $this->get_form_identifier(),
					),
					''
				);
			} elseif ( defined( 'CHARITABLE_DISABLE_SHOW_CURRENT_DONATION_AMOUNT' ) && CHARITABLE_DISABLE_SHOW_CURRENT_DONATION_AMOUNT ) {
					$content = charitable_template_from_session_content(
						'donation_form_current_amount_text',
						array(
							'campaign_id' => $this->get_campaign()->ID,
							'form_id'     => $this->get_form_identifier(),
						),
						''
					);
			} else {
				$content = charitable_template_donation_form_current_amount_text( $amount, $this->get_form_identifier(), $this->get_campaign()->ID );
			}

			return $content;
		}

		/**
		 * Add credit card fields to the donation form if this gateway requires it.
		 *
		 * @since  1.0.0
		 *
		 * @param  array[]            $fields  Current gateway fields. Deprecated as of 1.5.0.
		 * @param  Charitable_Gateway $gateway Instance of `Charitable_Gateway`.
		 * @return array[]
		 */
		public function add_credit_card_fields( $fields, Charitable_Gateway $gateway ) {
			if ( $gateway->supports( 'credit-card' ) ) {
				$fields = array_merge( $fields, $gateway->get_credit_card_fields() );
			}

			return $fields;
		}

		/**
		 * Render the donation form.
		 *
		 * @since   1.0.0
		 * @version 1.8.3.6 added get_form_template()
		 *
		 * @return void
		 */
		public function render() {
			charitable_template(
				'donation-form/form-donation.php',
				array(
					'campaign'      => $this->get_campaign(),
					'form_template' => $this->get_form_template(),
					'form'          => $this,
				)
			);
		}

		/**
		 * Return the validated donation ID.
		 *
		 * The donation is picked from a GET parameter or a POST. Either way,
		 * the donation ID is checked to ensure it corresponds to a donation
		 * and one that the current user should have access to.
		 *
		 * @since  1.5.14
		 * @version 1.8.9.1
		 *
		 * @return int
		 */
		public function get_validated_donation_id() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing
			if ( array_key_exists( 'donation_id', $_GET ) ) {
				$donation_id = intval( wp_unslash( $_GET['donation_id'] ) );
			} elseif ( array_key_exists( 'ID', $_POST ) ) {
				$donation_id = intval( wp_unslash( $_POST['ID'] ) );
			} else {
				// phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing
				return 0;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing

			if ( charitable_user_can_access_donation( $donation_id ) ) {
				return $donation_id;
			}

			return 0;
		}

		/**
		 * Adds hidden fields to the start of the donation form.
		 *
		 * @since  1.5.0
		 *
		 * @return array
		 */
		public function get_hidden_fields() {
			$fields = parent::get_hidden_fields();

			if ( ! is_null( $this->campaign ) ) {
				$fields['campaign_id'] = $this->campaign->ID;
				$fields['description'] = get_the_title( $this->campaign->ID );
			}

			$fields['ID'] = $this->get_validated_donation_id();

			/**
			 * Filter the hidden fields in the donation form.
			 *
			 * @since 1.0.0
			 *
			 * @param string[]                 $fields The hidden fields as key=>value pairs.
			 * @param Charitable_Donation_Form $form   The donation form instance.
			 */
			return apply_filters( 'charitable_donation_form_hidden_fields', $fields, $this );
		}

		/**
		 * Set the gateway as a hidden field when there is only one gateway.
		 *
		 * @since  1.0.0
		 *
		 * @param  string[] $fields The hidden fields as key=>value pairs.
		 * @return string[]
		 */
		public function add_hidden_gateway_field( $fields ) {
			$gateways = charitable_get_helper( 'gateways' )->get_active_gateways();

			if ( count( $gateways ) !== 1 ) {
				return $fields;
			}

			$gateway_keys = array_keys( $gateways );

			$fields['gateway'] = $gateway_keys[0];

			return $fields;
		}

		/**
		 * Add a password field to the end of the form.
		 *
		 * @since  1.0.0
		 *
		 * @param  Charitable_Donation_Form $form This instance of `Charitable_Donation_Form`.
		 * @return void
		 */
		public function add_password_field( $form ) {
			if ( ! $form->is_current_form( $this->id ) ) {
				return;
			}

			/* Make sure we are not logged in. */
			if ( 0 !== wp_get_current_user()->ID ) {
				return;
			}

			charitable_template( 'donation-form/user-login-fields.php' );
		}

		/**
		 * Validate the form submission.
		 *
		 * @since  1.0.0
		 *
		 * @return boolean
		 */
		public function validate_submission() {
			/* If we have already validated the submission, return the value. */
			if ( $this->validated ) {
				return $this->valid;
			}

			$this->validated = true;

			$this->valid = $this->validate_security_check()
				&& $this->check_required_fields( $this->get_merged_fields() )
				&& $this->validate_email()
				&& $this->validate_amount()
				&& $this->validate_gateway();

			/**
			 * Filter the overall validation result.
			 *
			 * @since 1.0.0
			 *
			 * @param boolean                  $ret  The result to be returned. True or False.
			 * @param Charitable_Donation_Form $form This instance of `Charitable_Donation_Form`.
			 */
			$this->valid = apply_filters( 'charitable_validate_donation_form_submission', $this->valid, $this );

			return $this->valid;
		}

		/**
		 * Checks whether the security checks (nonce and honeypot) pass.
		 *
		 * @since  1.4.6
		 *
		 * @return boolean
		 */
		public function validate_security_check() {
			$ret = true;

			if ( ! $this->validate_nonce() || ! $this->validate_honeypot() ) {
				charitable_get_notices()->add_error(
					__( 'Unfortunately, we were unable to verify your form submission. Please reload the page and try again.', 'charitable' )
				);

				// Log the security validation failure
				$error_details = ! $this->validate_nonce() ? 'nonce_failed' : 'honeypot_failed';
				$context = array(
					'campaign_id' => $this->campaign ? $this->campaign->ID : 0,
					'amount'      => $this->get_submitted_value( 'donation_amount' ),
					'gateway'     => $this->get_submitted_value( 'gateway' ),
				);
				charitable_log_form_error( 'security_failure', $error_details, $context );

				$ret = false;
			}

			/**
			 * Filter the security validation result.
			 *
			 * @since 1.4.7
			 *
			 * @param boolean                  $ret  The result to be returned. True or False.
			 * @param Charitable_Donation_Form $form This instance of `Charitable_Donation_Form`.
			 */
			return apply_filters( 'charitable_validate_donation_form_submission_security_check', $ret, $this );
		}

		/**
		 * Checks whether the submitted email is valid.
		 *
		 * @since  1.4.6
		 *
		 * @return boolean
		 */
		public function validate_email() {
			$ret = true;

			/* Don't process donations with dummy emails. */
			$submitted = $this->get_submitted_value( 'email' );
			if ( ! is_null( $submitted ) && ! is_email( $submitted ) ) {
				charitable_get_notices()->add_error(
					sprintf(
					/* translators: %s: email address */
						__( '%s is not a valid email address.', 'charitable' ),
						$submitted
					)
				);

				// Log the email validation failure
				$context = array(
					'campaign_id' => $this->campaign ? $this->campaign->ID : 0,
					'amount'      => $this->get_submitted_value( 'donation_amount' ),
					'gateway'     => $this->get_submitted_value( 'gateway' ),
				);
				charitable_log_form_error( 'validation_failure', 'invalid_email', $context );

				$ret = false;
			}

			/**
			 * Filter the email validation result.
			 *
			 * @since 1.4.7
			 *
			 * @param boolean                  $ret  The result to be returned. True or False.
			 * @param Charitable_Donation_Form $form This instance of `Charitable_Donation_Form`.
			 */
			return apply_filters( 'charitable_validate_donation_form_submission_email_check', $ret, $this );
		}

		/**
		 * Checks whether the submitted gateway is valid.
		 *
		 * @since  1.4.6
		 *
		 * @return boolean
		 */
		public function validate_gateway() {
			$ret = true;

			/* Validate the gateway. */
			if ( ! Charitable_Gateways::get_instance()->is_valid_gateway( $this->get_submitted_value( 'gateway' ) ) ) {
				charitable_get_notices()->add_error( __( 'The gateway submitted is not valid.', 'charitable' ) );
				$ret = false;
			}

			/**
			 * Filter the gateway validation result.
			 *
			 * @since 1.4.7
			 *
			 * @param boolean                  $ret  The result to be returned. True or False.
			 * @param Charitable_Donation_Form $form This instance of `Charitable_Donation_Form`.
			 */
			return apply_filters( 'charitable_validate_donation_form_submission_gateway_check', $ret, $this );
		}

		/**
		 * Checks whether the set amount is valid.
		 *
		 * @since  1.4.6
		 *
		 * @return boolean
		 */
		public function validate_amount() {
			$ret = true;

			/* Ensure that a valid amount has been submitted. */
			$submitted = $this->get_submitted_values();
			$minimum   = charitable_get_minimum_donation_amount( $submitted['campaign_id'] );
			$maximum   = charitable_get_maximum_donation_amount( $submitted['campaign_id'] );
			$amount    = self::get_donation_amount();

			if ( $minimum > 0 && $amount < $minimum ) {
				charitable_get_notices()->add_error(
					sprintf(
						/* translators: %s: minimum donation amount */
						__( 'You must donate more than %s.', 'charitable' ),
						charitable_format_money( $minimum, false, true )
					)
				);

				// Log the minimum amount validation failure
				$context = array(
					'campaign_id' => $submitted['campaign_id'],
					'amount'      => $amount,
					'gateway'     => $this->get_submitted_value( 'gateway' ),
				);
				charitable_log_form_error( 'validation_failure', 'amount_below_minimum', $context );

				$ret = false;
			} elseif ( $maximum && $maximum < $amount ) {
				charitable_get_notices()->add_error(
					sprintf(
						/* translators: %s: maximum donation amount */
						__( 'The maximum donation amount permitted is %s.', 'charitable' ),
						charitable_format_money( $maximum, false, true )
					)
				);

				// Log the maximum amount validation failure
				$context = array(
					'campaign_id' => $submitted['campaign_id'],
					'amount'      => $amount,
					'gateway'     => $this->get_submitted_value( 'gateway' ),
				);
				charitable_log_form_error( 'validation_failure', 'amount_above_maximum', $context );

				$ret = false;
			} elseif ( charitable_donation_amount_is_zero_without_minimum( $amount, $minimum ) && ! apply_filters( 'charitable_permit_0_donation', false ) ) {
				charitable_get_notices()->add_error(
					sprintf(
					/* translators: %s: minimum donation amount */
						__( 'You must donate more than %s.', 'charitable' ),
						charitable_format_money( $minimum )
					)
				);

				// Log the zero amount validation failure
				$context = array(
					'campaign_id' => $submitted['campaign_id'],
					'amount'      => $amount,
					'gateway'     => $this->get_submitted_value( 'gateway' ),
				);
				charitable_log_form_error( 'validation_failure', 'zero_amount_not_permitted', $context );

				$ret = false;
			} elseif ( ! $this->is_amount_selection_permitted( $submitted, $amount ) ) {
				charitable_get_notices()->add_error( __( 'Please choose one of the suggested donation amounts.', 'charitable' ) );

				$context = array(
					'campaign_id' => $submitted['campaign_id'],
					'amount'      => $amount,
					'gateway'     => $this->get_submitted_value( 'gateway' ),
				);
				charitable_log_form_error( 'validation_failure', 'custom_amount_not_permitted', $context );

				/**
				 * Fires when a custom amount is refused because the campaign does not accept one.
				 *
				 * @since 1.8.15.3
				 *
				 * @param int $campaign_id The campaign ID.
				 */
				do_action( 'charitable_donation_form_custom_amount_refused', (int) $submitted['campaign_id'] );

				$ret = false;
			}

			/**
			 * Filter the amount validation result.
			 *
			 * @since 1.4.7
			 *
			 * @param boolean                  $ret  The result to be returned. True or False.
			 * @param Charitable_Donation_Form $form This instance of `Charitable_Donation_Form`.
			 */
			return apply_filters( 'charitable_validate_donation_form_submission_amount_check', $ret, $this );
		}

		/**
		 * Whether the submitted one-time amount is allowed by the campaign's
		 * "Allow Custom Donations" setting.
		 *
		 * Turning custom donations off only removed the custom amount box from
		 * the form, so a submission that posted a custom amount anyway (card
		 * testing bots post the form directly) was still accepted. When custom
		 * donations are off, a one-time donation must now be one of the
		 * campaign's suggested amounts.
		 *
		 * Deliberately narrow, so no legitimate donation is turned away:
		 * campaigns with no suggested amounts, zero amounts (left to the
		 * existing checks), add-ons that render their own amount field and
		 * genuine recurring donations are left alone. When an add-on converts
		 * the submitted amount between currencies, only an explicit custom
		 * selection is refused.
		 *
		 * @since 1.8.15.3
		 *
		 * @param array        $submitted Submitted values.
		 * @param float|string $amount    The submitted amount.
		 * @return boolean
		 */
		public function is_amount_selection_permitted( $submitted, $amount ) {
			$campaign_id = isset( $submitted['campaign_id'] ) ? absint( $submitted['campaign_id'] ) : 0;
			$campaign    = $campaign_id ? charitable_get_campaign( $campaign_id ) : false;

			/**
			 * Filter whether a campaign's "Allow Custom Donations" setting is
			 * enforced when the donation is submitted.
			 *
			 * @since 1.8.15.3
			 *
			 * @param boolean                  $enforce     Default true.
			 * @param int                      $campaign_id The campaign ID.
			 * @param Charitable_Donation_Form $form        This form.
			 */
			if ( ! $campaign || ! apply_filters( 'charitable_enforce_campaign_custom_amount_setting', true, $campaign_id, $this ) ) {
				return true;
			}

			/**
			 * Filter whether custom amounts are accepted for this submission.
			 *
			 * Defaults to the campaign's "Allow Custom Donations" setting.
			 *
			 * @since 1.8.15.3
			 *
			 * @param boolean                  $allow       Whether custom amounts are accepted.
			 * @param int                      $campaign_id The campaign ID.
			 * @param Charitable_Donation_Form $form        This form.
			 */
			if ( apply_filters( 'charitable_donation_form_accepts_custom_amount', (bool) $campaign->get( 'allow_custom_donations' ), $campaign_id, $this ) ) {
				return true;
			}

			/*
			 * An add-on that renders its own amount field supplies amounts the
			 * campaign's suggestions do not list, so it is left to that add-on.
			 */
			if ( ! apply_filters( 'charitable_donation_form_render_default_amount_field', true, $campaign ) ) {
				return true;
			}

			$selection = isset( $_POST['donation_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['donation_amount'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

			/*
			 * Compare what the donor posted, not the amount after the
			 * charitable_donation_form_amount filter: add-ons such as Events
			 * replace it with a computed total that is never a preset.
			 */
			$posted = self::get_posted_amount( $selection );

			$amounts = self::parse_suggested_amounts( $campaign->get_suggested_donations() );

			/*
			 * A recurring donation the Recurring add-on will process. Its own
			 * presets count as well as the one-time ones, and its custom option
			 * ('recurring-custom') is only accepted when the campaign allows
			 * custom recurring amounts. A recurring_donation value the add-on
			 * does not accept, or one posted without the add-on, is checked as a
			 * one-time donation, so it cannot be used to skip this check.
			 */
			if ( self::is_recurring_submission() ) {
				if ( 'custom' === $selection ) {
					return false;
				}

				if ( 'recurring-custom' === $selection ) {
					/**
					 * Filter whether a custom recurring amount is accepted for this submission.
					 *
					 * @since 1.8.15.3
					 *
					 * @param boolean                  $allow       Defaults to the campaign's setting.
					 * @param int                      $campaign_id The campaign ID.
					 * @param Charitable_Donation_Form $form        This form.
					 */
					return (bool) apply_filters( 'charitable_donation_form_accepts_custom_recurring_amount', (bool) $campaign->get( 'allow_custom_recurring_donations' ), $campaign_id, $this );
				}

				$amounts = array_merge( $amounts, self::parse_suggested_amounts( $campaign->get( 'suggested_recurring_donations' ) ) );
			}

			if ( empty( $amounts ) ) {
				return true;
			}

			if ( 'custom' === $selection ) {
				return false;
			}

			if ( has_filter( 'charitable_donation_amount_for_min_max_validation' ) ) {
				return true;
			}

			if ( $posted <= 0 ) {
				return true;
			}

			foreach ( $amounts as $permitted ) {
				if ( abs( $permitted - $posted ) < 0.005 ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * The amount the donor posted, before any add-on filters it.
		 *
		 * Parsed with the site's currency format, so any trailing letters or
		 * symbols are stripped ("7.31x" reads as 7.31) rather than letting a
		 * malformed value through as zero.
		 *
		 * @since 1.8.15.3
		 *
		 * @param  string $selection The posted donation_amount.
		 * @return float
		 */
		public static function get_posted_amount( $selection ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			if ( 'custom' === $selection || '' === $selection ) {
				$value = isset( $_POST['custom_donation_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_donation_amount'] ) ) : '';
			} elseif ( 'recurring-custom' === $selection ) {
				$value = isset( $_POST['custom_recurring_donation_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_recurring_donation_amount'] ) ) : '';
				if ( '' === $value && isset( $_POST['custom_donation_amount'] ) ) {
					$value = sanitize_text_field( wp_unslash( $_POST['custom_donation_amount'] ) );
				}
			} else {
				$value = $selection;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			return '' === $value ? 0.0 : (float) charitable_sanitize_amount( (string) $value );
		}

		/**
		 * Suggested amounts parsed the way the donation form renders them
		 * (sanitize_database_amount() then the site's own format), so
		 * comma-decimal sites compare like with like: a stored 12.5 must
		 * match a posted "12,50", not be read as 125.
		 *
		 * @since 1.8.15.3
		 *
		 * @param  mixed $suggestions Suggested donations.
		 * @return float[]
		 */
		public static function parse_suggested_amounts( $suggestions ) {
			$amounts  = array();
			$currency = charitable_get_currency_helper();

			foreach ( (array) $suggestions as $suggestion ) {
				if ( ! is_array( $suggestion ) || ! isset( $suggestion['amount'] ) || ! is_scalar( $suggestion['amount'] ) || '' === $suggestion['amount'] ) {
					continue;
				}

				$value = (float) charitable_sanitize_amount( (string) $currency->sanitize_database_amount( $suggestion['amount'] ) );
				if ( $value > 0 ) {
					$amounts[] = $value;
				}
			}

			return $amounts;
		}

		/**
		 * Whether the submission is a recurring donation the Recurring add-on
		 * will actually process as recurring.
		 *
		 * @since 1.8.15.3
		 *
		 * @return boolean
		 */
		public static function is_recurring_submission() {
			$period = isset( $_POST['recurring_donation'] ) ? sanitize_text_field( wp_unslash( $_POST['recurring_donation'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

			if ( in_array( $period, array( '', 'once', 'no' ), true ) ) {
				return false;
			}

			$valid = function_exists( 'charitable_recurring_is_valid_donation_period' ) && charitable_recurring_is_valid_donation_period( $period );

			/**
			 * Filter whether a submission counts as a recurring donation for the
			 * custom-amount check.
			 *
			 * @since 1.8.15.3
			 *
			 * @param boolean $valid  Whether the Recurring add-on accepts the period.
			 * @param string  $period The posted recurring_donation value.
			 */
			return (bool) apply_filters( 'charitable_donation_form_is_recurring_submission', $valid, $period );
		}

		/**
		 * Return the donation values.
		 *
		 * @since  1.0.0
		 *
		 * @return array
		 */
		public function get_donation_values() {
			$submitted = $this->get_submitted_values();
			$values    = array(
				'ID'        => $this->get_validated_donation_id(),
				'user_id'   => get_current_user_id(),
				'gateway'   => $submitted['gateway'],
				'campaigns' => array(
					array(
						'campaign_id' => $submitted['campaign_id'],
						'amount'      => self::get_donation_amount(),
					),
				),
			);

			if ( 0 !== $values['ID'] ) {
				$values['donation_key'] = charitable_get_donation( $values['ID'] )->get_donation_key();
			}

			foreach ( $this->get_merged_fields() as $key => $field ) {
				if ( isset( $field['data_type'] ) || 'gateways' == $key ) {
					if ( 'gateways' == $key ) {
						foreach ( $field as $gateway_id => $gateway_fields ) {
							foreach ( $gateway_fields as $key => $field ) {
								if ( ! isset( $field['type'] ) ) {
									continue;
								}

								$field_type = $field['type'];
								$default    = 'checkbox' == $field_type ? false : '';
								$value      = isset( $submitted[ $key ] ) ? $submitted[ $key ] : $default;

								/* Strip extra spaces from the credit card number. */
								if ( 'cc_number' == $key ) {
									$value = trim( str_replace( ' ', '', $value ) );
								}

								$values['gateways'][ $gateway_id ][ $key ] = $value;
							}
						}
					} elseif ( isset( $field['type'] ) ) {
						$data_type  = $field['data_type'];
						$field_type = $field['type'];
						$default    = 'checkbox' == $field_type ? false : '';

						$values[ $data_type ][ $key ] = isset( $submitted[ $key ] ) ? $submitted[ $key ] : $default;
					}
				}
			}

			/**
			 * Filter the submitted donation form values, before any processing happens.
			 *
			 * @since 1.0.0
			 *
			 * @param array                    $values    The structured submitted values.
			 * @param array                    $submitted The raw submitted values (i.e. $_POST).
			 * @param Charitable_Donation_Form $form      This instance of `Charitable_Donation_Form`.
			 */
			return apply_filters( 'charitable_donation_form_submission_values', $values, $submitted, $this );
		}

		/**
		 * Returns all fields as a merged array.
		 *
		 * @since  1.0.0
		 *
		 * @return array[]
		 */
		public function get_merged_fields() {
			if ( ! isset( $this->merged_fields ) ) {
				$this->merged_fields = array();

				foreach ( $this->get_fields() as $section_id => $section ) {
					$this->merged_fields = array_merge( $this->merged_fields, $this->get_fields_from_section( $section_id, $section ) );
				}
			}

			return $this->merged_fields;
		}

		/**
		 * Return the fields from a particular section.
		 *
		 * This will loop recursively, so if the section has a "fields" property,
		 * it will loop over those fields and call itself again for each of those.
		 *
		 * @since  1.6.0
		 *
		 * @param  string $section_id The key of the section, or field.
		 * @param  array  $section    The section arguments.
		 * @return array
		 */
		public function get_fields_from_section( $section_id, $section ) {
			if ( 'payment_fields' == $section_id ) {
				$section_fields = array();

				foreach ( $section['gateways'] as $gateway_id => $gateway_section ) {
					if ( isset( $gateway_section['fields'] ) ) {
						$section_fields['gateways'][ $gateway_id ] = $gateway_section['fields'];
					}
				}

				return $section_fields;
			}

			if ( array_key_exists( 'fields', $section ) ) {
				$section_fields = array();

				foreach ( $section['fields'] as $section_id => $section ) {
					$section_fields = array_merge( $section_fields, $this->get_fields_from_section( $section_id, $section ) );
				}

				return $section_fields;
			}

			return array( $section_id => $section );
		}

		/**
		 * Checks whether the user has all required fields.
		 *
		 * @since  1.2.0
		 *
		 * @return boolean
		 */
		public function user_has_required_fields() {
			if ( ! isset( $this->user_has_required_fields ) ) {

				foreach ( $this->get_user_fields() as $field ) {

					if ( ! isset( $field['required'] ) || false == $field['required'] ) {
						continue;
					}

					if ( empty( $field['value'] ) ) {
						$this->user_has_required_fields = false;
						return $this->user_has_required_fields;
					}
				}

				$this->user_has_required_fields = true;
			}

			return $this->user_has_required_fields;
		}

		/**
		 * Maybe add minimum donation message to form.
		 *
		 * @since  1.7.0.4
		 *
		 * @param  array $fields The registered donation form fields.
		 * @return array
		 */
		public function maybe_add_minimum_donation_amount( $fields ) {

			if ( false === $this->get_campaign()->ID || false === $fields || ! isset( $fields['donation_fields']['fields'] ) ) {
				return $fields;
			}

			if ( false === charitable_get_option( 'donation_form_minimal_amount_notice_display', false ) || 'below_amount_selection' !== charitable_get_option( 'donation_form_minimal_amount_notice_display', false ) ) {
				return $fields;
			}

			$terms_fields   = array();
			$minimum_amount = get_post_meta( $this->get_campaign()->ID, '_campaign_minimum_donation_amount', true );

			// do not display a message in the donation form if the field is zero or empty.
			if ( false === $minimum_amount || '' === trim( $minimum_amount ) ) {
				return $fields;
			}

			// default location of the minimum donation amount.
			$fields['donation_fields']['fields']['minimum_donation_amount'] = array(
				'legend'   => __( 'Mininum Donation', 'charitable' ),
				'type'     => 'content',
				'content'  => $this->minimum_max_donation_amount_notice( true, $minimum_amount ),
				'priority' => 80,
			);

			/**
			 * Filter the minimum donation notification fields.
			 *
			 * @since 1.7.0.3
			 *
			 * @param array                    $terms_fields List of terms fields.
			 * @param Charitable_Donation_Form $form         Instance of `Charitable_Donation_Form`.
			 */
			$minimum_fields = apply_filters( 'charitable_donation_minimum_fields', $fields, $this );

			if ( empty( $minimum_fields ) ) {
				return $fields;
			}

			return $fields;
		}


		/**
		 * Generate minimum donation notice (with filter for changing text more easily).
		 *
		 * @since  1.8.0
		 *
		 * @param  string $return False if echo, true if return.
		 * @param  string $minimum_amount Minimum amount likely set by user in admin settings.
		 * @return array
		 */
		public function minimum_max_donation_amount_notice( $return = true, $minimum_amount = false ) {

			if ( false === $minimum_amount ) {
				$minimum_amount = get_post_meta( $this->get_campaign()->ID, '_campaign_minimum_donation_amount', true );
			}

			// do not display a message in the donation form if the field is zero or empty.
			if ( false === $minimum_amount || '' === trim( $minimum_amount ) || 0 === intval( $minimum_amount ) ) {
				return '';
			} else {
				$message = apply_filters( 'charitable_donationa_amount_notice', '<p class="minimum-donation-amount-text">' . __( 'The minimum donation for this campaign is ', 'charitable' ) . charitable_format_money( $minimum_amount, false, true ) . '.</p>', $minimum_amount );
			}

			if ( $return ) {
				return $message;
			} else {
				echo $message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}


		/**
		 * Maybe add terms and conditions fields to the form.
		 *
		 * @since  1.6.0
		 *
		 * @param  array $fields The registered donation form fields.
		 * @return array
		 */
		public function maybe_add_terms_conditions_fields( $fields ) {
			$terms_fields = array();
			$show_consent = (int) charitable_get_option( 'contact_consent', 0 ) && Charitable_Upgrade::get_instance()->upgrade_has_been_completed( 'upgrade_donor_tables' );

			if ( charitable_is_privacy_policy_activated() ) {
				$terms_fields['privacy_policy_text'] = array(
					'type'     => 'content',
					'content'  => '<p class="charitable-privacy-policy-text">' . charitable_get_privacy_policy_field_text() . '</p>',
					'priority' => 4,
				);
			}

			if ( charitable_is_contact_consent_activated() ) {
				$terms_fields['contact_consent'] = array(
					'type'      => 'checkbox',
					'label'     => charitable_get_option( 'contact_consent_label', __( 'Yes, I am happy for you to contact me via email or phone.', 'charitable' ) ),
					'priority'  => 8,
					'required'  => charitable_get_option( 'contact_consent_required', false ),
					'data_type' => 'meta',
				);
			}

			if ( charitable_is_terms_and_conditions_activated() ) {
				$terms_fields['terms_text'] = array(
					'type'     => 'content',
					'content'  => '<div class="charitable-terms-text">' . charitable_get_terms_and_conditions() . '</div>',
					'priority' => 12,
				);

				$terms_fields['accept_terms'] = array(
					'type'      => 'checkbox',
					'label'     => charitable_get_terms_and_conditions_field_label(),
					'priority'  => 16,
					'required'  => true,
					'data_type' => 'meta',
				);
			}

			/**
			 * Filter the terms and conditions fields.
			 *
			 * @since 1.6.0
			 *
			 * @param array                    $terms_fields List of terms fields.
			 * @param Charitable_Donation_Form $form         Instance of `Charitable_Donation_Form`.
			 */
			$terms_fields = apply_filters( 'charitable_donation_form_terms_fields', $terms_fields, $this );

			if ( empty( $terms_fields ) ) {
				return $fields;
			}

			return array_merge(
				$fields,
				array(
					'terms_fields' => array(
						'legend'   => __( 'Terms and Conditions', 'charitable' ),
						'type'     => 'fieldset',
						'fields'   => $terms_fields,
						// Terms must be accepted before the donor commits to
						// a payment method, so order this fieldset just above
						// the Payment fieldset (priority 60). Donors see
						// consent → payment, not payment → consent.
						'priority' => 56,
					),
				)
			);
		}

		/**
		 * Return the terms and conditions text.
		 *
		 * @deprecated 2.0.0
		 *
		 * @since  1.6.0
		 * @since  1.6.14 Deprecated.
		 *
		 * @param  int $terms_page The ID of the terms page.
		 * @return string
		 */
		public function get_terms( $terms_page ) {
			charitable_get_deprecated()->deprecated_function(
				__METHOD__,
				'1.6.14',
				'charitable_get_terms_and_conditions'
			);

			return charitable_get_terms_and_conditions();
		}

		/**
		 * Return the terms text, with [terms] replaced by a link to the terms and conditions.
		 *
		 * @deprecated 2.0.0
		 *
		 * @since  1.6.0
		 * @since  1.6.14 Deprecated.
		 *
		 * @param  int $terms_page The ID of the terms page.
		 * @return string
		 */
		public function get_parsed_terms_text( $terms_page ) {
			charitable_get_deprecated()->deprecated_function(
				__METHOD__,
				'1.6.14',
				'charitable_get_terms_and_conditions_field_label'
			);

			return charitable_get_terms_and_conditions_field_label();
		}

		/**
		 * Return the privacy policy text, with [privacy_policy] replaced by a link to the privacy policy page.
		 *
		 * @deprecated 2.0.0
		 *
		 * @since  1.6.0
		 * @since  1.6.14 Deprecated.
		 *
		 * @param  int $privacy_page The ID of the privacy policy page.
		 * @return string
		 */
		public function get_parsed_privacy_text( $privacy_page ) {
			charitable_get_deprecated()->deprecated_function(
				__METHOD__,
				'1.6.14',
				'charitable_get_privacy_policy_field_text'
			);

			return charitable_get_privacy_policy_field_text();
		}

		/**
		 * Returns whether the form should hide the user fields.
		 *
		 * @since  1.6.0
		 *
		 * @return boolean
		 */
		public function should_hide_user_fields() {
			$hide_fields = $this->get_user() && $this->user_has_required_fields() && ! is_customize_preview();

			/**
			 * Filter whether the user fields should be hidden.
			 *
			 * @since 1.6.0
			 *
			 * @param boolean                  $hide_fields Whether the fields should be hidden.
			 * @param Charitable_Donation_Form $form        The instance of `Charitable_Donation_Form`.
			 */
			return apply_filters( 'charitable_hide_fields_for_logged_in_users', $hide_fields, $this );
		}

		/**
		 * Return the donation amount.
		 *
		 * @since  1.0.0
		 * @version 1.8.9.1
		 *
		 * @return float
		 */
		public static function get_donation_amount() {
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			$amount = isset( $_POST['donation_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['donation_amount'] ) ) : 0;

			if ( 0 === $amount || 'custom' == $amount ) {
				$amount = isset( $_POST['custom_donation_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_donation_amount'] ) ) : 0;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			/*
			 * Sanitize unless the value is the one Recurring Donations token that is
			 * legal here.
			 *
			 * 1.8.15.3 narrowed this from "contains a letter" to "starts with
			 * recurring-", because the old test let "7.31x" (or a currency-formatted
			 * "R55.00") through unsanitized, skipping the minimum check on PHP 8 and
			 * saving as 7.31.
			 *
			 * The prefix was still wider than the data. 'recurring-custom' is the only
			 * value this can legitimately be -- it is the only non-numeric
			 * donation_amount the Recurring Donations addon ever submits (its
			 * recurring-donation-amount-list.php template, and the comparison in
			 * charitable-recurring.js), and the only one this class accepts, at
			 * lines 1000 and 1057. Anything else beginning with "recurring-" was
			 * attacker-chosen text that bypassed sanitize_monetary_amount()
			 * entirely, so the test is now the exact value.
			 *
			 * Matching the token is still not enough on its own. Lite does not ship
			 * Recurring Donations, so there 'recurring-custom' has no legitimate
			 * meaning at all, and letting it through returned the raw string. That
			 * string then walked straight past validate_amount(): PHP 8 compares
			 * 'recurring-custom' to a numeric minimum as strings, so
			 * $amount < $minimum is false, and
			 * charitable_donation_amount_is_zero_without_minimum() only fires when no
			 * minimum is set -- so a campaign WITH a minimum accepted it and stored
			 * 0.0000. The token is therefore honoured only when the submission really
			 * is a recurring one, which is_recurring_submission() answers and which is
			 * false whenever the addon is absent.
			 *
			 * @since   1.8.15.3
			 * @version 1.8.15.4 Matches the exact token, and only for a recurring submission.
			 */
			$charitable_is_recurring_token = is_string( $amount )
				&& 'recurring-custom' === $amount
				&& self::is_recurring_submission();

			if ( ! $charitable_is_recurring_token ) {
				$amount = charitable_get_currency_helper()->sanitize_monetary_amount( (string) $amount );
			}

			/**
			 * Filter the donation amount.
			 *
			 * @since 1.3.0
			 *
			 * @param float|WP_Error $amount The donation amount.
			 */
			return apply_filters( 'charitable_donation_form_amount', $amount );
		}

		/**
		 * Set up payment fields based on the gateways that are installed and which one is default.
		 *
		 * @since  1.0.0
		 *
		 * @return void
		 */
		protected function setup_payment_fields() {
			$active_gateways = charitable_get_helper( 'gateways' )->get_active_gateways();
			$has_gateways    = apply_filters( 'charitable_has_active_gateways', ! empty( $active_gateways ) );

			/* If no gateways have been selected, display a notice and return the fields */
			if ( ! $has_gateways ) {
				charitable_get_notices()->add_error( $this->get_no_active_gateways_notice() );
				return;
			}

			if ( count( $active_gateways ) == 1 ) {
				add_filter( 'charitable_donation_form_hidden_fields', array( $this, 'add_hidden_gateway_field' ) );
			}

			add_action( 'charitable_donation_form_fields', array( $this, 'add_payment_fields' ) );
		}

		/**
		 * Set a field's initial value.
		 *
		 * @since  1.5.0
		 * @version 1.8.9.1
		 *
		 * @param  array  $field Field definition.
		 * @param  string $key   The key of the field.
		 * @return array
		 */
		protected function set_field_value( $field, $key ) {
			$donation_id = $this->get_validated_donation_id();
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			$submitted = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : null;
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			/* Mark a checkbox as checked. */
			if ( 'checkbox' === $field['type'] ) {
				$checked_value = isset( $field['value'] ) ? $field['value'] : 1;

				if ( ! is_null( $submitted ) ) {
					$field['checked'] = $submitted == $checked_value;
				} elseif ( $donation_id ) {
					$field['checked'] = charitable_get_donation( $donation_id )->get( $key ) == $checked_value;
				}
			} elseif ( ! is_null( $submitted ) ) {
					$field['value'] = $submitted;
			} elseif ( $donation_id ) {
				$donation       = charitable_get_donation( $donation_id );
				$field['value'] = $donation ? $donation->get( $key ) : '';
			}

			if ( array_key_exists( 'value', $field ) ) {
				return $field;
			}

			if ( 'user' == $field['data_type'] ) {
				$field['value'] = $this->get_user_value( $key, $field['default'] );
			} else {
				$field['value'] = $field['default'];
			}

			return $field;
		}

		/**
		 * Given a notice and an additional action that requires
		 * admin credentials, return the appropriate notice for
		 * the current user.
		 *
		 * @since  1.5.0
		 *
		 * @return string
		 */
		protected function get_credentialed_notice( $notice, $admin_action ) {
			if ( current_user_can( 'manage_charitable_settings' ) ) {
				$notice .= '&nbsp;' . $admin_action;
			}

			return $notice;
		}

		/**
		 * A formatted notice to advise that there are no gateways active.
		 *
		 * @since  1.0.0
		 *
		 * @return string
		 */
		protected function get_no_active_gateways_notice() {
			$notice = $this->get_credentialed_notice(
				__( 'There are no active payment gateways.', 'charitable' ),
				sprintf( '<a href="%s">%s</a>.', admin_url( 'admin.php?page=charitable-settings&tab=gateways' ), _x( 'Enable one now', 'enable payment gateway', 'charitable' ) )
			);

			return apply_filters( 'charitable_no_active_gateways_notice', $notice, current_user_can( 'manage_charitable_settings' ) );
		}

		/**
		 * Determine the status of Test Mode and display an alert if it is active
		 *
		 * @since  1.4.7
		 *
		 * @return void
		 */
		protected function check_test_mode() {
			$in_test_mode = charitable_get_option( 'test_mode', 0 );

			/* If test mode is enabled, and current user is an admin, display an alert on the form. */
			if ( $in_test_mode && current_user_can( 'manage_charitable_settings' ) ) {
				charitable_get_notices()->add_error( $this->get_test_mode_active_notice() );
			}
		}

		/**
		 * A formatted notice to advise that Test Mode is active.
		 *
		 * @since  1.4.7
		 *
		 * @return string
		 */
		protected function get_test_mode_active_notice() {
			$notice = $this->get_credentialed_notice(
				__( 'Test mode is enabled.', 'charitable' ),
				sprintf(
					'<a href="%s">%s</a>.',
					admin_url( 'admin.php?page=charitable-settings&tab=gateways' ),
					__( 'Disable Test Mode', 'charitable' )
				)
			);

			return apply_filters( 'charitable_test_mode_active_notice', $notice, current_user_can( 'manage_charitable_settings' ) );
		}

		/**
		 * Determine if there is a Stripe key set if Stripe is a payment gateway
		 *
		 * @since  1.8.2
		 *
		 * @return void
		 */
		protected function stripe_key_check() {

			if ( defined( 'CHARITABLE_DISABLE_STRIPE_KEY_CHECK' ) && CHARITABLE_DISABLE_STRIPE_KEY_CHECK ) {
				return;
			}

			if ( ! class_exists( 'Charitable_Gateway_Stripe_AM' ) ) {
				return;
			}

			$active_gateways = charitable_get_helper( 'gateways' )->get_active_gateways();
			$has_gateways    = apply_filters( 'charitable_has_active_gateways', ! empty( $active_gateways ) );

			if ( ! $has_gateways ) {
				return;
			}

			if ( ! is_array( $active_gateways ) || ! in_array( 'Charitable_Gateway_Stripe_AM', $active_gateways ) ) {
				return;
			}

			// Stripe is enabled, check if the keys are set.
			$gateway = new Charitable_Gateway_Stripe_AM();
			$keys    = $gateway->get_keys();

			// If there is no public key, and current user is an admin, display an alert on the form. */
			if ( ( ! isset( $keys['public_key'] ) || empty( $keys['public_key'] ) ) && current_user_can( 'manage_charitable_settings' ) ) {
				charitable_get_notices()->add_error( $this->get_stripe_key_check_notice() );
			}
		}

		/**
		 * A formatted notice to advise that Test Mode is active.
		 *
		 * @since  1.8.2
		 *
		 * @return string
		 */
		protected function get_stripe_key_check_notice() {
			$notice = $this->get_credentialed_notice(
				__( 'Stripe is enabled but some keys are missing.', 'charitable' ),
				sprintf(
					'<a href="%s">%s</a>.',
					admin_url( 'admin.php?page=charitable-settings&tab=gateways&group=gateways_stripe' ),
					__( 'View Settings', 'charitable' )
				)
			);

			return apply_filters( 'charitable_stripe_key_check_notice', $notice, current_user_can( 'manage_charitable_settings' ) );
		}

		/**
		 * Check if Square connection is available for the current mode.
		 *
		 * @since  1.8.5
		 *
		 * @return void
		 */
		protected function square_connection_check() {
			// Check if there's a Square mode connection warning
			$warning = get_option( 'charitable_square_mode_connection_warning' );

			if ( ! $warning ) {
				return;
			}

			// Check if Square gateway is active
			$active_gateways = charitable_get_helper( 'gateways' )->get_active_gateways();

			if ( ! is_array( $active_gateways ) || ! in_array( 'Charitable_Gateway_Square', $active_gateways ) ) {
				return;
			}

			// Only show warning to admins
			if ( ! current_user_can( 'manage_charitable_settings' ) ) {
				return;
			}

			// Display the warning
			charitable_get_notices()->add_error( $this->get_square_connection_warning_notice( $warning['mode'] ) );
		}

		/**
		 * A formatted notice to advise that Square connection is missing for the current mode.
		 *
		 * @since  1.8.5
		 *
		 * @param string $mode The mode that's missing connection.
		 * @return string
		 */
		protected function get_square_connection_warning_notice( $mode ) {
			$mode_label = 'test' === $mode ? __( 'test', 'charitable' ) : __( 'live', 'charitable' );

			$notice = $this->get_credentialed_notice(
				sprintf(
					/* translators: %s: mode (test or live) */
					__( 'Square is enabled but not connected in %s mode.', 'charitable' ),
					$mode_label
				),
				sprintf(
					'<a href="%s">%s</a>.',
					admin_url( 'admin.php?page=charitable-settings&tab=gateways&group=gateways_square_core' ),
					__( 'Connect Square Account', 'charitable' )
				)
			);

			return apply_filters( 'charitable_square_connection_warning_notice', $notice, current_user_can( 'manage_charitable_settings' ) );
		}

		/**
		 * Tracks whether the donor-facing payment list was stripped of
		 * PayPal Commerce because the seller account wasn't connected.
		 * Drives the donor-facing "donations temporarily unavailable"
		 * message when this is the only reason there are no gateways.
		 *
		 * @since 1.8.11
		 * @var   bool
		 */
		protected static $paypal_commerce_hidden_for_disconnect = false;

		/**
		 * Determine PayPal Commerce's connection status and warn admins when
		 * the gateway is enabled but no PayPal account is connected.
		 *
		 * Also wires the runtime filters that:
		 *   - hide PayPal Commerce from the donor-facing payment list when
		 *     it's not connected, so donors never see a broken option, and
		 *   - swap the generic "no active payment gateways" notice for a
		 *     donor-friendly "temporarily unavailable" message when PayPal
		 *     was the only enabled gateway.
		 *
		 * Donors never see the admin notice — capability-gated through
		 * get_credentialed_notice() — but they do see the donor-side
		 * graceful message.
		 *
		 * @since 1.8.11
		 *
		 * @return void
		 */
		protected function paypal_commerce_connection_check() {
			if ( defined( 'CHARITABLE_DISABLE_PAYPAL_COMMERCE_CHECK' ) && CHARITABLE_DISABLE_PAYPAL_COMMERCE_CHECK ) {
				return;
			}

			if ( ! class_exists( 'Charitable_Gateway_Paypal_Commerce' ) ) {
				return;
			}

			$active_gateways = charitable_get_helper( 'gateways' )->get_active_gateways();
			$has_gateways    = apply_filters( 'charitable_has_active_gateways', ! empty( $active_gateways ) );

			if ( ! $has_gateways ) {
				return;
			}

			if ( ! is_array( $active_gateways ) || ! array_key_exists( 'paypal_commerce', $active_gateways ) ) {
				return;
			}

			$gateway = new Charitable_Gateway_Paypal_Commerce();

			if ( $gateway->is_seller_connected() ) {
				return;
			}

			// Wire the runtime filters once per request — gateway list cleanup
			// and the donor-friendly fallback notice.
			add_filter( 'charitable_active_gateways', array( $this, 'filter_active_gateways_hide_disconnected_paypal_commerce' ) );
			add_filter( 'charitable_no_active_gateways_notice', array( $this, 'filter_no_active_gateways_notice_when_paypal_disconnected' ), 10, 2 );

			// Admin-only notice in the form-level error list (matches Stripe pattern).
			if ( current_user_can( 'manage_charitable_settings' ) ) { // phpcs:ignore
				charitable_get_notices()->add_error( $this->get_paypal_commerce_connection_check_notice() );
			}
		}

		/**
		 * Build the admin-only notice text for the PayPal Commerce
		 * "enabled but not connected" state. Donors never see this — the
		 * admin-action link is only appended when the current user can
		 * manage Charitable settings.
		 *
		 * @since 1.8.11
		 *
		 * @return string
		 */
		protected function get_paypal_commerce_connection_check_notice() {
			$notice = $this->get_credentialed_notice(
				__( 'PayPal Commerce is enabled but no PayPal account is connected.', 'charitable' ),
				sprintf(
					'<a href="%s">%s</a>.',
					admin_url( 'admin.php?page=charitable-settings&tab=gateways&group=gateways_paypal_commerce' ),
					__( 'Connect with PayPal', 'charitable' )
				)
			);

			return apply_filters( 'charitable_paypal_commerce_connection_check_notice', $notice, current_user_can( 'manage_charitable_settings' ) ); // phpcs:ignore
		}

		/**
		 * Remove PayPal Commerce from the active gateway list when its seller
		 * isn't connected. Donors then never see the option on the donation
		 * form, and the gateway-selector form field doesn't render a broken
		 * radio that would have failed at PayPal-side anyway.
		 *
		 * Flips $paypal_commerce_hidden_for_disconnect so the companion
		 * `charitable_no_active_gateways_notice` filter can swap the
		 * standard message for the donor-friendly variant when PayPal was
		 * the only enabled gateway.
		 *
		 * @since 1.8.11
		 *
		 * @param  array $gateways Active gateway map (gateway_id => class name).
		 * @return array
		 */
		public function filter_active_gateways_hide_disconnected_paypal_commerce( $gateways ) {
			if ( ! is_array( $gateways ) || ! array_key_exists( 'paypal_commerce', $gateways ) ) {
				return $gateways;
			}

			unset( $gateways['paypal_commerce'] );
			self::$paypal_commerce_hidden_for_disconnect = true;

			return $gateways;
		}

		/**
		 * Replace the "no active payment gateways" message with a
		 * donor-friendly fallback when PayPal Commerce is the only
		 * enabled gateway and we just stripped it for being disconnected.
		 * Admins still get an actionable link; donors see graceful copy.
		 *
		 * @since 1.8.11
		 *
		 * @param  string $notice          Default notice text.
		 * @param  bool   $is_admin        Whether the current user can manage Charitable settings.
		 * @return string
		 */
		public function filter_no_active_gateways_notice_when_paypal_disconnected( $notice, $is_admin = false ) {
			if ( ! self::$paypal_commerce_hidden_for_disconnect ) {
				return $notice;
			}

			if ( $is_admin ) {
				return $this->get_credentialed_notice(
					__( 'PayPal Commerce is enabled but no PayPal account is connected.', 'charitable' ),
					sprintf(
						'<a href="%s">%s</a>.',
						admin_url( 'admin.php?page=charitable-settings&tab=gateways&group=gateways_paypal_commerce' ),
						__( 'Connect with PayPal', 'charitable' )
					)
				);
			}

			return __( 'Online donations are temporarily unavailable. Please check back soon.', 'charitable' );
		}

		/**
		 * Return the donor value fields.
		 *
		 * @since  1.0.0
		 *
		 * @param  array $submitted The submitted values.
		 * @return string[]
		 */
		protected function get_donor_value_fields( $submitted ) {
			$donor_fields = array();

			if ( isset( $submitted['first_name'] ) ) {
				$donor_fields['first_name'] = $submitted['first_name'];
			}

			if ( isset( $submitted['last_name'] ) ) {
				$donor_fields['last_name'] = $submitted['last_name'];
			}

			if ( isset( $submitted['user_email'] ) ) {
				$donor_fields['email'] = $submitted['user_email'];
			}

			return $donor_fields;
		}

		/**
		 * Checks whether the form submission contains profile fields.
		 *
		 * @since  1.0.0
		 *
		 * @return boolean
		 */
		protected function has_profile_fields( $submitted, $user_fields ) {
			foreach ( $user_fields as $key => $field ) {
				if ( $field['requires_registration'] && isset( $submitted[ $key ] ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Returns true if required fields are missing.
		 *
		 * @since  1.0.0
		 *
		 * @param  array $required_fields
		 * @return boolean
		 */
		protected function is_missing_required_fields( $required_fields ) {
			if ( is_user_logged_in() ) {
				return false;
			}

			if ( is_null( $this->get_submitted_value( 'gateway' ) ) ) {
				charitable_get_notices()->add_error(
					sprintf(
						'<p>%s</p>',
						__( 'Your donation could not be processed. No payment gateway was selected.', 'charitable' )
					)
				);

				return false;
			}

			return ! $this->check_required_fields( $required_fields );
		}

		/**
		 * Use custom template for some form fields.
		 *
		 * @since  1.0.0
		 * @since  1.5.0 Deprecated. This is handled by `Charitable_Public_Form_View` now.
		 *
		 * @param  string|false $custom_template Custom template.
		 * @return string|false|Charitable_Template
		 */
		public function use_custom_templates( $custom_template ) {
			charitable_get_deprecated()->deprecated_function(
				__METHOD__,
				'1.5.0'
			);

			return $custom_template;
		}
	}

endif;
