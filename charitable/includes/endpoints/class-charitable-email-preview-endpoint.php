<?php
/**
 * Email preview endpoint.
 *
 * @package   Charitable/Classes/Charitable_Email_Preview_Endpoint
 * @author    David Bisset
 * @copyright Copyright (c) 2023, WP Charitable LLC
 * @license   http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     1.5.0
 * @version   1.6.55
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Charitable_Email_Preview_Endpoint' ) ) :

	/**
	 * Charitable_Email_Preview_Endpoint
	 *
	 * @since  1.5.0
	 */
	class Charitable_Email_Preview_Endpoint extends Charitable_Endpoint {

		/** Endpoint ID. */
		const ID = 'email_preview';

		/**
		 * This endpoint must never be page-cached.
		 *
		 * Charitable_Endpoint defaults this to true, and
		 * Charitable_Endpoints::disable_endpoint_cache() returns early on a cacheable
		 * endpoint, so DONOTCACHEPAGE is never defined and nocache_headers() never
		 * runs. Since 1.8.15.3 this endpoint renders privileged content - the site's
		 * email templates with their shortcodes expanded - to an administrator, so a
		 * full-page cache or CDN keying on the query string could store that response
		 * and serve it to an anonymous visitor, which is exactly what the capability
		 * check added in 1.8.15.3 exists to prevent. Every other endpoint that renders
		 * privileged or per-user content already sets this.
		 *
		 * The refusal path is already safe: _default_wp_die_handler() calls
		 * nocache_headers() itself. Only the success response needed covering.
		 *
		 * @since 1.8.15.3
		 *
		 * @var   boolean
		 */
		protected $cacheable = false;

		/**
		 * Nonce action guarding the preview endpoint.
		 *
		 * Matches the action the Email Diagnostics tool has always generated, so preview
		 * links built there keep working.
		 *
		 * @since 1.8.15.3
		 */
		const NONCE_ACTION = 'email_preview';

		/** Query argument carrying the nonce. */
		const NONCE_NAME = '_nonce';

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
		 * Return the capability required to preview an email.
		 *
		 * @since  1.8.15.3
		 *
		 * @return string
		 */
		public static function get_required_capability() {
			/**
			 * Filter the capability required to preview an email.
			 *
			 * @since 1.8.15.3
			 *
			 * @param string $capability The capability.
			 */
			return apply_filters( 'charitable_email_preview_capability', 'manage_charitable_settings' );
		}

		/**
		 * Return a nonce for the preview endpoint.
		 *
		 * @since  1.8.15.3
		 *
		 * @return string
		 */
		public static function get_preview_nonce() {
			return wp_create_nonce( self::NONCE_ACTION );
		}

		/**
		 * Whether the current request is allowed to render an email preview.
		 *
		 * The preview renders the site's email templates, and runs do_shortcode() over the
		 * stored body while doing it. Before 1.8.15.3 the endpoint was reachable by anyone:
		 * it checked neither a capability nor a nonce, even though the Email Diagnostics
		 * screen had always appended an 'email_preview' nonce that nothing verified.
		 *
		 * @since  1.8.15.3
		 *
		 * @return boolean
		 */
		public static function current_user_can_preview() {
			if ( ! is_user_logged_in() || ! current_user_can( self::get_required_capability() ) ) {
				return false;
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a nonce is compared verbatim.
			$nonce = isset( $_GET[ self::NONCE_NAME ] ) ? wp_unslash( $_GET[ self::NONCE_NAME ] ) : '';

			// `?_nonce[]=x` makes this an array, which wp_verify_nonce() would cast and
			// emit "Array to string conversion" over on PHP 8 before refusing it anyway.
			if ( ! is_string( $nonce ) ) {
				return false;
			}

			return (bool) wp_verify_nonce( $nonce, self::NONCE_ACTION );
		}

		/**
		 * Return the endpoint URL.
		 *
		 * @since  1.5.0
		 *
		 * @param  array $args Mixed arguments.
		 * @return string
		 */
		public function get_page_url( $args = array() ) {
			if ( ! array_key_exists( 'email_id', $args ) ) {
				charitable_get_deprecated()->doing_it_wrong(
					__METHOD__,
					__( 'Missing email_id in args for email preview endpoint URL.', 'charitable' ),
					'1.5.0'
				);

				return '';
			}

			return esc_url_raw(
				add_query_arg(
					array(
						'charitable_action' => 'preview_email',
						'email_id'          => $args['email_id'],
						self::NONCE_NAME    => self::get_preview_nonce(),
					),
					home_url()
				)
			);
		}

		/**
		 * Return whether we are currently viewing the endpoint.
		 *
		 * @since  1.5.0
		 *
		 * @param  array $args Mixed arguments.
		 * @return boolean
		 */
		public function is_page( $args = array() ) {
			return array_key_exists( 'charitable_action', $_GET ) && 'preview_email' === $_GET['charitable_action']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		/**
		 * Whether the endpoint uses a custom template.
		 *
		 * @since  1.8.1.6
		 *
		 * @return boolean
		 */
		public function uses_custom_template() {
			return true;
		}

		/**
		 * Return the template to display for this endpoint.
		 *
		 * @since  1.5.0
		 * @since  1.6.55 Now returns an array.
		 *
		 * @param  string $template The default template.
		 * @return array
		 */
		public function get_template( $template ) {

			/*
			 * Gate the preview before anything is rendered and before the
			 * charitable_email_preview action fires, so no email content or shortcode output
			 * is produced for a caller who is not allowed to see it.
			 *
			 * @since 1.8.15.3
			 */
			if ( ! self::current_user_can_preview() ) {
				wp_die(
					esc_html__( 'You do not have permission to preview emails.', 'charitable' ),
					esc_html__( 'Forbidden', 'charitable' ),
					array( 'response' => 403 )
				);
			}

			do_action( 'charitable_email_preview' );

			return array( 'emails/preview.php' );
		}
	}

endif;
