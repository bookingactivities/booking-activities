<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Automatically select the first (group of) event(s) available
 * @since 1.17.0
 * @param array $booking_system_data
 * @param array $atts
 * @return array
 */
function bookacti_controller_booking_system_select_first_event( $booking_system_data, $atts ) {
	// Maybe select the first available event
	if( $booking_system_data[ 'select_first_event' ] && ! $booking_system_data[ 'picked_events' ] ) {
		$booking_system_data[ 'picked_events' ] = bookacti_get_booking_system_first_available_picked_events( $booking_system_data );
	}
	
	return $booking_system_data;
}
add_filter( 'bookacti_booking_system_data', 'bookacti_controller_booking_system_select_first_event', 100, 2 );


/**
 * AJAX Controller - Get booking system data by interval (events, groups, and bookings) 
 * @since 1.12.0 (was bookacti_controller_fetch_events)
 * @version 1.20.0
 */
function bookacti_controller_get_booking_system_data_by_interval() {
	$form_id           = isset( $_POST[ 'form_id' ] ) ? intval( $_POST[ 'form_id' ] ) : 0;
	$booking_system_id = isset( $_POST[ 'booking_system_id' ] ) ? sanitize_title_with_dashes( $_POST[ 'booking_system_id' ] ) : '';
	
	$atts = array();
	
	// Get booking system attributes by form ID
	if( $form_id ) {
		$form = $form_id ? bookacti_get_form_data( $form_id ) : array();
		if( $form && ! empty( $form[ 'active' ] ) && $form[ 'status' ] === 'publish' ) {
			$field = bookacti_get_form_field_data_by_name( $form_id, 'calendar' );
			if( $field ) {
				$field[ 'id' ]    = $booking_system_id;
				$field[ 'class' ] = '';
				$atts             = bookacti_get_calendar_field_booking_system_attributes( $field );
			}
		}
	}
	
	// Allow to dynamically change booking system attributes on bookings page for priviledged user
	if( $booking_system_id === 'bookacti-booking-system-bookings-page' && ( current_user_can( 'bookacti_manage_bookings' ) || current_user_can( 'bookacti_edit_bookings' ) ) ) {
		$raw_atts = isset( $_POST[ 'attributes' ] ) ? ( is_array( $_POST[ 'attributes' ] ) ? $_POST[ 'attributes' ] : ( is_string( $_POST[ 'attributes' ] ) ? bookacti_maybe_decode_json( stripslashes( $_POST[ 'attributes' ] ), true ) : array() ) ) : array();
		
		if( $raw_atts ) {
			$calendars               = isset( $raw_atts[ 'calendars' ] ) && is_array( $raw_atts[ 'calendars' ] ) ? $raw_atts[ 'calendars' ] : array();
			$calendars               = array_values( array_unique( array_map( 'intval', array_filter( $calendars, 'is_numeric' ) ) ) );
			$available_template_ids  = array_keys( bookacti_fetch_templates() );
			$had_templates           = ! empty( $calendars );
			$allowed_templates       = array_values( array_intersect( $calendars, $available_template_ids ) );
			$calendars               = ! empty( $allowed_templates ) ? $allowed_templates : ( ! $had_templates && $available_template_ids ? $available_template_ids : array( 'none' ) );
			$raw_atts[ 'calendars' ] = $calendars;
			$raw_atts[ 'form_id' ]   = 0;
			$atts                    = bookacti_format_booking_system_attributes( $raw_atts );
		}
	}
	
	// Get previously computed booking system attributes for reschedule booking system
	if( $booking_system_id === 'bookacti-booking-system-reschedule' ) {
		$is_admin         = current_user_can( 'bookacti_edit_bookings' ) && ! empty( $_POST[ 'is_admin' ] );
		$attributes_key   = ! empty( $_POST[ 'attributes_key' ] ) ? sanitize_title_with_dashes( $_POST[ 'attributes_key' ] ) : '';
		$current_user_key = ! empty( $_POST[ 'user_auth_key' ] ) ? sanitize_text_field( $_POST[ 'user_auth_key' ] ) : get_current_user_id();
		$transient_key    = $attributes_key ? 'bookacti_reschedule_booking_system_atts_' . $current_user_key . '_' . ( $is_admin ? 'admin' : 'front' ) . '_' . $attributes_key : '';
		$atts             = $transient_key ? get_transient( $transient_key ) : array();
	}
	
	$atts = apply_filters( 'bookacti_ajax_booking_system_attributes', $atts, 'get_booking_system_data_by_interval' );
	
	if( ! $atts ) {
		bookacti_send_json( array( 
			'status'  => 'failed', 
			'error'   => 'invalid_form_id', 
			'message' => esc_html__( 'Invalid form ID.', 'booking-activities' ) . ' ' . esc_html__( 'Please reload the page and try again.', 'booking-activities' )
		), 'get_booking_system_data_by_interval' );
	}
	
	$interval = isset( $_POST[ 'interval' ] ) ? ( is_array( $_POST[ 'interval' ] ) ? $_POST[ 'interval' ] : ( is_string( $_POST[ 'interval' ] ) ? bookacti_maybe_decode_json( stripslashes( $_POST[ 'interval' ] ), true ) : array() ) ) : array();
	$interval = $interval ? bookacti_sanitize_events_interval( $interval ) : array();
	
	// Save initial start and end
	$start_dt = $atts[ 'start' ] ? new DateTime( $atts[ 'start' ] ) : null;
	$end_dt   = $atts[ 'end' ] ? new DateTime( $atts[ 'end' ] ) : null;
	
	// Limit the display period to the desired interval
	$interval_start_dt = ! empty( $interval[ 'start' ] ) ? new DateTime( $interval[ 'start' ] ) : null;
	$interval_end_dt   = ! empty( $interval[ 'end' ] ) ? new DateTime( $interval[ 'end' ] ) : null;
	$period_start_dt   = ! empty( $atts[ 'display_period' ][ 'start' ] ) ? new DateTime( $atts[ 'display_period' ][ 'start' ] ) : null;
	$period_end_dt     = ! empty( $atts[ 'display_period' ][ 'end' ] ) ? new DateTime( $atts[ 'display_period' ][ 'end' ] ) : null;
	if( ! $period_start_dt || ( $interval_start_dt && $period_start_dt && $interval_start_dt > $period_start_dt ) ) {
		$atts[ 'display_period' ][ 'start' ] = $interval[ 'start' ];
	}
	if( ! $period_end_dt || ( $interval_end_dt && $period_end_dt && $interval_end_dt < $period_end_dt ) ) {
		$atts[ 'display_period' ][ 'end' ] = $interval[ 'end' ];
	}
	
	$atts[ 'start' ]               = ! empty( $interval[ 'start' ] ) ? $interval[ 'start' ] : '';
	$atts[ 'end' ]                 = ! empty( $interval[ 'end' ] ) ? $interval[ 'end' ] : '';
	$atts[ 'events_min_interval' ] = $atts[ 'start' ] || $atts[ 'end' ] ? array( 'start' => $atts[ 'start' ], 'end' => $atts[ 'end' ] ) : array();
	$atts[ 'select_first_event' ]  = 0;
	$atts[ 'auto_load' ]           = 1;
	
	$booking_system_data = bookacti_get_booking_system_data( $atts );
	
	// Trim the availability period
	$trimmed_period = array();
	if( $booking_system_data[ 'trim' ] ) {
		$is_first_interval   = $start_dt && $interval_start_dt && $interval_start_dt <= $start_dt;
		$is_last_interval    = $end_dt && $interval_end_dt && $interval_end_dt >= $end_dt;
		$ordered_events      = bookacti_sort_events_array_by_dates( $booking_system_data[ 'events' ] );
		$ordered_events_keys = array_keys( $ordered_events );
		$last_key            = end( $ordered_events_keys );
		$first_key           = reset( $ordered_events_keys );
		$first_event_dt      = ! empty( $ordered_events[ $first_key ][ 'start' ] ) ? new DateTime( $ordered_events[ $first_key ][ 'start' ] ) : null;
		$last_event_dt       = ! empty( $ordered_events[ $last_key ][ 'start' ] ) ? new DateTime( $ordered_events[ $last_key ][ 'start' ] ) : null;
		
		if( $is_first_interval && $first_event_dt && $first_event_dt > $start_dt ) {
			$trimmed_period[ 'start' ] = $first_event_dt->format( 'Y-m-d' ) . ' 00:00:00';
		}
		
		if( $is_last_interval && $last_event_dt && $last_event_dt < $end_dt ) {
			$trimmed_period[ 'end' ] = $last_event_dt->format( 'Y-m-d' ) . ' 23:59:59';
		}
	}
	
	// Encrypt user_id
	$public_user_ids = array();
	if( ! empty( $atts[ 'user_id' ] ) ) {
		foreach( $atts[ 'user_id' ] as $user_id ) {
			if( $user_id && ( ( is_numeric( $user_id ) && strlen( (string) $user_id ) < 16 ) || is_email( $user_id ) ) ) { 
				$public_user_ids[] = bookacti_encrypt( $user_id );
			}
		}
	}
	
	// Let plugins define what data should be passed to JS
	$public_booking_system_data = apply_filters( 'bookacti_public_booking_system_data', array_merge( $booking_system_data, array( 'user_id' => $public_user_ids ) ), $atts );
	
	bookacti_send_json( array( 
		'status'              => 'success', 
		'booking_system_data' => $public_booking_system_data,
		'trimmed_period'      => $trimmed_period
	), 'get_booking_system_data_by_interval' );
}
add_action( 'wp_ajax_bookactiGetBookingSystemDataByInterval', 'bookacti_controller_get_booking_system_data_by_interval' );
add_action( 'wp_ajax_nopriv_bookactiGetBookingSystemDataByInterval', 'bookacti_controller_get_booking_system_data_by_interval' );


/**
 * Reload booking system with new attributes via AJAX
 * @since 1.1.0
 * @version 1.20.0
 */
function bookacti_controller_reload_booking_system() {
	$form_id           = isset( $_POST[ 'form_id' ] ) ? intval( $_POST[ 'form_id' ] ) : 0;
	$booking_system_id = isset( $_POST[ 'booking_system_id' ] ) ? sanitize_title_with_dashes( $_POST[ 'booking_system_id' ] ) : '';
	
	$atts = array();
	
	// Get booking system attributes by form ID
	if( $form_id ) {
		$form = $form_id ? bookacti_get_form_data( $form_id ) : array();
		if( $form && ! empty( $form[ 'active' ] ) && $form[ 'status' ] === 'publish' ) {
			$field = bookacti_get_form_field_data_by_name( $form_id, 'calendar' );
			if( $field ) {
				$field[ 'id' ]    = $booking_system_id;
				$field[ 'class' ] = '';
				$atts             = bookacti_get_calendar_field_booking_system_attributes( $field );
				
				if( isset( $_POST[ 'picked_events' ] ) ) {
					$picked_events_raw       = is_array( $_POST[ 'picked_events' ] ) ? $_POST[ 'picked_events' ] : ( is_string( $_POST[ 'picked_events' ] ) ? bookacti_maybe_decode_json( stripslashes( $_POST[ 'picked_events' ] ), true ) : array() );
					$atts[ 'picked_events' ] = $picked_events_raw ? bookacti_format_picked_events( $picked_events_raw ) : array();
				}
			}
		}
	}
	
	// Allow to dynamically change booking system attributes on bookings page for priviledged user
	if( $booking_system_id === 'bookacti-booking-system-bookings-page' && ( current_user_can( 'bookacti_manage_bookings' ) || current_user_can( 'bookacti_edit_bookings' ) ) ) {
		$raw_atts = isset( $_POST[ 'attributes' ] ) ? ( is_array( $_POST[ 'attributes' ] ) ? $_POST[ 'attributes' ] : ( is_string( $_POST[ 'attributes' ] ) ? bookacti_maybe_decode_json( stripslashes( $_POST[ 'attributes' ] ), true ) : array() ) ) : array();
		
		if( $raw_atts ) {
			$calendars               = isset( $raw_atts[ 'calendars' ] ) && is_array( $raw_atts[ 'calendars' ] ) ? $raw_atts[ 'calendars' ] : array();
			$calendars               = array_values( array_unique( array_map( 'intval', array_filter( $calendars, 'is_numeric' ) ) ) );
			$available_template_ids  = array_keys( bookacti_fetch_templates() );
			$had_templates           = ! empty( $calendars );
			$allowed_templates       = array_values( array_intersect( $calendars, $available_template_ids ) );
			$calendars               = ! empty( $allowed_templates ) ? $allowed_templates : ( ! $had_templates && $available_template_ids ? $available_template_ids : array( 'none' ) );
			$raw_atts[ 'calendars' ] = $calendars;
			$raw_atts[ 'form_id' ]   = 0;
			$atts                    = bookacti_format_booking_system_attributes( $raw_atts );
		}
	}
	
	$atts = apply_filters( 'bookacti_ajax_booking_system_attributes', $atts, 'reload_booking_system' );
	
	if( ! $atts ) {
		bookacti_send_json( array( 
			'status'  => 'failed', 
			'error'   => 'invalid_form_id', 
			'message' => esc_html__( 'Invalid form ID.', 'booking-activities' ) . ' ' . esc_html__( 'Please reload the page and try again.', 'booking-activities' )
		), 'reload_booking_system' );
	}
	
	$atts[ 'auto_load' ] = 1;
	$booking_system_data = bookacti_get_booking_system_data( $atts );
	
	// Get HTML elements used by the booking method
	$booking_system_html = bookacti_get_booking_method_html( $booking_system_data[ 'method' ], $booking_system_data );
	
	// Encrypt user_id
	$public_user_ids = array();
	if( ! empty( $atts[ 'user_id' ] ) ) {
		foreach( $atts[ 'user_id' ] as $user_id ) {
			if( $user_id && ( ( is_numeric( $user_id ) && strlen( (string) $user_id ) < 16 ) || is_email( $user_id ) ) ) { 
				$public_user_ids[] = bookacti_encrypt( $user_id );
			}
		}
	}
	
	// Let plugins define what data should be passed to JS
	$public_booking_system_data = apply_filters( 'bookacti_public_booking_system_data', array_merge( $booking_system_data, array( 'user_id' => $public_user_ids ) ), $atts );
	
	bookacti_send_json( array( 
		'status'              => 'success', 
		'booking_system_html' => $booking_system_html, 
		'booking_system_data' => $public_booking_system_data
	), 'reload_booking_system' );
}
add_action( 'wp_ajax_bookactiReloadBookingSystem', 'bookacti_controller_reload_booking_system' );
add_action( 'wp_ajax_nopriv_bookactiReloadBookingSystem', 'bookacti_controller_reload_booking_system' );


/**
 * AJAX Controller - Get booking numbers for a given template and / or event
 * @version 1.12.0
 */
function bookacti_controller_get_booking_numbers() {
	$template_ids  = isset( $_POST[ 'template_ids' ] ) ? bookacti_ids_to_array( $_POST[ 'template_ids' ] ) : array();
	$groups_data   = isset( $_POST[ 'groups_data' ] ) && is_array( $_POST[ 'groups_data' ] ) ? $_POST[ 'groups_data' ] : array();
	$groups_events = isset( $_POST[ 'groups_events' ] ) && is_array( $_POST[ 'groups_events' ] ) ? $_POST[ 'groups_events' ] : array();
	$groups        = array( 'data' => $groups_data, 'groups' => $groups_events );
	
	$bookings_nb_per_event = bookacti_get_number_of_bookings_per_event( array( 'templates' => $template_ids ) );
	if( ! $bookings_nb_per_event ) { bookacti_send_json( array( 'status' => 'no_bookings' ), 'get_booking_numbers' ); }
	
	$bookings_nb_per_group = bookacti_get_number_of_bookings_per_group_of_events( $groups );
	
	bookacti_send_json( array( 'status' => 'success', 'bookings' => $bookings_nb_per_event, 'groups_bookings' => $bookings_nb_per_group ), 'get_booking_numbers' );
}
add_action( 'wp_ajax_bookactiGetBookingNumbers', 'bookacti_controller_get_booking_numbers' );
add_action( 'wp_ajax_nopriv_bookactiGetBookingNumbers', 'bookacti_controller_get_booking_numbers' );