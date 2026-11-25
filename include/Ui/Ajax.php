<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\BoxState;
use CodeFaeries\AdventCalendar\Core\Calendar;
use CodeFaeries\AdventCalendar\Core\Calendars;
use CodeFaeries\AdventCalendar\Core\Clock;
use CodeFaeries\AdventCalendar\Core\Opener;
use CodeFaeries\AdventCalendar\Core\Participants;
use CodeFaeries\AdventCalendar\Core\RateLimit;
use CodeFaeries\AdventCalendar\Core\Settings;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Ajax endpoints of the calendar, for customers and, in e-mail mode, for visitors identified by an address. */
class Ajax
{
	const NONCE           = 'codefaeries_advent_calendar';
	const STATE_ACTION    = 'codefaeries_advent_calendar_state';
	const IDENTIFY_ACTION = 'codefaeries_advent_calendar_identify';
	const OPEN_ACTION     = 'codefaeries_advent_calendar_open';
	const APPLY_ACTION    = 'codefaeries_advent_calendar_apply_coupon';

	public function register()
	{
		$handlers = array(
			self::STATE_ACTION    => 'state',
			self::IDENTIFY_ACTION => 'identify',
			self::OPEN_ACTION     => 'open',
			self::APPLY_ACTION    => 'applyCoupon',
		);
		foreach ($handlers as $action => $method) {
			\add_action('wp_ajax_' . $action, array($this, $method));
			\add_action('wp_ajax_nopriv_' . $action, array($this, $method));
		}
	}

	/** The grid and a fresh nonce for whoever is asking: a read, so no nonce, and never cached. */
	public function state()
	{
		\nocache_headers();
		Preview::beginOnAjax();
		\wp_send_json_success($this->stateData(Opener::current(), $this->requestedCalendar()));
	}

	/** Recognises a visitor by an e-mail address, then answers the state of that participant. */
	public function identify()
	{
		$this->limit('identify');
		$calendarId = $this->requestedCalendar();
		if (Settings::MODE_EMAIL !== Settings::get()['mode']) {
			$this->refuse();
		}
		$this->checkNonce();
		if (\is_user_logged_in()) {
			\wp_send_json_success($this->stateData(Opener::current(), $calendarId));
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above
		$email = isset($_POST['email']) && \is_string($_POST['email']) ? \sanitize_email(\wp_unslash($_POST['email'])) : '';
		$participantId = Participants::findOrCreate($email, RateLimit::ipHash());
		if ($participantId <= 0) {
			\wp_send_json_error(array('message' => \__('Please enter a valid e-mail address.', 'lws-advent-calendar')), 400);
		}
		Opener::remember($participantId);

		\wp_send_json_success($this->stateData(-$participantId, $calendarId));
	}

	/** Opens a box once, then returns the refreshed grid; the reward sits in the opened box. */
	public function open()
	{
		$preview = Preview::beginOnAjax();
		if (!\is_user_logged_in()) {
			$this->limit('open');
		}
		$this->requireAccount();
		$this->checkNonce();

		// A preview never creates a participant: without an opener of its own, the admin is the one who opens.
		$opener = Opener::current() ?: ($preview ? \get_current_user_id() : 0);
		if (!$opener) {
			\wp_send_json_error(array('message' => \__('Enter your e-mail address to open the boxes.', 'lws-advent-calendar'), 'needEmail' => true), 401);
		}
		$box = $this->requestedBox();

		$state = BoxState::of($box->open_date, Clock::now(),\wp_timezone(), \in_array((int) $box->id, Calendar::openedBoxIds($opener), true));
		if (!BoxState::canOpen($state, Settings::get()['missed']) && BoxState::OPENED !== $state) {
			$this->cannotOpen($opener, (int) $box->calendar_id);
		}

		// A preview records nothing: the box only shows as opened in the grid it answers.
		$alreadyOpened = BoxState::OPENED === $state;
		if (!$alreadyOpened && !$preview && !Calendar::recordOpening($opener, (int) $box->id, $box->open_date)) {
			// Refused because another request recorded it first, or because the box moved since it was read.
			$alreadyOpened = \in_array((int) $box->id, Calendar::openedBoxIds($opener), true);
			if (!$alreadyOpened) {
				$this->cannotOpen($opener, (int) $box->calendar_id);
			}
		}

		\wp_send_json_success(array(
			'box'        => (int) $box->id,
			'justOpened' => !$alreadyOpened,
			'message'    => $alreadyOpened ? \__('You had already opened this box.', 'lws-advent-calendar') : '',
			'html'       => Shortcode::boxesHtml(Calendar::boxes((int) $box->calendar_id), $opener, $preview && !$alreadyOpened ? array((int) $box->id) : array()),
		));
	}

	/** Applies the coupon of an opened box to the cart. */
	public function applyCoupon()
	{
		if (Preview::beginOnAjax()) {
			$this->refuse();
		}
		$this->requireAccount();
		$this->checkNonce();

		$opener = Opener::current();
		$box = $this->requestedBox();
		$code = Calendar::couponCode($box);
		if ('' === $code || !\in_array((int) $box->id, Calendar::openedBoxIds($opener), true)) {
			\wp_send_json_error(array('message' => \__('This box holds no coupon for you.', 'lws-advent-calendar')), 403);
		}

		if (null === \WC()->cart) {
			\wc_load_cart();
		}
		// WooCommerce keeps a guest cart only when a customer session cookie exists.
		if (!\is_user_logged_in() && \WC()->session && !\WC()->session->has_session()) {
			\WC()->session->set_customer_session_cookie(true);
		}
		/**
		 * Lets an add-on prepare the cart before the coupon is applied, such as adding the product the coupon is for.
		 * The third argument is the opener: a user id, or minus a participant id.
		 */
		\do_action('codefaeries_advent_calendar_before_apply_coupon', new \WC_Coupon($code), $box, $opener);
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

	private function cannotOpen(int $opener, int $calendarId)
	{
		\wp_send_json_error(array(
			'message' => \__('This box cannot be opened today.', 'lws-advent-calendar'),
			'html'    => Shortcode::boxesHtml(Calendar::boxes($calendarId), $opener),
		), 409);
	}

	/** @return array{html: string, nonce: string, identified: bool, nextBox: int} */
	private function stateData(int $opener, int $calendarId): array
	{
		$boxes = Calendar::boxes($calendarId);
		return array(
			'html'       => Shortcode::boxesHtml($boxes, $opener),
			'nonce'      => \wp_create_nonce(self::NONCE),
			'identified' => 0 !== $opener,
			'nextBox'    => Calendar::nextBoxTimestamp($boxes),
		);
	}

	/** Counts the attempt before any work, so that refused ones count too; over the limit the request ends with a 429. */
	private function limit(string $bucket)
	{
		list($max, $seconds) = RateLimit::limitOf($bucket);
		if (!RateLimit::allow($bucket, RateLimit::ipHash(), $max, $seconds)) {
			\wp_send_json_error(array('message' => \__('Too many attempts, please try again later.', 'lws-advent-calendar')), 429);
		}
	}

	/** Ends the request with a 403: this action is not open to that request. */
	private function refuse()
	{
		\wp_send_json_error(array('message' => \__('You cannot do this.', 'lws-advent-calendar')), 403);
	}

	/** In login mode only a logged-in user writes, whatever cookie the request carries. */
	private function requireAccount()
	{
		if (!\is_user_logged_in() && Settings::MODE_LOGIN === Settings::get()['mode']) {
			$this->refuse();
		}
	}

	/** A missing or stale nonce ends the request with a 403 marked staleNonce, which the page answers by refreshing its state and replaying. */
	private function checkNonce()
	{
		if (!\check_ajax_referer(self::NONCE, 'nonce', false)) {
			\wp_send_json_error(array(
				'message'    => \__('Your session expired, please try again.', 'lws-advent-calendar'),
				'staleNonce' => true,
			), 403);
		}
	}

	/** @return int the calendar named by the request, calendar 1 when none; the request ends with a 404 when it is not available. */
	private function requestedCalendar(): int
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- a read, and the callers that write check the nonce
		$calendarId = Calendars::requested(isset($_POST['calendar']) ? \absint(\wp_unslash($_POST['calendar'])) : 0);
		if (!Calendars::isAvailable($calendarId)) {
			\wp_send_json_error(array('message' => \__('This calendar does not exist.', 'lws-advent-calendar')), 404);
		}
		return $calendarId;
	}

	/** @return object the box named by the request, or the request ends with a 404. */
	private function requestedBox()
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the caller
		$boxId = isset($_POST['box']) ? \absint(\wp_unslash($_POST['box'])) : 0;
		$box = $boxId ? Calendar::box($boxId) : null;
		// A box left by a calendar the shop no longer serves answers as if it did not exist.
		if (!$box || !Calendars::isAvailable((int) $box->calendar_id)) {
			\wp_send_json_error(array('message' => \__('This box does not exist.', 'lws-advent-calendar')), 404);
		}
		return $box;
	}
}
