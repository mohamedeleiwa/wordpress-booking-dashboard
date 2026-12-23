<?php
/**
 * Plugin Name:       MO Booking Dashboard
 * Plugin URI:        https://github.com/mohamedeleiwa/wordpress-booking-dashboard
 * Description:       Production-style booking platform for salons, clinics and restaurants: services, availability, capacity-safe bookings, admin dashboard, REST API, emails and webhooks.
 * Version:           1.0.0
 * Author:            Mohamed Eleiwa
 * Author URI:        https://mohamedeleiwa.github.io/portfolio/
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       mo-booking-dashboard
 * Domain Path:       /languages
 * Requires at least: 6.4
 * Requires PHP:      8.1
 *
 * @package MoBookingDashboard
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MO_BOOKING_VERSION', '1.0.0' );
define( 'MO_BOOKING_DIR', plugin_dir_path( __FILE__ ) );
define( 'MO_BOOKING_URL', plugin_dir_url( __FILE__ ) );

require_once MO_BOOKING_DIR . 'includes/class-booking-logic.php';
require_once MO_BOOKING_DIR . 'includes/class-plugin.php';
require_once MO_BOOKING_DIR . 'includes/class-booking-form.php';
require_once MO_BOOKING_DIR . 'includes/class-admin.php';

add_action(
	'plugins_loaded',
	static function (): void {
		load_plugin_textdomain( 'mo-booking-dashboard', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		\MoBookingDashboard\Plugin::init();
	}
);

register_activation_hook( __FILE__, array( \MoBookingDashboard\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \MoBookingDashboard\Plugin::class, 'deactivate' ) );
