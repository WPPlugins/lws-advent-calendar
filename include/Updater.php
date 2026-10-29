<?php
namespace CodeFaeries\AdventCalendar;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Static class to manage installation and version updates. */
class Updater
{
	const BOX_COUNT = 24;
	const PAGE_CONTENT = "<!-- wp:shortcode -->\n[codefaeries_advent_calendar]\n<!-- /wp:shortcode -->";
	const OPTIONS = array('codefaeries_advent_calendar_version', 'codefaeries_advent_calendar_page_id', 'codefaeries_advent_calendar_demo_boxes');

	public static function checkUpdate()
	{
		$oldVersion = \get_option('codefaeries_advent_calendar_version', '0');
		if (\version_compare($oldVersion, CODEFAERIES_ADVENT_CALENDAR_VERSION, '<')) {
			self::updateDatabaseTables();
			if ('0' === $oldVersion) {
				self::addDefaultBoxes();
				self::addDraftPage();
			}
			\update_option('codefaeries_advent_calendar_version', CODEFAERIES_ADVENT_CALENDAR_VERSION);
		}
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
			PRIMARY KEY  (id),
			KEY open_date (open_date)
		) $charsetCollate;";

		$sqlOpenings = "CREATE TABLE {$wpdb->codefaeriesAdventCalendarOpenings} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			box_id bigint(20) unsigned NOT NULL,
			opened_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY user_box (user_id,box_id),
			KEY box_id (box_id)
		) $charsetCollate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		\dbDelta($sqlBoxes);
		\dbDelta($sqlOpenings);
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

	/** A draft page holding the shortcode, for the merchant to review and publish. */
	private static function addDraftPage()
	{
		$pageId = (int) \get_option('codefaeries_advent_calendar_page_id', 0);
		if ($pageId && \get_post($pageId)) {
			return;
		}

		$pageId = \wp_insert_post(array(
			'post_type'    => 'page',
			'post_status'  => 'draft',
			'post_title'   => \__('Advent Calendar', 'lws-advent-calendar'),
			'post_content' => self::PAGE_CONTENT,
		));
		if ($pageId && !\is_wp_error($pageId)) {
			\update_option('codefaeries_advent_calendar_page_id', $pageId);
		}
	}

	/** Removes options and tables, and the draft page unless the merchant published or edited it. */
	public static function uninstall()
	{
		$pageId = (int) \get_option('codefaeries_advent_calendar_page_id', 0);
		$page = $pageId ? \get_post($pageId) : null;
		if ($page && 'draft' === $page->post_status && self::PAGE_CONTENT === $page->post_content) {
			\wp_delete_post($pageId, true);
		}

		foreach (self::OPTIONS as $option) {
			\delete_option($option);
		}

		global $wpdb;
		foreach (array('codefaeries_advent_calendar_boxes', 'codefaeries_advent_calendar_openings') as $table) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}{$table}");
		}
	}
}
