<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Who may use a coupon handed out by a calendar box. */
class CouponRule
{
	/**
	 * @param int[] $boxIdsHoldingCode Boxes whose reward is this coupon code.
	 * @param int $userId Customer, 0 for a guest.
	 * @param int[] $openedBoxIds Boxes that customer opened.
	 * @return bool false only for a box coupon the customer did not win.
	 */
	public static function allows(array $boxIdsHoldingCode, int $userId, array $openedBoxIds): bool
	{
		if (!$boxIdsHoldingCode) {
			return true;
		}
		if (!$userId) {
			return false;
		}
		return (bool) \array_intersect($boxIdsHoldingCode, $openedBoxIds);
	}
}
