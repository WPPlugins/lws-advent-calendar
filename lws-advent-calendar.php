<?php
/**
 * Plugin Name: My Christmas Advent Calendar for WooCommerce
 * Description: An advent calendar for WooCommerce: each logged-in customer opens one box a day and gets its reward.
 * Plugin URI: https://plugins.longwatchstudio.com/
 * Author: Long Watch Studio
 * Author URI: https://longwatchstudio.com
 * Version: 0.2.1
 * Requires at least: 7.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lws-advent-calendar
 */

// don't call the file directly
if (!defined('ABSPATH')) exit();

// Another copy of the plugin, embedded by a project through composer, is already loaded.
if (defined('CODEFAERIES_ADVENT_CALENDAR_FILE')) return;

// A project embedding the plugin through composer autoloads its classes from its own vendor/.
if (\is_readable(__DIR__ . '/vendor/autoload.php')) {
	require_once __DIR__ . '/vendor/autoload.php';
}

/** That class holds the entire plugin. */
final class CodeFaeries_AdventCalendar
{
	public static function init()
	{
		static $instance = false;
		if (!$instance) {
			$instance = new self();
			$instance->defineConstants();

			\add_action('before_woocommerce_init', function () { // HPOS support
				if (\class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
				}
			});

			if (\is_admin() && !(defined('DOING_AJAX') && DOING_AJAX)) {
				\add_action('admin_init', array('\CodeFaeries\AdventCalendar\Updater', 'checkUpdate'));
			}

			if (\is_admin()) {
				(new \CodeFaeries\AdventCalendar\Ui\Admin())->register();
			}

			\add_action('init', array(new \CodeFaeries\AdventCalendar\Ui\Shortcode(), 'register'));
			(new \CodeFaeries\AdventCalendar\Ui\Ajax())->register();
			(new \CodeFaeries\AdventCalendar\Core\CouponGuard())->register();

			register_activation_hook(__FILE__, array('\CodeFaeries\AdventCalendar\Updater', 'checkUpdate'));
		}
		return $instance;
	}

	private function defineConstants()
	{
		$data = \get_file_data(__FILE__, array('Version' => 'Version'));
		define('CODEFAERIES_ADVENT_CALENDAR_VERSION', $data['Version']);
		define('CODEFAERIES_ADVENT_CALENDAR_FILE', __FILE__);
		define('CODEFAERIES_ADVENT_CALENDAR_DOMAIN', 'lws-advent-calendar');
		define('CODEFAERIES_ADVENT_CALENDAR_PAGE', 'codefaeries-advent-calendar');
		define('CODEFAERIES_ADVENT_CALENDAR_UUID', md5(__CLASS__ . 'update'));

		define('CODEFAERIES_ADVENT_CALENDAR_PATH', dirname(CODEFAERIES_ADVENT_CALENDAR_FILE));
		define('CODEFAERIES_ADVENT_CALENDAR_INCLUDES', CODEFAERIES_ADVENT_CALENDAR_PATH . '/include');

		define('CODEFAERIES_ADVENT_CALENDAR_URL', plugins_url('', CODEFAERIES_ADVENT_CALENDAR_FILE));
		define('CODEFAERIES_ADVENT_CALENDAR_CSS', plugins_url('/css', CODEFAERIES_ADVENT_CALENDAR_FILE));
		define('CODEFAERIES_ADVENT_CALENDAR_JS', plugins_url('/js', CODEFAERIES_ADVENT_CALENDAR_FILE));

		global $wpdb;
		$wpdb->codefaeriesAdventCalendarBoxes    = $wpdb->prefix . 'codefaeries_advent_calendar_boxes';
		$wpdb->codefaeriesAdventCalendarOpenings = $wpdb->prefix . 'codefaeries_advent_calendar_openings';
	}
}

CodeFaeries_AdventCalendar::init();
