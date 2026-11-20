<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Who may use a coupon handed out by a calendar box. */
class CouponRule
{
	/**
	 * @param int[] $boxIdsHoldingCode Boxes whose reward is this coupon code.
	 * @param int $opener Above 0 a user id, below 0 minus a participant id, 0 nobody.
	 * @param int[] $openedBoxIds Boxes that opener opened.
	 * @return bool false only for a box coupon the opener did not win.
	 */
	public static function allows(array $boxIdsHoldingCode, int $opener, array $openedBoxIds): bool
	{
		if (!$boxIdsHoldingCode) {
			return true;
		}
		if (!$opener) {
			return false;
		}
		return (bool) \array_intersect($boxIdsHoldingCode, $openedBoxIds);
	}
}
