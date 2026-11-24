<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Merchant settings of the calendar, stored in one option. */
class Settings
{
	const OPTION = 'codefaeries_advent_calendar_settings';

	const MODE_LOGIN = 'login';
	const MODE_EMAIL = 'email';

	const MISSED_LOCKED = 'locked';
	const MISSED_OPEN   = 'open';

	/** English source of the message a new install stores; Updater translates it with __() at that moment. */
	const DEFAULT_LOCKED_MESSAGE = 'Come back on {date}.';
	const LOCKED_MESSAGE_MAX     = 255;

	/** @return array{mode: string, missed: string, locked_message: string} */
	public static function get(): array
	{
		$stored = \get_option(self::OPTION, array());
		return self::sanitize(\is_array($stored) ? $stored : array());
	}

	/**
	 * @param array $raw Unsanitised values, already unslashed.
	 * @return array{mode: string, missed: string, locked_message: string} Any unknown value falls back to login, locked and no message.
	 */
	public static function sanitize(array $raw): array
	{
		$mode = isset($raw['mode']) && \is_string($raw['mode']) ? $raw['mode'] : '';
		$missed = isset($raw['missed']) && \is_string($raw['missed']) ? $raw['missed'] : '';
		$message = isset($raw['locked_message']) && \is_string($raw['locked_message']) ? \mb_substr(\sanitize_text_field($raw['locked_message']), 0, self::LOCKED_MESSAGE_MAX) : '';
		return array(
			'mode'           => self::MODE_EMAIL === $mode ? self::MODE_EMAIL : self::MODE_LOGIN,
			'missed'         => self::MISSED_OPEN === $missed ? self::MISSED_OPEN : self::MISSED_LOCKED,
			'locked_message' => $message,
		);
	}
}
