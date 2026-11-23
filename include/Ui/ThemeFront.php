<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\BoxState;
use CodeFaeries\AdventCalendar\Core\Contrast;
use CodeFaeries\AdventCalendar\Core\DoorLayers;
use CodeFaeries\AdventCalendar\Core\Look;
use CodeFaeries\AdventCalendar\Core\Settings;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The Tradition look: its scene around the calendar and its layered doors. */
class ThemeFront
{
	const STYLE  = 'codefaeries-advent-calendar-theme';
	const SCRIPT = 'codefaeries-advent-calendar-scene';

	const CLASSES = 'lwsp lwsp-theme-tradition lwsp-open-door lwsp-today-ribbon lwsp-has-snow';

	public function register()
	{
		\wp_register_style(self::STYLE, CODEFAERIES_ADVENT_CALENDAR_CSS . '/theme.css', array('codefaeries-advent-calendar'), CODEFAERIES_ADVENT_CALENDAR_VERSION);
		\wp_register_script(self::SCRIPT, CODEFAERIES_ADVENT_CALENDAR_JS . '/scene.js', array(), CODEFAERIES_ADVENT_CALENDAR_VERSION, true);
		\add_filter('do_shortcode_tag', array($this, 'calendar'), 10, 2);
		\add_filter('codefaeries_advent_calendar_door_content', array($this, 'door'), 10, 4);
		\add_filter('codefaeries_advent_calendar_door_class', array($this, 'doorClass'));
	}

	/** Read at render time: an add-on may hook the filter after this class registered. */
	private static function draws(): bool
	{
		if (Look::TRADITION !== Look::get()['theme']) {
			return false;
		}
		/**
		 * Whether the Free draws its Tradition scene: false leaves the calendar, its doors and its assets as they are.
		 * @param bool $draw
		 */
		return (bool) \apply_filters('codefaeries_advent_calendar_draw_scene', true);
	}

	public function calendar($output, $tag)
	{
		if (Shortcode::TAG !== $tag || '' === $output || !self::draws()) {
			return $output;
		}
		\wp_enqueue_style(self::STYLE);
		\wp_enqueue_script(self::SCRIPT);
		$color = Look::get()['color'];
		if ('' !== $color) {
			\wp_add_inline_style(self::STYLE, '.lwsp{--lwsp-leaf:' . $color . ';--lwsp-leaf-fg:' . Contrast::foregroundFor($color) . ';}');
		}
		return Scene::wrap(
			(string) $output,
			self::CLASSES,
			true,
			true,
			\__('The Christmas calendar', 'lws-advent-calendar'),
			\__('A surprise every day', 'lws-advent-calendar')
		);
	}

	/** The scene draws the doors: today's door does not take the theme's button classes. */
	public function doorClass($class)
	{
		return self::draws() ? 'lws-advent-calendar__door' : $class;
	}

	public function door($door, $box, $state, $userId)
	{
		if (!self::draws()) {
			return $door;
		}
		$state = (string) $state;
		return DoorLayers::compose((string) $door, array(
			'state'       => $state,
			'missed'      => BoxState::MISSED === $state,
			'gift'        => '',
			'icon'        => (int) $box->id,
			'todayLabel'  => \__('Today', 'lws-advent-calendar'),
			'openLabel'   => \__('Open today', 'lws-advent-calendar'),
			'missedLabel' => self::stillOpen($state, (int) $userId) ? \__('Still open', 'lws-advent-calendar') : \__('Missed', 'lws-advent-calendar'),
		));
	}

	/** Whether that viewer can still open a late box: the rule by which Shortcode::boxesHtml() writes data-openable. */
	private static function stillOpen(string $state, int $userId): bool
	{
		if (BoxState::MISSED !== $state) {
			return false;
		}
		$settings = Settings::get();
		return (0 !== $userId || Settings::MODE_EMAIL === $settings['mode']) && BoxState::canOpen($state, $settings['missed']);
	}
}
