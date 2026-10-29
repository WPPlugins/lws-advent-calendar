<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Refuses a box coupon to anyone who did not open one of the boxes holding it. */
class CouponGuard
{
	public function register()
	{
		\add_filter('woocommerce_coupon_is_valid', array($this, 'isValid'), 10, 3);
	}

	/**
	 * @param bool $valid
	 * @param \WC_Coupon $coupon
	 * @param \WC_Discounts|null $discounts
	 * @return bool
	 */
	public function isValid($valid, $coupon, $discounts = null)
	{
		if (!$valid) {
			return $valid;
		}

		$boxIds = Calendar::boxIdsWithCoupon((int) $coupon->get_id());
		if (!$boxIds) {
			return $valid;
		}

		$object = $discounts ? $discounts->get_object() : null;
		$userId = $object instanceof \WC_Order ? (int) $object->get_customer_id() : \get_current_user_id();
		return CouponRule::allows($boxIds, $userId, Calendar::openedBoxIds($userId));
	}
}
