<?php
namespace CodeFaeries\AdventCalendar\Core;

use CodeFaeries\AdventCalendar\Ui\Shortcode;
use CodeFaeries\AdventCalendar\Updater;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The calendars of the shop. Calendar 1 is Christmas and always exists; the others are the Pro's. */
class Calendars
{
	const DEFAULT_ID = 1;

	/** @return object|null id, title, template, page_id, created_at. */
	public static function get(int $id)
	{
		global $wpdb;
		$row = $wpdb->get_row($wpdb->prepare("SELECT id, title, template, page_id, created_at FROM {$wpdb->codefaeriesAdventCalendarCalendars} WHERE id = %d", $id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $row : null;
	}

	/** @return object[] every calendar, by id. */
	public static function all(): array
	{
		global $wpdb;
		// Built from the prefix: uninstall reads it while the plugin file, which defines the table properties, never ran.
		$table = $wpdb->prefix . 'codefaeries_advent_calendar_calendars';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results("SELECT id, title, template, page_id, created_at FROM {$table} ORDER BY id");
	}

	/** Makes sure calendar 1 exists, holding the page the 0.6.0 option names.
	 *  @return bool whether the row exists afterwards. */
	public static function ensureDefault(): bool
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query($wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->codefaeriesAdventCalendarCalendars} (id, title, template, page_id, created_at) VALUES (%d, %s, '', %d, %s)",
			self::DEFAULT_ID,
			\__('Christmas', 'lws-advent-calendar'),
			(int) \get_option('codefaeries_advent_calendar_page_id', 0),
			\gmdate('Y-m-d H:i:s')
		));
		return null !== self::get(self::DEFAULT_ID);
	}

	/** @return int the new calendar's id, 0 on failure. */
	public static function create(string $title, string $template): int
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$done = $wpdb->insert(
			$wpdb->codefaeriesAdventCalendarCalendars,
			array('title' => $title, 'template' => $template, 'page_id' => 0, 'created_at' => \gmdate('Y-m-d H:i:s')),
			array('%s', '%s', '%d', '%s')
		);
		return $done ? (int) $wpdb->insert_id : 0;
	}

	public static function rename(int $id, string $title): bool
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->update($wpdb->codefaeriesAdventCalendarCalendars, array('title' => $title), array('id' => $id), array('%s'), array('%d'));
	}

	/** Deletes a calendar, its boxes and their openings, after moving to the trash its page while no visitor can see it. Calendar 1 stays.
	 *  A page that cannot go to the trash, or a failed box deletion, keeps the calendar; calling it again deletes what is left.
	 *  @return bool false for calendar 1, a calendar that does not exist, or a deletion that failed. */
	public static function delete(int $id): bool
	{
		$calendar = self::DEFAULT_ID === $id ? null : self::get($id);
		if (!$calendar) {
			return false;
		}
		$pageId = (int) $calendar->page_id;
		// Published and private pages are the merchant's to remove; a scheduled one would go live empty.
		if ($pageId && \in_array(\get_post_status($pageId), array('draft', 'pending', 'future', 'auto-draft'), true) && !\wp_trash_post($pageId)) {
			return false;
		}
		$boxIds = Calendar::boxIds($id);
		$deleted = array();
		foreach ($boxIds as $boxId) {
			if (!Calendar::deleteBox($boxId)) {
				self::boxesDeleted($id, $deleted);
				return false;
			}
			$deleted[] = $boxId;
		}
		self::boxesDeleted($id, $deleted);
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (!$wpdb->delete($wpdb->codefaeriesAdventCalendarCalendars, array('id' => $id), array('%d'))) {
			return false;
		}
		/** Fires after a calendar and its boxes are deleted, so the Pro can drop what it kept for the calendar. */
		\do_action('codefaeries_advent_calendar_calendar_deleted', $id, $boxIds);
		return true;
	}

	/** @param int[] $boxIds boxes of the calendar just deleted, one by one or by a calendar deletion, even one that stopped midway. */
	public static function boxesDeleted(int $id, array $boxIds): void
	{
		if ($boxIds) {
			/** Fires after boxes of a calendar are deleted, so the Pro can drop what it kept for them. */
			\do_action('codefaeries_advent_calendar_boxes_deleted', $id, $boxIds);
		}
	}

	/** @return int the page showing this calendar, 0 when it has none. */
	public static function pageId(int $id): int
	{
		$calendar = self::get($id);
		return $calendar ? (int) $calendar->page_id : 0;
	}

	/** @return string the block content of the page of this calendar. */
	public static function pageContent(int $id): string
	{
		if (self::DEFAULT_ID === $id) {
			return Updater::PAGE_CONTENT;
		}
		return "<!-- wp:shortcode -->\n[" . Shortcode::TAG . ' id="' . $id . "\"]\n<!-- /wp:shortcode -->";
	}

	/** A draft page holding the shortcode of this calendar, for the merchant to review and publish.
	 *  @return int the page, kept if it still exists; 0 on failure. */
	public static function addDraftPage(int $id): int
	{
		$calendar = self::get($id);
		if (!$calendar) {
			return 0;
		}
		$pageId = (int) $calendar->page_id;
		if ($pageId && \get_post($pageId)) {
			return $pageId;
		}

		$pageId = \wp_insert_post(array(
			'post_type'    => 'page',
			'post_status'  => 'draft',
			'post_title'   => self::DEFAULT_ID === $id ? \__('Advent Calendar', 'lws-advent-calendar') : $calendar->title,
			'post_content' => self::pageContent($id),
		));
		if (!$pageId || \is_wp_error($pageId)) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update($wpdb->codefaeriesAdventCalendarCalendars, array('page_id' => $pageId), array('id' => $id), array('%d'), array('%d'));
		if (self::DEFAULT_ID === $id) {
			// Kept for 0.6.0, which reads the option after a rollback.
			\update_option('codefaeries_advent_calendar_page_id', $pageId);
		}
		return (int) $pageId;
	}

	/** Calendar 1 always; another one only when the Pro enables more calendars and its row exists. */
	public static function isAvailable(int $id): bool
	{
		if (self::DEFAULT_ID === $id) {
			return true;
		}
		return (bool) \apply_filters('codefaeries_advent_calendar_more_calendars', false) && null !== self::get($id);
	}

	/** @param mixed $raw a request value.
	 *  @return int the calendar asked for, 1 when none. */
	public static function requested($raw): int
	{
		$id = \absint($raw);
		return $id ? $id : self::DEFAULT_ID;
	}
}
