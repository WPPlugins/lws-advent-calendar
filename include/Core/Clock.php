<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The moment the calendar reasons about: the real one, or noon of a previewed day. */
class Clock
{
	/** @var string */
	private static $fixedDay = '';

	public static function now(): \DateTimeImmutable
	{
		if (self::$fixedDay === '') {
			return new \DateTimeImmutable('now');
		}
		$timezone = \function_exists('wp_timezone') ? \wp_timezone() : new \DateTimeZone('UTC');
		return new \DateTimeImmutable(self::$fixedDay . ' 12:00:00', $timezone);
	}

	/** @param string $ymd A PreviewDate::parse value; '' clears. */
	public static function fix(string $ymd): void
	{
		self::$fixedDay = $ymd;
	}

	public static function fixedDay(): string
	{
		return self::$fixedDay;
	}
}
