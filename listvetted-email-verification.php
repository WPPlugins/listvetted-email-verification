<?php
/**
 * Plugin Name:       ListVetted Email Verification
 * Description:       Verify email addresses on your forms, registrations, comments and checkout with the ListVetted API. Blocks invalid addresses, never blocks real visitors when the service is slow.
 * Version:           1.1.3
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            ListVetted
 * Author URI:        https://listvetted.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       listvetted-email-verification
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LVEV_VERSION', '1.1.3' );
define( 'LVEV_FILE', __FILE__ );
if ( ! defined( 'LVEV_API_BASE' ) ) {
	define( 'LVEV_API_BASE', 'https://api.listvetted.com' );
}

require_once __DIR__ . '/includes/class-lvev-core.php';
require_once __DIR__ . '/includes/class-lvev-integrations.php';
require_once __DIR__ . '/includes/class-lvev-admin.php';
require_once __DIR__ . '/includes/class-lvev-clean.php';

register_activation_hook( __FILE__, array( 'LVEV_Core', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'LVEV_Core', 'deactivate' ) );

add_action( 'plugins_loaded', function () {
	LVEV_Integrations::init();
	if ( is_admin() ) {
		LVEV_Admin::init();
		LVEV_Clean::init();
	}
	add_action( 'lvev_purge_logs', array( 'LVEV_Core', 'purge_logs' ) );
} );
