<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\Calendar;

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
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by checkRequest()
		$box = array(
			'open_date'   => isset($_POST['open_date']) ? \sanitize_text_field(\wp_unslash($_POST['open_date'])) : '',
			'label'       => isset($_POST['label']) ? \sanitize_text_field(\wp_unslash($_POST['label'])) : '',
			'reward_type' => (isset($_POST['reward_type']) && 'coupon' === $_POST['reward_type']) ? 'coupon' : 'text',
		);

		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $box['open_date']);
		if (!$date || $date->format('Y-m-d') !== $box['open_date']) {
			$this->fail(\__('Please enter a valid opening date.', 'lws-advent-calendar'));
		}

		if ('coupon' === $box['reward_type']) {
			$couponId = isset($_POST['reward_coupon']) ? \absint(\wp_unslash($_POST['reward_coupon'])) : 0;
			if (!$couponId || 'shop_coupon' !== \get_post_type($couponId) || 'publish' !== \get_post_status($couponId)) {
				$this->fail(\__('Please choose a coupon.', 'lws-advent-calendar'));
			}
			$box['reward_content'] = (string) $couponId;
		} else {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- RewardText::kses() sanitizes it
			$box['reward_content'] = isset($_POST['reward_text']) ? RewardText::kses(\wp_unslash($_POST['reward_text'])) : '';
			if ('' === \trim($box['reward_content'])) {
				$this->fail(\__('Please enter a reward.', 'lws-advent-calendar'));
			}
		}

		$boxId = Calendar::saveBox(isset($_POST['id']) ? \absint(\wp_unslash($_POST['id'])) : 0, $box);
		// phpcs:enable
		if (!$boxId) {
			$this->fail(\__('The box could not be saved.', 'lws-advent-calendar'));
		}
		Calendar::forgetLegacyReward($boxId);
		if ('text' === $box['reward_type']) {
			RewardText::warm($box['reward_content']);
		}
		\wp_send_json_success(array('box' => $boxId));
	}

	public function delete()
	{
		$this->checkRequest();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by checkRequest()
		$boxId = isset($_POST['id']) ? \absint(\wp_unslash($_POST['id'])) : 0;
		if (!$boxId || !Calendar::deleteBox($boxId)) {
			$this->fail(\__('The box could not be deleted.', 'lws-advent-calendar'));
		}
		\wp_send_json_success();
	}

	public function nextSeason()
	{
		$this->checkRequest();
		// A replayed request (a lost answer, a second tab) carries the dates its page showed, which moved since.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by checkRequest()
		$fingerprint = isset($_POST['fingerprint']) ? \sanitize_text_field(\wp_unslash($_POST['fingerprint'])) : '';
		// Two requests sent together: the second one waits, then reads the dates the first one moved.
		$current = '' !== $fingerprint && Calendar::lockSeason();
		if ($current) {
			$current = \hash_equals(Calendar::datesFingerprint(), $fingerprint);
			$moved = $current ? Calendar::startNextSeason() : 0;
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

	private function fail(string $message, int $status = 400)
	{
		\wp_send_json_error(array('message' => $message), $status);
	}
}
