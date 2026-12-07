=== Delhivery Delivery Time Checker ===
Contributors: kumarsunil0
Tags: delhivery, delivery time, pincode checker, woocommerce, courier
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check pincode serviceability, COD/Prepaid availability, and estimated delivery dates from your configured origin pincode to customer pincodes using the Delhivery Courier API.

== Description ==

**Delhivery Delivery Time Checker** lets customers enter their 6-digit Indian pincode on any WordPress page or WooCommerce product page to verify Delhivery serviceability and view estimated delivery timelines from your store's dispatch pincode.

Source code, updates, and issue tracking: https://github.com/kumarsunil0/delhivery-delivery-time-checker

= Features =
* **Configurable Origin Pincode**: Set or change your dispatch/warehouse pincode anytime in **Settings > Delhivery Delivery Time** (and optionally hide it from the storefront widget).
* **Delhivery Serviceability API (`/c/api/pin-codes/json/`)**: Verifies active serviceability, city/district/state, Prepaid & COD flags, and ODA (Out of Delivery Area) status.
* **Smart Delivery Time Calculation**:
  1. Queries Delhivery Expected TAT (`/api/dc/expected_tat`) when provisioned on your Delhivery One account.
  2. Falls back to Delhivery's official Invoice/Shipping Charge API (`/api/kinko/v1/invoice/charges/.json`) to detect the official Delhivery shipping zone (`A`–`E`) between your origin pincode and the customer pincode.
  3. Maps transit days using configurable Express/Surface zone matrices, dispatch handling time, same-day cutoff hour, ODA extra days, and Sunday exclusion.
* **WooCommerce Product Page Auto-Embed**: Automatically displays on single product pages if WooCommerce is active (configurable hook position).
* **Shortcode Support**: Place `[delhivery_delivery_checker]` anywhere on your site.
* **Transient Caching & Rate Limiting**: Caches lookups in WordPress transients to protect your Delhivery API rate limits.
* **Built-in Admin Test Tool**: Test live lookups right inside **Settings > Delhivery Delivery Time**.

== Installation ==

1. Upload the `delhivery-delivery-time-checker` folder to `/wp-content/plugins/` or upload `delhivery-delivery-time-checker.zip` via **Plugins > Add New > Upload Plugin**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **Settings > Delhivery Delivery Time**.
4. Enter your **Delhivery API Token** (from Delhivery One > Settings > API Setup) and set your **Origin / Pickup Pincode** (changeable anytime on the Settings page).
5. Use the **Test Delivery Time Lookup** box to verify a destination pincode, then add `[delhivery_delivery_checker]` to any page or enable WooCommerce auto-embed.

== Shortcode ==

`[delhivery_delivery_checker]`

Optional attributes:
* `origin="110001"` (defaults to the Origin Pincode saved in Settings)
* `mode="E"` (`E` for Express, `S` for Surface)
* `title="Check Delivery Time"`
* `button_text="Check"`
* `placeholder="Enter 6-digit delivery pincode"`

== Changelog ==

= 1.0.0 =
* Initial release.
