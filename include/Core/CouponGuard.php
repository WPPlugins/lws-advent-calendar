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

		$opener = $this->opener($discounts);
		return CouponRule::allows($boxIds, $opener, Calendar::openedBoxIds($opener));
	}

	/** The customer of an order, else the participant holding its billing address, else whoever is on the page.
	 *  The mode is not looked at: a coupon already won stays usable. */
	private function opener($discounts): int
	{
		$object = $discounts ? $discounts->get_object() : null;
		if (!$object instanceof \WC_Order) {
			return Opener::current();
		}
		$customerId = (int) $object->get_customer_id();
		if ($customerId > 0) {
			return $customerId;
		}
		return -Participants::idByEmail((string) $object->get_billing_email());
	}
}
