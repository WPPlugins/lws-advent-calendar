<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

class Contrast
{
	/** @return string white or dark text, whichever reads better on that background. */
	public static function foregroundFor(string $hex): string
	{
		$hex = \ltrim($hex, '#');
		if (3 === \strlen($hex)) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$background = self::luminance($hex);
		$white = 1.05 / ($background + 0.05);
		$dark = ($background + 0.05) / (self::luminance('1d2327') + 0.05);
		return $white >= $dark ? '#ffffff' : '#1d2327';
	}

	/** WCAG relative luminance of a six-digit hex colour. */
	private static function luminance(string $hex): float
	{
		$sum = 0.0;
		foreach (array(0.2126, 0.7152, 0.0722) as $i => $weight) {
			$channel = \hexdec(\substr($hex, $i * 2, 2)) / 255;
			$channel = $channel <= 0.03928 ? $channel / 12.92 : \pow(($channel + 0.055) / 1.055, 2.4);
			$sum += $weight * $channel;
		}
		return $sum;
	}
}
