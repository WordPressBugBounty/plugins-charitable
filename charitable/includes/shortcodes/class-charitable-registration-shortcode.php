<?php
/**
 * Registration shortcode class.
 *
 * @package   Charitable/Shortcodes/Registration
 * @author    David Bisset
 * @copyright Copyright (c) 2023, WP Charitable LLC
 * @license   http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     1.0.0
 * @version   1.5.7
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Charitable_Registration_Shortcode' ) ) :

	/**
	 * Charitable_Registration_Shortcode class.
	 *
	 * @since 1.0.0
	 */
	class Charitable_Registration_Shortcode {

		/**
		 * The callback method for the campaigns shortcode.
		 *
		 * This receives the user-defined attributes and passes the logic off to the class.
		 *
		 * @since  1.0.0
		 *
		 * @param  array $atts User-defined shortcode attributes.
		 * @return string
		 */
		public static function display( $atts = array() ) {
			$defaults = array(
				'logged_in_message' => __( 'You are already logged in!', 'charitable' ),
				'redirect'          => false,
				'login_link_text'   => __( 'Signed up already? Login instead.', 'charitable' ),
			);

			$args = shortcode_atts( $defaults, $atts, 'charitable_registration' );

			ob_start();

			if ( is_user_logged_in() ) {
				charitable_template( 'shortcodes/logged-in.php', $args );
				return ob_get_clean();
			}

			/* Do not render a form that save_registration() will refuse. */
			if ( ! charitable_is_registration_open() ) {
				ob_get_clean();

				/**
				 * Filter the message shown in place of the registration form when
				 * registration is closed on the site.
				 *
				 * @since 1.8.15.3
				 *
				 * @param string $message The message.
				 */
				return apply_filters(
					'charitable_registration_closed_message',
					'<p class="charitable-registration-closed">' . esc_html__( 'Registration is not currently open on this site.', 'charitable' ) . '</p>'
				);
			}

			$args['form'] = new Charitable_Registration_Form( $args );

			charitable_template( 'shortcodes/registration.php', $args );

			return apply_filters( 'charitable_registration_shortcode', ob_get_clean() );
		}
	}

endif;
