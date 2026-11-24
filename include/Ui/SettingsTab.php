<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\Settings;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The settings tab of the admin page: how customers open boxes, and what happens to late boxes. */
class SettingsTab
{
	const NONCE       = 'codefaeries_advent_calendar_settings';
	const SAVE_ACTION = 'codefaeries_advent_calendar_save_settings';
	const TAB         = 'settings';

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
		$raw = isset($_POST['settings']) && \is_array($_POST['settings']) ? \map_deep(\wp_unslash($_POST['settings']), 'sanitize_text_field') : array();
		\update_option(Settings::OPTION, Settings::sanitize($raw));

		\wp_safe_redirect(\add_query_arg(array('page' => CODEFAERIES_ADVENT_CALENDAR_PAGE, 'tab' => self::TAB, 'updated' => '1'), \admin_url('admin.php')));
		exit();
	}

	public function render()
	{
		$settings = Settings::get();
		$modes = array(
			Settings::MODE_LOGIN => \__('Customers must be logged in to open boxes.', 'lws-advent-calendar'),
			Settings::MODE_EMAIL => \__('Visitors open boxes by giving an e-mail address, no account needed.', 'lws-advent-calendar'),
		);
		$policies = array(
			Settings::MISSED_LOCKED => \__('A box that was not opened on its day is closed for good.', 'lws-advent-calendar'),
			Settings::MISSED_OPEN   => \__('A box that was not opened on its day can still be opened later.', 'lws-advent-calendar'),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display of a confirmation only
		if (isset($_GET['updated'])) {
			echo '<div class="notice notice-success inline"><p>' . \esc_html__('Settings saved.', 'lws-advent-calendar') . '</p></div>';
		}

		echo '<form method="post" action="' . \esc_url(\admin_url('admin-post.php')) . '">';
		echo '<input type="hidden" name="action" value="' . \esc_attr(self::SAVE_ACTION) . '">';
		\wp_nonce_field(self::NONCE);

		$this->radios(\__('Who can open boxes', 'lws-advent-calendar'), 'mode', $modes, $settings['mode']);
		$this->radios(\__('Late boxes', 'lws-advent-calendar'), 'missed', $policies, $settings['missed']);

		echo '<p class="lws-advent-calendar-settings__group"><label for="lws-advent-calendar-locked-message"><strong>' . \esc_html__('Message on a locked box', 'lws-advent-calendar') . '</strong></label><br>';
		\printf(
			'<input type="text" id="lws-advent-calendar-locked-message" class="regular-text" name="settings[locked_message]" value="%s" maxlength="%d" aria-describedby="lws-advent-calendar-locked-message-help"></p>',
			\esc_attr($settings['locked_message']),
			(int) Settings::LOCKED_MESSAGE_MAX
		);
		echo '<p class="description" id="lws-advent-calendar-locked-message-help">' . \esc_html__("{date} is replaced by the box's opening date. Leave empty for no message.", 'lws-advent-calendar') . '</p>';

		\submit_button();
		echo '</form>';
	}

	/** @param array $choices value => label */
	private function radios(string $legend, string $name, array $choices, string $current)
	{
		echo '<fieldset class="lws-advent-calendar-settings__group"><legend>' . \esc_html($legend) . '</legend>';
		foreach ($choices as $value => $label) {
			\printf(
				'<p><label><input type="radio" name="settings[%1$s]" value="%2$s"%3$s> %4$s</label></p>',
				\esc_attr($name),
				\esc_attr($value),
				\checked($current, $value, false),
				\esc_html($label)
			);
		}
		echo '</fieldset>';
	}
}
