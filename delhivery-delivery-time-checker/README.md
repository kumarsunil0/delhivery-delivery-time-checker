# Delhivery Delivery Time Checker (WordPress Plugin)

A WordPress & WooCommerce plugin that checks pincode serviceability and estimates delivery time from your configured origin pincode to any customer pincode using the official [Delhivery](https://www.delhivery.com/) Courier APIs.

- **Repository & Updates:** https://github.com/kumarsunil0/delhivery-delivery-time-checker

## How It Calculates Delivery Time

1. **Delhivery Pincode Serviceability API** (`GET /c/api/pin-codes/json/?filter_codes={pincode}`)
   - Verifies whether the destination pincode is serviceable (`delivery_codes` non-empty and not marked `NSZ`).
   - Reads `district`, `state_code`, `pre_paid`, `cod`/`cash`, and `is_oda`.
2. **Delhivery Expected TAT / Zone Resolution**
   - Optionally queries `/api/dc/expected_tat` if provisioned on your Delhivery One account.
   - Queries Delhivery's official Invoice/Shipping Charge API (`GET /api/kinko/v1/invoice/charges/.json`) using your configured Origin Pincode (`o_pin`) and Destination Pincode (`d_pin`) to obtain Delhivery's official shipping **Zone (`A`–`E`)** (and optional approximate freight charge).
   - If neither TAT nor Zone API returns a value, falls back to state/district proximity between your origin and destination pincodes.
3. **Date Window Calculation**
   - Applies your configurable **Zone Transit Days** (Express & Surface), **Dispatch Buffer Days**, **Cutoff Hour**, **ODA Extra Days**, and **Exclude Sundays** rule to show a customer-friendly delivery window.

## Installation & Configuration

1. Upload `delhivery-delivery-time-checker.zip` in **WordPress Admin → Plugins → Add New → Upload Plugin**, and activate it.
2. Go to **Settings → Delhivery Delivery Time**.
3. Enter your **Delhivery API Token** (found in **Delhivery One → Settings → API Setup**).
4. Enter your **Origin / Pickup Pincode** (changeable anytime on this settings page) and save settings.
5. Test directly inside the **Test Delivery Time Lookup** panel on the settings page.

## Shortcode Usage

Embed on any page, post, or widget:

```text
[delhivery_delivery_checker]
```

With optional attributes:

```text
[delhivery_delivery_checker origin="110001" mode="E" title="Check Delivery Date" button_text="Check"]
```

When WooCommerce is active, the widget also auto-embeds on single product pages (configurable or disableable in Settings).
