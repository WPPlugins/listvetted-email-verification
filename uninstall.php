<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
delete_option( 'lvev_settings' );
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'lvev_log' ); // phpcs:ignore WordPress.DB
wp_clear_scheduled_hook( 'lvev_purge_logs' );
delete_option( 'lvev_clean_job' );
delete_metadata( 'user', 0, 'lvev_email_status', '', true );
