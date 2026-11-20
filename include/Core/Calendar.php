<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Reads the boxes and records the openings. */
class Calendar
{
	/** @return object[] boxes ordered by opening date, each with id, open_date, label, reward_type, reward_content. */
	public static function boxes(): array
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results("SELECT id, open_date, label, reward_type, reward_content FROM {$wpdb->codefaeriesAdventCalendarBoxes} ORDER BY open_date, id");
	}

	/** @param object[] $boxes from self::boxes()
	 *  @return int when the next box opens, see NextBox::timestamp(); 0 when there is none. */
	public static function nextBoxTimestamp(array $boxes): int
	{
		return NextBox::timestamp(\wp_list_pluck($boxes, 'open_date'), new \DateTimeImmutable('now'), \wp_timezone());
	}

	/** @return object|null */
	public static function box(int $boxId)
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row($wpdb->prepare(
			"SELECT id, open_date, label, reward_type, reward_content FROM {$wpdb->codefaeriesAdventCalendarBoxes} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$boxId
		));
	}

	/** @param int $opener Above 0 a user id, below 0 minus a participant id, 0 nobody.
	 *  @return int[] ids of the boxes that opener opened. */
	public static function openedBoxIds(int $opener): array
	{
		if (!$opener) {
			return array();
		}
		global $wpdb;
		$column = $opener > 0 ? 'user_id' : 'participant_id';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return \array_map('intval', $wpdb->get_col($wpdb->prepare(
			"SELECT box_id FROM {$wpdb->codefaeriesAdventCalendarOpenings} WHERE {$column} = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			\abs($opener)
		)));
	}

	/** @return string the current code of the box's coupon, '' when the box holds no coupon or the coupon is gone. */
	public static function couponCode($box): string
	{
		if ('coupon' !== $box->reward_type || 'publish' !== \get_post_status((int) $box->reward_content)) {
			return '';
		}
		return \wc_get_coupon_code_by_id((int) $box->reward_content);
	}

	/** @return int[] ids of the boxes whose reward is that coupon; a coupon reward stores the coupon post id. */
	public static function boxIdsWithCoupon(int $couponId): array
	{
		if (!$couponId) {
			return array();
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return \array_map('intval', $wpdb->get_col($wpdb->prepare(
			"SELECT id FROM {$wpdb->codefaeriesAdventCalendarBoxes} WHERE reward_type = 'coupon' AND reward_content = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			(string) $couponId
		)));
	}

	/** Inserts the box when $boxId is 0, updates it otherwise.
	 *  @param array $box open_date, label, reward_type, reward_content
	 *  @return int the box id, 0 on failure. */
	public static function saveBox(int $boxId, array $box): int
	{
		global $wpdb;
		$formats = array('%s', '%s', '%s', '%s');
		if (!$boxId) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			return $wpdb->insert($wpdb->codefaeriesAdventCalendarBoxes, $box, $formats) ? (int) $wpdb->insert_id : 0;
		}

		$previous = self::box($boxId);
		if (!$previous) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (false === $wpdb->update($wpdb->codefaeriesAdventCalendarBoxes, $box, array('id' => $boxId), $formats, array('%d'))) {
			return 0;
		}
		if ($previous->reward_type !== $box['reward_type'] || $previous->reward_content !== $box['reward_content']) {
			self::forgetDemoBox($boxId);
		}
		return $boxId;
	}

	/** Deletes the box and the openings recorded on it. */
	public static function deleteBox(int $boxId): bool
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete($wpdb->codefaeriesAdventCalendarBoxes, array('id' => $boxId), array('%d'));
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete($wpdb->codefaeriesAdventCalendarOpenings, array('box_id' => $boxId), array('%d'));
		self::forgetDemoBox($boxId);
		return (bool) $deleted;
	}

	/** Whether the box still holds the demo reward written at installation. */
	public static function isDemoBox(int $boxId): bool
	{
		return \in_array($boxId, \array_map('intval', (array) \get_option('codefaeries_advent_calendar_demo_boxes', array())), true);
	}

	private static function forgetDemoBox(int $boxId)
	{
		$demo = \array_map('intval', (array) \get_option('codefaeries_advent_calendar_demo_boxes', array()));
		if (\in_array($boxId, $demo, true)) {
			\update_option('codefaeries_advent_calendar_demo_boxes', \array_values(\array_diff($demo, array($boxId))), false);
		}
	}

	/** Records the opening once, the unique key on user, participant and box refusing a second one.
	 *  @param int $opener Above 0 a user id, below 0 minus a participant id, 0 nobody.
	 *  @return bool true if this call recorded it, false if it already existed or there is no opener. */
	public static function recordOpening(int $opener, int $boxId): bool
	{
		if (!$opener) {
			return false;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->query($wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->codefaeriesAdventCalendarOpenings} (user_id, participant_id, box_id, opened_at) VALUES (%d, %d, %d, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$opener > 0 ? $opener : 0,
			$opener < 0 ? -$opener : 0,
			$boxId,
			\gmdate('Y-m-d H:i:s')
		));
		if (1 !== $inserted) {
			return false;
		}
		/** Fires once per opening, after it is recorded in the openings table; the first argument is the opener. */
		\do_action('codefaeries_advent_calendar_box_opened', $opener, $boxId);
		return true;
	}
}
