<?php
namespace CodeFaeries\AdventCalendar\Ui;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The themed scene around the calendar: its wrapper, snow and heading. */
class Scene
{
	/** @param string $extra HTML beside the heading, such as a countdown. */
	public static function wrap(string $calendar, string $classes, bool $confetti, bool $snow, string $title, string $subtitle, string $extra = ''): string
	{
		return \sprintf('<div class="%s" data-lwsp-confetti="%d">', \esc_attr($classes), $confetti ? 1 : 0)
			. ($snow ? '<div class="lwsp-snow" aria-hidden="true"></div>' : '')
			. \sprintf(
				'<div class="lwsp-head"><div><p class="lwsp-title">%s</p><p class="lwsp-sub">%s</p></div>%s</div>',
				\esc_html($title),
				\esc_html($subtitle),
				$extra
			)
			. $calendar
			. '</div>';
	}
}
