<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\BoxState;
use CodeFaeries\AdventCalendar\Core\Calendar;
use CodeFaeries\AdventCalendar\Core\Calendars;
use CodeFaeries\AdventCalendar\Core\Clock;
use CodeFaeries\AdventCalendar\Core\Settings;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Renders the calendar with the [codefaeries_advent_calendar] shortcode. */
class Shortcode
{
	const TAG = 'codefaeries_advent_calendar';
	/** Names of products and categories a coupon sentence lists before telling how many more. */
	const MAX_NAMES = 5;

	const GIFT_ICON  = '<svg width="30" height="30" viewBox="0 0 30 30" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" focusable="false"><rect x="5" y="12" width="20" height="13"/><rect x="3" y="8" width="24" height="5"/><path d="M15 8v17M15 8c-2-4-7-5-7-2s5 2 7 2zM15 8c2-4 7-5 7-2s-5 2-7 2z"/></svg>';
	const CLOSE_ICON = '<svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false"><path d="M3 3l12 12M15 3L3 15"/></svg>';

	public function register()
	{
		\add_shortcode(self::TAG, array($this, 'render'));
		\wp_register_style('codefaeries-advent-calendar', CODEFAERIES_ADVENT_CALENDAR_CSS . '/advent-calendar.css', array(), CODEFAERIES_ADVENT_CALENDAR_VERSION);
		\wp_register_script('codefaeries-advent-calendar', CODEFAERIES_ADVENT_CALENDAR_JS . '/advent-calendar.js', array(), CODEFAERIES_ADVENT_CALENDAR_VERSION, true);
	}

	/** @param mixed $atts the shortcode attributes.
	 *  @return int the calendar the id attribute names, 1 when none. */
	public static function calendarIdOf($atts): int
	{
		$atts = \shortcode_atts(array('id' => 0), (array) $atts, self::TAG);
		return Calendars::requested($atts['id']);
	}

	public function render($atts = array())
	{
		$calendarId = self::calendarIdOf($atts);
		// A calendar the shop does not serve (the Pro is off, or the calendar is gone) shows nothing.
		if (!Calendars::isAvailable($calendarId)) {
			return '';
		}
		$boxes = Calendar::boxes($calendarId);
		if (!$boxes) {
			return '';
		}

		\wp_enqueue_style('codefaeries-advent-calendar');
		// Without a logged-in user the page is the same for everyone, so that a page cache may keep it: in e-mail mode
		// it holds no nonce and no participant's state, which the script fetches.
		$userId = \get_current_user_id();
		$emailMode = Settings::MODE_EMAIL === Settings::get()['mode'];
		$preview = Preview::active() && $userId;

		if ($userId || $emailMode) {
			\wp_enqueue_script('codefaeries-advent-calendar');
			$html = \sprintf(
				'<div class="lws-advent-calendar" data-calendar="%d" data-ajax-url="%s"%s data-error="%s" data-copied="%s" data-next-hours="%s" data-next-minutes="%s" data-next-date="%s" data-timezone="%s"%s%s>',
				$calendarId,
				\esc_url(\admin_url('admin-ajax.php')),
				$userId ? ' data-nonce="' . \esc_attr(\wp_create_nonce(Ajax::NONCE)) . '"' : '',
				\esc_attr__('Something went wrong, please try again.', 'lws-advent-calendar'),
				\esc_attr__('Code copied', 'lws-advent-calendar'),
				/* translators: 1: hours, 2: minutes */
				\esc_attr__('The next box opens in %1$s h %2$s min', 'lws-advent-calendar'),
				/* translators: %s: minutes */
				\esc_attr__('The next box opens in %s min', 'lws-advent-calendar'),
				/* translators: %s: date, such as December 1 */
				\esc_attr__('The next box opens on %s', 'lws-advent-calendar'),
				\esc_attr(\wp_timezone_string()),
				$emailMode ? ' data-mode="' . \esc_attr(Settings::MODE_EMAIL) . '"' : '',
				// The preview's instant stands in for the browser clock in the next box line; only this uncached page has it.
				$preview ? ' data-preview="' . \esc_attr(Clock::fixedDay()) . '" data-preview-nonce="' . \esc_attr(\wp_create_nonce(Preview::NONCE)) . '" data-now="' . Clock::now()->getTimestamp() . '"' : ''
			);
		} else {
			$html = '<div class="lws-advent-calendar">';
			$html .= \sprintf(
				'<p class="lws-advent-calendar__login"><a href="%s">%s</a></p>',
				\esc_url(\wc_get_page_permalink('myaccount')),
				\esc_html__('Log in or create an account to open the boxes.', 'lws-advent-calendar')
			);
		}

		if ($preview) {
			$html .= \sprintf(
				'<p class="lws-advent-calendar__preview">%s</p>',
				\esc_html(\sprintf(
					/* translators: %s: date */
					\__('Preview on %s: nothing you open here is recorded.', 'lws-advent-calendar'),
					\wp_date(\get_option('date_format'), Clock::now()->getTimestamp())
				))
			);
		}
		$html .= '<ol class="lws-advent-calendar__grid">' . self::boxesHtml($boxes, $userId) . '</ol>';
		// Empty in the page: the script writes the line, which also keeps a cached page right after midnight.
		$html .= '<p class="lws-advent-calendar__next" data-next="' . Calendar::nextBoxTimestamp($boxes) . '"></p>';
		$html .= '<p class="lws-advent-calendar__status" role="status" aria-live="polite"></p>';

		if ($userId || $emailMode) {
			$html .= \sprintf(
				'<dialog class="lws-advent-calendar__dialog" tabindex="-1">'
				. '<form method="dialog"><button type="submit" class="lws-advent-calendar__close" aria-label="%s">%s</button></form>'
				. '<div class="lws-advent-calendar__dialog-content"></div></dialog>',
				\esc_attr__('Close', 'lws-advent-calendar'),
				self::CLOSE_ICON
			);
		}
		if (!$userId && $emailMode) {
			$html .= self::identifyTemplate();
		}

		return $html . '</div>';
	}

	/** The e-mail form, which the script shows in the dialog when an unidentified visitor clicks a box. */
	private static function identifyTemplate(): string
	{
		$id = \wp_unique_id('lws-advent-calendar-email-');
		return \sprintf(
			'<template class="lws-advent-calendar__identify-template">'
			. '<form class="lws-advent-calendar__identify" novalidate data-invalid="%1$s" data-cookies="%9$s">'
			. '<span class="lws-advent-calendar__identify-icon" aria-hidden="true">%2$s</span>'
			. '<h2 class="lws-advent-calendar__identify-title">%3$s</h2>'
			. '<p class="lws-advent-calendar__identify-text" id="%5$s-text">%4$s</p>'
			. '<div class="lws-advent-calendar__identify-field"><label for="%5$s">%6$s</label>'
			. '<input type="email" id="%5$s" name="email" autocomplete="email" required aria-describedby="%5$s-text %5$s-error"></div>'
			. '<p class="lws-advent-calendar__identify-error" role="alert" id="%5$s-error"></p>'
			. '<button type="submit" class="lws-advent-calendar__identify-submit %7$s">%8$s</button>'
			. '</form></template>',
			\esc_attr__('Please enter a valid e-mail address.', 'lws-advent-calendar'),
			self::GIFT_ICON,
			\esc_html__('Open your box', 'lws-advent-calendar'),
			\esc_html__('Enter your e-mail address to open the boxes.', 'lws-advent-calendar'),
			\esc_attr($id),
			\esc_html__('E-mail address', 'lws-advent-calendar'),
			\esc_attr(self::buttonClass() . ' alt'),
			\esc_html__('Open the box', 'lws-advent-calendar'),
			\esc_attr__('Your browser must accept cookies to open the boxes.', 'lws-advent-calendar')
		);
	}

	/**
	 * @param object[] $boxes from Calendar::boxes()
	 * @param int[] $alsoOpened ids of boxes to show as opened, with their reward, though nothing records them
	 */
	public static function boxesHtml(array $boxes, int $userId, array $alsoOpened = array()): string
	{
		$opened = \array_merge(Calendar::openedBoxIds($userId), $alsoOpened);
		$now = Clock::now();
		$timezone = \wp_timezone();
		$stateLabels = array(
			BoxState::LOCKED   => \__('Locked', 'lws-advent-calendar'),
			BoxState::OPENABLE => \__('Open today', 'lws-advent-calendar'),
			BoxState::OPENED   => \__('Opened', 'lws-advent-calendar'),
			BoxState::MISSED   => \__('Missed', 'lws-advent-calendar'),
		);
		$todayClass = 'lws-advent-calendar__door ' . self::buttonClass() . ' alt';
		$settings = Settings::get();
		$missedPolicy = $settings['missed'];
		// In e-mail mode nobody's click on an openable box asks for the address; in login mode a visitor opens nothing.
		$opens = 0 !== $userId || Settings::MODE_EMAIL === $settings['mode'];

		/**
		 * Lets an add-on reorder the boxes of the grid: the order of the page, of the keyboard and of screen readers.
		 * @param object[] $boxes from Calendar::boxes(), ordered by opening date.
		 * @param int $userId the opener (positive customer id, negative participant id), 0 for nobody.
		 */
		$boxes = (array) \apply_filters('codefaeries_advent_calendar_boxes', $boxes, $userId);

		$html = '';
		foreach ($boxes as $box) {
			$state = BoxState::of($box->open_date, $now, $timezone, \in_array((int) $box->id, $opened, true));
			$openable = $opens && BoxState::canOpen($state, $missedPolicy);
			$disabled = BoxState::OPENED !== $state && !$openable;
			$stateLabel = $stateLabels[$state];
			if ($openable && BoxState::MISSED === $state) {
				$stateLabel = \__('Missed, still open', 'lws-advent-calendar');
			}
			$lockedMessage = '';
			if (BoxState::LOCKED === $state && '' !== $settings['locked_message']) {
				$opensAt = new \DateTimeImmutable($box->open_date . ' 00:00:00', $timezone);
				$lockedMessage = ' data-locked-message="' . \esc_attr(\str_replace('{date}', \wp_date(\get_option('date_format'), $opensAt->getTimestamp(), $timezone), $settings['locked_message'])) . '"';
			}
			$door = \sprintf(
				'<span class="lws-advent-calendar__label">%s</span> <span class="lws-advent-calendar__state">%s</span>',
				\esc_html($box->label),
				\esc_html($stateLabel)
			);
			/**
			 * Content of the door button, passed through wp_kses_post(); the state text is what screen readers hear.
			 * @param string $door HTML: the label and the state of the box.
			 * @param object $box
			 * @param string $state one of the BoxState constants.
			 * @param int $userId the opener (positive customer id, negative participant id), 0 for nobody.
			 */
			$door = (string) \apply_filters('codefaeries_advent_calendar_door_content', $door, $box, $state, $userId);
			/**
			 * HTML an add-on shows after the door, inside the box: a control that may not sit inside the door button.
			 * @param string $html
			 * @param object $box
			 * @param string $state one of the BoxState constants.
			 * @param int $userId the opener (positive customer id, negative participant id), 0 for nobody.
			 */
			$afterDoor = (string) \apply_filters('codefaeries_advent_calendar_after_door', '', $box, $state, $userId);
			/**
			 * Classes of the door button: today's door takes the classes of the theme's main WooCommerce button.
			 * @param string $class keep lws-advent-calendar__door, which the script finds the door by.
			 * @param object $box
			 * @param string $state one of the BoxState constants.
			 * @param int $userId the opener (positive customer id, negative participant id), 0 for nobody.
			 */
			$doorClass = (string) \apply_filters('codefaeries_advent_calendar_door_class', BoxState::OPENABLE === $state ? $todayClass : 'lws-advent-calendar__door', $box, $state, $userId);
			$html .= \sprintf(
				'<li class="lws-advent-calendar__box lws-advent-calendar__box--%1$s" data-box="%2$d" data-state="%1$s"%8$s%9$s>'
				. '<button type="button" class="%7$s"%3$s>%4$s</button>%5$s%6$s</li>',
				\esc_attr($state),
				(int) $box->id,
				$disabled ? ' aria-disabled="true"' : '', // still reached by Tab, so that its state is heard
				\wp_kses_post($door),
				$afterDoor,
				BoxState::OPENED === $state ? self::rewardHtml($box, $userId) : '',
				\esc_attr($doorClass),
				$openable ? ' data-openable="1"' : '',
				$lockedMessage
			);
		}
		return $html;
	}

	/** The classes WooCommerce gives its own buttons: classic themes style .button, block themes .wp-element-button. */
	private static function buttonClass(): string
	{
		return \trim('button ' . \wc_wp_theme_get_element_class_name('button'));
	}

	/** The reward of an opened box, kept hidden in the grid and shown in the dialog. */
	private static function rewardHtml($box, int $userId): string
	{
		$coupon = null;
		$reward = array(
			'title'       => \__('Your reward', 'lws-advent-calendar'),
			'text'        => '',
			'code'        => '',
			'description' => '',
			'note'        => '',
			'button'      => '',
		);
		if ('coupon' === $box->reward_type) {
			$code = Calendar::couponCode($box);
			if ('' === $code) {
				$reward['text'] = '<p>' . \esc_html__('This coupon is no longer available.', 'lws-advent-calendar') . '</p>';
			} else {
				$coupon = new \WC_Coupon((int) $box->reward_content);
				$reward['title'] = \__('You won a coupon', 'lws-advent-calendar');
				$reward['code'] = $code;
				$reward['description'] = self::couponDescription($coupon);
				$reward['note'] = RewardText::render((string) ($box->reward_note ?? ''));
				$reward['button'] = \__('Apply to cart', 'lws-advent-calendar');
			}
		} else {
			$reward['text'] = Calendar::isLegacyReward((int) $box->id)
				? \wpautop(\wp_kses_post((string) $box->reward_content))
				: RewardText::render((string) $box->reward_content);
		}

		/**
		 * Lets an add-on change what the dialog shows for an opened box.
		 * @param array $reward title and button: plain text; text, description and note (the merchant's text under the
		 *                      description of a coupon): HTML; code: the coupon code, '' for none.
		 * @param object $box the box, from Calendar::box().
		 * @param \WC_Coupon|null $coupon the box coupon, null for a text reward or a deleted coupon.
		 */
		$reward = \array_merge($reward, (array) \apply_filters('codefaeries_advent_calendar_reward', $reward, $box, $coupon));

		$html = '<span class="lws-advent-calendar__reward-icon" aria-hidden="true">' . self::GIFT_ICON . '</span>';
		$html .= \sprintf(
			'<div class="lws-advent-calendar__reward-heading"><p class="lws-advent-calendar__reward-box">%s</p><h2 class="lws-advent-calendar__reward-title">%s</h2></div>',
			/* translators: %s: box label */
			\esc_html(\sprintf(\__('Box %s', 'lws-advent-calendar'), $box->label)),
			\esc_html($reward['title'])
		);
		if ('' !== $reward['code']) {
			$html .= \sprintf(
				'<button type="button" class="lws-advent-calendar__coupon-code" aria-label="%s">%s</button>'
				. '<p class="lws-advent-calendar__copy-status" role="status" aria-live="polite">%s</p>',
				/* translators: %s: coupon code */
				\esc_attr(\sprintf(\__('Copy the code %s', 'lws-advent-calendar'), $reward['code'])),
				\esc_html($reward['code']),
				\esc_html__('Tap the code to copy it', 'lws-advent-calendar')
			);
		}
		$html .= RewardText::kses((string) $reward['text']);
		if ('' !== $reward['description']) {
			$html .= '<p class="lws-advent-calendar__reward-description">' . \wp_kses_post($reward['description']) . '</p>';
		}
		if ('' !== \trim((string) $reward['note'])) {
			$html .= '<div class="lws-advent-calendar__reward-note">' . RewardText::kses((string) $reward['note']) . '</div>';
		}
		if ('' !== $reward['code'] && '' !== $reward['button']) {
			$preview = Preview::active();
			if ($preview) {
				$reward['button'] = \__('Apply to cart (preview)', 'lws-advent-calendar');
			}
			$html .= \sprintf(
				'<button type="button" class="lws-advent-calendar__apply %s" data-box="%d"' . ($preview ? ' disabled' : '') . '>%s</button>'
				. '<p class="lws-advent-calendar__apply-status" role="status" aria-live="polite"></p>',
				\esc_attr(self::buttonClass() . ' alt'),
				(int) $box->id,
				\esc_html($reward['button'])
			);
		}

		/**
		 * HTML an add-on shows after the reward, at the bottom of the dialog. Called for each opened box of the grid.
		 * @param string $html
		 * @param object $box the box, from Calendar::box().
		 * @param int $userId the opener (positive customer id, negative participant id).
		 */
		$html .= (string) \apply_filters('codefaeries_advent_calendar_after_reward', '', $box, $userId);

		return '<div class="lws-advent-calendar__reward" hidden>' . $html . '</div>';
	}

	/** @return string HTML sentences telling the discount, the conditions WooCommerce checks and the end date of the coupon. */
	private static function couponDescription(\WC_Coupon $coupon): string
	{
		$restricted = $coupon->get_product_ids() || $coupon->get_product_categories();
		$sentences = array();
		// A coupon that only offers shipping carries no amount: telling "0% off" would read as a broken reward.
		switch ((float) $coupon->get_amount() > 0 ? $coupon->get_discount_type() : '') {
			case 'percent':
				$percent = \wc_format_localized_decimal($coupon->get_amount());
				$sentences[] = $restricted
					/* translators: %s: percentage */
					? \sprintf(\__('%s%% off eligible products.', 'lws-advent-calendar'), $percent)
					/* translators: %s: percentage */
					: \sprintf(\__('%s%% off your order.', 'lws-advent-calendar'), $percent);
				break;
			case 'fixed_cart':
				/* translators: %s: amount */
				$sentences[] = \sprintf(\__('%s off your order.', 'lws-advent-calendar'), \wc_price($coupon->get_amount()));
				break;
			case 'fixed_product':
				/* translators: %s: amount */
				$sentences[] = \sprintf(\__('%s off each eligible product.', 'lws-advent-calendar'), \wc_price($coupon->get_amount()));
				break;
		}
		if ($coupon->get_free_shipping()) {
			$sentences[] = \__('Free shipping.', 'lws-advent-calendar');
		}
		$minimum = (float) $coupon->get_minimum_amount() > 0 ? \wc_price($coupon->get_minimum_amount()) : '';
		$maximum = (float) $coupon->get_maximum_amount() > 0 ? \wc_price($coupon->get_maximum_amount()) : '';
		if ('' !== $minimum && '' !== $maximum) {
			/* translators: 1: minimum order amount, 2: maximum order amount */
			$sentences[] = \sprintf(\__('For orders from %1$s to %2$s.', 'lws-advent-calendar'), $minimum, $maximum);
		} elseif ('' !== $minimum) {
			/* translators: %s: minimum order amount */
			$sentences[] = \sprintf(\__('For orders of at least %s.', 'lws-advent-calendar'), $minimum);
		} elseif ('' !== $maximum) {
			/* translators: %s: maximum order amount */
			$sentences[] = \sprintf(\__('For orders up to %s.', 'lws-advent-calendar'), $maximum);
		}
		$allowed = self::names($coupon->get_product_categories(), $coupon->get_product_ids());
		if ('' !== $allowed) {
			/* translators: %s: list of product categories and products */
			$sentences[] = \sprintf(\__('Valid on: %s.', 'lws-advent-calendar'), $allowed);
		}
		$excluded = self::names($coupon->get_excluded_product_categories(), $coupon->get_excluded_product_ids());
		if ('' !== $excluded) {
			/* translators: %s: list of product categories and products */
			$sentences[] = \sprintf(\__('Not valid on: %s.', 'lws-advent-calendar'), $excluded);
		}
		if ($coupon->get_exclude_sale_items()) {
			$sentences[] = \__('Not valid on sale items.', 'lws-advent-calendar');
		}
		$expires = $coupon->get_date_expires();
		if ($expires) {
			/* translators: %s: date */
			$sentences[] = \sprintf(\__('Valid until %s.', 'lws-advent-calendar'), \wc_format_datetime($expires));
		}
		return \implode(' ', $sentences);
	}

	/**
	 * @param int[] $categoryIds product categories, named first
	 * @param int[] $productIds
	 * @return string escaped HTML: the names that still exist, the first MAX_NAMES then how many more; '' for none.
	 */
	private static function names(array $categoryIds, array $productIds): string
	{
		$names = array();
		foreach ($categoryIds as $id) {
			$term = \get_term((int) $id, 'product_cat');
			if ($term instanceof \WP_Term) {
				$names[] = $term->name;
			}
		}
		foreach ($productIds as $id) {
			$product = \wc_get_product((int) $id);
			if ($product) {
				$names[] = $product->get_name();
			}
		}
		if (!$names) {
			return '';
		}
		$more = \count($names) - self::MAX_NAMES;
		$list = \esc_html(\implode(', ', \array_slice($names, 0, self::MAX_NAMES)));
		if ($more <= 0) {
			return $list;
		}
		/* translators: 1: list of names, 2: how many names are left out */
		return \sprintf(\_n('%1$s and %2$d more', '%1$s and %2$d more', $more, 'lws-advent-calendar'), $list, $more);
	}
}
