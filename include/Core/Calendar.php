<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Reads the boxes and records the openings. */
class Calendar
{
	const LEGACY_REWARDS_OPTION = 'codefaeries_advent_calendar_legacy_rewards';
	const SEASON_NOT_STARTED = -1;
	const SEASON_NOT_RESTORED = -2;

	/** @return object[] boxes of one calendar ordered by opening date, each with id, calendar_id, open_date, label, reward_type,
	 *                   reward_content and reward_note, the text shown with a coupon (null when none was saved). */
	public static function boxes(int $calendarId = Calendars::DEFAULT_ID): array
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results($wpdb->prepare("SELECT id, calendar_id, open_date, label, reward_type, reward_content, reward_note FROM {$wpdb->codefaeriesAdventCalendarBoxes} WHERE calendar_id = %d ORDER BY open_date, id", $calendarId));
	}

	/** @return int[] ids of the boxes of one calendar. */
	public static function boxIds(int $calendarId): array
	{
		return \array_map('intval', \wp_list_pluck(self::boxes($calendarId), 'id'));
	}

	/** @return int[] ids of every box of every calendar. */
	public static function allBoxIds(): array
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return \array_map('intval', $wpdb->get_col("SELECT id FROM {$wpdb->codefaeriesAdventCalendarBoxes} ORDER BY id"));
	}

	/** @return string a hash of every box id and date of one calendar: the season tool acts only on the dates its page showed. */
	public static function datesFingerprint(int $calendarId = Calendars::DEFAULT_ID): string
	{
		$dates = array();
		foreach (self::boxes($calendarId) as $box) {
			$dates[] = (int) $box->id . ':' . $box->open_date;
		}
		return \md5(\implode(',', $dates));
	}

	/** @return string the MySQL lock name that serialises the season changes of this site. */
	public static function seasonLock(): string
	{
		global $wpdb;
		return 'cf_advent_season_' . \md5($wpdb->dbname . '.' . $wpdb->prefix);
	}

	/** Waits up to 5 seconds for the season lock, held until unlockSeason() or the end of the connection.
	 *  @return bool false when another request kept it. */
	public static function lockSeason(): bool
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return '1' === (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', self::seasonLock()));
	}

	public static function unlockSeason()
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::seasonLock()));
	}

	/** @param object[] $boxes from self::boxes()
	 *  @return int when the next box opens, see NextBox::timestamp(); 0 when there is none. */
	public static function nextBoxTimestamp(array $boxes): int
	{
		return NextBox::timestamp(\wp_list_pluck($boxes, 'open_date'), Clock::now(), \wp_timezone());
	}

	/** @return object|null */
	public static function box(int $boxId)
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row($wpdb->prepare(
			"SELECT id, calendar_id, open_date, label, reward_type, reward_content, reward_note FROM {$wpdb->codefaeriesAdventCalendarBoxes} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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

	/** @return bool whether the box's coupon expires before the day the box opens, as after a new season. */
	public static function couponEndsBeforeOpening($box): bool
	{
		if ('' === self::couponCode($box)) {
			return false;
		}
		$expires = (new \WC_Coupon((int) $box->reward_content))->get_date_expires();
		// WooCommerce expires a coupon at 00:00 of its end date: one ending on the opening day is already refused that day.
		return $expires && $expires->date_i18n('Y-m-d') <= $box->open_date;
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
	 *  @param array $box open_date, label, reward_type, reward_content, optionally reward_note; calendar_id on insert only
	 *                    (default 1), a box never changes calendar.
	 *  @return int the box id, 0 on failure. */
	public static function saveBox(int $boxId, array $box): int
	{
		global $wpdb;
		if (!$boxId) {
			$box['calendar_id'] = isset($box['calendar_id']) && (int) $box['calendar_id'] > 0 ? (int) $box['calendar_id'] : Calendars::DEFAULT_ID;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			return $wpdb->insert($wpdb->codefaeriesAdventCalendarBoxes, $box, self::formats($box)) ? (int) $wpdb->insert_id : 0;
		}

		$previous = self::box($boxId);
		if (!$previous) {
			return 0;
		}
		unset($box['calendar_id']);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (false === $wpdb->update($wpdb->codefaeriesAdventCalendarBoxes, $box, array('id' => $boxId), self::formats($box), array('%d'))) {
			return 0;
		}
		if ($previous->reward_type !== $box['reward_type'] || $previous->reward_content !== $box['reward_content']) {
			self::forgetDemoBox($boxId);
		}
		return $boxId;
	}

	/** @return string[] the $wpdb format of each field of a box, in its order. */
	private static function formats(array $box): array
	{
		return \array_map(function ($column) {
			return 'calendar_id' === $column ? '%d' : '%s';
		}, \array_keys($box));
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
		self::forgetLegacyReward($boxId);
		return (bool) $deleted;
	}

	/** Moves every box of one calendar one year later, then deletes the openings of those boxes: coupons won so far are refused at checkout.
	 *  When a box or the deletion fails, the dates already moved are put back, nothing is fired.
	 *  @return int the number of boxes moved, SEASON_NOT_STARTED when nothing was changed, SEASON_NOT_RESTORED
	 *              when the season could not start and some dates already moved could not be put back. */
	public static function startNextSeason(int $calendarId = Calendars::DEFAULT_ID): int
	{
		global $wpdb;
		$original = array();
		foreach (self::boxes($calendarId) as $box) {
			$shifted = YearShift::date($box->open_date);
			/**
			 * Filters the date a box moves to at a new season, Easter moving from one year to the next.
			 *
			 * @param string $shifted The same day one year later.
			 * @param string $oldYmd The current date of the box.
			 * @param int $calendarId The calendar starting its season.
			 */
			$filtered = \apply_filters('codefaeries_advent_calendar_next_season_date', $shifted, $box->open_date, $calendarId);
			$next = PreviewDate::parse($filtered);
			if (!self::setBoxDate((int) $box->id, '' !== $next ? $next : $shifted)) {
				return self::restoreBoxDates($original) ? self::SEASON_NOT_STARTED : self::SEASON_NOT_RESTORED;
			}
			$original[(int) $box->id] = $box->open_date;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if (false === $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->codefaeriesAdventCalendarOpenings} WHERE box_id IN (SELECT id FROM {$wpdb->codefaeriesAdventCalendarBoxes} WHERE calendar_id = %d)", $calendarId))) {
			return self::restoreBoxDates($original) ? self::SEASON_NOT_STARTED : self::SEASON_NOT_RESTORED;
		}
		// The season has started whatever a listener does: its failure must not make the caller report the opposite.
		try {
			/** Fires once, after every box of the calendar moved one year later and its openings were deleted. */
			\do_action('codefaeries_advent_calendar_season_reset', $calendarId);
		} catch (\Throwable $e) {
			if (\function_exists('wc_get_logger')) {
				\wc_get_logger()->error('A codefaeries_advent_calendar_season_reset listener failed: ' . $e->getMessage(), array('source' => 'lws-advent-calendar'));
			}
		}
		return \count($original);
	}

	private static function setBoxDate(int $boxId, string $date): bool
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->update($wpdb->codefaeriesAdventCalendarBoxes, array('open_date' => $date), array('id' => $boxId), array('%s'), array('%d'));
	}

	/** @param string[] $dates box id => date to put back
	 *  @return bool false when a date could not be put back; the others are still tried. */
	private static function restoreBoxDates(array $dates): bool
	{
		$restored = true;
		foreach ($dates as $boxId => $date) {
			$restored = self::setBoxDate((int) $boxId, $date) && $restored;
		}
		return $restored;
	}

	/** Whether the box still holds the demo reward written at installation. */
	public static function isDemoBox(int $boxId): bool
	{
		return \in_array($boxId, \array_map('intval', (array) \get_option('codefaeries_advent_calendar_demo_boxes', array())), true);
	}

	/** Marks boxes as still holding the demo reward written with them. */
	public static function flagDemoBoxes(array $boxIds): void
	{
		$demo = \array_map('intval', (array) \get_option('codefaeries_advent_calendar_demo_boxes', array()));
		\update_option('codefaeries_advent_calendar_demo_boxes', \array_values(\array_unique(\array_merge($demo, \array_filter(\array_map('intval', $boxIds))))), false);
	}

	/** At the update from a version before 0.6.0: the boxes of that time keep the reward display they had. */
	public static function listLegacyRewards()
	{
		$ids = \array_map('intval', \wp_list_pluck(self::boxes(), 'id'));
		if ($ids) {
			\update_option(self::LEGACY_REWARDS_OPTION, $ids, false);
		}
	}

	/** Whether the box's reward was saved before 0.6.0 and not since: it renders without videos nor shortcodes. */
	public static function isLegacyReward(int $boxId): bool
	{
		return \in_array($boxId, \array_map('intval', (array) \get_option(self::LEGACY_REWARDS_OPTION, array())), true);
	}

	public static function forgetLegacyReward(int $boxId)
	{
		$ids = \array_map('intval', (array) \get_option(self::LEGACY_REWARDS_OPTION, array()));
		if (!\in_array($boxId, $ids, true)) {
			return;
		}
		$ids = \array_values(\array_diff($ids, array($boxId)));
		if ($ids) {
			\update_option(self::LEGACY_REWARDS_OPTION, $ids, false);
		} else {
			\delete_option(self::LEGACY_REWARDS_OPTION);
		}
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
	 *  @param string $openDate when given, the opening date the caller checked: nothing is recorded once the box
	 *                          moved since, by a new season or an edit, the opening would otherwise outlive the reset.
	 *  @return bool true if this call recorded it, false if it already existed, the box moved or there is no opener. */
	public static function recordOpening(int $opener, int $boxId, string $openDate = ''): bool
	{
		if (!$opener) {
			return false;
		}
		global $wpdb;
		$values = array($opener > 0 ? $opener : 0, $opener < 0 ? -$opener : 0, $boxId, \gmdate('Y-m-d H:i:s'));
		if ('' === $openDate) {
			$sql = "INSERT IGNORE INTO {$wpdb->codefaeriesAdventCalendarOpenings} (user_id, participant_id, box_id, opened_at) VALUES (%d, %d, %d, %s)";
		} else {
			$sql = "INSERT IGNORE INTO {$wpdb->codefaeriesAdventCalendarOpenings} (user_id, participant_id, box_id, opened_at) SELECT %d, %d, id, %s FROM {$wpdb->codefaeriesAdventCalendarBoxes} WHERE id = %d AND open_date = %s";
			$values = array($values[0], $values[1], $values[3], $boxId, $openDate);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$inserted = $wpdb->query($wpdb->prepare($sql, $values));
		if (1 !== $inserted) {
			return false;
		}
		/** Fires once per opening, after it is recorded in the openings table; the first argument is the opener. */
		\do_action('codefaeries_advent_calendar_box_opened', $opener, $boxId);
		return true;
	}
}
