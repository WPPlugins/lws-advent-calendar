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

	public function register()
	{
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
			$box['reward_content'] = isset($_POST['reward_text']) ? \wp_kses_post(\wp_unslash($_POST['reward_text'])) : '';
			if ('' === \trim($box['reward_content'])) {
				$this->fail(\__('Please enter a reward.', 'lws-advent-calendar'));
			}
		}

		$boxId = Calendar::saveBox(isset($_POST['id']) ? \absint(\wp_unslash($_POST['id'])) : 0, $box);
		// phpcs:enable
		if (!$boxId) {
			$this->fail(\__('The box could not be saved.', 'lws-advent-calendar'));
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
