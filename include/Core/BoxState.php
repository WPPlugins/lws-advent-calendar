<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** State of a calendar box for one customer at a given moment. */
class BoxState
{
	const LOCKED   = 'locked';
	const OPENABLE = 'openable';
	const OPENED   = 'opened';
	const MISSED   = 'missed';

	/**
	 * @param string $openDate Y-m-d day the box can be opened, in the site timezone.
	 * @param \DateTimeInterface $now Current moment, in any timezone.
	 * @param \DateTimeZone $siteTimezone Timezone the box dates are expressed in.
	 * @param bool $opened Whether the customer already opened that box.
	 * @return string One of the class constants.
	 */
	public static function of(string $openDate, \DateTimeInterface $now, \DateTimeZone $siteTimezone, bool $opened): string
	{
		if ($opened) {
			return self::OPENED;
		}
		$today = \DateTimeImmutable::createFromFormat('U', (string) $now->getTimestamp())
			->setTimezone($siteTimezone)
			->format('Y-m-d');
		if ($today === $openDate) {
			return self::OPENABLE;
		}
		// Y-m-d strings sort as their dates do.
		return $openDate < $today ? self::MISSED : self::LOCKED;
	}
}
