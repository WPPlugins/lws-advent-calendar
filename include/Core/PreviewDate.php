<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Validation of the day an admin previews the calendar on. */
class PreviewDate
{
	/**
	 * @param mixed $raw Untrusted value.
	 * @return string The value when it is a real Y-m-d day, '' otherwise.
	 */
	public static function parse($raw): string
	{
		if (!\is_string($raw)) {
			return '';
		}
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw, new \DateTimeZone('UTC'));
		return $date !== false && $date->format('Y-m-d') === $raw ? $raw : '';
	}
}
