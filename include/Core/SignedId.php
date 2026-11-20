<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** An integer id carried with an HMAC so that a client cannot change it. Pure PHP, no WordPress function. */
class SignedId
{
	/** @return string "<id>.<hex hmac-sha256>" */
	public static function sign(int $id, string $key): string
	{
		return $id . '.' . \hash_hmac('sha256', (string) $id, $key);
	}

	/** @return int the id, 0 on anything that is not exactly what sign() produced with this key. */
	public static function verify(string $value, string $key): int
	{
		if (!\preg_match('/\A([1-9][0-9]{0,17})\.([0-9a-f]{64})\z/', $value, $parts)) {
			return 0;
		}
		$expected = \hash_hmac('sha256', $parts[1], $key);
		return \hash_equals($expected, $parts[2]) ? (int) $parts[1] : 0;
	}
}
