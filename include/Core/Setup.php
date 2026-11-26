<?php
namespace CodeFaeries\AdventCalendar\Core;

use CodeFaeries\AdventCalendar\Ui\RewardText;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The setup wizard rules: when it is offered, its defaults and the validation of what the merchant typed. */
class Setup
{
	const OPTION    = 'codefaeries_advent_calendar_wizard';
	const DONE      = 'done';
	const DISMISSED = 'dismissed';

	const MAX_BOXES = 31;

	/** Why apply() refused: what the merchant typed, a calendar already set up, another request holding the lock, a write that failed. */
	const INVALID = 'invalid';
	const TAKEN   = 'taken';
	const BUSY    = 'busy';
	const FAILED  = 'failed';

	const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	const CODE_ATTEMPTS = 5;

	/** @return string[] $count consecutive Y-m-d dates from $first. */
	public static function dates(string $first, int $count): array
	{
		$date  = new \DateTimeImmutable($first . ' 00:00:00', new \DateTimeZone('UTC'));
		$dates = array();
		for ($i = 0; $i < $count; $i++) {
			$dates[] = $date->modify('+' . $i . ' day')->format('Y-m-d');
		}
		return $dates;
	}

	/**
	 * @param callable $random receives a length, returns that many characters of the code alphabet
	 * @return string e.g. ADVENT-DAY-1-K7Q2
	 */
	public static function code(string $label, callable $random): string
	{
		$slug = \trim((string) \preg_replace('/-+/', '-', (string) \preg_replace('/[^A-Z0-9]/', '-', \strtoupper($label))), '-');
		return 'ADVENT-' . ('' === $slug ? '' : $slug . '-') . $random(4);
	}

	/**
	 * @param array $input first_date, count, mode, reward, coupon_type, coupon_amount, coupon_last_amount, coupon_end, text, theme, color, publish
	 * @return array empty when valid, else step (1 to 3) and message
	 */
	public static function validate(array $input, bool $couponAllowed): array
	{
		$count = isset($input['count']) ? (int) $input['count'] : 0;
		if ($count < 1 || $count > self::MAX_BOXES) {
			return self::error(1, \__('Choose between 1 and 31 boxes.', 'lws-advent-calendar'));
		}

		$first = isset($input['first_date']) ? (string) $input['first_date'] : '';
		$date  = \DateTimeImmutable::createFromFormat('!Y-m-d', $first);
		if (!$date || $date->format('Y-m-d') !== $first) {
			return self::error(1, \__('Please enter a valid date for the first box.', 'lws-advent-calendar'));
		}

		$mode = isset($input['mode']) ? (string) $input['mode'] : '';
		if (!\in_array($mode, array(Settings::MODE_EMAIL, Settings::MODE_LOGIN), true)) {
			return self::error(1, \__('Please choose who can open the boxes.', 'lws-advent-calendar'));
		}

		$reward = isset($input['reward']) ? (string) $input['reward'] : '';
		if ('coupon' === $reward) {
			if (!$couponAllowed) {
				return self::error(2, \__('You are not allowed to create coupons.', 'lws-advent-calendar'));
			}
			$dates  = self::dates($first, $count);
			$last   = $dates[$count - 1];
			$fields = array(
				'amount' => isset($input['coupon_amount']) ? (string) $input['coupon_amount'] : '',
				'type'   => isset($input['coupon_type']) ? (string) $input['coupon_type'] : '',
				'end'    => isset($input['coupon_end']) ? (string) $input['coupon_end'] : '',
				'code'   => 'X',
			);
			$message = NewCoupon::validate($fields, $last);
			if ('' === $message) {
				$lastAmount = isset($input['coupon_last_amount']) ? (string) $input['coupon_last_amount'] : '';
				if ('' !== $lastAmount) {
					$daily            = (float) \wc_format_decimal($fields['amount']);
					$fields['amount'] = $lastAmount;
					$message          = NewCoupon::validate($fields, $last);
					if ('' === $message && (float) \wc_format_decimal($lastAmount) <= $daily) {
						$message = \__('The last box needs a bigger discount than the other boxes.', 'lws-advent-calendar');
					}
				}
			}
			if ('' !== $message) {
				return self::error(2, $message);
			}
		} elseif ('text' === $reward) {
			if ('' === \trim(isset($input['text']) ? (string) $input['text'] : '')) {
				return self::error(2, \__('Please enter a reward.', 'lws-advent-calendar'));
			}
		} elseif ('skip' !== $reward) {
			return self::error(2, \__('Please choose a reward.', 'lws-advent-calendar'));
		}

		return array();
	}

	/** Whether the calendar still holds only the untouched boxes of the installation. */
	public static function isAvailable(): bool
	{
		$boxes = Calendar::boxes(Calendars::DEFAULT_ID);
		if (!$boxes) {
			return false;
		}
		$ids = array();
		foreach ($boxes as $box) {
			$id = (int) $box->id;
			if (!Calendar::isDemoBox($id)) {
				return false;
			}
			$ids[] = $id;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return 0 === (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->codefaeriesAdventCalendarOpenings} WHERE box_id IN (" . \implode(',', \array_fill(0, \count($ids), '%d')) . ')', $ids));
	}

	public static function shouldNag(): bool
	{
		return !\in_array(\get_option(self::OPTION), array(self::DONE, self::DISMISSED), true) && self::isAvailable();
	}

	/** @return array the input shape of validate(), from the current boxes and settings */
	public static function defaults(): array
	{
		$boxes = Calendar::boxes(Calendars::DEFAULT_ID);
		$first = $boxes ? $boxes[0]->open_date : \current_datetime()->format('Y') . '-12-01';
		$last  = $boxes ? $boxes[\count($boxes) - 1]->open_date : \current_datetime()->format('Y') . '-12-24';
		$look  = Look::get();
		return array(
			'first_date'         => $first,
			'count'              => $boxes ? \count($boxes) : 24,
			'mode'               => Settings::get()['mode'],
			'reward'             => \current_user_can('edit_shop_coupons') ? 'coupon' : 'text',
			'coupon_type'        => 'percent',
			'coupon_amount'      => '10',
			'coupon_last_amount' => '',
			'coupon_end'         => \substr($last, 0, 4) . '-12-31',
			'text'               => '',
			'theme'              => $look['theme'],
			'color'              => $look['color'],
			'publish'            => true,
		);
	}

	/** The production generator of the random part of a coupon code, see code(). */
	public static function randomCode(int $length): string
	{
		$code = '';
		$max  = \strlen(self::CODE_ALPHABET) - 1;
		for ($i = 0; $i < $length; $i++) {
			$code .= self::CODE_ALPHABET[\wp_rand(0, $max)];
		}
		return $code;
	}

	/** @return string the MySQL lock name that serialises the wizard's final write on this site (55 chars). */
	public static function lockName(): string
	{
		return Calendar::seasonLock() . '_setup';
	}

	/**
	 * Turns the demo boxes of calendar 1 into the merchant's calendar. Nothing is left half written: a coupon or box
	 * failure undoes what this call wrote; what follows the boxes (settings, look, page) only adds a warning.
	 * @param array    $input  see validate()
	 * @param callable $random see code()
	 * @return array ok, reason, step and message (set when ok is false), warnings
	 */
	public static function apply(array $input, bool $couponAllowed, bool $lookEditable, callable $random): array
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ('1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', self::lockName()))) {
			return self::failure(self::BUSY, 1, \__('Your calendar is being set up by another request. Please try again in a moment.', 'lws-advent-calendar'));
		}
		// The demo list is written with autoload off: its own cache entry may predate a submit that finished meanwhile.
		\wp_cache_delete('codefaeries_advent_calendar_demo_boxes', 'options');
		try {
			return self::write($input, $couponAllowed, $lookEditable, $random);
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::lockName()));
		}
	}

	private static function write(array $input, bool $couponAllowed, bool $lookEditable, callable $random): array
	{
		if (!self::isAvailable()) {
			return self::failure(self::TAKEN, 1, \__('Your calendar is already set up.', 'lws-advent-calendar'));
		}
		$error = self::validate($input, $couponAllowed);
		if ($error) {
			return self::failure(self::INVALID, $error['step'], $error['message']);
		}

		$count  = (int) $input['count'];
		$dates  = self::dates((string) $input['first_date'], $count);
		$reward = (string) $input['reward'];
		$text   = '';
		if ('text' === $reward) {
			$text = RewardText::kses((string) $input['text']);
			if ('' === \trim($text)) {
				return self::failure(self::INVALID, 2, \__('Please enter a reward.', 'lws-advent-calendar'));
			}
		}

		$coupons = array();
		if ('coupon' === $reward) {
			$coupons = self::createCoupons($input, $count, $random);
			if (null === $coupons) {
				return self::failure(self::FAILED, 2, \__('The coupons could not be created.', 'lws-advent-calendar'));
			}
		}

		$demo     = Calendar::boxes(Calendars::DEFAULT_ID);
		$previous = array();
		$inserted = array();
		$saved    = true;
		try {
			for ($i = 0; $i < $count && $saved; $i++) {
				$box = array('open_date' => $dates[$i], 'label' => (string) ($i + 1));
				if ('coupon' === $reward) {
					$box['reward_type']    = 'coupon';
					$box['reward_content'] = (string) $coupons[$i];
				} elseif ('text' === $reward) {
					$box['reward_type']    = 'text';
					$box['reward_content'] = $text;
				} elseif (isset($demo[$i])) {
					$box['reward_type']    = $demo[$i]->reward_type;
					$box['reward_content'] = $demo[$i]->reward_content;
				} else {
					$box['reward_type'] = 'text';
					/* translators: %d: day of December */
					$box['reward_content'] = \sprintf(\__('Demo reward for December %d. Replace it with your own reward.', 'lws-advent-calendar'), (int) \substr($dates[$i], 8, 2));
				}
				if (isset($demo[$i])) {
					$previous[(int) $demo[$i]->id] = $demo[$i];
					$saved = (bool) Calendar::saveBox((int) $demo[$i]->id, $box);
				} else {
					$box['calendar_id'] = Calendars::DEFAULT_ID;
					$id = Calendar::saveBox(0, $box);
					if ($id) {
						$inserted[] = $id;
					}
					$saved = (bool) $id;
				}
			}
		} catch (\Throwable $e) {
			$saved = false;
		}
		if (!$saved) {
			if (!self::rollBack($previous, $inserted, $coupons)) {
				return self::failure(self::FAILED, 2, \__('The boxes could not be saved, and some of them could not be put back. Check them in the Calendar tab.', 'lws-advent-calendar'));
			}
			return self::failure(self::FAILED, 2, \__('The boxes could not be saved.', 'lws-advent-calendar'));
		}
		if ('skip' === $reward) {
			Calendar::flagDemoBoxes($inserted);
		} else {
			// A box saved anew renders videos and shortcodes, as after the box editor.
			foreach (\array_keys($previous) as $id) {
				Calendar::forgetLegacyReward((int) $id);
			}
		}
		\update_option(self::OPTION, self::DONE);

		$warnings = array();
		$deleted  = array();
		for ($i = $count; $i < \count($demo); $i++) {
			$id = (int) $demo[$i]->id;
			try {
				$gone = Calendar::deleteBox($id);
			} catch (\Throwable $e) {
				$gone = false;
			}
			if ($gone) {
				$deleted[] = $id;
			} else {
				$warnings[] = \__('One demo box could not be deleted.', 'lws-advent-calendar');
			}
		}
		// The boxes are written whatever a listener does: its failure is reported, never thrown at the caller.
		try {
			Calendars::boxesDeleted(Calendars::DEFAULT_ID, $deleted);
		} catch (\Throwable $e) {
			self::log('A codefaeries_advent_calendar_boxes_deleted listener failed: ' . $e->getMessage());
			$warnings[] = \__('The extra demo boxes were deleted, but another extension failed to follow. Check the Calendar tab.', 'lws-advent-calendar');
		}
		if ('' !== $text) {
			try {
				RewardText::warm($text);
			} catch (\Throwable $e) {
				// Without a warm cache a video address shows as a link until the box is saved again.
				self::log('The setup wizard could not prepare the reward videos: ' . $e->getMessage());
			}
		}

		return array(
			'ok'       => true,
			'reason'   => '',
			'step'     => 0,
			'message'  => '',
			'warnings' => \array_merge($warnings, self::writeOptions($input, $lookEditable)),
		);
	}

	/** @return int[]|null one coupon id per box; null once a coupon failed, the ones created before it deleted. */
	private static function createCoupons(array $input, int $count, callable $random)
	{
		$created = array();
		$last    = isset($input['coupon_last_amount']) ? (string) $input['coupon_last_amount'] : '';
		for ($i = 0; $i < $count; $i++) {
			$label  = (string) ($i + 1);
			$fields = array(
				'amount' => $i === $count - 1 && '' !== $last ? $last : (string) $input['coupon_amount'],
				'type'   => (string) $input['coupon_type'],
				'end'    => isset($input['coupon_end']) ? (string) $input['coupon_end'] : '',
				'code'   => '',
			);
			$id = 0;
			try {
				for ($attempt = 0; $attempt < self::CODE_ATTEMPTS; $attempt++) {
					$fields['code'] = self::code($label, $random);
					$id = NewCoupon::createUnique($fields, $label);
					if (NewCoupon::CODE_TAKEN !== $id) {
						break;
					}
				}
			} catch (\Throwable $e) {
				$id = 0;
			}
			if ($id <= 0) {
				$lost = self::deleteCoupons($created);
				if ($lost) {
					self::log(\sprintf('The setup wizard could not create its coupons, nor delete the ones it had created: %s.', \implode(', ', $lost)));
				}
				return null;
			}
			$created[] = $id;
		}
		return $created;
	}

	/**
	 * Puts back the rows of the rewritten demo boxes and their demo flags, then deletes the boxes and coupons this call
	 * created. The legacy flags need nothing: they are only forgotten once every box is written.
	 * A box that could not be put back or deleted keeps its coupon, so it never points at a deleted one.
	 * @param object[] $previous box id => row before the write
	 * @return bool false when a box or a coupon is left behind, each one logged.
	 */
	private static function rollBack(array $previous, array $inserted, array $coupons): bool
	{
		$restored = array();
		$kept     = array();
		foreach ($previous as $id => $row) {
			try {
				$done = Calendar::saveBox((int) $id, array(
					'open_date'      => $row->open_date,
					'label'          => $row->label,
					'reward_type'    => $row->reward_type,
					'reward_content' => $row->reward_content,
				));
			} catch (\Throwable $e) {
				$done = 0;
			}
			if ($done) {
				$restored[] = (int) $id;
			} else {
				$kept[] = (int) $id;
			}
		}
		// Every box was a demo box, or the wizard would not have run; saveBox() forgot the flags of the rewards it changed.
		Calendar::flagDemoBoxes($restored);
		foreach ($inserted as $id) {
			try {
				$done = Calendar::deleteBox((int) $id);
			} catch (\Throwable $e) {
				$done = false;
			}
			if (!$done) {
				$kept[] = (int) $id;
			}
		}

		$keep = array();
		foreach ($kept as $id) {
			$box = Calendar::box($id);
			if ($box && 'coupon' === $box->reward_type) {
				$keep[] = (int) $box->reward_content;
			}
		}
		$left = \array_diff($coupons, $keep);
		$lost = self::deleteCoupons($left);
		if ($kept || $lost) {
			self::log(\sprintf('The setup wizard could not undo its write: boxes not put back or deleted: %s; coupons not deleted: %s.', \implode(', ', $kept), \implode(', ', $lost)));
			return false;
		}
		return true;
	}

	/** @return int[] the coupons that could not be deleted. */
	private static function deleteCoupons(array $ids): array
	{
		$left = array();
		foreach ($ids as $id) {
			if (!\wp_delete_post((int) $id, true)) {
				$left[] = (int) $id;
			}
		}
		return $left;
	}

	private static function log(string $message)
	{
		if (\function_exists('wc_get_logger')) {
			\wc_get_logger()->error($message, array('source' => 'lws-advent-calendar'));
		}
	}

	/** @return string[] a warning naming the tab to check for each write that failed. */
	private static function writeOptions(array $input, bool $lookEditable): array
	{
		$warnings = array();
		try {
			$settings = Settings::sanitize(\array_merge(Settings::get(), array('mode' => (string) $input['mode'])));
			\update_option(Settings::OPTION, $settings);
			$ok = Settings::get() == $settings; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- same keys, same values
		} catch (\Throwable $e) {
			$ok = false;
		}
		if (!$ok) {
			$warnings[] = \__('Who can open the boxes could not be saved. Check it in the Settings tab.', 'lws-advent-calendar');
		}

		if ($lookEditable) {
			try {
				$look = Look::sanitize(array(
					'theme' => isset($input['theme']) ? (string) $input['theme'] : '',
					'color' => isset($input['color']) ? (string) $input['color'] : '',
				));
				\update_option(Look::OPTION, $look);
				$ok = Look::get() == $look; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- same keys, same values
			} catch (\Throwable $e) {
				$ok = false;
			}
			if (!$ok) {
				$warnings[] = \__('The look could not be saved. Check it in the Appearance tab.', 'lws-advent-calendar');
			}
		}

		if (!empty($input['publish'])) {
			try {
				$ok = self::publishPage();
			} catch (\Throwable $e) {
				$ok = false;
			}
			if (!$ok) {
				$warnings[] = \__('The calendar page could not be published. Check it in the Calendar tab.', 'lws-advent-calendar');
			}
		}
		return $warnings;
	}

	/** Publishes the page of calendar 1, a new one when it is in the trash or missing. Its content is never changed.
	 *  @return bool false when the page could not be published. */
	private static function publishPage(): bool
	{
		$pageId = Calendars::pageId(Calendars::DEFAULT_ID);
		$status = $pageId ? \get_post_status($pageId) : false;
		if (\in_array($status, array('draft', 'pending'), true)) {
			return self::publishPost($pageId);
		}
		if (false !== $status && 'trash' !== $status) {
			// Published, private or scheduled: the merchant's choice stands.
			return true;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$cleared = $wpdb->update($wpdb->codefaeriesAdventCalendarCalendars, array('page_id' => 0), array('id' => Calendars::DEFAULT_ID), array('%d'), array('%d'));
		if (false === $cleared) {
			// The calendar still points at the trashed page: addDraftPage() would hand it back to be published.
			return false;
		}
		\delete_option('codefaeries_advent_calendar_page_id');
		$pageId = Calendars::addDraftPage(Calendars::DEFAULT_ID);
		return $pageId > 0 && self::publishPost($pageId);
	}

	private static function publishPost(int $pageId): bool
	{
		$done = \wp_update_post(array('ID' => $pageId, 'post_status' => 'publish'), true);
		return $done && !\is_wp_error($done) && 'publish' === \get_post_status($pageId);
	}

	/** @param string $reason one of INVALID, TAKEN, BUSY, FAILED */
	private static function failure(string $reason, int $step, string $message): array
	{
		return array('ok' => false, 'reason' => $reason, 'step' => $step, 'message' => $message, 'warnings' => array());
	}

	private static function error(int $step, string $message): array
	{
		return array('step' => $step, 'message' => $message);
	}
}
