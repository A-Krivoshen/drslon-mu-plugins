<?php
/**
 * GDPR AJAX allow for views beacon.
 */

add_filter( 'gdpr_allow_ajax', function ( $allow ) {
	if ( strpos( $_SERVER['REQUEST_URI'] ?? '', 'admin-ajax.php' ) !== false ) {
		$allow[] = 'krv_count_view';
	}
	return $allow;
}, 10, 1 );
