<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Moves a box date to the next season. */
class YearShift
{
	/** @param string $ymd Y-m-d
	 *  @return string the same day one year later; February 29 falls back to February 28. */
	public static function date(string $ymd): string
	{
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
		if (!$date) {
			return $ymd;
		}
		$year = (int) $date->format('Y') + 1;
		$month = (int) $date->format('n');
		$day = (int) $date->format('j');
		if (2 === $month && 29 === $day) {
			$day = 28;
		}
		return \sprintf('%04d-%02d-%02d', $year, $month, $day);
	}
}
