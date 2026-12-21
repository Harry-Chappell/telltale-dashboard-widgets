<?php
/**
 * Removes everything the plugin stored when it is deleted: its settings,
 * Telltale Console connections and their log, each user's hidden notices,
 * the email log and cached lookups. On
 * multisite this covers every site in the network.
 *
 * @package TelltaleWidgets
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the plugin's options and transients for the current site.
 */
function advdw_uninstall_site() {
	global $wpdb;

	delete_option( 'advdw_settings' );
	delete_option( 'advdw_mail_failures' );
	delete_option( 'advdw_error_log_cleared' );
	delete_option( 'advdw_mail_last_success' );
	delete_option( 'advdw_connections' );
	delete_option( 'advdw_connection_log' );
	delete_option( 'advdw_connect_allow_updates' );
	delete_option( 'advdw_pairing_open_until' );
	delete_option( 'advdw_connections_preview' );
	delete_transient( 'advdw_media_size' );
	delete_transient( 'advdw_site_health' );

	// Pairing codes and replay protection (short-lived transients).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_advdw_' ) . '%', $wpdb->esc_like( '_transient_timeout_advdw_' ) . '%' ) );
}

if ( is_multisite() ) {
	$advdw_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $advdw_site_ids as $advdw_site_id ) {
		switch_to_blog( $advdw_site_id );
		advdw_uninstall_site();
		restore_current_blog();
	}
} else {
	advdw_uninstall_site();
}

// Notices each user chose to hide (user meta is shared across a network).
delete_metadata( 'user', 0, 'advdw_hidden_notices', '', true );

// Cached lookups, stored network-wide. Named ones are deleted directly, so a
// persistent object cache drops them too; the rest have a hash in the name (domain, DNS, changelog, log exposure).
delete_site_transient( 'advdw_geo' );
delete_site_transient( 'advdw_php_branches' );
delete_site_transient( 'advdw_rdap_bootstrap' );

global $wpdb;

$advdw_patterns = array(
	$wpdb->esc_like( '_site_transient_advdw_' ) . '%',
	$wpdb->esc_like( '_site_transient_timeout_advdw_' ) . '%',
);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall.
if ( is_multisite() ) {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $advdw_patterns[0], $advdw_patterns[1] ) );
} else {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $advdw_patterns[0], $advdw_patterns[1] ) );
}
// phpcs:enable
