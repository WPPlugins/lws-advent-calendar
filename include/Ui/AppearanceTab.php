<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\Look;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The appearance tab of the admin page: the Tradition scene or the style of the site, and the main colour. */
class AppearanceTab
{
	const NONCE       = 'codefaeries_advent_calendar_look';
	const SAVE_ACTION = 'codefaeries_advent_calendar_save_look';
	const TAB         = 'appearance';

	public function register()
	{
		\add_action('admin_post_' . self::SAVE_ACTION, array($this, 'save'));
	}

	public function save()
	{
		if (!\current_user_can(Admin::CAPABILITY)) {
			\wp_die(\esc_html__('You are not allowed to change these settings.', 'lws-advent-calendar'), '', array('response' => 403));
		}
		\check_admin_referer(self::NONCE);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by check_admin_referer()
		$raw = isset($_POST['look']) && \is_array($_POST['look']) ? \map_deep(\wp_unslash($_POST['look']), 'sanitize_text_field') : array();
		\update_option(Look::OPTION, Look::sanitize($raw));

		\wp_safe_redirect(\add_query_arg(array('page' => CODEFAERIES_ADVENT_CALENDAR_PAGE, 'tab' => self::TAB, 'updated' => '1'), \admin_url('admin.php')));
		exit();
	}

	public function render()
	{
		$look = Look::get();
		$themes = array(
			Look::TRADITION => \__('Christmas tradition: a red scene with doors that open, snow and confetti.', 'lws-advent-calendar'),
			Look::SITE      => \__("My site's style: the calendar takes the fonts, colours and buttons of your theme.", 'lws-advent-calendar'),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display of a confirmation only
		if (isset($_GET['updated'])) {
			echo '<div class="notice notice-success inline"><p>' . \esc_html__('Appearance saved.', 'lws-advent-calendar') . '</p></div>';
		}

		echo '<form method="post" action="' . \esc_url(\admin_url('admin-post.php')) . '">';
		echo '<input type="hidden" name="action" value="' . \esc_attr(self::SAVE_ACTION) . '">';
		\wp_nonce_field(self::NONCE);

		echo '<fieldset class="lws-advent-calendar-settings__group"><legend>' . \esc_html__('Theme', 'lws-advent-calendar') . '</legend>';
		foreach ($themes as $value => $label) {
			\printf(
				'<p><label><input type="radio" name="look[theme]" value="%1$s"%2$s> %3$s</label></p>',
				\esc_attr($value),
				\checked($look['theme'], $value, false),
				\esc_html($label)
			);
		}
		echo '<p class="description">';
		\printf(
			'<a href="%s" target="_blank" rel="noopener">%s</a>',
			\esc_url('https://plugins.longwatchstudio.com/product/my-christmas-advent-calendar-pro/'),
			\esc_html__('My Christmas Advent Calendar Pro adds three more themes (Night village, Scandinavian workshop, Candy cane) and four more ways to open a box.', 'lws-advent-calendar')
		);
		echo '</p></fieldset>';

		echo '<fieldset class="lws-advent-calendar-settings__group"><legend>' . \esc_html__('Door and button colour', 'lws-advent-calendar') . '</legend><p>';
		\printf(
			'<input type="color" id="lws-advent-calendar-look-color" name="look[color]" value="%1$s" data-default="%2$s" aria-label="%3$s"> <a href="#" class="lws-advent-calendar-look-reset">%4$s</a>',
			\esc_attr('' === $look['color'] ? Look::LEAF : $look['color']),
			\esc_attr(Look::LEAF),
			\esc_attr__('Door and button colour', 'lws-advent-calendar'),
			\esc_html__('Reset', 'lws-advent-calendar')
		);
		echo '</p><p class="description">' . \esc_html__('Colours two doors in three and the buttons; the red scene stays. Applies to the Christmas tradition look only.', 'lws-advent-calendar') . '</p></fieldset>';

		\submit_button();
		echo '</form>';
	}
}
