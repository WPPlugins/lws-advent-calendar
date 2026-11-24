<?php
namespace CodeFaeries\AdventCalendar\Ui;

use CodeFaeries\AdventCalendar\Core\Clock;
use CodeFaeries\AdventCalendar\Core\PreviewDate;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Lets the shop admin see the calendar on another day, without writing anything. */
class Preview
{
	const QUERY_ARG = 'codefaeries_advent_calendar_preview';
	const NONCE     = 'codefaeries_advent_calendar_preview';

	public function register()
	{
		\add_action('template_redirect', array($this, 'beginOnFront'));
	}

	/** @return string the front page address that shows $pageUrl on $ymd, for the admin who asks. */
	public static function url(string $pageUrl, string $ymd): string
	{
		return \add_query_arg(array(self::QUERY_ARG => $ymd, '_wpnonce' => \wp_create_nonce(self::NONCE)), $pageUrl);
	}

	public static function active(): bool
	{
		return '' !== Clock::fixedDay();
	}

	/**
	 * Fixes the clock on the day when the user may preview and the nonce, made for that user, is good.
	 * @param mixed $day Untrusted value.
	 * @param mixed $nonce Untrusted value.
	 * @return bool Whether the preview is on.
	 */
	public static function begin($day, $nonce): bool
	{
		$day = PreviewDate::parse($day);
		if ('' === $day || !\is_string($nonce) || !\current_user_can(\CodeFaeries\AdventCalendar\Ui\Admin::CAPABILITY) || !\wp_verify_nonce($nonce, self::NONCE)) {
			return false;
		}
		Clock::fix($day);
		return true;
	}

	/** Starts the preview of a front page request, and keeps that page out of every cache. */
	public function beginOnFront()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked by begin()
		$day = isset($_GET[self::QUERY_ARG]) ? \sanitize_text_field(\wp_unslash($_GET[self::QUERY_ARG])) : '';
		$nonce = isset($_GET['_wpnonce']) ? \sanitize_text_field(\wp_unslash($_GET['_wpnonce'])) : '';
		// phpcs:enable
		if (self::begin($day, $nonce)) {
			\nocache_headers();
			if (!\defined('DONOTCACHEPAGE')) {
				\define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared constant read by cache plugins
			}
		}
	}

	/** Starts the preview of an Ajax request from its fields. */
	public static function beginOnAjax(): bool
	{
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by begin()
		$day = isset($_POST['preview']) ? \sanitize_text_field(\wp_unslash($_POST['preview'])) : '';
		$nonce = isset($_POST['previewNonce']) ? \sanitize_text_field(\wp_unslash($_POST['previewNonce'])) : '';
		// phpcs:enable
		return self::begin($day, $nonce);
	}
}
