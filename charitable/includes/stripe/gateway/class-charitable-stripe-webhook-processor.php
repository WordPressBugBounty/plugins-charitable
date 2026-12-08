<?php
/**
 * Class responsible for processing webhooks.
 *
 * @package   Charitable Stripe/Classes/Charitable_Stripe_Webhook_Processor
 * @author    Eric Daams
 * @copyright Copyright (c) 2021-2022, WPCharitable
 * @license   http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     1.3.0
 * @version   1.4.13
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Charitable_Stripe_Webhook_Processor' ) ) :

	/**
	 * Charitable_Stripe_Webhook_Processor
	 *
	 * @since 1.3.0
	 */
	class Charitable_Stripe_Webhook_Processor {

		/**
		 * Event object.
		 *
		 * @since 1.3.0
		 *
		 * @var   \Stripe\Event
		 */
		protected $event;

		/**
		 * Gateway helper.
		 *
		 * @since 1.3.0
		 *
		 * @var   Charitable_Gateway_Stripe_AM
		 */
		protected $gateway;

		/**
		 * Stripe Event object.
		 *
		 * @deprecated
		 *
		 * @since 1.3.0
		 * @since 1.4.0 Deprecated.
		 *
		 * @var   \Stripe\Event
		 */
		protected $stripe_event;

		/**
		 * Create class object.
		 *
		 * @since 1.3.0
		 *
		 * @param \Stripe\Event $event Incoming event object.
		 *
		 */
		public function __construct( \Stripe\Event $event ) {
			$this->event   = $event;
			$this->gateway = new Charitable_Gateway_Stripe_AM();
		}

		/**
		 * Process an incoming Stripe IPN.
		 *
		 * @since  1.3.0
		 *
		 * @return void
		 */
		public static function process() {

			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( 'Charitable_Stripe_Webhook_Processor PROCESS FUNCTION ' );
			}
			// phpcs:enable

			/* Retrieve and validate the request's body with signature verification. */
			$event = self::get_validated_incoming_event();

			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( print_r( $event, true ) );
			}
			// phpcs:enable

			if ( ! $event ) {
				status_header( 403 );
				die( __( 'Invalid or unverified Stripe event.', 'charitable' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}

			// get_validated_incoming_event() now returns a verified \Stripe\Event object.
			if ( ! ( $event instanceof \Stripe\Event ) ) {
				status_header( 400 );
				die( __( 'Unable to construct Stripe object with payload.', 'charitable' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}

			$processor = new Charitable_Stripe_Webhook_Processor( $event );
			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( 'Charitable_Stripe_Webhook_Processor PROCESS FUNCTION RUN' );
			}
			// phpcs:enable
			$processor->run();
		}

		/**
		 * Run the processor.
		 *
		 * @since  1.3.0
		 * @since  1.8.9.5 Fixed fatal error when ErrorException is thrown by using type-safe exception handling.
		 *
		 * @return void
		 */
		public function run() {
			$this->set_stripe_api_key();

			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( sprintf( '[STRIPE_WEBHOOK] run() started - Event: %s | Type: %s', $this->event->id, $this->event->type ) );
			}
			// phpcs:enable

			try {
				status_header( 200 );

				/* This is Stripe's test webhook, so just die with a success message. */
				if ( 'evt_00000000000000' == $this->event->id ) {
					die( __( 'Test webhook successfully received.', 'charitable' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}

				$this->run_event_processors();

				// phpcs:disable
				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] run() completed successfully - Event: %s | Type: %s', $this->event->id, $this->event->type ) );
				}
				// phpcs:enable

				die( __( 'Webhook processed.', 'charitable' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			} catch ( Exception $e ) {
				// Handle Stripe API exceptions that have getJsonBody method
				if ( method_exists( $e, 'getJsonBody' ) ) {
					$body = $e->getJsonBody();
					// phpcs:disable
					if ( charitable_is_debug() ) {
						error_log( sprintf( '[STRIPE_WEBHOOK] Stripe API Error - Event: %s | Message: %s', $this->event->id, $body['error']['message'] ) );
					}
					// phpcs:enable
				} else {
					// Handle generic PHP exceptions (ErrorException, etc.)
					// phpcs:disable
					if ( charitable_is_debug() ) {
						error_log( sprintf( '[STRIPE_WEBHOOK] Exception caught - Event: %s | Type: %s | Exception: %s | File: %s:%d', $this->event->id, $this->event->type, get_class( $e ) . ': ' . $e->getMessage(), $e->getFile(), $e->getLine() ) );
					}
					// phpcs:enable
				}

				status_header( 500 );
				die( __( 'Error while processing webhook.', 'charitable' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}//end try
		}

		/**
		 * Set Stripe API key.
		 *
		 * @since  1.3.0
		 *
		 * @return boolean True if the API key is set. False otherwise.
		 */
		public function set_stripe_api_key() {
			$keys = $this->gateway->get_keys( false === $this->event->livemode );

			if ( empty( $keys['secret_key'] ) ) {
				return false;
			}

			return $this->gateway->setup_api( $keys['secret_key'] );
		}

		/**
		 * Get the account ID for the site.
		 *
		 * @since  1.3.0
		 *
		 * @return string|null Account ID if successfull. Null if the account couldn't be retrieved from Stripe.
		 */
		public function get_site_account_id() {
			$account_id = $this->gateway->get_value( 'account_id' );

			if ( empty( $account_id ) ) {
				try {
					$this->set_stripe_api_key();

					$account    = \Stripe\Account::retrieve();
					$account_id = $account->id;

					/* Store the account id in the gateway settings. */
					$options                                  = get_option( 'charitable_settings' );
					$options['gateways_stripe']['account_id'] = $account_id;

					update_option( 'charitable_settings', $options );

				} catch ( Exception $e ) {
					$account_id = null;
				}
			}

			return $account_id;
		}

		/**
		 * Check whether the current event is from a Connect webhook and is signed for the platform account.
		 *
		 * @since  1.3.0
		 *
		 * @return boolean
		 */
		public function is_connect_webhook_for_site_account_id() {
			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( 'is_connect_webhook_for_site_account_id' );
				error_log( print_r( $this->event->account, true ) );
				error_log( print_r( $this->get_site_account_id(), true ) );
				error_log( print_r( isset( $this->event->account ) && $this->get_site_account_id() == $this->event->account, true ) );
			}
			// phpcs:enable
			return isset( $this->event->account ) && $this->get_site_account_id() == $this->event->account; // phpcs:ignore WordPress.PHP.StrictComparisons.LooseComparison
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
			return isset( $this->event->account ) && $this->get_site_account_id() != $this->event->account; // phpcs:ignore WordPress.PHP.StrictComparisons.LooseComparison
		}

		/**
		 * Get the options array to pass when retrieving the event from Stripe.
		 *
		 * @since  1.3.0
		 *
		 * @return array
		 */
		public function get_options() {
			if ( isset( $this->event->account ) ) {
				return [
					'stripe_account' => $this->event->account,
				];
			}

			return [];
		}

		/**
		 * Sets up any default event processors.
		 *
		 * @since  1.3.0
		 *
		 * @return void
		 */
		public function run_event_processors() {
			/**
			 * Default event processors.
			 *
			 * @since 1.3.0
			 *
			 * @param array $processors Array of Stripe event types and associated callback functions.
			 */
			$default_processors = apply_filters(
				'charitable_stripe_default_event_processors',
				[
					'charge.refunded'               => [ $this, 'process_refund' ],
					'invoice.created'               => [ $this, 'process_invoice_created' ],
					'invoice.payment_failed'        => [ $this, 'process_invoice_payment_failed' ],
					'invoice.payment_succeeded'     => [ $this, 'process_invoice_payment_succeeded' ],
					'customer.subscription.updated' => [ $this, 'process_customer_subscription_updated' ],
					'customer.subscription.deleted' => [ $this, 'process_customer_subscription_deleted' ],
					'payment_intent.payment_failed' => [ $this, 'process_payment_intent_payment_failed' ],
					'payment_intent.succeeded'      => [ $this, 'process_payment_intent_succeeded' ],
					'checkout.session.completed'    => [ $this, 'process_checkout_session_completed' ],
				]
			);

			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( 'run_event_processors' );
				error_log( 'default_processors' );
				error_log( print_r( $default_processors, true ) );
				error_log( '$this->event->type' );
				error_log( print_r( $this->event->type, true ) );
			}
			// phpcs:enable

			/* Check if this event can be handled by one of our built-in event processors. */
			if ( array_key_exists( $this->event->type, $default_processors ) ) {

				// phpcs:disable
				if ( charitable_is_debug() ) {
					error_log( 'array_key_exists' );
				}
				// phpcs:enable

				/**
				 * Double-check that this isn't a Connect webhook for the site account.
				 *
				 * We want to skip processing for those because there will be a duplicate
				 * standard webhook coming in as well, for the same event.
				 *
				 * If you still want to do something with the Connect webhook, you can use
				 * the `charitable_stripe_ipn_event` hook below.
				 */
				if ( ! $this->is_connect_webhook_for_site_account_id() ) {

					// phpcs:disable
					if ( charitable_is_debug() ) {
						error_log( '! $this->is_connect_webhook_for_site_account_id()' );
					}
					// phpcs:enable

					$processor = $default_processors[ $this->event->type ];
				if ( is_callable( $processor ) ) {
					$message = $processor( $this->event );
				} else {
					$message = 'Invalid processor';
				}

					/* Kill processing with a message returned by the event processor. */
					die( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
			 * @param \Stripe\Event $event      Stripe event object.
			 */
			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( 'before charitable_stripe_ipn_event' );
			}
			// phpcs:enable
			do_action( 'charitable_stripe_ipn_event', $this->event->type, $this->event );
			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( 'after charitable_stripe_ipn_event' );
			}
			// phpcs:enable
		}

		/**
		 * Process a refund initiated via the Stripe dashboard.
		 *
		 * @see    https://stripe.com/docs/api#events
		 *
		 * @since  1.3.0
		 *
		 * @param  object $event The Stripe event object.
		 * @return string Response message
		 */
		public function process_refund( $event ) {
			$charge = $event->data->object;

			/**
			 * If we're missing a donation ID, stop processing.
			 * This probably isn't a Charitable payment.
			 */
			if ( ! isset( $charge->metadata->donation_id ) ) {
				return __( 'Donation Webhook: Missing donation ID', 'charitable' );
			}

			$donation_id   = $charge->metadata->donation_id;
			$refund        = $charge->refunds->data[0];
			$refund_amount = $refund->amount;

			if ( ! Charitable_Stripe_Gateway_Processor::is_zero_decimal_currency( $refund->currency ) ) {
				$refund_amount = $refund_amount / 100;
			}

			if ( Charitable::DONATION_POST_TYPE !== get_post_type( $donation_id ) ) {
				return __( 'Donation Webhook: Refund donation ID not valid', 'charitable' );
			}

			$donation = new Charitable_Donation( $donation_id );

			/**
			 * Ensure that the gateway transaction ID matches the charge ID, to avoid refunding a
			 * donation originally made on a different site.
			 *
			 * @see https://bitbucket.org/wpcharitable/charitable-stripe/issues/54/webhooks-distinguish-between-webhooks-for
			 */
			if ( $donation->get_gateway_transaction_id() != $charge->id ) {
				return __( 'Donation Webhook: Charge ID does not match donation reference on this site', 'charitable' );
			}

			$donation->process_refund( $refund_amount, __( 'Donation refunded from the Stripe dashboard.', 'charitable' ) );

			return __( 'Donation Webhook: Refund processed', 'charitable' );
		}

		/**
		 * Process the payment_intent.payment_failed webhook.
		 *
		 * @since  1.4.0
		 *
		 * @param  object $event The Stripe event object.
		 * @return string Response message.
		 */
		public function process_payment_intent_payment_failed( $event ) {
			$payment_intent = $event->data->object;

			/* Process a failed payment intent for a subscription payment. */
			if ( ! is_null( $payment_intent->invoice ) ) {
				return $this->process_payment_intent_payment_failed_for_subscription( $event );
			}

			if ( ! isset( $payment_intent->metadata->donation_id ) ) {
				return __( 'Donation Webhook: Missing donation ID', 'charitable' );
			}

			$donation_id = $payment_intent->metadata->donation_id;

			if ( Charitable::DONATION_POST_TYPE !== get_post_type( $donation_id ) ) {
				return __( 'Donation Webhook: Donation ID not valid', 'charitable' );
			}

			$donation = new Charitable_Donation( $donation_id );

			/**
			 * Ensure that the payment intent matches the one we have on record for this
			 * donation, to make sure this is the correct donation.
			 *
			 * @see https://github.com/Charitable/Charitable-Stripe/issues/54/
			 */
			if ( get_post_meta( $donation_id, '_stripe_payment_intent', true ) != $payment_intent->id ) {
				return __( 'Donation Webhook: Payment Intent does not match donation reference on this site', 'charitable' );
			}

			/* Log the payment error along with the error code. */
			$donation->log()->add(
				sprintf(
					'%1$s Error code: <a href="%2$s" target="_blank">%3$s</a>',
					$payment_intent->last_payment_error->message,
					$payment_intent->last_payment_error->doc_url,
					$payment_intent->last_payment_error->code
				)
			);

			/* Record the number of payment failures. */
			$this->update_payment_failure_count( $donation, $payment_intent->id );

			/* Mark the donation as Failed. */
			$donation->update_status( 'charitable-failed' );

			return __( 'Donation Webhook: Donation marked as Failed', 'charitable' );
		}

		/**
		 * Process a payment intent payment failure for a subscription payment.
		 *
		 * @since  1.4.0
		 *
		 * @param  object $event The Stripe event object.
		 * @return string
		 */
		public function process_payment_intent_payment_failed_for_subscription( $event ) {
			if ( ! $this->is_recurring_installed() ) {
				return __( 'Subscription Webhook: Unable to process without Charitable Recurring extension.', 'charitable' );
			}

			$payment_intent = $event->data->object;

			try {
				$gateway = new Charitable_Gateway_Stripe_AM;
				$gateway->setup_api();

				/* Get the invoice, so we can get the subscription id from that. */
				$invoice = \Stripe\Invoice::retrieve( $payment_intent->invoice, $this->get_options() );
			} catch ( Exception $e ) {
				return __( 'Donation Webhook: Unable to retrieve invoice for failed payment intent.', 'charitable' );
			}

			$subscription = charitable_recurring_get_subscription_by_gateway_id( $invoice->subscription, 'stripe' );

			if ( ! $subscription || ! is_a( $subscription, 'Charitable_Recurring_Donation' ) ) {
				return __( 'Donation Webhook: No matching subscription found for invoice with failed payment intent.', 'charitable' );
			}

			$subscription_log = new Charitable_Stripe_Recurring_Donation_Log( $subscription );
			$first_donation   = $subscription->get_first_donation_id();

			/* Make sure this is not for the first donation. */
			if ( 'charitable-pending' != get_post_status( $first_donation ) ) {
				$subscription_log->log_failed_renewal_invoice( $invoice->id, $invoice->payment_intent );

				/* Mark the subscription as cancelled. */
				if ( 'canceled' == $payment_intent->status ) {
					$subscription->update_status( 'charitable-cancelled' );
					return __( 'Donation Webhook: Recurring donation for payment intent marked as cancelled.', 'charitable' );
				} else {
					$subscription->update_status( 'charitable-cancel' );
					return __( 'Donation Webhook: Recurring donation for payment intent marked as pending cancellation.', 'charitable' );
				}
			}

			/* This was the first donation, so mark the recurring donation as failed. */
			$subscription->set_to_failed(
				$subscription_log->get_failed_invoice_log_message( $invoice->id, $invoice->payment_intent )
			);

			/* Log the payment error along with the error code. */
			$donation = new Charitable_Donation( $first_donation );
			$donation->log()->add(
				sprintf(
					'%1$s Error code: <a href="%2$s" target="_blank">%3$s</a>',
					$payment_intent->last_payment_error->message,
					$payment_intent->last_payment_error->doc_url,
					$payment_intent->last_payment_error->code
				)
			);

			/* Record the number of payment failures. */
			$this->update_payment_failure_count( $donation, $invoice->payment_intent );

			/* Mark the donation as Failed. */
			$donation->update_status( 'charitable-failed' );

			return __( 'Donation Webhook: Recurring donation and initial payment for payment intent marked as failed', 'charitable' );
		}

		/**
		 * Process the payment_intent.succeeded webhook.
		 *
		 * @since  1.4.0
		 *
		 * @param  object $event The Stripe event object.
		 * @return string Response message.
		 */
		public function process_payment_intent_succeeded( $event ) {

			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( 'process_payment_intent_succeeded' );
			}
			// phpcs:enable

			$payment_intent = $event->data->object;

			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( print_r( $payment_intent, true ) );
			}
			// phpcs:enable

			if ( ! isset( $payment_intent->metadata->donation_id ) ) {
				return __( 'Donation Webhook: Missing donation ID', 'charitable' );
			}

			$donation_id = $payment_intent->metadata->donation_id;

			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( print_r( $donation_id, true ) );
			}
			// phpcs:enable

			if ( Charitable::DONATION_POST_TYPE !== get_post_type( $donation_id ) ) {
				return __( 'Donation Webhook: Donation ID not valid', 'charitable' );
			}

			/**
			 * Ensure that the payment intent matches the one we have on record for this
			 * donation, to make sure this is the correct donation.
			 *
			 * @see https://bitbucket.org/wpcharitable/charitable-stripe/issues/54/webhooks-distinguish-between-webhooks-for
			 */
			if ( get_post_meta( $donation_id, '_stripe_payment_intent', true ) != $payment_intent->id ) {
				return __( 'Donation Webhook: Payment Intent does not match donation reference on this site', 'charitable' );
			}

			$donation = new Charitable_Donation( $donation_id );

			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( print_r( $donation, true ) );
			}
			// phpcs:enable

			/*
			 * Never resurrect a settled donation.
			 *
			 * This is the primary path that completes a Stripe donation -- the
			 * checkout.session.completed docblock below points at this handler for
			 * exactly that -- and it reached update_status( 'charitable-completed' )
			 * with no status check at all. Stripe retries undelivered events for
			 * days, and charge.refunded is dispatched to a different handler with no
			 * ordering guarantee between them, so a refund followed by a retried
			 * payment_intent.succeeded walked the donation back to Paid: the refund
			 * is erased from the books and the amount re-enters the campaign total,
			 * because charitable_approval_donation_statuses counts only
			 * charitable-completed.
			 *
			 * 1.8.15.3 guarded the session handler's unpaid branch and 1.8.15.4 its
			 * paid branch; both are the secondary path. Same allowlist here.
			 *
			 * The guard precedes the Connect log lines, which append on every retry. It
			 * returns only after recording the charge id -- see the branch below.
			 *
			 * @since 1.8.15.4
			 */
			if ( ! in_array( $donation->get_status(), array( 'charitable-pending', 'charitable-preapproved' ), true ) ) {
				/*
				 * The charge id is recorded even though the status is left alone.
				 *
				 * log_charge() is not a log write: it calls
				 * set_gateway_transaction_id(), and _gateway_transaction_id is the
				 * field process_refund() matches the incoming charge against.
				 *
				 * It is one of two writers, not the only one.
				 * charitable_stripe_get_charge_id_for_donation()
				 * (charitable-stripe-donation-functions.php:73) also writes it, and on
				 * real data it is the dominant one: it scrapes the payments/pi_... line
				 * out of the donation log when an administrator opens the donation
				 * screen, so most populated values hold a pi_ id rather than a ch_ one.
				 * That self-heal is also why the loss this branch prevents is permanent
				 * rather than merely temporary -- once a pi_ id is written there, the
				 * comparison against an incoming ch_ id can never match.
				 *
				 * A donation can legitimately be settled before this event arrives --
				 * Stripe Checkout completes it from checkout.session.completed with no
				 * ordering guarantee between the two events, the admin "sync pending
				 * donations" tool completes it without a charge id, and an
				 * administrator can mark it Paid by hand. Returning without this
				 * write left _gateway_transaction_id empty, so a later refund from the
				 * Stripe dashboard failed with "Charge ID does not match donation
				 * reference on this site" and the donation stayed Paid, still counting
				 * toward the campaign total -- the same harm this guard exists to
				 * prevent, reached from the other side.
				 *
				 * log_charge() returns early when the stored value already matches, so
				 * this costs nothing on a retry and appends no log line. Only the
				 * non-Connect branch below ever sets this field, so only that case is
				 * mirrored here -- which is also why the Connect check is made here
				 * rather than something cheaper: diverging from the branch the main path
				 * would have taken is worse than the check. On a Connect install whose
				 * account_id is not yet cached, that check reaches get_site_account_id(),
				 * which calls Stripe and then writes charitable_settings through
				 * update_option(). That is pre-existing, and the main path calls it on
				 * every non-settled webhook so the value caches almost immediately, but
				 * it is a real cost on a path that previously had none.
				 *
				 * This records the charge id on refunded, failed and cancelled donations
				 * too, which makes process_refund() -- itself carrying no status
				 * allowlist -- reachable for them. The effect is bounded, not nothing:
				 * Charitable_Donation::process_refund() clamps each campaign's share to
				 * what has not already been refunded, so a replay adds zero.
				 *
				 * @since 1.8.15.4
				 */
				if ( ! $this->is_connect_webhook_for_connected_account() && isset( $payment_intent->charges->data[0]->id ) ) {
					$settled_log = new Charitable_Stripe_Donation_Log( $donation );

					$settled_log->log_charge( $payment_intent->charges->data[0]->id );
				}

				return __( 'Donation Webhook: Donation already settled, payment intent ignored', 'charitable' );
			}

			/* Update the donation log. */
			$log = new Charitable_Stripe_Donation_Log( $donation );

			if ( $this->is_connect_webhook_for_connected_account() ) {
				// phpcs:disable
				if ( charitable_is_debug() ) {
					error_log( 'is_connect_webhook_for_connected_account' );
				}
				// phpcs:enable
				$log->log_connected_account( $this->event->account );
				$log->log_connect_details( $payment_intent );
			} else {
				// phpcs:disable
				if ( charitable_is_debug() ) {
					error_log( 'NOT is_connect_webhook_for_connected_account' );
					error_log( print_r( $payment_intent->charges->data[0]->id, true ) );
				}
				// phpcs:enable
				$log->log_charge( $payment_intent->charges->data[0]->id );

				/**
				 * If this was a payment on the platform but with funds going to a
				 * connected account, log the relevant details.
				 */
				if ( ! is_null( $payment_intent->application_fee_amount ) ) {
					$log->log_connect_details( $payment_intent );
				}
			}

			// phpcs:disable
			if ( charitable_is_debug() ) {
				error_log( 'made it to charitable-completed' );
			}
			// phpcs:enable
			/* Finally, update the donation status. */
			$donation->update_status( 'charitable-completed' );

			return __( 'Donation Webhook: Donation marked as Paid', 'charitable' );
		}

		/**
		 * Process the checkout.session.completed webhook.
		 *
		 * When a session is completed, a `payment_intent.succeeded` or
		 * `payment_intent.payment_failed` event is also fired, so we
		 * update the status of the donation when that is received.
		 *
		 * This handler also records the payment intent in the Donation log.
		 *
		 * It used to say that was necessary "since the payment intent is not logged
		 * when the donation is initially processed for Checkout". That has not been
		 * true since 2022: Charitable_Stripe_Gateway_Processor_Checkout records it
		 * unconditionally right after the Session is created
		 * (class-charitable-stripe-gateway-processor-checkout.php:99), and the Session
		 * carries a payment_intent at creation on the pinned API version. The Elements
		 * flow records it too. So the write here is a belt-and-braces one, not the only
		 * one -- correcting this because the stale claim misled two separate revisions
		 * of this release into reasoning about _stripe_payment_intent as though it
		 * could be absent on a settled Checkout donation.
		 *
		 * @since   1.4.0
		 * @version 1.8.15.4 Corrected a stale claim about where the payment intent is recorded.
		 *
		 * @param  object $event The Stripe event object.
		 * @return string Response message.
		 */
		public function process_checkout_session_completed( $event ) {
			$session     = $event->data->object;
			$donation_id = $session->client_reference_id;

			/**
			 * Ensure that the session id matches the session id we recorded for this donation.
			 *
			 * @see https://bitbucket.org/wpcharitable/charitable-stripe/issues/54/webhooks-distinguish-between-webhooks-for
			 */
			if ( $session->id != get_post_meta( $donation_id, '_stripe_session_id', true ) ) {
				return __( 'Donation Webhook: Session id does not match donation reference on this site', 'charitable' );
			}

			/* Ensure the post type is correct. */
			if ( Charitable::DONATION_POST_TYPE !== get_post_type( $donation_id ) ) {
				return __( 'Donation Webhook: Donation ID not valid', 'charitable' );
			}

			/* Process subscriptions separately. */
			if ( 'subscription' === $session->mode ) {
				return $this->process_checkout_session_completed_for_subscription( $event );
			}

			/* If this is not a subscription, we need a payment intent. */
			if ( is_null( $session->payment_intent ) ) {
				return __( 'Donation Webhook: Missing payment intent', 'charitable' );
			}

			$donation = new Charitable_Donation( $donation_id );
			$log      = new Charitable_Stripe_Donation_Log( $donation );

			/*
			 * A completed Checkout Session does not mean the money arrived.
			 *
			 * Stripe sets payment_status to 'unpaid' when the session used a
			 * delayed-notification payment method -- ACH Direct Debit, SEPA, Bacs, Boleto and
			 * friends -- where completing checkout and settling the payment are days apart.
			 * This handler read none of that and marked the donation Paid regardless, so such
			 * a donation was receipted and counted towards the campaign before any money moved,
			 * and only flipped to Failed later if the payment eventually failed.
			 *
			 * Charitable pins payment_method_types to 'card' when it creates the session, and
			 * cards settle at completion, so a stock install never reaches this. A site adding
			 * a delayed method through the charitable_stripe_payment_method_types filter does.
			 *
			 * Only a positively non-paid status downgrades the donation; an absent field is
			 * left to the existing behaviour so no genuine payment regresses on a payload that
			 * does not carry it. The payment_intent.succeeded webhook completes the donation
			 * when the money actually arrives.
			 *
			 * @since 1.8.15.3
			 */
			$payment_status = isset( $session->payment_status ) ? (string) $session->payment_status : '';

			if ( '' !== $payment_status && ! in_array( $payment_status, array( 'paid', 'no_payment_required' ), true ) ) {

				/*
				 * Never walk a completed donation backwards. Stripe does not guarantee event
				 * order and retries undelivered events for days, so a session event can arrive
				 * or be retried after payment_intent.succeeded has already completed the
				 * donation. It still carries the session's original "unpaid" snapshot, and
				 * downgrading on that would un-pay a donation that really was paid.
				 *
				 * @since 1.8.15.3
				 */
				/*
				 * An allowlist, not a deny-list. Only a donation that is still awaiting its
				 * outcome may be moved to pending. Naming 'charitable-completed' alone let
				 * every other settled state fall through: a refunded, cancelled or failed
				 * donation was walked back to pending by a retried session event carrying
				 * its original "unpaid" snapshot, erasing a refund or a recorded failure.
				 *
				 * @since 1.8.15.3
				 */
				if ( ! in_array( $donation->get_status(), array( 'charitable-pending', 'charitable-preapproved' ), true ) ) {
					return __( 'Session Webhook: Donation already settled, session payment status ignored', 'charitable' );
				}

				$donation->update_status( 'charitable-pending' );

				$donation->log()->add(
					sprintf(
						/* translators: %s: Stripe payment status */
						__( 'Stripe Checkout session completed with payment status "%s". The donation stays pending until the payment succeeds.', 'charitable' ),
						esc_html( $payment_status )
					)
				);

				$log->log_payment_intent( $session->payment_intent );

				return __( 'Session Webhook: Donation left pending, the session was not paid', 'charitable' );
			}

			/*
			 * Never resurrect a settled donation.
			 *
			 * The same allowlist the unpaid path above uses, for the same reason and
			 * against the same hazard: Stripe does not guarantee event order and
			 * retries undelivered events for days, so a checkout.session.completed
			 * event can arrive or be retried after the donation has been refunded,
			 * cancelled or marked failed. Completing on that snapshot would erase the
			 * refund or the recorded failure and report the donation as paid again.
			 *
			 * 1.8.15.3 fixed exactly this on the unpaid branch and left the paid
			 * branch calling update_status( 'charitable-completed' ) unguarded.
			 *
			 * Placed ahead of the currency check because everything from here on
			 * exists to complete the donation; a donation that is already settled
			 * should take none of it, including appending another currency log line
			 * on every retry.
			 *
			 * An already-completed donation returns here as well, but that is tidiness
			 * rather than protection: update_status() already returns 0 when the new
			 * status equals the old one (abstract-class-charitable-abstract-donation.php:971),
			 * so a replay never re-completed the donation and never re-fired the
			 * receipt email, and log_payment_intent() is itself idempotent. The states
			 * this actually protects are refunded, cancelled and failed, which were
			 * genuinely walked forward to completed.
			 *
			 * @since 1.8.15.4
			 */
			if ( ! in_array( $donation->get_status(), array( 'charitable-pending', 'charitable-preapproved' ), true ) ) {
				/*
				 * The Payment Intent is deliberately NOT recorded here.
				 *
				 * An earlier revision of this release wrote it on this path, reasoning
				 * that an administrator who marks a Checkout donation Paid by hand
				 * before the webhook lands would otherwise leave _stripe_payment_intent
				 * unset and have the donation skipped by the pending-donation sync tool
				 * forever. That reasoning was wrong in its decisive part: the sync tool's
				 * query pins post_status to charitable-pending
				 * (class-charitable-stripe-admin.php:1013), so a donation an
				 * administrator has marked Paid can never be returned by it whatever the
				 * meta holds.
				 *
				 * Writing it was not merely useless. process_payment_intent_payment_failed()
				 * matches a donation by _stripe_payment_intent and reaches
				 * update_status( 'charitable-failed' ) with no status check of its own, so
				 * recording the intent on a settled donation is what lets a late or
				 * retried payment_intent.payment_failed walk a Paid donation to Failed.
				 * The empty meta was the only thing keeping that handler off it.
				 *
				 * Contrast process_payment_intent_succeeded(), which does record its
				 * charge id on the settled path: that field, _gateway_transaction_id, has
				 * a consumer that needs it (process_refund()), and recording it opens
				 * nothing.
				 *
				 * @since 1.8.15.4
				 */
				return __( 'Session Webhook: Donation already settled, session completion ignored', 'charitable' );
			}

			/*
			 * Record a mismatch between the session CURRENCY and the donation.
			 *
			 * Currency only -- the session total is deliberately not compared. The session is
			 * created server-side from the donation's own line items and is pinned to it by
			 * the _stripe_session_id check above, so there is no request an attacker can make
			 * that changes either value. A mismatch therefore means something upstream is
			 * wrong rather than something hostile, and is logged for diagnosis rather than
			 * used to refuse the donation -- failing a genuinely paid donation on a rounding
			 * or zero-decimal discrepancy would be worse than the thing it guards, and an
			 * amount comparison would have to reproduce the zero-decimal branch exactly to
			 * avoid doing so.
			 *
			 * @since 1.8.15.3
			 */
			if ( isset( $session->currency ) && strtoupper( (string) $session->currency ) !== strtoupper( $donation->get_currency() ) ) {
				$donation->log()->add(
					sprintf(
						/* translators: 1: session currency, 2: donation currency */
						__( 'Stripe Checkout session currency (%1$s) does not match the donation currency (%2$s).', 'charitable' ),
						esc_html( strtoupper( (string) $session->currency ) ),
						esc_html( strtoupper( $donation->get_currency() ) )
					)
				);
			}

			/* Mark the donation as complete. */
			$donation->update_status( 'charitable-completed' );

			/* Log the Payment Intent to the session. */
			if ( $this->is_connect_webhook_for_connected_account() ) {
				$log->log_connected_account( $this->event->account );
				$log->log_connect_details_with_payment_intent_id( $session->payment_intent, $this->get_options() );
			} else {
				$log->log_payment_intent( $session->payment_intent );
			}

			return __( 'Session Webhook: Donation updated with Payment Intent data', 'charitable' );
		}

		/**
		 * Process a checkout.session.completed event for a subscription.
		 *
		 * @since  1.4.3
		 *
		 * @param  object $event The Stripe event object.
		 * @return string
		 */
		public function process_checkout_session_completed_for_subscription( $event ) {
			$session     = $event->data->object;
			$donation_id = $session->client_reference_id;

			/* Make sure we have a subscription. */
			if ( is_null( $session->subscription ) ) {
				return __( 'Session Webhook: Missing subscription', 'charitable' );
			}

			/* Mark the donation as complete. */
			$donation     = charitable_get_donation( $donation_id );
			$subscription = $donation->get_donation_plan();

			/* Make sure a valid subscription exists. */
			if ( ! $subscription ) {
				return __( 'Session Webhook: Invalid subscription', 'charitable' );
			}

			/* Log the subscription id. */
			$log = new Charitable_Stripe_Recurring_Donation_Log( $subscription );
			$log->log_subscription( $session->subscription );

			/* If the subscription should end after a certain amount of time, set that. */
			if ( method_exists( $subscription, 'get_donation_length' ) ) {
				$length = (int) $subscription->get_donation_length();

			if ( $length ) {
				$cancel_at = charitable_recurring_calculate_future_date(
					$length,
					$subscription->get_donation_period(),
					date( 'Y-m-d 00:00:00' ), // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
					'U'
				);

					/* Set the cancel_at in the subscription. */
					try {
						$stripe_sub            = \Stripe\Subscription::retrieve( $session->subscription, $this->get_options() );
						$stripe_sub->cancel_at = $cancel_at - HOUR_IN_SECONDS;
						$stripe_sub->save();
					} catch ( Exception $e ) {
						$subscription->update_donation_log( __( 'Unable to set cancel time for subscription.', 'charitable' ) );
					}
				}
			}

			return __( 'Session Webhook: Donation and subscription updated with session data', 'charitable' );
		}

		/**
		 * Process the invoice.created webhook.
		 *
		 * @since  1.3.0
		 *
		 * @param  object $event The Stripe event object.
		 * @return string Response message
		 */
		public function process_invoice_created( $event ) {
			if ( ! $this->is_recurring_installed() ) {
				return __( 'Subscription Webhook: Unable to process without Charitable Recurring extension.', 'charitable' );
			}

			$invoice      = $event->data->object;
			$subscription = $this->get_subscription_for_webhook_object( $invoice );

			if ( ! $subscription || ! is_a( $subscription, 'Charitable_Recurring_Donation' ) ) {
				return __( 'Subscription Webhook: Missing subscription', 'charitable' );
			}

			/* Record the invoice in the subscription. */
			if ( ! $this->is_connect_webhook_for_connected_account() ) {
				$log = new Charitable_Stripe_Recurring_Donation_Log( $subscription );
				$log->log_new_invoice( $invoice->id );
			}

			return __( 'Subscription Webhook: Invoice created', 'charitable' );
		}

		/**
		 * Process the invoice.payment_failed webhook.
		 *
		 * @since  1.3.0
		 *
		 * @param  object $event The Stripe event object.
		 * @return string Response message
		 */
		public function process_invoice_payment_failed( $event ) {
			if ( ! $this->is_recurring_installed() ) {
				return __( 'Subscription Webhook: Unable to process without Charitable Recurring extension.', 'charitable' );
			}

			$invoice = $event->data->object;

			if ( ! in_array( $invoice->status, [ 'void', 'uncollectible' ] ) ) {
				// translators: %s is the invoice status.
				return sprintf( __( 'Subscription Webhook: Not processing invoice with a status of %s.', 'charitable' ), $invoice->status );
			}

			$subscription = $this->get_subscription_for_webhook_object( $invoice );

			if ( empty( $subscription ) || ! is_a( $subscription, 'Charitable_Recurring_Donation' ) ) {
				return __( 'Subscription Webhook: Missing subscription', 'charitable' );
			}

			$subscription_log = new Charitable_Stripe_Recurring_Donation_Log( $subscription );
			$subscription->set_to_failed(
				$subscription_log->get_failed_invoice_log_message( $invoice->id, $invoice->payment_intent )
			);

			return __( 'Subscription Webhook: Invoice payment failed', 'charitable' );
		}

		/**
		 * Process the invoice.payment_succeeded webhook.
		 *
		 * @since  1.3.0
		 *
		 * @param  object $event The Stripe event object.
		 * @return string Response message
		 */
		public function process_invoice_payment_succeeded( $event ) {
			if ( ! $this->is_recurring_installed() ) {
				return __( 'Subscription Webhook: Unable to process without Charitable Recurring extension.', 'charitable' );
			}

			$invoice      = $event->data->object;
			$subscription = $this->get_subscription_for_webhook_object( $invoice );

			if ( charitable_is_debug() ) {
				error_log( sprintf( '[STRIPE_WEBHOOK] invoice.payment_succeeded - Invoice: %s | Charge: %s | PaymentIntent: %s | Stripe Sub: %s', $invoice->id, $invoice->charge ?? 'null', $invoice->payment_intent ?? 'null', $invoice->subscription ?? 'null' ) ); // phpcs:ignore
			}

			if ( empty( $subscription ) || ! is_a( $subscription, 'Charitable_Recurring_Donation' ) ) {
				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] No matching Charitable subscription found for Stripe sub: %s', $invoice->subscription ?? 'null' ) ); // phpcs:ignore
				}
				return __( 'Subscription Webhook: Missing subscription', 'charitable' );
			}

			$subscription_status = $subscription->get_status();

			if ( charitable_is_debug() ) {
				error_log( sprintf( '[STRIPE_WEBHOOK] Matched Charitable subscription #%d | Status: %s | Gateway Sub ID: %s', $subscription->get_donation_id(), $subscription_status, $subscription->get_gateway_subscription_id() ) ); // phpcs:ignore
			}

			/* Do not process payments for cancelled subscriptions. */
			if ( 'charitable-cancelled' === $subscription_status ) {
				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] BLOCKED: Cancelled subscription #%d received invoice.payment_succeeded (Stripe: %s) - skipping to prevent reactivation', $subscription->get_donation_id(), $invoice->subscription ) ); // phpcs:ignore
				}
				return __( 'Subscription Webhook: Subscription is cancelled, skipping payment processing', 'charitable' );
			}

			/* The first donation is pending, which means this is the payment for that webhook. */
			$first_donation        = $subscription->get_first_donation_id();
			$first_donation_status = get_post_status( $first_donation );

			if ( 'charitable-pending' == $first_donation_status ) { // phpcs:ignore
				$donation_id = $first_donation;
				$donation    = charitable_get_donation( $donation_id );

				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] Processing as FIRST payment - Donation #%d (status: %s)', $donation_id, $first_donation_status ) ); // phpcs:ignore
				}
			} else {
				/* Check whether we've already added this renewal using the charge ID. */
				$existing_donation = charitable_get_donation_by_transaction_id( $invoice->charge );

				if ( $existing_donation ) {
					if ( charitable_is_debug() ) {
						error_log( sprintf( '[STRIPE_WEBHOOK] DUPLICATE BLOCKED: Charge %s already exists as donation #%d - idempotency check passed', $invoice->charge, $existing_donation ) ); // phpcs:ignore
					}
					return __( 'Subscription Webhook: Renewal has already been added', 'charitable' );
				}

				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] Creating RENEWAL donation for subscription #%d (Charge: %s not found in existing donations)', $subscription->get_donation_id(), $invoice->charge ) ); // phpcs:ignore
				}

				/* Transient lock to prevent duplicate renewals from near-simultaneous webhooks. */
				$lock_key = 'charitable_renewal_' . $invoice->charge;
				if ( get_transient( $lock_key ) ) {
					return __( 'Subscription Webhook: Renewal is already being processed', 'charitable' );
				}
				set_transient( $lock_key, true, 300 );

				$donation_id = $subscription->create_renewal_donation( array( 'status' => 'charitable-completed' ) );
				$donation    = charitable_get_donation( $donation_id );

				if ( charitable_is_debug() ) {
					if ( is_wp_error( $donation_id ) ) {
						error_log( sprintf( '[STRIPE_WEBHOOK] ERROR: Renewal creation failed - %s', $donation_id->get_error_message() ) ); // phpcs:ignore
					} else {
						error_log( sprintf( '[STRIPE_WEBHOOK] Renewal donation #%d created successfully', $donation_id ) ); // phpcs:ignore
					}
				}
			}

			/* Update the log. */
			$log = new Charitable_Stripe_Donation_Log( $donation );

			if ( $this->is_connect_webhook_for_connected_account() ) {
				$log->log_connected_account( $this->event->account );
				$log->log_connect_details_with_payment_intent_id( $invoice->payment_intent, $this->get_options() );
			} else {
				$log->log_payment_intent( $invoice->payment_intent );
				$log->log_charge( $invoice->charge );
			}

			/* Mark the first payment as complete. */
			if ( $first_donation === $donation_id ) {
				$donation->update_status( 'charitable-completed' );
			}

			/* Mark subscription as active or completed. */
			$subscription->renew();

			/* Store the donation_id in the charge's metadata to support refunds. */
			try {
				$charge           = \Stripe\Charge::retrieve( $invoice->charge, $this->get_options() );
				$charge->metadata = charitable_stripe_get_donation_metadata( $donation );
				$charge->save();
			} catch ( Exception $e ) {
				$donation->update_donation_log( __( 'Unable to save donation ID to Stripe charge metadata.', 'charitable' ) );
				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] Warning: Could not save metadata to Stripe charge %s - %s', $invoice->charge, $e->getMessage() ) ); // phpcs:ignore
				}
			}

			if ( charitable_is_debug() ) {
				error_log( sprintf( '[STRIPE_WEBHOOK] SUCCESS: invoice.payment_succeeded fully processed - Donation #%d | Subscription #%d | Charge: %s', $donation_id, $subscription->get_donation_id(), $invoice->charge ) ); // phpcs:ignore
			}

			return __( 'Subscription Webhook: Payment complete', 'charitable' );
		}

		/**
		 * Process the customer.subscription.updated webhook.
		 *
		 * @since  1.3.0
		 *
		 * @param  object $event The Stripe event object.
		 * @return string Response message
		 */
		public function process_customer_subscription_updated( $event ) {
			if ( ! $this->is_recurring_installed() ) {
				return __( 'Subscription Webhook: Unable to process without Charitable Recurring extension.', 'charitable' );
			}

			$object       = $event->data->object;
			$subscription = $this->get_subscription_for_webhook_object( $object );

			if ( empty( $subscription ) ) {
				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] customer.subscription.updated - No matching Charitable subscription for Stripe sub: %s', $object->id ?? 'null' ) ); // phpcs:ignore
				}
				return __( 'Subscription Webhook: Missing subscription', 'charitable' );
			}

			$stripe_status  = $this->get_subscription_status( $object->status );
			$current_status = $subscription->get_status();

			if ( charitable_is_debug() ) {
				error_log( sprintf( '[STRIPE_WEBHOOK] customer.subscription.updated - Subscription #%d | Stripe status: %s → Charitable status: %s | Current Charitable status: %s', $subscription->get_donation_id(), $object->status, $stripe_status, $current_status ) ); // phpcs:ignore
			}

			/* Do not allow Stripe to reactivate a subscription that was cancelled in Charitable. */
			if ( 'charitable-cancelled' === $current_status && 'charitable-cancelled' !== $stripe_status ) {
				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] BLOCKED: Stripe tried to change cancelled subscription #%d to %s (Stripe status: %s) - preserving cancelled status', $subscription->get_donation_id(), $stripe_status, $object->status ) ); // phpcs:ignore
				}
				return __( 'Subscription Webhook: Subscription is cancelled in Charitable, ignoring Stripe status update', 'charitable' );
			}

			if ( $stripe_status != $current_status && 'charitable-completed' != $current_status ) { // phpcs:ignore
				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] Updating subscription #%d status: %s → %s', $subscription->get_donation_id(), $current_status, $stripe_status ) ); // phpcs:ignore
				}
				$subscription->update_status( $stripe_status );
			}

			return __( 'Subscription Webhook: Recurring donation updated', 'charitable' );
		}

		/**
		 * Process the customer.subscription.deleted webhook.
		 *
		 * @since   1.3.0
		 *
		 * @param  object $event The Stripe event object.
		 * @return string Response message
		 */
		public function process_customer_subscription_deleted( $event ) {
			if ( ! $this->is_recurring_installed() ) {
				return __( 'Subscription Webhook: Unable to process without Charitable Recurring extension.', 'charitable' );
			}

			$object       = $event->data->object;
			$subscription = $this->get_subscription_for_webhook_object( $object );

			if ( empty( $subscription ) ) {
				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] customer.subscription.deleted - No matching Charitable subscription for Stripe sub: %s', $object->id ?? 'null' ) ); // phpcs:ignore
				}
				return __( 'Subscription Webhook: Missing subscription', 'charitable' );
			}

			$current_status = $subscription->get_status();

			if ( charitable_is_debug() ) {
				error_log( sprintf( '[STRIPE_WEBHOOK] customer.subscription.deleted - Subscription #%d | Current status: %s', $subscription->get_donation_id(), $current_status ) ); // phpcs:ignore
			}

			if ( 'charitable-completed' != $current_status ) { // phpcs:ignore
				$subscription->update_status( 'charitable-cancelled' );
				if ( charitable_is_debug() ) {
					error_log( sprintf( '[STRIPE_WEBHOOK] Subscription #%d cancelled (was: %s)', $subscription->get_donation_id(), $current_status ) ); // phpcs:ignore
				}
			}

			return __( 'Subscription Webhook: Recurring donation cancelled', 'charitable' );
		}

		/**
		 * Return a recurring donation object for a particular invoice, or false if
		 * none is found.
		 *
		 * @since  1.4.0
		 *
		 * @param  object $object The invoice or subscription object received from Stripe.
		 * @return Charitable_Recurring_Donation|false
		 */
		private function get_subscription_for_webhook_object( $object ) {
			$subscription_id = 'subscription' == $object->object ? $object->id : $object->subscription;

			return charitable_recurring_get_subscription_by_gateway_id( $subscription_id, 'stripe' );
		}

		/**
		 * Given a Stripe subscription status, return the corresponding Charitable status.
		 *
		 * @since  1.4.0
		 *
		 * @param  string $status Stripe subscription status.
		 * @return string
		 */
		public function get_subscription_status( $status ) {
			switch( $status ) {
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
			$failure_count  = (int) get_post_meta( $donation->ID, '_stripe_payment_intent_failure_count', true );
			$failure_count += 1;

			/* Update the failure count. */
			update_post_meta( $donation->ID, '_stripe_payment_intent_failure_count', $failure_count );

			/**
			 * Filter the threshold number of failures after which a payment intent
			 * should be cancelled.
			 *
			 * @since 1.4.9
			 *
			 * @param int $threshold The threshold number.
			 */
			$threshold = apply_filters( 'charitable_stripe_payment_failure_cancellation_threshold', 3 );

			/* The threshold has been reached, so cancel the payment intent. */
			if ( $threshold <= $failure_count ) {
				$intent = new Charitable_Stripe_Payment_Intent( $payment_intent );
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
		 * Check whether Recurring Donations is active.
		 *
		 * @since  1.4.0
		 *
		 * @return boolean
		 */
		private function is_recurring_installed() {
			return class_exists( 'Charitable_Recurring' );
		}

		/**
		 * For an IPN request, get the validated incoming event object.
		 *
		 * Verifies the Stripe webhook signature to prevent forged events.
		 *
		 * @since  1.3.0
		 * @since  1.4.0 Returns an array instead of an object.
		 * @since  1.8.9.8 Verifies Stripe-Signature header using webhook signing secret.
		 *
		 * @return false|\Stripe\Event If valid, returns a verified Stripe Event object. Otherwise false.
		 */
		private static function get_validated_incoming_event() {
			$body = @file_get_contents( 'php://input' );

			if ( empty( $body ) ) {
				return false;
			}

			$sig_header      = isset( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ) : '';
			$signing_secrets = self::get_webhook_signing_secrets();

			// If we have both a signature header and at least one signing secret, verify cryptographically.
			// A site can hold more than one secret for the current mode (its own account's endpoint and a
			// Connect endpoint each have their own), so try each one before rejecting the event.
			if ( ! empty( $sig_header ) && ! empty( $signing_secrets ) ) {
				$last_error = '';
				foreach ( $signing_secrets as $secret_key => $signing_secret ) {
					try {
						$event = \Stripe\Webhook::constructEvent( $body, $sig_header, $signing_secret );
						if ( charitable_is_debug() ) {
							error_log( 'Charitable Stripe webhook verified with signing secret: ' . $secret_key ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
						}
						return $event;
					} catch ( \Exception $e ) {
						// Covers \Stripe\Error\SignatureVerification, \Stripe\Exception\SignatureVerificationException and
						// \UnexpectedValueException. Try the next stored secret.
						$last_error = $secret_key . ': ' . $e->getMessage();
					}
				}

				if ( charitable_is_debug() ) {
					error_log( 'Charitable Stripe webhook signature verification failed for every stored secret. Last: ' . $last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
				self::record_verification_failure();
				return false;
			}

			// Fallback: if no signing secret is stored yet (e.g., legacy installs before upgrade),
			// verify the event by re-fetching it from the Stripe API using the event ID.
			$event_data = json_decode( $body, true );

			if ( ! is_array( $event_data ) || ! array_key_exists( 'id', $event_data ) ) {
				self::record_verification_failure();
				return false;
			}

			// Do not accept events with obviously forged IDs.
			if ( 0 !== strpos( $event_data['id'], 'evt_' ) ) {
				self::record_verification_failure();
				return false;
			}

			try {
				$gateway = new Charitable_Gateway_Stripe_AM();
				$gateway->setup_api();

				// Re-retrieve the event from Stripe API to confirm authenticity.
				$event = \Stripe\Event::retrieve( $event_data['id'] );
				return $event;
			} catch ( \Exception $e ) {
				if ( charitable_is_debug() ) {
					error_log( 'Charitable Stripe webhook event verification via API failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
				self::record_verification_failure();
				return false;
			}
		}

		/**
		 * Retrieve the webhook signing secret for the current mode.
		 *
		 * Checks all possible signing secret option keys (live/test, connect/direct)
		 * and returns the first non-empty one found.
		 *
		 * @since  1.8.9.8
		 *
		 * @since  1.8.15.1 Returns every stored secret for the current mode, most likely match first.
		 *
		 * @return string[] Signing secrets keyed by option name; empty when none are stored.
		 */
		private static function get_webhook_signing_secrets() {
			// Allow override via constant (useful for Stripe CLI testing).
			if ( defined( 'CHARITABLE_WEBHOOK_SIGNING_SECRET' ) && CHARITABLE_WEBHOOK_SIGNING_SECRET ) {
				return array( 'CHARITABLE_WEBHOOK_SIGNING_SECRET' => CHARITABLE_WEBHOOK_SIGNING_SECRET );
			}

			$mode = charitable_get_option( 'test_mode', false ) ? 'test' : 'live';

			// Most likely match first: the Connect endpoint's secret when the site uses Stripe Connect,
			// otherwise the site's own account endpoint. The other is still tried as a fallback.
			if ( function_exists( 'charitable_using_stripe_connect' ) && charitable_using_stripe_connect() ) {
				$keys = array( $mode . '_connect_webhook_signing_secret', $mode . '_webhook_signing_secret' );
			} else {
				$keys = array( $mode . '_webhook_signing_secret', $mode . '_connect_webhook_signing_secret' );
			}

			$secrets = array();
			foreach ( $keys as $key ) {
				$secret = charitable_get_option( array( 'gateways_stripe', $key ) );
				if ( ! empty( $secret ) && is_string( $secret ) ) {
					$secrets[ $key ] = $secret;
				}
			}

			return $secrets;
		}

		/**
		 * Record a webhook verification failure for admin alerting.
		 *
		 * Increments a transient counter that expires after 24 hours.
		 * When the count exceeds the threshold, an admin notice is displayed.
		 *
		 * @since  1.8.9.8
		 *
		 * @return void
		 */
		private static function record_verification_failure() {
			$transient_key = 'charitable_stripe_webhook_verification_failures';
			$count         = (int) get_transient( $transient_key );
			set_transient( $transient_key, $count + 1, DAY_IN_SECONDS );
		}
	}

endif;
