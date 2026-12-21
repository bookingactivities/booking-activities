<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) { exit; }

/***** BOOKING SYSTEM *****/

/**
 * Get a booking system based on given parameters
 * @version 1.19.8
 * @param array $atts (see bookacti_format_booking_system_attributes())
 * @return string
 */
function bookacti_get_booking_system( $atts ) {
	// Get booking system data
	$booking_system_data = bookacti_get_booking_system_data( $atts );
	
	ob_start();
	
	do_action( 'bookacti_before_booking_system_container', $atts, $booking_system_data );
	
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
	?>

	<div class='bookacti-booking-system-container' id='<?php echo esc_attr( $booking_system_data[ 'id' ] . '-container' ); ?>'>
		<script>
			// Compatibility with Optimization plugins
			if( typeof bookacti === 'undefined' ) { var bookacti = { booking_system:[] }; }
			bookacti.booking_system[ '<?php echo esc_attr( $booking_system_data[ 'id' ] ); ?>' ] = <?php echo json_encode( $public_booking_system_data ); ?>;
		</script>
				
		<div class='bookacti-booking-system-inputs'>
			<?php 
				$i = 0;
				foreach( $booking_system_data[ 'picked_events' ] as $picked_event ) {
				?>
					<input type='hidden' name='selected_events[<?php echo esc_attr( $i ); ?>][group_id]' value='<?php echo esc_attr( $picked_event[ 'group_id' ] ); ?>'/>
					<input type='hidden' name='selected_events[<?php echo esc_attr( $i ); ?>][group_date]' value='<?php echo esc_attr( $picked_event[ 'group_date' ] ); ?>'/>
					<input type='hidden' name='selected_events[<?php echo esc_attr( $i ); ?>][id]' value='<?php echo esc_attr( $picked_event[ 'id' ] ); ?>'/>
					<input type='hidden' name='selected_events[<?php echo esc_attr( $i ); ?>][start]' value='<?php echo esc_attr( $picked_event[ 'start' ] ); ?>'/>
					<input type='hidden' name='selected_events[<?php echo esc_attr( $i ); ?>][end]' value='<?php echo esc_attr( $picked_event[ 'end' ] ); ?>'/>
				<?php
					++$i;
				}
				do_action( 'bookacti_booking_system_inputs', $atts, $booking_system_data );
			?>
		</div>
		
		<?php do_action( 'bookacti_booking_system_container_before', $atts, $booking_system_data ); ?>
		
		<div id='<?php echo esc_attr( $booking_system_data[ 'id' ] ); ?>' class='bookacti-booking-system <?php echo esc_attr( $booking_system_data[ 'class' ] ); ?>'>
			<?php echo bookacti_get_booking_method_html( $booking_system_data[ 'method' ], $booking_system_data ); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */
			if( $booking_system_data[ 'auto_load' ] ) { echo bookacti_get_loading_html(); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ } ?>
		</div>
		
		<?php do_action( 'bookacti_after_booking_system', $atts, $booking_system_data ); ?>
		
		<div class='bookacti-picked-events' style='display:none;'>
			<div class='bookacti-picked-events-list-title'></div>
			<ul class='bookacti-picked-events-list bookacti-custom-scrollbar'>
				<?php do_action( 'bookacti_picked_events_list', $atts, $booking_system_data ); ?>
			</ul>
		</div>
		
		<div class='bookacti-notices' style='display:none;'>
			<?php do_action( 'bookacti_booking_system_errors', $atts, $booking_system_data ); ?>
		</div>
		
		<div class='bookacti-tooltips-container'>
			<?php do_action( 'bookacti_tooltips_container', $atts, $booking_system_data ); ?>
		</div>
		
		<?php do_action( 'bookacti_booking_system_container_after', $atts, $booking_system_data ); ?>
	</div>
	<div id='<?php echo esc_attr( $atts[ 'id' ] . '-dialogs' ); ?>' class='bookacti-booking-system-dialogs'>
		<?php
			bookacti_display_booking_system_dialogs( $booking_system_data[ 'id' ] );
		?>
	</div>
	<?php
	do_action( 'bookacti_after_booking_system_container', $atts, $booking_system_data );
	
	return ob_get_clean();
}


/**
 * Get booking system data
 * @since 1.7.4
 * @version 1.20.0
 * @param array $atts (see bookacti_format_booking_system_attributes())
 * @return array
 */
function bookacti_get_booking_system_data( $atts ) {
	// Get current time
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$now_dt   = new DateTime( 'now', $timezone );
	$now      = $now_dt->format( 'Y-m-d H:i:s' );
	
	$booking_system_data = array_merge( array(
		'events'                => array(),
		'events_data'           => array(),
		'events_interval'       => array( 'start' => $now, 'end' => $now ),
		'events_min_interval'   => array(),
		'bookings'              => array(),
		'groups_bookings'       => array(),
		'booking_lists'         => array(),
		'activities_data'       => array(),
		'groups_events'         => array(),
		'groups_data'           => array(),
		'group_categories_data' => array(),
		'no_events'             => 0
	), $atts );
	
	// Get the availability period
	if( $atts[ 'auto_load' ] && ! $atts[ 'custom_dataset' ] ) {
		$display_period                 = bookacti_get_booking_system_display_period( $booking_system_data );
		$booking_system_data[ 'start' ] = $display_period[ 'start' ];
		$booking_system_data[ 'end' ]   = $display_period[ 'end' ];
		
		// Check if the display period starts before it ends
		$is_valid_display_period = true;
		$start_dt = $booking_system_data[ 'start' ] ? new DateTime( $booking_system_data[ 'start' ], $timezone ) : '';
		$end_dt   = $booking_system_data[ 'end' ] ? new DateTime( $booking_system_data[ 'end' ], $timezone ) : '';
		if( ( $start_dt && $end_dt && $start_dt >= $end_dt )
		||  ( $booking_system_data[ 'trim' ] && $booking_system_data[ 'start' ] === $booking_system_data[ 'end' ] ) ) { 
			$is_valid_display_period = false;
		}
		
		// Get the interval of events to retrieve
		$events_interval = array();
		if( $is_valid_display_period ) {
			$min_interval = ! empty( $booking_system_data[ 'events_min_interval' ][ 'start' ] ) && ! empty( $booking_system_data[ 'events_min_interval' ][ 'end' ] ) ? array( 
				'start' => $booking_system_data[ 'events_min_interval' ][ 'start' ], 
				'end'   => $booking_system_data[ 'events_min_interval' ][ 'end' ]
			) : array();
			
			$events_interval = bookacti_get_new_interval_of_events( $display_period, $min_interval, false, $atts[ 'past_events' ] );
		}
		
		// If the event interval is empty, the calendar is empty, so do not retrieve any data
		if( ! $events_interval ) {
			$booking_system_data[ 'no_events' ] = 1;
			$booking_system_data[ 'start' ] = $booking_system_data[ 'end' ] = $now;
		}
		
		// Events related data
		if( ! $booking_system_data[ 'no_events' ] ) {
			$user_ids        = $atts[ 'bookings_only' ] && $atts[ 'user_id' ] ? $atts[ 'user_id' ] : array();
			$status          = $atts[ 'bookings_only' ] ? $atts[ 'status' ] : array();
			$categories_data = array();
			$groups          = array( 'groups' => array(), 'data' => array() );
			$events          = array( 'events' => array(), 'data' => array() );
			$booking_lists   = array();
			
			// Check if we should get events that have started before interval start 
			$get_interval_started_events = $get_interval_started_groups = 0;
			$started_groups_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_groups_bookable' );
			if( ! $atts[ 'past_events' ] && $events_interval[ 'start' ] ) {
				$started_events_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_events_bookable' );
				$event_interval_start_dt = new DateTime( $events_interval[ 'start' ], $timezone );
				$abs_start_dt            = ! empty( $booking_system_data[ 'availability_period' ][ 'start' ] ) ? new DateTime( $booking_system_data[ 'availability_period' ][ 'start' ], $timezone ) : false;
				if( $event_interval_start_dt && ( $event_interval_start_dt <= $now_dt || ( $abs_start_dt && $event_interval_start_dt <= $abs_start_dt ) ) ) {
					$get_interval_started_groups = 1;
					$get_interval_started_events = $atts[ 'groups_only' ] || $started_events_bookable ? 1 : 0;
				}
			}
			
			// Get groups and group categories
			if( ! in_array( 'none', $atts[ 'group_categories' ], true ) ) {
				$groups          = bookacti_get_groups_of_events( array( 'templates' => $atts[ 'calendars' ], 'group_categories' => $atts[ 'group_categories' ], 'interval' => $events_interval, 'past_events' => $atts[ 'past_events' ], 'interval_started' => 1, 'started_groups' => 1 ) );
				$categories_data = bookacti_get_group_categories( array( 'templates' => $atts[ 'calendars' ], 'group_categories' => $atts[ 'group_categories' ] ) );
			}
			
			// Prepare event filters
			$event_filters = apply_filters( 'bookacti_booking_system_event_filters', array( 
				'templates'        => $atts[ 'calendars' ], 
				'activities'       => $atts[ 'activities' ], 
				'group_categories' => $atts[ 'group_categories' ], 
				'past_events'      => $atts[ 'past_events' ], 
				'interval'         => $events_interval,
				'interval_started' => $get_interval_started_events,
				'status'           => $status, 
				'users'            => $user_ids,
				'groups_only'      => $atts[ 'groups_only' ]
			), $atts );
			
			// Get events
			$started_grouped_events = array();
			if( $atts[ 'bookings_only' ] ) {
				$events = bookacti_fetch_booked_events( $event_filters );
				
				// Get started grouped events
				if( $get_interval_started_groups && ! in_array( 'none', $event_filters[ 'group_categories' ], true ) && empty( $event_filters[ 'interval_started' ] ) && ! empty( $event_filters[ 'interval' ][ 'start' ] ) ) {
					$started_grouped_events = bookacti_fetch_booked_events( array_merge( $event_filters, array( 'groups_only' => 1, 'interval' => array( 'start' => $event_filters[ 'interval' ][ 'start' ], 'end' => $event_filters[ 'interval' ][ 'start' ] ), 'interval_started' => 1 ) ) );
				}
				
			} else if( $atts[ 'groups_only' ] ) {
				$events = bookacti_fetch_events_of_group_of_events_occurrences( $groups, $event_filters );
				
			} else {
				$events = bookacti_fetch_events( $event_filters );
				
				// Get started grouped events
				if( $get_interval_started_groups && $groups && empty( $event_filters[ 'interval_started' ] ) && ! empty( $event_filters[ 'interval' ][ 'start' ] ) ) {
					$started_grouped_events = bookacti_fetch_events_of_group_of_events_occurrences( $groups, array_merge( $event_filters, array( 'interval' => array( 'start' => $event_filters[ 'interval' ][ 'start' ], 'end' => $event_filters[ 'interval' ][ 'start' ] ), 'interval_started' => 1 ) ) );
				}
			}
			
			// Merge started grouped events with single events
			if( ! empty( $started_grouped_events[ 'events' ] ) ) {
				// Merge event data
				$events[ 'data' ] += $started_grouped_events[ 'data' ];
				
				// Merge events if they do not already exist
				foreach( $started_grouped_events[ 'events' ] as $started_grouped_event ) {
					$started_grouped_event_uid = $started_grouped_event[ 'id' ] . '_' . $started_grouped_event[ 'start' ];
					
					// Find the group this event is part of and check its started_groups_bookable option value
					$started_grouped_event_bookable = -1;
					$categories_checked = array();
					foreach( $groups[ 'groups' ] as $group_id => $group_occurrences ) {
						// The event might be included in multiple groups, at least one of them must allow started_groups_bookable
						if( $started_grouped_event_bookable > 0 ) { break; }
						
						// The started_groups_bookable option has the same value for all groups of the same category
						$category_id = isset( $groups[ 'data' ][ $group_id ][ 'category_id' ] ) ? intval( $groups[ 'data' ][ $group_id ][ 'category_id' ] ) : 0;
						if( $category_id && in_array( $category_id, $categories_checked, true ) ) { continue; }
						
						$occurence_found = false;
						foreach( $group_occurrences as $group_date => $group_events ) {
							foreach( $group_events as $group_event ) {
								$group_event_ui = $group_event[ 'id' ] . '_' . $group_event[ 'start' ];
								if( $group_event_ui !== $started_grouped_event_uid ) { continue; }
								
								if( isset( $groups[ 'data' ][ $group_id ][ 'settings' ][ 'started_groups_bookable' ] ) ) {
									$started_grouped_event_bookable = $groups[ 'data' ][ $group_id ][ 'settings' ][ 'started_groups_bookable' ];
								}
								
								$occurence_found = true;
								if( $category_id ) { $categories_checked[] = $category_id; }
								break;
							}
							if( $occurence_found ) { break; }
						}
					}
					
					// Check if started group is bookable
					if( $started_grouped_event_bookable < 0 ) {
						$started_grouped_event_bookable = $started_groups_bookable;
					}
					if( ! $started_grouped_event_bookable ) { continue; }
					
					// Check if the event already exists
					$already_exists = false;
					foreach( $events[ 'events' ] as $event ) {
						$event_uid = $event[ 'id' ] . '_' . $event[ 'start' ];
						if( $started_grouped_event_uid === $event_uid ) {
							$already_exists = true;
							break;
						}
					}
					if( $already_exists ) { continue; }

					$events[ 'events' ][] = $started_grouped_event;
				}
			}
			
			// Remove events on days off
			$events_removed = false;
			$remaining_events_ids = array();
			if( $atts[ 'days_off' ] ) {
				$events_from    = isset( $display_period[ 'start_first' ] ) ? $display_period[ 'start_first' ] : ( isset( $display_period[ 'start' ] ) ? $display_period[ 'start' ] : $events_interval[ 'start' ] );
				$events_to      = isset( $display_period[ 'end_last' ] ) ? $display_period[ 'end_last' ] : ( isset( $display_period[ 'end' ] ) ? $display_period[ 'end' ] : $events_interval[ 'end' ] );
				$events_from_dt = new DateTime( $events_from, $timezone );
				$events_to_dt   = new DateTime( $events_to, $timezone );
				$started_days_off_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_days_off_bookable' );
				
				foreach( $atts[ 'days_off' ] as $off_period ) {
					$off_from_dt = new DateTime( $off_period[ 'from' ] . ' 00:00:00', $timezone );
					$off_to_dt   = new DateTime( $off_period[ 'to' ] . ' 23:59:59', $timezone );
					if( $off_from_dt > $events_to_dt || $off_to_dt < $events_from_dt ) { continue; }

					foreach( $events[ 'events' ] as $i => $event ) {
						$event_start_dt = new DateTime( $event[ 'start' ], $timezone );
						$event_end_dt   = new DateTime( $event[ 'end' ], $timezone );
						if( ( $event_start_dt >= $off_from_dt && $event_start_dt <= $off_to_dt )
						||  ( ! $started_days_off_bookable && $event_start_dt < $off_from_dt && $event_end_dt > $off_from_dt ) ) {
							unset( $events[ 'events' ][ $i ] );
							$events_removed = true;
						} else { $remaining_events_ids[] = $event[ 'id' ]; }
					}
				}
			}

			// Keep only the first event per group
			if( $atts[ 'groups_first_event_only' ] && ! empty( $groups[ 'groups' ] ) ) {
				$events_uid_to_keep   = array();
				$events_uid_to_remove = array();
				foreach( $groups[ 'groups' ] as $group_id => $group_occurrences ) {
					foreach( $group_occurrences as $group_date => $group_events ) {
						foreach( $group_events as $i => $group_event ) {
							$event_uid = $group_event[ 'id' ] . '_' . $group_event[ 'start' ];
							if( $i === 0 ) { $events_uid_to_keep[] = $event_uid; }
							else { $events_uid_to_remove[] = $event_uid; }
						}
					}
				}
				$events_uid_to_remove = array_diff( $events_uid_to_remove, $events_uid_to_keep );
				if( $events_uid_to_remove ) {
					foreach( $events[ 'events' ] as $i => $event ) {
						$event_uid = $event[ 'id' ] . '_' . $event[ 'start' ];
						if( in_array( $event_uid, $events_uid_to_remove, true ) ) {
							unset( $events[ 'events' ][ $i ] );
							$events_removed = true;
						} else { $remaining_events_ids[] = $event[ 'id' ]; }
					}
				}
			}
			
			// Remove useless event data and make sure events array is not associative
			if( $events_removed ) {
				$events[ 'data' ]   = array_intersect_key( $events[ 'data' ], array_flip( $remaining_events_ids ) );
				$events[ 'events' ] = array_values( $events[ 'events' ] );
				
				if( ! $events[ 'events' ] ) {
					$booking_system_data[ 'no_events' ] = 1;
				}
			}
			
			// Trim the availability period
			if( $booking_system_data[ 'trim' ] && $events[ 'events' ] ) {
				$interval_start_dt    = new DateTime( $events_interval[ 'start' ], $timezone );
				$interval_end_dt      = new DateTime( $events_interval[ 'end' ], $timezone );
				$is_first_interval    = $start_dt && $interval_start_dt <= $start_dt;
				$is_last_interval     = $end_dt && $interval_end_dt >= $end_dt;
				
				$events_by_start_date = bookacti_sort_events_array_by_dates( $events[ 'events' ] );
				$events_by_end_date   = bookacti_sort_events_array_by_dates( $events[ 'events' ], true, true );
				$first_event_dt       = ! empty( $events_by_start_date[ 0 ][ 'start' ] ) ? new DateTime( $events_by_start_date[ 0 ][ 'start' ], $timezone ) : null;
				$last_event_dt        = ! empty( $events_by_end_date[ 0 ][ 'end' ] ) ? new DateTime( $events_by_end_date[ 0 ][ 'end' ], $timezone ) : null;
				
				if( $is_first_interval && $first_event_dt && $first_event_dt > $start_dt ) {
					$booking_system_data[ 'start' ] = $first_event_dt->format( 'Y-m-d H:i:s' );
				}
				
				if( $is_last_interval && $last_event_dt && $last_event_dt < $end_dt ) {
					$booking_system_data[ 'end' ] = $last_event_dt->format( 'Y-m-d H:i:s' );
				}
			}
			
			// Get the booking list for each events
			if( $atts[ 'tooltip_booking_list' ] && $events[ 'events' ] && $events[ 'data' ] ) {
				$booking_filters = array(
					'from'                    => $events_interval[ 'start' ],
					'to'                      => $events_interval[ 'end' ],
					'in__event_id'            => array_keys( $events[ 'data' ] ),
					'display_private_columns' => $atts[ 'id' ] === 'bookacti-booking-system-bookings-page' && ( current_user_can( 'bookacti_manage_bookings' ) || current_user_can( 'bookacti_edit_bookings' ) )
				);
				if( $atts[ 'bookings_only' ] ) {
					$booking_filters[ 'status' ]      = $atts[ 'status' ];
					$booking_filters[ 'in__user_id' ] = $user_ids;
				}
				
				$booking_filters = apply_filters( 'bookacti_booking_system_tooltip_booking_list_filters', $booking_filters, $atts );
				$booking_lists   = bookacti_get_events_booking_lists( $booking_filters, $atts[ 'tooltip_booking_list_columns' ], $atts );
			}
			
			$bookings_nb_filters = apply_filters( 'bookacti_booking_system_number_of_bookings_filters', array( 'status' => $status, 'users' => $user_ids ), $atts );
			
			$booking_system_data[ 'events' ]                = $events[ 'events' ] ? $events[ 'events' ] : array();
			$booking_system_data[ 'events_data' ]           = $events[ 'data' ] ? $events[ 'data' ] : array();
			$booking_system_data[ 'events_interval' ]       = $events_interval;
			$booking_system_data[ 'bookings' ]              = bookacti_get_number_of_bookings_per_event( array_merge( array( 'templates' => $atts[ 'calendars' ], 'events' => array_keys( $events[ 'data' ] ), 'interval' => $events_interval, 'interval_started' => $event_filters[ 'interval_started' ] || $get_interval_started_groups ), $bookings_nb_filters ) );
			$booking_system_data[ 'groups_bookings' ]       = bookacti_get_number_of_bookings_per_group_of_events( $groups, $bookings_nb_filters );
			$booking_system_data[ 'booking_lists' ]         = $booking_lists;
			$booking_system_data[ 'activities_data' ]       = bookacti_get_activities_by_template( $atts[ 'calendars' ], true );
			$booking_system_data[ 'groups_events' ]         = $groups[ 'groups' ];
			$booking_system_data[ 'groups_data' ]           = $groups[ 'data' ];
			$booking_system_data[ 'group_categories_data' ] = $categories_data;
		}
	}
	
	// Sanitize picked events
	if( $booking_system_data[ 'picked_events' ] && ! $atts[ 'custom_dataset' ] ) {
		$default_picked_event = array(
			'group_id'    => 0,
			'group_date'  => '',
			'id'          => 0,
			'start'       => '',
			'end'         => '',
			'title'       => '',
			'activity_id' => 0
		);
		
		foreach( $booking_system_data[ 'picked_events' ] as $i => $picked_event ) {
			// Title
			if( $picked_event[ 'group_id' ] ) {
				$picked_event[ 'title' ] = ! empty( $booking_system_data[ 'groups_data' ][ $picked_event[ 'group_id' ] ][ 'title' ] ) ? $booking_system_data[ 'groups_data' ][ $picked_event[ 'group_id' ] ][ 'title' ] : esc_html__( 'Group of events', 'booking-activities' );
			} else if( $picked_event[ 'id' ] ) {
				$picked_event[ 'title' ] = ! empty( $booking_system_data[ 'events_data' ][ $picked_event[ 'id' ] ][ 'title' ] ) ? $booking_system_data[ 'events_data' ][ $picked_event[ 'id' ] ][ 'title' ] : esc_html__( 'Event', 'booking-activities' );
			}
			
			// Activity id
			if( $picked_event[ 'id' ] ) {
				$picked_event[ 'activity_id' ] = ! empty( $booking_system_data[ 'events_data' ][ $picked_event[ 'id' ] ][ 'activity_id' ] ) ? intval( $booking_system_data[ 'events_data' ][ $picked_event[ 'id' ] ][ 'activity_id' ] ) : 0;
			}
			
			$booking_system_data[ 'picked_events' ][ $i ] = wp_parse_args( $picked_event, $default_picked_event );
		}
	}
	
	return apply_filters( 'bookacti_booking_system_data', $booking_system_data, $atts );
}


/**
 * Display booking system dialogs
 * @since 1.5.0
 * @version 1.19.8
 * @param string $booking_system_id
 */
function bookacti_display_booking_system_dialogs( $booking_system_id ) {
?>
	<!-- Choose a group of events -->
	<div id='<?php echo esc_attr( $booking_system_id . '-choose-group-of-events-dialog' ); ?>' 
		 data-booking-system-id='<?php echo esc_attr( $booking_system_id ); ?>' 
		 class='bookacti-backend-dialog bookacti-choose-group-of-events-dialog bookacti-booking-system-dialog' 
		 title='<?php echo esc_attr( bookacti_get_message( 'choose_group_dialog_title' ) ); ?>' 
		 style='display:none;'>
		<?php echo wp_kses_post( bookacti_get_message( 'choose_group_dialog_content' ) ); ?>
		<div id='<?php echo esc_attr( $booking_system_id . '-groups-of-events-list' ); ?>' class='bookacti-groups-of-events-list'></div>
	</div>

	<?php do_action( 'bookacti_display_booking_system_dialogs', $booking_system_id );
}


/**
 * Get available booking methods
 * @version 1.7.18
 * @return string
 */
function bookacti_get_available_booking_methods(){
	$available_booking_methods = array(
		'calendar' => esc_html__( 'Calendar', 'booking-activities' )
	);
	return apply_filters( 'bookacti_available_booking_methods', $available_booking_methods );
}


/**
 * Get booking method HTML
 * @since 1.1.0
 * @version 1.12.4
 * @param string $method
 * @param array $booking_system_data
 * @return string $html_elements
 */
function bookacti_get_booking_method_html( $method, $booking_system_data = array() ) {
	$html = '';
	$available_booking_methods = bookacti_get_available_booking_methods();
	
	// Feedback when no events are to be displayed
	if( ! empty( $booking_system_data[ 'no_events' ] ) ) {
		$html = '<div class="bookacti-no-events">' . bookacti_get_message( 'no_events' ) . '</div>';
	}
	else if( $method === 'calendar' || ! in_array( $method, array_keys( $available_booking_methods ), true ) ) {
		$html = bookacti_get_calendar_html( $booking_system_data );
	}
	
	return apply_filters( 'bookacti_get_booking_method_html', $html, $method, $booking_system_data );
}


/**
 * Retrieve Calendar booking system HTML to include in the booking system
 * @since 1.8.0 (was bookacti_retrieve_calendar_elements)
 * @version 1.19.8
 * @param array $booking_system_data
 * @return string
 */
function bookacti_get_calendar_html( $booking_system_data = array() ) {
	$hide_calendar = in_array( 'preselected_event', $booking_system_data[ 'hide_calendar' ], true ) && $booking_system_data[ 'picked_events' ];
	
	ob_start();
	?>
		<div class='bookacti-calendar-title bookacti-booking-system-title <?php if( $hide_calendar ) { echo 'bookacti-hidden-field'; } ?>'>
			<?php echo wp_kses_post( bookacti_get_message( 'calendar_title' ) ); ?>
		</div>
		<div class='bookacti-calendar <?php if( $hide_calendar ) { echo 'bookacti-hidden-field'; } ?>'></div>
	<?php
	
	return apply_filters( 'bookacti_calendar_html', ob_get_clean(), $booking_system_data );
}


/**
 * Get default booking system attributes
 * @since 1.5.0
 * @version 1.17.1
 * @return array
 */
function bookacti_get_booking_system_default_attributes() {
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$now_dt   = new DateTime( 'now', $timezone );
	
	$default_atts = apply_filters( 'bookacti_booking_system_default_attributes', array(
		'id'                             => '',
		'class'                          => '',
		'hide_availability'              => 100,
		'hide_calendar'                  => array( 'none' ),
		'calendars'                      => array(),
		'activities'                     => array(),
		'group_categories'               => array( 'none' ),
		'groups_only'                    => 0,
		'groups_single_events'           => 0,
		'groups_first_event_only'        => 0,
		'multiple_bookings'              => 0,
		'bookings_only'                  => 0,
		'tooltip_booking_list'           => 0,
		'tooltip_booking_list_columns'   => array(),
		'status'                         => array(),
		'user_id'                        => array(),
		'method'                         => 'calendar',
		'auto_load'                      => 0,
		'display_period'                 => array( 'start' => $now_dt->format( 'Y-m-d H:i:s' ), 'end' => '' ),
		'availability_period'            => array( 'start' => $now_dt->format( 'Y-m-d H:i:s' ), 'end' => '' ),
		'start'                          => $now_dt->format( 'Y-m-d H:i:s' ),
		'end'                            => '',
		'trim'                           => 1,
		'out_of_period_events'           => 0,
		'past_events'                    => 0,
		'past_events_bookable'           => 0,
		'use_global_days_off'            => -1,
		'days_off'                       => array(),
		'check_roles'                    => 1,
		'picked_events'                  => array(),
		'form_id'                        => 0,
		'form_action'                    => 'default',
		'when_perform_form_action'       => 'on_submit',
		'select_first_event'             => 0,
		'redirect_url_by_activity'       => array(),
		'redirect_url_by_group_category' => array(),
		'display_data'                   => bookacti_get_booking_system_default_display_data(),
		'context'                        => '',
		'custom_dataset'                 => ''
	));
	
	return $default_atts;
}


/**
 * Format booking system attributes
 * @version 1.19.9
 * @param array $raw_atts 
 * @return array
 */
function bookacti_format_booking_system_attributes( $raw_atts = array() ) {
	// Set default value
	$defaults = bookacti_get_booking_system_default_attributes();
	
	// Make sure that all attributes are set (use default if not)
	$atts = array();
	foreach( $defaults as $name => $default ) {
		$atts[ $name ] = isset( $raw_atts[ $name ] ) ? $raw_atts[ $name ] : $default;
	}
	
	$formatted_atts = $defaults;
	
	// Sanitize form id
	$formatted_atts[ 'form_id' ] = is_numeric( $atts[ 'form_id' ] ) ? intval( $atts[ 'form_id' ] ) : 0;	
	
	// Sanitize booleans
	$booleans_to_check = array( 'multiple_bookings', 'bookings_only', 'tooltip_booking_list', 'groups_only', 'groups_single_events', 'groups_first_event_only', 'auto_load', 'trim', 'out_of_period_events', 'past_events', 'past_events_bookable', 'select_first_event', 'check_roles' );
	foreach( $booleans_to_check as $key ) {
		$formatted_atts[ $key ] = in_array( $atts[ $key ], array( 1, '1', true, 'true', 'yes', 'ok' ), true ) ? 1 : 0;
	}
	
	// Calendars
	$calendars = is_numeric( $atts[ 'calendars' ] ) ? array( $atts[ 'calendars' ] ) : $atts[ 'calendars' ];
	if( ! is_array( $atts[ 'calendars' ] ) || in_array( $atts[ 'calendars' ], array( false, 'none', 'false', 'no' ), true ) ) { 
		$calendars = array( 'none' );
	}
	
	// Activities
	$activities = is_numeric( $atts[ 'activities' ] ) ? array( $atts[ 'activities' ] ) : $atts[ 'activities' ];
	if( in_array( $atts[ 'activities' ], array( true, 'all', 'true', 'yes', 'ok' ), true ) ) {
		$activities = array();
	} else if( ! is_array( $atts[ 'activities' ] ) || in_array( $atts[ 'activities' ], array( false, 'none', 'false', 'no' ), true ) ) { 
		$activities = array( 'none' );
	}
	
	// Group categories
	$group_categories = is_numeric( $atts[ 'group_categories' ] ) ? array( $atts[ 'group_categories' ] ) : $atts[ 'group_categories' ];
	if( in_array( $atts[ 'group_categories' ], array( true, 'all', 'true', 'yes', 'ok' ), true ) ) {
		$group_categories = array();
	} else if( ! is_array( $atts[ 'group_categories' ] ) || in_array( $atts[ 'group_categories' ], array( false, 'none', 'false', 'no' ), true ) ) { 
		$group_categories = array( 'none' );
	}
	
	// Check if the desired templates are active and allowed
	if( ! in_array( 'none', $calendars, true ) ) {
		$form                   = $formatted_atts[ 'form_id' ] ? bookacti_get_form_data( $formatted_atts[ 'form_id' ] ) : array();
		$manager_id             = ! empty( $form[ 'user_id' ] ) ? intval( $form[ 'user_id' ] ) : 0;
		$calendars              = array_values( array_unique( array_map( 'intval', array_filter( $calendars, 'is_numeric' ) ) ) );
		$available_template_ids = array_keys( bookacti_fetch_templates( array(), $manager_id ) );
		$had_templates          = ! empty( $calendars );
		$allowed_templates      = array_values( array_intersect( $calendars, $available_template_ids ) );
		$calendars              = ! empty( $allowed_templates ) ? $allowed_templates : ( ! $had_templates && $available_template_ids ? $available_template_ids : array( 'none' ) );
	}
	$formatted_atts[ 'calendars' ] = $calendars;
	
	// If there are no calendars, disable activities and group categories too
	if( in_array( 'none', $formatted_atts[ 'calendars' ], true ) ) {
		$activities = $group_categories = array( 'none' );
	}
	
	// Check if desired activities are active and allowed according to current user role
	if( ! in_array( 'none', $activities, true ) ) { 
		$activities             = array_values( array_unique( array_map( 'intval', array_filter( $activities, 'is_numeric' ) ) ) );
		$available_activity_ids = bookacti_get_activity_ids_by_template( $formatted_atts[ 'calendars' ], true, $formatted_atts[ 'check_roles' ] );
		$allowed_activities     = array_values( array_intersect( $activities, array_map( 'intval', $available_activity_ids ) ) );
		$activities             = ! empty( $allowed_activities ) ? $allowed_activities : ( empty( $activities ) && $available_activity_ids ? $available_activity_ids : array( 'none' ) );
	}
	$formatted_atts[ 'activities' ] = $activities;
	
	// Check if desired group categories exist and are allowed according to current user role
	if( ! in_array( 'none', $group_categories, true ) ) { 
		$available_category_ids   = bookacti_get_group_category_ids_by_template( $formatted_atts[ 'calendars' ], $formatted_atts[ 'check_roles' ] );
		$group_categories         = array_values( array_unique( array_map( 'intval', array_filter( $group_categories, 'is_numeric' ) ) ) );
		$had_group_categories     = ! empty( $group_categories );
		$allowed_group_categories = array_values( array_intersect( $group_categories, array_map( 'intval', $available_category_ids ) ) );
		$group_categories         = ! empty( $allowed_group_categories ) ? $allowed_group_categories : ( ! $had_group_categories && $available_category_ids ? $available_category_ids : array( 'none' ) );
	}
	$formatted_atts[ 'group_categories' ] = $group_categories;
	
	// Format Start and End
	$sanitized_start_date = bookacti_sanitize_date( $atts[ 'start' ] );
	$sanitized_end_date   = bookacti_sanitize_date( $atts[ 'end' ] );
	if( $sanitized_start_date ) { $atts[ 'start' ] = $sanitized_start_date . ' 00:00:00'; }
	if( $sanitized_end_date )   { $atts[ 'end' ]   = $sanitized_end_date . ' 23:59:59'; }
	
	$sanitized_start = bookacti_sanitize_datetime( $atts[ 'start' ] );
	$sanitized_end   = bookacti_sanitize_datetime( $atts[ 'end' ] );
	$formatted_atts[ 'start' ] = $atts[ 'past_events' ] && empty( $raw_atts[ 'start' ] ) ? '' : ( $sanitized_start ? $sanitized_start : $defaults[ 'start' ] );
	$formatted_atts[ 'end' ]   = $sanitized_end ? $sanitized_end : $defaults[ 'end' ];
	
	// Format availability period
	$sanitized_period_start = isset( $atts[ 'availability_period' ][ 'start' ] ) ? ( bookacti_sanitize_date( $atts[ 'availability_period' ][ 'start' ] ) ? bookacti_sanitize_date( $atts[ 'availability_period' ][ 'start' ] ) . ' 00:00:00' : bookacti_sanitize_datetime( $atts[ 'availability_period' ][ 'start' ] ) ) : '';
	$sanitized_period_end   = isset( $atts[ 'availability_period' ][ 'end' ] ) ? ( bookacti_sanitize_date( $atts[ 'availability_period' ][ 'end' ] ) ? bookacti_sanitize_date( $atts[ 'availability_period' ][ 'end' ] ) . ' 23:59:59' : bookacti_sanitize_datetime( $atts[ 'availability_period' ][ 'end' ] ) ) : '';
	$formatted_atts[ 'availability_period' ][ 'start' ] = $atts[ 'past_events' ] && empty( $raw_atts[ 'availability_period' ][ 'start' ] ) ? '' : ( $sanitized_period_start ? $sanitized_period_start : $defaults[ 'availability_period' ][ 'start' ] );
	$formatted_atts[ 'availability_period' ][ 'end' ]   = $sanitized_period_end ? $sanitized_period_end : $defaults[ 'availability_period' ][ 'end' ];
	
	// Format display period
	$sanitized_period_start = isset( $atts[ 'display_period' ][ 'start' ] ) ? ( bookacti_sanitize_date( $atts[ 'display_period' ][ 'start' ] ) ? bookacti_sanitize_date( $atts[ 'display_period' ][ 'start' ] ) . ' 00:00:00' : bookacti_sanitize_datetime( $atts[ 'display_period' ][ 'start' ] ) ) : '';
	$sanitized_period_end   = isset( $atts[ 'display_period' ][ 'end' ] ) ? ( bookacti_sanitize_date( $atts[ 'display_period' ][ 'end' ] ) ? bookacti_sanitize_date( $atts[ 'display_period' ][ 'end' ] ) . ' 23:59:59' : bookacti_sanitize_datetime( $atts[ 'display_period' ][ 'end' ] ) ) : '';
	$formatted_atts[ 'display_period' ][ 'start' ] = $atts[ 'past_events' ] && empty( $raw_atts[ 'display_period' ][ 'start' ] ) ? '' : ( $sanitized_period_start ? $sanitized_period_start : $defaults[ 'display_period' ][ 'start' ] );
	$formatted_atts[ 'display_period' ][ 'end' ]   = $sanitized_period_end ? $sanitized_period_end : $defaults[ 'display_period' ][ 'end' ];
	
	// Format Days off
	$days_off = $atts[ 'days_off' ];
	$formatted_atts[ 'use_global_days_off' ] = is_numeric( $atts[ 'use_global_days_off' ] ) ? max( min( intval( $atts[ 'use_global_days_off' ] ), 1 ), -1 ) : $defaults[ 'use_global_days_off' ];
	if( $formatted_atts[ 'use_global_days_off' ] > 0 ) {
		$days_off = bookacti_get_setting_value( 'bookacti_general_settings', 'days_off' );
	} else if( $formatted_atts[ 'use_global_days_off' ] < 0 ) {
		$days_off = array_merge( bookacti_get_setting_value( 'bookacti_general_settings', 'days_off' ), $days_off );
	}
	$formatted_atts[ 'days_off' ] = bookacti_sanitize_days_off( $days_off );
	
	// Format display data
	$formatted_atts[ 'display_data' ] = is_array( $atts[ 'display_data' ] ) ? bookacti_format_booking_system_display_data( $atts[ 'display_data' ] ) : $defaults[ 'display_data' ];
	
	// Check if desired booking method is registered
	$available_booking_methods  = array_keys( bookacti_get_available_booking_methods() );
	$method                     = esc_attr( $atts[ 'method' ] );
	$formatted_atts[ 'method' ] = in_array( $method, $available_booking_methods, true ) ? $method : ( in_array( $defaults[ 'method' ], $available_booking_methods, true ) ? $defaults[ 'method' ] : 'calendar' );
	
	// Make sure current user can see other users' bookings, otherwise, display their own bookings only
	if( ! current_user_can( 'bookacti_edit_bookings' ) ) {
		$atts[ 'user_id' ] = array( 'current' );
	}
	
	// Sanitize user id
	if( ! is_array( $atts[ 'user_id' ] ) ) { $atts[ 'user_id' ] = $atts[ 'user_id' ] ? array( $atts[ 'user_id' ] ) : array(); }
	foreach( $atts[ 'user_id' ] as $i => $user_id ) {
		$user_id = is_numeric( $user_id ) ? intval( $user_id ) : esc_attr( $user_id );
		if( $user_id === 'current' ) { $user_id = get_current_user_id(); }
		if( $user_id && ! is_email( $user_id ) && ( ! is_numeric( $user_id ) || ( is_numeric( $user_id ) && strlen( (string) $user_id ) >= 16 ) ) ) { 
			$decrypted = bookacti_decrypt( $user_id );
			if( $decrypted !== '' ) { $user_id = $decrypted; }
		}
		if( $user_id !== '' ) {
			$formatted_atts[ 'user_id' ][] = $user_id;
		}
	}
	
	// Sanitize booking status (check if desired status are registered)
	$status = bookacti_str_ids_to_array( $atts[ 'status' ] );
	$formatted_atts[ 'status' ] = is_array( $status ) && $status ? array_intersect( $status, array_keys( bookacti_get_booking_statuses() ) ) : array();
	
	// Check if desired columns are registered
	$formatted_atts[ 'tooltip_booking_list_columns' ] = is_array( $atts[ 'tooltip_booking_list_columns' ] ) && $atts[ 'tooltip_booking_list_columns' ] ? array_intersect( $atts[ 'tooltip_booking_list_columns' ], array_keys( bookacti_get_user_booking_list_columns_labels() ) ) : array();
	
	// Give a random id if not supplied
	// Prefix the ID with bookacti-booking-system-
	$formatted_atts[ 'id' ] = empty( $atts[ 'id' ] ) || ! is_string( $atts[ 'id' ] ) ? wp_rand() : ( substr( strval( $atts[ 'id' ] ), 0, 9 ) !== 'bookacti-' ? 'bookacti-booking-system-' . $atts[ 'id' ] : $atts[ 'id' ] );
	
	// Format classes
	$formatted_atts[ 'class' ] = is_string( $atts[ 'class' ] ) ? $atts[ 'class' ] : $defaults[ 'class' ];
	
	// Format the threshold to hide events availability
	$formatted_atts[ 'hide_availability' ] = is_numeric( $atts[ 'hide_availability' ] ) ? max( min( intval( $atts[ 'hide_availability' ] ), 100 ), 0 ) : $defaults[ 'hide_availability' ];
	
	// Format the hide calendar value
	$available_hide_calendar_options   = array_keys( bookacti_get_available_hide_calendar_options() );
	$formatted_atts[ 'hide_calendar' ] = array_values( array_intersect( $available_hide_calendar_options, bookacti_str_ids_to_array( $atts[ 'hide_calendar' ] ) ) );
	if( ! $formatted_atts[ 'hide_calendar' ] || array_intersect( $formatted_atts[ 'hide_calendar' ], array( false, 'none', 'false', 'no' ) ) ) { $formatted_atts[ 'hide_calendar' ] = array( 'none' ); }
	
	// Format picked events
	$formatted_atts[ 'picked_events' ] = bookacti_format_picked_events( $atts[ 'picked_events' ] );
	
	// Format actions
	$possible_form_actions  = array_keys( bookacti_get_available_form_actions() );
	$possible_form_triggers = array_keys( bookacti_get_available_form_action_triggers() );
	$formatted_atts[ 'form_action' ]              = in_array( $atts[ 'form_action' ], $possible_form_actions, true ) ? $atts[ 'form_action' ] : $defaults[ 'form_action' ];
	$formatted_atts[ 'when_perform_form_action' ] = in_array( $atts[ 'when_perform_form_action' ], $possible_form_triggers, true ) ? $atts[ 'when_perform_form_action' ] : $defaults[ 'when_perform_form_action' ];
	
	$redirect_url_by_activity = array();
	if( is_array( $atts[ 'redirect_url_by_activity' ] ) ) {
		foreach( $atts[ 'redirect_url_by_activity' ] as $activity_id => $redirect_url ) {
			if( ! is_numeric( $activity_id ) || empty( $redirect_url ) ) { continue; }
			$redirect_url_by_activity[ intval( $activity_id ) ] = esc_url_raw( $redirect_url );
		}
	}
	$formatted_atts[ 'redirect_url_by_activity' ] = $redirect_url_by_activity ? $redirect_url_by_activity : $defaults[ 'redirect_url_by_activity' ];

	$redirect_url_by_group_category = array();
	if( is_array( $atts[ 'redirect_url_by_group_category' ] ) ) {
		foreach( $atts[ 'redirect_url_by_group_category' ] as $group_category_id => $redirect_url ) {
			if( ! is_numeric( $group_category_id ) || empty( $redirect_url ) ) { continue; }
			$redirect_url_by_group_category[ intval( $group_category_id ) ] = esc_url_raw( $redirect_url );
		}
	}
	$formatted_atts[ 'redirect_url_by_group_category' ] = $redirect_url_by_group_category ? $redirect_url_by_group_category : $defaults[ 'redirect_url_by_group_category' ];
	
	// Sanitize context and custom dataset (used by third party to make a custom processing of data)
	$formatted_atts[ 'context' ]        = sanitize_title_with_dashes( $atts[ 'context' ] );
	$formatted_atts[ 'custom_dataset' ] = sanitize_title_with_dashes( $atts[ 'custom_dataset' ] );
	
	return apply_filters( 'bookacti_formatted_booking_system_attributes', $formatted_atts, $raw_atts, $defaults );
}


/**
 * Format picked events array
 * @since 1.9.0
 * @version 1.16.45
 * @param array $picked_events_raw
 * @param boolean $one_entry_per_group
 * @return array
 */
function bookacti_format_picked_events( $picked_events_raw = array(), $one_entry_per_group = false ) {
	$picked_events = array();
	
	if( is_array( $picked_events_raw ) ) {
		$i = 0;
		$picked_group_uids = array();
		foreach( $picked_events_raw as $picked_event_raw ) {
			$picked_event = bookacti_format_picked_event( $picked_event_raw );
			if( ! $picked_event ) { continue; }
			$group_uid = $picked_event[ 'group_id' ] ? $picked_event[ 'group_id' ] . '_' . $picked_event[ 'group_date' ] : '';
			
			// For groups of events
			if( $group_uid && $one_entry_per_group ) {
				// If the group of events is already in the array, add the picked event to the corresponding group and skip
				$array_i = array_search( $group_uid, $picked_group_uids, true );
				if( $array_i !== false ) { 
					$picked_events[ $array_i ][ 'events' ][] = $picked_event;
					continue;
				}
				$picked_group_uids[ $i ] = $group_uid;
				
				// Add the group to the array and start listing its picked events
				$picked_events[ $i ] = array(
					'group_id'   => $picked_event[ 'group_id' ],
					'group_date' => $picked_event[ 'group_date' ],
					'events'     => array( $picked_event )
				);
			} 
			
			// For single event, add the event to the array
			else if( $picked_event ) {
				$picked_events[ $i ] = $one_entry_per_group ? array( 'group_id' => 0, 'group_date' => '', 'events' => array( $picked_event ) ) : $picked_event;
			} 
			
			// If the picked event could not be identified as an event or a group, skip it
			else { continue; }
			
			// Increment 1 per group or event
			++$i;
		}
		
		// Sort events array by date
		if( $one_entry_per_group ) {
			foreach( $picked_events as $i => $picked_event ) {
				if( count( $picked_events[ $i ][ 'events' ] ) > 1 ) {
					$picked_events[ $i ][ 'events' ] = bookacti_sort_events_array_by_dates( $picked_events[ $i ][ 'events' ] );
				}
			}
		}
	}
	
	return apply_filters( 'bookacti_picked_events_formatted', $picked_events, $picked_events_raw );
}


/**
 * Format picked event array
 * @since 1.9.0
 * @version 1.12.0
 * @param array $picked_event_raw
 * @return array
 */
function bookacti_format_picked_event( $picked_event_raw = array() ) {
	$picked_event = array();
	
	// Make sure all values are filled
	if( is_array( $picked_event_raw )
	&& ( isset( $picked_event_raw[ 'group_id' ] )
		|| (   isset( $picked_event_raw[ 'id' ] )
			&& isset( $picked_event_raw[ 'start' ] )
			&& isset( $picked_event_raw[ 'end' ] ) ) ) ) {
		// Sanitize the values
		$picked_event = array(
			'group_id'   => isset( $picked_event_raw[ 'group_id' ] ) ? intval( $picked_event_raw[ 'group_id' ] ) : 0,
			'group_date' => isset( $picked_event_raw[ 'group_date' ] ) ? bookacti_sanitize_date( $picked_event_raw[ 'group_date' ] ) : '',
			'id'         => isset( $picked_event_raw[ 'id' ] ) ? intval( $picked_event_raw[ 'id' ] ) : 0,
			'start'      => isset( $picked_event_raw[ 'start' ] ) ? bookacti_sanitize_datetime( $picked_event_raw[ 'start' ] ) : '',
			'end'        => isset( $picked_event_raw[ 'end' ] ) ? bookacti_sanitize_datetime( $picked_event_raw[ 'end' ] ) : '',
		);
		// If group_id is not empty, then group_date must be filled
		// If group_id is empty, then id, start and end must be filled
		if( ( $picked_event[ 'group_id' ] && ! $picked_event[ 'group_date' ] )
		||  ( ! $picked_event[ 'group_id' ] && ( ! $picked_event[ 'id' ] || ! $picked_event[ 'start' ] || ! $picked_event[ 'end' ] ) ) ) { 
			$picked_event = array();
		}
	}
	
	return apply_filters( 'bookacti_picked_event_formatted', $picked_event, $picked_event_raw );
}


/**
 * Reconstruct picked events array with one entry per event. 
 * This is the opposite action as bookacti_format_picked_events with the $one_entry_per_group parameter set to true
 * @since 1.9.2
 * @version 1.12.0
 * @param array $grouped_picked_events formatted with bookacti_format_picked_events with $one_entry_per_group = true
 * @return array
 */
function bookacti_reconstruct_picked_events_array( $grouped_picked_events ) {
	$picked_events = array();
	
	foreach( $grouped_picked_events as $grouped_picked_event ) {
		if( ! empty( $grouped_picked_event[ 'events' ] ) ) {
			foreach( $grouped_picked_event[ 'events' ] as $picked_event ) {
				$sanitized_picked_event = bookacti_format_picked_event( $picked_event );
				if( $sanitized_picked_event ) { $picked_events[] = $sanitized_picked_event; }
			}
		} else {
			$sanitized_picked_event = bookacti_format_picked_event( $grouped_picked_event );
			if( $sanitized_picked_event ) { $picked_events[] = $sanitized_picked_event; }
		}
	}
	
	return $picked_events;
}


/**
 * Get the difference between two picked events arrays
 * @since 1.9.0
 * @param array $picked_events1
 * @param array $picked_events2
 * @param array $one_entry_per_group
 * @return array
 */
function bookacti_diff_picked_events( $picked_events1, $picked_events2, $one_entry_per_group = false ) {
	$diff = array();
	
	foreach( $picked_events1 as $picked_event1 ) {
		$is_in_picked_events2 = false;
		foreach( $picked_events2 as $j => $picked_event2 ) {
			if( bookacti_is_same_picked_event( $picked_event1, $picked_event2 ) ) {
				$is_in_picked_events2 = true;
				unset( $picked_events2[ $j ] );
				break;
			}
		}
		if( ! $is_in_picked_events2 ) { $diff[] = $picked_event1; }
	}
	
	return array_merge( $diff, $picked_events2 );
}


/**
 * Check if two picked events are the same
 * @since 1.9.0
 * @version 1.12.0
 * @param array $picked_event1
 * @param array $picked_event2
 * @return boolean
 */
function bookacti_is_same_picked_event( $picked_event1, $picked_event2 ) {
	if( ! empty( $picked_event1[ 'events' ] ) && ! empty( $picked_event2[ 'events' ] ) ) {
		$nb_events_total = count( $picked_event1[ 'events' ] );
		if( count( $picked_event2[ 'events' ] ) !== $nb_events_total ) { return false; }
		$nb_same_events = 0;
		foreach( $picked_event1[ 'events' ] as $i => $event1 ) {
			foreach( $picked_event2[ 'events' ] as $event2 ) {
				if( $event1[ 'group_id' ] === $event2[ 'group_id' ]
				&&  $event1[ 'group_date' ] === $event2[ 'group_date' ]
				&&  $event1[ 'id' ] === $event2[ 'id' ]
				&&  $event1[ 'start' ] === $event2[ 'start' ]
				&&  $event1[ 'end' ] === $event2[ 'end' ] ) {
					++$nb_same_events;
					break;
				}
			}
		}
		if( $nb_same_events !== $nb_events_total ) { return false; }
		
	} else if( empty( $picked_event1[ 'events' ] ) && empty( $picked_event2[ 'events' ] ) ) {
		if( $picked_event1[ 'group_id' ] !== $picked_event2[ 'group_id' ]
		||  $picked_event1[ 'group_date' ] !== $picked_event2[ 'group_date' ]
		||  $picked_event1[ 'id' ] !== $picked_event2[ 'id' ]
		||  $picked_event1[ 'start' ] !== $picked_event2[ 'start' ]
		||  $picked_event1[ 'end' ] !== $picked_event2[ 'end' ] ) {
			return false;
		}
	} else {
		return false;
	}
	
	return true;
}


/**
 * Get booking system attributes from calendar field data
 * @since 1.7.17
 * @version 1.17.0
 * @param array|int $calendar_field
 * @return array
 */
function bookacti_get_calendar_field_booking_system_attributes( $calendar_field ) {
	if( is_numeric( $calendar_field ) ) { $calendar_field = bookacti_get_form_field_data( $calendar_field ); }
	if( ! is_array( $calendar_field ) ) { $calendar_field = array(); }
	
	// Check if an event / group of events is picked by default
	$picked_events = ! empty( $_REQUEST[ 'selected_events' ] ) ? $_REQUEST[ 'selected_events' ] : array();
	
	// Compute availability period
	$availability_period = bookacti_get_calendar_field_availability_period( $calendar_field );
	
	// Isolate display data
	$display_data = array_intersect_key( $calendar_field, bookacti_get_booking_system_default_display_data() );
	
	// Transform the Calendar field settings to Booking system attributes
	$booking_system_atts_raw = array_merge( $calendar_field, $availability_period, array( 'picked_events' => $picked_events, 'display_data' => $display_data, 'availability_period' => $availability_period, 'use_global_days_off' => 0 ) );
	$booking_system_atts     = bookacti_format_booking_system_attributes( $booking_system_atts_raw );
	
	// Compute display period
	$is_display_period_different             = $booking_system_atts[ 'out_of_period_events' ] || $booking_system_atts[ 'past_events' ];
	$booking_system_atts[ 'display_period' ] = $is_display_period_different ? bookacti_get_booking_system_display_period( $booking_system_atts ) : $availability_period;
	
	return apply_filters( 'bookacti_calendar_field_booking_system_attributes', $booking_system_atts, $calendar_field );
}


/**
 * Get booking system default display data
 * @since 1.7.17
 * @version 1.15.0
 * @return array
 */
function bookacti_get_booking_system_default_display_data() {
	return apply_filters( 'bookacti_booking_system_default_display_data', array(
		'slotMinTime' => '00:00',
		'slotMaxTime' => '00:00'
	));
}


/**
 * Format booking system display data
 * @since 1.7.17
 * @version 1.15.0
 * @param array $raw_display_data
 * @return array
 */
function bookacti_format_booking_system_display_data( $raw_display_data ) {
	// Get the default values
	$default_data = bookacti_get_booking_system_default_display_data();
	$display_data = array();
	
	// Make sure that all data are set
	foreach( $default_data as $key => $default_value ){
		if( isset( $raw_display_data[ $key ] ) && is_string( $raw_display_data[ $key ] ) ) { $display_data[ $key ] = stripslashes( $raw_display_data[ $key ] ); }
		else if( ! isset( $raw_display_data[ $key ] ) ) { $display_data[ $key ] = $default_value; }
	}
	
	// Format 24-h times: slotMinTime (up to 23:59) and slotMaxTime (up to 47:59 to display calendars overnight)
	if( ! preg_match( '/^([0-1][0-9]|2[0-3]):([0-5][0-9])$/', $display_data[ 'slotMinTime' ] ) ) { $display_data[ 'slotMinTime' ] = $default_data[ 'slotMinTime' ]; }
	if( ! preg_match( '/^([0-3][0-9]|4[0-7]):([0-5][0-9])$/', $display_data[ 'slotMaxTime' ] ) ) { $display_data[ 'slotMaxTime' ] = $default_data[ 'slotMaxTime' ]; }
	
	// If slotMinTime >= slotMaxTime, add one day to slotMaxTime
	if( intval( str_replace( ':', '', $display_data[ 'slotMinTime' ] ) ) >= intval( str_replace( ':', '', $display_data[ 'slotMaxTime' ] ) ) ) { 
		$display_data[ 'slotMaxTime' ] = str_pad( 24 + ( intval( substr( $display_data[ 'slotMaxTime' ], 0, 2 ) ) % 24 ), 2, '0', STR_PAD_LEFT ) . substr( $display_data[ 'slotMaxTime' ], 2 );
	}
	
	return apply_filters( 'bookacti_formatted_booking_system_display_data', $display_data, $raw_display_data );
}


/**
 * Sanitize booking system display data
 * @since 1.7.17
 * @version 1.15.0
 * @param array $raw_display_data
 * @return array
 */
function bookacti_sanitize_booking_system_display_data( $raw_display_data ) {
	// Get the default values
	$default_data = bookacti_get_booking_system_default_display_data();
	
	// When sanitizing slotMaxTime, the max input value is 23:59
	if( isset( $raw_display_data[ 'slotMaxTime' ] ) && ! preg_match( '/^([0-1][0-9]|2[0-3]):([0-5][0-9])$/', $raw_display_data[ 'slotMaxTime' ] ) ) { $raw_display_data[ 'slotMaxTime' ] = $default_data[ 'slotMaxTime' ]; }
	
	// Sanitizing these values happens to be the same process as formatting for now, but it may not always be true
	$display_data = bookacti_format_booking_system_display_data( $raw_display_data );
	
	return apply_filters( 'bookacti_sanitized_booking_system_display_data', $display_data, $raw_display_data );
}


/**
 * Format booking system attributes passed via the URL
 * @since 1.6.0
 * @version 1.17.0
 * @param array $atts
 * @return array
 */
function bookacti_format_booking_system_url_attributes( $atts = array() ) {
	$default_atts = bookacti_get_booking_system_default_attributes();
	if( ! $atts ) { $atts = $default_atts; }
	
	$url_raw_atts = $_REQUEST;
	
	// Bind past_events and past_events_bookable together
	if( isset( $url_raw_atts[ 'past_events' ] ) ) {
		// If 'past_events' is set on 'auto', keep the initial value
		if( $url_raw_atts[ 'past_events' ] === 'auto' ) {
			$url_raw_atts[ 'past_events' ] = isset( $atts[ 'past_events' ] ) ? $atts[ 'past_events' ] : $default_atts[ 'past_events' ];
		}
		
		// Make 'past_events_bookable' = 'past_events'
		$was_past_events                        = ! empty( $atts[ 'past_events' ] );
		$atts[ 'past_events' ]                  = ! empty( $url_raw_atts[ 'past_events' ] ) ? 1 : 0;
		$atts[ 'past_events_bookable' ]         = $atts[ 'past_events' ];
		$url_raw_atts[ 'past_events_bookable' ] = $atts[ 'past_events' ];
		
		// If the 'past_events' value changed, reset the calendar dates
		if( $atts[ 'past_events' ] && ! $was_past_events ) {
			$url_raw_atts[ 'start' ] = '';
			$url_raw_atts[ 'end' ] = '';
		}
	}
	
	// Format the URL attributes
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	if( ! empty( $url_raw_atts[ 'start' ] ) ) {
		$url_raw_atts[ 'start' ] = sanitize_text_field( $url_raw_atts[ 'start' ] );
		if( $url_raw_atts[ 'start' ] && (bool) strtotime( $url_raw_atts[ 'start' ] ) ) {
			$from_datetime = new DateTime( $url_raw_atts[ 'start' ], $timezone );
			$url_raw_atts[ 'start' ] = $from_datetime->format( 'Y-m-d H:i:s' );
		}
	}
	if( ! empty( $url_raw_atts[ 'end' ] ) ) {
		$url_raw_atts[ 'end' ] = sanitize_text_field( $url_raw_atts[ 'end' ] );
		if( $url_raw_atts[ 'end' ] && (bool) strtotime( $url_raw_atts[ 'end' ] ) ) {
			$to_datetime = new DateTime( $url_raw_atts[ 'end' ], $timezone );
			$url_raw_atts[ 'end' ] = ! bookacti_sanitize_datetime( $url_raw_atts[ 'end' ] ) && $to_datetime->format( 'H:i:s' ) === '00:00:00' ? $to_datetime->format( 'Y-m-d' ) . ' 23:59:59' : $to_datetime->format( 'Y-m-d H:i:s' );
		}
	}
	
	// Isolate display data
	$display_data = array_intersect_key( $url_raw_atts, bookacti_get_booking_system_default_display_data() );
	
	$url_atts = bookacti_format_booking_system_attributes( array_merge( $url_raw_atts, array( 'display_data' => $display_data ) ) );
	
	// Replace booking system attributes with attributes passed through the URL
	foreach( $default_atts as $att_name => $att_value ) {
		if( ! isset( $url_raw_atts[ $att_name ] ) || ( isset( $url_raw_atts[ $att_name ] ) && ! $url_raw_atts[ $att_name ] && ! in_array( $url_raw_atts[ $att_name ], array( 0, '0' ), true ) ) ) { continue; }
		if( $att_name === 'past_events' && $url_raw_atts[ 'past_events' ] === 'auto' ) { continue; }
		$atts[ $att_name ] = $url_atts[ $att_name ];
	}
	
	return apply_filters( 'bookacti_format_booking_system_url_attributes', $atts );
}


/**
 * Get booking system fields default data
 * @since 1.5.0
 * @version 1.17.0
 * @param array $fields
 * @return array
 */
function bookacti_get_booking_system_fields_default_data( $fields = array() ) {
	if( ! is_array( $fields ) ) { $fields = array(); }
	$defaults = array();
	
	// Calendars
	if( ! $fields || in_array( 'calendars', $fields, true ) ) {
		// Format template options array
		$templates = bookacti_get_templates_data();
		$templates_options = array();
		foreach( $templates as $template ) {
			$templates_options[ $template[ 'id' ] ] = $template[ 'title' ];
		}
		
		$defaults[ 'calendars' ] = array( 
			'name'        => 'calendars',
			'type'        => 'select',
			'multiple'    => 'maybe',
			'class'       => 'bookacti-select2-no-ajax',
			'placeholder' => esc_html__( 'Search...', 'booking-activities' ),
			'attr'        => array( '<select>' => ' data-allow-clear="0"' ),
			'options'     => $templates_options,
			'value'       => '', 
			'title'       => esc_html__( 'Calendar', 'booking-activities' ),
			'tip'         => esc_html__( 'Retrieve events from the selected calendars only.', 'booking-activities' )
		);
	}
	
	// Activities
	if( ! $fields || in_array( 'activities', $fields, true ) ) {
		// Format activity options array
		$activities = bookacti_fetch_activities_with_templates_association();
		$activities_options      = array( 'all' => esc_html__( 'All', 'booking-activities' ) );
		$activities_options_attr = array( '<select>' => ' data-allow-clear="0"' );
		foreach( $activities as $activity ) {
			$activities_options[ $activity[ 'id' ] ]      = ! empty( $activity[ 'title' ] ) ? apply_filters( 'bookacti_translate_text', $activity[ 'title' ] ) : '';
			$activities_options_attr[ $activity[ 'id' ] ] = 'data-bookacti-show-if-templates="' . esc_attr( implode( ',', $activity[ 'template_ids' ] ) ) . '"';
		}
		
		$defaults[ 'activities' ] = array( 
			'name'        => 'activities',
			'type'        => 'select',
			'multiple'    => 'maybe',
			'class'       => 'bookacti-select2-no-ajax',
			'placeholder' => esc_html__( 'Search...', 'booking-activities' ),
			'options'     => $activities_options,
			'attr'        => $activities_options_attr,
			'value'       => '', 
			'title'       => esc_html__( 'Activity', 'booking-activities' ),
			'tip'         => esc_html__( 'Retrieve events from the selected activities only.', 'booking-activities' )
		);
	}
	
	// Group categories
	if( ! $fields || in_array( 'group_categories', $fields, true ) ) {
		// Format group category options array
		$categories = bookacti_get_group_categories();
		$category_options      = array( 'all' => esc_html__( 'All', 'booking-activities' ), 'none' => esc_html__( 'None', 'booking-activities' ) );
		$category_options_attr = array( '<select>' => ' data-allow-clear="0"' );
		foreach( $categories as $category ) {
			$category_options[ $category[ 'id' ] ]      = ! empty( $category[ 'title' ] ) ? $category[ 'title' ] : '';
			$category_options_attr[ $category[ 'id' ] ] = 'data-bookacti-show-if-templates="' . esc_attr( implode( ',', (array) $category[ 'template_id' ] ) ) . '"';
		}
		
		$defaults[ 'group_categories' ] = array( 
			'name'        => 'group_categories',
			'type'        => 'select',
			'multiple'    => 'maybe',
			'class'       => 'bookacti-select2-no-ajax',
			'placeholder' => esc_html__( 'Search...', 'booking-activities' ),
			'options'     => $category_options,
			'attr'        => $category_options_attr,
			'value'       => '', 
			'title'       => esc_html__( 'Group category', 'booking-activities' ),
			'tip'         => esc_html__( 'Retrieve groups of events from the selected group categories only.', 'booking-activities' )
		);
	}
	
	// Groups only
	if( ! $fields || in_array( 'groups_only', $fields, true ) ) {
		$defaults[ 'groups_only' ] = array(
			'type'  => 'checkbox',
			'name'  => 'groups_only',
			'value' => 0,
			'title' => esc_html__( 'Groups only', 'booking-activities' ),
			'tip'   => esc_html__( 'Display only groups of events if checked. Else, also display the other single events (if any).', 'booking-activities' )
		);
	}
	
	// Groups single events
	if( ! $fields || in_array( 'groups_single_events', $fields, true ) ) {
		$defaults[ 'groups_single_events' ] = array(
			'type'  => 'checkbox',
			'name'  => 'groups_single_events',
			'value' => 0,
			'title' => esc_html__( 'Book grouped events alone', 'booking-activities' ),
			'tip'   => esc_html__( 'When a customer picks an event belonging to a group, let the customer choose between the group or the event alone.', 'booking-activities' )
		);
	}
	
	// Diplay Group's first event only
	if( ! $fields || in_array( 'groups_first_event_only', $fields, true ) ) {
		$defaults[ 'groups_first_event_only' ] = array(
			'type'  => 'checkbox',
			'name'  => 'groups_first_event_only',
			'value' => 0,
			'title' => esc_html__( 'Show only first event of groups', 'booking-activities' ),
			'tip'   => esc_html__( 'Only the first event of groups will be displayed. Selecting that event will still select the whole group of events.', 'booking-activities' )
		);
	}
	
	// Select multiple events
	if( ! $fields || in_array( 'multiple_bookings', $fields, true ) ) {
		$defaults[ 'multiple_bookings' ] = array(
			'type'  => 'checkbox',
			'name'  => 'multiple_bookings',
			'value' => 0,
			'title' => esc_html__( 'Select multiple events', 'booking-activities' ),
			'tip'   => esc_html__( 'The user will be able to select multiple events and book them at the same time.', 'booking-activities' )
		);
	}
	
	// Bookings only
	if( ! $fields || in_array( 'bookings_only', $fields, true ) ) {
		$defaults[ 'bookings_only' ] = array(
			'type'  => 'checkbox',
			'name'  => 'bookings_only',
			'value' => 0,
			'title' => esc_html__( 'Booked only', 'booking-activities' ),
			'tip'   => esc_html__( 'Display only events that has been booked.', 'booking-activities' )
		);
	}
	
	// Bookings status
	if( ! $fields || in_array( 'status', $fields, true ) ) {
		// Format status array
		$statuses = bookacti_get_booking_statuses();
		$status_options = array( 'none' => esc_html__( 'All', 'booking-activities' ) );
		foreach( $statuses as $status => $label ) { 
			$status_options[ $status ] = esc_html( $label );
		}
		$defaults[ 'status' ] = array(
			'name'        => 'status',
			'type'        => 'select',
			'multiple'    => 'maybe',
			'class'       => 'bookacti-select2-no-ajax',
			'placeholder' => esc_html__( 'Search...', 'booking-activities' ),
			'attr'        => array( '<select>' => ' data-allow-clear="0"' ),
			'options'     => $status_options,
			'value'       => '', 
			'title'       => esc_html__( 'Bookings status', 'booking-activities' ),
			'tip'         => esc_html__( 'Retrieve booked events with the selected booking status only.', 'booking-activities' ) . ' ' . esc_html__( '"Booked only" option must be activated.', 'booking-activities' )
		);
	}
	
	// User ID
	if( ! $fields || in_array( 'user_id', $fields, true ) ) {
		$defaults[ 'user_id' ] = array(
			'type'    => 'user_id',
			'name'    => 'user_id',
			'options' => array(
				'name'          => 'user_id',
				'option_label'  => array( 'user_login', ' (', 'user_email', ')' ),
				'selected'      => 0,
				'allow_current' => 1,
				'echo'          => 1
			),
			'title'   => esc_html__( 'Customer', 'booking-activities' ),
			'tip'     => esc_html__( 'Retrieve events booked by the selected user only.', 'booking-activities' ) . ' ' . esc_html__( '"Booked only" option must be activated.', 'booking-activities' )
		);
	}
	
	// Form Action
	if( ! $fields || in_array( 'form_action', $fields, true ) ) {
		$defaults[ 'form_action' ] = array(
			'type'    => 'select',
			'name'    => 'form_action',
			'id'      => 'bookacti-form_action',
			'options' => array( 
				'default'         => esc_html__( 'Make a booking (default)', 'booking-activities' ),
				'redirect_to_url' => esc_html__( 'Redirect to a URL (no bookings made)', 'booking-activities' )
			),
			'title'   => esc_html__( 'Form action', 'booking-activities' ),
			'tip'     => esc_html__( 'What action should this form perform?', 'booking-activities' )
		);
	}
	
	// When to perform form action
	if( ! $fields || in_array( 'when_perform_form_action', $fields, true ) ) {
		$defaults[ 'when_perform_form_action' ] = array(
			'type'    => 'select',
			'name'    => 'when_perform_form_action',
			'id'      => 'bookacti-when_perform_form_action',
			'options' => array( 
				'on_submit'      => esc_html__( 'When the form is submitted', 'booking-activities' ),
				'on_event_click' => esc_html__( 'When an event is clicked', 'booking-activities' )
			),
			'title'   => esc_html__( 'When to perform the action', 'booking-activities' ),
			'tip'     => esc_html__( 'When do you want to perform the form action?', 'booking-activities' )
		);
	}
	
	// Automatically select the first available event
	if( ! $fields || in_array( 'select_first_event', $fields, true ) ) {
		$defaults[ 'select_first_event' ] = array(
			'type'  => 'checkbox',
			'name'  => 'select_first_event',
			'id'    => 'bookacti-select_first_event',
			'title' => esc_html__( 'Auto select first event', 'booking-activities' ),
			'tip'   => esc_html__( 'Automatically select the first available event displayed.', 'booking-activities' )
		);
	}
	
	// ID
	if( ! $fields || in_array( 'id', $fields, true ) ) {
		$defaults[ 'id' ] = array(
			'type'  => 'text',
			'name'  => 'id',
			'title' => esc_html__( 'ID', 'booking-activities' ),
			'tip'   => esc_html__( 'Set the booking system CSS id. Leave this empty if you display more than one occurrence of this form on the same page.', 'booking-activities' )
		);
	}
	
	// Class
	if( ! $fields || in_array( 'class', $fields, true ) ) {
		$defaults[ 'class' ] = array(
			'type'  => 'text',
			'name'  => 'class',
			'title' => esc_html__( 'Class', 'booking-activities' ),
			'tip'   => esc_html__( 'Set the booking system CSS classes. Leave an empty space between each class.', 'booking-activities' )
		);
	}
	
	// Hide events availability threshold
	if( ! $fields || in_array( 'hide_availability', $fields, true ) ) {
		$defaults[ 'hide_availability' ] = array(
			'type'    => 'number',
			'name'    => 'hide_availability',
			'options' => array( 'min' => 0, 'max' => 100, 'step' => 1 ),
			/* translators: followed by a percentage. E.g.: Hide availability if greater than 30%. */
			'title'   => esc_html__( 'Hide availability if greater than', 'booking-activities' ),
			'label'   => '%',
			/* translators: %1$s = "Booked only" option */
			'tip'     => sprintf( esc_html__( 'Hide the events availability if the number of remaining places is superior to that threshold. E.g.: "30%%": if the event has a total of 50 places, the availability will be hidden until there are only 15 places left. Set it to 100 to always display the availability, or 0 to never show it. This option has no effect if the "%1$s" option is active.', 'booking-activities' ), esc_html__( 'Booked only', 'booking-activities' ) )
		);
	}
	
	// Hide calendar
	if( ! $fields || in_array( 'hide_calendar', $fields, true ) ) {
		$defaults[ 'hide_calendar' ] = array(
			'type'    => 'select',
			'name'    => 'hide_calendar',
			'id'      => 'bookacti-hide_calendar',
			'options' => array( 
				'none'              => esc_html__( 'Never', 'booking-activities' ), 
				'preselected_event' => esc_html__( 'If an event is automatically selected', 'booking-activities' )
			),
			'title'   => esc_html__( 'Hide the calendar', 'booking-activities' ),
			'tip'     => esc_html__( 'Hide the calendar if an event has already been selected automatically.', 'booking-activities' )
		);
	}
	
	// Availability Period Start
	if( ! $fields || in_array( 'availability_period_start', $fields, true ) ) {
		$defaults[ 'availability_period_start' ] = array(
			'type'    => 'duration',
			'name'    => 'availability_period_start',
			'options' => array( 'min' => 0, 'step' => 1 ),
			/* translators: Followed by a field indicating a number of days from today. E.g.: "At the latest 1 hour before the event". */
			'title'   => esc_html__( 'At the latest', 'booking-activities' ),
			'label'   => esc_html__( 'before the event', 'booking-activities' ),
			'tip'     => esc_html__( 'Set when an event can be booked at the latest. E.g.: "1 hour 30 minutes", you can book an event starting in 2 hours, but you cannot book an event starting in 45 minutes.', 'booking-activities' )
		);
	}
	
	// Availability Period End
	if( ! $fields || in_array( 'availability_period_end', $fields, true ) ) {
		$defaults[ 'availability_period_end' ] = array(
			'type'    => 'duration',
			'name'    => 'availability_period_end',
			'options' => array( 'min' => 0, 'step' => 1 ),
			/* translators: Followed by a field indicating a number of days from today. E.g.: "At the earliest 14 days before the event". */
			'title'   => esc_html__( 'At the earliest', 'booking-activities' ),
			/* translators: Comes after a field indicating a number of days from today. E.g.: "At the earliest 14 days before the event". */
			'label'   => esc_html__( 'before the event', 'booking-activities' ),
			'tip'     => esc_html__( 'Set when an event can be booked at the earliest. E.g.: "14 days", you can book an event starting in 13 days and few hours, but you cannot book an event starting in 3 weeks.', 'booking-activities' )
		);
	}
	
	// Opening
	if( ! $fields || in_array( 'start', $fields, true ) ) {
		$defaults[ 'start' ] = array(
			'type'  => 'date',
			'name'  => 'start',
			'title' => esc_html__( 'Opening', 'booking-activities' ),
			'tip'   => esc_html__( 'The calendar will start at this date.', 'booking-activities' )
		);
	}
	
	// Closing
	if( ! $fields || in_array( 'end', $fields, true ) ) {
		$defaults[ 'end' ] = array(
			'type'  => 'date',
			'name'  => 'end',
			'title' => esc_html__( 'Closing', 'booking-activities' ),
			'tip'   => esc_html__( 'The calendar will end at this date.', 'booking-activities' )
		);
	}
	
	// Days off
	if( ! $fields || in_array( 'days_off', $fields, true ) ) {
		$defaults[ 'days_off' ] = array(
			'type'       => 'custom_date_intervals',
			'use_global' => 1,
			'name'       => 'days_off',
			'value'      => array(),
			'title'      => esc_html__( 'Days off', 'booking-activities' ),
			'tip'        => esc_html__( 'Enter your leave periods, no events will be displayed during them.', 'booking-activities' )
		);
	}
	
	// Trim empty days
	if( ! $fields || in_array( 'trim', $fields, true ) ) {
		$defaults[ 'trim' ] = array(
			'type'  => 'checkbox',
			'name'  => 'trim',
			'title' => esc_html__( 'Trim empty days', 'booking-activities' ),
			'tip'   => esc_html__( 'Make the calendar start at the first displayed event and end at the last one. Also hides empty weeks on Day Grid views.', 'booking-activities' )
		);
	}
	
	// Out of period events
	if( ! $fields || in_array( 'out_of_period_events', $fields, true ) ) {
		$defaults[ 'out_of_period_events' ] = array(
			'type'  => 'checkbox',
			'name'  => 'out_of_period_events',
			'value' => 0,
			'title' => esc_html__( 'Display events out of the availability period', 'booking-activities' ),
			'tip'   => esc_html__( 'Display events before and after the availability period. If they cannot be booked, they will be grayed out.', 'booking-activities' )
		);
	}
	
	// Past events
	if( ! $fields || in_array( 'past_events', $fields, true ) ) {
		$defaults[ 'past_events' ] = array(
			'type'  => 'checkbox',
			'name'  => 'past_events',
			'value' => 0,
			'title' => esc_html__( 'Display past events', 'booking-activities' ),
			'tip'   => esc_html__( 'Display already started or finished events. If they cannot be booked, they will be grayed out.', 'booking-activities' )
		);
	}
	
	// Past events bookable
	if( ! $fields || in_array( 'past_events_bookable', $fields, true ) ) {
		$defaults[ 'past_events_bookable' ] = array(
			'type'  => 'checkbox',
			'name'  => 'past_events_bookable',
			'value' => 0,
			'title' => esc_html__( 'Make past events bookable', 'booking-activities' ),
			'tip'   => esc_html__( 'Allow customers to select past events and book them.', 'booking-activities' )
		);
	}
	
	return apply_filters( 'bookacti_booking_system_fields_default_data', $defaults, $fields );
}


/**
 * Get additional calendar fields default data
 * @since 1.13.0 (was bookacti_get_calendar_fields_default_data)
 * @version 1.15.0
 * @param array $fields
 * @return array
 */
function bookacti_get_fullcalendar_fields_default_data( $fields = array() ) {
	if( ! is_array( $fields ) ) { $fields = array(); }
	$defaults = array();

	// Day Begin
	if( ! $fields || in_array( 'slotMinTime', $fields, true ) ) {
		$defaults[ 'slotMinTime' ] = array(
			'type'  => 'time',
			'name'  => 'slotMinTime',
			'value' => '00:00',
			/* translators: Refers to the first hour displayed on calendar. More information: https://fullcalendar.io/docs/slotMinTime */
			'title' => esc_html__( 'Day begin', 'booking-activities' ),
			'tip'   => esc_html__( 'Set when you want the days to begin on the calendar. E.g.: "06:00" Days will begin at 06:00am.', 'booking-activities' )
		);
	}

	// Day end
	if( ! $fields || in_array( 'slotMaxTime', $fields, true ) ) {
		$defaults[ 'slotMaxTime' ] = array(
			'type'  => 'time',
			'name'  => 'slotMaxTime',
			'value' => '00:00',
			/* translators: Refers to the last hour displayed on calendar. More information: https://fullcalendar.io/docs/slotMaxTime */
			'title' => esc_html__( 'Day end', 'booking-activities' ),
			'tip'   => esc_html__( 'Set when you want the days to end on the calendar. E.g.: "18:00" Days will end at 06:00pm.', 'booking-activities' )
		);
	}

	// Snap Duration
	if( ! $fields || in_array( 'snapDuration', $fields, true ) ) {
		$defaults[ 'snapDuration' ] = array(
			'type'        => 'text',
			'name'        => 'snapDuration',
			'class'       => 'bookacti-time-field',
			'placeholder' => '23:59',
			'value'       => '00:05',
			/* translators: Refers to the time interval at which a dragged event will snap to the time grid. E.g.: 00:20', you will be able to drop an event every 20 minutes (at 6:00am, 6:20am, 6:40am...). More information: http://fullcalendar.io/docs/snapDuration/ */
			'title'       => esc_html__( 'Snap frequency', 'booking-activities' ),
			'tip'         => esc_html__( 'The time interval at which a dragged event will snap to the time grid. E.g.: "00:20", you will be able to drop an event every 20 minutes (at 6:00am, 6:20am, 6:40am...).', 'booking-activities' )
		);
	}

	return apply_filters( 'bookacti_fullcalendar_fields_default_data', $defaults, $fields );
}


/**
 * Check picked event / group of events availability
 * @since 1.15.6 (was bookacti_validate_booking_form)
 * @version 1.19.7
 * @param array $picked_events formatted with bookacti_format_picked_events with $one_entry_per_group = false
 * @param array $args {
 *  @type int $quantity Desired number of bookings
 *  @type int $form_id Set your form id to validate the event against its form parameters. Default is 0: ignore form validation.
 * }
 * @return array
 */
function bookacti_validate_picked_events( $picked_events, $args = array() ) {
	$validated = array( 
		'status'   => 'failed', 
		'error'    => 'invalid_event',
		'messages' => array()
	);
	
	$default_args = array(
		'quantity' => 1,
		'form_id'  => 0,
		'user_id'  => apply_filters( 'bookacti_current_user_id', get_current_user_id() )
	);
	if( isset( $args[ 'user_id' ] ) && ( ! $args[ 'user_id' ] || $args[ 'user_id' ] === bookacti_get_unknown_user_id() ) ) {
		unset( $args[ 'user_id' ] );
	}
	$args = wp_parse_args( $args, $default_args );
	
	// Keep one entry per group
	$picked_events = bookacti_format_picked_events( $picked_events, true );
	
	// Check if multiple bookings is allowed
	$allow_multiple_bookings = false;
	if( $args[ 'form_id' ] && count( $picked_events ) > 1 ) {
		$calendar_data = bookacti_get_form_field_data_by_name( $args[ 'form_id' ], 'calendar' );
		$allow_multiple_bookings = ! empty( $calendar_data[ 'multiple_bookings' ] );
	}
	$allow_multiple_bookings = apply_filters( 'bookacti_allow_multiple_bookings', $allow_multiple_bookings, $picked_events, $args );
	
	// If no events are picked
	if( ! $picked_events ) {
		$validated[ 'error' ] = 'no_events_selected';
		$validated[ 'messages' ][ 'no_events_selected' ] = array( esc_html__( 'You haven\'t picked any events. Please pick an event first.', 'booking-activities' ) );
	} 
	
	// If multiple events are picked, but it is not allowed
	else if( count( $picked_events ) > 1 && ! $allow_multiple_bookings ) {
		$validated[ 'error' ] = 'multiple_events_selected';
		$validated[ 'messages' ][ 'multiple_events_selected' ] = array( esc_html__( 'You cannot book multiple events or group of events at the same time. Please book them one at a time.', 'booking-activities' ) );
	} 
	
	// If the quantity is not > 0
	else if( $args[ 'quantity' ] <= 0 ) {
		$validated[ 'error' ] = 'qty_inf_to_0';
		$validated[ 'messages' ][ 'qty_inf_to_0' ] = array( esc_html__( 'The amount of desired bookings is less than or equal to 0. Please increase the quantity.', 'booking-activities' ) );
	}
	
	// Check each picked event
	else {
		// Get events and groups of events data
		$event_ids = $group_ids = $events_interval_dt = $groups_interval_dt = array();
		foreach( $picked_events as $i => $picked_event ) {
			$start_dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $picked_event[ 'events' ][ 0 ][ 'start' ] );
			if( $picked_event[ 'group_id' ] ) { 
				$group_ids[] = $picked_event[ 'group_id' ];
				if( ! isset( $groups_interval_dt[ 'start' ] ) || ( isset( $groups_interval_dt[ 'start' ] ) && $groups_interval_dt[ 'start' ] > $start_dt ) ) { $groups_interval_dt[ 'start' ] = clone $start_dt; }
				if( ! isset( $groups_interval_dt[ 'end' ] ) || ( isset( $groups_interval_dt[ 'end' ] ) && $groups_interval_dt[ 'end' ] < $start_dt ) ) { $groups_interval_dt[ 'end' ] = clone $start_dt; }
			} else { 
				$event_ids[] = $picked_event[ 'events' ][ 0 ][ 'id' ];
				if( ! isset( $events_interval_dt[ 'start' ] ) || ( isset( $events_interval_dt[ 'start' ] ) && $events_interval_dt[ 'start' ] > $start_dt ) ) { $events_interval_dt[ 'start' ] = clone $start_dt; }
				if( ! isset( $events_interval_dt[ 'end' ] ) || ( isset( $events_interval_dt[ 'end' ] ) && $events_interval_dt[ 'end' ] < $start_dt ) ) { $events_interval_dt[ 'end' ] = clone $start_dt; }
			}
		}
		$event_ids = bookacti_ids_to_array( $event_ids );
		$group_ids = bookacti_ids_to_array( $group_ids );
		$events_interval = $events_interval_dt ? array( 'start' => $events_interval_dt[ 'start' ]->format( 'Y-m-d H:i:s' ), 'end' => $events_interval_dt[ 'end' ]->format( 'Y-m-d H:i:s' ) ) : array();
		$groups_interval = $groups_interval_dt ? array( 'start' => $groups_interval_dt[ 'start' ]->format( 'Y-m-d H:i:s' ), 'end' => $groups_interval_dt[ 'end' ]->format( 'Y-m-d H:i:s' ) ) : array();
		$events = $event_ids ? bookacti_fetch_events( array( 'events' => $event_ids, 'interval' => $events_interval, 'past_events' => 1 ) ) : array();
		$groups = $group_ids ? bookacti_get_groups_of_events( array( 'event_groups' => $group_ids, 'interval' => $groups_interval, 'past_events' => 1 ) ) : array();
		
		// Get activity and group category meta
		$activity_ids = $category_ids = array();
		foreach( $picked_events as $i => $picked_event ) {
			$group_id = $picked_event[ 'group_id' ];
			$event_id = isset( $picked_event[ 'events' ][ 0 ][ 'id' ] ) ? $picked_event[ 'events' ][ 0 ][ 'id' ] : 0;
			if( $group_id && ! empty( $groups[ 'data' ][ $group_id ][ 'category_id' ] ) ) { $category_ids[] = $groups[ 'data' ][ $group_id ][ 'category_id' ]; }
			if( $event_id && ! empty( $events[ 'data' ][ $event_id ][ 'activity_id' ] ) ) { $activity_ids[] = $events[ 'data' ][ $event_id ][ 'activity_id' ]; }
		}
		$activity_ids = bookacti_ids_to_array( $activity_ids );
		$category_ids = bookacti_ids_to_array( $category_ids );
		$activities_meta = $activity_ids ? bookacti_get_metadata( 'activity', $activity_ids ) : array();
		$categories_meta = $category_ids ? bookacti_get_metadata( 'group_category', $category_ids ) : array();
		
		// Add availability data to the picked events
		$picked_events = bookacti_get_picked_events_availability( $picked_events );
		
		foreach( $picked_events as $i => $picked_event ) {
			$last_picked_event  = end( $picked_event[ 'events' ] );
			$first_picked_event = reset( $picked_event[ 'events' ] );
			
			$group_id    = $picked_event[ 'group_id' ];
			$event_id    = isset( $first_picked_event[ 'id' ] ) ? $first_picked_event[ 'id' ] : 0;
			$event_start = isset( $first_picked_event[ 'start' ] ) ? $first_picked_event[ 'start' ] : '';
			$event_end   = isset( $last_picked_event[ 'end' ] ) ? $last_picked_event[ 'end' ] : '';
			
			$group = ! empty( $groups[ 'data' ][ $group_id ] ) ? $groups[ 'data' ][ $group_id ] : array();
			$event = ! empty( $events[ 'data' ][ $event_id ] ) ? $events[ 'data' ][ $event_id ] : array();
			$activity_meta = $group_id && isset( $group[ 'category_id' ] ) && isset( $categories_meta[ $group[ 'category_id' ] ] ) ? $categories_meta[ $group[ 'category_id' ] ] : ( isset( $event[ 'activity_id' ] ) && isset( $activities_meta[ $event[ 'activity_id' ] ] ) ? $activities_meta[ $event[ 'activity_id' ] ] : array() );
			
			$title = $group ? $group[ 'title' ] : ( $event ? $event[ 'title' ] : '' );
			$dates = bookacti_get_formatted_event_dates( $event_start, $event_end, false );
			
			// Check if the event / group exists
			$exists = false;
			if( $group_id && ! empty( $groups[ 'groups' ][ $group_id ] ) ) {
				$exists = bookacti_picked_group_of_events_exists( $picked_event, $groups[ 'groups' ][ $group_id ] );
			} else if( ! $group_id && ! empty( $events[ 'events' ] ) ) {
				$exists = bookacti_picked_event_exists( $picked_event[ 'events' ][ 0 ], $events[ 'events' ] );
			}
			
			if( ! $exists ) {
				if( $group_id ) {
					/* translators: %s = The group of events title and dates. E.g.: The group of events "Basketball (Sep, 22nd - 3:00 PM to Sep, 29nd - 6:00 PM)" doesn't exist. */
					$validated[ 'messages' ][ 'do_not_exist' ] = array( sprintf( esc_html__( 'The group of events "%s" doesn\'t exist, please pick an event and try again.', 'booking-activities' ), $title ? $title . ' (' . $dates . ')' : $dates ) );
				} else {
					/* translators: %s = The event title and dates. E.g.: The event "Basketball (Sep, 22nd - 3:00 PM to 6:00 PM)" doesn't exist. */
					$validated[ 'messages' ][ 'do_not_exist' ] = array( sprintf( esc_html__( 'The event "%s" doesn\'t exist, please pick an event and try again.', 'booking-activities' ), $title ? $title . ' (' . $dates . ')' : $dates ) );
				}
				continue;
			}
			
			// Form checks
			if( $args[ 'form_id' ] ) { 
				// Check if the event can be booked on the given form
				if( $group_id ) {
					$form_validated = bookacti_is_picked_group_of_events_available_on_form( $picked_event, $group, $args[ 'form_id' ] );
				} else if( is_numeric( $group_id ) ) {
					$form_validated = bookacti_is_picked_event_available_on_form( $picked_event[ 'events' ][ 0 ], $event, $args[ 'form_id' ] );
				}

				// If the event doesn't match the form parameters, stop the validation here and return the error
				if( $form_validated[ 'status' ] !== 'success' ) {
					$validated[ 'messages' ] = array_merge( $validated[ 'messages' ], $form_validated[ 'messages' ] );
					continue;
				}
			}

			// Availability checks
			$user_id                 = $args[ 'user_id' ];
			$availability            = $picked_event[ 'args' ][ 'availability' ];
			$quantity_already_booked = isset( $picked_event[ 'args' ][ 'bookings_nb_per_user' ][ $user_id ] ) ? $picked_event[ 'args' ][ 'bookings_nb_per_user' ][ $user_id ] : 0;
			$number_of_users         = count( $picked_event[ 'args' ][ 'bookings_nb_per_user' ] );
			
			// Sanitize Activity / Category meta
			$min_quantity  = isset( $activity_meta[ 'min_bookings_per_user' ] ) ? intval( $activity_meta[ 'min_bookings_per_user' ] ) : 0;
			$max_quantity  = isset( $activity_meta[ 'max_bookings_per_user' ] ) ? intval( $activity_meta[ 'max_bookings_per_user' ] ) : 0;
			$max_users     = isset( $activity_meta[ 'max_users_per_event' ] ) ? intval( $activity_meta[ 'max_users_per_event' ] ) : 0;
			$allowed_roles = isset( $activity_meta[ 'allowed_roles' ] ) && $activity_meta[ 'allowed_roles' ] ? $activity_meta[ 'allowed_roles' ] : array();
			
			// Init boolean test variables
			$is_qty_inf_to_avail = false;
			$is_qty_sup_to_min   = false;
			$is_qty_inf_to_max   = false;
			$is_users_inf_to_max = false;
			$has_allowed_roles   = false;
			
			// Make the tests and change the booleans
			if( $args[ 'quantity' ] <= $availability )                                                       { $is_qty_inf_to_avail = true; }
			if( $min_quantity === 0 || ( $args[ 'quantity' ] + $quantity_already_booked ) >= $min_quantity ) { $is_qty_sup_to_min = true; }
			if( $max_quantity === 0 || $args[ 'quantity' ] <= ( $max_quantity - $quantity_already_booked ) ) { $is_qty_inf_to_max = true; }
			if( $max_users === 0 || $quantity_already_booked || $number_of_users < $max_users )              { $is_users_inf_to_max = true; }
			
			// Check roles
			if( ! $allowed_roles || in_array( 'all', $allowed_roles, true ) || apply_filters( 'bookacti_bypass_roles_check', false ) ) { $has_allowed_roles = true; }
			else { 
				$is_allowed = false;
				$current_user = wp_get_current_user();
				if( $current_user && ! empty( $current_user->roles ) ) {
					$is_allowed = array_intersect( $current_user->roles, $allowed_roles );
				}
				if( $is_allowed ) { $has_allowed_roles = true; }
			}
			
			// Set the error code and message
			$error = '';
			$message = '';
			
			if( $availability <= 0 ) {
				$error = 'no_availability';
				/* translators: %s = The event title and dates. E.g.: The event "Basketball (Sep, 22nd - 3:00 PM to 6:00 PM)" is no longer available. */
				$message = sprintf( esc_html__( 'The event "%s" is no longer available. Please choose another event.', 'booking-activities' ), $title . ' (' . $dates . ')' );
			} else if( ! $is_qty_sup_to_min ) {
				$error = 'qty_inf_to_min';
				/* translators: %1$s is a variable number of bookings, %2$s is the event title. */
				$message = sprintf( esc_html( _n( 'You want to make %1$s booking of "%2$s"', 'You want to make %1$s bookings of "%2$s"', $args[ 'quantity' ], 'booking-activities' ) ), $args[ 'quantity' ], $title . ' (' . $dates . ')' );
				if( $quantity_already_booked ) {
					/* translators: %1$s and %2$s are variable numbers of bookings, always >= 1. This sentence is preceded by : 'You want to make %1$s booking of "%2$s"' and followed by 'Please choose another event or increase the quantity.' */
					$message .= ' ' . sprintf( esc_html( _n( 'and you have already booked %1$s place, but the minimum number of reservations required per user is %2$s.', 'and you have already booked %1$s places, but the minimum number of reservations required per user is %2$s.', $quantity_already_booked, 'booking-activities' ) ), $quantity_already_booked, $min_quantity );
				} else {
					/* translators: %1$s is a variable number of bookings. This sentence is preceded by : 'You want to make %1$s booking of "%2$s"' and followed by 'Please choose another event or increase the quantity.' */
					$message .= ' ' . sprintf( esc_html__( 'but the minimum number of reservations required per user is %1$s.', 'booking-activities' ), $min_quantity );
				}
				/* translators: %s = quantity (integer). */
				$message .= $min_quantity - $quantity_already_booked > 0 ? ' ' . sprintf( esc_html__( 'Please choose another event or increase the quantity to %s.', 'booking-activities' ), $min_quantity - $quantity_already_booked ) : ' ' . esc_html__( 'Please choose another event.', 'booking-activities' );
			} else if( ! $is_qty_inf_to_max ) {
				$error = 'qty_sup_to_max';
				/* translators: %1$s is a variable number of bookings, %2$s is the event title. */
				$message = sprintf( esc_html( _n( 'You want to make %1$s booking of "%2$s"', 'You want to make %1$s bookings of "%2$s"', $args[ 'quantity' ], 'booking-activities' ) ), $args[ 'quantity' ], $title . ' (' . $dates . ')' );
				if( $quantity_already_booked ) {
					/* translators: %1$s and %2$s are variable numbers of bookings, always >= 1. This sentence is preceded by : 'You want to make %1$s booking of "%2$s"' and followed by 'Please choose another event or decrease the quantity.' */
					$message .= ' ' . sprintf( esc_html( _n( 'but you have already booked %1$s place and the maximum number of reservations allowed per user is %2$s.', 'but you have already booked %1$s places and the maximum number of reservations allowed per user is %2$s.', $quantity_already_booked, 'booking-activities' ) ), $quantity_already_booked, $max_quantity );
				} else {
					/* translators: %1$s is a variable number of bookings. This sentence is preceded by : 'You want to make %1$s booking of "%2$s"' and followed by 'Please choose another event or decrease the quantity.' */
					$message .= ' ' . sprintf( esc_html__( 'but the maximum number of reservations allowed per user is %1$s.', 'booking-activities' ), $max_quantity );
				}
				/* translators: %s = quantity (integer). */
				$message .= $max_quantity - $quantity_already_booked > 0  ? ' ' . sprintf( esc_html__( 'Please choose another event or decrease the quantity to %s.', 'booking-activities' ), $max_quantity - $quantity_already_booked ) : ' ' . esc_html__( 'Please choose another event.', 'booking-activities' );
			} else if( ! $is_users_inf_to_max ) {
				$error = 'users_sup_to_max';
				/* translators: %s = The event title and dates. E.g.: The event "Basketball (Sep, 22nd - 3:00 PM to 6:00 PM)" has reached the maximum number of users allowed. */
				$message = sprintf( esc_html__( 'The event "%s" has reached the maximum number of users allowed. Bookings from other users are no longer accepted. Please choose another event.', 'booking-activities' ), $title . ' (' . $dates . ')' );
			} else if( ! $is_qty_inf_to_avail ) {
				$error = 'qty_sup_to_avail';
				/* translators: %1$s is a variable number of bookings, %2$s is the event title. */
				$message = sprintf( esc_html( _n( 'You want to make %1$s booking of "%2$s"', 'You want to make %1$s bookings of "%2$s"', $args[ 'quantity' ], 'booking-activities' ) ), $args[ 'quantity' ], $title . ' (' . $dates . ')' )
				         /* translators: %s is the number of available places */
				         . ' ' . sprintf( esc_html( _n( 'but only %s is available on this time slot.', 'but only %s are available on this time slot. ', $availability, 'booking-activities' ) ), $availability )
				         . ' ' . esc_html__( 'Please choose another event or decrease the quantity.', 'booking-activities' );
			} else if( ! $has_allowed_roles ) {
				$error = 'role_not_allowed';
				if( is_user_logged_in() ) {
					/* translators: %s = The event title and dates. E.g.: The event "Basketball (Sep, 22nd - 3:00 PM to 6:00 PM)" is not available in your user category. */
					$message = sprintf( esc_html__( 'The event "%s" is not available in your user category. Please choose another event.', 'booking-activities' ), $title . ' (' . $dates . ')' );
				} else {
					/* translators: %s = The event title and dates. E.g.: The event "Basketball (Sep, 22nd - 3:00 PM to 6:00 PM)" is restricted to certain categories of users. */
					$message = sprintf( esc_html__( 'The event "%s" is restricted to certain categories of users. Please log in first.', 'booking-activities' ), $title . ' (' . $dates . ')' );
				}
			}
			
			if( $error ) {
				if( ! isset( $validated[ 'messages' ][ $error ] ) ) { $validated[ 'messages' ][ $error ] = array(); }
				$validated[ 'messages' ][ $error ][] = $message;
			}
			
			// Allow plugins to validate each picked event too
			$picked_events[ $i ][ 'args' ] = array_merge( $picked_events[ $i ][ 'args' ], array(
				'title'         => $title,
				'start'         => $event_start,
				'end'           => $event_end,
				'quantity'      => $args[ 'quantity' ],
				'event'         => $group_id ? $group : $event,
				'activity_meta' => $activity_meta
			) );
			$validated = apply_filters( 'bookacti_validate_picked_event', $validated, $picked_events[ $i ], $args );
		}
	}
	
	// If no errors were found, return success
	if( ! $validated[ 'messages' ] ) { 
		$validated[ 'status' ] = 'success';
		$validated[ 'error' ]  = '';
	}
	
	// Return picked events with enhanced data too
	$validated[ 'picked_events' ] = $picked_events;
	
	return apply_filters( 'bookacti_validate_picked_events', $validated, $picked_events, $args );
}


/**
 * Add availability data to picked events, in the (new) 'args' entry of each picked events
 * such as the total availability, the remaining availability, and the number of booking per user
 * @since 1.9.2
 * @version 1.12.0
 * @param array $picked_events
 * @return array
 */
function bookacti_get_picked_events_availability( $picked_events ) {
	// Keep one entry per event
	$single_picked_events = bookacti_reconstruct_picked_events_array( $picked_events );
	
	// Get the number of bookings per event per user and add these data to $single_picked_events
	$single_picked_events = bookacti_get_number_of_bookings_per_event_per_user( $single_picked_events );
	
	// Compute availability (once per group)
	$picked_events_availability_data = array();
	foreach( $single_picked_events as $i => $single_picked_event ) {
		$index = $single_picked_event[ 'group_id' ] <= 0 ? 'E' . $single_picked_event[ 'id' ] . $single_picked_event[ 'start' ] . $single_picked_event[ 'end' ] : 'G' . $single_picked_event[ 'group_id' ] . $single_picked_event[ 'group_date' ];
		
		if( ! isset( $picked_events_availability_data[ $index ] ) ) {
			$picked_events_availability_data[ $index ] = array(
				'total_availability' => $single_picked_event[ 'total_availability' ],
				'bookings_nb_per_user' => $single_picked_event[ 'bookings_nb_per_user' ],
				'availability' => 999999999 // this is a temporary value
			);
		}
		
		// Single event
		if( $single_picked_event[ 'group_id' ] <= 0 ) {
			// Sum the quantities booked by each users to get the total number of bookings made for this event
			$event_bookings_nb = 0;
			foreach( $single_picked_event[ 'bookings_nb_per_user' ] as $user_id => $bookings_nb ) {
				$event_bookings_nb += $bookings_nb;
			}

			$picked_events_availability_data[ $index ][ 'availability' ] = $single_picked_event[ 'total_availability' ] - $event_bookings_nb;
		}

		// Groups of events
		else {
			// Sum the quantities booked by each users to get the total number of bookings made for this event
			$grouped_event_bookings_nb = 0;
			foreach( $single_picked_event[ 'bookings_nb_per_user' ] as $user_id => $bookings_nb ) {
				$grouped_event_bookings_nb += $bookings_nb;
				
				// Keep the max number of bookings for each user, regardless of the event
				if( ! isset( $picked_events_availability_data[ $index ][ 'bookings_nb_per_user' ][ $user_id ] )
				||  ( isset( $picked_events_availability_data[ $index ][ 'bookings_nb_per_user' ][ $user_id ] ) && $picked_events_availability_data[ $index ][ 'bookings_nb_per_user' ][ $user_id ] < $bookings_nb ) ) {
					$picked_events_availability_data[ $index ][ 'bookings_nb_per_user' ][ $user_id ] = $bookings_nb;
				}
			}
			
			// Keep the lowest total availability among the grouped events
			if( $picked_events_availability_data[ $index ][ 'total_availability' ] > $single_picked_event[ 'total_availability' ] ) {
				$picked_events_availability_data[ $index ][ 'total_availability' ] = $single_picked_event[ 'total_availability' ];
			}
			
			// Keep the lowest remaing number of places among the grouped events
			$grouped_event_availability = $single_picked_event[ 'total_availability' ] - $grouped_event_bookings_nb;
			if( $picked_events_availability_data[ $index ][ 'availability' ] > $grouped_event_availability ) {
				$picked_events_availability_data[ $index ][ 'availability' ] = $grouped_event_availability;
			}
		}
	}
	
	// Fill each picked events with the corresponding availaibilities values 
	foreach( $picked_events as $i => $picked_event ) {
		if( ! isset( $picked_events[ $i ][ 'args' ] ) ) { $picked_events[ $i ][ 'args' ] = array( 'total_availability' => 0, 'availability' => 0, 'bookings_nb_per_user' => array() ); }

		// Make it work for both grouped picked events and single picked events format
		$picked_event_index = '';
		if( $picked_event[ 'group_id' ] ) {
			$picked_event_index = 'G' . $picked_event[ 'group_id' ] . $picked_event[ 'group_date' ];
		} else if( ! empty( $picked_event[ 'events' ] ) ) {
			$picked_event_index = 'E' . $picked_event[ 'events' ][ 0 ][ 'id' ] . $picked_event[ 'events' ][ 0 ][ 'start' ] . $picked_event[ 'events' ][ 0 ][ 'end' ];
		} else if( ! empty( $picked_event[ 'id' ] ) ) {
			$picked_event_index = 'E' . $picked_event[ 'id' ] . $picked_event[ 'start' ] . $picked_event[ 'end' ];
		}
			
		foreach( $single_picked_events as $single_picked_event ) {
			$index = $single_picked_event[ 'group_id' ] <= 0 ? 'E' . $single_picked_event[ 'id' ] . $single_picked_event[ 'start' ] . $single_picked_event[ 'end' ] : 'G' . $single_picked_event[ 'group_id' ] . $single_picked_event[ 'group_date' ];
			if( $picked_event_index === $index && isset( $picked_events_availability_data[ $index ] ) ) {
				$picked_events[ $i ][ 'args' ][ 'total_availability' ]   = $picked_events_availability_data[ $index ][ 'total_availability' ];
				$picked_events[ $i ][ 'args' ][ 'availability' ]         = intval( $picked_events_availability_data[ $index ][ 'availability' ] );
				$picked_events[ $i ][ 'args' ][ 'bookings_nb_per_user' ] = $picked_events_availability_data[ $index ][ 'bookings_nb_per_user' ];
				break;
			}
		}
	}
	
	return $picked_events;
}


/**
 * Check if a picked event exists in an array of events
 * @since 1.12.0 (was bookacti_is_existing_event)
 * @param array $picked_event
 * @param array $occurrences
 * @return boolean
 */
function bookacti_picked_event_exists( $picked_event, $occurrences ) {
	$event_exists = false;
	foreach( $occurrences as $occurrence ) {
		if( intval( $picked_event[ 'id' ] ) === intval( $occurrence[ 'id' ] )
		&&  $picked_event[ 'start' ] === $occurrence[ 'start' ]
		&&  $picked_event[ 'end' ] === $occurrence[ 'end' ] ) {
			$event_exists = true;
			break;
		}
	}
	return apply_filters( 'bookacti_picked_event_exists', $event_exists, $picked_event, $occurrences );
}


/**
 * Check if a picked group of events exists in an array of group of events
 * @since 1.12.0
 * @param array $picked_event_group
 * @param array $occurrences
 * @return boolean
 */
function bookacti_picked_group_of_events_exists( $picked_event_group, $occurrences ) {
	$group_exists = false;
	$group_date = $picked_event_group[ 'group_date' ];
	if( isset( $occurrences[ $group_date ] ) ) {
		// Check if there are the same number of picked events as in the group
		if( count( $occurrences[ $group_date ] ) === count( $picked_event_group[ 'events' ] ) ) {
			// Check if all the events of the group are picked
			$are_picked = true;
			foreach( $occurrences[ $group_date ] as $group_event ) {
				$is_picked = false;
				foreach( $picked_event_group[ 'events' ] as $picked_event ) {
					if( intval( $picked_event[ 'id' ] ) === intval( $group_event[ 'id' ] )
					&&  $picked_event[ 'start' ] === $group_event[ 'start' ]
					&&  $picked_event[ 'end' ] === $group_event[ 'end' ] ) {
						$is_picked = true; break;
					}
				}
				if( ! $is_picked ) { $are_picked = false; break; }
			}
			$group_exists = $are_picked;
		}
	}
	return apply_filters( 'bookacti_picked_group_of_events_exists', $group_exists, $picked_event_group, $occurrences );
}


/**
 * Check if an event can be book with the given form
 * @since 1.12.0 (was bookacti_is_event_available_on_form)
 * @version 1.17.0
 * @param array $picked_event
 * @param array $event_data
 * @param int $form_id
 * @return array
 */
function bookacti_is_picked_event_available_on_form( $picked_event, $event_data, $form_id ) {
	$validated = array( 'status' => 'failed', 'messages' => array() );
	
	// Check if the event exists
	if( ! $event_data ) {
		$validated[ 'messages' ][ 'unknown_event' ] = array( esc_html__( 'Invalid event ID.', 'booking-activities' ) );
	}
	
	// Check if the form exists and if it has a calendar field (compulsory)
	$calendar_data = bookacti_get_form_field_data_by_name( $form_id, 'calendar' );
	if( ! $calendar_data ) {
		$validated[ 'messages' ][ 'invalid_form' ] = array( esc_html__( 'Failed to retrieve the requested form data.', 'booking-activities' ) );
	}
	
	// If the form calendar doesn't have the event template or the event activity
	$template_ids = ! empty( $calendar_data[ 'calendars' ] ) ? bookacti_ids_to_array( $calendar_data[ 'calendars' ] ) : array();
	$activity_ids = ! empty( $calendar_data[ 'activities' ] ) ? bookacti_ids_to_array( $calendar_data[ 'activities' ] ) : array();
	$template_id  = ! empty( $event_data[ 'template_id' ] ) ? intval( $event_data[ 'template_id' ] ) : 0;
	$activity_id  = ! empty( $event_data[ 'activity_id' ] ) ? intval( $event_data[ 'activity_id' ] ) : 0;
	
	if( ( $template_ids && ! in_array( $template_id, $template_ids, true ) )
	||  ( $activity_ids && ! in_array( $activity_id, $activity_ids, true ) ) ) {
		$validated[ 'messages' ][ 'event_not_in_form' ] = array( esc_html__( 'The selected event is not supposed to be available on this form.', 'booking-activities' ) );
	}
	
	// If the form calendar have groups, with no possibility to book a single event
	$category_ids         = isset( $calendar_data[ 'group_categories' ] ) && is_array( $calendar_data[ 'group_categories' ] ) && ! in_array( 'none', $calendar_data[ 'group_categories' ], true ) ? bookacti_ids_to_array( $calendar_data[ 'group_categories' ] ) : array( 'none' );
	$groups_single_events = ! empty( $calendar_data[ 'groups_single_events' ] );
	$groups_only          = ! empty( $calendar_data[ 'groups_only' ] );
	
	if( ! in_array( 'none', $category_ids, true ) && ! $groups_single_events ) {
		if( $groups_only ) {
			$validated[ 'messages' ][ 'single_event_not_allowed' ] = array( esc_html__( 'You cannot book single events with this form, you must select a group of events.', 'booking-activities' ) );
		} else {
			// Get the event template's groups
			$groups_interval = bookacti_sanitize_events_interval( array( 'start' => $picked_event[ 'start' ], 'end' => $picked_event[ 'end' ] ) );
			$groups          = bookacti_get_groups_of_events( array( 'templates' => array( $template_id ), 'group_categories' => $category_ids, 'interval' => $groups_interval, 'interval_started' => 1, 'past_events' => 1 ) );
			
			// Check if the event belongs to a group
			$is_in_group = false;
			foreach( $groups[ 'groups' ] as $group_id => $groups_per_date ) {
				foreach( $groups_per_date as $group_date => $group_events ) {
					if( bookacti_picked_event_exists( $picked_event, $group_events ) ) {
						$is_in_group = true;
						break;
					}
				}
			}
			
			// If the event is part of a group, it should not be selected alone
			if( $is_in_group ) {
				$validated[ 'messages' ][ 'single_event_not_allowed' ] = array( esc_html__( 'The selected event is part of a group and cannot be booked alone.', 'booking-activities' ) );
			}
		}
	}
	
	$timezone                  = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$event_start_dt            = new DateTime( $picked_event[ 'start' ], $timezone );
	$event_end_dt              = new DateTime( $picked_event[ 'end' ], $timezone );
	$days_off                  = ! empty( $calendar_data[ 'days_off' ] ) && is_array( $calendar_data[ 'days_off' ] ) ? $calendar_data[ 'days_off' ] : array();
	$started_days_off_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_days_off_bookable' );
	
	if( $days_off ) {
		$date_format = get_option( 'date_format' );
		foreach( $days_off as $off_period ) {
			$off_from = new DateTime( $off_period[ 'from' ] . ' 00:00:00', $timezone );
			$off_to   = new DateTime( $off_period[ 'to' ] . ' 23:59:59', $timezone );
			if( ( $event_start_dt >= $off_from && $event_start_dt <= $off_to ) 
			||  ( ! $started_days_off_bookable && $event_start_dt < $off_from && $event_end_dt > $off_from ) ) {
				$off_from_formatted = bookacti_format_datetime( $off_from->format( 'Y-m-d H:i:s' ), $date_format );
				$off_to_formatted   = bookacti_format_datetime( $off_to->format( 'Y-m-d H:i:s' ), $date_format );
				
				if( ! isset( $validated[ 'messages' ][ 'event_in_days_off' ] ) ) {
					$validated[ 'messages' ][ 'event_in_days_off' ] = array();
				}
				
				if( $off_from_formatted === $off_to_formatted ) {
					/* translators: %s is a formatted date and time (e.g.: "February 15, 2022 11:06 am") */
					$validated[ 'messages' ][ 'event_in_days_off' ][] = sprintf( esc_html__( 'You cannot book an event taking place on %s.', 'booking-activities' ), $off_from_formatted );
				} else {
					/* translators: %1$s and %2$s are formatted dates and times (e.g.: "February 15, 2022 11:06 am") */
					$validated[ 'messages' ][ 'event_in_days_off' ][] = sprintf( esc_html__( 'You cannot book an event taking place between %1$s and %2$s.', 'booking-activities' ), $off_from_formatted, $off_to_formatted );
				}
			}
		}
	}
	
	// Check if the event is past or has started
	$past_events_bookable    = ! empty( $calendar_data[ 'past_events' ] ) && ! empty( $calendar_data[ 'past_events_bookable' ] );
	$started_events_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_events_bookable' );
	$current_time            = new DateTime( 'now', $timezone );
	if( ! $past_events_bookable && $event_start_dt < $current_time
	&& ! ( $started_events_bookable && $event_end_dt > $current_time ) ) {
		$validated[ 'messages' ][ 'is_past' ] = array( esc_html__( 'You cannot book a past event.', 'booking-activities' ) );
	}
	
	// Check if the event is in the availability period
	$availability_period = $calendar_data ? bookacti_get_calendar_field_availability_period( $calendar_data ) : array();
	$calendar_start_dt   = ! empty( $availability_period[ 'start' ] ) ? new DateTime( $availability_period[ 'start' ], $timezone ) : false;
	$calendar_end_dt     = ! empty( $availability_period[ 'end' ] ) ? new DateTime( $availability_period[ 'end' ], $timezone ) : false;
	$date_format         = bookacti_get_message( 'date_format_long' );
	
	if( $calendar_start_dt && $event_start_dt < $calendar_start_dt && $event_start_dt > $current_time ) {
		$datetime_formatted = bookacti_format_datetime( $calendar_start_dt->format( 'Y-m-d H:i:s' ), $date_format );
		/* translators: %s is a formatted date and hour (e.g.: "January 20, 2018 10:53 am") */
		$validated[ 'messages' ][ 'starts_before_availability_period' ] = array( sprintf( esc_html__( 'You cannot book an event starting before %s.', 'booking-activities' ), $datetime_formatted ) );
	}
	
	if( $calendar_end_dt && $event_start_dt > $calendar_end_dt ) {
		$datetime_formatted = bookacti_format_datetime( $calendar_end_dt->format( 'Y-m-d H:i:s' ), $date_format );
		/* translators: %s is a formatted date and time (e.g.: "January 20, 2018 10:53 am") */
		$validated[ 'messages' ][ 'starts_after_availability_period' ] = array( sprintf( esc_html__( 'You cannot book an event starting after %s.', 'booking-activities' ), $datetime_formatted ) );
	}
	
	if( ! $validated[ 'messages' ] ) {
		$validated[ 'status' ] = 'success';
	}
	
	return apply_filters( 'bookacti_is_picked_event_available_on_form', $validated, $picked_event, $event_data, $form_id );
}


/**
 * Check if a group of events can be book with the given form
 * @since 1.12.0 (was bookacti_is_group_of_events_available_on_form)
 * @version 1.17.0
 * @param array $picked_event_group
 * @param array $group_data
 * @param int $form_id
 * @return array
 */
function bookacti_is_picked_group_of_events_available_on_form( $picked_event_group, $group_data, $form_id ) {
	$validated = array( 'status' => 'failed', 'messages' => array() );
	
	// Check if the group exists
	if( ! $group_data ) {
		$validated[ 'messages' ][ 'unknown_group_of_events' ] = array( esc_html__( 'Invalid group of events ID.', 'booking-activities' ) );
	}
	
	// Check if the form exists and if it has a calendar field (compulsory)
	$calendar_data = bookacti_get_form_field_data_by_name( $form_id, 'calendar' );
	if( ! $calendar_data ) {
		$validated[ 'messages' ][ 'invalid_form' ] = array( esc_html__( 'Failed to retrieve the requested form data.', 'booking-activities' ) );
	}
	
	// If the form calendar doesn't have the event template or the event activity
	$template_ids = ! empty( $calendar_data[ 'calendars' ] ) ? bookacti_ids_to_array( $calendar_data[ 'calendars' ] ) : array();
	$category_ids = isset( $calendar_data[ 'group_categories' ] ) && is_array( $calendar_data[ 'group_categories' ] ) && ! in_array( 'none', $calendar_data[ 'group_categories' ], true ) ? bookacti_ids_to_array( $calendar_data[ 'group_categories' ] ) : array( 'none' );
	$template_id  = ! empty( $group_data[ 'template_id' ] ) ? intval( $group_data[ 'template_id' ] ) : 0;
	$category_id  = ! empty( $group_data[ 'category_id' ] ) ? intval( $group_data[ 'category_id' ] ) : 0;
	
	// If the form calendar doesn't have the group of events' template
	if( $template_ids && ! in_array( $template_id, $template_ids, true ) ) {
		$validated[ 'messages' ][ 'events_not_in_form' ] = array( esc_html__( 'The selected events are not supposed to be available on this form.', 'booking-activities' ) );
	}
	
	// If the form calendar doesn't have groups
	if( in_array( 'none', $category_ids, true ) ) {
		$validated[ 'messages' ][ 'groups_not_allowed' ] = array( esc_html__( 'You cannot book groups of events with this form, you must select a single event.', 'booking-activities' ) );
	}

	// If the form calendar have groups
	else {
		// If the categories array is empty, it means "take all categories"
		if( ! $category_ids ) {
			$category_ids = bookacti_ids_to_array( bookacti_get_group_category_ids_by_template( array( $group_data[ 'template_id' ] ) ) );
		}

		// Check if the group of event category is available on this form
		if( ! in_array( $category_id, $category_ids, true ) ) {
			$validated[ 'messages' ][ 'group_not_in_form' ] = array( esc_html__( 'The selected goup of events is not supposed to be available on this form.', 'booking-activities' ) );
		}
	}
	
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$days_off = ! empty( $calendar_data[ 'days_off' ] ) && is_array( $calendar_data[ 'days_off' ] ) ? $calendar_data[ 'days_off' ] : array();
	$started_days_off_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_days_off_bookable' );
	
	if( $days_off ) {
		$date_format = get_option( 'date_format' );
		foreach( $picked_event_group[ 'events' ] as $grouped_event ) {
			$grouped_event_start_dt = new DateTime( $grouped_event[ 'start' ], $timezone );
			$grouped_event_end_dt   = new DateTime( $grouped_event[ 'end' ], $timezone );
			foreach( $days_off as $off_period ) {
				$off_from = new DateTime( $off_period[ 'from' ] . ' 00:00:00', $timezone );
				$off_to   = new DateTime( $off_period[ 'to' ] . ' 23:59:59', $timezone );
				if( ( $grouped_event_start_dt >= $off_from && $grouped_event_start_dt <= $off_to )
				||  ( ! $started_days_off_bookable && $grouped_event_start_dt < $off_from && $grouped_event_end_dt > $off_from ) ) {
					$off_from_formatted = bookacti_format_datetime( $off_from->format( 'Y-m-d H:i:s' ), $date_format );
					$off_to_formatted   = bookacti_format_datetime( $off_to->format( 'Y-m-d H:i:s' ), $date_format );
					
					if( ! isset( $validated[ 'messages' ][ 'event_in_days_off' ] ) ) {
						$validated[ 'messages' ][ 'event_in_days_off' ] = array();
					}
					
					if( $off_from_formatted === $off_to_formatted ) {
						/* translators: %s is a formatted date and time (e.g.: "February 15, 2022 11:06 am") */
						$validated[ 'messages' ][ 'event_in_days_off' ][] = sprintf( esc_html__( 'You cannot book a group if any of its events takes place on %s.', 'booking-activities' ), $off_from_formatted );
					} else {
						/* translators: %1$s and %2$s are formatted dates and times (e.g.: "February 15, 2022 11:06 am") */
						$validated[ 'messages' ][ 'event_in_days_off' ][] = sprintf( esc_html__( 'You cannot book a group if any of its events takes place between %1$s and %2$s.', 'booking-activities' ), $off_from_formatted, $off_to_formatted );
					}
				}
			}
		}
	}
	
	// Check if the group of events is past
	$past_events_bookable    = ! empty( $calendar_data[ 'past_events' ] ) && ! empty( $calendar_data[ 'past_events_bookable' ] );
	$started_groups_bookable = isset( $group_data[ 'settings' ][ 'started_groups_bookable' ] ) && in_array( $group_data[ 'settings' ][ 'started_groups_bookable' ], array( 0, 1, '0', '1', true, false ), true ) ? intval( $group_data[ 'settings' ][ 'started_groups_bookable' ] ) : bookacti_get_setting_value( 'bookacti_general_settings', 'started_groups_bookable' );
	$last_picked_event       = end( $picked_event_group[ 'events' ] );
	$first_picked_event      = reset( $picked_event_group[ 'events' ] );
	$group_start_dt          = new DateTime( $first_picked_event[ 'start' ], $timezone );
	$group_last_start_dt     = new DateTime( $last_picked_event[ 'start' ], $timezone );
	$group_end_dt            = new DateTime( $last_picked_event[ 'end' ], $timezone );
	$current_time            = new DateTime( 'now', $timezone );
	if( ! $past_events_bookable && $group_start_dt < $current_time
	&& ! ( $started_groups_bookable && $group_end_dt > $current_time ) ) {
		$validated[ 'messages' ][ 'is_past' ] = array( esc_html__( 'You cannot book a group of events if any of its events is past.', 'booking-activities' ) );
	}
	
	// Check if the group of events is in the availability period
	$availability_period = $calendar_data ? bookacti_get_calendar_field_availability_period( $calendar_data ) : array();
	$calendar_start_dt   = ! empty( $availability_period[ 'start' ] ) ? new DateTime( $availability_period[ 'start' ], $timezone ) : false;
	$calendar_end_dt     = ! empty( $availability_period[ 'end' ] ) ? new DateTime( $availability_period[ 'end' ], $timezone ) : false;
	$date_format         = bookacti_get_message( 'date_format_long' );
	
	if( $calendar_start_dt && $group_start_dt < $calendar_start_dt && $group_start_dt > $current_time ) {
		$datetime_formatted = bookacti_format_datetime( $calendar_start_dt->format( 'Y-m-d H:i:s' ), $date_format );
		/* translators: %s is a formatted date (e.g.: "January 20, 2018 10:53 am") */
		$validated[ 'messages' ][ 'starts_before_availability_period' ] = array( sprintf( esc_html__( 'You cannot book a group if any of its events starts before %s.', 'booking-activities' ), $datetime_formatted ) );
	}
	
	if( $calendar_end_dt && $group_last_start_dt > $calendar_end_dt ) {
		$datetime_formatted = bookacti_format_datetime( $calendar_end_dt->format( 'Y-m-d H:i:s' ), $date_format );
		/* translators: %s is a formatted date (e.g.: "January 20, 2018 10:53 am") */
		$validated[ 'messages' ][ 'starts_after_availability_period' ] = array( sprintf( esc_html__( 'You cannot book a group if any of its events starts after %s.', 'booking-activities' ), $datetime_formatted ) );
	}
	
	if( ! $validated[ 'messages' ] ) {
		$validated[ 'status' ] = 'success';
	}
	
	return apply_filters( 'bookacti_is_picked_group_of_events_available_on_form', $validated, $picked_event_group, $group_data, $form_id );
}


/**
 * Book picked events
 * @since 1.16.42
 * @param array $picked_events
 * @param array $booking_form_values
 * @return array
 */
function bookacti_book_picked_events( $picked_events, $booking_form_values ) {
	$return_array = array( 'bookings' => array(), 'booking_ids' => array(), 'booking_group_ids' => array() );
	
	// Keep one entry per group
	$picked_events = bookacti_format_picked_events( $picked_events, true );
	
	foreach( $picked_events as $picked_event ) {
		// Single Booking
		if( ! $picked_event[ 'group_id' ] ) {
			$booking_data = bookacti_sanitize_booking_data( array_merge( array(
				'event_id'    => $picked_event[ 'events' ][ 0 ][ 'id' ],
				'event_start' => $picked_event[ 'events' ][ 0 ][ 'start' ],
				'event_end'   => $picked_event[ 'events' ][ 0 ][ 'end' ],
			), $booking_form_values ) );

			$booking_id = bookacti_insert_booking( $booking_data );

			if( $booking_id ) {
				do_action( 'bookacti_picked_event_booking_inserted', $booking_id, $picked_event, $booking_form_values );
				$return_array[ 'bookings' ][] = array( 'id' => $booking_id, 'type' => 'single', 'picked_event' => $picked_event );
				$return_array[ 'booking_ids' ][] = $booking_id;
			}
		}

		// Booking group
		else {
			// Book all events of the group
			$booking_group_data = bookacti_sanitize_booking_group_data( array_merge( array( 
				'event_group_id' => $picked_event[ 'group_id' ],
				'group_date'     => $picked_event[ 'group_date' ],
				'grouped_events' => $picked_event[ 'events' ]
			), $booking_form_values ) );

			$booking_group_id = bookacti_book_group_of_events( $booking_group_data );

			if( $booking_group_id ) {
				do_action( 'bookacti_picked_event_booking_inserted', $booking_group_id, $picked_event, $booking_form_values );
				$return_array[ 'bookings' ][] = array( 'id' => $booking_group_id, 'type' => 'group', 'picked_event' => $picked_event );
				$return_array[ 'booking_group_ids' ][] = $booking_group_id;
			}
		}
	}
	
	return apply_filters( 'bookacti_book_picked_events', $return_array, $picked_events, $booking_form_values );
}




/***** EVENTS *****/

/**
 * Get array of events from raw events from database
 * @since 1.2.2
 * @version 1.17.0
 * @param array $events Array of objects events from database
 * @param array $raw_args {
 *  @type array $interval array( 'start' => 'Y-m-d H:i:s', 'end' => 'Y-m-d H:i:s' )
 *  @type boolean $interval_started Whether to retrieve started events in interval
 *  @type boolean $started_events Whether to retrieve started events (ongoing events that have started in the past)
 *  @type boolean $past_events Whether to compute past events
 *  @type boolean $skip_exceptions Whether to retrieve occurrence on exceptions
 *  @type boolean $bounding_only Whether to retrieve the first and the last events only
 *  @type boolean $data_only Whether to retrieve the events data only, not occurrences
 * }
 * @return array
 */
function bookacti_get_events_array_from_db_events( $events, $raw_args = array() ) {
	$events_array = array( 'data' => array(), 'events' => array() );
	if( ! $events ) { return $events_array; }
	
	$default_args = array(
		'interval'         => array(),
		'interval_started' => 0,
		'started_events'   => -1,
		'past_events'      => 0,
		'skip_exceptions'  => 1,
		'bounding_only'    => 0,
		'data_only'        => 0
	);
	$args = wp_parse_args( $raw_args, $default_args );
	
	// Get event ids
	$event_ids = array();
	foreach( $events as $event ) { 
		$event_id = ! empty( $event->event_id ) ? intval( $event->event_id ) : ( ! empty( $event->id ) ? intval( $event->id ) : 0 );
		if( $event_id ) { $event_ids[] = $event_id; }
	}
	
	// Keep only the first and the last events
	if( $args[ 'bounding_only' ] && ! $args[ 'data_only' ] ) {
		$events = bookacti_get_bounding_events_from_db_events( $events, $args );
	}
	if( ! $events ) { return $events_array; }
	
	// Get event meta
	$events_meta = bookacti_get_metadata( 'event', $event_ids );
	
	foreach( $events as $event ) {
		$event->repeat_exceptions = ! empty( $event->repeat_exceptions ) ? maybe_unserialize( $event->repeat_exceptions ) : array();
		if( ! is_array( $event->repeat_exceptions ) ) { $event->repeat_exceptions = array(); }
		
		$event_id = ! empty( $event->event_id ) ? intval( $event->event_id ) : ( ! empty( $event->id ) ? intval( $event->id ) : 0 );
		$event_fc_data = array(
			'id'      => $event_id,
			'title'   => ! empty( $event->title ) ? apply_filters( 'bookacti_translate_text', $event->title ) : '',
			'start'   => $event->start,
			'end'     => $event->end,
			'color'   => $event->color
		);

		$event_bookacti_data = array(
			'multilingual_title' => $event->title,
			'template_id'        => intval( $event->template_id ),
			'activity_id'        => intval( $event->activity_id ),
			'availability'       => intval( $event->availability ),
			'repeat_freq'        => $event->repeat_freq,
			'repeat_step'        => $event->repeat_step,
			'repeat_on'          => $event->repeat_on,
			'repeat_from'        => $event->repeat_from,
			'repeat_to'          => $event->repeat_to,
			'repeat_exceptions'  => $event->repeat_exceptions,
			'delta_days'         => abs( intval( $event->delta_days ) ),
			'settings'           => isset( $events_meta[ $event_id ] ) ? $events_meta[ $event_id ] : array(),
		);
		
		// Build events data array
		$events_array[ 'data' ][ $event_id ] = array_merge( $event_fc_data, $event_bookacti_data );
		
		// Build events array
		if( ! $args[ 'data_only' ] ) {
			if( $event->repeat_freq === 'none' ) {
				$events_array[ 'events' ][] = array_merge( $event_fc_data, array( 'activity_id' => intval( $event->activity_id ), 'is_available' => true ) );
			} else {
				$new_occurrences          = bookacti_get_occurrences_of_repeated_event( $event, $args );
				$events_array[ 'events' ] = array_merge( $events_array[ 'events' ], $new_occurrences );
			}
		}
	}
	
	return $events_array;
}


/**
 * Keep only the first and the last events
 * @since 1.8.0
 * @version 1.17.0
 * @param array $events
 * @param array $raw_args {
 *  @type array $interval array( 'start' => 'Y-m-d H:i:s', 'end' => 'Y-m-d H:i:s' )
 *  @type boolean $interval_started Whether to retrieve started events in interval
 *  @type boolean $started_events Whether to retrieve started events (ongoing events that have started in the past)
 *  @type boolean $past_events Whether to include past events
 *  @type boolean $skip_exceptions Whether to retrieve occurrence on exceptions
 * }
 * @return array
 */
function bookacti_get_bounding_events_from_db_events( $events, $raw_args = array() ) {
	if( ! $events ) { return array(); }
	
	$default_args = array(
		'interval'         => array(),
		'interval_started' => 0,
		'started_events'   => -1,
		'past_events'      => 0,
		'skip_exceptions'  => 1
	);
	$args = wp_parse_args( $raw_args, $default_args );
	$args[ 'bounding_only' ] = 1;
	
	$bounding_dates = array();
	$bounding_events = array();
	$min_event = false;
	$max_event = false;
	
	foreach( $events as $event ) {
		$event->repeat_exceptions = ! empty( $event->repeat_exceptions ) ? maybe_unserialize( $event->repeat_exceptions ) : array();
		if( ! is_array( $event->repeat_exceptions ) ) { $event->repeat_exceptions = array(); }
		
		$event_id = ! empty( $event->event_id ) ? intval( $event->event_id ) : ( ! empty( $event->id ) ? intval( $event->id ) : 0 );
		$single_events = array();
		
		// For repeated events, generate the first and the last occurrence of the interval
		if( ! empty( $event->repeat_freq ) && $event->repeat_freq !== 'none' && ! empty( $event->repeat_from ) && ! empty( $event->repeat_to ) ) { 
			$event_start_dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $event->start );
			$event_end_dt   = DateTime::createFromFormat( 'Y-m-d H:i:s', $event->end );
			$duration       = bookacti_php_date_interval_in_seconds( $event_start_dt->diff( $event_end_dt, true ) );
			$from_dt        = DateTime::createFromFormat( 'Y-m-d H:i:s', $event->repeat_from . ' ' . $event_start_dt->format( 'H:i:s' ) );
			$to_dt          = DateTime::createFromFormat( 'Y-m-d H:i:s', $event->repeat_to . ' ' . $event_start_dt->format( 'H:i:s' ) );
			$to_dt->add( $duration );
			
			// Skip that event if it is fully included in bounding dates
			if( ! empty( $bounding_dates[ 'first' ] ) && $from_dt >= $bounding_dates[ 'first' ]
			 && ! empty( $bounding_dates[ 'last' ] ) && $to_dt <= $bounding_dates[ 'last' ] ) { continue; }
			
			// Get bounding occurrences
			$occurrences = bookacti_get_occurrences_of_repeated_event( $event, $args );
			
			// Add occurrences as single events
			foreach( $occurrences as $occurrence ) {
				$occurrence_object = clone $event;
				$occurrence_object->start = $occurrence[ 'start' ];
				$occurrence_object->end = $occurrence[ 'end' ];
				$occurrence_object->repeat_freq = 'none';
				$occurrence_object->repeat_step = 1;
				$occurrence_object->repeat_on = '';
				$occurrence_object->repeat_from = '';
				$occurrence_object->repeat_to = '';
				$single_events[] = $occurrence_object;
			}
		}
		// For single events, add it as is
		else { $single_events[] = clone $event; }
		
		foreach( $single_events as $single_event ) {
			$single_event->id = $single_event->event_id = $event_id;
			$start_dt         = DateTime::createFromFormat( 'Y-m-d H:i:s', $single_event->start );
			$end_dt           = DateTime::createFromFormat( 'Y-m-d H:i:s', $single_event->end );
			if( empty( $bounding_dates[ 'first' ] ) || ( ! empty( $bounding_dates[ 'first' ] ) && $start_dt < $bounding_dates[ 'first' ] ) ) { $bounding_dates[ 'first' ] = clone $start_dt; $min_event = clone $single_event; }
			if( empty( $bounding_dates[ 'last' ] )  || ( ! empty( $bounding_dates[ 'last' ] )  && $end_dt > $bounding_dates[ 'last' ] ) )    { $bounding_dates[ 'last' ]  = clone $end_dt;   $max_event = clone $single_event; }
		}
	}
	
	$is_same_event = $min_event && $max_event && $min_event->event_id === $max_event->event_id && $min_event->start === $max_event->start;
	if( $min_event ) { $bounding_events[] = $min_event; }
	if( $max_event && ! $is_same_event ) { $bounding_events[] = $max_event; }
	
	return $bounding_events;
}


/**
 * Get occurrences of repeated events
 * @since 1.8.4 (was bookacti_get_occurences_of_repeated_event)
 * @version 1.17.0
 * @param object $event Event data 
 * @param array $raw_args {
 *  @type array $interval array( 'start' => 'Y-m-d H:i:s', 'end' => 'Y-m-d H:i:s' )
 *  @type boolean $interval_started Whether to retrieve started events in interval
 *  @type boolean $started_events Whether to retrieve started events (ongoing events that have started in the past)
 *  @type boolean $past_events Whether to compute past events
 *  @type boolean $skip_exceptions Whether to generate events on repeat exceptions
 *  @type boolean $bounding_only Whether to retrieve the first and the last events only
 * }
 * @return array
 */
function bookacti_get_occurrences_of_repeated_event( $event, $raw_args = array() ) {
	if( ! $event ) { return array(); }
	
	$default_args = array(
		'interval'         => array(),
		'interval_started' => 0,
		'started_events'   => -1,
		'past_events'      => 0,
		'skip_exceptions'  => 1,
		'bounding_only'    => 0
	);
	$args = wp_parse_args( $raw_args, $default_args );
	
	// Get the repeat from and to datetimes, and the repeat interval
	$repeat = bookacti_get_event_repeat_data( $event, $args );
	if( ! $repeat ) { return array(); }
	if( $repeat[ 'from' ] > $repeat[ 'to' ] ) { return array(); }
	
	// Common properties
	$shared_properties = array(
		'id'           => ! empty( $event->event_id ) ? intval( $event->event_id ) : ( ! empty( $event->id ) ? intval( $event->id ) : 0 ),
		'title'        => ! empty( $event->title ) ? apply_filters( 'bookacti_translate_text', $event->title ) : '',
		'color'        => ! empty( $event->color ) ? $event->color : '',
		'activity_id'  => ! empty( $event->activity_id ) ? intval( $event->activity_id ) : 0,
		'is_available' => true
	);
	
	// Init variables to compute occurrences
	$timezone          = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$interval_start    = ! empty( $args[ 'interval' ][ 'start' ] ) ? new DateTime( $args[ 'interval' ][ 'start' ], $timezone ) : false;
	$interval_end      = ! empty( $args[ 'interval' ][ 'end' ] ) ? new DateTime( $args[ 'interval' ][ 'end' ], $timezone ) : false;
	$event_start       = new DateTime( $event->start, $timezone );
	$event_end         = new DateTime( $event->end, $timezone );
	$event_duration    = bookacti_php_date_interval_in_seconds( $event_start->diff( $event_end ) );
	$event_start_time  = substr( $event->start, 11 );
	$repeat_exceptions = ! empty( $event->repeat_exceptions ) && is_array( $event->repeat_exceptions ) ? $event->repeat_exceptions : array();
	
	// Wether to get started events
	$started_events_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_events_bookable' );
	$get_started_events      = ( $args[ 'started_events' ] < 0 && $started_events_bookable ) || $args[ 'started_events' ] > 0;
	$now_dt                  = new DateTime( 'now', $timezone );
	
	// Wether to get events that started before the interval
	$first_occurence_end = $interval_start && $event_end ? new DateTime( $interval_start->format( 'Y-m-d' ) . $event_end->format( ' H:i:s' ), $timezone ) : false;
	if( $first_occurence_end && $first_occurence_end > $interval_start ) {
		if( $args[ 'interval_started' ] || ( ! $args[ 'past_events' ] && $interval_start <= $now_dt && $get_started_events ) ) {
			if( ! empty( $event->delta_days ) ) {
				$interval_start->sub( new DateInterval( 'P' . $event->delta_days . 'D' ) );
			}
			$interval_start->setTime( 00, 00, 00 );
		}
	}
	
	// Permute start and end if start > end
	if( $interval_start && $interval_end && $interval_start > $interval_end ) { $temp_interval_start = clone $interval_start; $interval_start = clone $interval_end; $interval_end = $temp_interval_start; }
	
	// Compute occurrences
	$events     = array();
	$start_loop = clone $repeat[ 'from' ];
	$start_loop->setTime( 00, 00, 00 );
	$end_loop   = clone $repeat[ 'to' ];
	$end_loop->setTime( 23, 59, 59 );
	$loop       = clone $start_loop;
	$iterate    = $loop < $end_loop;
	$operation  = 'add';
	
	while( $iterate ) {
		// Compute start and end dates
		$current_loop = clone $loop;
		$occurrence_start = new DateTime( $current_loop->format( 'Y-m-d' ) . ' ' . $event_start_time, $timezone );
		$occurrence_end = clone $occurrence_start;
		$occurrence_end->add( $event_duration );
		
		// Allow repeat interval to change between each occurrence
		$repeat_interval = is_callable( $repeat[ 'interval' ] ) ? call_user_func_array( $repeat[ 'interval' ], array( $event, $args, $current_loop, $operation ) ) : $repeat[ 'interval' ];
		
		// Increase loop for next iteration
		if( $operation === 'add' ) { $loop->add( $repeat_interval ); $iterate = $loop < $end_loop; } 
		else { $loop->sub( $repeat_interval ); $iterate = $loop > $start_loop; }
		
		// Check if the occurrence is in an exception
		if( $args[ 'skip_exceptions' ] && $repeat_exceptions && bookacti_is_date_in_days_off( $occurrence_start->format( 'Y-m-d' ), $repeat_exceptions ) ) { continue; }
		
		// Check if the occurrence is in the interval to be rendered
		if( $interval_start && $interval_start > $occurrence_start ) { continue; }
		if( $interval_end && $interval_end < $occurrence_start ) { continue; }
		
		// Format start and end dates
		$event_occurrence = apply_filters( 'bookacti_event_occurrence', array(
			'start' => $occurrence_start->format( 'Y-m-d H:i:s' ),
			'end'   => $occurrence_end->format( 'Y-m-d H:i:s' )
		), $event, $args, $current_loop );
		
		
		// Add this occurrence to events array
		if( $event_occurrence ) { 
			$events[] = array_merge( $shared_properties, $event_occurrence );
			// For bounding events, now that we have the first event, start the loop backwards, get the last event, and exit the loop
			if( $args[ 'bounding_only' ] ) {
				if( $operation === 'add' ) { $operation = 'sub'; $loop = clone $end_loop; $iterate = $loop > $start_loop; }
				else { break; }
			}
		}
	}
	
	// Make sure bounding events are not the same
	if( $args[ 'bounding_only' ] && ! empty( $events[ 0 ] ) && ! empty( $events[ 1 ] ) ) {
		if( $events[ 0 ][ 'start' ] === $events[ 1 ][ 'start' ] ) {
			unset( $events[ 1 ] );
		}
	}
	
	return $events;
}


/**
 * Get the event repeat from and to DateTime, and the repeat interval DateInterval (or callable)
 * @since 1.8.0
 * @version 1.17.0
 * @param object $event
 * @param array $args See bookacti_get_occurrences_of_repeated_event documentation
 * @return array {
 *  @type DateTime $from
 *  @type DateTime $to
 *  @type DateInterval|callable $interval
 * }
 */
function bookacti_get_event_repeat_data( $event, $args ) {
	// Init variables to compute repeat from, to and interval
	$started_events_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_events_bookable' );
	$get_started_events    = ( $args[ 'started_events' ] < 0 && $started_events_bookable ) || $args[ 'started_events' ] > 0;
	$timezone              = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$current_time          = new DateTime( 'now', $timezone );
	$event_start           = new DateTime( $event->start, $timezone );
	$event_end             = new DateTime( $event->end, $timezone );
	$repeat_from_date      = $event->repeat_from && $event->repeat_freq && $event->repeat_freq !== 'none' ? $event->repeat_from : substr( $event->start, 0, 10 );
	$repeat_to_date        = $event->repeat_to && $event->repeat_freq && $event->repeat_freq !== 'none' ? $event->repeat_to : substr( $event->start, 0, 10 );
	$repeat_from           = new DateTime( $repeat_from_date . ' 00:00:00', $timezone );
	$repeat_to             = new DateTime( $repeat_to_date . ' 23:59:59', $timezone );
	$repeat_step           = max( 1, intval( $event->repeat_step ) ); // Default to 1
	$first_occurrence_date = bookacti_get_event_first_occurrence_date( $event );
	$first_occurrence_dt   = new DateTime( $first_occurrence_date . ' 00:00:00', $timezone );
	
	// Check if the repetition period is in the interval to be rendered
	// If the repetition period is totally outside the desired interval, skip the event
	// Else, restrict the repetition period
	if( ! empty( $args[ 'interval' ][ 'start' ] ) ) {
		$interval_start = new DateTime( $args[ 'interval' ][ 'start' ], $timezone );
		
		// Wether to get events that started before the interval
		$first_occurence_end = $interval_start && $event_end ? new DateTime( $interval_start->format( 'Y-m-d' ) . $event_end->format( ' H:i:s' ), $timezone ) : false;
		if( $first_occurence_end && $first_occurence_end > $interval_start ) {
			if( ! empty( $args[ 'interval_started' ] ) || ( ! $args[ 'past_events' ] && $interval_start <= $current_time && $get_started_events ) ) {
				if( ! empty( $event->delta_days ) ) {
					$interval_start->sub( new DateInterval( 'P' . $event->delta_days . 'D' ) );
				}
				$interval_start->setTime( 00, 00, 00 );
			}
		}
		
		if( $interval_start > $repeat_from && $interval_start > $repeat_to ) { return array(); }
		if( $interval_start > $repeat_from ) { $repeat_from = clone $interval_start; }
	}
	if( ! empty( $args[ 'interval' ][ 'end' ] ) ) {
		$interval_end = new DateTime( $args[ 'interval' ][ 'end' ], $timezone );
		if( $interval_end < $repeat_from && $interval_end < $repeat_to ) { return array(); }
		if( $interval_end < $repeat_to ) { $repeat_to = clone $interval_end; }
	}
	
	// Make sure repeated events don't start in the past if not explicitly allowed
	if( ! $args[ 'past_events' ] && $current_time > $repeat_from ) {
		$current_date     = $current_time->format( 'Y-m-d' );
		$repeat_from      = new DateTime( $current_date . ' 00:00:00', $timezone );
		$event_duration   = bookacti_php_date_interval_in_seconds( $event_start->diff( $event_end ) );
		$event_start_time = substr( $event->start, 11 );
		
		// Wether to get events that started before the interval
		$first_occurence_end = $repeat_from && $event_end ? new DateTime( $repeat_from->format( 'Y-m-d' ) . $event_end->format( ' H:i:s' ), $timezone ) : false;
		if( $first_occurence_end && $first_occurence_end > $repeat_from ) {
			if( $repeat_from && ( ! empty( $args[ 'interval_started' ] ) || ( ! $args[ 'past_events' ] && $repeat_from <= $current_time && $get_started_events ) ) ) {
				if( ! empty( $event->delta_days ) ) {
					$repeat_from->sub( new DateInterval( 'P' . $event->delta_days . 'D' ) );
				}
			}
		}
		
		$first_potential_event_start = new DateTime( $current_date . ' ' . $event_start_time, $timezone );
		$first_potential_event_end   = clone $first_potential_event_start;
		$first_potential_event_end->add( $event_duration );
		
		$first_potential_event_is_past     = $first_potential_event_end <= $current_time;
		$first_potential_event_has_started = $first_potential_event_start <= $current_time;
		
		// Set the repetition "from" date to tommorow if:
		// - The first potential event is today but is already past
		// - The first potential event is today but has already started and started event are not allowed
		if(  $first_potential_event_is_past
		|| ( $first_potential_event_has_started && ! $get_started_events ) ) {
			$repeat_from->add( new DateInterval( 'P1D' ) );
		}
	}
	
	// Compute the repeat interval according to the repeat frequency
	switch( $event->repeat_freq ) {
		case 'daily':
			$repeat_interval = new DateInterval( 'P' . $repeat_step . 'D' );
			
			// We need to make sure the repetition starts and ends on an occurrence date
			if( $repeat_step > 1 ) {
				$offset_days        = abs( intval( $repeat_from->diff( $first_occurrence_dt )->format( '%a' ) ) );
				$offset_days_to_add = $offset_days % $repeat_step ? $repeat_step - ( $offset_days % $repeat_step ) : 0;
				if( $offset_days_to_add ) { $repeat_from->add( new DateInterval( 'P' . $offset_days_to_add . 'D' ) ); }
				$days_in_repeat_period = abs( intval( $repeat_to->diff( $repeat_from )->format( '%a' ) ) );
				$days_remainder        = $days_in_repeat_period % $repeat_step;
				if( $days_remainder ) { $repeat_to->sub( new DateInterval( 'P' . $days_remainder . 'D' ) ); }
			}
			break;
			
		case 'weekly':
			$repeat_on = $event->repeat_on ? array_unique( array_map( 'intval', explode( '_', $event->repeat_on ) ) ) : array();
			if( $repeat_on && count( $repeat_on ) === 1 && in_array( intval( $event_start->format( 'w' ) ), $repeat_on, true ) ) { $repeat_on = array(); }
			$repeat_interval = $repeat_on ? 'bookacti_get_interval_to_next_occurrence' : new DateInterval( 'P' . ( $repeat_step * 7 ) . 'D' );
			
			// We need to make sure the repetition starts and ends on an occurrence date
			if( ! $repeat_on ) { $repeat_on = array( intval( $event_start->format( 'w' ) ) ); }
			while( ! in_array( intval( $repeat_from->format( 'w' ) ), $repeat_on, true ) ) { $repeat_from->add( new DateInterval( 'P1D' ) ); }
			while( ! in_array( intval( $repeat_to->format( 'w' ) ), $repeat_on, true ) )   { $repeat_to->sub( new DateInterval( 'P1D' ) ); }
			
			// Make sure the $repeat_from and $repeat_to weeks are not skipped (in that case, go to next / previous week)
			if( $repeat_step > 1 ) {
				// Get the first day of week
				$start_of_week    = intval( get_option( 'start_of_week' ) );
				$end_of_week      = $start_of_week ? $start_of_week - 1 : 0;
				$weekdays         = array( 0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday' );
				$start_of_weekday = $weekdays[ $start_of_week ];
				$end_of_weekday   = $weekdays[ $end_of_week ];
				
				// We must set to same weekdays to compute the difference of weeks
				$repeat_from_helper = clone $repeat_from;
				$repeat_to_helper   = clone $repeat_to;
				if( $first_occurrence_dt->format( 'l' ) !== $start_of_weekday ) { $first_occurrence_dt->modify( 'previous ' . $start_of_weekday ); }
				if( $repeat_from->format( 'l' ) !== $start_of_weekday )         { $repeat_from_helper->modify( 'previous ' . $start_of_weekday ); }
				if( $repeat_to->format( 'l' ) !== $start_of_weekday )           { $repeat_to_helper->modify( 'previous ' . $start_of_weekday ); }
				
				$offset_interval     = $repeat_from_helper->diff( $first_occurrence_dt );
				$offset_weeks        = ceil( abs( intval( $offset_interval->format( '%a' ) ) ) / 7 );
				$offset_weeks_to_add = $offset_weeks % $repeat_step ? $repeat_step - ( $offset_weeks % $repeat_step ) : 0;
				if( $offset_weeks_to_add ) { $repeat_from_helper->add( new DateInterval( 'P' . ( $offset_weeks_to_add * 7 ) . 'D' ) ); }
				if( $repeat_from < $repeat_from_helper ) { $repeat_from = clone $repeat_from_helper; }
				
				$repeat_period_interval = $repeat_to_helper->diff( $repeat_from_helper );
				$weeks_in_repeat_period = ceil( abs( intval( $repeat_period_interval->format( '%a' ) ) ) / 7 );
				$weeks_remainder        = $weeks_in_repeat_period % $repeat_step;
				if( $weeks_remainder ) { $repeat_to_helper->sub( new DateInterval( 'P' . ( $weeks_remainder * 7 ) . 'D' ) ); }
				$repeat_to_helper->modify( 'next ' . $end_of_weekday );
				if( $repeat_to > $repeat_to_helper ) { $repeat_to = clone $repeat_to_helper; }
				
				while( ! in_array( intval( $repeat_from->format( 'w' ) ), $repeat_on, true ) ) { $repeat_from->add( new DateInterval( 'P1D' ) ); }
				while( ! in_array( intval( $repeat_to->format( 'w' ) ), $repeat_on, true ) )   { $repeat_to->sub( new DateInterval( 'P1D' ) ); }
			}
			break;
			
		case 'monthly':
			$repeat_interval = 'bookacti_get_interval_to_next_occurrence';
			$repeat_on       = $event->repeat_on && in_array( $event->repeat_on, array( 'nth_day_of_month', 'last_day_of_month', 'nth_day_of_week', 'last_day_of_week' ), true ) ? $event->repeat_on : '';
			$event_weekday   = $event_start->format( 'l' );
			
			// We need to make sure the repetition starts and ends on an occurrence date
			
			// FIRST
			// Make sure that the repeat_from and repeat_to date are on a month where an occurrence should appear (just the month for now, not the date)
			
			// Repeat on nth day of week of each month (e.g.: on 2nd tuesday of each month)
			if( $repeat_on === 'nth_day_of_week' ) {
				$nth_day_of_week_int     = ceil( intval( $event_start->format( 'd' ) ) / 7 );
				$days_to_nth_day_of_week = ( $nth_day_of_week_int - 1 ) * 7;
				
				$first_occurrence_monthday = intval( $repeat_from->format( 'd' ) );
				$repeat_from->modify( 'first ' . $event_weekday . ' of this month' );
				$repeat_to_init_monthday = intval( $repeat_to->format( 'd' ) );
				$repeat_to->modify( 'first ' . $event_weekday . ' of this month' );
				
				$repeat_from_desired_monthday = intval( $repeat_from->format( 'd' ) ) + $days_to_nth_day_of_week;
				$repeat_to_desired_monthday   = intval( $repeat_to->format( 'd' ) ) + $days_to_nth_day_of_week;
				
				if( $repeat_from_desired_monthday < $first_occurrence_monthday ){ 
					$repeat_from->modify( 'first ' . $event_weekday . ' of next month' );
					$repeat_from_desired_monthday = intval( $repeat_from->format( 'd' ) ) + $days_to_nth_day_of_week;
				}
				if( $repeat_to_desired_monthday > $repeat_to_init_monthday ) { 
					$repeat_to->modify( 'first ' . $event_weekday . ' of previous month' );
					$repeat_to_desired_monthday = intval( $repeat_to->format( 'd' ) ) + $days_to_nth_day_of_week;
				}
				
				while( intval( $repeat_from->format( 't' ) ) < $repeat_from_desired_monthday ) {
					$repeat_from->modify( 'first ' . $event_weekday . ' of next month' );
					$repeat_from_desired_monthday = intval( $repeat_from->format( 'd' ) ) + $days_to_nth_day_of_week;
				}
				while( intval( $repeat_to->format( 't' ) ) < $repeat_to_desired_monthday ) {
					$repeat_to->modify( 'first ' . $event_weekday . ' of previous month' );
					$repeat_to_desired_monthday = intval( $repeat_to->format( 'd' ) ) + $days_to_nth_day_of_week;
				}
			}
			
			// Repeat on last day of each month
			else if( $repeat_on === 'last_day_of_month' ) {
				if( intval( $repeat_to->format( 'd' ) ) < intval( $repeat_to->format( 't' ) ) ) { $repeat_to->modify( 'last day of previous month' ); }
			}

			// Repeat on last day of week of each month (e.g.: on last tuesday of each month)
			else if( $repeat_on === 'last_day_of_week' ) {
				$last_week_day_of_repeat_from_month = clone $repeat_from;
				$last_week_day_of_repeat_from_month->modify( 'last ' . $event_weekday . ' of this month' );
				$last_week_day_of_repeat_to_month = clone $repeat_to;
				$last_week_day_of_repeat_to_month->modify( 'last ' . $event_weekday . ' of this month' );
				
				if( intval( $repeat_from->format( 'd' ) ) > intval( $last_week_day_of_repeat_from_month->format( 'd' ) ) ) { $repeat_from->modify( 'last ' . $event_weekday . ' of next month' ); }
				if( intval( $repeat_to->format( 'd' ) ) < intval( $last_week_day_of_repeat_to_month->format( 'd' ) ) ) { $repeat_to->modify( 'last ' . $event_weekday . ' of previous month' ); }
			}

			// Repeat on nth day of each month (default) (e.g.: on the 23rd of each month)
			else {
				$event_monthday = intval( $event_start->format( 'd' ) );
				while( intval( $repeat_from->format( 'd' ) ) > $event_monthday
					|| intval( $repeat_from->format( 't' ) ) < $event_monthday ) { $repeat_from->modify( 'first day of next month' ); }
				while( intval( $repeat_to->format( 'd' ) ) < $event_monthday )   { $repeat_to->modify( 'last day of previous month' ); }
			}
			
			// we need to reset to make sure that the date is below the 28th to successfully add / subtract months
			$repeat_from->modify( 'first day of this month' );
			$repeat_to->modify( 'first day of this month' );
			
			// THEN
			// If the repeat step is not 1, make sure the repeat_from and repeat_to month are not skipped (in that case, go to next / previous month)
			if( $repeat_step > 1 ) { 
				// Compute the difference of months
				$offset_months = abs( ( ( intval( $repeat_from->format( 'Y' ) ) - intval( $first_occurrence_dt->format( 'Y' ) ) ) * 12 ) + intval( $repeat_from->format( 'm' ) ) - intval( $first_occurrence_dt->format( 'm' ) ) );
				$offset_months_to_add = $offset_months % $repeat_step ? $repeat_step - ( $offset_months % $repeat_step ) : 0;
				if( $offset_months_to_add ) { $repeat_from->add( new DateInterval( 'P' . $offset_months_to_add . 'M' ) ); }
				
				$months_in_repeat_period = abs( ( ( intval( $repeat_to->format( 'Y' ) ) - intval( $repeat_from->format( 'Y' )  ) ) * 12 ) + intval( $repeat_to->format( 'm' ) ) - intval( $repeat_from->format( 'm' ) ) );
				$months_remainder = $months_in_repeat_period % $repeat_step;
				if( $months_remainder ) { $repeat_to->sub( new DateInterval( 'P' . $months_remainder . 'M' ) ); }
			}
			
			// FINALLY
			// Check if the repeat_from and repeat_to months are still correct, and set their date to the actual occurrence date
			
			// Repeat on nth day of week of each month (e.g.: on 2nd tuesday of each month)
			if( $repeat_on === 'nth_day_of_week' ) {
				// We must check again if the month has enough days, else, go to next / previous month
				$repeat_from->modify( 'first ' . $event_weekday . ' of this month' );
				$repeat_to->modify( 'first ' . $event_weekday . ' of this month' );
				
				$repeat_from_desired_monthday = intval( $repeat_from->format( 'd' ) ) + $days_to_nth_day_of_week;
				$repeat_to_desired_monthday   = intval( $repeat_to->format( 'd' ) ) + $days_to_nth_day_of_week;
				
				while( intval( $repeat_from->format( 't' ) ) < $repeat_from_desired_monthday ) {
					$repeat_from->add( new DateInterval( 'P' . $repeat_step . 'M' ) );
					$repeat_from->modify( 'first ' . $event_weekday . ' of this month' );
					$repeat_from_desired_monthday = intval( $repeat_from->format( 'd' ) ) + $days_to_nth_day_of_week;
				}
				while( intval( $repeat_to->format( 't' ) ) < $repeat_to_desired_monthday ) {
					$repeat_to->sub( new DateInterval( 'P' . $repeat_step . 'M' ) );
					$repeat_to->modify( 'first ' . $event_weekday . ' of this month' );
					$repeat_to_desired_monthday = intval( $repeat_to->format( 'd' ) ) + $days_to_nth_day_of_week;
				}
				
				if( $days_to_nth_day_of_week ) {
					$repeat_from->add( new DateInterval( 'P' . $days_to_nth_day_of_week . 'D' ) );
					$repeat_to->add( new DateInterval( 'P' . $days_to_nth_day_of_week . 'D' ) );
				}
			}
			
			// Repeat on last day of each month
			else if( $repeat_on === 'last_day_of_month' ) {
				$repeat_from->modify( 'last day of this month' );
				$repeat_to->modify( 'last day of this month' );
			}
			
			// Repeat on last day of week of each month (e.g.: on last tuesday of each month)
			else if( $repeat_on === 'last_day_of_week' ) {
				$repeat_from->modify( 'last ' . $event_weekday . ' of this month' );
				$repeat_to->modify( 'last ' . $event_weekday . ' of this month' );
			}
			
			// Repeat on nth day of each month (default) (e.g.: on the 23rd of each month)
			else {
				// We must check again if the month has enough days, else, go to next / previous month
				while( intval( $repeat_from->format( 't' ) ) < $event_monthday ) { $repeat_from->add( new DateInterval( 'P' . $repeat_step . 'M' ) ); }
				while( intval( $repeat_to->format( 't' ) ) < $event_monthday )   { $repeat_to->sub( new DateInterval( 'P' . $repeat_step . 'M' ) ); }
				
				$repeat_from->setDate( $repeat_from->format( 'Y' ), $repeat_from->format( 'm' ), $event_monthday );
				$repeat_to->setDate( $repeat_to->format( 'Y' ), $repeat_to->format( 'm' ), $event_monthday );
			}
			break;
			
		default:
			$repeat_interval = new DateInterval( 'P1D' );
			break;
	}
	
	// Repeat dates must be full days
	$repeat_from->setTime( 00, 00, 00 );
	$repeat_to->setTime( 23, 59, 59 );
	
	return apply_filters( 'bookacti_event_repeat_data', array( 'from' => $repeat_from, 'to' => $repeat_to, 'interval' => $repeat_interval ), $event, $args );
}


/**
 * Compute the interval to the next occurrence
 * @since 1.8.4 (was bookacti_get_interval_to_next_occurence)*
 * @version 1.11.0
 * @param object $event
 * @param array $args See bookacti_get_occurrences_of_repeated_event documentation
 * @param DateTime $current_loop
 * @param string $operation Either "add" or "sub". Make sure it works in both directions.
 * @return DateInterval
 */
function bookacti_get_interval_to_next_occurrence( $event, $args, $current_loop, $operation ) {
	// Default interval is set to 1 day, to avoid unexpected behavior such as infinite loop
	$repeat_interval = new DateInterval( 'P1D' );
	$repeat_step = max( 1, intval( $event->repeat_step ) );
	
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$event_start = new DateTime( $event->start, $timezone );
	$first_occurrence_date = bookacti_get_event_first_occurrence_date( $event );
	$first_occurrence_dt = new DateTime( $first_occurrence_date . ' 00:00:00', $timezone );
	
	if( $event->repeat_freq === 'weekly' ) {
		// Repeat only on certain days
		$repeat_on = $event->repeat_on ? array_unique( array_map( 'intval', explode( '_', $event->repeat_on ) ) ) : array();
		if( $repeat_on ) {
			$next_day = clone $current_loop;
			
			// Add 1 day until it matches one of the allowed days
			do { 
				if( $operation === 'add' ) { $next_day->add( new DateInterval( 'P1D' ) ); } 
				else { $next_day->sub( new DateInterval( 'P1D' ) ); }
			} while( ! in_array( intval( $next_day->format( 'w' ) ), $repeat_on, true ) );
			
			// Make sure the $next_day is not skipped
			if( $repeat_step > 1 ) {
				// Get the first day of week
				$start_of_week = intval( get_option( 'start_of_week' ) );
				$end_of_week = $start_of_week ? $start_of_week - 1 : 0;
				$weekdays = array( 0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday' );
				$start_of_weekday = $weekdays[ $start_of_week ];
				$end_of_weekday = $weekdays[ $end_of_week ];
				
				// We must set to same weekdays to compute the difference of weeks
				$next_day_helper = clone $next_day;
				if( $first_occurrence_dt->format( 'l' ) !== $start_of_weekday ) { $first_occurrence_dt->modify( 'previous ' . $start_of_weekday ); }
				if( $next_day->format( 'l' ) !== $start_of_weekday )            { $next_day_helper->modify( 'previous ' . $start_of_weekday ); }

				$offset_interval = $next_day_helper->diff( $first_occurrence_dt );
				$offset_weeks = ceil( abs( intval( $offset_interval->format( '%a' ) ) ) / 7 );
				$offset_weeks_remainder = $offset_weeks % $repeat_step;
				$offset_weeks_to_add = $offset_weeks_remainder ? $repeat_step - $offset_weeks_remainder : 0;
				if( $operation === 'add' && $offset_weeks_to_add ) { 
					$next_day_helper->add( new DateInterval( 'P' . ( $offset_weeks_to_add * 7 ) . 'D' ) );
				} 
				else if( $operation === 'sub' ) { 
					if( $offset_weeks_remainder ) { $next_day_helper->sub( new DateInterval( 'P' . ( $offset_weeks_remainder * 7 ) . 'D' ) ); }
					$next_day_helper->modify( 'next ' . $end_of_weekday );
				}
				
				if( ( $operation === 'add' && $next_day < $next_day_helper ) 
				||  ( $operation === 'sub' && $next_day > $next_day_helper ) ) { $next_day = clone $next_day_helper; }
				
				while( ! in_array( intval( $next_day->format( 'w' ) ), $repeat_on, true ) ) { 
					if( $operation === 'add' ) { $next_day->add( new DateInterval( 'P1D' ) ); } 
					else { $next_day->sub( new DateInterval( 'P1D' ) ); }
				}
			}
			
			$repeat_interval = new DateInterval( 'P' . abs( intval( $next_day->diff( $current_loop )->format( '%a' ) ) ) . 'D' );
		}
	
	} else if( $event->repeat_freq === 'monthly' ) {
		$next_month = clone $current_loop;
		$repeat_on  = $event->repeat_on && in_array( $event->repeat_on, array( 'nth_day_of_month', 'last_day_of_month', 'nth_day_of_week', 'last_day_of_week' ), true ) ? $event->repeat_on : '';
		
		// FIRST
		// Place $next_month on the desired month (just the month for now, not the date)
		
		// Repeat on nth day of week of each month (e.g.: on 2nd tuesday of each month)
		if( $repeat_on === 'nth_day_of_week' ) {
			$nth_day_of_week_int = ceil( intval( $event_start->format( 'd' ) ) / 7 );
			$days_to_nth_day_of_week = ( $nth_day_of_week_int - 1 ) * 7;
			do {
				if( $operation === 'add' ) { $next_month->modify( 'first ' . $event_start->format( 'l' ) . ' of next month' ); } 
				else { $next_month->modify( 'first ' . $event_start->format( 'l' ) . ' of previous month' ); }
				$desired_monthday = intval( $next_month->format( 'd' ) ) + $days_to_nth_day_of_week;
			} while( $desired_monthday > intval( $next_month->format( 't' ) ) );
		}
		
		else if( $repeat_on === 'last_day_of_month' || $repeat_on === 'last_day_of_week' ) {
			if( $operation === 'add' ) { $next_month->modify( 'first day of next month' ); } 
			else { $next_month->modify( 'first day of previous month' ); }
		}
		
		// Repeat on nth day of each month (default) (e.g.: on the 23rd of each month)
		else {
			$event_monthday	= intval( $event_start->format( 'd' ) );
			do {
				if( $operation === 'add' ) { $next_month->modify( 'first day of next month' ); } 
				else { $next_month->modify( 'first day of previous month' ); }
			} while( $event_monthday > intval( $next_month->format( 't' ) ) );
		}
		
		// We need to reset to make sure that the date is below the 28th to successfully add / subtract months
		$next_month->modify( 'first day of this month' );
		
		// THEN
		// If the repeat step is not 1, make sure the $next_month month is not skipped (in that case, go to next / previous month)
		if( $repeat_step > 1 ) { 
			// Compute the difference of months
			$next_month_helper = clone $next_month;
			$offset_months = abs( ( ( intval( $next_month_helper->format( 'Y' ) ) - intval( $first_occurrence_dt->format( 'Y' )  ) ) * 12 ) + intval( $next_month_helper->format( 'm' ) - intval( $first_occurrence_dt->format( 'm' ) ) ) );
			$offset_months_remainder = $offset_months % $repeat_step;
			$offset_months_to_add = $offset_months_remainder ? $repeat_step - $offset_months_remainder : 0;
			
			if( $operation === 'add' && $offset_months_to_add )    { $next_month_helper->add( new DateInterval( 'P' . $offset_months_to_add . 'M' ) ); }
			if( $operation === 'sub' && $offset_months_remainder ) { $next_month_helper->sub( new DateInterval( 'P' . $offset_months_remainder . 'M' ) ); }
			
			if( ( $operation === 'add' && $next_month < $next_month_helper ) 
			||  ( $operation === 'sub' && $next_month > $next_month_helper ) ) { $next_month = clone $next_month_helper; }
		}
		
		// FINALLY
		// Check if the $next_month month is still correct, and set its date to the actual occurrence date

		// Repeat on nth day of week of each month (e.g.: on 2nd tuesday of each month)
		if( $repeat_on === 'nth_day_of_week' ) {
			$next_month->modify( 'first ' . $event_start->format( 'l' ) . ' of this month' );
			$desired_monthday = intval( $next_month->format( 'd' ) ) + $days_to_nth_day_of_week;

			while( $desired_monthday > intval( $next_month->format( 't' ) ) ) {
				if( $operation === 'add' ) { $next_month->add( new DateInterval( 'P' . $repeat_step . 'M' ) ); } 
				else { $next_month->sub( new DateInterval( 'P' . $repeat_step . 'M' ) ); }
				$next_month->modify( 'first ' . $event_start->format( 'l' ) . ' of this month' );
				$desired_monthday = intval( $next_month->format( 'd' ) ) + $days_to_nth_day_of_week;
			}

			if( $days_to_nth_day_of_week ) { $next_month->add( new DateInterval( 'P' . $days_to_nth_day_of_week . 'D' ) ); }
		}

		// Repeat on last day of each month
		else if( $repeat_on === 'last_day_of_month' ) {
			$next_month->modify( 'last day of this month' );
		} 

		// Repeat on last day of week of each month (e.g.: on last tuesday of each month)
		else if( $repeat_on === 'last_day_of_week' ) {
			$next_month->modify( 'last ' . $event_start->format( 'l' ) . ' of this month' );
		}

		// Repeat on nth day of each month (default) (e.g.: on the 23rd of each month)
		else {
			while( $event_monthday > intval( $next_month->format( 't' ) ) ) {
				if( $operation === 'add' ) { $next_month->add( new DateInterval( 'P' . $repeat_step . 'M' ) ); } 
				else { $next_month->sub( new DateInterval( 'P' . $repeat_step . 'M' ) ); }
			}
			$next_month->setDate( $next_month->format( 'Y' ), $next_month->format( 'm' ), $event_monthday );
		}
		
		$days_to_next_month = abs( intval( $next_month->diff( $current_loop )->format( '%a' ) ) );
		if( $days_to_next_month ) { $repeat_interval = new DateInterval( 'P' . $days_to_next_month . 'D' ); }
	}
	
	return apply_filters( 'bookacti_interval_to_next_occurrence', $repeat_interval, $event, $args, $current_loop, $operation );
}


/**
 * Get a repeated event first occurrence date (the theorical repeat_from date)
 * @since 1.11.0
 * @param object $event
 * @return string Y-m-d
 */
function bookacti_get_event_first_occurrence_date( $event ) {
	// Get initial repeat from
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$repeat_from_date = $event->repeat_from && $event->repeat_freq && $event->repeat_freq !== 'none' ? $event->repeat_from : substr( $event->start, 0, 10 );
	$repeat_from_dt = new DateTime( $repeat_from_date . ' 00:00:00', $timezone );
	
	// Default to event_start
	$event_start = new DateTime( $event->start, $timezone );
	$first_occurrence_dt = clone $repeat_from_dt;
	
	if( $event->repeat_freq === 'weekly' ) {
		$repeat_on = $event->repeat_on ? array_unique( array_map( 'intval', explode( '_', $event->repeat_on ) ) ) : array();
		if( ! $repeat_on ) { $repeat_on = array( intval( $event_start->format( 'w' ) ) ); }
		while( ! in_array( intval( $first_occurrence_dt->format( 'w' ) ), $repeat_on, true ) ) { $first_occurrence_dt->add( new DateInterval( 'P1D' ) ); }
		
	} else if( $event->repeat_freq === 'monthly' ) {
		$repeat_on = $event->repeat_on && in_array( $event->repeat_on, array( 'nth_day_of_month', 'last_day_of_month', 'nth_day_of_week', 'last_day_of_week' ), true ) ? $event->repeat_on : '';
		$event_weekday = $event_start->format( 'l' );
		
		// Repeat on nth day of week of each month (e.g.: on 2nd tuesday of each month)
		if( $repeat_on === 'nth_day_of_week' ) {
			$nth_day_of_week_int = ceil( intval( $event_start->format( 'd' ) ) / 7 );
			$days_to_nth_day_of_week = ( $nth_day_of_week_int - 1 ) * 7;
			$first_occurrence_dt->modify( 'first ' . $event_weekday . ' of this month' );
			$desired_monthday = intval( $first_occurrence_dt->format( 'd' ) ) + $days_to_nth_day_of_week;
			
			// If the $desired_monthday is before $repeat_from, go to next month (increase $desired_monthday to enter the while loop)
			if( $desired_monthday < intval( $repeat_from_dt->format( 'd' ) ) ) { $desired_monthday += 31; }
			
			while( $desired_monthday > intval( $first_occurrence_dt->format( 't' ) ) ) {
				$first_occurrence_dt->modify( 'first ' . $event_weekday . ' of next month' );
				$desired_monthday = intval( $first_occurrence_dt->format( 'd' ) ) + $days_to_nth_day_of_week;
			}
			if( $days_to_nth_day_of_week ) { $first_occurrence_dt->add( new DateInterval( 'P' . $days_to_nth_day_of_week . 'D' ) ); }
		}

		// Repeat on last day of each month
		else if( $repeat_on === 'last_day_of_month' ) {
			$first_occurrence_dt->modify( 'last day of this month' );
		} 

		// Repeat on last day of week of each month (e.g.: on last tuesday of each month)
		else if( $repeat_on === 'last_day_of_week' ) {
			$first_occurrence_dt->modify( 'last ' . $event_weekday . ' of this month' );
			if( $first_occurrence_dt < $repeat_from_dt ) { $first_occurrence_dt->modify( 'last ' . $event_weekday . ' of next month' ); }
		}

		// Repeat on nth day of each month (default) (e.g.: on the 23rd of each month)
		else {
			$event_monthday = intval( $event_start->format( 'd' ) );
			while( $event_monthday > intval( $first_occurrence_dt->format( 't' ) ) ) {
				$first_occurrence_dt->modify( 'first day of next month' );
			}
			$first_occurrence_dt->setDate( $first_occurrence_dt->format( 'Y' ), $first_occurrence_dt->format( 'm' ), $event_monthday );
		}
	}
	
	return apply_filters( 'bookacti_event_first_occurrence_date', $first_occurrence_dt->format( 'Y-m-d' ), $event );
}


/**
 * Get a new interval of events to load. Computed from the compulsory interval, or now's date
 * @since 1.2.2
 * @version 1.15.6
 * @param array $availability_period array( 'start'=> 'Y-m-d H:i:s', 'end'=> 'Y-m-d H:i:s' ) 
 * @param array $min_interval array( 'start'=> 'Y-m-d', 'end'=> 'Y-m-d' )
 * @param int $interval_duration Number of days of the interval
 * @param bool $past_events
 * @return array array( 'start'=> 'Y-m-d H:i:s', 'end'=> 'Y-m-d H:i:s' )
 */
function bookacti_get_new_interval_of_events( $availability_period, $min_interval = array(), $interval_duration = 0, $past_events = false ) {
	if( ! isset( $availability_period[ 'start' ] ) || ! isset( $availability_period[ 'end' ] ) ) { return array(); }
	
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$current_time = new DateTime( 'now', $timezone );
	$current_date = $current_time->format( 'Y-m-d H:i:s' );
	
	$calendar_start = ! empty( $availability_period[ 'start' ] ) ? new DateTime( $availability_period[ 'start' ], $timezone ) : false;
	$calendar_end   = ! empty( $availability_period[ 'end' ] ) ? new DateTime( $availability_period[ 'end' ], $timezone ) : false;
	
	if( ! $past_events && $calendar_end && $calendar_end < $current_time ) { return array(); }
	
	if( empty( $min_interval[ 'start' ] ) || empty( $min_interval[ 'end' ] ) ) { $min_interval = array(); } 
	if( ! $min_interval ) {
		if( $calendar_start && $calendar_start > $current_time ) {
			$min_interval = array( 'start' => $availability_period[ 'start' ], 'end' => $availability_period[ 'start' ] );
		} else if( $calendar_end && $calendar_end < $current_time ) {
			$min_interval = array( 'start' => $availability_period[ 'end' ], 'end' => $availability_period[ 'end' ] );
		} else {
			$min_interval = array( 'start' => $current_date, 'end' => $current_date );
		}
	}
	
	$interval_duration = $interval_duration ? intval( $interval_duration ) : intval( bookacti_get_setting_value( 'bookacti_general_settings', 'event_load_interval' ) );
	
	$interval_start = new DateTime( substr( $min_interval[ 'start' ], 0, 10 ) . ' 00:00:00', $timezone );
	$interval_end   = new DateTime( substr( $min_interval[ 'end' ], 0, 10 ) . ' 23:59:59', $timezone );
	$min_interval_duration = abs( intval( $interval_end->diff( $interval_start )->format( '%a' ) ) );
	
	if( $min_interval_duration > $interval_duration ) { $interval_duration = $min_interval_duration; }
	
	$half_interval = round( abs( $interval_duration - $min_interval_duration ) / 2 );
	$interval_end_days_to_add = $half_interval;
	
	// Compute Interval start
	if( $past_events ) {
		$interval_start->sub( new DateInterval( 'P' . $half_interval . 'D' ) );
		if( $calendar_start && $calendar_start > $interval_start ) {
			$interval_end_days_to_add += abs( intval( $interval_start->diff( $calendar_start )->format( '%a' ) ) );
		}
	} else {
		$interval_end_days_to_add += $half_interval;
	}
	if( $calendar_start && $calendar_start > $interval_start ) { $interval_start = clone $calendar_start; }
	
	// Compute interval end
	$interval_end->add( new DateInterval( 'P' . $interval_end_days_to_add . 'D' ) );
	if( $calendar_end && $calendar_end < $interval_end ) { $interval_end = clone $calendar_end; }

	$interval = array( 
		'start' => $interval_start->format( 'Y-m-d H:i:s' ), 
		'end'   => $interval_end->format( 'Y-m-d H:i:s' ) 
	);

	return apply_filters( 'bookacti_events_interval', $interval, $availability_period, $min_interval, $interval_duration, $past_events );
}


/**
 * Get availability period from calendar field data
 * @since 1.7.17
 * @version 1.17.0
 * @param array|int $calendar_field
 * @return array
 */
function bookacti_get_calendar_field_availability_period( $calendar_field ) {
	if( is_numeric( $calendar_field ) ) { $calendar_field = bookacti_get_form_field_data( $calendar_field ); }
	if( ! is_array( $calendar_field ) ) { $calendar_field = array(); }
	
	// Convert absolute period from date to datetime
	$abs_start_date = ! empty( $calendar_field[ 'start' ] ) ? bookacti_sanitize_date( $calendar_field[ 'start' ] ) : '';
	$abs_end_date   = ! empty( $calendar_field[ 'end' ] ) ? bookacti_sanitize_date( $calendar_field[ 'end' ] ) : '';
	if( $abs_start_date ) { $calendar_field[ 'start' ] = $abs_start_date . ' 00:00:00'; }
	if( $abs_end_date )   { $calendar_field[ 'end' ] = $abs_end_date . ' 23:59:59'; }
	
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$current_time = new DateTime( 'now', $timezone );
	
	// Compute availability period 
	$absolute_period = array(
		'start' => ! empty( $calendar_field[ 'start' ] ) ? bookacti_sanitize_datetime( $calendar_field[ 'start' ] ) : ( empty( $calendar_field[ 'past_events' ] ) || empty( $calendar_field[ 'past_events_bookable' ] ) ? $current_time->format( 'Y-m-d H:i:s' ) : '' ),
		'end'   => ! empty( $calendar_field[ 'end' ] ) ? bookacti_sanitize_datetime( $calendar_field[ 'end' ] ) : ''
	);
	$relative_period = array(
		'start' => ! empty( $calendar_field[ 'availability_period_start' ] ) && is_numeric( $calendar_field[ 'availability_period_start' ] ) ? intval( $calendar_field[ 'availability_period_start' ] ) : 0,
		'end'   => ! empty( $calendar_field[ 'availability_period_end' ] ) && is_numeric( $calendar_field[ 'availability_period_end' ] ) ? intval( $calendar_field[ 'availability_period_end' ] ) : 0
	);
	
	return bookacti_get_availability_period( $absolute_period, $relative_period );
}


/**
 * Get availability period according to relative and absolute dates
 * @since 1.5.9
 * @version 1.15.6
 * @param array $absolute_period
 * @param array $relative_period
 * @param boolean $bypass_relative_period
 * @return array
 */
function bookacti_get_availability_period( $absolute_period = array(), $relative_period = array() ) {
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$current_time = new DateTime( 'now', $timezone );
	
	$calendar_start_date = ! empty( $absolute_period[ 'start' ] ) ? $absolute_period[ 'start' ] : '';
	$calendar_end_date   = ! empty( $absolute_period[ 'end' ] ) ? $absolute_period[ 'end' ] : '';
	
	if( $relative_period ) { 
		// Take default relative period if not set
		$relative_period_start = isset( $relative_period[ 'start' ] ) ? intval( $relative_period[ 'start' ] ) : 0;
		$relative_period_end   = isset( $relative_period[ 'end' ] ) ? intval( $relative_period[ 'end' ] ) : 0; 
		
		// Restrict template interval if a relative period is set
		if( $relative_period_start > 0 ) {
			$relative_period_start_iso8601 = bookacti_format_duration( $relative_period_start, 'iso8601' );
			$relative_start_dt = clone $current_time;
			$relative_start_dt->add( new DateInterval( $relative_period_start_iso8601 ) );
			$calendar_start_dt = $calendar_start_date ? new DateTime( $calendar_start_date, $timezone ) : false;
			if( ! $calendar_start_dt || ( $calendar_start_dt && $relative_start_dt > $calendar_start_dt ) ) {
				$calendar_start_date = $relative_start_dt->format( 'Y-m-d H:i:s' );
			}
		}
		if( $relative_period_end > 0 ) {
			$relative_period_end_iso8601 = bookacti_format_duration( $relative_period_end, 'iso8601' );
			$relative_end_dt = clone $current_time;
			$relative_end_dt->add( new DateInterval( $relative_period_end_iso8601 ) );
			$calendar_end_dt = $calendar_end_date ? new DateTime( $calendar_end_date, $timezone ) : false;
			if( ! $calendar_end_dt || ( $calendar_end_dt && $relative_end_dt < $calendar_end_dt ) ) {
				$calendar_end_date = $relative_end_dt->format( 'Y-m-d H:i:s' );
			}
		}
	}
	
	$availability_period = array( 'start' => $calendar_start_date, 'end' => $calendar_end_date );
	
	return apply_filters( 'bookacti_availability_period', $availability_period, $absolute_period, $relative_period );
}


/**
 * Get booking system trimmed display period
 * @since 1.17.0
 * @version 1.18.3
 * @param array $booking_system_data
 * @return array
 */
function bookacti_get_booking_system_display_period( $booking_system_data ) {
	// Get current time
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$now_dt   = new DateTime( 'now', $timezone );
	$now      = $now_dt->format( 'Y-m-d H:i:s' );
	
	$display_period_atts = $booking_system_data;
	
	if( $booking_system_data[ 'out_of_period_events' ] ) {
		$display_period_atts[ 'start' ] = '';
		$display_period_atts[ 'end' ]   = '';
		$display_period_atts[ 'availability_period' ] = $display_period_atts[ 'display_period' ];
	}
	if( $booking_system_data[ 'past_events' ] ) {
		$display_period_atts[ 'start' ] = '';
		$display_period_atts[ 'availability_period' ][ 'start' ] = $display_period_atts[ 'display_period' ][ 'start' ];
	}
	
	// Get period
	$display_period = bookacti_get_booking_system_availability_period( $display_period_atts );
	
	// Make sure not to exceed the absolute display period
	if( $display_period[ 'start' ] !== $display_period[ 'end' ] ) {
		$start_dt     = $display_period[ 'start' ] ? new DateTime( $display_period[ 'start' ], $timezone ) : null;
		$end_dt       = $display_period[ 'end' ] ? new DateTime( $display_period[ 'end' ], $timezone ) : null;
		$abs_start_dt = ! empty( $booking_system_data[ 'display_period' ][ 'start' ] ) ? new DateTime( $booking_system_data[ 'display_period' ][ 'start' ], $timezone ) : null;
		$abs_end_dt   = ! empty( $booking_system_data[ 'display_period' ][ 'end' ] ) ? new DateTime( $booking_system_data[ 'display_period' ][ 'end' ], $timezone ) : null;
		if( $abs_start_dt && ( ! $start_dt || ( $start_dt && $start_dt < $abs_start_dt ) ) ) {
			$display_period[ 'start' ] = $booking_system_data[ 'display_period' ][ 'start' ];
		}
		if( $abs_end_dt && ( ! $end_dt || ( $end_dt && $end_dt > $abs_end_dt ) ) ) {
			$display_period[ 'end' ] = $booking_system_data[ 'display_period' ][ 'end' ];
		}
	}
	
	return apply_filters( 'bookacti_booking_system_display_period', $display_period, $booking_system_data );
}


/**
 * Get booking system trimmed availability period
 * @since 1.13.0
 * @version 1.17.1
 * @param array $booking_system_data
 * @return array
 */
function bookacti_get_booking_system_availability_period( $booking_system_data ) {
	$availability_period = array( 
		'start_first' => $booking_system_data[ 'start' ], 
		'start'       => $booking_system_data[ 'start' ], 
		'end'         => $booking_system_data[ 'end' ],
		'end_last'    => $booking_system_data[ 'end' ]
	);
	$bounding_events = array();
	
	// Get current datetime
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$now_dt   = new DateTime( 'now', $timezone );
	
	// Make sure not to exceed the absolute availability period
	$start_dt     = $availability_period[ 'start' ] ? new DateTime( $availability_period[ 'start' ], $timezone ) : null;
	$end_dt       = $availability_period[ 'end' ] ? new DateTime( $availability_period[ 'end' ], $timezone ) : null;
	$abs_start_dt = ! empty( $booking_system_data[ 'availability_period' ][ 'start' ] ) ? new DateTime( $booking_system_data[ 'availability_period' ][ 'start' ], $timezone ) : null;
	$abs_end_dt   = ! empty( $booking_system_data[ 'availability_period' ][ 'end' ] ) ? new DateTime( $booking_system_data[ 'availability_period' ][ 'end' ], $timezone ) : null;
	if( $abs_start_dt && ( ! $start_dt || ( $start_dt && $start_dt < $abs_start_dt ) ) ) {
		$start_dt = clone $abs_start_dt;
		$availability_period[ 'start_first' ] = $start_dt->format( 'Y-m-d H:i:s' );
		$availability_period[ 'start' ]       = $availability_period[ 'start_first' ];
	}
	if( $abs_end_dt && ( ! $end_dt || ( $end_dt && $end_dt > $abs_end_dt ) ) ) {
		$end_dt = clone $abs_end_dt;
		$availability_period[ 'end' ]      = $end_dt->format( 'Y-m-d H:i:s' );
		$availability_period[ 'end_last' ] = $availability_period[ 'end' ];
	}
	
	// Check if the availability period starts before it ends
	if( $start_dt && $end_dt && $start_dt >= $end_dt ) { $availability_period[ 'start' ] = $availability_period[ 'start_first' ] = $availability_period[ 'end_last' ] = $availability_period[ 'end' ]; }
	
	// Trim the availability period
	else if( $booking_system_data[ 'trim' ] && ! $booking_system_data[ 'custom_dataset' ] ) {
		// Check if we should get events that have started before interval start 
		$get_interval_started_events = $get_interval_started_groups = 0;
		$started_groups_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_groups_bookable' );
		if( ! $booking_system_data[ 'past_events' ] && $start_dt ) {
			$started_events_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_events_bookable' );
			if( $start_dt <= $now_dt || ( $abs_start_dt && $start_dt <= $abs_start_dt ) ) {
				$get_interval_started_groups = 1;
				$get_interval_started_events = $booking_system_data[ 'groups_only' ] || $started_events_bookable ? 1 : 0;
			}
		}
		
		// Prepare filters
		$group_filters = array( 
			'templates'        => $booking_system_data[ 'calendars' ], 
			'group_categories' => $booking_system_data[ 'group_categories' ], 
			'interval'         => $availability_period, 
			'past_events'      => $booking_system_data[ 'past_events' ], 
			'interval_started' => 1, 
			'started_groups'   => 1, 
			'data_only'        => 1
		);
		
		$event_filters = array(
			'bounding_only'    => 1, 
			'templates'        => $booking_system_data[ 'calendars' ], 
			'activities'       => $booking_system_data[ 'activities' ], 
			'group_categories' => $booking_system_data[ 'group_categories' ],
			'past_events'      => $booking_system_data[ 'past_events' ], 
			'interval'         => $availability_period, 
			'interval_started' => $get_interval_started_events, 
			'started_events'   => 1,
			'status'           => $booking_system_data[ 'bookings_only' ] ? $booking_system_data[ 'status' ] : array(), 
			'users'            => $booking_system_data[ 'bookings_only' ] && $booking_system_data[ 'user_id' ] ? $booking_system_data[ 'user_id' ] : array(),
			'groups_only'      => $booking_system_data[ 'groups_only' ]
		);
		
		$grouped_event_filters = array( 
			'interval'                => $availability_period, 
			'past_events'             => $booking_system_data[ 'past_events' ], 
			'interval_started'        => 1, 
			'started_groups'          => 1, 
			'groups_first_event_only' => $booking_system_data[ 'groups_first_event_only' ] 
		);
		
		// Get bounding groups
		$bounding_groups         = ! in_array( 'none', $booking_system_data[ 'group_categories' ], true ) && ! $booking_system_data[ 'bookings_only' ] ? bookacti_get_groups_of_events( $group_filters ) : array();
		$bounding_grouped_events = $bounding_groups ? bookacti_get_bounding_events_from_groups_of_events_heuristic( $bounding_groups, $grouped_event_filters ) : array();
		
		// Get bounding events
		if( $booking_system_data[ 'bookings_only' ] ) {
			$bounding_events = bookacti_fetch_booked_events( $event_filters );
			
			// Sanitize bounding events array
			if( isset( $bounding_events[ 'events' ] ) ) { $bounding_events = $bounding_events[ 'events' ]; }
			if( ! is_array( $bounding_events ) )        { $bounding_events = array(); }
			
			// Get started grouped events
			if( $get_interval_started_groups && empty( $event_filters[ 'interval_started' ] ) && ! empty( $event_filters[ 'interval' ][ 'start' ] ) ) {
				$started_grouped_events = bookacti_fetch_booked_events( array_merge( $event_filters, array( 'groups_only' => 1, 'interval' => array( 'start' => $event_filters[ 'interval' ][ 'start' ], 'end' => $event_filters[ 'interval' ][ 'start' ] ), 'interval_started' => 1 ) ) );
				
				// Merge started grouped events with grouped events (no need to handle duplicates, because we keep only bounding events)
				if( ! empty( $started_grouped_events[ 'events' ] ) ) {
					$bounding_events = bookacti_sort_events_array_by_dates( array_merge( $bounding_events, $started_grouped_events[ 'events' ] ) );
				}
			}
			
		} else if( $booking_system_data[ 'groups_only' ] ) {
			$bounding_events = $bounding_grouped_events;
			
		} else {
			$bounding_events = bookacti_fetch_events( $event_filters );
			
			// Sanitize bounding events array
			if( isset( $bounding_events[ 'events' ] ) ) { $bounding_events = $bounding_events[ 'events' ]; }
			if( ! is_array( $bounding_events ) )        { $bounding_events = array(); }
			
			// Merge bounding events with bounding grouped events (no need to handle duplicates, because we keep only bounding events)
			if( $bounding_grouped_events ) {
				$bounding_events = bookacti_sort_events_array_by_dates( array_merge( $bounding_events, $bounding_grouped_events ) );
			}
		}
		
		// Make sure start and end are set
		if( $bounding_events ) {
			$bounding_events_keys = array_keys( $bounding_events );
			$last_key  = end( $bounding_events_keys );
			$first_key = reset( $bounding_events_keys );
			if( empty( $bounding_events[ $first_key ][ 'start' ] ) || empty( $bounding_events[ $last_key ][ 'start' ] ) || empty( $bounding_events[ $last_key ][ 'end' ] ) ) {
				$bounding_events = array();
			}
			
			// Keep only one event if it is both the first and the last, and remove the array keys
			if( $bounding_events ) {
				$bounding_events = $bounding_events[ $first_key ] == $bounding_events[ $last_key ] ? array( $bounding_events[ $first_key ] ) : array( $bounding_events[ $first_key ], $bounding_events[ $last_key ] );
			}
		}
		
		// Compute bounding dates
		if( $bounding_events ) {
			$bounding_events_keys = array_keys( $bounding_events );
			$last_key  = end( $bounding_events_keys );
			$first_key = reset( $bounding_events_keys );
			
			$bounding_dt = array( 
				'start'      => new DateTime( $bounding_events[ $first_key ][ 'start' ], $timezone ), 
				'end_first'  => new DateTime( $bounding_events[ $first_key ][ 'end' ], $timezone ), 
				'start_last' => new DateTime( $bounding_events[ $last_key ][ 'start' ], $timezone ),
				'end'        => new DateTime( $bounding_events[ $last_key ][ 'end' ], $timezone ),
			);
			
			// Replace availability period with events bounding dates
			if( ! $start_dt || ( $start_dt && ( $bounding_dt[ 'start' ] > $start_dt ) ) ) { $start_dt = clone $bounding_dt[ 'start' ]; }
			if( ! $end_dt || ( $end_dt && $bounding_dt[ 'end' ] < $end_dt ) )             { $end_dt   = clone $bounding_dt[ 'end' ]; }
			if( $start_dt > $end_dt )                                                     { $start_dt = clone $end_dt; }
			
			// Get first event start (it may start before availability period)
			$start_first_dt = clone $start_dt;
			if( $bounding_dt[ 'start' ] < $start_dt && $bounding_dt[ 'end_first' ] > $start_dt ) { $start_first_dt = clone $bounding_dt[ 'start' ]; }
			
			// Get last event end (it may end after availability period)
			$end_last_dt = clone $end_dt;
			if( $bounding_dt[ 'start_last' ] < $end_dt && $bounding_dt[ 'end' ] > $end_dt ) { $end_last_dt = clone $bounding_dt[ 'end' ]; }
			
			// Trim days off
			if( $booking_system_data[ 'days_off' ] ) {
				foreach( $booking_system_data[ 'days_off' ] as $off_period ) {
					$off_from = new DateTime( $off_period[ 'from' ] . ' 00:00:00', $timezone );
					$off_to   = new DateTime( $off_period[ 'to' ] . ' 23:59:59', $timezone );
					if( $off_from <= $start_first_dt && $off_to >= $start_first_dt ) { $start_first_dt = clone $off_to; }
					if( $off_from <= $start_dt && $off_to >= $start_dt )             { $start_dt       = clone $off_to; }
					if( $off_from <= $end_dt && $off_to >= $end_dt )                 { $end_dt         = clone $off_from; }
					if( $off_from <= $end_last_dt && $off_to >= $end_last_dt )       { $end_last_dt    = clone $off_from; }
					if( $start_dt >= $end_dt )                                       { $start_dt       = clone $end_dt; break; }
				}
			}
			
			// Trim the availability period
			$availability_period = array( 
				'start_first' => $start_first_dt->format( 'Y-m-d H:i:s' ),
				'start'       => $start_dt->format( 'Y-m-d H:i:s' ),
				'end'         => $end_dt->format( 'Y-m-d H:i:s' ),
				'end_last'    => $end_last_dt->format( 'Y-m-d H:i:s' )
			);
			
		// If there are no bounding events, it means that there are no events at all
		} else { $availability_period[ 'start' ] = $availability_period[ 'start_first' ] = $availability_period[ 'end_last' ] = $availability_period[ 'end' ]; }
	}
	
	return apply_filters( 'bookacti_booking_system_availability_period', $availability_period, $booking_system_data, $bounding_events );
}


/**
 * Get the first event or group of events available of the booking system (among the loaded ones)
 * @since 1.17.0
 * @version 1.19.10
 * @param array $booking_system_data
 * @return array
 */
function bookacti_get_booking_system_first_available_picked_events( $booking_system_data ) {
	$picked_events = array();
	$default_picked_event = array(
		'group_id'    => 0,
		'group_date'  => '',
		'id'          => 0,
		'start'       => '',
		'end'         => '',
		'title'       => '',
		'activity_id' => 0
	);
	
	if( ! $booking_system_data[ 'no_events' ] ) {
		$first_event_dt = null;
		
		if( $booking_system_data[ 'events' ] && ( ! $booking_system_data[ 'groups_only' ] || $booking_system_data[ 'groups_single_events' ] ) ) {
			foreach( $booking_system_data[ 'events' ] as $event ) {
				$is_available = bookacti_is_booking_system_event_available( $booking_system_data, $event );
				if( $is_available ) {
					$first_event_dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $event[ 'start' ] );
					$picked_events  = array( wp_parse_args( $event, $default_picked_event ) );
					break;
				}
			}
		}
		
		if( $booking_system_data[ 'groups_events' ] ) {
			foreach( $booking_system_data[ 'groups_events' ] as $group_id => $group_events_by_date ) {
				foreach( $group_events_by_date as $group_date => $group_events ) {
					// If an event is already picked, check if the group starts after the picked event
					$first_group_event    = reset( $group_events );
					$first_group_event_dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $first_group_event[ 'start' ] );
					if( $picked_events && $first_group_event_dt >= $first_event_dt ) {
						break;
					}
					
					$is_available = bookacti_is_booking_system_group_of_events_available( $booking_system_data, $group_id, $group_date );
					if( $is_available ) {
						$first_event_dt = clone $first_group_event_dt;
						$group_picked_events = array();
						foreach( $group_events as $group_event ) {
							$group_picked_events[] = array_merge( wp_parse_args( $group_event, $default_picked_event ), array( 'group_id' => $group_id, 'group_date' => $group_date ) );
						}
						$picked_events = $group_picked_events;
						break;
					}
				}
			}
		}
	}
	
	return apply_filters( 'bookacti_booking_system_first_available_picked_events', $picked_events, $booking_system_data );
}


/**
 * Check if an event is available based on the booking system data only
 * @since 1.17.0
 * @param array $booking_system_data
 * @param array|object $event
 * @return bool
 */
function bookacti_is_booking_system_event_available( $booking_system_data, $event ) {
	$event        = (array) $event;
	$event_id     = ! empty( $event[ 'id' ] ) ? intval( $event[ 'id' ] ) : 0;
	$event_start  = ! empty( $event[ 'start' ] ) ? $event[ 'start' ] : '';
	$event_end    = ! empty( $event[ 'end' ] ) ? $event[ 'end' ] : '';
	$event_data   = ! empty( $booking_system_data[ 'events_data' ][ $event_id ] ) ? $booking_system_data[ 'events_data' ][ $event_id ] : array();
	$total_avail  = ! empty( $event_data[ 'availability' ] ) ? intval( $event_data[ 'availability' ] ) : 0;
	$bookings_nb  = ! empty( $booking_system_data[ 'bookings' ][ $event_id ][ $event_start ][ 'quantity' ] ) ? intval( $booking_system_data[ 'bookings' ][ $event_id ][ $event_start ][ 'quantity' ] ) : 0;
	$availability = $total_avail ? $total_avail - $bookings_nb : 0;
	
	// Check if the event is explicitly set as unavailable
	$is_event_available = true;
	$is_event_found     = false;
	if( $booking_system_data[ 'events' ] ) {
		foreach( $booking_system_data[ 'events' ] as $bs_event ) {
			if( $event_id === intval( $bs_event[ 'id' ] ) && $event_start === $bs_event[ 'start' ] && $event_end === $bs_event[ 'end' ] ) {
				if( isset( $bs_event[ 'is_available' ] ) && ! intval( $bs_event[ 'is_available' ] ) ) {
					$is_event_available = false;
				}
				$is_event_found = true;
				break;
			}
		}
	}
	
	$is_available = $event_data && $is_event_found && $is_event_available && $availability > 0;
	
	if( $is_available ) {
		$is_available = false;
		
		// Check if the event is part of a group
		$is_in_group = false;
		if( $booking_system_data[ 'groups_events' ] ) {
			foreach( $booking_system_data[ 'groups_events' ] as $group_id => $group_occurrences ) {
				foreach( $group_occurrences as $group_date => $group_events ) {
					foreach( $group_events as $group_event ) {
						if( intval( $group_event[ 'id' ] ) === $event_id
						&&  $group_event[ 'start' ] === $event_start
						&&  $group_event[ 'end' ] === $event_end ) {
							$is_in_group = true;
							return false; // Break the loop
						}
						if( $booking_system_data[ 'groups_first_event_only' ] ) {
							return false; // Break the loop
						}
					}
					if( $is_in_group ) { break; }
				}
				if( $is_in_group ) { break; }
			}
		}
		
		if( ! $is_in_group || ( $is_in_group && $booking_system_data[ 'groups_single_events' ] ) ) {
			// Get current time
			$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
			$now      = new DateTime( 'now', $timezone );
			
			$started_events_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_events_bookable' );
			$event_start_dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $event_start, $timezone );
			$event_end_dt   = DateTime::createFromFormat( 'Y-m-d H:i:s', $event_end, $timezone );
			
			// Check if the event is past
			$is_past = false;
			$past_events_bookable = $booking_system_data[ 'past_events' ] && $booking_system_data[ 'past_events_bookable' ];
			if( ! $past_events_bookable && $event_start_dt < $now
			&& ! ( $started_events_bookable && $event_end_dt > $now ) ) {
				$is_past = true;
			}
			
			// Get availability period
			$period_asb_start = ! empty( $booking_system_data[ 'availability_period' ][ 'start' ] ) ? DateTime::createFromFormat( 'Y-m-d H:i:s', $booking_system_data[ 'availability_period' ][ 'start' ], $timezone ) : null;
			$period_asb_end   = ! empty( $booking_system_data[ 'availability_period' ][ 'end' ] ) ? DateTime::createFromFormat( 'Y-m-d H:i:s', $booking_system_data[ 'availability_period' ][ 'end' ], $timezone ) : null;
			$period_start     = ! empty( $booking_system_data[ 'start' ] ) ? DateTime::createFromFormat( 'Y-m-d H:i:s', $booking_system_data[ 'start' ], $timezone ) : null;
			$period_end       = ! empty( $booking_system_data[ 'end' ] ) ? DateTime::createFromFormat( 'Y-m-d H:i:s', $booking_system_data[ 'end' ], $timezone ) : null;
			
			// Use the smaller period between the absolute availability period and the calendar start and end dates
			$availability_period = array(
				'start' => ! $period_asb_start && ! $period_start ? '' : ( $period_asb_start && ( ! $period_start || ( $period_start && $period_start < $period_asb_start ) ) ? $period_asb_start : $period_start ),
				'end'   => ! $period_asb_end && ! $period_end ? '' : ( $period_asb_end && ( ! $period_end || ( $period_end && $period_end > $period_asb_end ) ) ? $period_asb_end : $period_end )
			);
			
			// Check if the event is in the availability period
			$is_out_of_period = false;
			if( ( $availability_period[ 'start' ] && $event_start_dt < $availability_period[ 'start' ] && $event_start_dt > $now )
			||  ( $availability_period[ 'end' ] && $event_start_dt > $availability_period[ 'end' ] ) ) {
				$is_out_of_period = true;
			}
			
			// Check days off
			$is_in_days_off = false;
			if( $is_available && $booking_system_data[ 'days_off' ] ) {
				$started_days_off_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_days_off_bookable' );
				foreach( $booking_system_data[ 'days_off' ] as $off_period ) {
					$off_from = new DateTime( $off_period[ 'from' ] . ' 00:00:00', $timezone );
					$off_to   = new DateTime( $off_period[ 'to' ] . ' 23:59:59', $timezone );
					if( ( $event_start_dt >= $off_from && $event_start_dt <= $off_to )
					||  ( ! $started_days_off_bookable && $event_start_dt < $off_from && $event_end_dt > $off_from ) ) {
						$is_in_days_off = true;
						break;
					}
				}
			}
			
			if( ! $is_past && ! $is_out_of_period && ! $is_in_days_off ) {
				$activity_id   = intval( $booking_system_data[ 'events_data' ][ $event_id ][ 'activity_id' ] );
				$activity_data = $booking_system_data[ 'activities_data' ][ $activity_id ][ 'settings' ];
				
				// Check the min and max quantity allowed AND
				// Check the max number of different users allowed
				$min_qty_ok = $max_qty_ok = $max_users_ok = true;
				if( ! empty( $booking_system_data[ 'bookings' ][ $event_id ][ $event_start ] ) ) {
					$min_quantity = ! empty( $activity_data[ 'min_bookings_per_user' ] ) ? intval( $activity_data[ 'min_bookings_per_user' ] ) : 0;
					$max_quantity = ! empty( $activity_data[ 'max_bookings_per_user' ] ) ? intval( $activity_data[ 'max_bookings_per_user' ] ) : 0;
					$max_users    = ! empty( $activity_data[ 'max_users_per_event' ] ) ? intval( $activity_data[ 'max_users_per_event' ] ) : 0;
					
					if( $min_quantity || $max_quantity || $max_users ) {
						$occurrence = $booking_system_data[ 'bookings' ][ $event_id ][ $event_start ];
						$qty_booked = intval( $occurrence[ 'current_user_bookings' ] );
						if( $max_users && $qty_booked === 0 && $occurrence[ 'distinct_users' ] >= $max_users ) {
							$max_users_ok = false;
						}
						if( $max_quantity && $qty_booked >= $max_quantity ) {
							$max_qty_ok = false;
						}
						if( $min_quantity && $min_quantity > $availability + $qty_booked ) { 
							$min_qty_ok = false; 
						}
					}
				}
				
				if( $min_qty_ok && $max_qty_ok && $max_users_ok ) { $is_available = true; }
			}
		}
	}
	
	return $is_available;	
}


/**
 * Check if a group of events is available based on the booking system data only
 * @since 1.17.0
 * @param array $booking_system_data
 * @param array|object $event
 * @return bool
 */
function bookacti_is_booking_system_group_of_events_available( $booking_system_data, $group_id, $group_date ) {
	// Get group data
	$group_data            = ! empty( $booking_system_data[ 'groups_data' ][ $group_id ] ) ? $booking_system_data[ 'groups_data' ][ $group_id ] : array();
	$group_events          = ! empty( $booking_system_data[ 'groups_events' ][ $group_id ][ $group_date ] ) ? $booking_system_data[ 'groups_events' ][ $group_id ][ $group_date ] : array();
	$group_bookings_data   = ! empty( $booking_system_data[ 'groups_bookings' ][ $group_id ][ $group_date ] ) ? $booking_system_data[ 'groups_bookings' ][ $group_id ][ $group_date ] : array();
	$is_group_available    = ! empty( $group_bookings_data[ 'is_available' ] ) ? $group_bookings_data[ 'is_available' ] : 0;
	$group_availability    = ! empty( $group_bookings_data[ 'availability' ] ) ? $group_bookings_data[ 'availability' ] : 0;
	$current_user_bookings = ! empty( $group_bookings_data[ 'current_user_bookings' ] ) ? $group_bookings_data[ 'current_user_bookings' ] : 0;
	$distinct_users        = ! empty( $group_bookings_data[ 'distinct_users' ] ) ? $group_bookings_data[ 'distinct_users' ] : 0;
	
	$is_available = $group_data && $group_events && $is_group_available && $group_availability > 0;
	
	if( $is_available ) {
		$category_id   = $group_data[ 'category_id' ];
		$category_data = ! empty( $booking_system_data[ 'group_categories_data' ][ $category_id ][ 'settings' ] ) ? $booking_system_data[ 'group_categories_data' ][ $category_id ][ 'settings' ] : array();
		$started_groups_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_groups_bookable' ) ? 1 : 0;
		if( isset( $category_data[ 'started_groups_bookable' ] ) && in_array( $category_data[ 'started_groups_bookable' ], array( 0, 1, '0', '1', true, false ), true ) ) {
			$started_groups_bookable = intval( $category_data[ 'started_groups_bookable' ] );
		}
		
		// Get current time
		$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
		$now      = new DateTime( 'now', $timezone );
		
		// Check if the group is past
		$last_event  = end( $group_events );
		$first_event = reset( $group_events );
		$group_start  = DateTime::createFromFormat( 'Y-m-d H:i:s', $first_event[ 'start' ], $timezone );
		$group_end    = DateTime::createFromFormat( 'Y-m-d H:i:s', $last_event[ 'end' ], $timezone );
		$past_events_bookable = $booking_system_data[ 'past_events' ] && $booking_system_data[ 'past_events_bookable' ];
		
		if( ! $past_events_bookable && $group_start < $now
		&& ! ( $started_groups_bookable && $group_end > $now ) ) {
			$is_available = false;
		}
		
		if( $is_available ) {
			// Get availability period
			$period_asb_start = ! empty( $booking_system_data[ 'availability_period' ][ 'start' ] ) ? DateTime::createFromFormat( 'Y-m-d H:i:s', $booking_system_data[ 'availability_period' ][ 'start' ], $timezone ) : null;
			$period_asb_end   = ! empty( $booking_system_data[ 'availability_period' ][ 'end' ] ) ? DateTime::createFromFormat( 'Y-m-d H:i:s', $booking_system_data[ 'availability_period' ][ 'end' ], $timezone ) : null;
			$period_start     = ! empty( $booking_system_data[ 'start' ] ) ? DateTime::createFromFormat( 'Y-m-d H:i:s', $booking_system_data[ 'start' ], $timezone ) : null;
			$period_end       = ! empty( $booking_system_data[ 'end' ] ) ? DateTime::createFromFormat( 'Y-m-d H:i:s', $booking_system_data[ 'end' ], $timezone ) : null;
			
			// Use the smaller period between the absolute availability period and the calendar start and end dates
			$availability_period = array(
				'start' => ! $period_asb_start && ! $period_start ? '' : ( $period_asb_start && ( ! $period_start || ( $period_start && $period_start < $period_asb_start ) ) ? $period_asb_start : $period_start ),
				'end'   => ! $period_asb_end && ! $period_end ? '' : ( $period_asb_end && ( ! $period_end || ( $period_end && $period_end > $period_asb_end ) ) ? $period_asb_end : $period_end )
			);
			
			// Check if the group of events is in the availability period
			if( ( $availability_period[ 'start' ] && $group_start < $availability_period[ 'start' ] && $group_start > $now )
			||  ( $availability_period[ 'end' ] && $group_start > $availability_period[ 'end' ] ) ) { 
				$is_available = false;
			}
		}
		
		// Check days off
		if( $is_available && $booking_system_data[ 'days_off' ] ) {
			$started_days_off_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_days_off_bookable' );
			foreach( $group_events as $group_event ) {
				$group_event_start_dt = new DateTime( $group_event[ 'start' ], $timezone );
				$group_event_end_dt   = new DateTime( $group_event[ 'end' ], $timezone );
				foreach( $booking_system_data[ 'days_off' ] as $off_period ) {
					$off_from = new DateTime( $off_period[ 'from' ] . ' 00:00:00', $timezone );
					$off_to   = new DateTime( $off_period[ 'to' ] . ' 23:59:59', $timezone );
					if( ( $group_event_start_dt >= $off_from && $group_event_start_dt <= $off_to )
					||  ( ! $started_days_off_bookable && $group_event_start_dt < $off_from && $group_event_end_dt > $off_from ) ) {
						$is_available = false;
						break;
					}
				}
				if( ! $is_available ) { break; }
			}
		}
		
		if( $is_available ) {
			$is_available = false;
			
			// Check the min and max quantity allowed AND
			// Check the max number of different users allowed
			$min_qty_ok = false; $max_qty_ok = true; $max_users_ok = true;
			
			$min_quantity = isset( $category_data[ 'min_bookings_per_user' ] ) ? intval( $category_data[ 'min_bookings_per_user' ] ) : 0;
			if( $min_quantity <= $group_availability && $group_availability > 0 ) { $min_qty_ok = true; }
			$max_users    = isset( $category_data[ 'max_users_per_event' ] ) ? intval( $category_data[ 'max_users_per_event' ] ) : 0;
			$max_quantity = isset( $category_data[ 'max_bookings_per_user' ] ) ? intval( $category_data[ 'max_bookings_per_user' ] ) : 0;
			
			if( $max_quantity || $max_users ) {
				$qty_booked = intval( $current_user_bookings );
				if( $max_users && $qty_booked === 0 && intval( $distinct_users ) >= $max_users ) {
					$max_users_ok = false;
				}
				if( $max_quantity && $qty_booked >= $max_quantity ) {
					$max_qty_ok = false;
				}
			}
			
			if( $min_qty_ok && $max_qty_ok && $max_users_ok ) { $is_available = true; }
		}
	}
	
	return $is_available;
}


/**
 * Sanitize events interval
 * @since 1.2.2
 * @version 1.12.0
 * @param array $interval_raw
 * @return array
 */
function bookacti_sanitize_events_interval( $interval_raw ) {
	$interval = array( 'start' => '', 'end' => '' );
	
	if( ! empty( $interval_raw[ 'start' ] ) ) {
		$interval_start = $interval_raw[ 'start' ];
		$date_start = bookacti_sanitize_date( $interval_start );
		if( $date_start ) { $interval_start = $date_start . ' 00:00:00'; }
		$interval[ 'start' ] = bookacti_sanitize_datetime( $interval_start );
	}
	
	if( ! empty( $interval_raw[ 'end' ] ) ) {
		$interval_end = $interval_raw[ 'end' ];
		$date_end = bookacti_sanitize_date( $interval_end );
		if( $date_end ) { $interval_end = $date_end . ' 23:59:59'; }
		$interval[ 'end' ] = bookacti_sanitize_datetime( $interval_end );
	}
	
	if( empty( $interval[ 'start' ] ) && empty( $interval[ 'end' ] ) ) { $interval = array(); }
	
	return apply_filters( 'bookacti_events_interval_sanitized', $interval, $interval_raw );
}


/**
 * Sanitize days off
 * @since 1.13.0
 * @param array $days_off_raw [ ['from' => 'YYYY-mm-dd', 'to' => 'YYYY-mm-dd'], ['from' => ...], ...]
 * @return array
 */
function bookacti_sanitize_days_off( $days_off_raw ) {
	// Sanitize dates
	$days_off = array();
	foreach( $days_off_raw as $off_period ) {
		$from = ! empty( $off_period[ 'from' ] ) ? bookacti_sanitize_date( $off_period[ 'from' ] ) : '';
		$to   = ! empty( $off_period[ 'to' ] ) ? bookacti_sanitize_date( $off_period[ 'to' ] ) : '';
		
		// If a field is empty, use the other field value
		if( $from && ! $to ) { $to = $from; }
		if( ! $from && $to ) { $from = $to; }
		if( ! $from || ! $to ) { continue; }
		
		// If to is after from, revert the fields value
		try { $from_dt = new DateTime( $from ); } catch ( Exception $e ) { continue; }
		try { $to_dt = new DateTime( $to ); } catch ( Exception $e ) { continue; }
		if( ! $from_dt || ! $to_dt ) { continue; }
		if( $from_dt > $to_dt ) { $temp_from = $from; $from = $to; $to = $temp_from; } 
		
		$days_off[] = array( 'from' => $from, 'to' => $to );
	}
	
	// Merge overlapping intervals
	$merged_indexes = array();
	foreach( $days_off as $i => $off_period1 ) {
		if( in_array( $i, $merged_indexes, true ) ) { continue; }
		$days_off2 = $days_off;
		$from1 = new DateTime( $off_period1[ 'from' ] );
		$to1 = new DateTime( $off_period1[ 'to' ] );
		foreach( $days_off2 as $j => $off_period2 ) {
			if( $j === $i ) { continue; }
			$merged = false;
			$merged_day_off = array( 'from' => $from1->format( 'Y-m-d' ), 'to' => $to1->format( 'Y-m-d' ) );
			$from2 = new DateTime( $off_period2[ 'from' ] );
			$to2 = new DateTime( $off_period2[ 'to' ] );
			$day_before_from2 = clone $from2;
			$day_before_from2->sub( new DateInterval( 'P1D' ) );
			$day_after_to2 = clone $to2;
			$day_after_to2->add( new DateInterval( 'P1D' ) );
			if( $from2 <= $from1 && $day_after_to2 >= $from1 ) { $merged_day_off[ 'from' ] = $off_period2[ 'from' ]; $from1 = clone $from2; $merged = true; }
			if( $day_before_from2 <= $to1 && $to2 >= $to1 )    { $merged_day_off[ 'to' ] = $off_period2[ 'to' ]; $to1 = clone $to2; $merged = true; }
			if( $from2 >= $from1 && $to2 <= $to1 )             { $merged = true; }
			if( $merged ) { $merged_indexes[] = $j; $days_off[ $i ] = $merged_day_off; unset( $days_off[ $j ] ); }
		}
	}
	
	// Sort by date (desc)
	usort( $days_off, function( $a, $b ) {
		$idx = $a[ 'from' ] === $b[ 'from' ] ? 'to' : 'from';
		$a_dt = new DateTime( $a[ $idx ] );
		$b_dt = new DateTime( $b[ $idx ] );
		return $a_dt < $b_dt ? 1 : -1;
	});
	
	return array_values( $days_off );
}


/**
 * Check if a date is in days off
 * @since 1.13.0
 * @version 1.15.11
 * @param string $date YYYY-mm-dd
 * @param array $days_off (see bookacti_sanitize_days_off)
 * @return boolean
 */
function bookacti_is_date_in_days_off( $date, $days_off ) {
	try { $date_dt = new DateTime( $date ); }
	catch ( Exception $ex ) { return false; }
	
	$in_days_off = false;
	foreach( $days_off as $off_period ) {
		$from_dt = new DateTime( $off_period[ 'from' ] );
		$to_dt = new DateTime( $off_period[ 'to' ] . ' 23:59:59' );
		if( $date_dt >= $from_dt && $date_dt <= $to_dt ) { $in_days_off = true; break; }
	}
	
	return $in_days_off;
}


/**
 * Build a user-friendly events list
 * @since 1.1.0
 * @version 1.19.7
 * @param array $booking_events
 * @param boolean $show_quantity
 * @return string
 */
function bookacti_get_formatted_booking_events_list( $booking_events, $show_quantity = true, $wrap = true ) {
	if( ! $booking_events ) { return ''; }
	
	// Format $events
	$formatted_events = array();
	foreach( $booking_events as $booking_event ) {
		$formatted_events[] = array( 
			/* translators: %s = Booking group ID (integer) */
			'group_title' => ! empty( $booking_event->group_title ) ? apply_filters( 'bookacti_translate_text', $booking_event->group_title ) : ( isset( $booking_event->group_id ) ? sprintf( esc_html__( 'Booking group #%s', 'booking-activities' ), $booking_event->group_id ) : '' ),
			'title'       => isset( $booking_event->title ) ? $booking_event->title : ( isset( $booking_event->event_title ) ? $booking_event->event_title : '' ),
			'start'       => isset( $booking_event->start ) ? bookacti_sanitize_datetime( $booking_event->start ) : ( isset( $booking_event->event_start ) ? bookacti_sanitize_datetime( $booking_event->event_start ) : '' ),
			'end'         => isset( $booking_event->end ) ? bookacti_sanitize_datetime( $booking_event->end ) : ( isset( $booking_event->event_end ) ? bookacti_sanitize_datetime( $booking_event->event_end ) : '' ),
			'quantity'    => isset( $booking_event->quantity ) ? $booking_event->quantity : '',
			'raw_event'   => $booking_event
		);
	}
	
	$messages            = bookacti_get_messages();
	$datetime_format     = isset( $messages[ 'date_format_long' ][ 'value' ] )    ? $messages[ 'date_format_long' ][ 'value' ] : '';
	$time_format         = isset( $messages[ 'time_format' ][ 'value' ] )         ? $messages[ 'time_format' ][ 'value' ] : '';
	$date_time_separator = isset( $messages[ 'date_time_separator' ][ 'value' ] ) ? $messages[ 'date_time_separator' ][ 'value' ] : '';
	$dates_separator     = isset( $messages[ 'dates_separator' ][ 'value' ] )     ? $messages[ 'dates_separator' ][ 'value' ] : '';
	$quantity_separator  = isset( $messages[ 'quantity_separator' ][ 'value' ] )  ? $messages[ 'quantity_separator' ][ 'value' ] : '';
	
	$events_list = '';
	
	if( ! empty( $formatted_events[ 0 ][ 'group_title' ] ) ) {
		$events_list .= '<li><span class="bookacti-booking-group-of-events-title">' . $formatted_events[ 0 ][ 'group_title' ] . '</span><ul class="bookacti-booking-grouped-events-list">';
	}
	
	foreach( $formatted_events as $event ) {
		// Format the event duration
		$event[ 'duration' ] = '';
		if( $event[ 'start' ] && $event[ 'end' ] ) {
			$event[ 'duration' ] = bookacti_get_formatted_event_dates( $event[ 'start' ], $event[ 'end' ], true );
		}
		
		$event = apply_filters( 'bookacti_formatted_booking_events_list_event_data', $event );
		
		// Add an element to event list if there is at least a title or a duration
		if( $event[ 'title' ] || $event[ 'duration' ] ) {
			$list_element = '<li>';
			
			if( $event[ 'title' ] ) {
				$event_title = ! empty( $event[ 'title' ] ) ? apply_filters( 'bookacti_translate_text', $event[ 'title' ] ) : '';
				$list_element .= '<span class="bookacti-booking-event-title" >' . $event_title . '</span>';
				if( $event[ 'duration' ] ) {
					$list_element .= '<span class="bookacti-booking-event-title-separator" >' . ' - ' . '</span>';
				}
			}
			if( $event[ 'duration' ] ) {
				$list_element .= $event[ 'duration' ];
			}
			
			if( $event[ 'quantity' ] && $show_quantity ) {
				$list_element .= '<span class="bookacti-booking-event-quantity-separator" >' . $quantity_separator . '</span>';
				$list_element .= '<span class="bookacti-booking-event-quantity" >' . $event[ 'quantity' ] . '</span>';
			}
			
			$list_element .= '</li>';
			$events_list  .= apply_filters( 'bookacti_formatted_booking_events_list_element', $list_element, $event );
		}
	}
	
	if( ! empty( $formatted_events[ 0 ][ 'group_title' ] ) ) {
		$events_list .= '</ul></li>';
	}
	
	// Wrap the list only if it is not empty
	if( $wrap && ! empty( $events_list ) ) {
		$events_list = '<ul class="bookacti-booking-events-list bookacti-custom-scrollbar" style="clear:both;" >' . $events_list . '</ul>';
	}
	
	return apply_filters( 'bookacti_formatted_booking_events_list', $events_list, $booking_events, $show_quantity );
}


/**
 * Get the formatted event start to event end dates
 * @since 1.9.0
 * @version 1.14.0
 * @param string $start Format: Y-m-d H:i:s
 * @param string $end Format: Y-m-d H:i:s
 * @param boolean $html
 * @return string
 */
function bookacti_get_formatted_event_dates( $start, $end, $html = true ) {
	$messages = bookacti_get_messages();
	$datetime_format = isset( $messages[ 'date_format_long' ][ 'value' ] ) ? $messages[ 'date_format_long' ][ 'value' ] : '';
	$event_start = bookacti_format_datetime( $start, $datetime_format );
	
	// Format differently if the event start and end on the same day
	$start_and_end_same_day = substr( $start, 0, 10 ) === substr( $end, 0, 10 );
	if( $start_and_end_same_day ) {
		$time_format = isset( $messages[ 'time_format' ][ 'value' ] ) ? $messages[ 'time_format' ][ 'value' ] : '';
		$event_end = bookacti_format_datetime( $end, $time_format );
		$separator = isset( $messages[ 'date_time_separator' ][ 'value' ] ) ? $messages[ 'date_time_separator' ][ 'value' ] : '';
	} else {
		$event_end = bookacti_format_datetime( $end, $datetime_format );
		$separator = isset( $messages[ 'dates_separator' ][ 'value' ] ) ? $messages[ 'dates_separator' ][ 'value' ] : '';
	}
	
	// Format without HTML
	$dates = $event_start . $separator . $event_end;
	
	// Format with HTML
	if( $html ) {
		$class = $start_and_end_same_day ? 'bookacti-booking-event-end-same-day' : '';
		$dates = '<span class="bookacti-booking-event-start" >' . $event_start . '</span>'
		       . '<span class="bookacti-booking-event-date-separator ' . $class . '" >' . $separator . '</span>'
		       . '<span class="bookacti-booking-event-end ' . $class . '" >' . $event_end . '</span>';
	}
	
	return $dates;
}


/**
 * Build a user-friendly comma separated events list
 * @since 1.7.0
 * @version 1.19.7
 * @param array $booking_events
 * @param boolean $show_quantity
 * @return string
 */
function bookacti_get_formatted_booking_events_list_raw( $booking_events, $show_quantity = true ) {
	if( ! $booking_events ) { return ''; }
	
	// Format $events
	$formatted_events = array();
	foreach( $booking_events as $booking_event ) {
		$formatted_events[] = array(
			/* translators: %s = Booking group ID (integer) */
			'group_title' => ! empty( $booking_event->group_title ) ? apply_filters( 'bookacti_translate_text', $booking_event->group_title ) : ( isset( $booking_event->group_id ) ? sprintf( esc_html__( 'Booking group #%s', 'booking-activities' ), $booking_event->group_id ) : '' ),
			'title'       => isset( $booking_event->title )    ? $booking_event->title : ( isset( $booking_event->event_title ) ? $booking_event->event_title : '' ),
			'start'       => isset( $booking_event->start )    ? bookacti_sanitize_datetime( $booking_event->start ) : ( isset( $booking_event->event_start ) ? bookacti_sanitize_datetime( $booking_event->event_start ) : '' ),
			'end'         => isset( $booking_event->end )      ? bookacti_sanitize_datetime( $booking_event->end )   : ( isset( $booking_event->event_end ) ? bookacti_sanitize_datetime( $booking_event->event_end ) : '' ),
			'quantity'    => isset( $booking_event->quantity ) ? $booking_event->quantity : '',
			'raw_event'   => $booking_event
		);
	}
	
	$messages            = bookacti_get_messages();
	$datetime_format     = isset( $messages[ 'date_format_short' ][ 'value' ] )   ? $messages[ 'date_format_short' ][ 'value' ] : '';
	$time_format         = isset( $messages[ 'time_format' ][ 'value' ] )         ? $messages[ 'time_format' ][ 'value' ] : '';
	$date_time_separator = isset( $messages[ 'date_time_separator' ][ 'value' ] ) ? $messages[ 'date_time_separator' ][ 'value' ] : '';
	$dates_separator     = isset( $messages[ 'dates_separator' ][ 'value' ] )     ? $messages[ 'dates_separator' ][ 'value' ] : '';
	$quantity_separator  = isset( $messages[ 'quantity_separator' ][ 'value' ] )  ? $messages[ 'quantity_separator' ][ 'value' ] : '';
	
	$events_list = '';
	
	if( ! empty( $formatted_events[ 0 ][ 'group_title' ] ) ) {
		$events_list .= $formatted_events[ 0 ][ 'group_title' ] . ': ';
	}
	
	$i = 0;
	foreach( $formatted_events as $event ) {
		// Format the event duration
		$event[ 'duration' ] = '';
		if( $event[ 'start' ] && $event[ 'end' ] ) {
			
			$event_start = bookacti_format_datetime( $event[ 'start' ], $datetime_format );
			
			// Format differently if the event start and end on the same day
			$start_and_end_same_day = substr( $event[ 'start' ], 0, 10 ) === substr( $event[ 'end' ], 0, 10 );
			if( $start_and_end_same_day ) {
				$event_end = bookacti_format_datetime( $event[ 'end' ], $time_format );
			} else {
				$event_end = bookacti_format_datetime( $event[ 'end' ], $datetime_format );
			}
			
			$separator = $start_and_end_same_day ? $date_time_separator : $dates_separator;
			
			// Place an arrow between start and end
			$event[ 'duration' ] = $event_start . $separator . $event_end;
		}
		
		$event = apply_filters( 'bookacti_formatted_booking_events_list_raw_event_data', $event );
		
		// Add an element to event list if there is at least a title or a duration
		if( $event[ 'title' ] || $event[ 'duration' ] ) {
			$list_element = '';
			if( $i !== 0 ) { $list_element .= ', '; }
			if( $event[ 'title' ] ) {
				$list_element .= ! empty( $event[ 'title' ] ) ? apply_filters( 'bookacti_translate_text', $event[ 'title' ] ) : '';
				if( $event[ 'duration' ] ) {
					$list_element .= ' ';
				}
			}
			if( $event[ 'duration' ] ) {
				$list_element .= $event[ 'duration' ];
			}
			
			if( $event[ 'quantity' ] && $show_quantity ) {
				$list_element .= $quantity_separator . $event[ 'quantity' ];
			}
			
			$events_list .= apply_filters( 'bookacti_formatted_booking_events_list_raw_element', $list_element, $event );
		}
		++$i;
	}
	
	return apply_filters( 'bookacti_formatted_booking_events_list_raw', $events_list, $booking_events, $show_quantity );
}


/**
 * Convert an array of events into ical format
 * @since 1.6.0
 * @version 1.8.4
 * @param array $events
 * @param string $name
 * @param string $description
 * @param int $sequence
 * @return string
 */
function bookacti_convert_events_to_ical( $events, $name = '', $description = '', $sequence = 0 ) {
	if( empty( $events[ 'events' ] ) ) { return ''; }
	
	$vcalendar = apply_filters( 'bookacti_events_ical_vcalendar_properties', array(
		'X-WR-CALNAME' => $name,
		'X-WR-CALDESC' => $description
	), $events, $sequence );
	
	$timezone = bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' );
	$timezone_obj = new DateTimeZone( $timezone );
	$occurrence_counter = array();
	$vevents = array();
	
	foreach( $events[ 'events' ] as $event ) {
		// Increase the occurrence counter
		if( ! isset( $occurrence_counter[ $event[ 'id' ] ] ) ) { $occurrence_counter[ $event[ 'id' ] ] = 0; }
		++$occurrence_counter[ $event[ 'id' ] ];

		$uid           = $event[ 'id' ] . '-' . $occurrence_counter[ $event[ 'id' ] ];
		$event_start   = new DateTime( $event[ 'start' ], $timezone_obj );
		$event_end     = new DateTime( $event[ 'end' ], $timezone_obj );
		$current_time  = new DateTime( 'now', $timezone_obj );
		$now_formatted = $current_time->format( 'Ymd\THis' );

		$vevents[] = apply_filters( 'bookacti_events_ical_vevent_properties', array(
			'UID'      => $uid,
			'DTSTART'  => $event_start->format( 'Ymd\THis' ),
			'DTEND'    => $event_end->format( 'Ymd\THis' ),
			'SUMMARY'  => bookacti_sanitize_ical_property( $event[ 'title' ], 'SUMMARY' ),
			'SEQUENCE' => $sequence
		), $event, $events, $vcalendar );
	}
	
	return bookacti_generate_ical( $vevents, $vcalendar );
}


/**
 * Generate a ICAL file of events according to booking system attributes
 * @since 1.6.0
 * @version 1.19.8
 * @param array $atts Booking system attributes
 * @param string $calname
 * @param string $caldesc
 * @param int $sequence
 */
function bookacti_export_events_page( $atts, $calname = '', $caldesc = '', $sequence = 0 ) {
	// Retrieve all events, bypass the interval and the relative availability period
	$interval_duration   = apply_filters( 'bookacti_export_events_interval_duration', 365 * 5, $atts );
	$availability_period = bookacti_get_calendar_field_availability_period( $atts );
	$events_interval     = bookacti_get_new_interval_of_events( $availability_period, array(), $interval_duration, $atts[ 'past_events' ] );
	
	// Get the events
	$events = array( 'events' => array(), 'data' => array() );
	$groups = array( 'groups' => array(), 'data' => array() );
	
	// Prepare event filters
	$event_filters = array( 
		'templates'        => $atts[ 'calendars' ], 
		'activities'       => $atts[ 'activities' ], 
		'group_categories' => $atts[ 'group_categories' ], 
		'past_events'      => $atts[ 'past_events' ], 
		'interval'         => $events_interval,
		'status'           => $atts[ 'status' ], 
		'users'            => $atts[ 'user_id' ],
		'groups_only'      => $atts[ 'groups_only' ]
	);
	
	if( $atts[ 'bookings_only' ] ) {
		$events = bookacti_fetch_booked_events( $event_filters );
	} else if( $atts[ 'groups_only' ] ) {
		if( ! in_array( 'none', $atts[ 'group_categories' ], true ) ) {
			$groups = bookacti_get_groups_of_events( array( 'templates' => $atts[ 'calendars' ], 'group_categories' => $atts[ 'group_categories' ], 'interval' => $events_interval, 'past_events' => $atts[ 'past_events' ] ) );
		}
		$events = bookacti_fetch_events_of_group_of_events_occurrences( $groups, $event_filters );
	} else {
		$events = bookacti_fetch_events( $event_filters );	
	}
	
	// Check the filename
	$filename = ! empty( $_REQUEST[ 'filename' ] ) ? sanitize_title_with_dashes( $_REQUEST[ 'filename' ] ) : ( ! empty( $atts[ 'filename' ] ) ? sanitize_title_with_dashes( $atts[ 'filename' ] ) : '' );
	if( ! $filename ) { 
		$action = ! empty( $_REQUEST[ 'action' ] ) ? sanitize_title_with_dashes( $_REQUEST[ 'action' ] ) : '';
		switch( $action ) {
			case 'bookacti_export_user_booked_events':
			case 'bookacti_export_booked_events':
				$filename = 'my-bookings';
				break;
			case 'bookacti_export_form_events':
				$filename = ! empty( $_REQUEST[ 'form_id' ] ) ? 'booking-activities-events-form-' . intval( $_REQUEST[ 'form_id' ] ) : 'booking-activities-events-form-unknown';
				break;
			default:
				$filename = 'my-events';
				break;
		}
	}
	if( substr( $filename, -4 ) !== '.ics' ) { $filename .= '.ics'; }
	
	header( 'Content-type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=' . $filename );
	header( 'Cache-Control: no-cache, must-revalidate' ); // HTTP/1.1
	header( 'Expires: Sat, 26 Jul 1997 05:00:00 GMT' ); // Expired date to force third-party calendars to refresh soon
	
	echo bookacti_convert_events_to_ical( $events, $calname, $caldesc, $sequence ); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */
	
	exit;
}




// GROUPS OF EVENTS

/**
 * Get array of groups of events from raw groups of events from database
 * @since 1.12.0
 * @version 1.17.0
 * @param array $groups Array of objects groups from database
 * @param array $raw_args {
 *  @type array $interval array( 'start' => 'Y-m-d H:i:s', 'end' => 'Y-m-d H:i:s' )
 *  @type boolean $interval_started Whether to retrieve started groups in interval
 *  @type boolean $started_groups Whether to retrieve started groups (ongoing groups that have started in the past)
 *  @type boolean $past_events Whether to compute past groups of events
 *  @type boolean $skip_exceptions Whether to retrieve occurrence on exceptions
 *  @type boolean $data_only Whether to retrieve the groups data only, not the occurrences
 * }
 * @return array
 */
function bookacti_get_groups_of_events_array_from_db_groups_of_events( $groups, $raw_args = array() ) {
	$groups_array = array( 'data' => array(), 'groups' => array() );
	if( ! $groups ) { return $groups_array; }
	
	$default_args = array(
		'interval'         => array(),
		'interval_started' => 0,
		'started_groups'   => -1,
		'past_events'      => 0,
		'skip_exceptions'  => 1,
		'data_only'        => 0
	);
	$args = wp_parse_args( $raw_args, $default_args );
	
	$started_groups_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_groups_bookable' ) ? 1 : 0;
	
	// Get group ids
	$group_ids = array();
	foreach( $groups as $group ) { $group_ids[] = $group->id; }
	
	// Get groups meta
	$groups_meta = bookacti_get_metadata( 'group_of_events', $group_ids );
	
	// Get groups events
	$groups_events = bookacti_get_groups_events( array( 'event_groups' => $group_ids ) );
	
	// Build groups data array
	foreach( $groups as $group ) {
		$group->repeat_exceptions = ! empty( $group->repeat_exceptions ) ? maybe_unserialize( $group->repeat_exceptions ) : array();
		if( ! is_array( $group->repeat_exceptions ) ) { $group->repeat_exceptions = array(); }
		
		$group_id = intval( $group->id );
		$groups_array[ 'data' ][ $group_id ] = array(
			'id'                 => $group_id,
			'multilingual_title' => $group->title,
			'title'              => ! empty( $group->title ) ? apply_filters( 'bookacti_translate_text', $group->title ) : '',
			'start'              => $group->start,
			'end'                => $group->end,
			'delta_days'         => $group->delta_days,
			'template_id'        => intval( $group->template_id ),
			'category_id'        => intval( $group->category_id ),
			'repeat_freq'        => $group->repeat_freq,
			'repeat_step'        => intval( $group->repeat_step ),
			'repeat_on'          => $group->repeat_on,
			'repeat_from'        => $group->repeat_from,
			'repeat_exceptions'  => $group->repeat_exceptions,
			'repeat_to'          => $group->repeat_to,
			'events'             => isset( $groups_events[ $group_id ] ) ? $groups_events[ $group_id ] : array(),
			'settings'           => isset( $groups_meta[ $group_id ] ) ? $groups_meta[ $group_id ] : array(),
		);
		$groups_array[ 'data' ][ $group_id ][ 'settings' ][ 'started_groups_bookable' ] = isset( $group->started_groups_bookable ) && in_array( $group->started_groups_bookable, array( 0, 1, '0', '1', true, false ), true ) ? intval( $group->started_groups_bookable ) : $started_groups_bookable;
	}
	
	if( ! $args[ 'data_only' ] ) { 
		$groups_array[ 'groups' ] = bookacti_get_occurrences_of_repeated_groups_of_events( $groups_array[ 'data' ], $args );
	}
	
	return $groups_array;
}


/**
 * Fetch events in groups occurrences
 * @since 1.12.0 (was bookacti_fetch_grouped_events)
 * @version 1.17.0
 * @global wpdb $wpdb
 * @param array $groups See bookacti_get_groups_of_events
 * @param array $raw_args {
 *  @type array $templates Array of template IDs
 *  @type array $activities Array of activity IDs
 *  @type array $interval array( 'start' => 'Y-m-d H:i:s', 'end' => 'Y-m-d H:i:s' )
 *  @type boolean $interval_started Whether to retrieve started groups in interval
 *  @type boolean $started_groups Whether to retrieve started groups (ongoing groups that have started in the past)
 *  @type boolean $past_events Whether to retrieve past events
 *  @type boolean $bounding_only Whether to retrieve the first and the last events only
 * }
 * @return array
 */
function bookacti_fetch_events_of_group_of_events_occurrences( $groups, $raw_args = array() ) {
	$events_array = array( 'data' => array(), 'events' => array() );
	if( empty( $groups[ 'groups' ] ) ) { return $events_array; }
	
	$default_args = array(
		'templates'        => array(), 
		'activities'       => array(), 
		'interval'         => array(),
		'interval_started' => 0,
		'started_groups'   => -1,
		'past_events'      => 1,
		'bounding_only'    => 0
	);
	$args = wp_parse_args( $raw_args, $default_args );
	$args[ 'templates' ]  = array_unique( array_map( 'intval', $args[ 'templates' ] ) );
	$args[ 'activities' ] = array_unique( array_map( 'intval', $args[ 'activities' ] ) );
	
	$started_groups_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_groups_bookable' ) ? 1 : 0;
	
	// Get current datetime
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$now_dt   = new DateTime( 'now', $timezone );
	
	$grouped_events = $events_ids = array();
	
	// Get all the distinct events in the groups occurrences
	foreach( $groups[ 'groups' ] as $group_id => $group_occurrences ) {
		foreach( $group_occurrences as $group_date => $group_events ) {
			foreach( $group_events as $group_event ) {
				$index = $group_event[ 'start' ] . '_' . $group_event[ 'end' ] . '_' . $group_event[ 'id' ];
				$group = isset( $groups[ 'data' ][ $group_id ] ) ? $groups[ 'data' ][ $group_id ] : array();
				
				// Check if the event was already added
				if( isset( $grouped_events[ $index ] ) ) { continue; }
				
				// Check if the event is past
				$group_event_start_dt   = DateTime::createFromFormat( 'Y-m-d H:i:s', $group_event[ 'start' ], $timezone );
				$group_event_end_dt     = DateTime::createFromFormat( 'Y-m-d H:i:s', $group_event[ 'end' ], $timezone );
				$started_group_bookable = isset( $group[ 'settings' ][ 'started_groups_bookable' ] ) && in_array( $group[ 'settings' ][ 'started_groups_bookable' ], array( 0, 1, '0', '1', true, false ), true ) ? intval( $group[ 'settings' ][ 'started_groups_bookable' ] ) : $started_groups_bookable;
				$get_started_groups     = $started_group_bookable && $group_event_end_dt > $now_dt;
				if( ! $args[ 'past_events' ] && $group_event_start_dt < $now_dt && ! $get_started_groups ) { continue; }
				
				// Check if the event is in the desired interval
				$interval_start_dt           = ! empty( $args[ 'interval' ][ 'start' ] ) ? new DateTime( $args[ 'interval' ][ 'start' ], $timezone ) : null;
				$interval_end_dt             = ! empty( $args[ 'interval' ][ 'end' ] ) ? new DateTime( $args[ 'interval' ][ 'end' ], $timezone ) : null;
				$get_started_interval_events = ( $args[ 'interval_started' ] || ( ! $args[ 'past_events' ] && $started_group_bookable && $interval_start_dt <= $now_dt ) ) && $group_event_end_dt > $interval_start_dt;
				if( $interval_start_dt && $group_event_start_dt < $interval_start_dt && ! $get_started_interval_events ) { continue; }
				if( $interval_end_dt && $group_event_start_dt > $interval_end_dt ) { continue; }
				
				$grouped_events[ $index ] = $group_event;
				$events_ids[ $index ]     = $group_event[ 'id' ];
			}
		}
	}
	ksort( $grouped_events );
	
	// Get the grouped events data
	$events_ids  = array_values( bookacti_ids_to_array( array_values( $events_ids ) ) );
	$events_data = $events_ids ? bookacti_fetch_events( array( 'events' => $events_ids, 'past_events' => 1, 'data_only' => 1 ) ) : array( 'data' => array() );
	
	// Check if the events are part of the desired templates and activities
	if( $args[ 'templates' ] || $args[ 'activities' ] ) {
		foreach( $grouped_events as $i => $grouped_event ) {
			// Check if the event data exists
			if( empty( $events_data[ 'data' ][ $grouped_event[ 'id' ] ] ) ) { unset( $grouped_events[ $i ] ); continue; }
			
			// Check if the event is part of the desired templates / activities
			if( ( $args[ 'templates' ]  && ! in_array( intval( $events_data[ 'data' ][ $grouped_event[ 'id' ] ][ 'template_id' ] ), $args[ 'templates' ], true ) )
			||  ( $args[ 'activities' ] && ! in_array( intval( $events_data[ 'data' ][ $grouped_event[ 'id' ] ][ 'activity_id' ] ), $args[ 'activities' ], true ) ) ) {
				unset( $grouped_events[ $i ] );
				unset( $events_data[ 'data' ][ $grouped_event[ 'id' ] ] );
				continue;
			}
		}
	}
	
	// Keep only the first and the last events
	if( $args[ 'bounding_only' ] ) {
		$grouped_events_keys     = array_keys( $grouped_events );
		$last_grouped_event_key  = end( $grouped_events_keys );
		$first_grouped_event_key = reset( $grouped_events_keys );
		$grouped_events          = $last_grouped_event_key !== $first_grouped_event_key ? array( $grouped_events[ $first_grouped_event_key ], $grouped_events[ $last_grouped_event_key ] ) : array( $grouped_events[ $first_grouped_event_key ] );
	}
	
	$events_array = array( 'data' => $events_data[ 'data' ], 'events' => array_values( $grouped_events ) );
	
	return apply_filters( 'bookacti_get_grouped_events', $events_array, $groups, $args );
}


/**
 * Get the bounding dates of groups of events without generating their occurrences. The result is theorical and may not be accurate.
 * @since 1.12.0 (was bookacti_fetch_grouped_events)
 * @version 1.17.0
 * @global wpdb $wpdb
 * @param array $groups See bookacti_get_groups_of_events
 * @param array $raw_args {
 *  @type array $interval array( 'start' => 'Y-m-d H:i:s', 'end' => 'Y-m-d H:i:s' )
 *  @type boolean $interval_started Whether to retrieve started groups in interval
 *  @type boolean $started_groups Whether to retrieve started groups (ongoing groups that have started in the past)
 *  @type boolean $past_events Whether to take past events into account
 *  @type boolean $groups_first_event_only Whether to retrieve the first event of the group only
 * }
 * @return array
 */
function bookacti_get_bounding_events_from_groups_of_events_heuristic( $groups, $raw_args = array() ) {
	if( empty( $groups[ 'data' ] ) ) { return array(); }
	
	$default_args = array(
		'interval'                => array(),
		'interval_started'        => 1,
		'started_groups'          => -1,
		'past_events'             => 1,
		'groups_first_event_only' => 0
	);
	$args = wp_parse_args( $raw_args, $default_args );
	
	$started_groups_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_groups_bookable' ) ? 1 : 0;
	
	// Get current datetime
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$now_dt   = new DateTime( 'now', $timezone );
	
	// Make the interval starts from now if the past events are not retrieved
	$interval_start_dt = ! empty( $args[ 'interval' ][ 'start' ] ) ? new DateTime( $args[ 'interval' ][ 'start' ], $timezone ) : null;
	$interval_end_dt   = ! empty( $args[ 'interval' ][ 'end' ] ) ? new DateTime( $args[ 'interval' ][ 'end' ], $timezone ) : null;
	if( ! $args[ 'past_events' ] && ! $interval_start_dt ) {
		$interval_start_dt = clone $now_dt;
	}
	
	// Get the events of the groups
	$grouped_events = array();
	foreach( $groups[ 'data' ] as $group_id => $group ) {
		// For the repeated groups, get the events of the first and the last theorical groups
		if( $group[ 'repeat_freq' ] && $group[ 'repeat_freq' ] !== 'none' ) {
			// The occurrences of the groups are based on its first event, so compute the occurrences of the first event
			$first_event = reset( $group[ 'events' ] );
			$dummy_event = array( 
				'template_id'       => $group[ 'template_id' ],
				'start'             => $first_event[ 'start' ],
				'end'               => $first_event[ 'end' ],
				'repeat_freq'       => $group[ 'repeat_freq' ],
				'repeat_step'       => $group[ 'repeat_step' ],
				'repeat_on'         => $group[ 'repeat_on' ],
				'repeat_from'       => $group[ 'repeat_from' ],
				'repeat_to'         => $group[ 'repeat_to' ],
				'repeat_exceptions' => $group[ 'repeat_exceptions' ]
			);

			$dummy_args = array( 
				'interval'        => $args[ 'interval' ],
				'skip_exceptions' => 1,
				'past_events'     => 1, // Get past occurrences too, we need to make the past / started groups check later to take the whole group into account
				'bounding_only'   => $args[ 'groups_first_event_only' ] ? 0 : 1
			);
			
			$started_group_bookable = isset( $group[ 'settings' ][ 'started_groups_bookable' ] ) && in_array( $group[ 'settings' ][ 'started_groups_bookable' ], array( 0, 1, '0', '1', true, false ), true ) ? intval( $group[ 'settings' ][ 'started_groups_bookable' ] ) : $started_groups_bookable;
			$get_started_groups     = $args[ 'started_groups' ] > 0 || ( $args[ 'started_groups' ] < 0 && $started_group_bookable );
			
			// Started interval and Started groups bookable
			if( $interval_start_dt && ( $args[ 'interval_started' ] || ( ! $args[ 'past_events' ] && $interval_start_dt <= $now_dt && $get_started_groups ) ) ) {
				$group_interval_start_dt = clone $interval_start_dt;
				$group_interval_start_dt->sub( new DateInterval( 'P' . abs( intval( $group[ 'delta_days' ] ) ) . 'D' ) );
				$group_interval_start_dt->setTime( 00, 00, 00 );
				$dummy_args[ 'interval' ][ 'start' ] = $group_interval_start_dt->format( 'Y-m-d H:i:s' );
			}
			
			$first_event_occurrences = bookacti_get_occurrences_of_repeated_event( (object) $dummy_event, $dummy_args );
			
			// Compute the theorical (expected) events of the bounding group occurrences
			$first_event_start_dt = new DateTime( $first_event[ 'start' ], $timezone );
			foreach( $first_event_occurrences as $first_event_occurrence ) {
				$first_event_occurrence_dt = new DateTime( $first_event_occurrence[ 'start' ], $timezone );
				$occurrence_events = array();
				$is_incomplete = false;

				// Compute the events of the group from their first event
				foreach( $group[ 'events' ] as $group_event ) {
					$group_event_start_dt = new DateTime( $group_event[ 'start' ], $timezone );
					$group_event_end_dt   = new DateTime( $group_event[ 'end' ], $timezone );
					$delta    = bookacti_php_date_interval_in_seconds( $first_event_start_dt->diff( $group_event_start_dt, true ) );
					$duration = bookacti_php_date_interval_in_seconds( $group_event_start_dt->diff( $group_event_end_dt, true ) );
					$desired_event_start_dt = clone $first_event_occurrence_dt;
					$desired_event_start_dt = $desired_event_start_dt->add( $delta );
					$desired_event_end_dt = clone $desired_event_start_dt;
					$desired_event_end_dt->add( $duration );
					
					$desired_event = array_merge( $group_event, array( 'start' => $desired_event_start_dt->format( 'Y-m-d H:i:s' ), 'end' => $desired_event_end_dt->format( 'Y-m-d H:i:s' ) ) );
					$grouped_events[] = $desired_event;
					
					if( $args[ 'groups_first_event_only' ] ) { break; }
				}
			}
			
		// For non repeated groups, get their events
		} else {
			$group_events = $group[ 'events' ];
			if( $args[ 'groups_first_event_only' ] ) {
				$group_events = array();
				if( ! empty( $group[ 'events' ] ) ) {
					$group_events[] = reset( $group[ 'events' ] );
				}
			}
			$grouped_events = array_merge( $grouped_events, $group_events );
		}
	}
	
	// Get the bounding events
	$bounding_dt = array();
	$bounding_events = array();
	foreach( $grouped_events as $i => $grouped_event ) {
		$grouped_event_start_dt = new DateTime( $grouped_event[ 'start' ], $timezone );
		$grouped_event_end_dt   = new DateTime( $grouped_event[ 'end' ], $timezone );
		
		// Maybe allow started events
		$group                  = isset( $grouped_event[ 'group_id' ] ) && isset( $groups[ 'data' ][ $grouped_event[ 'group_id' ] ] ) ? $groups[ 'data' ][ $grouped_event[ 'group_id' ] ] : array();
		$started_group_bookable = isset( $group[ 'settings' ][ 'started_groups_bookable' ] ) && in_array( $group[ 'settings' ][ 'started_groups_bookable' ], array( 0, 1, '0', '1', true, false ), true ) ? intval( $group[ 'settings' ][ 'started_groups_bookable' ] ) : $started_groups_bookable;
		$get_started_groups     = $args[ 'started_groups' ] > 0 || ( $args[ 'started_groups' ] < 0 && $started_group_bookable );
		$is_started_bookable    = $get_started_groups && $grouped_event_end_dt > $interval_start_dt;
		
		// Check if the event is in the desired interval (this checks for past_events too)
		if( $interval_start_dt && $grouped_event_start_dt < $interval_start_dt && ! $is_started_bookable ) { continue; }
		if( $interval_end_dt && $grouped_event_start_dt > $interval_end_dt ) { continue; }

		// Keep only the first and the last events
		if( empty( $bounding_dt[ 'start' ] ) || ( ! empty( $bounding_dt[ 'start' ] ) && $grouped_event_start_dt < $bounding_dt[ 'start' ] ) ) { $bounding_dt[ 'start' ] = clone $grouped_event_start_dt; $bounding_events[ 'first' ] = $grouped_event; }
		if( empty( $bounding_dt[ 'end' ] ) || ( ! empty( $bounding_dt[ 'end' ] ) && $grouped_event_start_dt > $bounding_dt[ 'end' ] ) )       { $bounding_dt[ 'end' ] = clone $grouped_event_start_dt; $bounding_events[ 'last' ] = $grouped_event;  }
	}
	
	// Keep only one event if it is both the first and the last, and remove the array keys
	if( $bounding_events ) {
		$bounding_events = $bounding_events[ 'first' ] == $bounding_events[ 'last' ] ? array( $bounding_events[ 'first' ] ) : array( $bounding_events[ 'first' ], $bounding_events[ 'last' ] );
	}
	
	return apply_filters( 'bookacti_bounding_events_from_groups_of_events_heuristic', $bounding_events, $groups, $args );
}


/**
 * Get occurrences of repeated events
 * @since 1.12.0
 * @version 1.18.2
 * @param object $groups Groups data 
 * @param array $raw_args {
 *  @type array $interval array( 'start' => 'Y-m-d H:i:s', 'end' => 'Y-m-d H:i:s' )
 *  @type boolean $interval_started Whether to retrieve started groups in interval
 *  @type boolean $started_groups Whether to retrieve started groups (ongoing groups that have started in the past)
 *  @type boolean $past_events Whether to compute past groups of events
 *  @type boolean $skip_exceptions Whether to generate groups of events on repeat exceptions
 * }
 * @return array
 */
function bookacti_get_occurrences_of_repeated_groups_of_events( $groups, $raw_args ) {
	$group_occurrences = array();
	if( ! $groups ) { return $group_occurrences; }
	
	// Sanitize args
	$default_args = array(
		'interval'         => array(),
		'interval_started' => 0,
		'started_groups'   => -1,
		'past_events'      => 0,
		'skip_exceptions'  => 1
	);
	$args = array_intersect_key( wp_parse_args( $raw_args, $default_args ), $default_args );
	$args[ 'interval' ]         = bookacti_sanitize_events_interval( $args[ 'interval' ] );
	$args[ 'past_events' ]      = intval( $args[ 'past_events' ] );
	$args[ 'interval_started' ] = intval( $args[ 'interval_started' ] );
	$args[ 'started_groups' ]   = intval( $args[ 'started_groups' ] );
	
	$interval_start_dt       = ! empty( $args[ 'interval' ][ 'start' ] ) ? new DateTime( $args[ 'interval' ][ 'start' ] ) : null;
	$started_groups_bookable = bookacti_get_setting_value( 'bookacti_general_settings', 'started_groups_bookable' ) ? 1 : 0;
	
	$timezone = new DateTimeZone( bookacti_get_setting_value( 'bookacti_general_settings', 'timezone' ) );
	$now_dt   = new DateTime( 'now', $timezone );
	
	// Add single groups (non-repeated) to the occurrences list, and keep the repeated groups for later
	foreach( $groups as $group_id => $group ) {
		$is_repeated = ! empty( $group[ 'repeat_freq' ] ) && ! empty( $group[ 'repeat_from' ] ) && ! empty( $group[ 'repeat_to' ] ) && $group[ 'repeat_freq' ] !== 'none';
		if( $is_repeated ) { continue; }
		
		// Remove non-repeated groups from the array
		unset( $groups[ $group_id ] );
		
		// Skip group if it has no events
		if( empty( $group[ 'events' ] ) ) { continue; }
		
		// Check if the group is past or has started and maybe include it, according to past_events and started_groups options
		$last_event     = end( $group[ 'events' ] );
		$first_event    = reset( $group[ 'events' ] );
		$first_event_dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $first_event[ 'start' ], $timezone );
		$last_event_dt  = DateTime::createFromFormat( 'Y-m-d H:i:s', $last_event[ 'end' ], $timezone );
		$has_started    = $first_event_dt < $now_dt;
		$has_ended      = $last_event_dt <= $now_dt;
		
		if( ! $args[ 'past_events' ] && $has_started ) {
			// Past group
			if( $has_ended ) {
				continue;
			}
			// Started group
			else if( ! $args[ 'started_groups' ] || ( $args[ 'started_groups' ] < 0 && empty( $group[ 'settings' ][ 'started_groups_bookable' ] ) ) ) {
				continue;
			}
		}
		
		$group_occurrences[ $group_id ] = array( substr( $first_event[ 'start' ], 0, 10 ) => $group[ 'events' ] );
	}
	
	if( ! $groups ) { return $group_occurrences; }
	$group_ids = bookacti_ids_to_array( array_keys( $groups ) );
	
	// Get cache
	$args_hash = md5( json_encode( array_merge( $args, array( 'group_ids' => $group_ids ) ) ) );
	$cache     = wp_cache_get( 'groups_occurrences_' . $args_hash, 'bookacti' );
	if( $cache ) { return $cache + $group_occurrences; }
	
	// In order to compute the repeated groups, we need to retrieve the events possibly included in these groups
	// Retrieve as few events as possible
	$repeated_args              = array( 'templates' => array(), 'activities' => array(), 'past_events' => 1 );
	$repeated_interval_start_dt = false;
	$repeated_interval_end_dt   = false;
	foreach( $groups as $group_id => $group ) {
		// Skip group if it has no events
		if( empty( $group[ 'events' ] ) ) { continue; }
		
		if( ! empty( $group[ 'template_id' ] ) && ! in_array( $group[ 'template_id' ], $repeated_args[ 'templates' ], true ) )	{ $repeated_args[ 'templates' ][] = $group[ 'template_id' ]; }
		foreach( $group[ 'events' ] as $group_event ) {
			if( ! empty( $group_event[ 'activity_id' ] ) && ! in_array( $group_event[ 'activity_id' ], $repeated_args[ 'activities' ], true ) )	{ $repeated_args[ 'activities' ][] = $group_event[ 'activity_id' ]; }
		}
		
		$repeat_from_dt = new DateTime( $group[ 'repeat_from' ] . ' 00:00:00' );
		$repeat_to_dt   = new DateTime( $group[ 'repeat_to' ] . ' 00:00:00' );
		
		// We must retrieve the events of the last group too, so add the group duration to the repeat_to date
		$last_event     = end( $group[ 'events' ] );
		$first_event    = reset( $group[ 'events' ] );
		$first_event_dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $first_event[ 'start' ], $timezone );
		$last_event_dt  = DateTime::createFromFormat( 'Y-m-d H:i:s', $last_event[ 'end' ], $timezone );
		$group_duration = bookacti_php_date_interval_in_seconds( $first_event_dt->diff( $last_event_dt, true ) );
		$repeat_to_dt->add( $group_duration );
		$repeat_to_dt->setTime( 23, 59, 59 );
		
		if( ! $repeated_interval_start_dt || ( $repeated_interval_start_dt && $repeat_from_dt < $repeated_interval_start_dt ) ) { $repeated_interval_start_dt = $repeat_from_dt; }
		if( ! $repeated_interval_end_dt || ( $repeated_interval_end_dt && $repeat_to_dt > $repeated_interval_end_dt ) ) { $repeated_interval_end_dt = $repeat_to_dt; }
	}
	
	if( ! $repeated_args[ 'templates' ] ) { return $group_occurrences; }
	
	// Get events that are possibly included in the repeated groups of events
	$repeated_args[ 'interval' ] = array( 
		'start' => $repeated_interval_start_dt ? $repeated_interval_start_dt->format( 'Y-m-d H:i:s' ) : '', 
		'end'   => $repeated_interval_end_dt ? $repeated_interval_end_dt->format( 'Y-m-d H:i:s' ) : ''
	);
	$possibly_grouped_events_not_indexed = bookacti_fetch_events( $repeated_args );
	
	// Index these events so we can easily identify them
	$possibly_grouped_events = array();
	foreach( $possibly_grouped_events_not_indexed[ 'events' ] as $event ) {
		$template_id = isset( $possibly_grouped_events_not_indexed[ 'data' ][ $event[ 'id' ] ] ) ? $possibly_grouped_events_not_indexed[ 'data' ][ $event[ 'id' ] ][ 'template_id' ] : 0;
		$activity_id = isset( $possibly_grouped_events_not_indexed[ 'data' ][ $event[ 'id' ] ] ) ? $possibly_grouped_events_not_indexed[ 'data' ][ $event[ 'id' ] ][ 'activity_id' ] : 0;
		$index = $template_id . '_' . $activity_id . '_' . $event[ 'start' ] . '_' . $event[ 'end' ];
		if( ! isset( $possibly_grouped_events[ $index ] ) ) { $possibly_grouped_events[ $index ] = array(); }
		$possibly_grouped_events[ $index ][ $event[ 'id' ] ] = $event;
	}
	
	// Compute the groups occurrences
	foreach( $groups as $group_id => $group ) {
		// Skip group if it has no events
		if( empty( $group[ 'events' ] ) ) { continue; }
		
		// The occurrences of the groups are based on its first event, so compute the occurrences of the first event
		$first_event = reset( $group[ 'events' ] );
		$dummy_event = array( 
			'template_id'       => $group[ 'template_id' ],
			'start'             => $first_event[ 'start' ],
			'end'               => $first_event[ 'end' ],
			'repeat_freq'       => $group[ 'repeat_freq' ],
			'repeat_step'       => $group[ 'repeat_step' ],
			'repeat_on'         => $group[ 'repeat_on' ],
			'repeat_from'       => $group[ 'repeat_from' ],
			'repeat_to'         => $group[ 'repeat_to' ],
			'repeat_exceptions' => $group[ 'repeat_exceptions' ],
		);
		
		// Get the occurrences of the first event of the group (it will determine the other group occurrences)
		$dummy_args = array( 
			'interval'        => $args[ 'interval' ],
			'skip_exceptions' => $args[ 'skip_exceptions' ],
			'past_events'     => 1, // Get past occurrences too, we need to make the past / started groups check later to take the whole group into account
		);
		
		$started_group_bookable = isset( $group[ 'settings' ][ 'started_groups_bookable' ] ) && in_array( $group[ 'settings' ][ 'started_groups_bookable' ], array( 0, 1, '0', '1', true, false ), true ) ? intval( $group[ 'settings' ][ 'started_groups_bookable' ] ) : $started_groups_bookable;
		$get_started_groups     = $args[ 'started_groups' ] > 0 || ( $args[ 'started_groups' ] < 0 && $started_group_bookable );
		
		// Started interval and Started groups bookable
		if( $interval_start_dt && ( $args[ 'interval_started' ] || ( ! $args[ 'past_events' ] && $interval_start_dt <= $now_dt && $get_started_groups ) ) ) {
			$group_interval_start_dt = clone $interval_start_dt;
			$group_interval_start_dt->sub( new DateInterval( 'P' . abs( intval( $group[ 'delta_days' ] ) ) . 'D' ) );
			$group_interval_start_dt->setTime( 00, 00, 00 );
			$dummy_args[ 'interval' ][ 'start' ] = $group_interval_start_dt->format( 'Y-m-d H:i:s' );
		}
		
		$first_event_occurrences = bookacti_get_occurrences_of_repeated_event( (object) $dummy_event, $dummy_args );
		
		// Compute the theorical (expected) events of each occurrence
		$first_event_start_dt = new DateTime( $first_event[ 'start' ] );
		foreach( $first_event_occurrences as $first_event_occurrence ) {
			$first_event_occurrence_dt = new DateTime( $first_event_occurrence[ 'start' ] );
			$occurrence_events = array();
			$is_incomplete = false;
			
			// Compute the events of the group from their first event
			foreach( $group[ 'events' ] as $group_event ) {
				$group_event_start_dt = new DateTime( $group_event[ 'start' ] );
				$group_event_end_dt   = new DateTime( $group_event[ 'end' ] );
				$delta    = bookacti_php_date_interval_in_seconds( $first_event_start_dt->diff( $group_event_start_dt, true ) );
				$duration = bookacti_php_date_interval_in_seconds( $group_event_start_dt->diff( $group_event_end_dt, true ) );
				$desired_event_start_dt = clone $first_event_occurrence_dt;
				$desired_event_start_dt = $desired_event_start_dt->add( $delta );
				$desired_event_end_dt = clone $desired_event_start_dt;
				$desired_event_end_dt->add( $duration );
				
				// Check if the desired event exists (same template, same activity, matching the desired dates)
				$desired_index = $group[ 'template_id' ] . '_' . $group_event[ 'activity_id' ] . '_' . $desired_event_start_dt->format( 'Y-m-d H:i:s' ) . '_' . $desired_event_end_dt->format( 'Y-m-d H:i:s' );
				if( empty( $possibly_grouped_events[ $desired_index ] ) ) { $is_incomplete = true; break; }
				
				// Preferably look for same event ID too, else, use the first event matching the above criteria
				$grouped_event = ! empty( $possibly_grouped_events[ $desired_index ][ $group_event[ 'id' ] ] ) ? $possibly_grouped_events[ $desired_index ][ $group_event[ 'id' ] ] : reset( $possibly_grouped_events[ $desired_index ] );
				
				$occurrence_events[] = array(
					'id'          => intval( $grouped_event[ 'id' ] ),
					'title'       => $grouped_event[ 'title' ],
					'color'       => $grouped_event[ 'color' ],
					'start'       => $grouped_event[ 'start' ],
					'end'         => $grouped_event[ 'end' ],
					'activity_id' => $group_event[ 'activity_id' ]
				);
			}
			if( $is_incomplete ) { continue; }
			
			// Check if the group is past or has started and maybe include it, according to past_events and started_groups options
			$last_event     = end( $occurrence_events );
			$first_event    = reset( $occurrence_events );
			$first_event_dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $first_event[ 'start' ], $timezone );
			$last_event_dt  = DateTime::createFromFormat( 'Y-m-d H:i:s', $last_event[ 'end' ], $timezone );
			$has_started    = $first_event_dt < $now_dt;
			$has_ended      = $last_event_dt <= $now_dt;
			
			if( ! $args[ 'past_events' ] && $has_started ) {
				// Past group
				if( $has_ended ) {
					continue;
				}
				// Started group
				else if( ! $args[ 'started_groups' ] || ( $args[ 'started_groups' ] < 0 && empty( $group[ 'settings' ][ 'started_groups_bookable' ] ) ) ) {
					continue;
				}
			}
			
			if( ! isset( $group_occurrences[ $group_id ] ) ) { $group_occurrences[ $group_id ] = array(); }
			$group_occurrences[ $group_id ][ $first_event_occurrence_dt->format( 'Y-m-d' ) ] = $occurrence_events;
		}
	}
	
	// Set cache
	wp_cache_set( 'groups_occurrences_' . $args_hash, $group_occurrences, 'bookacti' );
	$hashes = wp_cache_get( 'groups_occurrences_hashes', 'bookacti' );
	if( ! $hashes ) { $hashes = array(); }
	$hashes[] = $args_hash;
	wp_cache_set( 'groups_occurrences_hashes', $hashes, 'bookacti' );
	
	return $group_occurrences;
}


/**
 * Book all events of a group
 * @version 1.16.42
 * @param array $booking_group_data Sanitized with bookacti_sanitize_booking_group_data
 * @return int|boolean
 */
function bookacti_book_group_of_events( $booking_group_data ) {
	// Insert the booking group
	$booking_group_id = bookacti_insert_booking_group( $booking_group_data );
	$grouped_events = $booking_group_data[ 'grouped_events' ];
	
	// Insert the bookings of the group
	if( $booking_group_id && $grouped_events ) {
		foreach( $grouped_events as $i => $event ) {
			$booking_data = bookacti_sanitize_booking_data( array( 
				'group_id'        => $booking_group_id,
				'user_id'         => $booking_group_data[ 'user_id' ],
				'form_id'         => $booking_group_data[ 'form_id' ],
				'order_id'        => $booking_group_data[ 'order_id' ],
				'event_id'        => $event[ 'id' ],
				'event_start'     => $event[ 'start' ],
				'event_end'       => $event[ 'end' ],
				'quantity'        => $booking_group_data[ 'quantity' ],
				'status'          => $booking_group_data[ 'status' ],
				'payment_status'  => $booking_group_data[ 'payment_status' ],
				'expiration_date' => $booking_group_data[ 'expiration_date' ],
				'active'          => $booking_group_data[ 'active' ]
			) );
			$booking_id = bookacti_insert_booking( $booking_data );
			$grouped_events[ $i ][ 'booking_id' ] = $booking_id;
		}
	}
	
	if( $booking_group_id ) {
		do_action( 'bookacti_booking_group_fully_inserted', $booking_group_id, $grouped_events, $booking_group_data );
	}
	
	return $booking_group_id;
}


/**
 * Get events of a group
 * @version 1.12.0
 * @global wpdb $wpdb
 * @param int $group_id
 * @return array
 */
function bookacti_get_group_events( $group_id ) {
	$groups_events = bookacti_get_groups_events( array( 'event_groups' => array( $group_id ) ) );
	return isset( $groups_events[ $group_id ] ) ? $groups_events[ $group_id ] : array();
}


/**
 * Get number of bookings per group of events
 * @since 1.12.0
 * @version 1.15.10
 * @param array $groups Groups of events (see bookacti_get_groups_of_events)
 * @param array $raw_bookings_args {
 *  @type array $users Array of users IDs
 *  @type array $status Array of booking status
 * }
 * @return array
 */
function bookacti_get_number_of_bookings_per_group_of_events( $groups, $raw_bookings_args = array() ) {
	$default_args = array(
		'users'  => array(),
		'status' => array()
	);
	$bookings_args = wp_parse_args( $raw_bookings_args, $default_args );
	if( $bookings_args[ 'users' ] ) { $bookings_args[ 'in__user_id' ] = $bookings_args[ 'users' ]; }
	
	// Get the grouped event IDs and the min interval containing all the grouped events in order to retrieve only the necessary events / bookings
	$events_ids = array();
	$interval_dt = array();
	foreach( $groups[ 'groups' ] as $group_id => $groups_per_dates ) {
		foreach( $groups_per_dates as $group_date => $group_events ) {
			foreach( $group_events as $group_event ) {
				$event_id = intval( $group_event[ 'id' ] );
				$group_event_start_dt = new DateTime( $group_event[ 'start' ] );
				$group_event_end_dt = new DateTime( $group_event[ 'end' ] );
				if( ! in_array( $event_id, $events_ids, true ) ) { $events_ids[] = $event_id; }
				if( empty( $interval_dt[ 'start' ] ) || ( isset( $interval_dt[ 'start' ] ) && $interval_dt[ 'start' ] > $group_event_start_dt ) ) { $interval_dt[ 'start' ] = $group_event_start_dt; }
				if( empty( $interval_dt[ 'end' ] ) || ( isset( $interval_dt[ 'end' ] ) && $interval_dt[ 'end' ] < $group_event_end_dt ) ) { $interval_dt[ 'end' ] = $group_event_end_dt; }
			}
		}
	}
	
	// Sanitize the min interval of events containing all the grouped events
	$interval = bookacti_sanitize_events_interval( array( 
		'start' => ! empty( $interval_dt[ 'start' ] ) ? $interval_dt[ 'start' ]->format( 'Y-m-d H:i:s' ) : '',
		'end' => ! empty( $interval_dt[ 'end' ] ) ? $interval_dt[ 'end' ]->format( 'Y-m-d H:i:s' ) : ''
	) );
	
	// Get the grouped events to compute their total availability
	$events_filters = array( 'events' => $events_ids, 'interval' => $interval, 'skip_exceptions' => 0, 'past_events' => 1 );
	$events = $events_ids ? bookacti_fetch_events( $events_filters ) : array();
	
	// Get the grouped events bookings to compute their quantity booked, the number of distinct users and the number of bookings of the current user
	$bookings_filters = bookacti_format_booking_filters( 
		array_merge( $bookings_args, array(
			'in__event_id' => $events_ids,
			'from'         => ! empty( $interval[ 'start' ] ) ? $interval[ 'start' ] : '',
			'to'           => ! empty( $interval[ 'end' ] ) ? $interval[ 'end' ] : '',
			'active'       => 1,
			'fecth_meta'   => 0
		) 
	) );
	$bookings = $events_ids ? bookacti_get_bookings( $bookings_filters ) : array();
	
	// Compute the number of bookings per group per event
	$current_user_id = apply_filters( 'bookacti_current_user_id', get_current_user_id() );
	$bookings_nb_per_event = array();
	$bookings_qty_per_group_per_event = array();
	foreach( $bookings as $booking ) {
		$event_identifier = $booking->event_id . '_' . $booking->event_start . '_' . $booking->event_end;
		$user_id = $booking->user_id;
		
		// Set the default values per event
		if( ! isset( $bookings_nb_per_event[ $event_identifier ] ) ) { 
			$bookings_nb_per_event[ $event_identifier ] = array(
				'quantity' => 0,
				'current_user_bookings' => 0,
				'user_ids' => array()
			);
		}
		
		// Quantity booked per event
		$bookings_nb_per_event[ $event_identifier ][ 'quantity' ] += intval( $booking->quantity );
		
		// Quantity booked by the current user per event
		if( $user_id == $current_user_id ) { $bookings_nb_per_event[ $event_identifier ][ 'current_user_bookings' ] += intval( $booking->quantity ); }
		
		// Distinct users who have booked each event
		if( ! in_array( $user_id, $bookings_nb_per_event[ $event_identifier ][ 'user_ids' ], true ) ) { $bookings_nb_per_event[ $event_identifier ][ 'user_ids' ][] = $user_id; }
		
		// For the following, make sure the booking was part of a group, else, skip it
		$group_id = ! empty( $booking->event_group_id ) ? intval( $booking->event_group_id ) : 0;
		if( ! $group_id ) { continue; }
		
		$group_date = ! empty( $booking->group_date ) ? $booking->group_date : 0;
		// If the date was not set, take the first event date as reference // BACKWARD COMPATIBILITY
		if( ! $group_date && ! empty( $groups[ 'data' ][ $group_id ][ 'events' ][ 0 ][ 'start' ] ) ) { $group_date = substr( $groups[ 'data' ][ $group_id ][ 'events' ][ 0 ][ 'start' ], 0, 10 ); }
		if( ! $group_date ) { continue; }
		
		$group_identifier = $group_id . '_' . $group_date;
		
		if( ! isset( $bookings_qty_per_group_per_event[ $group_identifier ] ) ) { $bookings_qty_per_group_per_event[ $group_identifier ] = array(); }
		if( ! isset( $bookings_qty_per_group_per_event[ $group_identifier ][ $event_identifier ] ) ) { $bookings_qty_per_group_per_event[ $group_identifier ][ $event_identifier ] = 0; }
		
		// We also want to know how many bookings per event were part of each groups
		// Quantity booked per group per event
		$bookings_qty_per_group_per_event[ $group_identifier ][ $event_identifier ] += intval( $booking->quantity );
	}
	
	
	// Compute total availability per group of events
	$user_ids_per_group = array();
	$bookings_nb_per_group = array();
	foreach( $groups[ 'groups' ] as $group_id => $groups_per_date ) {
		foreach( $groups_per_date as $group_date => $group_events ) {
			$group_identifier = $group_id . '_' . $group_date;
			
			// Set the default values
			if( ! isset( $user_ids_per_group[ $group_identifier ] ) ) { $user_ids_per_group[ $group_identifier ] = array(); }
			if( ! isset( $bookings_nb_per_group[ $group_id ] ) ) { $bookings_nb_per_group[ $group_id ] = array(); }
			if( ! isset( $bookings_nb_per_group[ $group_id ][ $group_date ] ) ) {
				$bookings_nb_per_group[ $group_id ][ $group_date ] = array(
					'total_availability' => false,
					'availability' => false,
					'quantity' => 0,
					'distinct_users' => 0,
					'current_user_bookings' => 0,
					'is_available' => true
				);
			}
			
			foreach( $group_events as $group_event ) {
				$event_identifier = $group_event[ 'id' ] . '_' . $group_event[ 'start' ] . '_' . $group_event[ 'end' ];
				
				// Total availability per group (the min total availability among all the event of the group)
				$total_availability = ! empty( $events[ 'data' ][ $group_event[ 'id' ] ][ 'availability' ] ) ? intval( $events[ 'data' ][ $group_event[ 'id' ] ][ 'availability' ] ) : 0;
				if( $bookings_nb_per_group[ $group_id ][ $group_date ][ 'total_availability' ] === false
				|| ( isset( $bookings_nb_per_group[ $group_id ][ $group_date ][ 'total_availability' ] ) 
					&& $bookings_nb_per_group[ $group_id ][ $group_date ][ 'total_availability' ] > $total_availability ) ) { 
					$bookings_nb_per_group[ $group_id ][ $group_date ][ 'total_availability' ] = $total_availability;
				}
				
				// Remaining availability per group (the min remaining availability among all the event of the group)
				$event_bookings_qty = isset( $bookings_nb_per_event[ $event_identifier ][ 'quantity' ] ) ? $bookings_nb_per_event[ $event_identifier ][ 'quantity' ] : 0;
				$availability = $total_availability - $event_bookings_qty;
				if( $bookings_nb_per_group[ $group_id ][ $group_date ][ 'availability' ] === false
				|| ( isset( $bookings_nb_per_group[ $group_id ][ $group_date ][ 'availability' ] ) 
					&& $bookings_nb_per_group[ $group_id ][ $group_date ][ 'availability' ] > $availability ) ) { 
					$bookings_nb_per_group[ $group_id ][ $group_date ][ 'availability' ] = $availability;
				}
				
				// Quantity booked per group (the max quantity booked for one of the event of the group)
				$quantity = isset( $bookings_qty_per_group_per_event[ $group_identifier ][ $event_identifier ] ) ? $bookings_qty_per_group_per_event[ $group_identifier ][ $event_identifier ] : 0;
				if( $bookings_nb_per_group[ $group_id ][ $group_date ][ 'quantity' ] < $quantity ) { $bookings_nb_per_group[ $group_id ][ $group_date ][ 'quantity' ] = $quantity; }
				
				// Quantity booked per group by the current user (the max quantity booked by the current user for one of the event of the group)
				$current_user_bookings = isset( $bookings_nb_per_event[ $event_identifier ][ 'current_user_bookings' ] ) ? $bookings_nb_per_event[ $event_identifier ][ 'current_user_bookings' ] : 0;
				if( $bookings_nb_per_group[ $group_id ][ $group_date ][ 'current_user_bookings' ] < $current_user_bookings ) { $bookings_nb_per_group[ $group_id ][ $group_date ][ 'current_user_bookings' ] = $current_user_bookings; }
				
				// Merge the users of each event of the group
				if( isset( $bookings_nb_per_event[ $event_identifier ][ 'user_ids' ] ) ) { $user_ids_per_group[ $group_identifier ] = array_merge( $user_ids_per_group[ $group_identifier ], $bookings_nb_per_event[ $event_identifier ][ 'user_ids' ] ); }
			}
			
			// Number of distinct users per group (the number of distinct users among all the event of the group)
			$user_ids_per_group[ $group_identifier ] = array_unique( $user_ids_per_group[ $group_identifier ] );
			$bookings_nb_per_group[ $group_id ][ $group_date ][ 'distinct_users' ] = count( $user_ids_per_group[ $group_identifier ] );
		}
	}
	
	return apply_filters( 'bookacti_number_of_bookings_per_group_of_events', $bookings_nb_per_group, $groups, $raw_bookings_args );
}