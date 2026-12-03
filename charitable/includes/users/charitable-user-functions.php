<?php
/**
 * Charitable User Functions.
 *
 * User related functions.
 *
 * @package     Charitable/Functions/User
 * @author      David Bisset
 * @copyright   Copyright (c) 2023, WP Charitable LLC
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       1.0.0
 * @version     1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns a Charitable_User object for the given user.
 *
 * This will first attempt to retrieve it from the object cache to prevent duplicate objects.
 *
 * @since  1.0.0
 *
 * @param  int     $user_id The ID of the user to retrieve.
 * @param  boolean $force Optional. Whether to force an update of the local cache from the persistent.
 * @return Charitable_User
 */
function charitable_get_user( $user_id, $force = false ) {
	if ( is_a( $user_id, 'WP_User' ) ) {
		$user_id = $user_id->ID;
	}

	$user = wp_cache_get( $user_id, 'charitable_user', $force );

	if ( ! $user ) {
		$user = new Charitable_User( $user_id );
		wp_cache_set( $user_id, $user, 'charitable_user' );
	}

	return $user;
}

/**
 * Returns a mapping of user keys.
 *
 * This is needed because the key used in forms is not always the
 * same as they key used for storing the database value.
 *
 * @since  1.4.0
 *
 * @return string[]
 */
function charitable_get_user_mapped_keys() {
	/**
	 * Filter the mapping of shorthand keys to meta keys.
	 *
	 * The meta keys are used in the wp_usermeta table.
	 *
	 * @since 1.0.0
	 *
	 * @param array $keys User meta keys.
	 */
	return apply_filters(
		'charitable_donor_mapped_keys',
		array(
			'email'            => 'user_email',
			'company'          => 'donor_company',
			'address'          => 'donor_address',
			'address_2'        => 'donor_address_2',
			'city'             => 'donor_city',
			'state'            => 'donor_state',
			'postcode'         => 'donor_postcode',
			'zip'              => 'donor_postcode',
			'country'          => 'donor_country',
			'phone'            => 'donor_phone',
			'user_description' => 'description',
		)
	);
}

/**
 * Returns a list of the core user keys.
 *
 * Core user keys are any keys that can be passed to wp_update_user or wp_insert_user.
 *
 * @see wp_update_user
 * @see wp_insert_user
 *
 * @since  1.4.0
 *
 * @return string[]
 */
function charitable_get_user_core_keys() {
	return array(
		'ID',
		'user_pass',
		'user_login',
		'user_nicename',
		'user_url',
		'user_email',
		'display_name',
		'nickname',
		'first_name',
		'last_name',
		'rich_editing',
		'date_registered',
		'role',
		'jabber',
		'aim',
		'yim',
	);
}

/**
 * Check whether new user registration is open on this site.
 *
 * Charitable registers users with wp_insert_user(), which does not consult the site's
 * `users_can_register` setting the way WordPress' own registration screen does. Anything
 * that creates an account from a public form has to check this explicitly.
 *
 * @since  1.8.15.3
 *
 * @return boolean
 */
function charitable_is_registration_open() {
	$open = (bool) get_option( 'users_can_register' );

	/*
	 * A site that has pointed the Registration Page setting at a static page has set up its
	 * own registration flow, which never depended on the WordPress setting, and WordPress
	 * leaves users_can_register off by default. Treat that as intent to register donors, so
	 * this check does not silently empty a page the site owner deliberately built.
	 *
	 * This only re-opens account creation. It does not re-open the disclosure: an account
	 * made this way still cannot claim a guest donor record or read its donations until the
	 * address is verified.
	 */
	if ( ! $open && 'wp' !== charitable_get_option( 'registration_page', 'wp' ) ) {
		$open = true;
	}

	/**
	 * Filter whether registration through Charitable's forms is open.
	 *
	 * @since 1.8.15.3
	 *
	 * @param boolean $open Whether registration is open.
	 */
	return (bool) apply_filters( 'charitable_is_registration_open', $open );
}

/**
 * Returns a list of the donor keys.
 *
 * These keys correspond to the columns in the wp_charitable_donors table.
 *
 * @since  1.6.2
 *
 * @return string[]
 */
function charitable_get_donor_keys() {
	return array(
		'donor_id',
		'user_id',
		'email',
		'first_name',
		'last_name',
		'date_joined',
		'date_erased',
		'contact_consent',
	);
}

/**
 * Return the email address when data is erased.
 *
 * @since  1.6.0
 *
 * @param  string $email The email address to check.
 * @return boolean True if the email is valid; false if it is marked as invalid.
 */
function charitable_is_valid_email_address( $email ) {
	$invalid = array();

	if ( function_exists( 'wp_privacy_anonymize_data' ) ) {
		$invalid[] = wp_privacy_anonymize_data( 'email' );
	}

	/**
	 * Filter the list of invalid email addresses used by Charitable.
	 *
	 * @since 1.6.0
	 *
	 * @param string[] $addresses A list of strings that are invalid email addresses.
	 */
	$invalid = apply_filters( 'charitable_invalid_email_addresses', $invalid );

	return strlen( $email ) && ! in_array( $email, $invalid );
}

/**
 * Return whether donors can be added without an email address.
 *
 * @since  1.6.0
 *
 * @return boolean True if donors can be added without an email address. False otherwise.
 */
function charitable_permit_donor_without_email() {
	/**
	 * Filter whether donors can be added without an email address.
	 *
	 * Prior to Charitable 1.6, this was never permitted. As of Charitable 1.6, it's possible
	 * to support manual donations without an email address by using this filter.
	 *
	 * NOTE: By default, the public donation form still requires an email address, so this
	 * primarily affects programattically created donors, or donors created via manual
	 * donations in the admin.
	 *
	 * @see https://github.com/Charitable/Charitable/issues/535
	 *
	 * @since 1.6.0
	 *
	 * @param boolean $permitted Whether donors can be added without an email address.
	 */
	return apply_filters( 'charitable_permit_donor_without_email', false );
}

/**
 * Get a donor ID based on an email address.
 *
 * @since  1.6.2
 *
 * @param  string $email The email address.
 * @return int
 */
function charitable_get_donor_id_by_email( $email ) {
	return charitable_get_table( 'donors' )->get_donor_id_by_email( $email );
}

/**
 * Checks to see if the specified email address has a Gravatar image.
 *
 * @param   $email The email of the address of the user to check
 * @return  boolean
 * @since   1.0.2
 */
function charitable_user_has_gravatar( $email ) {
    $hash_key     = md5( strtolower( trim( $email ) ) );
    $has_gravatar = wp_cache_get( $hash_key, 'default', false, $uncached );

    if ( $uncached === $has_gravatar ) {
        if ( is_ssl() ) {
            $url = sprintf( 'https://secure.gravatar.com/avatar/%s?d=404', $hash_key );
        } else {
            $url = sprintf( 'http://www.gravatar.com/avatar/%s?d=404', $hash_key );
        }

        $response     = wp_remote_get( $url );
        $has_gravatar = 200 == wp_remote_retrieve_response_code( $response );

        wp_cache_set( $hash_key, $has_gravatar, '', 60 * 5 );
    }

    return $has_gravatar;
}
/**
 * Clear a user's email verification when their email address changes.
 *
 * `_charitable_user_verified` records that a user proved control of the address the account
 * held at the time it was set. Two places treat that flag as proof of identity for whatever
 * address the account currently holds: Charitable_Abstract_Donation::is_from_current_user()
 * honours a matching address on an unlinked (guest) donor record, and
 * Charitable_User::can_claim_donor_record() lets a verified user take ownership of one.
 *
 * Carrying the flag across a change of address therefore lets somebody verify their own
 * address once, repoint the account at a guest donor's address, and read that donor's
 * donations along with the name, postal address and phone number stored against them.
 *
 * This hangs off `profile_update` rather than Charitable's own save path on purpose.
 * wp_users.user_email is writable from several places that never touch Charitable code --
 * the REST users controller, wp-admin's profile screen, WP-CLI -- and the REST route is
 * reachable by any logged-in user for their own account, because map_meta_cap() resolves
 * 'edit_user' on yourself to no required capability at all. WordPress's own confirmation
 * email is hooked to `personal_options_update`, which REST never fires, so there is no
 * confirmation step on that route either. `profile_update` fires from wp_update_user() on
 * every one of those paths, so it is the only guard that holds.
 *
 * Clearing the flag costs the user one more confirmation click and nothing else.
 *
 * @since  1.8.15.3
 *
 * @param  int          $user_id       The user being updated.
 * @param  WP_User|null $old_user_data The user's data before the update.
 * @return void
 */
function charitable_clear_email_verification_on_email_change( $user_id, $old_user_data = null ) {
	if ( ! is_object( $old_user_data ) || ! isset( $old_user_data->user_email ) ) {
		return;
	}

	$user = get_userdata( $user_id );

	if ( ! $user ) {
		return;
	}

	/*
	 * Compared after the write, since wp_update_user() rewrites the row being checked.
	 *
	 * The old address must be unslashed first. Core slashes it before firing this hook
	 * (wp-includes/user.php: "Slash current user email to compare it later with slashed
	 * new user email"), while get_userdata() returns the unslashed stored value. Comparing
	 * the two directly never matched for any address containing an apostrophe -- which
	 * sanitize_email() preserves -- so every wp_update_user() call cleared the verification
	 * flag for those donors, costing them their donation history and their ability to claim
	 * a donor record, repeatedly.
	 */
	if ( 0 === strcasecmp( (string) wp_unslash( $old_user_data->user_email ), (string) $user->user_email ) ) {
		return;
	}

	/*
	 * Written directly rather than through Charitable_User::mark_as_verified(), which was
	 * only ever designed for the verifying direction: its `if ( ! $verified ) { return; }`
	 * guard tests update_user_meta()'s return value, and that is a meta_id when the key is
	 * absent and true when flipping 1 to 0, so an un-verification falls through into the
	 * code that claims a donor record by email -- the opposite of the intent here.
	 */
	update_user_meta( $user_id, '_charitable_user_verified', 0 );
}

add_action( 'profile_update', 'charitable_clear_email_verification_on_email_change', 10, 2 );

/**
 * Return the donor fields charitable_ajax_get_donor_data() is permitted to read.
 *
 * Kept separate so the allowlist can be asserted on its own. get_donor_meta() falls through
 * to Charitable_User::__get(), which hands any key it does not map to WP_User::__get() and
 * so returns that column of wp_users -- password hash and password-reset token included.
 * The endpoint must therefore name the fields it will serve rather than accept them.
 *
 * @since  1.8.15.3
 *
 * @return string[]
 */
function charitable_get_ajax_donor_data_allowed_fields() {
	// The (array) cast guards against a third-party 'charitable_donor_mapped_keys' filter
	// returning a non-array, which would make array_keys() a TypeError on PHP 8 -- a fatal
	// on an AJAX path.
	$allowed_fields = array_unique(
		array_merge(
			array_keys( (array) charitable_get_user_mapped_keys() ),
			array( 'first_name', 'last_name', 'donor_id' )
		)
	);

	/**
	 * Filter the donor fields this endpoint is allowed to return.
	 *
	 * Anything added here is readable by every user holding 'edit_donations'. Never add a
	 * wp_users column: 'user_pass', 'user_activation_key' and 'user_login' all resolve.
	 *
	 * @since 1.8.15.3
	 *
	 * @param string[] $allowed_fields Field names that may be read.
	 */
	return (array) apply_filters( 'charitable_ajax_donor_data_allowed_fields', $allowed_fields );
}
