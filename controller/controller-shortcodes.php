<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Initialize Booking Activities shortcodes
 * @version 1.8.0
 */
add_shortcode( 'bookingactivities_form', 'bookacti_shortcode_booking_form' );
add_shortcode( 'bookingactivities_list', 'bookacti_shortcode_booking_list' );
add_shortcode( 'bookingactivities_login', 'bookacti_shortcode_login_form' );


/**
 * Display a booking form via shortcode
 * Eg: [bookingactivities_form form="Your form ID" id="Your form instance CSS ID"]
 * @version 1.8.0
 * @param array $raw_atts [form, id]
 * @param string $content
 * @param string $tag Should be "bookingactivities_form"
 * @return string The booking form corresponding to given parameters
 */
function bookacti_shortcode_booking_form( $raw_atts = array(), $content = null, $tag = '' ) {
	$default_atts = array(
		'form' => 0,
		'id' => ''
	);
	$atts = shortcode_atts( $default_atts, array_change_key_case( (array) $raw_atts, CASE_LOWER ), $tag );
	$output = '';
	
	// Retrieve the booking form
	if( ! empty( $atts[ 'form' ] ) ) {
		$form_id = intval( $atts[ 'form' ] );
		$instance_id = sanitize_title_with_dashes( $atts[ 'id' ] );
		$output = bookacti_display_form( $form_id, $instance_id, 'display', false );
	}
	
	return apply_filters( 'bookacti_shortcode_' . $tag . '_output', $output, $raw_atts, $content );
}


/**
 * Display a login form via shortcode
 * Eg: [bookingactivities_login form="Your form ID" id="Your form instance CSS ID"]
 * @since 1.8.0
 * @version 1.19.9
 * @param array $raw_atts [form, id]
 * @param string $content
 * @param string $tag Should be "bookingactivities_login"
 * @return string The login form corresponding to given parameters
 */
function bookacti_shortcode_login_form( $raw_atts = array(), $content = null, $tag = '' ) {
	$default_atts = array(
		'form' => 0,
		'redirect_url' => '',
		'id' => ''
	);
	$atts = shortcode_atts( $default_atts, array_change_key_case( (array) $raw_atts, CASE_LOWER ), $tag );
	$output = '';
	
	// Retrieve the booking form
	if( ! is_user_logged_in() && ! empty( $atts[ 'form' ] ) ) {
		$form_id = intval( $atts[ 'form' ] );
		$form_css_id = sanitize_title_with_dashes( $atts[ 'id' ] );
		$instance_id = $form_css_id ? esc_attr( $form_css_id ) : esc_attr( 'login-form-' . wp_rand() );
		$GLOBALS[ 'bookacti_login_redirect_url' ] = esc_url_raw( $atts[ 'redirect_url' ] );
		$output = bookacti_display_form( $form_id, $instance_id, 'login_form', false );
	}
	
	return apply_filters( 'bookacti_shortcode_' . $tag . '_output', $output, $raw_atts, $content );
}


/**
 * Display a user related booking list via shortcode
 * @since 1.7.4 (was bookacti_shortcode_booking_list)
 * @version 1.20.0
 * @param array $raw_atts [per_page, status, and any booking filter such as 'from', 'to', 'activities'...]
 * @param string $content
 * @param string $tag Should be "bookingactivities_list"
 * @return string The booking list corresponding to given parameters
 */
function bookacti_shortcode_booking_list( $raw_atts = array(), $content = null, $tag = '' ) {
	// Normalize attribute keys, lowercase
	$raw_atts = array_change_key_case( (array) $raw_atts, CASE_LOWER );
	$atts     = $raw_atts;
	
	// Sanitize the attributes
	$atts = bookacti_format_string_booking_filters( $atts );
	
	// Do not allow to display others' bookings...
	unset( $atts[ 'user_id' ] );
	unset( $atts[ 'in__user_id' ] );
	unset( $atts[ 'not_in__user_id' ] );
	unset( $atts[ 'display_private_columns' ] );
	
	// Set default values
	$default_atts = array_merge( bookacti_get_user_booking_list_default_filters(), array(
		'columns' => bookacti_get_user_booking_list_default_columns()
	) );
	$atts = shortcode_atts( $default_atts, $atts, 'bookingactivities_list' );
	
	// If the user is not logged in and login_form is defined, show the login form instead of the booking list
	if( ! empty( $raw_atts[ 'login_form' ] ) && ! is_user_logged_in() && $atts[ 'user_id' ] === -1 ) {
		return bookacti_shortcode_login_form( array_merge( $raw_atts, array( 'form' => $raw_atts[ 'login_form' ] ) ), $content, $tag );
	}
	
	// Format booking filters
	$filters = bookacti_format_booking_filters( array_diff_key( $atts, array_flip( array( 'templates' ) ) ) );
	
	// Allow to filter by any template
	if( ! empty( $atts[ 'templates' ] ) && is_array( $atts[ 'templates' ] ) ) {
		$filters[ 'templates' ] = $atts[ 'templates' ];
	}
	
	$booking_list = bookacti_get_user_booking_list( $filters, $atts[ 'columns' ], $atts[ 'per_page' ] );
	
	return apply_filters( 'bookacti_shortcode_' . $tag . '_output', $booking_list, $raw_atts, $content );
}