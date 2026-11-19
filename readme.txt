=== My Christmas Advent Calendar for WooCommerce ===
Contributors: lwsdevelopers
Tags: advent calendar, woocommerce, christmas, christmas calendar, calendrier de l'avent
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An advent calendar for your WooCommerce shop: each logged-in customer opens one box a day and wins a text or coupon reward.

== Description ==

My Christmas Advent Calendar adds an advent calendar to your WooCommerce shop. Every box has an opening date and a reward. On that day, each logged-in customer can open the box once and see the reward in a dialog.

A Christmas calendar gives your customers a reason to come back to your shop every day of December: a discount code one day, free shipping the next, a kind word or a gift idea in between. The calendar is ready on activation, with 24 boxes to fill and a page to publish.

= For your customers =

* A grid of boxes, shown on any page with the `[codefaeries_advent_calendar]` shortcode.
* Four box states: locked, open today, opened, and missed for a past day left unopened.
* Today's box takes the look of your theme's main shop button, the other boxes a quiet surface drawn from your text color.
* One opening per box and per customer, checked again by the server.
* A short door opening effect, skipped for visitors who asked for reduced motion.
* Coupon rewards come with an "Apply to cart" button.
* Visitors who are not logged in see the grid and a link to log in or create an account.

= For you =

* 24 boxes dated December 1 to 24 are created on activation, each with a demo reward flagged until you replace it.
* A draft page holding the shortcode is created for you to review and publish.
* Set the opening date, label and reward of each box, and add or delete boxes.
* Reward a box with a text, or with a WooCommerce coupon you pick from your published coupons. Amount, validity and usage limits stay set in WooCommerce.
* A coupon won in a box is refused to customers who did not open that box.
* The calendar inherits the fonts, colors and buttons of your theme.

= My Christmas Advent Calendar Pro =

This plugin is complete on its own. [My Christmas Advent Calendar Pro](https://plugins.longwatchstudio.com/product/my-christmas-advent-calendar-pro/) is a separate plugin for shops that want a calendar with its own look and more rewards:

* Four ready-made themes, Tradition, Night village, Scandinavian workshop and Candy cane, each with its scene, colors, title and opening style.
* Five ways a box opens: a door ajar, shutters swung aside, an envelope with its card out, a gift box without its lid, or a check mark. An opened box shows what it held.
* A box can offer a product: opening it puts the product in the cart, free.
* The customer's streak of boxes opened day after day, as a number and a row of dots.
* Statistics: unique customers, openings, average openings per customer, longest and shortest streak.
* A live preview of the calendar on any day of December before you apply a change.
* A door text, a door color, a text color and an image for each box.
* Boxes of varied sizes, in date order or shuffled.
* With WooRewards, Virtual Wallet and VIP Memberships: points, wallet credit or a membership given by a box.

The Pro includes this plugin and keeps the boxes and openings already recorded.

= Your data stays on your site =

My Christmas Advent Calendar calls no third-party service and loads nothing from another server.

== Installation ==

1. Install the plugin from the WordPress "Plugins" screen, or upload it to the `/wp-content/plugins/lws-advent-calendar` directory.
2. Activate it. WooCommerce must be active.
3. Go to WooCommerce > My Christmas Advent Calendar to set your boxes, then publish the "Advent Calendar" draft page.

== Frequently Asked Questions ==

= Where does the calendar show? =

On any page holding the `[codefaeries_advent_calendar]` shortcode. On activation the plugin creates a draft page named "Advent Calendar" with the shortcode in it: review it, publish it, and link to it from your menu or your newsletter.

= Can customers see a reward before its day? =

No. The reward of a box is sent to the page only once the customer has opened that box, so reading the page source reveals nothing about the days to come.

= When does a box open? =

On its opening date, in the time zone of your site (Settings > General).

= What happens to a box nobody opened on its day? =

It shows as missed and stays closed. Each box can be opened on its own day only.

= Is it only for December 1 to 24? =

No. The 24 December boxes are a starting point: you can change the date of each box, add boxes and delete boxes.

= Can customers open a box without an account? =

No. Opening a box requires a logged-in customer, so that each customer opens each box once.

= Does My Christmas Advent Calendar create coupons? =

No. You create your coupons in WooCommerce, then pick one for each coupon box.

= Can a coupon from the calendar be shared? =

A coupon won in a box is refused at checkout to customers who did not open that box, whoever gave them the code.

= What does My Christmas Advent Calendar Pro add? =

Four themes, five ways a box opens, a free product as a reward, the customer's streak, statistics, a live preview, and points, wallet credit or memberships with the other Long Watch Studio plugins. See the "My Christmas Advent Calendar Pro" section of the description.

= What happens to my data when I delete the plugin? =

Deleting the plugin removes its settings, its boxes and its openings. The calendar page is removed only if it is still the untouched draft created on activation.

== Screenshots ==

1. The calendar in a shop: opened boxes, a missed day, today's box to open and the days to come.
2. The reward window: a WooCommerce coupon to copy with a tap or apply to the cart.
3. On a phone, the grid keeps three columns.
4. Your boxes in WooCommerce > My Christmas Advent Calendar, with the status of each reward.
5. Editing a box: its opening date, its label, and a text or a WooCommerce coupon as reward.
6. Pro: the Tradition theme, with the customer's streak above the calendar.
7. Pro: the Night village theme, opened boxes showing what they held.
8. Pro: the Scandinavian workshop theme.
9. Pro: the Candy cane theme.

== Changelog ==

= 0.3.1 =
No change in this plugin: its version number follows My Christmas Advent Calendar Pro 0.3.1.

= 0.3.0 =
No change in this plugin: its version number follows My Christmas Advent Calendar Pro 0.3.0.

= 0.2.1 =
An advent calendar for WooCommerce: dated boxes, one opening per logged-in customer, text and coupon rewards.

* New: calendar grid shown with the `[codefaeries_advent_calendar]` shortcode, with locked, open today, opened and missed boxes.
* New: today's box takes your theme's main shop button, the other boxes a quiet surface drawn from your text color.
* New: on a phone, the grid keeps three columns.
* New: one opening per box and per customer, with a door opening effect.
* New: text rewards, and coupon rewards with an "Apply to cart" button in your theme's main button style.
* New: coupons won in a box are refused to customers who did not open it.
* New: 24 demo boxes and a draft calendar page created on activation.
* New: box settings screen under WooCommerce, with the coupon picked from your published coupons.
* New: clean removal of settings, boxes and openings when the plugin is deleted.

== Upgrade Notice ==

= 0.3.1 =
No change in this plugin, the update can wait.

= 0.3.0 =
No change in this plugin, the update can wait.

= 0.2.1 =
First release.
