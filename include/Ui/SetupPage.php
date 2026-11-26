<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\Calendar;
use CodeFaeries\AdventCalendar\Core\Calendars;
use CodeFaeries\AdventCalendar\Core\Look;
use CodeFaeries\AdventCalendar\Core\PreviewDate;
use CodeFaeries\AdventCalendar\Core\Settings;
use CodeFaeries\AdventCalendar\Core\Setup;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The ways to the setup wizard: redirect after a new install, notice, plugins list link, and its hidden page. */
class SetupPage
{
	const SLUG           = 'codefaeries-advent-calendar-setup';
	const REDIRECT       = 'codefaeries_advent_calendar_setup_redirect';
	const DISMISS_ACTION = 'codefaeries_advent_calendar_setup_dismiss';
	const SAVE_ACTION    = 'codefaeries_advent_calendar_setup';

	/** How long a submit's outcome waits for the page it redirects to. */
	const OUTCOME_TTL = 300;

	/** @var string page hook returned by add_submenu_page() */
	private $hook = '';

	public function register()
	{
		\add_action('admin_menu', array($this, 'menu'));
		\add_action('admin_init', array($this, 'redirect'));
		\add_action('admin_notices', array($this, 'notice'));
		\add_action('admin_enqueue_scripts', array($this, 'scripts'));
		\add_action('admin_post_' . self::DISMISS_ACTION, array($this, 'dismiss'));
		\add_action('admin_post_' . self::SAVE_ACTION, array($this, 'save'));
		foreach (self::listedFiles() as $file) {
			\add_filter('plugin_action_links_' . \plugin_basename($file), array($this, 'actionLinks'));
		}
	}

	/** @return string[] the main files the plugins list may show: the Free's, and the Pro's that embeds it (the Free then sits in its vendor/). */
	public static function listedFiles(): array
	{
		$files = array(CODEFAERIES_ADVENT_CALENDAR_FILE);
		if (\defined('CODEFAERIES_ADVENT_CALENDAR_PRO_FILE')) {
			$files[] = (string) CODEFAERIES_ADVENT_CALENDAR_PRO_FILE;
		}
		return $files;
	}

	public static function url(): string
	{
		return \add_query_arg('page', self::SLUG, \admin_url('admin.php'));
	}

	/** @return string the transient that carries a submit's outcome back to the page, for that user only. */
	public static function transient(int $userId): string
	{
		return 'codefaeries_advent_calendar_setup_' . $userId;
	}

	/** A hidden page: it has no menu entry, only the addresses above lead to it. */
	public function menu()
	{
		$this->hook = (string) \add_submenu_page(
			'options.php',
			\__('Set up My Christmas Advent Calendar', 'lws-advent-calendar'),
			\__('Set up My Christmas Advent Calendar', 'lws-advent-calendar'),
			Admin::CAPABILITY,
			self::SLUG,
			array($this, 'render')
		);
	}

	/** @return string the wizard address when this request must go there, '' otherwise. */
	public function redirectTarget(): string
	{
		if (!\get_transient(self::REDIRECT)) {
			return '';
		}
		// A form handler or an upload is no screen: the flag waits for the next one.
		if (isset($GLOBALS['pagenow']) && \in_array($GLOBALS['pagenow'], array('admin-post.php', 'async-upload.php'), true)) {
			return '';
		}
		// Not a place to send the merchant: the flag is spent. A user without the capability leaves it for the next admin.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only test of the bulk activation flag
		if (isset($_GET['activate-multi']) || \wp_doing_ajax() || \is_network_admin() || (\defined('WP_CLI') && WP_CLI)) {
			\delete_transient(self::REDIRECT);
			return '';
		}
		if (!\current_user_can(Admin::CAPABILITY)) {
			return '';
		}
		\delete_transient(self::REDIRECT);
		return Setup::isAvailable() ? self::url() : '';
	}

	public function redirect()
	{
		$target = $this->redirectTarget();
		if ('' !== $target) {
			\wp_safe_redirect($target);
			exit;
		}
	}

	/** Shown on the plugins screen and on the plugin page only, to a user who can set the calendar up. */
	public function notice()
	{
		$screen = \get_current_screen();
		if (!$screen || !\current_user_can(Admin::CAPABILITY)) {
			return;
		}
		$suffix = '_page_' . CODEFAERIES_ADVENT_CALENDAR_PAGE;
		if ('plugins' !== $screen->id && \substr($screen->id, -\strlen($suffix)) !== $suffix) {
			return;
		}
		if (!Setup::shouldNag()) {
			return;
		}
		\printf(
			'<div class="notice notice-info"><p><strong>%s</strong></p><p>%s</p><p><a class="button button-primary" href="%s">%s</a> <a class="button" href="%s">%s</a></p></div>',
			\esc_html__('Finish setting up My Christmas Advent Calendar', 'lws-advent-calendar'),
			\esc_html__('Choose your dates, your rewards and the look of the calendar in a few minutes.', 'lws-advent-calendar'),
			\esc_url(self::url()),
			\esc_html__('Set up my calendar', 'lws-advent-calendar'),
			\esc_url(\wp_nonce_url(\admin_url('admin-post.php?action=' . self::DISMISS_ACTION), self::DISMISS_ACTION)),
			\esc_html__('Dismiss', 'lws-advent-calendar')
		);
	}

	/** @return string the address to go back to once the notice is dismissed; dies on a bad nonce or without the capability. */
	public function dismissTarget(): string
	{
		if (!\current_user_can(Admin::CAPABILITY)) {
			\wp_die(\esc_html__('You are not allowed to do this.', 'lws-advent-calendar'), '', array('response' => 403));
		}
		\check_admin_referer(self::DISMISS_ACTION);
		if (Setup::DONE !== \get_option(Setup::OPTION)) {
			\update_option(Setup::OPTION, Setup::DISMISSED);
		}
		return (string) (\wp_get_referer() ?: \admin_url('plugins.php'));
	}

	public function dismiss()
	{
		\wp_safe_redirect($this->dismissTarget());
		exit;
	}

	/** @param string[] $links */
	public function actionLinks($links): array
	{
		$links = (array) $links;
		if (\current_user_can(Admin::CAPABILITY) && Setup::isAvailable()) {
			\array_unshift($links, \sprintf('<a href="%s">%s</a>', \esc_url(self::url()), \esc_html__('Set up', 'lws-advent-calendar')));
		}
		return $links;
	}

	public function scripts($hook)
	{
		if ('' === $this->hook || $hook !== $this->hook) {
			return;
		}
		\wp_enqueue_style('codefaeries-advent-calendar-admin', CODEFAERIES_ADVENT_CALENDAR_CSS . '/admin.css', array(), CODEFAERIES_ADVENT_CALENDAR_VERSION);
		\wp_enqueue_script('codefaeries-advent-calendar-setup', CODEFAERIES_ADVENT_CALENDAR_JS . '/setup.js', array(), CODEFAERIES_ADVENT_CALENDAR_VERSION, true);
		\wp_localize_script('codefaeries-advent-calendar-setup', 'codefaeriesAdventCalendarSetup', array(
			/* translators: 1: step number, 2: step name */
			'stepOf'      => \__('Step %1$s of 3, %2$s', 'lws-advent-calendar'),
			/* translators: %s: date of the last box */
			'lastBox'     => \__('From 1 to 31. The last box opens on %s.', 'lws-advent-calendar'),
			'boxRange'    => \__('From 1 to 31.', 'lws-advent-calendar'),
			/* translators: 1: number of boxes, 2: date of the first box */
			'sumEmail'    => \__('%1$s boxes from %2$s, opened with an e-mail', 'lws-advent-calendar'),
			/* translators: 1: number of boxes, 2: date of the first box */
			'sumLogin'    => \__('%1$s boxes from %2$s, opened by logged-in customers', 'lws-advent-calendar'),
			/* translators: %s: discount, e.g. 10 % */
			'sumCoupon'   => \__('%s coupon', 'lws-advent-calendar'),
			/* translators: 1: discount, 2: discount of the last box */
			'sumCouponLast' => \__('%1$s coupon, %2$s on the last box', 'lws-advent-calendar'),
			'sumText'     => \__('The same text every day', 'lws-advent-calendar'),
			'sumSkip'     => \__('Demo boxes kept', 'lws-advent-calendar'),
			'published'   => \__('page published', 'lws-advent-calendar'),
			'unpublished' => \__('page not published', 'lws-advent-calendar'),
			'proTheme'    => \__('Pro theme', 'lws-advent-calendar'),
			'copied'      => \__('Copied', 'lws-advent-calendar'),
			// The rail writes its dates with the formats and month names the server uses, not the browser's.
			/* translators: date format of a day without its year in the setup wizard, see https://www.php.net/manual/datetime.format.php */
			'dayMonth'    => \__('j F', 'lws-advent-calendar'),
			/* translators: date format of a day in the setup wizard, see https://www.php.net/manual/datetime.format.php */
			'fullDate'    => \__('j F Y', 'lws-advent-calendar'),
			'months'      => \array_values($GLOBALS['wp_locale']->month),
			'currency'    => \function_exists('get_woocommerce_currency_symbol') ? \html_entity_decode(\get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '',
		));
	}

	/** @return string the Pro's address for the theme, '' when the Free sets the look. */
	public static function themeLink(): string
	{
		/** Lets the Pro take the theme and colour out of the wizard, leaving one link to its own screen. */
		return (string) \apply_filters('codefaeries_advent_calendar_setup_theme_link', '');
	}

	/** @return array the posted wizard, in the shape Setup::validate() reads. */
	public static function postedInput(): array
	{
		$defaults = Setup::defaults();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by save()
		$text = function ($key) {
			return isset($_POST[$key]) ? \sanitize_text_field(\wp_unslash($_POST[$key])) : '';
		};
		$input = array(
			'first_date'         => $text('first_date'),
			'count'              => isset($_POST['count']) ? \absint(\wp_unslash($_POST['count'])) : 0,
			'mode'               => \sanitize_key($text('mode')),
			'reward'             => \sanitize_key($text('reward')),
			'coupon_type'        => \sanitize_key($text('coupon_type')),
			'coupon_amount'      => $text('coupon_amount'),
			'coupon_last_amount' => isset($_POST['last_bigger']) ? $text('coupon_last_amount') : '',
			'coupon_end'         => $text('coupon_end'),
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- RewardText::kses() sanitizes it
			'text'               => isset($_POST['text']) && \is_string($_POST['text']) ? RewardText::kses((string) \wp_unslash($_POST['text'])) : '',
			'theme'              => isset($_POST['theme']) ? \sanitize_key($text('theme')) : $defaults['theme'],
			'color'              => isset($_POST['color']) ? (string) \sanitize_hex_color($text('color')) : $defaults['color'],
			'publish'            => !empty($_POST['publish']) && self::pagePublishable(),
		);
		// phpcs:enable
		return $input;
	}

	/** @return bool whether the current user may publish the page of calendar 1, as the wizard would. */
	private static function pagePublishable(): bool
	{
		if (!\current_user_can('publish_pages')) {
			return false;
		}
		$pageId = Calendars::pageId(Calendars::DEFAULT_ID);
		$status = $pageId ? \get_post_status($pageId) : false;
		return !$status || 'trash' === $status || \current_user_can('edit_post', $pageId);
	}

	/** @return string where the submit leads: the page on its error's step, or its end screen. */
	public function saveTarget(): string
	{
		if (!\current_user_can(Admin::CAPABILITY)) {
			\wp_die(\esc_html__('You are not allowed to do this.', 'lws-advent-calendar'), '', array('response' => 403));
		}
		\check_admin_referer(self::SAVE_ACTION);

		$input  = self::postedInput();
		$result = Setup::apply($input, \current_user_can('edit_shop_coupons'), '' === self::themeLink(), function ($length) {
			return Setup::randomCode((int) $length);
		});
		$key = self::transient(\get_current_user_id());
		if (!$result['ok'] && Setup::TAKEN === $result['reason']) {
			$previous = \get_transient($key);
			if (\is_array($previous) && isset($previous['state']) && 'done' === $previous['state']) {
				// A second click on a submit that went through: its end screen still waits, keep it.
				return \add_query_arg('result', 'done', self::url());
			}
		}
		$outcome = $result['ok']
			? array('state' => 'done', 'input' => $input, 'warnings' => $result['warnings'])
			: array('state' => 'error', 'input' => $input, 'step' => (int) $result['step'], 'message' => (string) $result['message'], 'invalid' => Setup::INVALID === $result['reason']);
		\set_transient($key, $outcome, self::OUTCOME_TTL);
		return \add_query_arg('result', $outcome['state'], self::url());
	}

	public function save()
	{
		\wp_safe_redirect($this->saveTarget());
		exit;
	}

	public function render()
	{
		echo '<div class="wrap lws-advent-calendar-admin lws-advent-calendar-setup">';
		echo '<h1>' . \esc_html__('Set up your advent calendar', 'lws-advent-calendar') . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: the outcome is read from this user's transient
		$result  = isset($_GET['result']) ? \sanitize_key(\wp_unslash($_GET['result'])) : '';
		$outcome = \get_transient(self::transient(\get_current_user_id()));
		$outcome = \is_array($outcome) && isset($outcome['state'], $outcome['input']) && $result === $outcome['state'] ? $outcome : null;
		if ($outcome) {
			// Shown once: a reload or a link to this address later opens the page as it stands.
			\delete_transient(self::transient(\get_current_user_id()));
		}

		if ($outcome && 'done' === $outcome['state']) {
			$this->endScreen(\array_merge(Setup::defaults(), (array) $outcome['input']), (array) $outcome['warnings']);
		} elseif (!Setup::isAvailable()) {
			$this->alreadySetUp();
		} elseif ($outcome && !empty($outcome['invalid'])) {
			$this->wizard(\array_merge(Setup::defaults(), (array) $outcome['input']), \max(1, \min(3, (int) $outcome['step'])), (string) $outcome['message']);
		} elseif ($outcome) {
			$this->wizard(\array_merge(Setup::defaults(), (array) $outcome['input']), 0, '', (string) $outcome['message']);
		} else {
			$this->wizard(Setup::defaults(), 0, '');
		}
		echo '</div>';
	}

	/**
	 * @param int    $errorStep the step a validation error is on, 0 for none
	 * @param string $failure   why a valid submit did not go through, '' for none: nothing to fix in the form
	 */
	private function wizard(array $input, int $errorStep, string $message, string $failure = '')
	{
		$couponAllowed = \current_user_can('edit_shop_coupons');
		if ('coupon' === $input['reward'] && !$couponAllowed) {
			$input['reward'] = 'text';
		}
		if (!self::pagePublishable()) {
			$input['publish'] = false;
		}
		if ($errorStep) {
			\printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
				\esc_html__('Your calendar was not created.', 'lws-advent-calendar'),
				\esc_html(self::fixTexts()[$errorStep][1])
			);
		} elseif ('' !== $failure) {
			\printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
				\esc_html__('The setup did not go through.', 'lws-advent-calendar'),
				\esc_html($failure)
			);
		}
		// After a failure every step was filled: back on the last one, its button ready to try again.
		$current = $errorStep ?: ('' !== $failure ? 3 : 1);
		\printf(
			'<form class="lws-advent-calendar-setup__panel" method="post" action="%s" data-current="%d" data-visited="%d" data-error="%d">',
			\esc_url(\admin_url('admin-post.php')),
			(int) $current,
			$errorStep || '' !== $failure ? 3 : 1,
			(int) $errorStep
		);
		echo '<input type="hidden" name="action" value="' . \esc_attr(self::SAVE_ACTION) . '">';
		\wp_nonce_field(self::SAVE_ACTION);
		$this->rail($input, $current, $errorStep, false);

		echo '<div class="lws-advent-calendar-setup__main">';
		echo '<div class="lws-advent-calendar-setup__mstep"><p></p><div class="lws-advent-calendar-setup__bars" aria-hidden="true"><i></i><i></i><i></i></div></div>';
		$this->stepOne($input, 1 === $errorStep ? $message : '');
		$this->stepTwo($input, $couponAllowed, 2 === $errorStep ? $message : '');
		$this->stepThree($input, 3 === $errorStep ? $message : '');
		echo '</div></form>';
	}

	/** @return array[] by step: the rail line and the notice sentence naming what an error sent back needs */
	private static function fixTexts(): array
	{
		return array(
			1 => array(\__('The calendar needs fixing', 'lws-advent-calendar'), \__('Fix the calendar below, then click Create my calendar again. Nothing was changed.', 'lws-advent-calendar')),
			2 => array(\__('The rewards need fixing', 'lws-advent-calendar'), \__('Fix the rewards below, then click Create my calendar again. Nothing was changed.', 'lws-advent-calendar')),
			3 => array(\__('The look and page need fixing', 'lws-advent-calendar'), \__('Fix the look and page below, then click Create my calendar again. Nothing was changed.', 'lws-advent-calendar')),
		);
	}

	/** @return string[] the three step names */
	private static function stepNames(): array
	{
		return array(
			1 => \__('Calendar', 'lws-advent-calendar'),
			2 => \__('Rewards', 'lws-advent-calendar'),
			3 => \__('Look and page', 'lws-advent-calendar'),
		);
	}

	/** The list of steps beside the form, with what was chosen at each one done. */
	private function rail(array $input, int $current, int $errorStep, bool $allDone)
	{
		$summaries = self::summaries($input);
		echo '<aside class="lws-advent-calendar-setup__rail"><ol>';
		foreach (self::stepNames() as $n => $name) {
			if ($allDone) {
				$class = 'is-done';
			} elseif ($n === $errorStep) {
				$class = 'is-error';
			} elseif ($n === $current) {
				$class = 'is-current';
			} else {
				$class = $errorStep || $n < $current ? 'is-done' : '';
			}
			$summary = 'is-done' === $class ? $summaries[$n] : ('is-error' === $class ? self::fixTexts()[$n][0] : '');
			\printf(
				'<li class="lws-advent-calendar-setup__rail-step %1$s" data-step="%2$d" data-fix="%7$s"%3$s><span class="lws-advent-calendar-setup__dot" aria-hidden="true"><span class="lws-advent-calendar-setup__num">%2$d</span>%4$s<span class="lws-advent-calendar-setup__bang">!</span></span><div><span class="lws-advent-calendar-setup__rail-title">%5$s</span><span class="lws-advent-calendar-setup__rail-summary">%6$s</span></div></li>',
				\esc_attr($class),
				(int) $n,
				$n === $current && !$allDone ? ' aria-current="step"' : '',
				self::icon('check'), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup
				\esc_html($name),
				\esc_html($summary),
				\esc_attr(self::fixTexts()[$n][0])
			);
		}
		echo '</ol>';
		if (!$allDone) {
			echo '<p class="lws-advent-calendar-setup__note">' . \esc_html__('Nothing is saved until you click Create my calendar.', 'lws-advent-calendar') . '</p>';
		}
		echo '</aside>';
	}

	/** Opens a step: its heading, its lead and the error sent back to it. */
	private function stepHead(int $n, string $title, string $lead, string $message)
	{
		\printf(
			'<fieldset class="lws-advent-calendar-setup__step" data-step="%1$d" aria-labelledby="lws-advent-calendar-setup-h%1$d"><h2 id="lws-advent-calendar-setup-h%1$d" tabindex="-1">%2$s</h2><p class="lws-advent-calendar-setup__lead">%3$s</p>',
			(int) $n,
			\esc_html($title),
			\esc_html($lead)
		);
		if ('' !== $message) {
			\printf(
				'<p class="lws-advent-calendar-setup__error" role="alert">%s<span>%s</span></p>',
				self::icon('alert'), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup
				\esc_html($message)
			);
		}
	}

	/** Closes a step with its buttons. */
	private function stepFoot(int $n)
	{
		echo '<div class="lws-advent-calendar-setup__foot">';
		if (1 === $n) {
			\printf(
				'<a class="lws-advent-calendar-setup__later" href="%s">%s</a>',
				\esc_url(self::calendarTabUrl()),
				\esc_html__('Not now', 'lws-advent-calendar')
			);
		} else {
			echo '<button type="button" class="button lws-advent-calendar-setup__prev">' . \esc_html__('Previous', 'lws-advent-calendar') . '</button>';
		}
		if (3 === $n) {
			echo '<button type="submit" class="button button-primary">' . \esc_html__('Create my calendar', 'lws-advent-calendar') . '</button>';
		} else {
			echo '<button type="button" class="button button-primary lws-advent-calendar-setup__next">' . \esc_html__('Next', 'lws-advent-calendar') . '</button>';
		}
		echo '</div></fieldset>';
	}

	/** A labelled row: $control is escaped markup. */
	private static function field(string $label, string $control, string $description = '', string $for = '')
	{
		echo '<div class="lws-advent-calendar-setup__field">';
		if ('' !== $for) {
			echo '<label class="lws-advent-calendar-setup__label" for="' . \esc_attr($for) . '">' . \esc_html($label) . '</label>';
		} else {
			echo '<span class="lws-advent-calendar-setup__label">' . \esc_html($label) . '</span>';
		}
		echo $control; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller
		if ('' !== $description) {
			echo '<p class="description">' . $description . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller
		}
		echo '</div>';
	}

	private function stepOne(array $input, string $message)
	{
		$this->stepHead(1, \__('Your calendar', 'lws-advent-calendar'), \__('When the boxes open and who can open them.', 'lws-advent-calendar'), $message);
		// A date sent back by an error may be no date at all.
		$dates = '' === PreviewDate::parse($input['first_date']) ? array('') : Setup::dates((string) $input['first_date'], \max(1, \min(Setup::MAX_BOXES, (int) $input['count'])));
		self::field(
			\__('First box opens on', 'lws-advent-calendar'),
			\sprintf('<input type="date" id="lws-advent-calendar-setup-first" name="first_date" value="%s" required>', \esc_attr($input['first_date'])),
			\esc_html__('One box opens each day from this date.', 'lws-advent-calendar'),
			'lws-advent-calendar-setup-first'
		);
		self::field(
			\__('Number of boxes', 'lws-advent-calendar'),
			\sprintf('<input type="number" id="lws-advent-calendar-setup-count" name="count" value="%d" min="1" max="%d" step="1" required>', (int) $input['count'], Setup::MAX_BOXES),
			'<span class="lws-advent-calendar-setup__last-box">' . \esc_html(\sprintf(
				/* translators: %s: date of the last box */
				\__('From 1 to 31. The last box opens on %s.', 'lws-advent-calendar'),
				self::day(\end($dates))
			)) . '</span>',
			'lws-advent-calendar-setup-count'
		);
		$modes = array(
			Settings::MODE_EMAIL => \__('Visitors give an e-mail address, no account needed.', 'lws-advent-calendar'),
			Settings::MODE_LOGIN => \__('Customers log in to their account.', 'lws-advent-calendar'),
		);
		$control = '';
		foreach ($modes as $value => $label) {
			$control .= \sprintf(
				'<label class="lws-advent-calendar-setup__option"><input type="radio" name="mode" value="%s"%s> <span>%s</span></label>',
				\esc_attr($value),
				\checked($input['mode'], $value, false),
				\esc_html($label)
			);
		}
		self::field(\__('Who opens the boxes', 'lws-advent-calendar'), '<div role="radiogroup" aria-label="' . \esc_attr__('Who opens the boxes', 'lws-advent-calendar') . '">' . $control . '</div>');
		$this->stepFoot(1);
	}

	private function stepTwo(array $input, bool $couponAllowed, string $message)
	{
		$this->stepHead(2, \__('Rewards', 'lws-advent-calendar'), \__('Fill every box at once. You can still change any day later, in the boxes list.', 'lws-advent-calendar'), $message);
		echo '<div class="lws-advent-calendar-setup__choices">';
		if ($couponAllowed) {
			\ob_start();
			$this->discountFields($input);
			$this->choice($input, 'coupon', \__('A discount every day', 'lws-advent-calendar'), \__('One WooCommerce coupon per box.', 'lws-advent-calendar'), (string) \ob_get_clean());
		}
		\ob_start();
		self::field(
			\__('Text in every box', 'lws-advent-calendar'),
			\sprintf('<textarea id="lws-advent-calendar-setup-text" name="text" rows="4">%s</textarea>', \esc_textarea($input['text'])),
			\esc_html__('Shown when a customer opens a box.', 'lws-advent-calendar'),
			'lws-advent-calendar-setup-text'
		);
		$this->choice($input, 'text', \__('The same text every day', 'lws-advent-calendar'), \__('Every box shows one message you write once.', 'lws-advent-calendar'), (string) \ob_get_clean());
		$this->choice($input, 'skip', \__('I will fill the boxes myself', 'lws-advent-calendar'), \__('The demo boxes stay. Replace each reward from the boxes list.', 'lws-advent-calendar'), '');
		echo '</div>';
		$this->stepFoot(2);
	}

	/** A reward card: its radio, title and description, and the fields that open when it is chosen ($more, escaped). */
	private function choice(array $input, string $value, string $title, string $description, string $more)
	{
		$id = 'lws-advent-calendar-setup-reward-' . $value;
		\printf(
			'<div class="lws-advent-calendar-setup__choice"><label class="lws-advent-calendar-setup__choice-title" for="%1$s"><input type="radio" id="%1$s" name="reward" value="%2$s"%3$s aria-describedby="%1$s-desc"> <span>%4$s</span></label><p class="lws-advent-calendar-setup__choice-desc" id="%1$s-desc">%5$s</p>%6$s</div>',
			\esc_attr($id),
			\esc_attr($value),
			\checked($input['reward'], $value, false),
			\esc_html($title),
			\esc_html($description),
			'' === $more ? '' : '<div class="lws-advent-calendar-setup__more">' . $more . '</div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller
		);
	}

	private function discountFields(array $input)
	{
		if (\function_exists('wc_coupons_enabled') && !\wc_coupons_enabled()) {
			\printf(
				'<p class="lws-advent-calendar-setup__warning">%s<span>%s</span></p>',
				self::icon('alert'), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup
				\esc_html__('Coupons are turned off in WooCommerce: customers cannot use these codes until you turn them on.', 'lws-advent-calendar')
			);
		}
		$types = array(
			'percent'    => \__('Percent off the cart', 'lws-advent-calendar'),
			'fixed_cart' => \__('Fixed amount off the cart', 'lws-advent-calendar'),
		);
		$options = '';
		foreach ($types as $value => $label) {
			$options .= \sprintf('<option value="%s"%s>%s</option>', \esc_attr($value), \selected($input['coupon_type'], $value, false), \esc_html($label));
		}
		self::field(
			\__('Discount', 'lws-advent-calendar'),
			\sprintf(
				'<span class="lws-advent-calendar-setup__inline"><input type="number" id="lws-advent-calendar-setup-amount" name="coupon_amount" value="%s" min="0" step="any"><select name="coupon_type" aria-label="%s">%s</select></span>',
				\esc_attr($input['coupon_amount']),
				\esc_attr__('Unit', 'lws-advent-calendar'),
				$options
			),
			'',
			'lws-advent-calendar-setup-amount'
		);
		$last = (string) $input['coupon_last_amount'];
		self::field(
			\__('Last box', 'lws-advent-calendar'),
			\sprintf(
				'<label class="lws-advent-calendar-setup__option"><input type="checkbox" name="last_bigger" value="1"%s> <span>%s</span></label><span class="lws-advent-calendar-setup__inline"><input type="number" name="coupon_last_amount" value="%s" min="0" step="any" aria-label="%s"><span class="lws-advent-calendar-setup__unit">%s</span></span>',
				\checked('' !== $last, true, false),
				\esc_html__('A bigger discount on the last box', 'lws-advent-calendar'),
				\esc_attr('' === $last ? '25' : $last),
				\esc_attr__('Discount of the last box', 'lws-advent-calendar'),
				\esc_html($types['fixed_cart' === $input['coupon_type'] ? 'fixed_cart' : 'percent'])
			)
		);
		self::field(
			\__('Coupons end on', 'lws-advent-calendar'),
			\sprintf('<input type="date" id="lws-advent-calendar-setup-end" name="coupon_end" value="%s">', \esc_attr($input['coupon_end'])),
			\sprintf(
				/* translators: %s: an example coupon code */
				\esc_html__('One end date for every coupon. Each box gets its own code, like %s, usable once per customer.', 'lws-advent-calendar'),
				'<code>ADVENT-1-K7QM</code>'
			),
			'lws-advent-calendar-setup-end'
		);
	}

	private function stepThree(array $input, string $message)
	{
		$this->stepHead(3, \__('Look and page', 'lws-advent-calendar'), \__('Choose how the calendar looks, then publish the page that shows it.', 'lws-advent-calendar'), $message);
		$link = self::themeLink();
		if ('' !== $link) {
			self::field(\__('Theme', 'lws-advent-calendar'), \sprintf(
				'<div class="lws-advent-calendar-setup__pro-on"><p>%s</p><a class="button" href="%s">%s</a></div>',
				\esc_html__('Your theme, colours and box openings are chosen in My Christmas Advent Calendar Pro.', 'lws-advent-calendar'),
				\esc_url($link),
				\esc_html__('Open My Christmas Advent Calendar Pro', 'lws-advent-calendar')
			));
		} else {
			$this->themeFields($input);
		}

		$pageId = Calendars::pageId(Calendars::DEFAULT_ID);
		$status = $pageId ? \get_post_status($pageId) : false;
		if ('publish' === $status) {
			/* translators: %s: page title */
			$pageText = \sprintf(\__('The page "%s" is published.', 'lws-advent-calendar'), \get_the_title($pageId));
		} elseif ($status && 'trash' !== $status) {
			/* translators: %s: page title */
			$pageText = \sprintf(\__('The page "%s" is a draft for now. Publishing it shows the calendar to your customers.', 'lws-advent-calendar'), \get_the_title($pageId));
		} else {
			$pageText = \__('A page showing the calendar is created and published.', 'lws-advent-calendar');
		}
		if (self::pagePublishable()) {
			$pageControl = \sprintf(
				'<label class="lws-advent-calendar-setup__option"><input type="checkbox" name="publish" value="1"%s> <span>%s</span></label>',
				\checked(!empty($input['publish']), true, false),
				\esc_html__('Publish the calendar page', 'lws-advent-calendar')
			);
		} else {
			$pageControl = '';
			if (!$status || 'trash' === $status) {
				$pageText = \__('No page shows the calendar yet.', 'lws-advent-calendar');
			}
			if ('publish' !== $status) {
				$pageText .= ' ' . \__('Publishing it needs an account allowed to publish pages.', 'lws-advent-calendar');
			}
		}
		self::field(\__('Calendar page', 'lws-advent-calendar'), $pageControl, \esc_html($pageText));
		self::field(
			\__('Shortcode', 'lws-advent-calendar'),
			\sprintf(
				'<span class="lws-advent-calendar-setup__shortcode"><code>[%s]</code><button type="button" class="button lws-advent-calendar-setup__copy" hidden>%s<span>%s</span></button></span>',
				\esc_html(Shortcode::TAG),
				self::icon('copy'),
				\esc_html__('Copy', 'lws-advent-calendar')
			),
			\esc_html__('Paste it on any other page to show the calendar there too.', 'lws-advent-calendar')
		);
		$this->stepFoot(3);
	}

	private function themeFields(array $input)
	{
		$themes = array(
			Look::TRADITION => array(\__('Christmas tradition', 'lws-advent-calendar'), \__('A red scene, doors that open, snow and confetti.', 'lws-advent-calendar')),
			Look::SITE      => array(\__("My site's style", 'lws-advent-calendar'), \__('Takes the fonts, colours and buttons of your theme.', 'lws-advent-calendar')),
		);
		$control = '<div class="lws-advent-calendar-setup__themes">';
		foreach ($themes as $value => $theme) {
			$control .= \sprintf(
				'<label class="lws-advent-calendar-setup__theme">%1$s<span class="lws-advent-calendar-setup__theme-name"><input type="radio" name="theme" value="%2$s"%3$s> <span>%4$s</span></span><span class="lws-advent-calendar-setup__theme-desc">%5$s</span></label>',
				self::thumb($value),
				\esc_attr($value),
				\checked($input['theme'], $value, false),
				\esc_html($theme[0]),
				\esc_html($theme[1])
			);
		}
		$control .= '</div>';

		$pro = array(
			'village' => \__('Night village', 'lws-advent-calendar'),
			'scandi'  => \__('Scandinavian workshop', 'lws-advent-calendar'),
			'candy'   => \__('Candy cane', 'lws-advent-calendar'),
		);
		$control .= \sprintf(
			'<div class="lws-advent-calendar-setup__pro"><div class="lws-advent-calendar-setup__pro-head"><span>%s</span><a href="%s" target="_blank" rel="noopener">%s</a></div><div class="lws-advent-calendar-setup__themes is-pro">',
			\esc_html__('Three more themes come with the Pro version.', 'lws-advent-calendar'),
			\esc_url(Admin::PRO_URL),
			\esc_html__('See the Pro themes', 'lws-advent-calendar')
		);
		foreach ($pro as $value => $name) {
			$control .= \sprintf(
				'<div class="lws-advent-calendar-setup__theme is-pro">%s<span class="lws-advent-calendar-setup__theme-name"><span>%s</span><span class="lws-advent-calendar-setup__tag">%s</span></span></div>',
				self::thumb($value),
				\esc_html($name),
				\esc_html__('Pro', 'lws-advent-calendar')
			);
		}
		$control .= '</div></div>';
		self::field(\__('Theme', 'lws-advent-calendar'), $control);

		self::field(
			\__('Door and button colour', 'lws-advent-calendar'),
			\sprintf(
				'<span class="lws-advent-calendar-setup__inline"><input type="color" id="lws-advent-calendar-setup-color" name="color" value="%1$s" data-default="%2$s"><button type="button" class="button-link lws-advent-calendar-setup__reset" hidden>%3$s</button></span>',
				\esc_attr('' === $input['color'] ? Look::LEAF : $input['color']),
				\esc_attr(Look::LEAF),
				\esc_html__('Reset', 'lws-advent-calendar')
			),
			\esc_html__('Colours two doors in three and the buttons. Applies to Christmas tradition only.', 'lws-advent-calendar'),
			'lws-advent-calendar-setup-color'
		);
	}

	/** @return string a few doors drawn in the colours of a theme, fixed markup */
	private static function thumb(string $theme): string
	{
		return '<span class="lws-advent-calendar-setup__thumb is-' . \esc_attr($theme) . '" aria-hidden="true">' . \str_repeat('<i></i>', 12) . '</span>';
	}

	/** @return string[] what was chosen at each step, keyed by step number */
	private static function summaries(array $input): array
	{
		$count = (int) $input['count'];
		/* translators: date format of a day without its year in the setup wizard, see https://www.php.net/manual/datetime.format.php */
		$first = self::day((string) $input['first_date'], \__('j F', 'lws-advent-calendar'));
		$one   = Settings::MODE_LOGIN === $input['mode']
			/* translators: 1: number of boxes, 2: date of the first box */
			? \__('%1$s boxes from %2$s, opened by logged-in customers', 'lws-advent-calendar')
			/* translators: 1: number of boxes, 2: date of the first box */
			: \__('%1$s boxes from %2$s, opened with an e-mail', 'lws-advent-calendar');

		if ('coupon' === $input['reward']) {
			$amount = self::amount($input, (string) $input['coupon_amount']);
			$two    = '' === (string) $input['coupon_last_amount']
				/* translators: %s: discount, e.g. 10 % */
				? \sprintf(\__('%s coupon', 'lws-advent-calendar'), $amount)
				/* translators: 1: discount, 2: discount of the last box */
				: \sprintf(\__('%1$s coupon, %2$s on the last box', 'lws-advent-calendar'), $amount, self::amount($input, (string) $input['coupon_last_amount']));
		} elseif ('text' === $input['reward']) {
			$two = \__('The same text every day', 'lws-advent-calendar');
		} else {
			$two = \__('Demo boxes kept', 'lws-advent-calendar');
		}

		$look = '' !== self::themeLink() ? \__('Pro theme', 'lws-advent-calendar') : (Look::TRADITION === $input['theme'] ? \__('Christmas tradition', 'lws-advent-calendar') : \__("My site's style", 'lws-advent-calendar'));
		$page = !empty($input['publish']) ? \__('page published', 'lws-advent-calendar') : \__('page not published', 'lws-advent-calendar');

		return array(
			1 => \sprintf($one, $count, $first),
			2 => $two,
			3 => $look . ', ' . $page,
		);
	}

	/** @return string a discount as the merchant reads it: 10 % or the amount with the shop currency */
	private static function amount(array $input, string $value): string
	{
		if ('fixed_cart' === $input['coupon_type'] && \function_exists('wc_price')) {
			return \html_entity_decode(\wp_strip_all_tags(\wc_price((float) \wc_format_decimal($value))), ENT_QUOTES, 'UTF-8');
		}
		return $value . ' %';
	}

	/** @return string a Y-m-d day in the site's language, '' when it is not a day */
	private static function day(string $ymd, string $format = ''): string
	{
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, \wp_timezone());
		if (!$date) {
			return '';
		}
		/* translators: date format of a day in the setup wizard, see https://www.php.net/manual/datetime.format.php */
		return (string) \wp_date('' === $format ? \__('j F Y', 'lws-advent-calendar') : $format, $date->getTimestamp());
	}

	private static function calendarTabUrl(): string
	{
		return \add_query_arg(array('page' => CODEFAERIES_ADVENT_CALENDAR_PAGE, 'tab' => 'boxes'), \admin_url('admin.php'));
	}

	private function endScreen(array $input, array $warnings)
	{
		foreach ($warnings as $warning) {
			echo '<div class="notice notice-warning"><p>' . \esc_html((string) $warning) . '</p></div>';
		}
		$boxes = Calendar::boxes(Calendars::DEFAULT_ID);
		$first = $boxes ? $boxes[0]->open_date : (string) $input['first_date'];
		$last  = $boxes ? $boxes[\count($boxes) - 1]->open_date : $first;

		echo '<div class="lws-advent-calendar-setup__panel is-done">';
		$this->rail($input, 0, 0, true);
		echo '<div class="lws-advent-calendar-setup__main"><div class="lws-advent-calendar-setup__end">';
		\printf(
			'<div class="lws-advent-calendar-setup__end-head"><span class="lws-advent-calendar-setup__ok" aria-hidden="true">%s</span><div><h2>%s</h2><p>%s</p></div></div>',
			self::icon('check'), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup
			\esc_html__('Your calendar is ready', 'lws-advent-calendar'),
			/* translators: %s: date of the first box */
			\esc_html(\sprintf(\__('Customers can open the first box on %s.', 'lws-advent-calendar'), self::day($first)))
		);

		$count = \count($boxes);
		if (\substr($first, 0, 7) === \substr($last, 0, 7) && $first !== $last) {
			/* translators: 1: number of boxes, 2: date of the first box, its month left out when the last box shares it, 3: date of the last box */
			$boxesText = \sprintf(\_n('%1$s box, from %2$s to %3$s', '%1$s boxes, from %2$s to %3$s', $count, 'lws-advent-calendar'), $count, self::day($first, 'j'), self::day($last));
		} else {
			/* translators: 1: number of boxes, 2: date of the first box, its month left out when the last box shares it, 3: date of the last box */
			$boxesText = \sprintf(\_n('%1$s box, from %2$s to %3$s', '%1$s boxes, from %2$s to %3$s', $count, 'lws-advent-calendar'), $count, self::day($first), self::day($last));
		}
		if ('coupon' === $input['reward']) {
			$amount = self::amount($input, (string) $input['coupon_amount']);
			$rewards = '' === (string) $input['coupon_last_amount']
				/* translators: %s: discount */
				? \sprintf(\__('A %s coupon in each box', 'lws-advent-calendar'), $amount)
				/* translators: 1: discount, 2: discount of the last box */
				: \sprintf(\__('A %1$s coupon in each box, %2$s in the last one', 'lws-advent-calendar'), $amount, self::amount($input, (string) $input['coupon_last_amount']));
		} elseif ('text' === $input['reward']) {
			$rewards = \__('The same text in each box', 'lws-advent-calendar');
		} else {
			$rewards = \__('The demo rewards, to replace from the boxes list', 'lws-advent-calendar');
		}
		$rows = array(
			\__('Boxes', 'lws-advent-calendar')     => \esc_html($boxesText),
			\__('Rewards', 'lws-advent-calendar')   => \esc_html($rewards),
			\__('Opened by', 'lws-advent-calendar') => \esc_html(Settings::MODE_LOGIN === Settings::get()['mode'] ? \__('Customers logged in to their account', 'lws-advent-calendar') : \__('Visitors with an e-mail address', 'lws-advent-calendar')),
		);
		if ('' === self::themeLink()) {
			$rows[\__('Look', 'lws-advent-calendar')] = \esc_html(Look::TRADITION === Look::get()['theme'] ? \__('Christmas tradition', 'lws-advent-calendar') : \__("My site's style", 'lws-advent-calendar'));
		}
		$pageId = Calendars::pageId(Calendars::DEFAULT_ID);
		$status = $pageId ? \get_post_status($pageId) : false;
		if ($status && 'trash' !== $status) {
			$rows[\__('Page', 'lws-advent-calendar')] = \sprintf(
				'publish' === $status
					/* translators: %s: link to the calendar page */
					? \esc_html__('%s, published', 'lws-advent-calendar')
					/* translators: %s: link to the calendar page */
					: \esc_html__('%s, not published', 'lws-advent-calendar'),
				\sprintf('<a href="%s">%s</a>', \esc_url((string) \get_edit_post_link($pageId)), \esc_html(\get_the_title($pageId)))
			);
		}
		echo '<ul class="lws-advent-calendar-setup__summary">';
		foreach ($rows as $label => $value) {
			echo '<li><span>' . \esc_html($label) . '</span><div>' . $value . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
		}
		echo '</ul>';

		if ('publish' === $status) {
			\printf(
				'<p class="lws-advent-calendar-setup__actions"><a class="button button-primary" href="%s" target="_blank" rel="noopener">%s%s</a></p>',
				\esc_url((string) \get_permalink($pageId)),
				\esc_html__('View the calendar', 'lws-advent-calendar'),
				self::icon('external') // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup
			);
		}
		$base = (new Admin())->previewBaseUrl(Calendars::DEFAULT_ID);
		if ('' !== $base) {
			self::field(
				\__('Preview on a date', 'lws-advent-calendar'),
				\sprintf(
					'<span class="lws-advent-calendar-setup__inline lws-advent-calendar-setup__preview" data-base="%1$s" data-preview-nonce="%2$s" data-arg="%3$s"><input type="date" id="lws-advent-calendar-setup-preview" value="%4$s"><a class="button" href="%5$s" target="_blank" rel="noopener">%6$s</a></span>',
					\esc_url($base),
					\esc_attr(\wp_create_nonce(Preview::NONCE)),
					\esc_attr(Preview::QUERY_ARG),
					\esc_attr($first),
					\esc_url(Preview::url($base, $first)),
					\esc_html__('Preview', 'lws-advent-calendar')
				),
				\esc_html__('See the calendar as a customer will on that day.', 'lws-advent-calendar'),
				'lws-advent-calendar-setup-preview'
			);
		}
		\printf(
			'<p class="lws-advent-calendar-setup__custom">%s <a href="%s">%s</a></p>',
			\esc_html__('Want a different reward on some days?', 'lws-advent-calendar'),
			\esc_url(self::calendarTabUrl()),
			\esc_html__('Customise each day in the boxes list', 'lws-advent-calendar')
		);
		echo '</div></div></div>';
	}

	private function alreadySetUp()
	{
		\printf(
			'<div class="lws-advent-calendar-setup__panel is-single"><div class="lws-advent-calendar-setup__main"><div class="lws-advent-calendar-setup__end-head"><span class="lws-advent-calendar-setup__ok" aria-hidden="true">%s</span><div><h2>%s</h2><p>%s</p></div></div><p><a class="button button-primary" href="%s">%s</a></p></div></div>',
			self::icon('check'), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup
			\esc_html__('Your calendar is already set up.', 'lws-advent-calendar'),
			\esc_html__('Your boxes are no longer the demo ones, so this assistant has nothing left to fill. Change the calendar from its tabs.', 'lws-advent-calendar'),
			\esc_url(self::calendarTabUrl()),
			\esc_html__('Go to the Calendar tab', 'lws-advent-calendar')
		);
	}

	/** @return string a fixed inline icon */
	private static function icon(string $name): string
	{
		$paths = array(
			'check'    => '<path d="M5 12l5 5 9-10"/>',
			'alert'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16.5v.5"/>',
			'copy'     => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a1 1 0 0 1 1-1h10"/>',
			'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
		);
		return '<svg class="lws-advent-calendar-setup__icon is-' . $name . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[$name] . '</svg>';
	}
}
