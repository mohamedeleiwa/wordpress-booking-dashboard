<?php
/**
 * Uninstall cleanup. Data is deleted only when the admin enabled the option.
 *
 * @package MoBookingDashboard
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$mo_settings = get_option( 'mo_booking_settings', array() );
if ( empty( $mo_settings['delete_on_uninstall'] ) ) {
	return;
}

foreach ( array( 'mo_booking', 'mo_service' ) as $mo_post_type ) {
	$mo_posts = get_posts(
		array(
			'post_type'      => $mo_post_type,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $mo_posts as $mo_post_id ) {
		wp_delete_post( $mo_post_id, true );
	}
}

delete_option( 'mo_booking_settings' );
