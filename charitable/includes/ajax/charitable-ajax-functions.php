<?php
/**
 * Charitable AJAX Functions.
 *
 * Functions used with ajax hooks.
 *
 * @package   Charitable/Functions/AJAX
 * @author    David Bisset
 * @copyright Copyright (c) 2023, WP Charitable LLC
 * @license   http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since     1.2.3
 * @version   1.8.12.4
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'charitable_ajax_get_donation_form' ) ) :

	/**
	 * Returns the donation form content for a particular campaign, through AJAX.
	 *
	 * @since   1.2.3
	 *
	 * @return  void
	 */
	function charitable_ajax_get_donation_form() { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['campaign_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			wp_send_json_error();
		}

		/*
		 * Normalise to a non-negative integer, so what reaches get_post_type() below is a
		 * usable post ID or 0 - an array, a float or a trailing-garbage string resolves
		 * here rather than inside Charitable_Campaign. This is normalisation only, not the
		 * access control: a coerced value still has to clear both checks below, which run
		 * on the normalised ID.
		 */
		$campaign_id = absint( $_POST['campaign_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		/*
		 * Restrict this endpoint to campaigns the caller is allowed to see.
		 *
		 * This handler is registered on wp_ajax_nopriv_, so it answers logged-out visitors,
		 * and the form it renders carries campaign data: the campaign title (as the hidden
		 * "description" field) and every suggested donation amount with its label. Without
		 * the check below, any ID could be posted and that data came back for a draft,
		 * pending, private or password-protected campaign - content the front end does not
		 * serve. With no post-type check it was not even limited to campaigns: the title of
		 * any post of any type in any status was readable by ID.
		 *
		 * A nonce is deliberately NOT the gate here. wp_create_nonce() resolves against user
		 * 0 with an empty session token for a logged-out visitor, so the token printed into
		 * any public campaign page is identical for every anonymous visitor and valid for
		 * ~24h - one GET of a public page yields a token that replays against every ID. It
		 * would also go stale behind full-page caching and break the donate modal on exactly
		 * the sites most likely to run it. The status and password checks are what actually
		 * close the disclosure; see charitable_ajax_can_view_campaign_donation_form().
		 */
		if ( ! $campaign_id || 'campaign' !== get_post_type( $campaign_id ) ) {
			wp_send_json_error();
		}

		if ( ! charitable_ajax_can_view_campaign_donation_form( $campaign_id ) ) {
			wp_send_json_error();
		}

		/* Load the template files. */
		require_once( charitable()->get_path( 'includes' ) . 'public/charitable-template-functions.php' );
		require_once( charitable()->get_path( 'includes' ) . 'public/charitable-template-hooks.php' );

		$campaign = new Charitable_Campaign( $campaign_id );

		ob_start();

		$campaign->get_donation_form()->render();

		/**
		 * Strip any shortcodes that haven't been rendered yet.
		 *
		 * @see https://github.com/Charitable/Charitable/issues/708
		 */
		$output = preg_replace( '~(?:\[/?)[^/\]]+/?\]~s', '', ob_get_clean() );

		wp_send_json_success( $output );

		die();
	}

endif;

if ( ! function_exists( 'charitable_ajax_can_view_campaign_donation_form' ) ) :

	/**
	 * Whether the current request may be served the donation form for a campaign.
	 *
	 * Mirrors what the front end would show an unauthenticated visitor for the same
	 * campaign, so the AJAX endpoint cannot be used to read past the front end.
	 *
	 * @since 1.8.15.2
	 *
	 * @param  int $campaign_id The campaign post ID. Expected to be a validated campaign.
	 * @return boolean
	 */
	function charitable_ajax_can_view_campaign_donation_form( $campaign_id ) {
		$campaign_post = get_post( $campaign_id );

		if ( ! $campaign_post ) {
			return false;
		}

		/*
		 * Anyone who can edit the campaign can always load its form. This is what keeps
		 * the donate modal working while an author previews an unpublished campaign.
		 */
		if ( current_user_can( 'edit_post', $campaign_id ) ) {
			return true;
		}

		/*
		 * Gate on the status object's own public flag rather than a 'publish' string
		 * comparison, so a custom public status registered by a site or an addon keeps
		 * working, and draft/pending/private/trash/future/auto-draft are all refused by
		 * the same test.
		 *
		 * NOT current_user_can( 'read_post', $campaign_id ): read_post maps to the post
		 * type's read capability, and a logged-out visitor holds no capabilities at all,
		 * so that test returns false for a PUBLISHED campaign too and would break every
		 * public donation form. Verified against this install before choosing this check.
		 */
		$status = get_post_status_object( get_post_status( $campaign_post ) );

		if ( ! $status || empty( $status->public ) ) {
			return false;
		}

		/*
		 * There is deliberately NO post_password_required() check here. Do not add one.
		 *
		 * An earlier revision of this gate had one, on the assumption that a
		 * password-protected campaign's amounts were not otherwise reachable. They are.
		 * Charitable does not check the post password anywhere on the campaign or donate
		 * pages - this file was the only place in the plugin that called
		 * post_password_required() - so /campaigns/<slug>/donate/ renders the whole
		 * donation form, suggested amounts included, with no password prompt at all.
		 * Measured on a real builder campaign: the amount labels appear twice in the page
		 * source for an anonymous visitor with no password, because
		 * charitable_template_from_session_content() writes the default content into both
		 * a display:none wrapper and a <noscript> block.
		 *
		 * So the check closed nothing, and it broke the page: the refusal makes this
		 * handler return false, charitable-session.js skips any entry whose data has no
		 * length, and the wrapper it would have revealed stays display:none forever. The
		 * donor is left looking at a donation form with no amount selector and no custom
		 * amount input, on a page that worked before.
		 *
		 * Whether a password-protected campaign should accept donations at all is a
		 * product decision about the page render, not something to patch here. Logged in
		 * the vault open-items register. The status check above is what actually closes
		 * the disclosure, because draft, pending and private campaigns genuinely do 404
		 * for an anonymous visitor.
		 */

		return true;
	}

endif;

if ( ! function_exists( 'charitable_ajax_get_validated_session_campaign_id' ) ) :

	/**
	 * Resolve a campaign ID out of a charitable_get_session_content template's args.
	 *
	 * Returns the campaign ID only when it names a real campaign the caller is allowed to
	 * see, so a session-content handler can gate itself in one line. Returns 0 otherwise,
	 * which every caller treats as "return the unchanged content".
	 *
	 * @since 1.8.15.2
	 *
	 * @param  array $args The template args from the request.
	 * @return int Campaign ID, or 0 when absent, not a campaign, or not viewable.
	 */
	function charitable_ajax_get_validated_session_campaign_id( $args ) {
		if ( ! is_array( $args ) || ! array_key_exists( 'campaign_id', $args ) ) {
			return 0;
		}

		// The args arrive straight off $_POST, so the ID can be an array or a string.
		if ( is_array( $args['campaign_id'] ) ) {
			return 0;
		}

		$campaign_id = absint( $args['campaign_id'] );

		if ( ! $campaign_id || 'campaign' !== get_post_type( $campaign_id ) ) {
			return 0;
		}

		if ( ! charitable_ajax_can_view_campaign_donation_form( $campaign_id ) ) {
			return 0;
		}

		return $campaign_id;
	}

endif;

if ( ! function_exists( 'charitable_plupload_image_upload' ) ) :

	/**
	 * Upload an image via plupload.
	 *
	 * @return void
	 */
	function charitable_plupload_image_upload() {
		// absint(), not FILTER_SANITIZE_NUMBER_INT: that filter strips non-digits rather than
		// rejecting them, so "1e5" resolves to post 15 and "a1b2" to post 12.
		$post_id  = absint( filter_input( INPUT_POST, 'post_id' ) );
		$field_id = (string) filter_input( INPUT_POST, 'field_id' );

		check_ajax_referer( 'charitable-upload-images-' . $field_id );

		/*
		 * Default-refuse anonymous callers.
		 *
		 * This handler is registered on wp_ajax_nopriv_, so it is reachable by logged-out
		 * visitors. The nonce is not an access control for them: wp_create_nonce() resolves
		 * against user 0 with an empty session token, so the token printed into any public
		 * picture field is identical for every anonymous visitor and valid for ~24h. One GET
		 * of a public form yields a token anyone can reuse to write files into the media
		 * library. charitable_picture_uploads_enabled() holds the opt-in, and the picture
		 * field template asks it the same question so the form cannot draw a working
		 * uploader for a visitor this endpoint will refuse.
		 *
		 * Errors are returned with a 200 on purpose. plupload's HTML5 runtime treats any
		 * status >= 400 as an HTTP error and fires Error instead of FileUploaded, and the
		 * Error binding in charitable-plupload-fields.js only logs to the console - so a
		 * status code here would hang the "Uploading..." row with nothing shown to the
		 * visitor. A 200 lands on the ! r.success branch, which renders the message.
		 */
		if ( ! charitable_picture_uploads_enabled( $field_id, $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Please log in or create an account to upload an image.', 'charitable' ) ) );
		}

		/*
		 * A request can pass the nonce and still carry no usable file - either nothing at all,
		 * or an array shape (async-upload[]) that makes core compare an array against an int
		 * and then use it as an array offset. Require the one thing every step below needs:
		 * a single non-empty tmp_name string.
		 */
		if ( ! isset( $_FILES['async-upload']['tmp_name'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			|| ! is_string( $_FILES['async-upload']['tmp_name'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			|| '' === $_FILES['async-upload']['tmp_name'] ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			wp_send_json_error( array( 'message' => __( 'No file was uploaded.', 'charitable' ) ) );
		}

		$file = $_FILES['async-upload']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		/*
		 * This is a picture field, so restrict the server-side allowlist to images. Without a
		 * mimes array, wp_handle_upload() falls back to the full get_allowed_mime_types() set
		 * (PDF, ZIP, MP4, MP3, ...) for any caller; the client-side plupload extension filter
		 * is otherwise the only thing keeping non-images out, and a direct request bypasses it.
		 *
		 * Seeded from the same list the non-AJAX form path already uses in
		 * Charitable_Form::get_file_overrides(), plus webp, so the same picture field does not
		 * accept one set of types through the uploader and a different set on form submit.
		 */
		$charitable_default_mimes = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'gif'          => 'image/gif',
			'png'          => 'image/png',
			'bmp'          => 'image/bmp',
			'tif|tiff'     => 'image/tiff',
			'ico'          => 'image/x-icon',
			'webp'         => 'image/webp',
		);

		$mimes = apply_filters( 'charitable_picture_upload_allowed_mimes', $charitable_default_mimes, $field_id );

		/*
		 * Never hand core an empty or non-array list. wp_check_filetype() reads an empty
		 * $mimes as "no restriction" and falls back to get_allowed_mime_types(), so
		 * normalising a bad filter return to array() would quietly widen this endpoint back
		 * to every type the site allows - the exact opposite of what it looks like it does.
		 */
		if ( ! is_array( $mimes ) || empty( $mimes ) ) {
			$mimes = $charitable_default_mimes;
		}

		$file_attr = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => $mimes,
			)
		);

		if ( isset( $file_attr['error'] ) ) {
			/*
			 * Core's upload errors quote server configuration back to the caller: the PHP
			 * size limit setting by name, or the uploads directory and whether its parent is
			 * writable. This endpoint answers logged-out visitors on public forms, so report
			 * our own wording instead.
			 */
			wp_send_json_error( array( 'message' => __( 'Sorry, that file could not be uploaded. Please choose an image and try again.', 'charitable' ) ) );
		}

		/*
		 * Re-assert against what actually landed on disk.
		 *
		 * The list above is not the last word on type. wp_handle_upload() resolves the type
		 * through wp_check_filetype_and_ext(), and any theme or plugin can rewrite that
		 * function's result through the filter of the same name - the usual way SVG support
		 * gets bolted onto a site, and it ignores the mimes array completely. It also falls
		 * back to the browser-supplied Content-Type for a caller holding unfiltered_upload.
		 * So resolve the type from the final on-disk filename with wp_check_filetype(), which
		 * is extension matching with no filter anywhere in its path, and require an image.
		 *
		 * SVG is refused here even on a site that permits it elsewhere: it is script-bearing
		 * markup served from this origin, which through a picture field is stored XSS.
		 */
		$charitable_final      = wp_check_filetype( $file_attr['file'] );
		$charitable_final_type = ! empty( $charitable_final['type'] ) ? (string) $charitable_final['type'] : '';

		if ( 0 !== strpos( $charitable_final_type, 'image/' ) || preg_match( '/svg|xml/i', $charitable_final_type ) ) {
			/*
			 * Assert the cleanup rather than assuming it. wp_delete_file() runs the path
			 * through its own filter, which backup and media-offload plugins do intercept and
			 * can blank - and a file left behind here is the very thing being refused, sitting
			 * at a public URL.
			 */
			if ( ! wp_delete_file( $file_attr['file'] ) && file_exists( $file_attr['file'] ) ) {
				// wp_delete_file() is the first attempt above; this is the backstop for when
				// its filter blanked the path, so the alternative-function sniff does not apply.
				@unlink( $file_attr['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged

				if ( file_exists( $file_attr['file'] ) ) {
					charitable_log(
						'Picture upload refused but the file could not be removed',
						$file_attr['file'],
						array( 'level' => 'error' )
					);
				}
			}

			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to upload this file type.', 'charitable' ) ) );
		}

		/*
		 * Do not trust the caller-supplied post_id as the attachment parent. Honour it only
		 * when the current user can actually edit that post; otherwise parent to 0. For an
		 * anonymous opt-in upload there is no such user, so this always resolves to 0.
		 */
		$parent_id = ( $post_id && current_user_can( 'edit_post', $post_id ) ) ? $post_id : 0;

		$attachment = array(
			'guid'              => $file_attr['url'],
			'post_mime_type'    => $file_attr['type'],
			'post_title'        => preg_replace( '/\.[^.]+$/', '', basename( $file['name'] ) ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		/**
		 * Insert the file as an attachment.
		 */
		$attachment_id = wp_insert_attachment( $attachment, $file_attr['file'], $parent_id );

		if ( is_wp_error( $attachment_id ) ) {
			wp_send_json_error();
		}

		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $file_attr['file'] ) );

		$size = (string) filter_input( INPUT_POST, 'size' );
		$max_uploads = (int) filter_input( INPUT_POST, 'max_uploads', FILTER_SANITIZE_NUMBER_INT );

		if ( ! $size ) {
			$size = 'thumbnail';
		}

		ob_start();

		charitable_template( 'form-fields/picture-preview.php', array(
			'image' => $attachment_id,
			'field' => array(
			'key' => $field_id,
			'size' => $size,
			'max_uploads' => $max_uploads,
			),
		) );

		wp_send_json_success( ob_get_clean() );
	}

endif;

/**
 * Get donor data, given a donor ID.
 *
 * @since  1.6.28
 *
 * @return void
 */
function charitable_ajax_get_donor_data() {
	$donor_id = (int) filter_input( INPUT_POST, 'donor_id', FILTER_SANITIZE_NUMBER_INT );

	if ( ! check_ajax_referer( 'donor-select', 'nonce' ) ) {
		wp_send_json_error( 'nonce check failed', '403' );
	}

	/*
	 * This returns donor meta for any donor ID, so it needs the capability that gates the
	 * screens it serves, not just the nonce. The 'donor-select' nonce is only printed on
	 * the admin donation form, so no lower-privileged role has been able to reach this in
	 * practice, but a nonce proves where a request came from and never what the caller is
	 * allowed to read.
	 *
	 * @since 1.8.15.3
	 */
	if ( ! current_user_can( 'edit_donations' ) ) {
		wp_send_json_error( 'insufficient permissions', '403' );
	}

	/*
	 * What this returns is donor contact detail, which the plugin treats as a separate
	 * question from whether you may edit donations. The abilities layer already states the
	 * rule -- edit_donations is enough to see that a donation exists and for how much; the
	 * donor's contact details are not part of that -- and gates the equivalent REST data on
	 * view_charitable_sensitive_data. Both stock roles bundle that capability with
	 * edit_donations, so this is invisible on a default install and only bites on a
	 * role-editor setup, which is precisely the configuration it exists for. Without it the
	 * AJAX channel and the REST channel disagreed about who may read the same data.
	 *
	 * @since 1.8.15.3
	 */
	if ( ! current_user_can( 'view_charitable_sensitive_data' ) ) {
		wp_send_json_error( 'insufficient permissions', '403' );
	}

	/*
	 * donor_id arrives from the request and donor IDs are sequential, so without this a
	 * caller could walk 1..N and harvest every donor's contact details. The form this
	 * endpoint prefills already enforces the same rule twice -- it renders donor_id as a
	 * hidden field pinned to the caller's own donor ID, and re-pins it on submission -- so
	 * the endpoint behind it was the only part that would serve someone else's record.
	 *
	 * @since 1.8.15.3
	 */
	if ( ! current_user_can( 'edit_others_donations' ) ) {
		$charitable_own_donor_id = charitable_get_user( get_current_user_id() )->get_donor_id();

		if ( ! $charitable_own_donor_id || (int) $charitable_own_donor_id !== $donor_id ) {
			wp_send_json_error( 'insufficient permissions', '403' );
		}
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each entry is checked against an allowlist below.
	$fields = array_key_exists( 'fields', $_POST ) && is_array( $_POST['fields'] ) ? wp_unslash( $_POST['fields'] ) : array();

	/*
	 * Only the donor profile fields this endpoint exists to prefill may be read.
	 *
	 * get_donor_meta() falls through to Charitable_User::__get(), which for a key it does
	 * not map hands straight to WP_User::__get() and returns that column of wp_users as
	 * loaded by SELECT *. The field names were taken from the request unchecked, so
	 * `fields[]=user_pass` returned the donor's password hash, and `user_activation_key`
	 * their password-reset token. The capability that reaches this endpoint,
	 * 'edit_donations', belongs to both administrator and Charitable's own Campaign Manager
	 * role, so a Campaign Manager could read the hash and reset token of any donor with a
	 * linked account -- the site owner included, if they have ever donated.
	 *
	 * The allowlist is the shorthand donor keys plus first_name, last_name and donor_id,
	 * which covers what the admin donation form collects from #charitable-user-fields-wrap.
	 * A capability check alone was not enough: it establishes who is asking, never which
	 * columns they may name.
	 *
	 * @since 1.8.15.3
	 */
	$allowed_fields = charitable_get_ajax_donor_data_allowed_fields();

	$donor = new Charitable_Donor( $donor_id );
	$data  = [];

	foreach ( $fields as $field ) {
		/* A nested array here used to be an illegal offset, which is a fatal on PHP 8. */
		if ( ! is_string( $field ) || ! in_array( $field, $allowed_fields, true ) ) {
			continue;
		}

		$data[ $field ] = $donor->get_donor_meta( $field );
	}

	wp_send_json_success( $data );
}

/**
 * Receives an AJAX request to load session content and returns
 * the output to be loaded.
 *
 * @since  1.5.0
 *
 * @return void
 */
	function charitable_ajax_get_session_content() { // phpcs:ignore WordPress.Security.NonceVerification.Missing
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verification handled by caller
	if ( ! array_key_exists( 'templates', $_POST ) || ! is_array( $_POST['templates'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		wp_send_json_error( __( 'Missing templates in request.', 'charitable' ) );
	}

	$output = array();

	foreach ( $_POST['templates'] as $i => $template_args ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		/*
		 * Each entry must be an array before anything reads a key off it. These come
		 * straight off $_POST on a wp_ajax_nopriv_ endpoint, so templates[0]=<scalar> is
		 * a request anyone can send, and in PHP 8 array_key_exists() on a string is a
		 * TypeError, not a warning - an uncaught fatal that answered every anonymous
		 * caller with a 500. empty() alone does not catch it because a non-empty string
		 * passes.
		 */
		if ( empty( $template_args ) || ! is_array( $template_args ) || ! array_key_exists( 'template', $template_args ) ) {
			continue;
		}

		/*
		 * The template name is concatenated into the filter name below, so require a
		 * plain string. An array here would be an "array to string conversion" notice
		 * and a nonsense hook name.
		 */
		if ( ! is_string( $template_args['template'] ) ) {
			continue;
		}

		/**
		 * Get the output for the session content item.
		 *
		 * @since 1.5.0
		 *
		 * @param false|string $content The content to return, or a false in case of failure.
		 * @param array        $args    Mixed set of arguments.
		 */
		$output[ $i ] = apply_filters( 'charitable_session_content_' . $template_args['template'], false, $template_args );
	}

	wp_send_json_success( $output );
}

/**
 * Return the donation receipt.
 *
 * @since  1.5.0
 *
 * @param  string|false $content Content to return, or false in case of failure.
 * @param  array        $args    Mixed array of args.
 * @return string|false
 */
function charitable_ajax_get_session_donation_receipt( $content, $args ) {
	if ( ! is_array( $args ) || ! array_key_exists( 'donation_id', $args ) ) {
		return $content;
	}

	$donation = charitable_get_donation( $args['donation_id'] );

	if ( ! $donation ) {
		return $content;
	}

	return charitable_template_donation_receipt_output( '', $donation );
}

/**
 * Return the donation form's amount field.
 *
 * @since  1.5.0
 *
 * @param  string|false $content Content to return, or false in case of failure.
 * @param  array        $args    Mixed array of args.
 * @return string|false
 */
function charitable_ajax_get_session_donation_form_amount_field( $content, $args ) {
	if ( ! is_array( $args ) || ! array_key_exists( 'form_id', $args ) ) {
		return $content;
	}

	/*
	 * form_id survives into output on this unauthenticated endpoint, so require a scalar.
	 * An array reaches a sprintf( 'form-%s-field-%s', ... ) in the amount-list template as
	 * an "Array to string conversion" warning; on a host with display_errors on that
	 * warning is printed before wp_send_json_success(), so JSON.parse() in
	 * charitable-session.js throws and EVERY session-content block on the page silently
	 * fails to load, not just this one.
	 */
	if ( ! is_scalar( $args['form_id'] ) ) {
		return $content;
	}

	/*
	 * charitable_get_session_content is a second wp_ajax_nopriv_ entry point into the same
	 * campaign data, and this template renders the suggested donation amounts and their
	 * labels. Gate it exactly like the donation form itself, or closing
	 * charitable_ajax_get_donation_form() just moves the disclosure one endpoint across.
	 */
	$campaign_id = charitable_ajax_get_validated_session_campaign_id( $args );

	if ( ! $campaign_id ) {
		return $content;
	}

	ob_start();

	charitable_template(
		'donation-form/donation-amount-list.php',
		array(
			'campaign' => charitable_get_campaign( $campaign_id ),
			'form_id'  => $args['form_id'],
		)
	);

	return ob_get_clean();
}

/**
 * Return the donation form's amount field.
 *
 * @since  1.5.0
 *
 * @param  string|false $content Content to return, or false in case of failure.
 * @param  array        $args    Mixed array of args.
 * @return string|false
 */
function charitable_ajax_get_session_donation_form_current_amount_text( $content, $args ) {
	if ( ! is_array( $args ) || ! array_key_exists( 'form_id', $args ) ) {
		return $content;
	}

	/*
	 * form_id survives into output on this unauthenticated endpoint, so require a scalar.
	 * An array reaches a sprintf( 'form-%s-field-%s', ... ) in the amount-list template as
	 * an "Array to string conversion" warning; on a host with display_errors on that
	 * warning is printed before wp_send_json_success(), so JSON.parse() in
	 * charitable-session.js throws and EVERY session-content block on the page silently
	 * fails to load, not just this one.
	 */
	if ( ! is_scalar( $args['form_id'] ) ) {
		return $content;
	}

	/*
	 * Same gate as the amount field above. This path reads only the caller's own session
	 * amount, so it is not the disclosure the amount field was - but it is the identical
	 * unguarded charitable_get_campaign() call on the same unauthenticated endpoint, and
	 * it dereferences the result directly. Validate here too rather than leaving a second
	 * copy of the pattern for a later template change to turn into a leak.
	 */
	$campaign_id = charitable_ajax_get_validated_session_campaign_id( $args );

	if ( ! $campaign_id ) {
		return $content;
	}

	/*
	 * No null check on the return: charitable_get_campaign() is `return new
	 * Charitable_Campaign( $id );` and cannot return a falsy value, so a guard here would
	 * be dead code that reads like a safety net. What makes this dereference safe is the
	 * post-type check inside the helper above.
	 */
	$amount = charitable_get_campaign( $campaign_id )->get_donation_amount_in_session();

	return charitable_template_donation_form_current_amount_text( $amount, $args['form_id'], $campaign_id );
}

/**
 * Return the error messages.
 *
 * @since  1.5.0
 *
 * @param  string|false $content Content to return, or false in case of failure.
 * @return string|false
 */
function charitable_ajax_get_session_errors( $content ) {
	$errors = charitable_get_notices()->get_errors();

	if ( empty( $errors ) ) {
		return $content;
	}

	ob_start();

	charitable_template(
		'form-fields/errors.php',
		array(
			'errors' => $errors,
		)
	);

	return ob_get_clean();
}

/**
 * Return the notices
 *
 * @since  1.5.0
 *
 * @param  string|false $content Content to return, or false in case of failure.
 * @return string|false
 */
function charitable_ajax_get_session_notices( $content ) {
	$notices = charitable_get_notices()->get_notices();

	if ( empty( $notices ) ) {
		return $content;
	}

	ob_start();

	charitable_template(
		'form-fields/notices.php',
		array(
			'notices' => $notices,
		)
	);

	return ob_get_clean();
}
