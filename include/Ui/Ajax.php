<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\BoxState;
use CodeFaeries\AdventCalendar\Core\Calendar;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Ajax endpoints of the calendar, for logged-in customers only. */
class Ajax
{
	const NONCE        = 'codefaeries_advent_calendar';
	const OPEN_ACTION  = 'codefaeries_advent_calendar_open';
	const APPLY_ACTION = 'codefaeries_advent_calendar_apply_coupon';

	public function register()
	{
		\add_action('wp_ajax_' . self::OPEN_ACTION, array($this, 'open'));
		\add_action('wp_ajax_' . self::APPLY_ACTION, array($this, 'applyCoupon'));
	}

	/** Opens a box once, then returns the refreshed grid; the reward sits in the opened box. */
	public function open()
	{
		\check_ajax_referer(self::NONCE, 'nonce');

		$userId = \get_current_user_id();
		$box = $this->requestedBox();

		$state = BoxState::of($box->open_date, new \DateTimeImmutable('now'), \wp_timezone(), \in_array((int) $box->id, Calendar::openedBoxIds($userId), true));
		if (BoxState::OPENABLE !== $state && BoxState::OPENED !== $state) {
			\wp_send_json_error(array(
				'message' => \__('This box cannot be opened today.', 'lws-advent-calendar'),
				'html'    => Shortcode::boxesHtml(Calendar::boxes(), $userId),
			), 409);
		}

		$alreadyOpened = BoxState::OPENED === $state || !Calendar::recordOpening($userId, (int) $box->id);

		\wp_send_json_success(array(
			'box'        => (int) $box->id,
			'justOpened' => !$alreadyOpened,
			'message'    => $alreadyOpened ? \__('You had already opened this box.', 'lws-advent-calendar') : '',
			'html'       => Shortcode::boxesHtml(Calendar::boxes(), $userId),
		));
	}

	/** Applies the coupon of an opened box to the cart. */
	public function applyCoupon()
	{
		\check_ajax_referer(self::NONCE, 'nonce');

		$userId = \get_current_user_id();
		$box = $this->requestedBox();
		$code = Calendar::couponCode($box);
		if ('' === $code || !\in_array((int) $box->id, Calendar::openedBoxIds($userId), true)) {
			\wp_send_json_error(array('message' => \__('This box holds no coupon for you.', 'lws-advent-calendar')), 403);
		}

		if (null === \WC()->cart) {
			\wc_load_cart();
		}
		/** Lets an add-on prepare the cart before the coupon is applied, such as adding the product the coupon is for. */
		\do_action('codefaeries_advent_calendar_before_apply_coupon', new \WC_Coupon($code), $box, $userId);
		$applied = \WC()->cart->has_discount($code) || \WC()->cart->apply_coupon($code);

		$messages = array();
		foreach (\wc_get_notices() as $notices) {
			foreach ($notices as $notice) {
				$messages[] = \wp_strip_all_tags(isset($notice['notice']) ? $notice['notice'] : '');
			}
		}
		\wc_clear_notices();

		$data = array(
			'message'  => $messages ? \implode(' ', $messages) : ($applied ? \__('Coupon applied.', 'lws-advent-calendar') : ''),
			'cartUrl'  => \wc_get_cart_url(),
			'cartText' => \__('View cart', 'lws-advent-calendar'),
		);
		if ($applied) {
			\wp_send_json_success($data);
		}
		\wp_send_json_error($data, 409);
	}

	/** @return object the box named by the request, or the request ends with a 404. */
	private function requestedBox()
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the caller
		$boxId = isset($_POST['box']) ? \absint(\wp_unslash($_POST['box'])) : 0;
		$box = $boxId ? Calendar::box($boxId) : null;
		if (!$box) {
			\wp_send_json_error(array('message' => \__('This box does not exist.', 'lws-advent-calendar')), 404);
		}
		return $box;
	}
}
