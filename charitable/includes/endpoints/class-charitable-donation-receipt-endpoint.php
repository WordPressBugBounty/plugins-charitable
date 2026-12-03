<?php
/**
 * Donation receipt endpoint.
 *
 * @package   Charitable/Classes/Charitable_Donation_Receipt_Endpoint
 * @author    David Bisset
 * @copyright Copyright (c) 2023, WP Charitable LLC
 * @license   http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     1.5.0
 * @version   1.8.9.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Charitable_Donation_Receipt_Endpoint' ) ) :

	/**
	 * Charitable_Donation_Receipt_Endpoint
	 *
	 * @since 1.5.0
	 */
	class Charitable_Donation_Receipt_Endpoint extends Charitable_Endpoint {

		/** Endpoint ID. */
		const ID = 'donation_receipt';

		/**
		 * Return the endpoint ID.
		 *
		 * @since  1.5.0
		 *
		 * @return string
		 */
		public static function get_endpoint_id() {
			return self::ID;
		}

		/**
		 * Add rewrite rules for the endpoint.
		 *
		 * @since 1.5.0
		 */
		public function setup_rewrite_rules() {
			add_rewrite_endpoint( 'donation_receipt', EP_ROOT );
			add_rewrite_rule( 'donation-receipt/([0-9]+)/?$', 'index.php?donation_id=$matches[1]&donation_receipt=1', 'top' );
		}

		/**
		 * Return the configured static receipt page ID, but only when it still
		 * resolves to a published page.
		 *
		 * Every branch of this class has to agree on whether the configured static
		 * page is usable. If get_page_url() falls through to the built-in endpoint
		 * while is_page() still answers is_page( $deleted_id ), no endpoint matches
		 * the URL we just sent the donor to and they get the blog index instead of
		 * a receipt. Resolve it in one place so they cannot disagree.
		 *
		 * @since 1.8.15.3
		 *
		 * @return int|false The page ID, or false to use the built-in endpoint.
		 */
		private function get_static_receipt_page_id() {
			$receipt_page = charitable_get_option( 'donation_receipt_page', 'auto' );

			if ( 'auto' === $receipt_page ) {
				return false;
			}

			$receipt_page = absint( $receipt_page );

			/*
			 * get_permalink() returns false for a deleted page, and still returns a
			 * URL for a draft, private or trashed one, which logged-out donors
			 * cannot view. Only a published page counts.
			 */
			if ( ! $receipt_page || 'publish' !== get_post_status( $receipt_page ) ) {
				return false;
			}

			return $receipt_page;
		}

		/**
		 * Return the endpoint URL.
		 *
		 * @since   1.5.0
		 * @version 1.8.15.3 Fall through to the built-in receipt endpoint when a configured
		 *                   static page no longer resolves or is not published, instead of
		 *                   returning a request-URI fallback.
		 *
		 * @global WP_Rewrite $wp_rewrite
		 * @param  array $args Mixed page arguments.
		 * @return string
		 */
		public function get_page_url( $args = array() ) {
			global $wp_rewrite;

			$receipt_page = $this->get_static_receipt_page_id();

			$donation_id = isset( $args['donation_id'] ) ? $args['donation_id'] : get_the_ID();

			if ( $receipt_page ) {
				/*
				 * A configured static page that no longer resolves would make
				 * add_query_arg() fall back to $_SERVER['REQUEST_URI'] (admin-ajax.php
				 * during the AJAX submit), producing a broken redirect. Otherwise fall
				 * through to the built-in 'auto' receipt endpoint below.
				 */
				$page_url = get_permalink( $receipt_page );

				if ( ! empty( $page_url ) ) {
					return esc_url_raw( add_query_arg( array( 'donation_id' => $donation_id ), $page_url ) );
				}
			}

			if ( $wp_rewrite->using_permalinks() ) {
				$url = $this->sanitize_endpoint_url(
					home_url(),
					'donation-receipt/' . $donation_id
				);
			} else {
				$url = esc_url_raw(
					add_query_arg(
						array(
							'donation_receipt' => 1,
							'donation_id'      => $donation_id,
						),
						home_url()
					)
				);
			}

			return $url;
		}

		/**
		 * Return whether we are currently viewing the endpoint.
		 *
		 * @since   1.5.0
		 * @version 1.8.15.3 Treat an unresolvable static receipt page as 'auto', matching
		 *                   get_page_url(), so the URL donors are sent to still matches.
		 *
		 * @global WP_Query $wp_query
		 * @param  array $args Mixed arguments.
		 * @return boolean
		 */
		public function is_page( $args = array() ) {
			global $wp_query;

			$receipt_page = $this->get_static_receipt_page_id();

			if ( $receipt_page ) {
				return is_page( $receipt_page );
			}

			return is_main_query()
				&& isset( $wp_query->query_vars['donation_receipt'] )
				&& isset( $wp_query->query_vars['donation_id'] );
		}

		/**
		 * Whether the endpoint uses a custom template.
		 * If this returns true, the donation receipt page will use default template if option is set to auto.
		 *
		 * @since  1.6.55
		 * @since  1.8.1 Removed check for block theme.
		 * @version 1.8.9.1
		 * @version 1.8.15.3 Treat an unresolvable static receipt page as 'auto'.
		 *
		 * @return boolean
		 */
		public function uses_custom_template() {
			if ( array_key_exists( 'print', $_GET ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return true;
			}

			return ! $this->get_static_receipt_page_id();
		}

		/**
		 * Prepare the template for the endpoint.
		 *
		 * @since  1.6.55
		 *
		 * @return void
		 */
		public function setup_template() {
			/**
			 * Filter the title of the donation receipt page.
			 *
			 * @since 1.4.0
			 *
			 * @param string $title The page title.
			 */
			$donation_receipt_page_title = apply_filters( 'charitable_donation_receipt_page_title', __( 'Your Receipt', 'charitable' ) );

			new Charitable_Ghost_Page(
				'donation-receipt-page',
				array(
					'title'   => $donation_receipt_page_title,
					'content' => '<!-- ' . __( 'Silence is golden', 'charitable' ) . ' -->',
				)
			);
		}

		/**
		 * Return the default template for this endpoint.
		 *
		 * @since  1.5.0
		 *
		 * @param  string $template The default template.
		 * @return array
		 */
		public function get_template( $template ) {
			return array( 'donation-receipt-page.php', 'page.php', 'singular.php', 'index.php' );
		}

		/**
		 * Get the content to display for the endpoint.
		 *
		 * @since   1.5.0
		 * @version 1.8.15.3 Treat an unresolvable static receipt page as 'auto'.
		 *
		 * @param  string $content The default content to display.
		 * @return string
		 */
		public function get_content( $content ) {
			if ( ! in_the_loop() ) {
				return $content;
			}

			/* If we are NOT using the automatic option, this is a static page with the shortcode, so don't filter again. */
			if ( $this->get_static_receipt_page_id() ) {
				return $content;
			}

			return charitable_template_donation_receipt_output( $content );
		}

		/**
		 * Return the body class to add for the endpoint.
		 *
		 * @since  1.5.0
		 *
		 * @return string
		 */
		public function get_body_class() {
			return 'campaign-donation-receipt';
		}
	}

endif;
