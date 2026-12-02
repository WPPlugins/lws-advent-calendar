<?php
namespace CodeFaeries\AdventCalendar;

use CodeFaeries\AdventCalendar\Core\Calendar;
use CodeFaeries\AdventCalendar\Core\Calendars;
use CodeFaeries\AdventCalendar\Core\Look;
use CodeFaeries\AdventCalendar\Core\Settings;
use CodeFaeries\AdventCalendar\Core\Setup;
use CodeFaeries\AdventCalendar\Ui\SetupPage;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Static class to manage installation and version updates. */
class Updater
{
	const BOX_COUNT = 24;
	const PAGE_CONTENT = "<!-- wp:shortcode -->\n[codefaeries_advent_calendar]\n<!-- /wp:shortcode -->";
	const OPTIONS = array('codefaeries_advent_calendar_version', 'codefaeries_advent_calendar_page_id', 'codefaeries_advent_calendar_demo_boxes', Settings::OPTION, Look::OPTION, Setup::OPTION, Calendar::LEGACY_REWARDS_OPTION);

	public static function checkUpdate()
	{
		// Runs on every request: the normal path is one autoloaded option read and a comparison.
		$oldVersion = (string) \get_option('codefaeries_advent_calendar_version', '0');
		if (!\version_compare($oldVersion, CODEFAERIES_ADVENT_CALENDAR_VERSION, '<')) {
			return;
		}
		self::updateDatabaseTables();
		// A failed key change leaves the old version stored, so the next request tries again.
		if (3 !== self::openingsKeyColumnCount() || !self::boxesHaveColumn('calendar_id') || !self::boxesHaveColumn('reward_note') || !self::boxesHaveCalendarIndex() || !Calendars::ensureDefault()) {
			return;
		}
		if ('0' === $oldVersion) {
			self::addDefaultBoxes();
			Calendars::addDraftPage(Calendars::DEFAULT_ID);
			// A new shop opens by e-mail; an update keeps no option, so an existing shop stays in login mode.
			\add_option(Settings::OPTION, array('mode' => Settings::MODE_EMAIL, 'missed' => Settings::MISSED_LOCKED, 'locked_message' => \__('Come back on {date}.', 'lws-advent-calendar')));
			// Only a new install gets the Tradition look; an update keeps no option and so keeps the style of its site.
			\add_option(Look::OPTION, array('theme' => Look::TRADITION, 'color' => ''));
			// The next admin screen of a user who can set the calendar up leads to the wizard; never after a WP-CLI install.
			if (!(\defined('WP_CLI') && WP_CLI)) {
				\set_transient(SetupPage::REDIRECT, 1, 30);
			}
		} elseif (\version_compare($oldVersion, '0.6.0', '<')) {
			// Rewards saved before 0.6.0 knew no videos nor shortcodes: they keep their display until their box is saved.
			Calendar::listLegacyRewards();
		}
		\update_option('codefaeries_advent_calendar_version', CODEFAERIES_ADVENT_CALENDAR_VERSION);
	}

	/** @return int number of columns of the unique key user_box of the openings table, 0 if there is none. */
	private static function openingsKeyColumnCount(): int
	{
		global $wpdb;
		$suppress = $wpdb->suppress_errors(true);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$columns = $wpdb->get_results("SHOW INDEX FROM {$wpdb->codefaeriesAdventCalendarOpenings} WHERE Key_name = 'user_box'");
		$wpdb->suppress_errors($suppress);
		return \count((array) $columns);
	}

	private static function boxesHaveColumn(string $name): bool
	{
		global $wpdb;
		$suppress = $wpdb->suppress_errors(true);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$wpdb->codefaeriesAdventCalendarBoxes} LIKE %s", $name));
		$wpdb->suppress_errors($suppress);
		return (bool) $column;
	}

	private static function boxesHaveCalendarIndex(): bool
	{
		global $wpdb;
		$suppress = $wpdb->suppress_errors(true);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$index = $wpdb->get_results("SHOW INDEX FROM {$wpdb->codefaeriesAdventCalendarBoxes} WHERE Key_name = 'calendar_date'");
		$wpdb->suppress_errors($suppress);
		return !empty($index);
	}

	private static function updateDatabaseTables()
	{
		global $wpdb;
		$charsetCollate = $wpdb->get_charset_collate();

		$sqlBoxes = "CREATE TABLE {$wpdb->codefaeriesAdventCalendarBoxes} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			open_date date NOT NULL,
			label varchar(255) NOT NULL DEFAULT '',
			reward_type varchar(32) NOT NULL DEFAULT 'text',
			reward_content text NOT NULL,
			appearance longtext NULL,
			calendar_id bigint(20) unsigned NOT NULL DEFAULT 1,
			reward_note text NULL,
			PRIMARY KEY  (id),
			KEY open_date (open_date),
			KEY calendar_date (calendar_id,open_date)
		) $charsetCollate;";

		$sqlCalendars = "CREATE TABLE {$wpdb->codefaeriesAdventCalendarCalendars} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(190) NOT NULL DEFAULT '',
			template varchar(32) NOT NULL DEFAULT '',
			page_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) $charsetCollate;";

		$sqlOpenings = "CREATE TABLE {$wpdb->codefaeriesAdventCalendarOpenings} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			participant_id bigint(20) unsigned NOT NULL DEFAULT 0,
			box_id bigint(20) unsigned NOT NULL,
			opened_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY user_box (user_id,participant_id,box_id),
			KEY box_id (box_id)
		) $charsetCollate;";

		$sqlParticipants = "CREATE TABLE {$wpdb->codefaeriesAdventCalendarParticipants} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(190) NOT NULL,
			user_id bigint(20) unsigned NULL,
			created_at datetime NOT NULL,
			ip_hash char(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY email (email)
		) $charsetCollate;";

		self::widenOpeningsKey();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		\dbDelta($sqlBoxes);
		\dbDelta($sqlOpenings);
		\dbDelta($sqlParticipants);
		\dbDelta($sqlCalendars);
	}

	/** A 0.3.1 openings table has the two-column key user_box: dbDelta does not change a key in place, so
	 *  the column, then the three-column key, are applied by ALTER, which keeps the rows. A second run finds
	 *  a three-column key and does nothing. */
	private static function widenOpeningsKey()
	{
		global $wpdb;
		if (2 !== self::openingsKeyColumnCount()) {
			return;
		}
		// A column left by an earlier failed run must not be added again.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$hasColumn = (bool) $wpdb->get_var("SHOW COLUMNS FROM {$wpdb->codefaeriesAdventCalendarOpenings} LIKE 'participant_id'");
		$suppress = $wpdb->suppress_errors(true);
		if (!$hasColumn) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query("ALTER TABLE {$wpdb->codefaeriesAdventCalendarOpenings}
				ADD COLUMN participant_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER user_id");
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query("ALTER TABLE {$wpdb->codefaeriesAdventCalendarOpenings} DROP KEY user_box, ADD UNIQUE KEY user_box (user_id,participant_id,box_id)");
		$wpdb->suppress_errors($suppress);
	}

	/** One box a day from December 1 to 24 of the current year, with a demo text reward. */
	private static function addDefaultBoxes()
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->codefaeriesAdventCalendarBoxes}") > 0) {
			return;
		}

		$year = \current_datetime()->format('Y');
		$demo = array();
		for ($day = 1; $day <= self::BOX_COUNT; ++$day) {
			$demo[] = \CodeFaeries\AdventCalendar\Core\Calendar::saveBox(0, array(
				'open_date'      => \sprintf('%s-12-%02d', $year, $day),
				'label'          => (string) $day,
				'reward_type'    => 'text',
				/* translators: %d: day of December */
				'reward_content' => \sprintf(\__('Demo reward for December %d. Replace it with your own reward.', 'lws-advent-calendar'), $day),
			));
		}
		\update_option('codefaeries_advent_calendar_demo_boxes', \array_values(\array_filter($demo)), false);
	}

	/** Removes options and tables, and the draft page of each calendar unless the merchant published or edited it. */
	public static function uninstall()
	{
		global $wpdb;
		$pages = array(Calendars::DEFAULT_ID => (int) \get_option('codefaeries_advent_calendar_page_id', 0));
		$suppress = $wpdb->suppress_errors(true);
		foreach (Calendars::all() as $calendar) {
			if ((int) $calendar->page_id) {
				$pages[(int) $calendar->id] = (int) $calendar->page_id;
			}
		}
		$wpdb->suppress_errors($suppress);
		foreach ($pages as $calendarId => $pageId) {
			$page = $pageId ? \get_post($pageId) : null;
			if ($page && 'draft' === $page->post_status && Calendars::pageContent($calendarId) === $page->post_content) {
				\wp_delete_post($pageId, true);
			}
		}

		foreach (self::OPTIONS as $option) {
			\delete_option($option);
		}

		foreach (array('codefaeries_advent_calendar_boxes', 'codefaeries_advent_calendar_openings', 'codefaeries_advent_calendar_participants', 'codefaeries_advent_calendar_calendars') as $table) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}{$table}");
		}

		// The rate-limit counters are transients named by RateLimit::transient(): the value row and the timeout row.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query($wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->esc_like('_transient_codefaeries_advent_calendar_rl_') . '%',
			$wpdb->esc_like('_transient_timeout_codefaeries_advent_calendar_rl_') . '%'
		));
	}
}
