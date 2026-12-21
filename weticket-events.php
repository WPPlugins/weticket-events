<?php
/**
 * Plugin Name:       WeTicket Events
 * Description:       Shows your WeTicket events on your WordPress site. Paste your feed URL once and your agenda stays in sync automatically.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            WeTicket
 * Author URI:        https://www.weticket.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       weticket-events
 *
 * @package WeTicket_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WTEV_VERSION', '1.0.0' );
define( 'WTEV_FILE', __FILE__ );
define( 'WTEV_DIR', plugin_dir_path( __FILE__ ) );
define( 'WTEV_URL', plugin_dir_url( __FILE__ ) );

/** Custom post type and taxonomy names. */
define( 'WTEV_POST_TYPE', 'wtev_event' );
define( 'WTEV_TAXONOMY', 'wtev_label' );

/** Name of the scheduled sync hook. */
define( 'WTEV_CRON_HOOK', 'wtev_sync_events' );

require_once WTEV_DIR . 'includes/functions.php';
require_once WTEV_DIR . 'includes/class-wtev-post-type.php';
require_once WTEV_DIR . 'includes/class-wtev-feed.php';
require_once WTEV_DIR . 'includes/class-wtev-sync.php';
require_once WTEV_DIR . 'includes/class-wtev-display.php';

if ( is_admin() ) {
	require_once WTEV_DIR . 'includes/class-wtev-admin.php';
	WTEV_Admin::init();
}

WTEV_Post_Type::init();
WTEV_Sync::init();
WTEV_Display::init();

register_activation_hook( __FILE__, 'wtev_activate' );
register_deactivation_hook( __FILE__, 'wtev_deactivate' );

/**
 * Registers the post type, flushes rewrite rules and schedules the sync.
 */
function wtev_activate() {
	WTEV_Post_Type::register();
	flush_rewrite_rules();
	WTEV_Sync::schedule();
}

/**
 * Removes the scheduled sync. Events and settings stay in place.
 */
function wtev_deactivate() {
	WTEV_Sync::unschedule();
	flush_rewrite_rules();
}
