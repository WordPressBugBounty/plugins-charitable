<?php
/**
 * Class responsible for processing webhooks.
 *
 * @package   Charitable Square/Classes/Charitable_Square_Webhook_Processor
 * @author    WP Charitable
 * @copyright Copyright (c) 2021-2022, WP Charitable
 * @license   http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     1.8.7
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Charitable_Square_Webhook_Processor' ) ) :

	/**
	 * Charitable_Square_Webhook_Processor
	 *
	 * @since 1.8.7
	 */
	class Charitable_Square_Webhook_Processor {

		/**
		 * Create instance of the class.
		 *
		 * @since 1.8.7
		 *
		 * @var   Charitable_Square_Webhook_Processor
		 */
		private static $instance;

		/**
		 * Event object.
		 *
		 * @since 1.8.7
		 *
		 * @var   \Square\Event
		 */
		protected $event;

		/**
		 * Gateway helper.
		 *
		 * @since 1.8.7
		 *
		 * @var   Charitable_Gateway_Square
		 */
		protected $gateway;

		/**
		 * Square Event object.
		 *
		 * @deprecated
		 *
		 * @since 1.8.7
		 *
		 * @var   \Square\Event
		 */
		protected $square_event;

		/**
		 * Create class object.
		 *
		 * @since 1.8.7
		 *
		 * @param \Square\Event $event The Square event object.
		 */
		public function __construct( $event ) {
			$this->event   = $event;
			$this->gateway = new Charitable_Gateway_Square();
		}

		/**
		 * Process an incoming Square IPN.
		 *
		 * @since  1.8.7
		 *
		 * @return void
		 */
		public static function process() {

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Charitable_Square_Webhook_Processor PROCESS START ' );
				// phpcs:enable
			}

			// Debug: Log that the Square Core webhook processor is being called.
			if ( charitable_is_debug( 'square' ) ) {
				error_log( '[Square Core] Webhook processor called' ); // phpcs:ignore
			}

			/* Retrieve and validate the request's body. */
			$event = self::get_validated_incoming_event();

			// Debug: Log the event type if it's a refund.
			if ( charitable_is_debug( 'square' ) && $event && isset( $event['type'] ) ) {
				// phpcs:disable
				error_log( '[Square Core] Webhook event type: ' . $event['type'] );
				// phpcs:enable
			}

			if ( ! $event ) {
				status_header( 500 );
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'Charitable_Square_Webhook_Processor PROCESS FUNCTION INVALID SQUARE EVENT - 500 return' );
					// phpcs:enable
				}
				die( __( 'Invalid Square event.', 'charitable' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}

			try {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'Charitable_Square_Webhook_Processor PROCESS FUNCTION TRY' );
					error_log( 'the event is ' . print_r( $event, true ) );
					// phpcs:enable
				}

				$event = self::construct_from_event( $event );

			} catch ( \UnexpectedValueException $e ) {

				status_header( 400 );
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'Charitable_Square_Webhook_Processor PROCESS FUNCTION TRY CATCH' );
					error_log( 'the event is ' . print_r( $event, true ) );
					// phpcs:enable
				}
				die( __( 'Unable to construct Square object with payload.', 'charitable' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			}

			$processor = new Charitable_Square_Webhook_Processor( $event );

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Charitable_Square_Webhook_Processor PROCESS FUNCTION RUN' );
				// phpcs:enable
			}

			$processor->run();
		}

		/**
		 * This parses the returning event from Square and sets the event property.
		 * Under review if it's needed.
		 *
		 * @since 1.8.7
		 *
		 * @param string $event Decoded JSON object from Square.
		 */
		public static function construct_from_event( $event ) {
			return $event;
		}

		/**
		 * Run the processor.
		 *
		 * @since  1.8.7
		 *
		 * @return void
		 */
		public function run() {
			$this->set_square_api_key();

			try {
				status_header( 200 );
				$this->run_event_processors();

				die( __( 'Webhook processed.', 'charitable' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} catch ( Exception $e ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( $e->getMessage() );
					// phpcs:enable
				}
				status_header( 500 );

				die( __( 'Error while retrieving event.', 'charitable' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} //end try
		}

		/**
		 * Set Square API key, which is actually the access token.
		 *
		 * @since  1.8.7
		 *
		 * @return boolean True if the API key is set. False otherwise.
		 */
		public function set_square_api_key() {
			$keys = $this->gateway->get_keys( charitable_get_option( 'test_mode' ) );

			if ( empty( $keys['access_token'] ) ) {
				return false;
			}

			return $this->gateway->setup_api( $keys['access_token'] );
		}

		/**
		 * Get the account ID for the site.
		 *
		 * @since  1.8.7
		 *
		 * @return string|null Account ID if successfull. Null if the account couldn't be retrieved from Square.
		 */
		public function get_site_account_id() {
			$account_id = $this->gateway->get_account_id( 'account_id' );

			if ( empty( $account_id ) ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'get_site_account_id - no account id found' );
					// phpcs:enable
				}
			}

			return $account_id;
		}

		/**
		 * Checks whether the current event is from a Connect webhook and
		 * is for a transaction taking place directly on a connected account.
		 *
		 * @since  1.4.0
		 *
		 * @return boolean
		 */
		public function is_connect_webhook_for_connected_account() {
			return isset( $this->event->account ) && $this->get_site_account_id() != $this->event->account;
		}

		/**
		 * Get the options array to pass when retrieving the event from Square.
		 *
		 * @since  1.8.7
		 *
		 * @return array
		 */
		public function get_options() {
			if ( isset( $this->event->account ) ) {
				return array(
					'square_account' => $this->event->account,
				);
			}

			return array();
		}

		/**
		 * Sets up any default event processors.
		 *
		 * @since  1.8.7
		 *
		 * @return void
		 */
		public function run_event_processors() {
			/**
			 * Default event processors.
			 *
			 * @since 1.8.7
			 *
			 * @param array $processors Array of Square event types and associated callback functions.
			 */
			$default_processors = apply_filters(
				'charitable_square_default_event_processors',
				array(
					'refund.updated'       => array( $this, 'process_refund' ),
					'payment.created'      => array( $this, 'process_payment_created' ),
					'payment.updated'      => array( $this, 'process_payment_updated' ),
					'subscription.created' => array( $this, 'process_subscription_created' ),
					'subscription.updated' => array( $this, 'process_subscription_updated' ),
					'invoice.payment_made' => array( $this, 'process_invoice_payment_made' ),
				)
			);

			// Critical items.
			$event_type       = $this->event['type'];          // example: payment.updated.
			$event_id         = $this->event['event_id'];      // example: 6a8f5f28-54a1-4eb0-a98a-3111513fd4fc.
			$merchant_id      = $this->event['merchant_id'];   // example: 1234567890.
			$event_created_at = $this->event['created_at'];    // example: 2020-02-06T21:27:34.308Z.
			$event_data_type  = $this->event['data']['type'];  // example: payment.
			$event_data_id    = $this->event['data']['id'];    // example: hYy9pRFVxpDsO1FB05SunFWUe9JZY.

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'run_event_processors' );
				error_log( print_r( $default_processors, true ) );
				error_log( 'event type' );
				error_log( print_r( $this->event['type'], true ) );
				// phpcs:enable
			}

			/* Check if this event can be handled by one of our built-in event processors. */
			if ( array_key_exists( $this->event['type'], $default_processors ) ) {

				if ( charitable_is_debug( 'square' ) ) {
					error_log( 'array_key_exists' ); // phpcs:ignore
				}

				/**
				 * Double-check that this isn't a legacy Square webhook.
				 *
				 * @since 1.8.7
				 */
				if ( ! charitable_square_legacy_mode() ) {

					if ( charitable_is_debug( 'square' ) ) {
						error_log( 'double checked this is not a legacy webhook' ); // phpcs:ignore
					}

					$message = call_user_func( $default_processors[ $this->event['type'] ], $this->event );

					/*
					 * Kill processing with a message returned by the event processor.
					 * Some processors return null, and die( null ) is deprecated as of
					 * PHP 8.4. Only null is replaced, so a filtered processor that
					 * returns an int exit status keeps its behaviour.
					 */
					die( null === $message ? '' : $message ); // phpcs:ignore
				}
			}

			/**
			 * Fire an action hook to process the event.
			 *
			 * Note that this will only fire for webhooks that have not already been processed by one
			 * of the default webhook handlers above.
			 *
			 * @since 1.0.0
			 *
			 * @param string        $event_type Type of event.
			 * @param \Square\Event $event      Square event object.
			 */
			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'before charitable_square_ipn_event' );
				// phpcs:enable
			}

			do_action( 'charitable_square_ipn_event', $this->event['type'], $this->event );

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'after charitable_square_ipn_event' );
				// phpcs:enable
			}
		}

		/**
		 * Process the payment_created webhook.
		 * This isn't used in the current implementation.
		 *
		 * @see    https://developer.squareup.com/reference/square/payments-api/webhooks/payment.created
		 * @since  1.8.7
		 *
		 * @param  object $event The Square event object.
		 */
		public function process_payment_created( $event ) {
			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_payment_created - starting' );
				error_log( print_r( $event, true ) );
				// phpcs:enable
			}
		}

		/**
		 * Process the invoice_payment_made webhook.
		 *
		 * @see    https://developer.squareup.com/reference/square/invoices-api/webhooks/invoice.payment_made
		 * @since  1.8.7
		 *
		 * @param  object $event The Square event object.
		 * @return string Response message
		 */
		public function process_invoice_payment_made( $event ) {
			global $wpdb;

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_invoice_payment_made - starting' );
				error_log( print_r( $event, true ) );
				// phpcs:enable
			}
			$object = $event['data']['object']['invoice'];

			$order_id        = $object['order_id'];
			$subscription_id = $object['subscription_id'];
			$status          = $object['status']; // 'PAID'
			$invoice_number  = $object['invoice_number'];
			$invoice_id      = $object['id'];
			$email           = $object['primary_recipient']['email_address'];
			$first_name      = $object['primary_recipient']['given_name'];
			$last_name       = $object['primary_recipient']['family_name'];

			// We need to find the recurring donation with the subscription_id.
			$recurring_donation_id = $wpdb->get_col( // phpcs:ignore
				$wpdb->prepare(
					"SELECT post_id
				FROM $wpdb->postmeta
				WHERE meta_key = '_gateway_subscription_id'
				AND meta_value = %s
				LIMIT 1",
					$subscription_id
				)
			);
			// If any exist, get the first one. Otherwise, return an error.
			if ( count( $recurring_donation_id ) > 0 ) {
				$recurring_donation_id = $recurring_donation_id[0];
			} else {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_invoice_payment_made - no recurring donation found for subscription_id: ' . $subscription_id );
					error_log( print_r( $recurring_donation_id, true ) );
					// phpcs:enable
				}
				return __( 'Invoice Webhook: No recurring donation found for subscription ID', 'charitable' );
			}

			// Get the recurring donation object.
			$recurring_donation = charitable_get_donation( $recurring_donation_id );

			// If the recurring donation is not found, return an error.
			if ( ! $recurring_donation ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_invoice_payment_made - no recurring donation found for subscription_id: ' . $subscription_id );
					// phpcs:enable
				}
				return __( 'Invoice Webhook: No recurring donation found for subscription ID', 'charitable' );
			}

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'recurring donation found' );
				error_log( print_r( $recurring_donation, true ) );
				// phpcs:enable
			}

			// If the recurring donation is not active, return an error.
			if ( 'charitable-active' !== $recurring_donation->get_status() ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_invoice_payment_made - recurring donation is not active' );
					// phpcs:enable
				}
				return __( 'Invoice Webhook: Recurring donation is not active', 'charitable' );
			}

			// Get the information so we can create a new one-time donation that has a post parent of the recurring donation.
			// Updated in 1.8.8.4 to use the new method.
			$amount    = $this->get_donation_amount_with_fees( $recurring_donation );
			$donations = $recurring_donation->get_campaign_donations();

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_invoice_payment_made - donations' );
				error_log( print_r( $donations, true ) );
				// phpcs:enable
			}

			$amount        = $donations[0]->amount;
			$campaign_id   = $donations[0]->campaign_id;
			$campaign_name = $donations[0]->campaign_name;
			$donor_id      = $recurring_donation->get_donor_id();

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_invoice_payment_made - donor_id' );
				error_log( print_r( $donor_id, true ) );
				// phpcs:enable
			}

			// We need to see if this is the first time a donation has been made for this subscription.
			// Because that means in Charitable, there is an initial (pending) donation that needs to be completed.
			$first_donation = $wpdb->get_col( // phpcs:ignore
				$wpdb->prepare(
					"SELECT post_id
				FROM $wpdb->postmeta
				WHERE meta_key = '_square_subscription_donation_first_donation'
				AND meta_value = %d
				LIMIT 1",
					$recurring_donation_id
				)
			);
			if ( count( $first_donation ) > 0 ) {
				// First donation exists! Update!

				$first_donation_id = $first_donation[0];
				$first_donation    = charitable_get_donation( $first_donation_id );

				// This donation needs to be completed.
				$first_donation->update_status( 'charitable-completed' );

				if ( $order_id ) {
					$first_donation->set_gateway_transaction_id( $order_id );
					$message = sprintf( '%s: %s', __( 'Square Order / Transaction ID processor1', 'charitable' ), $order_id );
					$first_donation->log()->add( $message );
				}

				if ( $invoice_id && $invoice_number ) {
					$message = sprintf( '%s: %s', __( 'Square Invoice ID and Number', 'charitable' ), $invoice_id . ' - ' . $invoice_number );
					$first_donation->log()->add( $message );
				}

				// We need to delete the meta key so that we don't do this again.
				delete_post_meta( $first_donation_id, '_square_subscription_donation_first_donation' );

				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'donation upgraded to completed' );
					error_log( print_r( $first_donation, true ) );
					// phpcs:enable
				}
			} else {
				// No first donation exists! Create!

				// Translate Square status to Charitable status.
				switch ( $status ) {
					case 'PAID':
						$status = 'charitable-completed';
						break;
					case 'FAILED':
						$status = 'charitable-failed';
						break;
					default:
						$status = 'charitable-pending';
						break;
				}

				// Create the new donation.
				$new_donation_id = charitable_create_donation(
					array(
						'status'    => $status,
						'gateway'   => 'square',
						'note'      => '',
						'campaigns' => array(
							array(
								'campaign_id' => $campaign_id,
								'amount'      => $amount,
							),
						),
						'user'      => array(
							'first_name' => $first_name,
							'last_name'  => $last_name,
							'email'      => $email,
						),
					)
				);

				$new_donation = new Charitable_Donation( $new_donation_id );

				// Update post parent of the new donation to the recurring donation.
				// Use WP functions to update post parent.
				wp_update_post(
					array(
						'ID'          => $new_donation_id,
						'post_parent' => $recurring_donation_id,
					)
				);

				// Set the gateway subscription id of the new donation to the subscription_id.
				$new_donation->set_gateway_subscription_id( $subscription_id );

				if ( $order_id ) {
					$new_donation->set_gateway_transaction_id( $order_id );
					$message = sprintf( '%s: %s', __( 'Square Order / Transaction ID processor2', 'charitable' ), $order_id );
					$new_donation->log()->add( $message );
				}

				if ( $invoice_id && $invoice_number ) {
					$message = sprintf( '%s: %s', __( 'Square Invoice ID and Number', 'charitable' ), $invoice_id . ' - ' . $invoice_number );
					$new_donation->log()->add( $message );
				}

				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'new donation created' );
					error_log( print_r( $new_donation, true ) );
					// phpcs:enable
				}
			}

			return __( 'Donation Webhook: Invoice payment received', 'charitable' );
		}

		/**
		 * Process the payment_updated webhook.
		 *
		 * @see    https://developer.squareup.com/reference/square/refunds-api/webhooks/payment.updated
		 * @since  1.8.7
		 *
		 * @param  object $event The Square event object.
		 * @return string Response message
		 */
		public function process_payment_updated( $event ) {
			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_payment_updated - starting' );
				// phpcs:enable
			}

			$charge = (array) $event['data']['object']['payment'];

			if ( ! isset( $charge['order_id'] ) ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'Square Webhook - No order ID found... here is the charge' );
					error_log( print_r( $charge, true ) );
					error_log( 'Square Webhook - No order ID found... here is the event' );
					error_log( print_r( $event, true ) );
					// phpcs:enable
				}
				return __( 'Donation Webhook: Missing order ID', 'charitable' );
			}

			$order_id    = $charge['order_id'];
			$customer_id = isset( $charge['customer_id'] ) ? $charge['customer_id'] : '';
			if ( empty( $customer_id ) ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'Square Webhook - No customer ID found... here is the charge' );
					error_log( print_r( $charge, true ) );
					// phpcs:enable
				}
			}
			$donation_id = Charitable_Square_Gateway_Processor::get_donation_with_gateway_transaction_id( $order_id );

			if ( ! $donation_id ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'Square Webhook - No donation found for order ID: ' . $order_id );
					error_log( 'Square Webhook - Going to try to find the donation with the customer ID: ' . $customer_id );
					// phpcs:enable
				}
				// If this is a recurring donation, we have to find the last donation made by the customer (using the customer_id).
				// This is likely the donation that created the subscription. Once we have that, we can add the order_id (also known as the transaction_id) to this single donation for future reference.
				// An event carrying no customer_id has nothing to match on, so the
				// lookup is skipped rather than run with an empty value.
				$donation_id = '' !== $customer_id
					? Charitable_Square_Gateway_Processor::get_donation_with_gateway_customer_id( $customer_id )
					: false;
				if ( ! $donation_id ) {
					if ( charitable_is_debug( 'square' ) ) {
						// phpcs:disable
						error_log( 'Square Webhook - No donation found for order ID: ' . $order_id );
						// phpcs:enable
					}
					return __( 'Donation Webhook: No donation found for order ID', 'charitable' );
				} elseif ( charitable_is_debug( 'square' ) ) {
						// phpcs:disable
						error_log( 'Square Webhook - Found donation for customer ID: ' . $customer_id );
						// phpcs:enable

				}
			}

			$donation = new Charitable_Donation( $donation_id );

			// If there isn't a gateway transaction id (order_id), we need to add it to the donation.
			if ( ! $donation->get_gateway_transaction_id() ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'Square Webhook - Adding gateway transaction ID to donation (LIKELY A RECURRING DONATION): ' . $order_id );
					// phpcs:enable
				}
				$donation->set_gateway_transaction_id( $order_id );
			}

			if ( ! $donation ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'Square Webhook - No donation found for donation ID: ' . $donation_id );
					// phpcs:enable
				}
				return __( 'Donation Webhook: No donation found for donation ID', 'charitable' );
			}

			$payment_data = array(
				'payment_status'      => ! empty( $charge['status'] ) ? $charge['status'] : 'unknown',
				'payment_id'          => ! empty( $charge['id'] ) ? $charge['id'] : '',
				'card_details_status' => ! empty( $charge['card_details']['status'] ) ? $charge['card_details']['status'] : '',
				'receipt_url'         => ! empty( $charge['receipt_url'] ) ? $charge['receipt_url'] : '',
			);

			if ( $charge['status'] === 'unknown' || $charge['receipt_url'] === '' ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'Square Webhook - Unknown payment status or receipt URL' );
					error_log( print_r( $charge, true ) );
					error_log( 'Square Webhook - Unknown payment status or receipt URL' );
					error_log( print_r( $event, true ) );
					// phpcs:enable
				}
				return __( 'Donation Webhook: Unknown payment status or receipt URL', 'charitable' );
			}

			/* Update the donation log. */
			$log = new Charitable_Square_Donation_Log( $donation );

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'made it to where we update the status of the donation to ' . $payment_data['payment_status'] );
				error_log( 'the donation has a status of ' . $donation->get_status() . ' and the payment status is ' . strtolower( $payment_data['payment_status'] ) );
				// phpcs:enable
			}

			$current_donation_status = $donation->get_status();

			// If this is a refunded donation, we don't need to do anything.
			if ( ! empty( $charge['refunded_money'] ) && ! empty( $charge['refunded_money']['amount'] ) ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_payment_updated - Refunded donation' );
					error_log( print_r( $charge, true ) );
					// phpcs:enable
				}
				return __( 'Donation Webhook: Payment ignored (Refunded donation)', 'charitable' );
			}

			/*
			 * Only a donation that is still awaiting an outcome may be moved.
			 *
			 * Every branch of the switch below guarded its write with a deny-list of one
			 * status -- if ( 'charitable-completed' !== $current_donation_status ) and so
			 * on -- which is the same pattern this release replaced in the Stripe and
			 * PayPal handlers. A deny-list of one only stops the write that would have
			 * been a no-op anyway, and lets every other transition through, in both
			 * directions:
			 *
			 *   - a refunded or cancelled donation whose payment.updated carries
			 *     card_details_status CAPTURED was walked forward to Paid;
			 *   - a paid donation whose payment_status later read CANCELED or FAILED was
			 *     walked to Failed;
			 *   - a paid donation whose payment_status read PENDING or APPROVED was walked
			 *     backwards to Pending.
			 *
			 * The refunded check above does not cover these. It reads Square's payload,
			 * not the donation: a donation refunded in Charitable alone, or a payload
			 * without refunded_money, passes it. Square also retries a webhook for up to
			 * ~3 days, so a late or replayed delivery reaches here routinely -- no
			 * forged request is needed.
			 *
			 * charitable-preapproved is in the allow-list alongside charitable-pending
			 * because an authorized-but-uncaptured Square payment legitimately sits there.
			 *
			 * What arrived is recorded on the donation, but deliberately NOT through
			 * Charitable_Square_Donation_Log::log_payment_update_details(). That method
			 * is written for the path that really did change something, and on this one
			 * it does two wrong things: its message is hardcoded to "Payment status
			 * updated to %1$s and card details status is %2$s", so a refunded donation
			 * would be annotated "Payment status updated to Completed" immediately
			 * before the line saying the status was left unchanged -- the opposite of
			 * what happened, in the audit trail this guard exists to protect -- and it
			 * calls set_gateway_payment_id() unconditionally, which is an
			 * update_post_meta() on _gateway_payment_id. Overwriting that meta matters
			 * beyond the log: process_refund() and
			 * Charitable_Gateway_Square::refund_donation_from_dashboard() both resolve
			 * the donation by it, and the method substitutes the literal string
			 * "Not Available" for an absent id.
			 *
			 * Measured, rather than assumed: before this guard existed, 8 of the 10
			 * payload combinations reaching here wrote BOTH _gateway_payment_id and the
			 * "Payment status updated to" line -- they wrote them as part of the status
			 * walk this guard now blocks, which is why not making those writes is
			 * correct. Only two combinations wrote nothing: a current status already
			 * equal to the target, and an unrecognised outer payment_status. An earlier
			 * revision of this comment claimed all of them wrote nothing, which was an
			 * assertion of continuity nobody had measured -- the same mistake, one level
			 * down, that this guard's own predecessor was corrected for.
			 *
			 * Known consequence, not yet addressed: the inner default: arm below was the
			 * one log_payment_update_details() call site not predicated on a status
			 * change, so a settled donation whose payload carries no card_details -- a
			 * non-card tender such as Cash App Pay, ACH or a wallet -- no longer records
			 * _gateway_payment_id at all. That method is its only writer plugin-wide, so
			 * such a donation can lose its Refund control. Tracked separately rather
			 * than widened into this release.
			 *
			 * One accurate log line instead, carrying the same payload detail.
			 *
			 * Consequence worth knowing: past this point $current_donation_status can only
			 * be charitable-pending, so the three branches below that guard a write with
			 * 'charitable-pending' !== $current_donation_status (AUTHORIZED, APPROVED and
			 * PENDING) can no longer fire. They were already no-ops in every case they
			 * could reach -- pending to pending -- so nothing changes behaviourally. They
			 * are left in place rather than deleted because the switch is what documents
			 * Square's payment lifecycle in this file, and because anything that widens
			 * the allow-list above makes them live again.
			 *
			 * @since 1.8.15.4
			 */
			if ( ! in_array( $current_donation_status, array( 'charitable-pending', 'charitable-preapproved' ), true ) ) {
				$donation->log()->add(
					sprintf(
						/* translators: %1$s: the donation's current status; %2$s: the payment status Square reported; %3$s: the card status Square reported; %4$s: Square's payment ID. */
						__( 'A Square payment notification arrived for a donation that is already settled (%1$s). The status was left unchanged. Square reported payment status "%2$s", card status "%3$s", payment ID "%4$s".', 'charitable' ),
						$donation->get_status_label(),
						'' !== $payment_data['payment_status'] ? $payment_data['payment_status'] : '-',
						'' !== $payment_data['card_details_status'] ? $payment_data['card_details_status'] : '-',
						'' !== $payment_data['payment_id'] ? $payment_data['payment_id'] : '-'
					)
				);

				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_payment_updated - donation already settled (' . $current_donation_status . '), status left unchanged' );
					// phpcs:enable
				}

				return __( 'Donation Webhook: Donation already settled, payment update ignored', 'charitable' );
			}

			// Test the overall payment transaction status.
			switch ( strtolower( $payment_data['payment_status'] ) ) {
				// Payment completed successfully.
				case 'completed':
					if ( charitable_is_debug( 'square' ) ) {
						// phpcs:disable
						error_log( 'process_payment_updated - card details status ' . strtolower( $payment_data['card_details_status'] ) );
						// phpcs:enable
					}
					switch ( strtolower( $payment_data['card_details_status'] ) ) {
						case 'authorized':
							if ( charitable_is_debug( 'square' ) ) {
								// phpcs:disable
								error_log( 'process_payment_updated - authorized' );
								// phpcs:enable
							}
							// Funds are held but not captured.
							if ( 'charitable-pending' !== $current_donation_status ) {
								$donation->update_status( 'charitable-pending' );
								$log->log_payment_update_details( $payment_data, $charge );
								if ( charitable_is_debug( 'square' ) ) {
									// phpcs:disable
									error_log( 'the donation has changed to a status of ' . $donation->get_status() );
									// phpcs:enable
								}
							} elseif ( charitable_is_debug( 'square' ) ) {
									// phpcs:disable
									error_log( 'the donation already has a status of charitable-pending' );
									// phpcs:enable

							}
							break;
						case 'captured':
							if ( charitable_is_debug( 'square' ) ) {
								// phpcs:disable
								error_log( 'process_payment_updated - captured' );
								// phpcs:enable
							}
							// The payment has fully completed its lifecycle
							// The funds have been successfully captured from the card. ALL GOOD!
							if ( 'charitable-completed' !== $current_donation_status ) {
								$donation->update_status( 'charitable-completed' );
								$log->log_payment_update_details( $payment_data, $charge );
								if ( charitable_is_debug( 'square' ) ) {
									// phpcs:disable
									error_log( 'the donation has changed to a status of ' . $donation->get_status() );
									// phpcs:enable
								}
							} elseif ( charitable_is_debug( 'square' ) ) {
									// phpcs:disable
									error_log( 'the donation already has a status of charitable-completed' );
									// phpcs:enable

							}
							break;
						case 'failed':
							if ( charitable_is_debug( 'square' ) ) {
								// phpcs:disable
								error_log( 'process_payment_updated - failed' );
								// phpcs:enable
							}
							// Card processing failed.
							if ( 'charitable-failed' !== $current_donation_status ) {
								$donation->update_status( 'charitable-failed' );
								$log->log_payment_update_details( $payment_data, $charge );
								if ( charitable_is_debug( 'square' ) ) {
									// phpcs:disable
									error_log( 'the donation has changed to a status of ' . $donation->get_status() );
									// phpcs:enable
								}
							} elseif ( charitable_is_debug( 'square' ) ) {
									// phpcs:disable
									error_log( 'the donation already has a status of charitable-failed' );
									// phpcs:enable

							}
							break;
						case 'voided':
							if ( charitable_is_debug( 'square' ) ) {
								// phpcs:disable
								error_log( 'process_payment_updated - voided' );
								// phpcs:enable
							}
							// The payment was voided.
							if ( 'charitable-failed' !== $current_donation_status ) {
								$donation->update_status( 'charitable-failed' );
								$log->log_payment_update_details( $payment_data, $charge );
								if ( charitable_is_debug( 'square' ) ) {
									// phpcs:disable
									error_log( 'the donation has changed to a status of ' . $donation->get_status() );
									// phpcs:enable
								}
							} elseif ( charitable_is_debug( 'square' ) ) {
									// phpcs:disable
									error_log( 'the donation already has a status of charitable-failed' );
									// phpcs:enable

							}
							break;
						default:
							// The card details status is unknown.
							$log->log_payment_update_details( $payment_data, $charge );
							if ( charitable_is_debug( 'square' ) ) {
								// phpcs:disable
								error_log( 'process_payment_updated - could not do anything with this payment status: ' . $payment_data['payment_status'] );
								// phpcs:enable
							}
							break;
					}
					break;
				// Payment was canceled.
				case 'canceled':
				case 'failed':
					if ( 'charitable-failed' !== $current_donation_status ) {
						$donation->update_status( 'charitable-failed' );
						$log->log_payment_update_details( $payment_data, $charge );
						if ( charitable_is_debug( 'square' ) ) {
							// phpcs:disable
							error_log( 'the donation has changed to a status of ' . $donation->get_status() );
							// phpcs:enable
						}
					} elseif ( charitable_is_debug( 'square' ) ) {
							// phpcs:disable
							error_log( 'the donation already has a status of charitable-failed' );
							// phpcs:enable

					}
					break;
				// Payment approved but not yet completed.
				case 'approved':
					if ( 'charitable-pending' !== $current_donation_status ) {
						$donation->update_status( 'charitable-pending' );
						$log->log_payment_update_details( $payment_data, $charge );
						if ( charitable_is_debug( 'square' ) ) {
							// phpcs:disable
							error_log( 'the donation has changed to a status of ' . $donation->get_status() );
							// phpcs:enable
						}
					} elseif ( charitable_is_debug( 'square' ) ) {
							// phpcs:disable
							error_log( 'the donation already has a status of charitable-pending' );
							// phpcs:enable

					}
					break;
				// Payment is pending.
				case 'pending':
					if ( 'charitable-pending' !== $current_donation_status ) {
						$donation->update_status( 'charitable-pending' );
						$log->log_payment_update_details( $payment_data, $charge );
						if ( charitable_is_debug( 'square' ) ) {
							// phpcs:disable
							error_log( 'the donation has changed to a status of ' . $donation->get_status() );
							// phpcs:enable
						}
					} elseif ( charitable_is_debug( 'square' ) ) {
							// phpcs:disable
							error_log( 'the donation already has a status of charitable-pending' );
							// phpcs:enable

					}
					break;
				default:
					if ( charitable_is_debug( 'square' ) ) {
						// phpcs:disable
						error_log( 'process_payment_updated - could not do anything with this payment status: ' . $payment_data['payment_status'] );
						// phpcs:enable
					}
					break;
			}

			return __( 'Donation Webhook: Payment updated', 'charitable' );
		}

		/**
		 * Process a refund initiated via the Square dashboard.
		 *
		 * @see    https://developer.squareup.com/docs/refunds-api/webhooks
		 * Example webhook payload for refund.created event:
		 * Example webhook payload for refund.created event:
		 * {
		 *   "merchant_id": "6SSW7HV8K2ST5",
		 *   "type": "refund.updated",
		 *   "event_id": "bc316346-6691-4243-88ed-6d651a0d0c47",
		 *   "created_at": "2020-02-06T22:14:16.421Z",
		 *   "data": {
		 *     "type": "refund",
		 *     "id": "KkAkhdMsgzn59SM8A89WgKwekxLZY_ptNBVqHYxt5gAdfcobBe4u1AZsXhoz06KTtuq9Ls24P",
		 *     "object": {
		 *       "refund": {
		 *         "id": "KkAkhdMsgzn59SM8A89WgKwekxLZY_ptNBVqHYxt5gAdfcobBe4u1AZsXhoz06KTtuq9Ls24P",
		 *         "created_at": "2020-02-06T21:27:41.836Z",
		 *         "updated_at": "2020-02-06T22:14:16.381Z",
		 *         "amount_money": {
		 *           "amount": 1000,
		 *           "currency": "USD"
		 *         },
		 *         "status": "COMPLETED",
		 *         "processing_fee": [
		 *           {
		 *             "effective_at": "2020-02-06T23:27:31.000Z",
		 *             "type": "INITIAL",
		 *             "amount_money": {
		 *               "amount": -59,
		 *               "currency": "USD"
		 *             }
		 *           }
		 *         ],
		 *         "location_id": "NAQ1FHV6ZJ8YV",
		 *         "order_id": "haOyDuHiqtAXMk0d8pDKXpL7Jg4F",
		 *         "payment_id": "KkAkhdMsgzn59SM8A89WgKwekxLZY",
		 *         "version": 10
		 *       }
		 *     }
		 *   }
		 * }
		 *
		 * @since  1.8.7
		 *
		 * @param  object $event The Square event object.
		 * @return string Response message
		 */
		public function process_refund( $event ) {
			global $wpdb;
			$charge = (array) $event['data']['object'];

			/**
			 * If we're missing a donation ID, stop processing.
			 * This probably isn't a Charitable payment.
			 */
			if ( ! isset( $charge['refund']['id'] ) ) {
				return __( 'Donation Webhook: Missing transaction ID', 'charitable' );
			}

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Square Webhook - Processing refund' );
				// phpcs:enable
			}

			$transaction_id = $charge['refund']['id'];
			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Square Webhook - Transaction ID: ' . $transaction_id );
				// phpcs:enable
			}

			$refund_amount   = $charge['refund']['amount_money']['amount'];
			$refund_currency = $charge['refund']['amount_money']['currency'];

			// Square sends amounts in the smallest currency unit (cents for
			// USD, yen for JPY, etc.). process_refund() expects the site's
			// display unit, so divide by 100 unless this is a zero-decimal
			// currency.
			if ( ! Charitable_Square_Gateway_Processor::is_zero_decimal_currency( $refund_currency ) ) {
				$refund_amount = $refund_amount / 100;
			}

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Square Webhook - Refund Amount: ' . $refund_amount );
				// phpcs:enable
			}

			$refund_status = $charge['refund']['status']; // should be COMPLETED.
			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Square Webhook - Refund Status: ' . $refund_status );
				// phpcs:enable
			}

			$order_id = $charge['refund']['order_id'];
			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Square Webhook - Order ID: ' . $order_id );
				// phpcs:enable
			}

			$payment_id = $charge['refund']['payment_id'];
			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Square Webhook - Payment ID: ' . $payment_id );
				// phpcs:enable
			}

			// We need to search post meta to find a _gateway_payment_id that matches the payment_id.
			$sql = $wpdb->prepare(
				"SELECT post_id
				FROM $wpdb->postmeta
				WHERE meta_key = '_gateway_payment_id'
				AND meta_value = %s",
				$payment_id
			);

			$donation_id = $wpdb->get_col( $sql ); // phpcs:ignore

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( '[Square Core] Webhook - Donation ID: ' . print_r( $donation_id, true ) );
				// phpcs:enable
			}

			if ( empty( $donation_id ) ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( '[Square Core] Webhook - No donation found for payment ID: ' . $payment_id );
					// phpcs:enable
				}
				return __( 'Donation Webhook: Refund processed', 'charitable' );
			}

			$donation = charitable_get_donation( $donation_id[0] );

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( '[Square Core] Webhook - Donation found: ' . print_r( $donation, true ) );
				// phpcs:enable
			}

			$donation->process_refund( $refund_amount, __( 'Donation refunded from the Square dashboard.', 'charitable' ) );

			return __( 'Donation Webhook: Refund processed', 'charitable' );
		}

		/**
		 * Process the subscription.created webhook.
		 *
		 * @since  1.8.7
		 *
		 * @param  object $event The Square event object.
		 * @return string Response message
		 */
		public function process_subscription_created( $event ) {
			if ( ! $this->is_recurring_installed() ) {
				return __( 'Subscription Webhook: Unable to process without Charitable Recurring extension.', 'charitable' );
			}

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_subscription_created - starting' );
				error_log( print_r( $event, true ) );
				// phpcs:enable
			}

			$object       = $event['data']['object'];
			$subscription = $this->get_subscription_for_webhook_object( $object['subscription'] );

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_subscription_created - subscription' );
				error_log( print_r( $subscription, true ) );
				error_log( 'process_subscription_created - object' );
				error_log( print_r( $object, true ) );
				// phpcs:enable
			}

			if ( empty( $subscription ) ) {
				return __( 'Subscription Webhook: Missing subscription', 'charitable' );
			}

			$square_status  = $this->get_subscription_status( $object['subscription']['status'] );
			$current_status = $subscription->get_status();

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_subscription_created - square_status' );
				error_log( print_r( $square_status, true ) );
				error_log( 'process_subscription_created - current_status' );
				error_log( print_r( $current_status, true ) );
				// phpcs:enable
			}

			/*
			 * A cancelled subscription is terminal; subscription.created must not revive it.
			 *
			 * The guard here was a deny-list of one, 'charitable-completed' !== $current_status,
			 * the same pattern this release replaced for donations. Square retries a webhook
			 * for up to ~3 days and nothing in this file dedupes on event id, so a late or
			 * replayed subscription.created carrying ACTIVE walked a locally cancelled
			 * subscription back to charitable-active -- restarting billing on a subscription
			 * the donor or an administrator had already ended.
			 *
			 * The refused set is get_terminal_subscription_statuses(), shared with
			 * process_subscription_updated() so the two cannot drift apart. A
			 * subscription.created legitimately moves a subscription between the
			 * non-terminal states, charitable-failed included.
			 *
			 * Also guards $square_status itself: get_subscription_status() has no default
			 * arm, so Square's PAUSED and PENDING statuses both return null, which made this
			 * condition true and called update_status( null ). That bails safely inside
			 * update_status() with a doing_it_wrong, but it is a dead-end write either way.
			 *
			 * @since 1.8.15.4
			 */
			if ( is_null( $square_status ) ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_subscription_created - Square status "' . $object['subscription']['status'] . '" has no Charitable equivalent, status left unchanged' );
					// phpcs:enable
				}
			} elseif ( $this->is_terminal_subscription_reactivation( $current_status, $square_status ) ) {
				/*
				 * Recorded where an administrator can see it, not only under a debug
				 * flag that ships off. When Charitable has a subscription ended and
				 * Square does not, invoice.payment_made keeps creating completed
				 * renewal donations underneath it, and without this line nothing on the
				 * subscription explains why its status never moved.
				 *
				 * Guarded with instanceof, NOT class_exists(). The log class is required
				 * unconditionally by class-charitable-square-compatibility.php, so
				 * class_exists() is always true and guards nothing; the real hazard is
				 * the constructor's Charitable_Recurring_Donation type hint.
				 * get_subscription_for_webhook_object() resolves through a postmeta
				 * lookup with no post_type filter, and process_invoice_payment_made()
				 * writes _gateway_subscription_id onto renewal donations too, so an
				 * orphaned renewal donation can come back here as a plain
				 * Charitable_Donation and a hard type error would 500 the webhook --
				 * which Square then retries for days. instanceof is also correct when
				 * Recurring is absent entirely: the class is undefined, so it is false.
				 */
				if ( $subscription instanceof Charitable_Recurring_Donation ) {
					$terminal_log = new Charitable_Square_Recurring_Donation_Log( $subscription );

					$terminal_log->log_custom_message( 'Square reported status "' . $square_status . '" for a subscription that has already ended (' . $current_status . '). The status was left unchanged.' );
				}

				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_subscription_created - subscription has already ended (' . $current_status . '), status left unchanged' );
					// phpcs:enable
				}

				/*
				 * Returned distinctly rather than falling through to "Recurring donation
				 * updated", which told Square and the webhook health check that the
				 * subscription had been updated when it deliberately had not. Matches
				 * the payment.updated guard in this release.
				 *
				 * @since 1.8.15.4
				 */
				return __( 'Subscription Webhook: Subscription has already ended, status change ignored', 'charitable' );
			} elseif ( $square_status !== $current_status ) {
				$subscription->update_status( $square_status );
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_subscription_created - updated the status of the subscription to ' . $square_status );
					// phpcs:enable
				}
			}

			return __( 'Subscription Webhook: Recurring donation updated', 'charitable' );
		}

		/**
		 * Process the subscription.updated webhook.
		 *
		 * @since  1.8.7
		 *
		 * @param  object $event The Square event object.
		 * @return string Response message
		 */
		public function process_subscription_updated( $event ) {
			global $wpdb;

			if ( ! $this->is_recurring_installed() ) {
				return __( 'Subscription Webhook: Unable to process without Charitable Recurring extension.', 'charitable' );
			}

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_subscription_updated - incoming event' );
				error_log( print_r( $event, true ) );
				// phpcs:enable
			}

			$object = $event['data']['object'];

			// Early return if subscription data is missing.
			if ( empty( $object['subscription'] ) ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_subscription_updated - Missing subscription data in webhook' );
					// phpcs:enable
				}
				return __( 'Subscription Webhook: Missing subscription data', 'charitable' );
			}

			$subscription = $this->get_subscription_for_webhook_object( $object['subscription'] );

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_subscription_updated - subscription' );
				error_log( print_r( $subscription, true ) );
				// phpcs:enable
			}

			// Early return if no subscription found.
			if ( ! $subscription ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_subscription_updated - No subscription found for ID: ' . $object['subscription']['id'] );
					// phpcs:enable
				}
				return __( 'Subscription Webhook: No subscription found', 'charitable' );
			}

			$square_status   = $this->get_subscription_status( $object['subscription']['status'] );
			$current_status  = $subscription->get_status();
			$subscription_id = $subscription->get_donation_id();

			$cancel_confirmed = false;

			// The subscription could be ACTIVE but still "cancelled". Because the subscription is not immediately cancelled, we need to check the canceled_date.
			if ( isset( $object['subscription']['canceled_date'] ) && 'active' === strtolower( $object['subscription']['status'] ) ) {
				// Check and see if there is metadata for the subscription for a "canncelled to be confirmed".
				$cancelled_to_be_confirmed = get_post_meta( $subscription_id, '_square_cancelled_to_be_confirmed', true );
				if ( 'true' === strtolower( $cancelled_to_be_confirmed ) ) {
					/*
					 * instanceof guards only the log, never the status decision below.
					 * The constructor type-hints Charitable_Recurring_Donation and this
					 * lookup can resolve to a plain Charitable_Donation, which would 500
					 * the webhook. Gating the whole branch would instead change what
					 * status the subscription gets, so the guard is kept this narrow.
					 *
					 * @since 1.8.15.4
					 */
					if ( $subscription instanceof Charitable_Recurring_Donation ) {
						$log = new Charitable_Square_Recurring_Donation_Log( $subscription );
						$log->log_custom_message( 'Subscription cancelled via Square via admin.' );
					}

					$square_status    = 'charitable-cancelled';
					$cancel_confirmed = true;
				}
			}

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'process_subscription_updated - square_status' );
				error_log( print_r( $square_status, true ) );
				error_log( 'process_subscription_updated - current_status' );
				error_log( print_r( $current_status, true ) );
				error_log( 'process_subscription_updated - subscription_id' );
				error_log( print_r( $subscription_id, true ) );
				// phpcs:enable
			}

			/*
			 * Same two guards as process_subscription_created(), for the same reasons.
			 *
			 * This one had no status guard whatsoever: any subscription.updated whose
			 * mapped status differed was applied, so a late or replayed delivery carrying
			 * ACTIVE reactivated a cancelled subscription and restarted its billing.
			 *
			 * The refused set is get_terminal_subscription_statuses(), shared with
			 * process_subscription_created(). An earlier revision of this release named
			 * only charitable-cancelled here while created() also refused
			 * charitable-completed, so this handler still reactivated a subscription that
			 * had finished its term, one that had expired, and one whose donor had asked
			 * to cancel. Only a move OUT of a terminal state is refused, which is what
			 * leaves the canceled_date branch above free to confirm a "Pending
			 * Cancellation" subscription as cancelled.
			 *
			 * get_subscription_status() returns null for any Square status outside its
			 * switch, which includes PAUSED and PENDING, so the null check stops a
			 * dead-end update_status( null ).
			 *
			 * @since 1.8.15.4
			 */
			if ( is_null( $square_status ) ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_subscription_updated - Square status "' . $object['subscription']['status'] . '" has no Charitable equivalent, status left unchanged' );
					// phpcs:enable
				}
			} elseif ( $this->is_terminal_subscription_reactivation( $current_status, $square_status ) ) {
				/*
				 * Recorded for an administrator, for the same reason as in created(),
				 * and guarded with instanceof for the same reason -- see that comment.
				 */
				if ( $subscription instanceof Charitable_Recurring_Donation ) {
					$terminal_log = new Charitable_Square_Recurring_Donation_Log( $subscription );

					$terminal_log->log_custom_message( 'Square reported status "' . $square_status . '" for a subscription that has already ended (' . $current_status . '). The status was left unchanged.' );
				}

				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_subscription_updated - subscription has already ended (' . $current_status . '), status left unchanged' );
					// phpcs:enable
				}

				/* Returned distinctly, for the same reason as in created(). */
				return __( 'Subscription Webhook: Subscription has already ended, status change ignored', 'charitable' );
			} elseif ( $square_status !== $current_status ) {

				$subscription->update_status( $square_status );
				if ( 'charitable-cancelled' === $square_status && $subscription instanceof Charitable_Recurring_Donation && ! $cancel_confirmed ) {
					$log = new Charitable_Square_Recurring_Donation_Log( $subscription );
					$log->log_custom_message( 'Subscription cancelled via Square.' );
				}

				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'process_subscription_updated - updated the status of the subscription to ' . $square_status );
					// phpcs:enable
				}

				if ( 'charitable-cancelled' === $square_status ) {

					// If the status is 'suspended', we need to fail the last pending donation.
					// Find the lastest child post of the parent post (which has an ID of $subscription_id).
					$sql         = $wpdb->prepare(
						"SELECT ID
						FROM $wpdb->posts
						WHERE post_parent = %s
						ORDER BY post_date DESC
						LIMIT 1",
						$subscription_id
					);
					$donation_id = $wpdb->get_col( $sql ); // phpcs:ignore

					if ( ! empty( $donation_id ) ) {

						if ( charitable_is_debug( 'square' ) ) {
							// phpcs:disable
							error_log( 'process_subscription_updated - sql was: ' . $sql );
							error_log( 'process_subscription_updated - donation_id' );
							error_log( print_r( $donation_id[0], true ) );
							// phpcs:enable
						}

						if ( ! empty( $donation_id[0] ) && is_numeric( $donation_id[0] ) && $donation_id[0] > 0 ) {
							$donation = charitable_get_donation( intval( $donation_id[0] ) );

							/*
							 * Fail the last donation only if it really is still pending.
							 *
							 * The query above takes the most recent child of the
							 * subscription by post_date, whatever its status, and this
							 * then marked it Failed unconditionally -- despite the log
							 * message it writes saying "the last pending donation". On a
							 * subscription cancelled after a successful renewal, the most
							 * recent child is the renewal that was paid, so cancelling in
							 * Square flipped a completed donation to Failed. That moves
							 * money out of the campaign's raised total and the donor's
							 * history, and it is not recoverable from the webhook.
							 *
							 * Guarded rather than re-queried so the behaviour stays the
							 * same for the case the code was written for -- a cancellation
							 * that strands a pending renewal -- and does nothing in the
							 * case it was never meant to touch.
							 *
							 * @since 1.8.15.4
							 */
							if ( $donation && in_array( $donation->get_status(), array( 'charitable-pending', 'charitable-preapproved' ), true ) ) {
								$donation->update_status( 'charitable-failed' );

								$log = new Charitable_Square_Donation_Log( $donation );
								$log->log_custom_message( 'Subscription cancelled. Failed the last pending donation.' );
							} elseif ( charitable_is_debug( 'square' ) ) {
								// phpcs:disable
								error_log( 'process_subscription_updated - last donation is not pending (' . ( $donation ? $donation->get_status() : 'not found' ) . '), left unchanged' );
								// phpcs:enable
							}
						}
					}
				}
			}

			return __( 'Subscription Webhook: Recurring donation updated', 'charitable' );
		}

		/**
		 * Return a recurring donation object for a particular invoice, or false if
		 * none is found.
		 *
		 * @since  1.8.7
		 *
		 * @param  object $the_object The invoice or subscription object received from Square.
		 * @return Charitable_Recurring_Donation|false
		 */
		private function get_subscription_for_webhook_object( $the_object ) {
			$subscription_id = ! empty( $the_object['id'] ) ? $the_object['id'] : '';

			// This charitable_recurring_get_subscription_by_gateway_id() function exits in the Charitable Recurring extension.
			if ( function_exists( 'charitable_recurring_get_subscription_by_gateway_id' ) ) {
				return charitable_recurring_get_subscription_by_gateway_id( $subscription_id, 'square' );
			}

			return false;
		}

		/**
		 * Given a Square subscription status, return the corresponding Charitable status.
		 *
		 * @since  1.8.7
		 *
		 * @param  string $status Square subscription status.
		 * @return string
		 */
		public function get_subscription_status( $status ) {
			switch ( strtolower( $status ) ) {
				case 'incomplete':
				case 'trialing':
					return 'charitable-pending';

				case 'active':
					return 'charitable-active';

				case 'past_due':
					return 'charitable-cancel';

				case 'canceled':
				case 'unpaid':
				case 'incomplete_expired':
				case 'deactivated':
					return 'charitable-cancelled';
			}
		}

		/**
		 * When payment failures for a particular payment intent, update the failure count.
		 *
		 * After three failures, cancel the payment intent.
		 *
		 * @since  1.4.9
		 *
		 * @param  Charitable_Abstract_Donation $donation       The donation to be updated.
		 * @param  string                       $payment_intent The payment intent id.
		 * @return void
		 */
		public function update_payment_failure_count( Charitable_Abstract_Donation $donation, $payment_intent ) {
			$failure_count  = (int) get_post_meta( $donation->ID, '_square_payment_intent_failure_count', true );
			$failure_count += 1; // phpcs:ignore Squiz.Operators.IncrementDecrementUsage.Found

			/* Update the failure count. */
			update_post_meta( $donation->ID, '_square_payment_intent_failure_count', $failure_count );

			/**
			 * Filter the threshold number of failures after which a payment intent
			 * should be cancelled.
			 *
			 * @since 1.4.9
			 *
			 * @param int $threshold The threshold number.
			 */
			$threshold = apply_filters( 'charitable_square_payment_failure_cancellation_threshold', 3 );

			/* The threshold has been reached, so cancel the payment intent. */
			if ( $threshold <= $failure_count ) {
				$intent = new Charitable_Square_Payment_Intent( $payment_intent );
				$intent->cancel();

				/* Add a log message. */
				$donation->log()->add(
					sprintf(
					/* translators: %d: threshold */
						__( 'The payment intent has been cancelled after %d failed payment attempts.', 'charitable' ),
						$threshold
					)
				);
			}
		}

		/**
		 * Subscription statuses a Square webhook may not move a subscription out of.
		 *
		 * Both subscription handlers consult this, so that the two cannot drift apart
		 * again. An earlier revision of this release gave them different terminal sets:
		 * process_subscription_created() refused cancelled and completed while
		 * process_subscription_updated() refused only cancelled, so a retried
		 * subscription.updated carrying Square's still-ACTIVE view reactivated a
		 * subscription that had finished its term, and one that had expired.
		 *
		 * It does NOT re-fire the completion email, as an earlier revision of this
		 * comment claimed: send_with_donation_id() checks is_sent_already() first, and
		 * that stays true once a successful send is logged, so a
		 * completed-to-active-to-completed round trip sends nothing. It would resend
		 * only where the first send failed or the email was disabled at the time.
		 *
		 * charitable-failed is deliberately absent. A failed subscription that Square
		 * reports as ACTIVE again is a legitimate recovery after a retried payment and
		 * must still be allowed to move.
		 *
		 * charitable-cancel is listed for completeness rather than for a path Square
		 * can currently produce: Square's status set is PENDING, ACTIVE, CANCELED,
		 * DEACTIVATED and PAUSED, so get_subscription_status() never maps to it, and
		 * nothing in the Square path writes it. It is reachable only by a manual
		 * administrator change, where refusing to reactivate is still the right answer.
		 *
		 * Known gap, not addressed here: Square can RESUME a DEACTIVATED subscription,
		 * which maps to charitable-cancelled, so the resumed subscription's ACTIVE
		 * event is refused and Charitable stays Cancelled while Square bills. That
		 * predates this release -- updated() already refused cancelled -- and wants its
		 * own escape rather than a hole in this set.
		 *
		 * @since  1.8.15.4
		 *
		 * @return string[]
		 */
		private function get_terminal_subscription_statuses() {
			return array(
				'charitable-cancelled', // Cancelled outright.
				'charitable-cancel',    // "Pending Cancellation" -- the donor has asked to stop.
				'charitable-completed', // Ran its full donation_length.
				'charitable-expired',   // Reached its end date.
			);
		}

		/**
		 * Whether a Square status would reactivate a subscription that has already ended.
		 *
		 * Movement between two terminal states is allowed: process_subscription_updated()
		 * confirms a "Pending Cancellation" subscription as cancelled from Square's own
		 * canceled_date, and that transition must still apply. What is refused is a
		 * subscription that has ended being moved back to a live state.
		 *
		 * @since  1.8.15.4
		 *
		 * @param  string $current_status The subscription's current status.
		 * @param  string $square_status  The status mapped from Square's payload.
		 * @return boolean
		 */
		private function is_terminal_subscription_reactivation( $current_status, $square_status ) {
			$terminal = $this->get_terminal_subscription_statuses();

			return in_array( $current_status, $terminal, true ) && ! in_array( $square_status, $terminal, true );
		}

		/**
		 * Check whether Recurring Donations is active.
		 *
		 * @since  1.8.7
		 *
		 * @return boolean
		 */
		private function is_recurring_installed() {
			return class_exists( 'Charitable_Recurring' );
		}

		/**
		 * For an IPN request, get the validated incoming event object.
		 *
		 * @since  1.8.7
		 * @since  1.4.0 Returns an array instead of an object.
		 * @since  1.8.7 Debug logging.
		 *
		 * @return false|array If valid, returns an object. Otherwise false.
		 */
		private static function get_validated_incoming_event() {
			$body = @file_get_contents( 'php://input' ); // phpcs:ignore

			// Debug logging.
			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Raw webhook body: ' . $body );
				error_log( 'Request method: ' . $_SERVER['REQUEST_METHOD'] );
				error_log( 'Content type: ' . ( isset( $_SERVER['CONTENT_TYPE'] ) ? $_SERVER['CONTENT_TYPE'] : 'not set' ) );
				// phpcs:enable
			}

			/*
			 * Verify Square's webhook signature before trusting the payload.
			 *
			 * Square signs every webhook by computing an HMAC-SHA256 over
			 * ( notification_url . request_body ) using the subscription's
			 * signature key, and sends the base64 result in the
			 * x-square-hmacsha256-signature header. We recompute it with the
			 * stored signing secret and reject anything that does not match.
			 * Without this an unauthenticated caller could POST a forged event
			 * to the public charitable-listener=square_core endpoint and tamper
			 * with donation, refund, and subscription records.
			 *
			 * @since 1.8.11.3
			 */
			$signature_header = isset( $_SERVER['HTTP_X_SQUARE_HMACSHA256_SIGNATURE'] ) ? wp_unslash( $_SERVER['HTTP_X_SQUARE_HMACSHA256_SIGNATURE'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A cryptographic signature is compared byte-for-byte and must not be altered by sanitization.
			$mode             = Charitable_Square_Helpers::get_mode();

			/*
			 * The signing secret is stored per mode. Lite's Signature Key field
			 * saves it under `gateways_square`, so that wins. Charitable Pro
			 * saves it under `gateways_square_core`, which is kept as a
			 * fallback so a site that moved from Pro to Lite keeps verifying.
			 * Lite must be read first: otherwise a stale Pro key would override
			 * a new key entered in Lite and every webhook would fail.
			 */
			$signature_key = Charitable_Square_Helpers::get_webhook_signature_key( $mode );

			/*
			 * Verify against the exact URL registered with Square
			 * ( Charitable_Square_WebhooksManager registers with
			 * get_webhook_url() ), so sites using the CHARITABLE_SQUARE_WHURL
			 * override still validate. Fall back to the REST URL if needed.
			 */
			$notification_url = Charitable_Square_Helpers::get_webhook_url();
			if ( empty( $notification_url ) ) {
				$notification_url = Charitable_Square_Helpers::get_webhook_url_for_rest();
			}

			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Square webhook signature header: ' . ( ! empty( $signature_header ) ? 'present' : 'missing' ) );
				error_log( 'Square webhook signing secret: ' . ( ! empty( $signature_key ) ? 'stored' : 'not stored' ) );
				// phpcs:enable
			}

			if ( ! empty( $signature_key ) && ! empty( $signature_header ) ) {

				/*
				 * Resolve the Square SDK webhook helper. Lite bundles the SDK
				 * under the unprefixed \Square namespace; also accept a
				 * prefixed (scoped) build so a future packaging change cannot
				 * silently disable verification.
				 */
				$helper_class = '';
				if ( class_exists( '\Square\Utils\WebhooksHelper' ) ) {
					$helper_class = '\Square\Utils\WebhooksHelper';
				} elseif ( class_exists( '\CharitableSquareSDK\Utils\WebhooksHelper' ) ) {
					$helper_class = '\CharitableSquareSDK\Utils\WebhooksHelper';
				}

				if ( '' === $helper_class ) {
					// Fail closed: a signed request we cannot verify is treated
					// as untrusted. Partial verification is worse than none.
					error_log( 'Square webhook REJECTED: WebhooksHelper class unavailable, cannot verify signature.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					return false;
				}

				/*
				 * Square signs over the EXACT notification URL saved in the
				 * webhook subscription. Before 1.8.15 the settings screen showed
				 * the URL without the slash before the query string, and Pro
				 * offers a path form, so sites can be registered under more than
				 * one form. Verify against every form this site could have been
				 * registered under and accept if any matches, as Pro does. This
				 * does not weaken security: a valid signature for any candidate
				 * still requires the signing secret.
				 *
				 * @since 1.8.15
				 */
				$listener_arg   = array( 'charitable-listener' => Charitable_Gateway_Square::ID );
				$candidate_urls = array(
					$notification_url,
					Charitable_Square_Helpers::get_webhook_url_for_rest(),
					esc_url_raw( add_query_arg( $listener_arg, untrailingslashit( home_url() ) ) ),
					sprintf( '%s/charitable-listener/%s', untrailingslashit( home_url() ), Charitable_Gateway_Square::ID ),
				);

				// The URL exactly as this request arrived (proxies, www, scheme edge cases).
				if ( ! empty( $_SERVER['HTTP_HOST'] ) && ! empty( $_SERVER['REQUEST_URI'] ) ) {
					$is_https         = ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] ) || 443 === (int) ( isset( $_SERVER['SERVER_PORT'] ) ? $_SERVER['SERVER_PORT'] : 0 );
					$candidate_urls[] = ( $is_https ? 'https://' : 'http://' ) . wp_unslash( $_SERVER['HTTP_HOST'] ) . wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only used as HMAC input; a forged value cannot produce a valid signature without the secret.
				}

				$candidate_urls = array_values( array_unique( array_filter( array_map( 'strval', $candidate_urls ) ) ) );

				$is_valid = false;
				foreach ( $candidate_urls as $candidate_url ) {
					try {
						if ( $helper_class::verifySignature( $body, $signature_header, $signature_key, $candidate_url ) ) {
							$is_valid = true;
							if ( charitable_is_debug( 'square' ) ) {
								error_log( 'Square webhook signature verified against URL: ' . $candidate_url ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
							}
							break;
						}
					} catch ( \Throwable $e ) {
						// Fail closed: an SDK error on one candidate never counts as a match.
						if ( charitable_is_debug( 'square' ) ) {
							error_log( 'Square webhook signature verification error: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
						}
					}
				}

				if ( ! $is_valid ) {
					if ( charitable_is_debug( 'square' ) ) {
						error_log( 'Square webhook REJECTED: signature verification failed.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					}
					return false;
				}

				if ( charitable_is_debug( 'square' ) ) {
					error_log( 'Square webhook signature verified OK.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			} elseif ( ! empty( $signature_key ) && empty( $signature_header ) ) {
				// A signing secret is configured but the request is unsigned: reject.
				if ( charitable_is_debug( 'square' ) ) {
					error_log( 'Square webhook REJECTED: signing secret configured but request has no signature header.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
				return false;
			}

			/*
			 * No signing secret stored. Historically the processor fell through
			 * here to a merchant_id presence check and ACCEPTED the (unsigned)
			 * event, which let an unauthenticated caller forge Square webhooks on
			 * any site that had not yet stored a signing secret. Fail closed: the
			 * event is refused unless enforcement is explicitly disabled.
			 *
			 * Connecting Square over OAuth does NOT register a webhook or store a
			 * signing secret. The admin creates the subscription in the Square
			 * Developer Console and pastes its Signature Key into the Enable
			 * Webhooks section of the Square settings screen (saved to
			 * gateways_square[ mode ][ webhooks-secret ]). Until that is done,
			 * refused events stop donations and refunds from reconciling, and
			 * Charitable_Square_WebhooksHealthCheck::missing_signing_secret_notice()
			 * shows an admin notice pointing at that field.
			 *
			 * @since 1.8.12
			 * @version 1.8.15 Corrected: a reconnect never stored the secret.
			 */
			if ( empty( $signature_key ) ) {

				/**
				 * Filter whether to enforce Square webhook signature verification
				 * when no signing secret is stored.
				 *
				 * Defaults to true (fail closed). Returning false restores the
				 * legacy behaviour of accepting unsigned events and re-opens the
				 * forgery vector, so it should only be used as a temporary escape
				 * hatch while reconnecting Square.
				 *
				 * @since 1.8.12
				 *
				 * @param bool $enforce Whether to reject unsigned events. Default true.
				 */
				$enforce_signature = (bool) apply_filters( 'charitable_square_webhook_enforce_signature', true );

				if ( $enforce_signature ) {
					error_log( 'Square webhook REJECTED: no signing secret stored. Paste the Signature Key from your Square Developer Console webhook subscription into Charitable > Settings > Payment Gateways > Square > Enable Webhooks, then save.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					return false;
				}

				if ( charitable_is_debug( 'square' ) ) {
					error_log( 'Square webhook WARNING: no signing secret stored and signature enforcement disabled via the charitable_square_webhook_enforce_signature filter - accepting unsigned event.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			}

			$event = json_decode( $body, true );

			// Debug logging for decoded event.
			if ( charitable_is_debug( 'square' ) ) {
				// phpcs:disable
				error_log( 'Decoded event: ' . print_r( $event, true ) );
				if ( json_last_error() !== JSON_ERROR_NONE ) {
					error_log( 'JSON decode error: ' . json_last_error_msg() );
				}
				// phpcs:enable
			}

			if ( ! is_array( $event ) || ! array_key_exists( 'merchant_id', $event ) ) {
				if ( charitable_is_debug( 'square' ) ) {
					// phpcs:disable
					error_log( 'Invalid event format or missing merchant_id' );
					// phpcs:enable
				}
				return false;
			}

			return $event;
		}

		/**
		 * Create instance of the class.
		 *
		 * @since 1.8.7
		 *
		 * @return Charitable_Square_Webhook_Processor
		 */
		public static function get_instance() {
			if ( null === self::$instance ) {
				self::$instance = new self( true );
			}
			return self::$instance;
		}

		/**
		 * Get the donation amount including fees if fee relief is enabled.
		 *
		 * @since  1.8.8.4
		 *
		 * @param  Charitable_Donation $donation The donation object.
		 * @return float
		 */
		private function get_donation_amount_with_fees( $donation ) {
			// Check if fee relief is enabled and donor opted to cover fees
			if ( $donation->get( 'cover_fees' ) ) {
				// Use the total donation amount including fees
				return \Charitable_Currency::get_instance()->cast_to_decimal_format( $donation->get( 'total_donation_with_fees' ) );
			}

			// Return the standard donation amount
			return $donation->get_total_donation_amount( true );
		}
	}
endif;
