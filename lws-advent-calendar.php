<?php
/**
 * Plugin Name: My Christmas Advent Calendar for WooCommerce
 * Description: An advent calendar for WooCommerce: each customer opens one box a day, with or without an account, and gets its reward.
 * Plugin URI: https://plugins.longwatchstudio.com/
 * Author: Long Watch Studio
 * Author URI: https://longwatchstudio.com
 * Version: 0.10.0
 * Requires at least: 7.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lws-advent-calendar
 * WC requires at least: 7.0
 * WC tested up to: 11.3
 */

// don't call the file directly
if (!defined('ABSPATH')) exit();

// Another copy of the plugin, embedded by a project through composer, is already loaded.
if (defined('CODEFAERIES_ADVENT_CALENDAR_FILE')) return;

// A project embedding the plugin through composer autoloads its classes from its own vendor/.
if (\is_readable(__DIR__ . '/vendor/autoload.php')) {
	require_once __DIR__ . '/vendor/autoload.php';
} else {
	// A copy taken from git has no vendor/: map the namespace to include/ as composer would.
	\spl_autoload_register(function ($class) {
		$prefix = 'CodeFaeries\\AdventCalendar\\';
		if (0 !== \strpos($class, $prefix)) return;
		$file = __DIR__ . '/include/' . \str_replace('\\', '/', \substr($class, \strlen($prefix))) . '.php';
		if (\is_readable($file)) require $file;
	});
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

			// On every request: the front code needs the 0.4.0 schema as soon as the files are updated.
			\add_action('init', array('\CodeFaeries\AdventCalendar\Updater', 'checkUpdate'), 1);

			if (\is_admin()) {
				(new \CodeFaeries\AdventCalendar\Ui\Admin())->register();
			}

			\add_action('init', array(new \CodeFaeries\AdventCalendar\Ui\Shortcode(), 'register'));
			\add_action('init', array(new \CodeFaeries\AdventCalendar\Ui\Block(), 'register'));
			\add_action('init', array(new \CodeFaeries\AdventCalendar\Ui\ThemeFront(), 'register'));
			(new \CodeFaeries\AdventCalendar\Ui\Ajax())->register();
			(new \CodeFaeries\AdventCalendar\Ui\Preview())->register();
			(new \CodeFaeries\AdventCalendar\Core\CouponGuard())->register();
			\CodeFaeries\AdventCalendar\Core\Privacy::register();
			\add_action('wp_login', array('\CodeFaeries\AdventCalendar\Core\Participants', 'attachOnLogin'), 10, 2);
			\add_action('user_register', array('\CodeFaeries\AdventCalendar\Core\Participants', 'attachOnRegister'));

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
		$wpdb->codefaeriesAdventCalendarParticipants = $wpdb->prefix . 'codefaeries_advent_calendar_participants';
		$wpdb->codefaeriesAdventCalendarCalendars = $wpdb->prefix . 'codefaeries_advent_calendar_calendars';
	}
}

CodeFaeries_AdventCalendar::init();
