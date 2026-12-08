<?php

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The template used to display text form fields.
 *
 * @author  WP Charitable LLC
 * @package Charitable/Templates/Form Fields
 * @since   1.0.0
 * @version 1.0.0
 * @version 1.8.6.1 Added description output.
 * @version 1.8.8.6
 * @version 1.8.13.1
 */

if ( ! isset( $view_args['form'] ) || ! isset( $view_args['field'] ) ) {
	return;
}

$charitable_form        = $view_args['form'];
$charitable_field       = $view_args['field'];
$charitable_classes     = esc_attr( $view_args['classes'] );
$charitable_field_type  = isset( $charitable_field['type'] ) ? $charitable_field['type'] : 'text';
$charitable_is_required = isset( $charitable_field['required'] ) ? $charitable_field['required'] : false;
$charitable_value       = isset( $charitable_field['value'] ) ? $charitable_field['value'] : '';

/*
 * Never render a value into a password input -- 1.8.15.4.
 *
 * This template serves the field types Charitable_Public_Form_View::use_default_field_template()
 * names -- text, email, password and date -- and it emits value="..." unconditionally.
 * (An earlier revision of this comment said "every field type that does not have a
 * template of its own". That is not so: get_field_template() returns false for a type
 * with no form-fields/<type>.php and no entry in that list, which renders nothing at
 * all, so a field typed 'PASSWORD' rather than 'password' produces no input rather than
 * reaching this template.) The registration form
 * seeds its user_pass field from $_POST so the form can be redrawn after a failed
 * submission, so every failed registration echoed the donor's chosen password back in
 * the page source as value="...". esc_attr() stops that being an XSS, but the
 * credential still reached the response, where it can be read from view-source, a
 * saved page, a HAR capture, the back/forward cache, or any proxy or plugin that
 * caches HTML.
 *
 * Done here as well as at the registration form that supplies the value, because this
 * template is the common render path: any form or addon that registers a password
 * field reaches it, and a site with its own copy of this template in its theme --
 * Charitable_Template::locate_template() prefers the theme's copy -- is still covered
 * by the change at the form.
 *
 * Admin settings password fields (PayPal API credentials, the hCaptcha secret) render
 * through includes/admin/views/settings/password.php instead, so they are untouched
 * and still show their stored value.
 */
if ( 'password' === $charitable_field_type ) {
	$charitable_value = '';

	/*
	 * Also drop a value smuggled in through attrs -- 1.8.15.4.
	 *
	 * Blanking $charitable_value is not sufficient on its own: the input below still
	 * hands the untouched field to charitable_get_arbitrary_attributes(), which emits
	 * every attrs key verbatim. A field declaring attrs => array( 'value' => ... )
	 * therefore rendered value="" value="...", and while a browser honours the first
	 * and shows the box empty, the secret is still in the page source -- the same
	 * exposure this guard exists to close. Nothing in Charitable declares it; a field
	 * registered by an addon can.
	 */
	if ( ! isset( $charitable_field['attrs'] ) || ! is_array( $charitable_field['attrs'] ) ) {
		$charitable_field['attrs'] = array();
	}

	unset( $charitable_field['attrs']['value'] );

	/*
	 * Tell the browser which password this is -- 1.8.15.4.
	 *
	 * charitable_get_field_autocomplete_token() has no password entries, so a password
	 * input rendered here carried no autocomplete attribute at all. Not seeding the
	 * value does mean a donor retypes their password after a failed submission, and
	 * autocomplete="new-password" is the standard companion to that: it lets a
	 * password manager offer to generate and store one instead.
	 *
	 * The token depends on which box it is. The profile form's Current Password field
	 * is also type="password", and new-password is defined to SUPPRESS autofill of a
	 * saved password -- so applying it there stopped the manager filling the one box
	 * it should fill, and offered to generate a password into it instead, leaving the
	 * donor unable to change their password or email without retyping from memory.
	 * current_pass asks for an existing password, so it gets current-password.
	 *
	 * Only set when the field has not declared its own.
	 */
	if ( ! isset( $charitable_field['attrs']['autocomplete'] ) ) {
		$charitable_field['attrs']['autocomplete'] = 'current_pass' === $charitable_field['key'] ? 'current-password' : 'new-password';
	}
}

/*
 * Fill in the autocomplete token for known personal fields (WCAG 1.3.5) -- 1.8.13.1.
 *
 * Done here as well as in the field registry so every render path that reaches this
 * template is covered, including fields an addon registers without declaring a token.
 * Never overwrites an explicit value. The attribute itself is emitted by the existing
 * charitable_get_arbitrary_attributes() call on the input below.
 *
 * function_exists guarded because this template is theme-overridable --
 * Charitable_Template::locate_template() checks the theme and child theme before the
 * plugin's own copy. A site that took a copy into its theme and later ran it against a
 * Charitable without this helper (a rollback, or a theme moved between sites) would
 * otherwise hit Call to undefined function on every donation form. Unguarded, the field
 * simply renders without the token, exactly as it did before 1.8.13.1.
 */
if ( function_exists( 'charitable_maybe_add_field_autocomplete' ) ) {
	$charitable_field = charitable_maybe_add_field_autocomplete( $charitable_field );
}

?>
<div id="charitable_field_<?php echo esc_attr( $charitable_field['key'] ); ?>" class="<?php echo esc_attr( $charitable_classes ); ?>">
	<?php if ( isset( $charitable_field['label'] ) ) : ?>
		<label for="charitable_field_<?php echo esc_attr( $charitable_field['key'] ); ?>_element">
			<?php echo wp_kses_post( $charitable_field['label'] ); ?>
			<?php if ( $charitable_is_required ) : ?>
				<abbr class="required" title="<?php esc_html_e( 'Required', 'charitable' ); ?>">*</abbr>
			<?php endif ?>
		</label>
	<?php endif ?>
	<?php if ( isset( $charitable_field['help'] ) ) : ?>
		<p class="charitable-field-help"><?php echo $charitable_field['help']; // phpcs:ignore ?></p>
	<?php endif ?>
	<input type="<?php echo esc_attr( $charitable_field_type ); ?>" name="<?php echo esc_attr( $charitable_field['key'] ); ?>" id="charitable_field_<?php echo esc_attr( $charitable_field['key'] ); ?>_element" value="<?php echo esc_attr( stripslashes( $charitable_value ) ); ?>" <?php echo charitable_get_arbitrary_attributes( $charitable_field ); // phpcs:ignore ?>/>
	<?php

	// If there is a description, add it after the input.
	if ( isset( $charitable_field['description'] ) && ! empty( $charitable_field['description'] ) ) {
		echo '<p class="charitable-field-description">' . wp_kses_post( $charitable_field['description'] ) . '</p>';
	}

	?>
</div>
