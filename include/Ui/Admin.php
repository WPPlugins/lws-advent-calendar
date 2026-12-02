<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\Calendar;
use CodeFaeries\AdventCalendar\Core\Calendars;
use CodeFaeries\AdventCalendar\Core\Clock;
use CodeFaeries\AdventCalendar\Core\Setup;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Settings page, under the WooCommerce menu, built from WordPress admin components. */
class Admin
{
	const CAPABILITY = 'manage_woocommerce';

	/** Where the Free sends a merchant to the Pro. */
	const PRO_URL = 'https://plugins.longwatchstudio.com/product/my-christmas-advent-calendar-pro/';

	/** @var string page hook returned by add_submenu_page() */
	private $hook = '';

	public function register()
	{
		\add_action('admin_menu', array($this, 'menu'), 60);
		\add_action('admin_enqueue_scripts', array($this, 'scripts'));
		(new BoxEditor())->register();
		(new SettingsTab())->register();
		(new AppearanceTab())->register();
		(new SetupPage())->register();
	}

	public function menu()
	{
		$this->hook = (string) \add_submenu_page(
			'woocommerce',
			\__('My Christmas Advent Calendar', 'lws-advent-calendar'),
			\__('My Christmas Advent Calendar', 'lws-advent-calendar'),
			self::CAPABILITY,
			CODEFAERIES_ADVENT_CALENDAR_PAGE,
			array($this, 'page')
		);
	}

	public function scripts($hook)
	{
		if ('' === $this->hook || $hook !== $this->hook) {
			return;
		}
		// WooCommerce registers both handles on every admin page: its admin styles carry the selectWoo look.
		\wp_enqueue_style('codefaeries-advent-calendar-admin', CODEFAERIES_ADVENT_CALENDAR_CSS . '/admin.css', array('woocommerce_admin_styles'), CODEFAERIES_ADVENT_CALENDAR_VERSION);
		\wp_enqueue_script('codefaeries-advent-calendar-admin', CODEFAERIES_ADVENT_CALENDAR_JS . '/admin.js', array('jquery', 'selectWoo'), CODEFAERIES_ADVENT_CALENDAR_VERSION, true);
	}

	/** @return array id => array('title' => string, 'render' => callable printing the tab) */
	private function tabs(): array
	{
		/** Lets an add-on add, replace or remove settings tabs. */
		return (array) \apply_filters('codefaeries_advent_calendar_admin_tabs', array(
			'boxes' => array(
				'title'  => \__('Calendar', 'lws-advent-calendar'),
				'render' => array($this, 'boxesTab'),
			),
			SettingsTab::TAB => array(
				'title'  => \__('Settings', 'lws-advent-calendar'),
				'render' => array(new SettingsTab(), 'render'),
			),
			AppearanceTab::TAB => array(
				'title'  => \__('Appearance', 'lws-advent-calendar'),
				'render' => array(new AppearanceTab(), 'render'),
			),
			'pro'   => array(
				'title'  => \__('My Christmas Advent Calendar Pro', 'lws-advent-calendar'),
				'render' => array($this, 'proTab'),
			),
		));
	}

	/** @return int the calendar the page shows: the one the request names when it is available, calendar 1 otherwise. */
	public static function calendarId(): int
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, the box endpoints check their own request
		$id = Calendars::requested(isset($_GET['calendar']) ? \sanitize_text_field(\wp_unslash($_GET['calendar'])) : 0);
		return Calendars::isAvailable($id) ? $id : Calendars::DEFAULT_ID;
	}

	public function page()
	{
		$tabs = $this->tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab routing only
		$current = isset($_GET['tab']) ? \sanitize_key(\wp_unslash($_GET['tab'])) : '';
		if (!isset($tabs[$current])) {
			$current = (string) \key($tabs);
		}

		echo '<div class="wrap lws-advent-calendar-admin">';
		echo '<h1>' . \esc_html__('My Christmas Advent Calendar', 'lws-advent-calendar') . '</h1>';
		$calendarId = self::calendarId();
		/**
		 * Fires after the page title, so that the Pro can add its calendar picker.
		 *
		 * @param int $calendarId The calendar the page shows.
		 */
		\do_action('codefaeries_advent_calendar_admin_header', $calendarId);
		echo '<nav class="nav-tab-wrapper" aria-label="' . \esc_attr__('My Christmas Advent Calendar settings', 'lws-advent-calendar') . '">';
		foreach ($tabs as $id => $tab) {
			$query = array('page' => CODEFAERIES_ADVENT_CALENDAR_PAGE, 'tab' => $id);
			if (Calendars::DEFAULT_ID !== $calendarId) {
				$query['calendar'] = $calendarId;
			}
			\printf(
				'<a href="%s" class="nav-tab%s"%s>%s</a>',
				\esc_url(\add_query_arg($query, \admin_url('admin.php'))),
				$id === $current ? ' nav-tab-active' : '',
				$id === $current ? ' aria-current="page"' : '',
				\esc_html($tab['title'])
			);
		}
		echo '</nav>';
		if (isset($tabs[$current]['render']) && \is_callable($tabs[$current]['render'])) {
			\call_user_func($tabs[$current]['render']);
		}
		echo '</div>';
	}

	public function boxesTab()
	{
		$calendarId = self::calendarId();
		echo '<div class="notice notice-info inline"><p>' . $this->pageText($calendarId) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by pageText()
		if (Calendars::DEFAULT_ID === $calendarId && Setup::isAvailable()) {
			\printf(
				'<p><a class="button button-primary" href="%s">%s</a></p>',
				\esc_url(SetupPage::url()),
				\esc_html__('Set up my calendar', 'lws-advent-calendar')
			);
		}

		\printf(
			'<div class="lws-advent-calendar-boxes" data-calendar="%d" data-ajax-url="%s" data-nonce="%s" data-confirm="%s" data-error="%s" data-add-title="%s" data-edit-title="%s" data-search="%s" data-season-confirm="%s" data-coupon-edit="%s">',
			\absint($calendarId),
			\esc_url(\admin_url('admin-ajax.php')),
			\esc_attr(\wp_create_nonce(BoxEditor::NONCE)),
			\esc_attr__('Delete this box? Its openings are deleted with it.', 'lws-advent-calendar'),
			\esc_attr__('Something went wrong, please try again.', 'lws-advent-calendar'),
			\esc_attr__('Add a box', 'lws-advent-calendar'),
			\esc_attr__('Edit box', 'lws-advent-calendar'),
			\esc_attr__('Search a coupon by its code', 'lws-advent-calendar'),
			\esc_attr__('Start a new season? Every box moves one year later and every opening of this calendar is deleted: coupons won so far will be refused at checkout, and statistics and streaks start again. Coupons that end before their box opens are flagged in the list.', 'lws-advent-calendar'),
			\esc_url(\admin_url('post.php'))
		);

		echo '<div class="lws-advent-calendar-boxes__head"><div>';
		echo '<h2>' . \esc_html__('Boxes', 'lws-advent-calendar') . '</h2>';
		echo '<p>' . \esc_html__('Each customer can open each box once, on its opening date, and gets its reward. Add or delete boxes to change their number.', 'lws-advent-calendar') . '</p>';
		echo '</div><div class="lws-advent-calendar-boxes__tools">';
		$boxes = Calendar::boxes($calendarId);
		$this->previewControl($boxes, $calendarId);
		echo '<button type="button" class="button lws-advent-calendar-boxes__season" data-fingerprint="' . \esc_attr(Calendar::datesFingerprint($calendarId)) . '">' . \esc_html__('Move every date one year later', 'lws-advent-calendar') . '</button> ';
		echo '<button type="button" class="button lws-advent-calendar-boxes__add">' . \esc_html__('Add a box', 'lws-advent-calendar') . '</button></div></div>';

		echo '<table class="wp-list-table widefat fixed striped table-view-list lws-advent-calendar-boxes__table"><thead><tr>';
		echo '<th scope="col" class="column-primary">' . \esc_html__('Opening date', 'lws-advent-calendar') . '</th>';
		foreach (array(\__('Label', 'lws-advent-calendar'), \__('Reward', 'lws-advent-calendar'), \__('Status', 'lws-advent-calendar')) as $column) {
			echo '<th scope="col">' . \esc_html($column) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ($boxes as $box) {
			$this->boxRow($box);
		}
		if (!$boxes) {
			echo '<tr><td colspan="4">' . \esc_html__('No box yet: add one to show the calendar.', 'lws-advent-calendar') . '</td></tr>';
		}
		echo '</tbody></table>';

		$this->dialog();
		echo '</div>';
	}

	/**
	 * @return string where the calendar page can be seen by the admin: its address when published, its
	 *                preview link when a draft, '' when there is no page or it is in the trash.
	 */
	public function previewBaseUrl(int $calendarId = Calendars::DEFAULT_ID): string
	{
		$pageId = Calendars::pageId($calendarId);
		$page = $pageId ? \get_post($pageId) : null;
		if (!$page || 'trash' === $page->post_status) {
			return '';
		}
		if ('publish' === $page->post_status) {
			return (string) \get_permalink($pageId);
		}
		return (string) \get_preview_post_link($pageId);
	}

	/** Prints the date field and the link that shows the calendar page on that day; the advice when there is no page. */
	private function previewControl(array $boxes, int $calendarId)
	{
		$base = $this->previewBaseUrl($calendarId);
		if ('' === $base) {
			return;
		}
		$today = Clock::now()->setTimezone(\wp_timezone())->format('Y-m-d');
		$day = $today;
		foreach ($boxes as $box) {
			if ($box->open_date > $today) {
				$day = $box->open_date;
				break;
			}
		}
		\printf(
			'<div class="lws-advent-calendar-boxes__preview" data-base="%s" data-preview-nonce="%s" data-arg="%s"><label for="lws-advent-calendar-preview-date">%s</label> <input type="date" id="lws-advent-calendar-preview-date" value="%s"> <a class="button lws-advent-calendar-boxes__preview-link" href="%s" target="_blank" rel="noopener">%s</a></div>',
			\esc_url($base),
			\esc_attr(\wp_create_nonce(Preview::NONCE)),
			\esc_attr(Preview::QUERY_ARG),
			\esc_html__('Preview on', 'lws-advent-calendar'),
			\esc_attr($day),
			\esc_url(Preview::url($base, $day)),
			\esc_html__('Preview', 'lws-advent-calendar')
		);
	}

	private function boxRow($box)
	{
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $box->open_date, \wp_timezone());
		$day = $date ? \wp_date(\get_option('date_format'), $date->getTimestamp()) : $box->open_date;
		$isCoupon = 'coupon' === $box->reward_type;
		$code = $isCoupon ? Calendar::couponCode($box) : '';
		if ($isCoupon) {
			/* translators: %s: coupon code */
			$reward = '' === $code ? \__('Coupon deleted, choose another one', 'lws-advent-calendar') : \sprintf(\__('Coupon %s', 'lws-advent-calendar'), $code);
		} else {
			$reward = \wp_trim_words(\wp_strip_all_tags($box->reward_content), 12);
		}
		$isDemo = Calendar::isDemoBox((int) $box->id);
		if ($isDemo) {
			$status = array('demo', \__('Demo reward, to replace', 'lws-advent-calendar'));
		} elseif ($isCoupon && '' === $code) {
			$status = array('expired', \__('Coupon deleted', 'lws-advent-calendar'));
		} elseif ($isCoupon && Calendar::couponEndsBeforeOpening($box)) {
			$status = array('expired', \__('Coupon ends before this box opens', 'lws-advent-calendar'));
		} else {
			$status = array('ready', \__('Ready', 'lws-advent-calendar'));
		}

		// Raw fields fill the edit dialog; a deleted coupon is left out so that another one must be chosen.
		$fields = array(
			'id'           => (int) $box->id,
			'open_date'    => $box->open_date,
			'label'        => $box->label,
			'reward_type'  => $box->reward_type,
			'reward_text'  => $isCoupon ? '' : $box->reward_content,
			'coupon_id'    => '' === $code ? '' : $box->reward_content,
			'coupon_code'  => $code,
			'reward_note'  => $isCoupon ? (string) $box->reward_note : '',
		);

		\printf(
			'<tr data-box="%1$s"><td class="has-row-actions column-primary"><strong><button type="button" class="button-link row-title lws-advent-calendar-boxes__edit">%2$s</button></strong>'
			. '<div class="row-actions"><span class="edit"><button type="button" class="button-link lws-advent-calendar-boxes__edit" aria-label="%3$s">%4$s</button> | </span>'
			. '<span class="delete"><button type="button" class="button-link button-link-delete lws-advent-calendar-boxes__delete" aria-label="%5$s">%6$s</button></span></div>'
			// Below 783px WordPress folds the other cells; core's common.js unfolds the row with this button.
			. '<button type="button" class="toggle-row"><span class="screen-reader-text">%11$s</span></button></td>'
			. '<td data-colname="%12$s">%7$s</td><td data-colname="%13$s">%8$s</td>'
			. '<td data-colname="%14$s"><span class="lws-advent-calendar-status lws-advent-calendar-status--%9$s">%10$s</span></td></tr>',
			\esc_attr(\wp_json_encode($fields)),
			\esc_html($day),
			/* translators: %s: opening date of the box */
			\esc_attr(\sprintf(\__('Edit the box of %s', 'lws-advent-calendar'), $day)),
			\esc_html__('Edit', 'lws-advent-calendar'),
			/* translators: %s: opening date of the box */
			\esc_attr(\sprintf(\__('Delete the box of %s', 'lws-advent-calendar'), $day)),
			\esc_html__('Delete', 'lws-advent-calendar'),
			\esc_html($box->label),
			\esc_html($reward),
			\esc_attr($status[0]),
			\esc_html($status[1]),
			\esc_html__('Show more details', 'lws-advent-calendar'),
			\esc_attr__('Label', 'lws-advent-calendar'),
			\esc_attr__('Reward', 'lws-advent-calendar'),
			\esc_attr__('Status', 'lws-advent-calendar')
		);
	}

	private function dialog()
	{
		$id = 'lws-advent-calendar-box-';
		?>
		<dialog class="lws-advent-calendar-dialog" aria-labelledby="<?php echo \esc_attr($id); ?>title">
			<form class="lws-advent-calendar-box-form" method="post">
				<div class="lws-advent-calendar-dialog__header">
					<h2 id="<?php echo \esc_attr($id); ?>title"></h2>
					<button type="button" class="lws-advent-calendar-dialog__close" aria-label="<?php \esc_attr_e('Close', 'lws-advent-calendar'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
				</div>
				<div class="lws-advent-calendar-dialog__body">
					<input type="hidden" name="id" value="0">

					<label for="<?php echo \esc_attr($id); ?>date"><?php \esc_html_e('Opening date', 'lws-advent-calendar'); ?></label>
					<div><input id="<?php echo \esc_attr($id); ?>date" type="date" name="open_date" required></div>

					<label for="<?php echo \esc_attr($id); ?>label"><?php \esc_html_e('Label', 'lws-advent-calendar'); ?></label>
					<div>
						<input id="<?php echo \esc_attr($id); ?>label" type="text" name="label" maxlength="255" aria-describedby="<?php echo \esc_attr($id); ?>label-help">
						<p class="description" id="<?php echo \esc_attr($id); ?>label-help"><?php \esc_html_e('Shown on the box door.', 'lws-advent-calendar'); ?></p>
					</div>

					<span class="lws-advent-calendar-dialog__label" aria-hidden="true"><?php \esc_html_e('Reward', 'lws-advent-calendar'); ?></span>
					<fieldset>
						<legend class="screen-reader-text"><?php \esc_html_e('Reward', 'lws-advent-calendar'); ?></legend>
						<label><input type="radio" name="reward_type" value="text" checked> <?php \esc_html_e('Text', 'lws-advent-calendar'); ?></label>
						<label><input type="radio" name="reward_type" value="new_coupon"> <?php \esc_html_e('New coupon', 'lws-advent-calendar'); ?></label>
						<label><input type="radio" name="reward_type" value="coupon"> <?php \esc_html_e('Existing WooCommerce coupon', 'lws-advent-calendar'); ?></label>
					</fieldset>

					<label class="lws-advent-calendar-reward-text" for="<?php echo \esc_attr($id); ?>text"><?php \esc_html_e('Reward text', 'lws-advent-calendar'); ?></label>
					<div class="lws-advent-calendar-reward-text"><textarea id="<?php echo \esc_attr($id); ?>text" name="reward_text" rows="4" aria-describedby="<?php echo \esc_attr($id); ?>text-help"></textarea>
							<p class="description" id="<?php echo \esc_attr($id); ?>text-help"><?php \esc_html_e('Shortcodes run in the reward. A YouTube or Vimeo address alone on its line shows the video.', 'lws-advent-calendar'); ?></p>
						</div>

					<label class="lws-advent-calendar-reward-new-coupon" for="<?php echo \esc_attr($id); ?>amount"><?php \esc_html_e('Discount', 'lws-advent-calendar'); ?></label>
					<div class="lws-advent-calendar-reward-new-coupon lws-advent-calendar-discount">
						<input id="<?php echo \esc_attr($id); ?>amount" type="number" name="coupon_amount" min="0" step="any">
						<select name="coupon_type" aria-label="<?php \esc_attr_e('Unit', 'lws-advent-calendar'); ?>">
							<option value="percent"><?php \esc_html_e('% off the cart', 'lws-advent-calendar'); ?></option>
							<option value="fixed_cart"><?php \esc_html_e('Fixed amount off the cart', 'lws-advent-calendar'); ?></option>
						</select>
					</div>

					<label class="lws-advent-calendar-reward-new-coupon" for="<?php echo \esc_attr($id); ?>end"><?php \esc_html_e('Ends on', 'lws-advent-calendar'); ?></label>
					<div class="lws-advent-calendar-reward-new-coupon">
						<input id="<?php echo \esc_attr($id); ?>end" type="date" name="coupon_end" aria-describedby="<?php echo \esc_attr($id); ?>end-help">
						<p class="description" id="<?php echo \esc_attr($id); ?>end-help"><?php \esc_html_e('Leave empty for no end date.', 'lws-advent-calendar'); ?></p>
					</div>

					<label class="lws-advent-calendar-reward-new-coupon" for="<?php echo \esc_attr($id); ?>code"><?php \esc_html_e('Coupon code', 'lws-advent-calendar'); ?></label>
					<div class="lws-advent-calendar-reward-new-coupon"><input id="<?php echo \esc_attr($id); ?>code" type="text" name="coupon_code" maxlength="64"></div>

					<label class="lws-advent-calendar-reward-coupon" for="<?php echo \esc_attr($id); ?>coupon"><?php \esc_html_e('Coupon', 'lws-advent-calendar'); ?></label>
					<div class="lws-advent-calendar-reward-coupon">
						<div class="lws-advent-calendar-coupon-picker"><select id="<?php echo \esc_attr($id); ?>coupon" name="reward_coupon" aria-describedby="<?php echo \esc_attr($id); ?>coupon-help"></select></div>
						<p class="description" id="<?php echo \esc_attr($id); ?>coupon-help">
							<?php \esc_html_e('Its amount, validity and usage limits stay set in WooCommerce.', 'lws-advent-calendar'); ?>
							<a href="<?php echo \esc_url(\admin_url('edit.php?post_type=shop_coupon')); ?>"><?php \esc_html_e('Manage coupons', 'lws-advent-calendar'); ?></a>
						</p>
						<p class="description"><a class="lws-advent-calendar-coupon-edit" href="#" target="_blank" rel="noopener" hidden><?php \esc_html_e('Edit in WooCommerce', 'lws-advent-calendar'); ?></a></p>
					</div>

					<label class="lws-advent-calendar-reward-note" for="<?php echo \esc_attr($id); ?>note"><?php \esc_html_e('Text shown with the coupon', 'lws-advent-calendar'); ?></label>
					<div class="lws-advent-calendar-reward-note"><textarea id="<?php echo \esc_attr($id); ?>note" name="reward_note" rows="3" aria-describedby="<?php echo \esc_attr($id); ?>note-help"></textarea>
						<p class="description" id="<?php echo \esc_attr($id); ?>note-help"><?php \esc_html_e('Optional. Shown under the discount when the box is opened, for instance to explain how to use the coupon.', 'lws-advent-calendar'); ?></p>
					</div>

					<div class="notice notice-error inline lws-advent-calendar-dialog__error" role="alert" hidden><p></p></div>
				</div>
				<div class="lws-advent-calendar-dialog__footer">
					<button type="button" class="button lws-advent-calendar-dialog__cancel"><?php \esc_html_e('Cancel', 'lws-advent-calendar'); ?></button>
					<button type="submit" class="button button-primary"><?php \esc_html_e('Save box', 'lws-advent-calendar'); ?></button>
				</div>
			</form>
		</dialog>
		<?php
	}

	public function proTab()
	{
		$features = array(
			\__('Offer a product in a box, through an existing 100% coupon on that product.', 'lws-advent-calendar'),
			\__('Show customers their streak of consecutive days.', 'lws-advent-calendar'),
			\__('Statistics: unique customers, openings, average, longest and shortest streaks.', 'lws-advent-calendar'),
			\__('Colour, background image and text of each box, for each state.', 'lws-advent-calendar'),
			\__('Boxes shown in shuffled order, fixed once shuffled.', 'lws-advent-calendar'),
			\__('More opening effects.', 'lws-advent-calendar'),
			\__('Several calendars prepared in advance, with New Year, Valentine\'s Day, Easter and Halloween templates.', 'lws-advent-calendar'),
		);

		echo '<div class="card"><h2 class="title">' . \esc_html__('What My Christmas Advent Calendar Pro adds', 'lws-advent-calendar') . '</h2>';
		echo '<ul class="ul-disc"><li>' . \implode('</li><li>', \array_map('esc_html', $features)) . '</li></ul>';
		\printf(
			'<p><a class="button button-primary" href="%s" target="_blank" rel="noopener">%s</a></p></div>',
			\esc_url(self::PRO_URL),
			\esc_html__('My Christmas Advent Calendar Pro on Long Watch Studio', 'lws-advent-calendar')
		);
	}

	/** @return string escaped HTML */
	private function pageText(int $calendarId): string
	{
		$pageId = Calendars::pageId($calendarId);
		$page = $pageId ? \get_post($pageId) : null;
		$shortcode = '<code>[' . Shortcode::TAG . (Calendars::DEFAULT_ID === $calendarId ? '' : ' id="' . $calendarId . '"') . ']</code>';

		if ($page && 'trash' !== $page->post_status) {
			return \sprintf(
				/* translators: 1: page title, 2: page status, 3: shortcode */
				\esc_html__('The calendar is shown on the page %1$s (%2$s). You can also place the shortcode %3$s on any page.', 'lws-advent-calendar'),
				\sprintf('<a href="%s">%s</a>', \esc_url(\get_edit_post_link($pageId)), \esc_html(\get_the_title($page))),
				\esc_html(self::statusLabel($page->post_status)),
				$shortcode
			);
		}
		return \sprintf(
			/* translators: %s: shortcode */
			\esc_html__('Place the shortcode %s on a page to show the calendar.', 'lws-advent-calendar'),
			$shortcode
		);
	}

	/** @return string the label of a post status, or its slug when no plugin registers it any more. */
	public static function statusLabel(string $status): string
	{
		$object = \get_post_status_object($status);
		return $object ? (string) $object->label : $status;
	}
}
