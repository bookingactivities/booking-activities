<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) { exit; }

// PRODUCTS

/**
 * Get array of woocommerce products and product variations titles ordered by ids
 * @since 1.7.10
 * @version 1.19.9
 * @global wpdb $wpdb
 * @param string $product_search
 * @return array
 */
function bookacti_get_products_titles( $search = '' ) {
	global $wpdb;
	
	$search_product_id = is_numeric( $search ) ? intval( $search ) : 0;
	
	// Try to retrieve the array from cache
	$cache_products_array = ! $search || $search_product_id ? wp_cache_get( 'products_titles', 'bookacti_wc' ) : array();
	if( $cache_products_array ) { 
		if( ! $search_product_id ) { return $cache_products_array; }
		else {
			foreach( $cache_products_array as $product_id => $product ) {
				if( $product_id === $search_product_id ) { return array( $product_id => $product ); }
				if( ! empty( $product[ 'variations' ][ $search_product_id ] ) ) { 
					return array( $product_id => array( 
						'text' => ! empty( $product[ 'title' ] ) ? $product[ 'title' ] : '',
						'variations' => array( $search_product_id => $product[ 'variations' ][ $search_product_id ] )
					));
				}
			}
		}
	}
	
	$query = 'SELECT DISTINCT P.ID as id, P.post_title as title, P.post_excerpt as variations_title, P.post_type, T.slug as product_type, P.post_parent as parent FROM ' . $wpdb->posts . ' as P '
	       . ' LEFT JOIN ' . $wpdb->term_relationships . ' as TR ON TR.object_id = P.ID '
	       . ' LEFT JOIN ' . $wpdb->term_taxonomy . ' as TT ON TT.term_taxonomy_id = TR.term_taxonomy_id AND TT.taxonomy = "product_type" '
	       . ' LEFT JOIN ' . $wpdb->terms . ' as T ON T.term_id = TT.term_id '
	       . ' WHERE ( ( P.post_type = "product" AND T.name IS NOT NULL ) OR P.post_type = "product_variation" )'
	       . ' AND P.post_status IN ( "publish", "private", "draft", "pending", "future" )';
	
	if( $search ) {
		$search_conditions = $search_product_id ? 'ID = %d' : 'P.post_title LIKE %s OR ( P.post_type = "product_variation" AND P.post_excerpt LIKE %s )';
		
		// Include the variations' parents so the user knows to what product it belongs
		$parent_ids_query = 'SELECT P.post_parent FROM ' . $wpdb->posts . ' as P WHERE P.post_type = "product_variation" AND P.post_status IN ( "publish", "private", "draft", "pending", "future" ) AND ' . $search_conditions;
		
		$query .= ' AND ( ' . $search_conditions . ' OR ID IN ( ' . $parent_ids_query . ' ) )';
		
		$sanitized_search = $search_product_id ? $search_product_id : '%' . $wpdb->esc_like( $search ) . '%';
		$variables = $search_product_id ? array( $sanitized_search, $sanitized_search ) : array( $sanitized_search, $sanitized_search, $sanitized_search, $sanitized_search );
	
		$query = $wpdb->prepare( $query, $variables ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
	
	$products = $wpdb->get_results( $query, OBJECT ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	
	$products_array = array();
	if( $products ) {
		foreach( $products as $product ) {
			// Remove auto-draft entries
			if( strpos( $product->title, 'AUTO-DRAFT' ) !== false ) { continue; }
			
			if( $product->post_type !== 'product_variation' ){
				if( ! isset( $products_array[ $product->id ] ) ) { $products_array[ $product->id ] = array(); }
				$products_array[ $product->id ][ 'title' ] = $product->title;
				$products_array[ $product->id ][ 'type' ] = $product->product_type;
			}
			else {
				if( ! isset( $products_array[ $product->parent ][ 'variations' ] ) ) { $products_array[ $product->parent ][ 'variations' ] = array(); }
				$products_array[ $product->parent ][ 'variations' ][ $product->id ][ 'title' ] = $product->variations_title ? $product->variations_title : $product->id;
			}
		}
		
		// Remove variations if their parent variable product doesn't exist
		foreach( $products_array as $product_id => $product ) {
			if( ! isset( $product[ 'type' ] ) ) { unset( $products_array[ $product_id ] ); }
		}
	}
	
	if( ! $search ) { wp_cache_set( 'products_titles', $products_array, 'bookacti_wc' ); }
	
	return $products_array;
}


/**
 * Get the form ID bound to the first available activity variation of a variable product
 * @since 1.18.6
 * @version 1.19.11
 * @param int $product_id
 * @return int
 */
function bookacti_get_variable_product_form_id( $product_id ) {
	global $wpdb;
	
	$query = 'SELECT M1.meta_value FROM ' . $wpdb->posts . ' as P '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M1 ON M1.post_id = P.ID AND M1.meta_key = "bookacti_variable_form" '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M2 ON M2.post_id = P.ID AND M2.meta_key = "bookacti_variable_is_activity" '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M3 ON M3.post_id = P.ID AND M3.meta_key = "_price" '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M4 ON M4.post_id = P.ID AND M4.meta_key = "_stock_status" '
	       . ' WHERE P.post_parent = %d '
	       . ' AND P.post_type = "product_variation" '
	       . ' AND P.post_status = "publish" '
	       . ' AND M1.meta_value IS NOT NULL AND M1.meta_value != "" AND M1.meta_value != 0 AND M1.meta_value != "0" '
	       . ' AND M2.meta_value = "yes" '
	       . ' AND M3.meta_value IS NOT NULL AND M3.meta_value != "" '
	       . ' AND ( M4.meta_value IS NULL OR M4.meta_value = "" OR M4.meta_value = "instock" ) '
	       . ' LIMIT 1 ';
	
	$query  = $wpdb->prepare( $query, $product_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$result = $wpdb->get_var( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	
	$form_id = $result && is_numeric( $result ) ? intval( $result ) : 0;
	
	return $form_id;
}


/**
 * Check if variable product has at least one available variation that is activity
 * @since 1.18.6
 * @version 1.19.9
 * @param int $product_id
 * @return int
 */
function bookacti_variable_product_is_activity( $product_id ) {
	global $wpdb;
	
	$query = 'SELECT P.ID as variation_id FROM ' . $wpdb->posts . ' as P '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M1 ON M1.post_id = P.ID AND M1.meta_key = "bookacti_variable_is_activity" '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M2 ON M2.post_id = P.ID AND M2.meta_key = "_price" '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M3 ON M3.post_id = P.ID AND M3.meta_key = "_stock_status" '
	       . ' WHERE P.post_parent = %d '
	       . ' AND P.post_type = "product_variation" '
	       . ' AND P.post_status = "publish" '
	       . ' AND M1.meta_value = "yes" '
	       . ' AND M2.meta_value IS NOT NULL AND M2.meta_value != "" '
	       . ' AND ( M3.meta_value IS NULL OR M3.meta_value = "" OR M3.meta_value = "instock" ) '
	       . ' LIMIT 1 ';
	
	$query  = $wpdb->prepare( $query, $product_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$result = $wpdb->get_var( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	
	$variation_id = $result && is_numeric( $result ) ? intval( $result ) : 0;
	
	return $variation_id;
}


/**
 * Get product / variation IDs bound to the booking form
 * @since 1.18.7
 * @version 1.19.9
 * @return array
 */
function bookacti_wc_get_booking_forms_product_ids() {
	$cache = wp_cache_get( 'booking_forms_product_ids', 'bookacti_wc' );
	if( $cache !== false ) {
		return $cache;
	}
	
	global $wpdb;
	
	$query = 'SELECT DISTINCT P.ID as product_id, M2.meta_value as form_id FROM ' . $wpdb->posts . ' as P '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M1 ON M1.post_id = P.ID AND IF( P.post_type = "product", M1.meta_key = "_bookacti_is_activity", M1.meta_key = "bookacti_variable_is_activity" ) '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M2 ON M2.post_id = P.ID AND IF( P.post_type = "product", M2.meta_key = "_bookacti_form", M2.meta_key = "bookacti_variable_form" ) '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M3 ON M3.post_id = P.ID AND M3.meta_key = "_price" '
	       . ' LEFT JOIN ' . $wpdb->postmeta . ' as M4 ON M4.post_id = P.ID AND M4.meta_key = "_stock_status" '
	       . ' WHERE P.post_type IN ( "product", "product_variation" ) '
	       . ' AND P.post_status = "publish" '
	       . ' AND M1.meta_value = "yes" '
	       . ' AND M2.meta_value IS NOT NULL AND M2.meta_value != "" AND M2.meta_value != 0 AND M2.meta_value != "0" '
	       . ' AND M3.meta_value IS NOT NULL AND M3.meta_value != "" '
	       . ' AND ( M4.meta_value IS NULL OR M4.meta_value = "" OR M4.meta_value = "instock" ) ';
	
	$results = $wpdb->get_results( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	
	$product_ids_by_form_id = array();
	foreach( $results as $result ) {
		$form_id = intval( $result->form_id );
		if( ! isset( $product_ids_by_form_id[ $form_id ] ) ) {
			$product_ids_by_form_id[ $form_id ] = array();
		}
		$product_ids_by_form_id[ $form_id ][] = intval( $result->product_id );
	}
	$product_ids_by_form_id = array_map( 'array_values', array_map( 'bookacti_ids_to_array', $product_ids_by_form_id ) );
	
	wp_cache_set( 'booking_forms_product_ids', $product_ids_by_form_id, 'bookacti_wc' );
	
	return $product_ids_by_form_id;
}




// BOOKINGS

/**
 * Update all in cart bookings to "removed"
 * @since 1.9.0
 * @version 1.19.9
 * @global wpdb $wpdb
 * @param int $user_id
 * @return int
 */
function bookacti_wc_update_in_cart_bookings_to_removed( $user_id = 0 ) {
	global $wpdb;
	
	$query_bookings = 'UPDATE ' . BOOKACTI_TABLE_BOOKINGS 
	                . ' SET state = "removed", active = 0 '
	                . ' WHERE state = "in_cart" ';
	
	if( $user_id ) {
		$query_bookings .= ' AND user_id = %s ';
		$query_bookings = $wpdb->prepare( $query_bookings, $user_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
	
	$updated_bookings = $wpdb->query( $query_bookings ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	
	$query_booking_groups = 'UPDATE ' . BOOKACTI_TABLE_BOOKING_GROUPS
	                      . ' SET state = "removed", active = 0 '
	                      . ' WHERE state = "in_cart" ';
	
	if( $user_id ) {
		$query_booking_groups .= ' AND user_id = %s ';
		$query_booking_groups = $wpdb->prepare( $query_booking_groups, $user_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
	
	$updated_booking_groups = $wpdb->query( $query_booking_groups ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	
	return intval( $updated_bookings ) + intval( $updated_booking_groups );
}


/**
 * Update in cart bookings to "removed" for a certain event
 * @since 1.9.0
 * @version 1.19.9
 * @global wpdb $wpdb
 * @param int $event_id
 * @return int|false
 */
function bookacti_wc_update_event_in_cart_bookings_to_removed( $event_id ) {
	global $wpdb;

	$query = 'UPDATE ' . BOOKACTI_TABLE_BOOKINGS . ' as B '
	       . ' SET B.state = "removed", B.active = 0 '
	       . ' WHERE B.event_id = %d '
	       . ' AND B.state = "in_cart" ';
	
	$query   = $wpdb->prepare( $query, $event_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$removed = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	return $removed;
}


/** 
 * Update in cart bookings to "removed" for a certain group of events (both booking groups and their bookings)
 * @since 1.9.0
 * @version 1.19.9
 * @global wpdb $wpdb
 * @param int $event_group_id
 * @return int
 */
function bookacti_wc_update_group_of_events_in_cart_bookings_to_removed( $event_group_id ) {
	global $wpdb;

	// Single Bookings
	$query = 'UPDATE ' . BOOKACTI_TABLE_BOOKINGS . ' as B '
	       . ' LEFT JOIN ' . BOOKACTI_TABLE_BOOKING_GROUPS . ' as G ON B.group_id = G.id '
	       . ' SET B.state = "removed", B.active = 0 '
	       . ' WHERE B.state = "in_cart" '
	       . ' AND G.event_group_id = %d ';

	$query    = $wpdb->prepare( $query, $event_group_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$removed1 = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	
	// Booking Groups
	$query = 'UPDATE ' . BOOKACTI_TABLE_BOOKING_GROUPS . ' as B '
	       . ' SET B.state = "removed", B.active = 0 '
	       . ' WHERE B.state = "in_cart" '
	       . ' AND B.event_group_id = %d ';

	$query    = $wpdb->prepare( $query, $event_group_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$removed2 = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	
	return intval( $removed1 ) + intval( $removed2 );
}


/**
 * Get booking order id
 * @version 1.19.9
 * @global wpdb $wpdb
 * @param int $booking_id
 * @return string|null
 */
function bookacti_get_booking_order_id( $booking_id ) {
	global $wpdb;

	$query    = 'SELECT order_id FROM ' . BOOKACTI_TABLE_BOOKINGS . ' WHERE id = %d';
	$prep     = $wpdb->prepare( $query, $booking_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$order_id = $wpdb->get_var( $prep ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	return $order_id;
}


/**
 * Reset bookings expiration dates that are currently in cart
 * @version 1.19.9
 * @global wpdb $wpdb
 * @param int|string $user_id
 * @param array $booking_id_array
 * @param string $expiration_date
 * @return int|false
 */
function bookacti_update_in_cart_bookings_expiration_date( $user_id, $booking_id_array, $expiration_date ) {
	global $wpdb;

	$query = 'UPDATE ' . BOOKACTI_TABLE_BOOKINGS 
	       . ' SET expiration_date = %s '
	       . ' WHERE user_id = %s '
	       . ' AND expiration_date > UTC_TIMESTAMP() '
	       . ' AND state = "in_cart" '
	       . ' AND active = 1 ';

	if( ! empty( $booking_id_array ) ) {
		$query  .= ' AND ( id = %d ';
		if( count( $booking_id_array ) >= 2 )  {
			for( $i = 0; $i < count( $booking_id_array ) - 1; $i++ ) {
				$query  .= ' OR id = %d ';
			}
		}
		$query  .= ' ) ';
	}

	$first_variables = array( $expiration_date, $user_id );
	$variables_array = array_merge( $first_variables, $booking_id_array );

	$query   = $wpdb->prepare( $query, $variables_array ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$updated = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	return $updated;
}


/**
 * Get cart expiration of a specified user. Return null if there is no activity in cart
 * @version 1.19.9
 * @global wpdb $wpdb
 * @param int|string $user_id
 * @return string|null
 */
function bookacti_get_cart_expiration_date_per_user( $user_id ) {
	global $wpdb;

	$query = 'SELECT expiration_date FROM ' . BOOKACTI_TABLE_BOOKINGS 
	       . ' WHERE user_id = %s ' 
	       . ' AND ( state = "in_cart" OR state = "pending" ) ' 
	       . ' ORDER BY expiration_date DESC ' 
	       . ' LIMIT 1 ';
	$query    = $wpdb->prepare( $query, $user_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$exp_date = $wpdb->get_var( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	return $exp_date;
}


/**
 * Deactivate expired bookings
 * @version 1.19.9
 * @global wpdb $wpdb
 * @return array|string|false
 */
function bookacti_deactivate_expired_bookings() {
	global $wpdb;
	
	$incompatible_collations = get_transient( 'bookacti_wc_incompatible_collations' );
	$last_error = $incompatible_collations ? 'Illegal mix of collations' : false;
	$expired_bookings = false;
	
	if( ! $last_error ) {
		// Get expired in cart bookings
		$query = 'SELECT B.id, B.group_id '
		       . ' FROM ' . BOOKACTI_TABLE_BOOKINGS . ' as B '
		       . ' LEFT JOIN ' . $wpdb->prefix . 'woocommerce_sessions as S ON B.user_id = S.session_key '
		       . ' WHERE B.state = "in_cart" '
		       // Expired with Booking Activities expiration system
		       . ' AND ( ( B.expiration_date <= UTC_TIMESTAMP() AND B.active = 1 )'
		       // Expired with WC session expiration system
		       . ' OR ( S.session_expiry IS NULL OR S.session_expiry <= UNIX_TIMESTAMP( UTC_TIMESTAMP() ) ) )';

		$expired_bookings = $wpdb->get_results( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$last_error = $wpdb->last_error;
	}
	
	// If WC's and BA's tables have incompatible collations, ignore WC session expiration
	if( $last_error && substr( $last_error, 0, 25 ) === 'Illegal mix of collations' ) {
		// Set a transient to avoid repeating the same error
		set_transient( 'bookacti_wc_incompatible_collations', 1 );
		
		$query = 'SELECT B.id, B.group_id '
		       . ' FROM ' . BOOKACTI_TABLE_BOOKINGS . ' as B '
		       . ' WHERE B.state = "in_cart" '
		       . ' AND B.expiration_date <= UTC_TIMESTAMP() '
		       . ' AND B.active = 1 ';
		$expired_bookings = $wpdb->get_results( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$last_error = $wpdb->last_error;
	}
	
	if( ! $expired_bookings && $last_error ) { return $last_error; }
	if( $expired_bookings === false )        { return false; }
	
	// Check if expired bookings belong to groups
	$expired_ids = array();
	$expired_group_ids = array();
	if( $expired_bookings ) {
		foreach( $expired_bookings as $expired_booking ) {
			$expired_ids[] = $expired_booking->id;
			if( $expired_booking->group_id && ! in_array( $expired_booking->group_id, $expired_group_ids, true ) ) {
				$expired_group_ids[] = $expired_booking->group_id;
			}
		}
	}
	
	$return = $expired_ids;
	
	// Turn bookings status to 'expired'
	if( $expired_ids ) {
		$query = 'UPDATE ' . BOOKACTI_TABLE_BOOKINGS . ' '
		       . ' SET active = 0, state = "expired" '
		       . ' WHERE id IN ( %d';
		for( $i=1,$len=count($expired_ids); $i < $len; ++$i ) {
			$query .= ', %d';
		}
		$query .= ' ) ';
		$query  = $wpdb->prepare( $query, $expired_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$deactivated = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		
		if( $deactivated === false ) { $return = false; }
		
		foreach( $expired_bookings as $expired_booking ) {
			if( ! $expired_booking->group_id ) {
				do_action( 'bookacti_booking_expired', $expired_booking->id );
			}
		}
	}
	
	// Turn booking groups status to 'expired'
	if( $return !== false && $expired_group_ids ) {
		$query = 'UPDATE ' . BOOKACTI_TABLE_BOOKING_GROUPS . ' '
		       . ' SET active = 0, state = "expired" '
		       . ' WHERE id IN ( %d';
		for( $i=1,$len=count($expired_group_ids); $i < $len; ++$i ) {
			$query .= ', %d';
		}
		$query .= ' ) ';
		$query = $wpdb->prepare( $query, $expired_group_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$deactivated = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		
		if( $deactivated === false ) { $return = false; }
		
		foreach( $expired_group_ids as $expired_group_id ) {
			do_action( 'bookacti_booking_group_expired', $expired_group_id );
		}
	}
	
	return $return;
}


/**
 * Delete expired bookings few days after their expiration date
 * @since 1.7.4
 * @version 1.19.9
 * @global wpdb $wpdb
 * @param int $delay
 * @return array|false
 */
function bookacti_delete_expired_bookings( $delay = 10 ) {
	global $wpdb;
	
	// Get expired booking and booking groups ids
	$query = 'SELECT id, group_id '
	       . ' FROM ' . BOOKACTI_TABLE_BOOKINGS
	       . ' WHERE ( expiration_date <= DATE_SUB( UTC_TIMESTAMP(), INTERVAL %d DAY ) OR expiration_date IS NULL ) '
	       . ' AND state IN ( "expired", "removed" ) '
	       . ' AND active = 0 ';
	$query = $wpdb->prepare( $query, $delay ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$expired_bookings = $wpdb->get_results( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	
	$expired_ids = array();
	$expired_group_ids = array();
	foreach( $expired_bookings as $expired_booking ) {
		$expired_ids[] = $expired_booking->id;
		if( $expired_booking->group_id && ! in_array( $expired_booking->group_id, $expired_group_ids, true ) ) {
			$expired_group_ids[] = $expired_booking->group_id;
		}
	}
	
	// Bookings
	$expired_ids = apply_filters( 'bookacti_expired_bookings_to_delete', $expired_ids );
	$return = $expired_ids;
	if( $expired_ids ) {
		$ids_placeholder_list = '%d';
		for( $i=1,$len=count($expired_ids); $i < $len; ++$i ) {
			$ids_placeholder_list .= ', %d';
		}
		
		// Delete expired bookings
		$query = 'DELETE FROM ' . BOOKACTI_TABLE_BOOKINGS . ' WHERE id IN( ' . $ids_placeholder_list . ' );';
		$query = $wpdb->prepare( $query, $expired_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$deleted = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		
		if( $deleted === false ) { $return = false; }
		
		// Delete bookings meta
		bookacti_delete_metadata( 'booking', $expired_ids );

		do_action( 'bookacti_expired_bookings_deleted', $expired_ids );
	}
	
	// Booking groups
	$expired_group_ids = apply_filters( 'bookacti_expired_booking_groups_to_delete', $expired_group_ids );
	if( $return !== false && $expired_group_ids ) {
		$ids_placeholder_list = '%d';
		for( $i=1,$len=count($expired_group_ids); $i < $len; ++$i ) {
			$ids_placeholder_list .= ', %d';
		}
		
		// Delete expired booking groups
		$query = 'DELETE FROM ' . BOOKACTI_TABLE_BOOKING_GROUPS . ' WHERE id IN ( ' . $ids_placeholder_list . ' );';
		$query = $wpdb->prepare( $query, $expired_group_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$deleted = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		
		if( $deleted === false ) { $return = false; }
		
		// Delete booking groups meta
		bookacti_delete_metadata( 'booking_group', $expired_group_ids );
		
		do_action( 'bookacti_expired_booking_groups_deleted', $expired_group_ids );
	}
	
	return $return;
}


/**
 * Turn all 'in_cart' bookings to 'removed'
 * @since 1.7.3 (was bookacti_cancel_in_cart_bookings)
 * @version 1.19.9
 * @global wpdb $wpdb
 * @return int|false
 */
function bookacti_turn_in_cart_bookings_to_removed() {
	global $wpdb;

	$query   = 'UPDATE ' . BOOKACTI_TABLE_BOOKINGS . ' SET active = 0, state = "removed" WHERE state = "in_cart";';
	$updated = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	return $updated;
}


/**
 * Get booking group order id
 * @version 1.19.9
 * @global wpdb $wpdb
 * @param int $booking_group_id
 * @return int|null
 */
function bookacti_get_booking_group_order_id( $booking_group_id ) {
	global $wpdb;

	$query    = 'SELECT order_id FROM ' . BOOKACTI_TABLE_BOOKING_GROUPS . ' WHERE id = %d';
	$query    = $wpdb->prepare( $query, $booking_group_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$order_id = $wpdb->get_var( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	return $order_id;
}


/**
 * Delete all booking meta from a WC order item
 * @since 1.7.6
 * @version 1.19.9
 * @global wpdb $wpdb
 * @param int $item_id
 * @return int|false
 */
function bookacti_delete_order_item_booking_meta( $item_id ) {
	global $wpdb;
	
	$query = 'DELETE FROM ' . $wpdb->prefix . 'woocommerce_order_itemmeta '
	       . 'WHERE order_item_id = %d '
	       . 'AND meta_key != %s '
	       . 'AND meta_key LIKE %s';
	
	$variables = array( $item_id, 'bookacti_bookings', '%' . $wpdb->esc_like( 'bookacti' ) . '%' );
	
	$query   = $wpdb->prepare( $query, $variables ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$deleted = $wpdb->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	
	return apply_filters( 'bookacti_delete_wc_order_item_booking_meta', $deleted, $item_id );
}