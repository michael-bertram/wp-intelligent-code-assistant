<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Removes the analytics table, plugin options and cached/rate-limit
 * transients. Posts, Code Examples and block content are your content and are
 * left in place.
 *
 * @package intelligent-code-assistant
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

function intelligent_code_assistant_uninstall() {
	global $wpdb;

	// Reader analytics table.
	$ica_table = $wpdb->prefix . 'ica_analytics';
	$wpdb->query( "DROP TABLE IF EXISTS `{$ica_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	// Options.
	foreach ( array( 'ica_analytics_schema_version', 'ica_code_snippet_post_type_migrated', 'ica_visitor_ai_enabled', 'ica_analytics_enabled', 'ica_analytics_retention_days' ) as $ica_option ) {
		delete_option( $ica_option );
	}

	wp_clear_scheduled_hook( 'intelligent_code_assistant_prune_analytics' );

	// Transients created by the plugin (all use the ica_ prefix).
	$ica_like         = $wpdb->esc_like( '_transient_ica_' ) . '%';
	$ica_timeout_like = $wpdb->esc_like( '_transient_timeout_ica_' ) . '%';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $ica_like, $ica_timeout_like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Updater cache (GitHub-distributed builds only).
	delete_site_transient( 'intelligent_code_assistant_github_release' );
}
intelligent_code_assistant_uninstall();
