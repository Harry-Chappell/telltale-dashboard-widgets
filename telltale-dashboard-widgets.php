<?php
/**
 * Plugin Name:       Telltale Dashboard Widgets
 * Plugin URI:        https://wordpress.org/plugins/telltale-dashboard-widgets/
 * Description:       Dashboard widgets for updates, plugins, themes, content, server, database, domain, email delivery, health checks and the PHP error log — with one-click update, activate, deactivate and delete actions, a de-bloat widget, and one tidy place for admin notices.
 * Version:           1.2.1
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Harry Chappell
 * Author URI:        https://harrych.app/ell/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       telltale-dashboard-widgets
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

define( 'ADVDW_VERSION', '1.2.1' );
define( 'ADVDW_FILE', __FILE__ );
define( 'ADVDW_DIR', plugin_dir_path( __FILE__ ) );
define( 'ADVDW_URL', plugin_dir_url( __FILE__ ) );

require_once ADVDW_DIR . 'includes/class-advdw-settings.php';
require_once ADVDW_DIR . 'includes/class-advdw-data.php';
require_once ADVDW_DIR . 'includes/class-advdw-error-log.php';
require_once ADVDW_DIR . 'includes/class-advdw-dns.php';
require_once ADVDW_DIR . 'includes/class-advdw-mail.php';
require_once ADVDW_DIR . 'includes/class-advdw-cleanup.php';
require_once ADVDW_DIR . 'includes/class-advdw-notices.php';
require_once ADVDW_DIR . 'includes/class-advdw-icons.php';
require_once ADVDW_DIR . 'includes/class-advdw-dashboard.php';
require_once ADVDW_DIR . 'includes/class-advdw-ajax.php';
require_once ADVDW_DIR . 'includes/class-advdw-crypto.php';
require_once ADVDW_DIR . 'includes/class-advdw-connections.php';
require_once ADVDW_DIR . 'includes/class-advdw-backup.php';
require_once ADVDW_DIR . 'includes/class-advdw-report.php';
require_once ADVDW_DIR . 'includes/class-advdw-rest.php';
require_once ADVDW_DIR . 'includes/class-advdw-remote-update.php';
require_once ADVDW_DIR . 'includes/class-advdw-alerts.php';
require_once ADVDW_DIR . 'includes/class-advdw-updates.php';
require_once ADVDW_DIR . 'includes/class-advdw-activity.php';
require_once ADVDW_DIR . 'includes/class-advdw-security.php';
require_once ADVDW_DIR . 'includes/class-advdw-site.php';
require_once ADVDW_DIR . 'includes/class-advdw-markdown.php';
require_once ADVDW_DIR . 'includes/class-advdw-prompt.php';
require_once ADVDW_DIR . 'includes/class-advdw-notes.php';
require_once ADVDW_DIR . 'includes/class-advdw-pagespeed.php';
require_once ADVDW_DIR . 'includes/class-advdw-server-info.php';
require_once ADVDW_DIR . 'includes/class-advdw-appearance.php';
require_once ADVDW_DIR . 'includes/class-advdw-transfer.php';
require_once ADVDW_DIR . 'includes/class-advdw-setup.php';

/**
 * Capability needed to use the plugin. 'do_not_allow' when the "Enable for"
 * setting switches the plugin off for the current user or IP address.
 *
 * @return string
 */
function advdw_capability() {
	$capability = apply_filters( 'advdw_capability', 'manage_options' );
	return ADVDW_Settings::active_for_current() ? $capability : 'do_not_allow';
}

// Failure logging and "disable comments" must run on every request, not just in the admin.
ADVDW_Mail::init();
ADVDW_Cleanup::init();
ADVDW_Data::init();

// Alerts, update rules, the activity log and site tools also run on cron and the front end.
ADVDW_Alerts::init();
ADVDW_Updates::init();
ADVDW_Activity::init();
ADVDW_Site::init();
ADVDW_Transfer::init();

register_activation_hook( __FILE__, array( 'ADVDW_Setup', 'activated' ) );
register_deactivation_hook( __FILE__, 'advdw_deactivate' );

/** Stops Telltale's scheduled tasks. Settings and data are kept until the plugin is deleted. */
function advdw_deactivate() {
	ADVDW_Alerts::unschedule();
	ADVDW_Updates::unschedule();
}

// Connections to Telltale Console (inactive until an administrator approves one).
ADVDW_Rest::init();

if ( is_admin() ) {
	ADVDW_Settings::init();
	ADVDW_Icons::init();
	ADVDW_Dashboard::init();
	ADVDW_Ajax::init();
	ADVDW_Error_Log::init();
	ADVDW_Notices::init();
	ADVDW_Connections::init();
	ADVDW_Notes::init();
	ADVDW_Server_Info::init();
	ADVDW_Appearance::init();
	ADVDW_Setup::init();
}
