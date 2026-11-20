<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Who is opening: above 0 a user id, below 0 minus a participant id, 0 nobody. The only place that decides it. */
class Opener
{
	const COOKIE = 'codefaeries_advent_calendar_participant';

	/** @return string the key of the cookie signature, its own: the IP hash must never be a valid signature. */
	public static function signingKey(): string
	{
		return \wp_salt('auth') . '|participant-cookie';
	}

	/** @return int the logged in user id, else minus the participant id of a valid cookie, else 0. */
	public static function current(): int
	{
		$userId = (int) \get_current_user_id();
		if ($userId > 0) {
			return $userId;
		}
		return self::fromCookie();
	}

	/** @return int minus the participant id of a valid cookie, 0 without one, whoever is logged in. */
	public static function fromCookie(): int
	{
		if (!isset($_COOKIE[self::COOKIE]) || !\is_string($_COOKIE[self::COOKIE])) {
			return 0;
		}
		$value = \sanitize_text_field(\wp_unslash($_COOKIE[self::COOKIE]));
		$participantId = SignedId::verify($value, self::signingKey());
		return $participantId > 0 && Participants::find($participantId) ? -$participantId : 0;
	}

	/** Sets the cookie for 60 days and makes it visible to the rest of the running request. */
	public static function remember(int $participantId): void
	{
		if ($participantId <= 0) {
			return;
		}
		$value = SignedId::sign($participantId, self::signingKey());
		$_COOKIE[self::COOKIE] = $value;
		if (\headers_sent()) {
			return;
		}
		\setcookie(self::COOKIE, $value, array(
			'expires'  => \time() + 60 * DAY_IN_SECONDS,
			'path'     => COOKIEPATH,
			'domain'   => COOKIE_DOMAIN,
			'secure'   => \is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		));
	}

	/** Expires the cookie and removes it from the running request. */
	public static function forget(): void
	{
		unset($_COOKIE[self::COOKIE]);
		if (\headers_sent()) {
			return;
		}
		\setcookie(self::COOKIE, '', array(
			'expires'  => \time() - DAY_IN_SECONDS,
			'path'     => COOKIEPATH,
			'domain'   => COOKIE_DOMAIN,
			'secure'   => \is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		));
	}
}
