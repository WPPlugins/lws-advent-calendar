<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Fixed-window counters kept in transients, keyed by a bucket and a hash of the visitor's address. */
class RateLimit
{
	/** @return string a keyed hash of the request address; the clear address is never stored or logged. */
	public static function ipHash(): string
	{
		$address = isset($_SERVER['REMOTE_ADDR']) && \is_string($_SERVER['REMOTE_ADDR'])
			? \sanitize_text_field(\wp_unslash($_SERVER['REMOTE_ADDR']))
			: '';
		return self::hashAddress($address);
	}

	/** @return string the keyed hash of an address, with a key of its own apart from the cookie signature's. */
	public static function hashAddress(string $address): string
	{
		return \hash_hmac('sha256', $address, \wp_salt('auth') . '|ip-address');
	}

	/** @return int[] the attempts allowed and the window in seconds of a bucket, the spec's numbers unless filtered. */
	public static function limitOf(string $bucket): array
	{
		$defaults = array('identify' => array(10, 3600), 'open' => array(60, 600));
		/** Filters the abuse limits: a map of bucket ('identify', 'open') to array(attempts, seconds). */
		$limits = \apply_filters('codefaeries_advent_calendar_rate_limits', $defaults);
		$limit = \is_array($limits) && isset($limits[$bucket]) && \is_array($limits[$bucket]) ? \array_values($limits[$bucket]) : $defaults[$bucket];
		if (2 !== \count($limit) || !\is_numeric($limit[0]) || !\is_numeric($limit[1])) {
			$limit = $defaults[$bucket];
		}
		return array(\max(1, (int) $limit[0]), \max(1, (int) $limit[1]));
	}

	/** @return string the name of the transient that counts the attempts of a key in a bucket. */
	public static function transient(string $bucket, string $key): string
	{
		return 'codefaeries_advent_calendar_rl_' . \md5($bucket . '|' . $key);
	}

	/** Counts this attempt, refused ones included, then says whether it stays within the limit.
	 *  @return bool false once more than $max attempts were counted in the window of $seconds that the first one opened. */
	public static function allow(string $bucket, string $key, int $max, int $seconds): bool
	{
		$name = self::transient($bucket, $key);
		$now = \time();
		$entry = \get_transient($name);
		if (!\is_array($entry) || !isset($entry['count'], $entry['until']) || $entry['until'] <= $now) {
			$entry = array('count' => 0, 'until' => $now + $seconds);
		}
		$entry['count']++;
		\set_transient($name, $entry, \max(1, $entry['until'] - $now));
		return $entry['count'] <= $max;
	}
}
