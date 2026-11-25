<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\Calendars;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The Advent Calendar block: the editor shows a placeholder, the page shows what the shortcode shows. */
class Block
{
	const NAME = 'lws-advent-calendar/calendar';
	const SCRIPT = 'codefaeries-advent-calendar-block';

	public function register()
	{
		// A script handle in block.json is not registered by WordPress, which only registers file: paths.
		\wp_register_script(
			self::SCRIPT,
			CODEFAERIES_ADVENT_CALENDAR_JS . '/block.js',
			array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n'),
			CODEFAERIES_ADVENT_CALENDAR_VERSION,
			true
		);
		\wp_set_script_translations(self::SCRIPT, CODEFAERIES_ADVENT_CALENDAR_DOMAIN);
		\add_action('enqueue_block_editor_assets', array($this, 'addSettingsUrl'));

		\register_block_type(
			CODEFAERIES_ADVENT_CALENDAR_PATH . '/blocks/calendar',
			array('render_callback' => array($this, 'render'))
		);
	}

	/** Tells the editor script where the settings are, to whoever manages the plugin only. */
	public function addSettingsUrl()
	{
		$settingsUrl = \current_user_can(Admin::CAPABILITY)
			? \admin_url('admin.php?page=' . CODEFAERIES_ADVENT_CALENDAR_PAGE)
			: '';
		\wp_add_inline_script(
			self::SCRIPT,
			'window.codefaeriesAdventCalendarBlock = ' . \wp_json_encode(array('settingsUrl' => $settingsUrl, 'calendars' => $this->calendarChoices())) . ';',
			'before'
		);
	}

	/** @param array $attributes the block attributes: calendar, the calendar to show, 1 when none. */
	/** @return array[] id and title of each calendar the shop serves, for the editor's choice. */
	private function calendarChoices(): array
	{
		$choices = array();
		foreach (Calendars::all() as $calendar) {
			if (Calendars::isAvailable((int) $calendar->id)) {
				$choices[] = array('id' => (int) $calendar->id, 'title' => (string) $calendar->title);
			}
		}
		return $choices;
	}

	/** @param array $attributes the block attributes: calendar, the calendar to show, 1 when none. */
	public function render($attributes = array()): string
	{
		$calendarId = Calendars::requested(isset($attributes['calendar']) ? $attributes['calendar'] : 0);
		$id = Calendars::DEFAULT_ID === $calendarId ? '' : ' id="' . $calendarId . '"';
		// Through do_shortcode, so the do_shortcode_tag filters (the Pro's scene) apply as they do to the shortcode.
		return (string) \do_shortcode('[' . Shortcode::TAG . $id . ']');
	}
}
