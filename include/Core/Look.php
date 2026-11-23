<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** How the calendar looks: the site's own styling or the Tradition theme, with an optional main colour. */
class Look
{
	const OPTION = 'codefaeries_advent_calendar_look';

	const TRADITION = 'tradition';
	const SITE      = 'site';

	/** The Tradition main colour: stored as '' so it follows the theme. */
	const LEAF = '#8e1626';

	/** @return array{theme: string, color: string} */
	public static function get(): array
	{
		$stored = \get_option(self::OPTION, array());
		return self::sanitize(\is_array($stored) ? $stored : array());
	}

	/**
	 * @param array $raw Unsanitised values, already unslashed.
	 * @return array{theme: string, color: string} An unknown theme falls back to site; an invalid or default colour to ''.
	 */
	public static function sanitize(array $raw): array
	{
		$theme = isset($raw['theme']) && \is_string($raw['theme']) ? $raw['theme'] : '';
		$color = isset($raw['color']) && \is_string($raw['color']) ? \strtolower(\trim($raw['color'])) : '';
		if (!\preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/', $color) || self::LEAF === $color) {
			$color = '';
		}
		return array(
			'theme' => self::TRADITION === $theme ? self::TRADITION : self::SITE,
			'color' => $color,
		);
	}
}
