<?php
/**
 * Email Preview
 *
 * @author  WP Charitable LLC
 * @package Charitable/Templates/Emails
 * @version 1.0.0
 * @version 1.8.8.6
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Re-assert the gate at the point of render. The endpoint already refuses a caller who
 * cannot preview, but this template is resolved through the generic template loader and
 * is the thing that actually produces the output, so it does not rely on its caller.
 *
 * @since 1.8.15.3
 */
if ( ! class_exists( 'Charitable_Email_Preview_Endpoint' )
	|| ! Charitable_Email_Preview_Endpoint::current_user_can_preview() ) {
	return;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified above.
if ( ! isset( $_GET['email_id'] ) || ! is_string( $_GET['email_id'] ) ) {
	return;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line.
$charitable_email_id = sanitize_key( wp_unslash( $_GET['email_id'] ) );
$charitable_email    = charitable_get_helper( 'emails' )->get_email( $charitable_email_id );

/*
 * get_email() returns false for an id that is not registered. Passing that straight to
 * `new` raised an uncaught Error and answered with a 500, which an unauthenticated caller
 * could trigger at will and which filled the error log.
 *
 * @since 1.8.15.3
 */
if ( ! $charitable_email || ! is_string( $charitable_email ) || ! class_exists( $charitable_email ) ) {
	status_header( 404 );
	echo esc_html__( 'This email could not be previewed because it is not registered on this site.', 'charitable' );
	return;
}

/*
 * class_exists() only proves the mapped value names some class. `charitable_emails` is a
 * public filter, so an addon can map an id to a class that is not an email at all - its
 * constructor would still run here and then fatal on ->preview() with "Call to undefined
 * method", which is the same 500 the guard above exists to stop, arriving from the one
 * direction that guard does not cover.
 *
 * @since 1.8.15.3
 */
if ( ! is_subclass_of( $charitable_email, 'Charitable_Email' ) ) {
	status_header( 500 );
	echo esc_html__( 'This email could not be previewed because it is not a Charitable email.', 'charitable' );
	return;
}

$charitable_email_object = new $charitable_email();

echo $charitable_email_object->preview(); // phpcs:ignore
