<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\Calendar;
use CodeFaeries\AdventCalendar\Core\Calendars;
use CodeFaeries\AdventCalendar\Core\NewCoupon;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Ajax endpoints of the box settings screen: save, delete, and the coupon search of the edit dialog. */
class BoxEditor
{
	const NONCE         = 'codefaeries_advent_calendar_boxes';
	const SAVE_ACTION   = 'codefaeries_advent_calendar_save_box';
	const DELETE_ACTION = 'codefaeries_advent_calendar_delete_box';
	const SEARCH_ACTION = 'codefaeries_advent_calendar_search_coupons';
	const SEASON_ACTION = 'codefaeries_advent_calendar_next_season';

	public function register()
	{
		\add_action('wp_ajax_' . self::SEASON_ACTION, array($this, 'nextSeason'));
		\add_action('wp_ajax_' . self::SAVE_ACTION, array($this, 'save'));
		\add_action('wp_ajax_' . self::DELETE_ACTION, array($this, 'delete'));
		\add_action('wp_ajax_' . self::SEARCH_ACTION, array($this, 'searchCoupons'));
	}

	public function save()
	{
		$this->checkRequest();
		$calendarId = $this->postedCalendar();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by checkRequest()
		$boxId = isset($_POST['id']) ? \absint(\wp_unslash($_POST['id'])) : 0;
		if ($boxId) {
			$this->requireBoxCalendar($boxId);
		}
		$box = array(
			'open_date'   => isset($_POST['open_date']) ? \sanitize_text_field(\wp_unslash($_POST['open_date'])) : '',
			'label'       => isset($_POST['label']) ? \sanitize_text_field(\wp_unslash($_POST['label'])) : '',
			'reward_type' => isset($_POST['reward_type']) ? \sanitize_key(\wp_unslash($_POST['reward_type'])) : '',
		);
		if (!\in_array($box['reward_type'], array('coupon', 'new_coupon'), true)) {
			$box['reward_type'] = 'text';
		}

		$newCouponId = 0;
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $box['open_date']);
		if (!$date || $date->format('Y-m-d') !== $box['open_date']) {
			$this->fail(\__('Please enter a valid opening date.', 'lws-advent-calendar'));
		}

		if ('new_coupon' === $box['reward_type']) {
			if (!\current_user_can('edit_shop_coupons')) {
				$this->fail(\__('You are not allowed to create coupons.', 'lws-advent-calendar'), 403);
			}
			$fields = array(
				'amount' => isset($_POST['coupon_amount']) ? \sanitize_text_field(\wp_unslash($_POST['coupon_amount'])) : '',
				'type'   => isset($_POST['coupon_type']) ? \sanitize_text_field(\wp_unslash($_POST['coupon_type'])) : '',
				'end'    => isset($_POST['coupon_end']) ? \sanitize_text_field(\wp_unslash($_POST['coupon_end'])) : '',
				'code'   => isset($_POST['coupon_code']) ? \sanitize_text_field(\wp_unslash($_POST['coupon_code'])) : '',
			);
			$message = NewCoupon::validate($fields, $box['open_date']);
			if ('' !== $message) {
				$this->fail($message);
			}
			$newCouponId = NewCoupon::createUnique($fields, $box['label']);
			if (NewCoupon::CODE_TAKEN === $newCouponId) {
				$this->fail(\__('This coupon code is already used. Choose another one.', 'lws-advent-calendar'));
			}
			if ($newCouponId <= 0) {
				$this->fail(\__('The coupon could not be created.', 'lws-advent-calendar'));
			}
			$box['reward_type'] = 'coupon';
			$box['reward_content'] = (string) $newCouponId;
		} elseif ('coupon' === $box['reward_type']) {
			$couponId = isset($_POST['reward_coupon']) ? \absint(\wp_unslash($_POST['reward_coupon'])) : 0;
			if (!$couponId || 'shop_coupon' !== \get_post_type($couponId) || 'publish' !== \get_post_status($couponId)) {
				$this->fail(\__('Please choose a coupon.', 'lws-advent-calendar'));
			}
			$box['reward_content'] = (string) $couponId;
		}
		if ('coupon' === $box['reward_type']) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- RewardText::kses() sanitizes it
			$box['reward_note'] = isset($_POST['reward_note']) ? \trim(RewardText::kses(\wp_unslash($_POST['reward_note']))) : '';
		} else {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- RewardText::kses() sanitizes it
			$box['reward_content'] = isset($_POST['reward_text']) ? RewardText::kses(\wp_unslash($_POST['reward_text'])) : '';
			if ('' === \trim($box['reward_content'])) {
				$this->fail(\__('Please enter a reward.', 'lws-advent-calendar'));
			}
			$box['reward_note'] = '';
		}

		// Ignored when a box is edited.
		$box['calendar_id'] = $calendarId;
		try {
			$boxId = Calendar::saveBox($boxId, $box);
		} catch (\Throwable $e) {
			$boxId = 0;
		}
		// phpcs:enable
		if (!$boxId) {
			if ($newCouponId) {
				// A failed delete leaves the coupon behind; there is nothing better to do than fail below.
				\wp_delete_post($newCouponId, true);
			}
			$this->fail(\__('The box could not be saved.', 'lws-advent-calendar'));
		}
		Calendar::forgetLegacyReward($boxId);
		RewardText::warm('text' === $box['reward_type'] ? $box['reward_content'] : $box['reward_note']);
		\wp_send_json_success(array('box' => $boxId));
	}

	public function delete()
	{
		$this->checkRequest();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by checkRequest()
		$boxId = isset($_POST['id']) ? \absint(\wp_unslash($_POST['id'])) : 0;
		if ($boxId) {
			$this->requireBoxCalendar($boxId);
		}
		$box = $boxId ? Calendar::box($boxId) : null;
		if (!$box || !Calendar::deleteBox($boxId)) {
			$this->fail(\__('The box could not be deleted.', 'lws-advent-calendar'));
		}
		Calendars::boxesDeleted((int) $box->calendar_id, array($boxId));
		\wp_send_json_success();
	}

	public function nextSeason()
	{
		$this->checkRequest();
		$calendarId = $this->postedCalendar();
		// A replayed request (a lost answer, a second tab) carries the dates its page showed, which moved since.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by checkRequest()
		$fingerprint = isset($_POST['fingerprint']) ? \sanitize_text_field(\wp_unslash($_POST['fingerprint'])) : '';
		// Two requests sent together: the second one waits, then reads the dates the first one moved.
		$current = '' !== $fingerprint && Calendar::lockSeason();
		if ($current) {
			$current = \hash_equals(Calendar::datesFingerprint($calendarId), $fingerprint);
			$moved = $current ? Calendar::startNextSeason($calendarId) : 0;
			Calendar::unlockSeason();
		}
		if (!$current) {
			$this->fail(\__('The box dates changed since this page was loaded. Reload the page.', 'lws-advent-calendar'), 409);
		}
		if (Calendar::SEASON_NOT_RESTORED === $moved) {
			$this->fail(\__('The new season could not be started, and some box dates could not be put back. Check the dates in the boxes tab.', 'lws-advent-calendar'), 500);
		}
		if ($moved < 0) {
			$this->fail(\__('The new season could not be started. Nothing was changed.', 'lws-advent-calendar'), 500);
		}
		\wp_send_json_success(array('moved' => $moved));
	}

	/** Published coupons whose code holds the search term, in the shape selectWoo reads. */
	public function searchCoupons()
	{
		$this->checkRequest();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by checkRequest()
		$term = isset($_POST['term']) ? \sanitize_text_field(\wp_unslash($_POST['term'])) : '';
		$coupons = \get_posts(array(
			'post_type'      => 'shop_coupon',
			'post_status'    => 'publish',
			's'              => $term,
			'search_columns' => array('post_title'),
			'posts_per_page' => 20,
			'orderby'        => 'title',
			'order'          => 'ASC',
		));

		\wp_send_json_success(\array_map(function ($coupon) {
			return array('id' => $coupon->ID, 'text' => $coupon->post_title);
		}, $coupons));
	}

	private function checkRequest()
	{
		\check_ajax_referer(self::NONCE, 'nonce');
		if (!\current_user_can(Admin::CAPABILITY)) {
			$this->fail(\__('You are not allowed to change the calendar.', 'lws-advent-calendar'), 403);
		}
	}

	/** @return int the calendar the request names (1 when it names none); any other that is not available ends the request in 404. */
	private function postedCalendar(): int
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by checkRequest()
		$calendarId = Calendars::requested(isset($_POST['calendar']) ? \sanitize_text_field(\wp_unslash($_POST['calendar'])) : 0);
		$this->requireCalendar($calendarId);
		return $calendarId;
	}

	/** Ends the request in 404 when the box exists and its calendar is not available; a missing box is left to the caller. */
	private function requireBoxCalendar(int $boxId)
	{
		$box = Calendar::box($boxId);
		if ($box) {
			$this->requireCalendar((int) $box->calendar_id);
		}
	}

	private function requireCalendar(int $calendarId)
	{
		if (!Calendars::isAvailable($calendarId)) {
			$this->fail(\__('This calendar does not exist.', 'lws-advent-calendar'), 404);
		}
	}

	private function fail(string $message, int $status = 400)
	{
		\wp_send_json_error(array('message' => $message), $status);
	}
}
