<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** When the next box opens. */
class NextBox
{
	/**
	 * @param string[] $boxDates open_date of the boxes, Y-m-d.
	 * @return int Unix time of midnight, in the site timezone, of the earliest date strictly after today; 0 when there is none.
	 */
	public static function timestamp(array $boxDates, \DateTimeInterface $now, \DateTimeZone $siteTimezone): int
	{
		$today = (new \DateTimeImmutable('@' . $now->getTimestamp()))->setTimezone($siteTimezone)->format('Y-m-d');
		$later = \array_filter($boxDates, function ($date) use ($today) {
			return (string) $date > $today;
		});
		if (!$later) {
			return 0;
		}
		return (new \DateTimeImmutable(\min($later) . ' 00:00:00', $siteTimezone))->getTimestamp();
	}
}
