<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: removes the
 * caches it leaves behind. On multisite every site is cleaned up.
 *
 * @package WP_Simple_Order_History
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's data from the current site.
 */
function wp_simple_order_history_uninstall_site() {
	global $wpdb;

	delete_option( 'woocommerce_myaccount_purchase_history_endpoint' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $wp_simple_order_history_site_id ) {
		switch_to_blog( $wp_simple_order_history_site_id );
		wp_simple_order_history_uninstall_site();
		restore_current_blog();
	}
} else {
	wp_simple_order_history_uninstall_site();
}
