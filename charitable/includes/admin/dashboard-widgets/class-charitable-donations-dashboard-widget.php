<?php
/**
 * Sets up the Donations dashboard widget.
 *
 * @package     Charitable/Classes/Charitable_Donations_Dashboard_Widget
 * @version     1.2.0
 * @author      David Bisset
 * @copyright   Copyright (c) 2023, WP Charitable LLC
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Charitable_Donations_Dashboard_Widget' ) ) :

	/**
	 * Charitable_Donations_Dashboard_Widget
	 *
	 * @since   1.2.0
	 */
	class Charitable_Donations_Dashboard_Widget {

		/**
		 * The widget ID.
		 */
		const ID = 'charitable_dashboard_donations';

		/**
		 * Create class object.
		 *
		 * @since   1.2.0
		 */
		public static function register() {
			if ( ! current_user_can( 'view_charitable_sensitive_data' ) ) {
				return;
			}

			wp_add_dashboard_widget( self::ID, __( 'Charitable Donation Statistics', 'charitable' ), array( 'Charitable_Donations_Dashboard_Widget', 'display' ) );
		}

		/**
		 * Print the widget contents.
		 *
		 * @since   1.2.0
		 *
		 * @return  void
		 */
		public static function display() {
			?>
			<p class="hide-if-no-js">
				<img src="<?php echo esc_url( charitable()->get_path( 'assets', false ) ); ?>/images/charitable-loading.gif" width="60" height="60" alt="<?php esc_attr_e( 'Loading&hellip;', 'charitable' ); ?>" />
			</p>
			<?php
		}

		/**
		 * Return the content to display inside the widget.
		 *
		 * @since   1.2.0
		 * @version 1.8.15.2 Require the same capability the widget registration requires.
		 *
		 * @return  void
		 */
		public static function get_content() {
			/*
			 * register() above refuses to add the widget at all without this capability, which
			 * is held only by administrator and campaign_manager. This handler renders the same
			 * view and is registered on wp_ajax_, not wp_ajax_nopriv_, so before this check any
			 * logged-in user - a Subscriber with no Charitable capability whatsoever - could
			 * POST action=charitable_load_dashboard_donations_widget and be served the site's
			 * donation totals for today, this month, last month and this year, plus the date,
			 * number, status and amount of the five most recent donations. Measured: the
			 * response was byte-identical to the administrator's.
			 *
			 * The gate is the capability, not a nonce. The only caller
			 * (assets/js/admin/charitable-admin-pages.js) sends nothing but `action`, so a
			 * referer check would break the widget for the people entitled to it, and this
			 * handler only reads - there is no state change for a CSRF to trigger.
			 */
			if ( ! current_user_can( 'view_charitable_sensitive_data' ) ) {
				wp_die( -1, 403 );
			}

			charitable_admin_view( 'dashboard-widgets/donations-widget' );
			die();
		}
	}

endif;
