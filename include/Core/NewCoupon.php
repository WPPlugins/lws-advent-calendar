<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** The coupon a shop manager types in the box dialog: its rules and its creation through WooCommerce. */
class NewCoupon
{
	const TYPES = array('percent', 'fixed_cart');

	const CODE_TAKEN = -1;

	/**
	 * @param array  $fields   amount (raw), type, end ('' or Y-m-d), code (raw)
	 * @param string $openDate Y-m-d opening date of the box
	 * @return string '' when valid, else the message to show
	 */
	public static function validate(array $fields, string $openDate): string
	{
		$type = isset($fields['type']) ? (string) $fields['type'] : '';
		if (!\in_array($type, self::TYPES, true)) {
			return \__('Please choose a discount type.', 'lws-advent-calendar');
		}

		$amount = \wc_format_decimal(isset($fields['amount']) ? (string) $fields['amount'] : '');
		if (!\is_numeric($amount) || (float) $amount <= 0) {
			return \__('Please enter a discount above 0.', 'lws-advent-calendar');
		}
		if ('percent' === $type && (float) $amount > 100) {
			return \__('A percentage cannot be above 100.', 'lws-advent-calendar');
		}

		$end = isset($fields['end']) ? (string) $fields['end'] : '';
		if ('' !== $end) {
			$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $end);
			if (!$date || $date->format('Y-m-d') !== $end) {
				return \__('Please enter a valid end date.', 'lws-advent-calendar');
			}
			// WooCommerce expires a coupon at 00:00 of its end date: one ending on the opening day is already refused.
			if ($end <= $openDate) {
				return \__('The coupon must end after the day the box opens.', 'lws-advent-calendar');
			}
		}

		if ('' === self::normalizedCode(isset($fields['code']) ? (string) $fields['code'] : '')) {
			return \__('Please enter a coupon code.', 'lws-advent-calendar');
		}

		return '';
	}

	/** The code as WooCommerce compares it. */
	public static function normalizedCode(string $raw): string
	{
		return \wc_strtolower(\wc_format_coupon_code($raw));
	}

	public static function codeTaken(string $code): bool
	{
		return \wc_get_coupon_id_by_code(self::normalizedCode($code)) > 0;
	}

	/**
	 * @param array  $fields   already validated, see validate()
	 * @param string $boxLabel label of the box, named in the coupon description
	 * @return int coupon id, 0 on failure
	 */
	public static function create(array $fields, string $boxLabel): int
	{
		$coupon = null;
		try {
			$coupon = new \WC_Coupon();
			$coupon->set_code(self::normalizedCode((string) $fields['code']));
			$coupon->set_discount_type((string) $fields['type']);
			$coupon->set_amount(\wc_format_decimal((string) $fields['amount']));
			$coupon->set_usage_limit_per_user(1);
			if (isset($fields['end']) && '' !== $fields['end']) {
				$coupon->set_date_expires($fields['end']);
			}
			/* translators: %s: label of the box */
			$coupon->set_description(\sprintf(\__('Created by My Christmas Advent Calendar for box %s.', 'lws-advent-calendar'), $boxLabel));

			return (int) $coupon->save();
		} catch (\Throwable $e) {
			// WooCommerce sets the id before its post-save hooks run: a hook that throws leaves the coupon inserted.
			if ($coupon && $coupon->get_id() > 0) {
				// A failed delete leaves the coupon behind; the caller fails either way.
				\wp_delete_post($coupon->get_id(), true);
			}
			return 0;
		}
	}

	/** @return string the MySQL lock name that serialises the creation of this code on this site (64 chars at most). */
	public static function lockName(string $code): string
	{
		global $wpdb;
		return 'cf_advent_coupon_' . \md5($wpdb->dbname . '.' . $wpdb->prefix . '.' . self::normalizedCode($code));
	}

	/**
	 * Checks the code is free and creates the coupon under one lock, so two requests cannot both create the same code.
	 * @param array  $fields   already validated, see validate()
	 * @param string $boxLabel label of the box, named in the coupon description
	 * @return int coupon id; self::CODE_TAKEN when the code is used; 0 on failure, the lock not taken included
	 */
	public static function createUnique(array $fields, string $boxLabel): int
	{
		global $wpdb;
		$lock = self::lockName((string) $fields['code']);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ('1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock))) {
			return 0;
		}
		try {
			if (self::codeTaken((string) $fields['code'])) {
				return self::CODE_TAKEN;
			}
			$id = self::create($fields, $boxLabel);
			if (!$id) {
				// A hook that throws inside wp_insert_post() runs before WooCommerce sets the id. The code was free
				// and is still locked, so a coupon holding it now is the one this call inserted. WooCommerce does
				// not cache an empty lookup, so this reads the posts table.
				$left = \wc_get_coupon_id_by_code(self::normalizedCode((string) $fields['code']));
				if ($left > 0) {
					\wp_delete_post($left, true);
				}
			}
			return $id;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
		}
	}
}
