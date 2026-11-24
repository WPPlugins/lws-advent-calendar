<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The only places a reward text may embed a player from. */
class EmbedHosts
{
	const PREFIXES = array(
		'https://www.youtube.com/embed/',
		'https://www.youtube-nocookie.com/embed/',
		'https://player.vimeo.com/video/',
	);

	public static function allowed(string $src): bool
	{
		if (\preg_match('/[\x00-\x20\x7f]/', $src)) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit tested without WordPress; wp_parse_url() wraps this call
		$url = \parse_url($src);
		if (!\is_array($url) || !isset($url['scheme'], $url['host'], $url['path']) || isset($url['user']) || isset($url['pass']) || isset($url['port'])) {
			return false;
		}
		foreach (self::PREFIXES as $prefix) {
			$allowed = \parse_url($prefix); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- same as above
			if ($url['scheme'] !== $allowed['scheme'] || $url['host'] !== $allowed['host'] || 0 !== \strpos($url['path'], $allowed['path'])) {
				continue;
			}
			// One plain id after the prefix: no dot, slash, escape or backslash can reach another path.
			return 1 === \preg_match('/^[A-Za-z0-9_-]+$/D', (string) \substr($url['path'], \strlen($allowed['path'])));
		}
		return false;
	}
}
