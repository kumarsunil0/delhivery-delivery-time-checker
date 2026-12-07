# Delhivery Delivery Time Checker (WordPress Plugin)

A lightweight, production-ready WordPress & WooCommerce plugin that checks pincode serviceability, Prepaid/COD availability, and estimated delivery timelines from your store's dispatch pincode to any customer pincode using the official [Delhivery](https://www.delhivery.com/) Courier APIs.

---

## Features

- **Configurable Origin Pincode:** Set or update your dispatch/warehouse pincode anytime from **Settings → Delhivery Delivery Time** (and optionally hide or display it in the storefront widget).
- **Real-Time Pincode Serviceability:** Queries Delhivery's Pin-code Serviceability API (`/c/api/pin-codes/json/`) to verify delivery availability, district/state, Prepaid & COD flags, and ODA (Out of Delivery Area) status.
- **Multi-Layer Delivery Time Estimation:**
  1. Queries Delhivery Expected TAT (`/api/dc/expected_tat`) when provisioned on your Delhivery One account.
  2. Falls back to Delhivery's official Invoice/Shipping Charge API (`/api/kinko/v1/invoice/charges/.json`) to detect the official Delhivery shipping **Zone (`A`–`E`)** between your origin pincode and destination pincode.
  3. Uses configurable Express (`E`) and Surface (`S`) zone transit ranges (or state/district proximity fallback) if neither TAT nor Zone API is available.
- **Smart Date Window Calculation:** Accounts for dispatch handling buffer days, same-day dispatch cutoff hour, ODA extra days, and Sunday exclusion to display clear customer-facing date ranges.
- **WooCommerce Auto-Embed + Shortcode:** Automatically displays on WooCommerce single product pages (configurable hook position) and works anywhere on WordPress via `[delhivery_delivery_checker]`.
- **Caching & Rate-Limit Protection:** Caches lookups via WordPress Transients (with instant generation-based cache invalidation compatible with Redis/Memcached) and applies per-IP AJAX rate limiting.
- **Built-In Admin Test Tool & GitHub Links:** Test live lookups directly inside **Settings → Delhivery Delivery Time**, with quick links back to this GitHub repository for documentation, updates, and issue tracking.
- **Privacy & Security:** All API tokens stay server-side in WordPress options; AJAX requests use WordPress nonces, strict input validation, and signed shortcode attributes.

---

## Installation

### Option 1: Upload the Release Zip (Recommended)
1. Download `delhivery-delivery-time-checker.zip` from the [Releases](https://github.com/kumarsunil0/delhivery-delivery-time-checker/releases) page.
2. In your WordPress Admin, go to **Plugins → Add New → Upload Plugin**.
3. Upload the `.zip` file, click **Install Now**, and then **Activate Plugin**.

### Option 2: Manual Installation
1. Copy the `delhivery-delivery-time-checker/` directory into `wp-content/plugins/`.
2. Activate **Delhivery Delivery Time Checker** in **Plugins**.

---

## Configuration

1. Go to **Settings → Delhivery Delivery Time**.
2. Paste your **Delhivery API Token** (found in **Delhivery One → Settings → API Setup**).
3. Select **Environment** (`Production` for `track.delhivery.com`, or `Staging` for `staging-express.delhivery.com`).
4. Enter your **Origin / Pickup Pincode** (your 6-digit warehouse/dispatch pincode — changeable anytime from this page) and select your preferred **Shipping Mode** (`Express` or `Surface`).
5. Adjust dispatch handling days, cutoff hour, and zone transit ranges if needed, then click **Save Settings**.
6. Test any destination pincode in the **Test Delivery Time Lookup** sidebar widget.

---

## Shortcode Usage

Embed the checker on any page, post, or widget:

```text
[delhivery_delivery_checker]
```

With optional attributes:

```text
[delhivery_delivery_checker origin="110001" mode="E" title="Check Delivery Date" button_text="Check" placeholder="Enter 6-digit pincode"]
```

| Attribute | Default | Description |
|---|---|---|
| `origin` | Saved in Settings | Optional 6-digit dispatch pincode override |
| `mode` | Saved in Settings (`E`) | `E` (Express) or `S` (Surface) |
| `title` | `Check Delivery Time` | Widget heading text |
| `button_text` | `Check` | Submit button label |
| `placeholder` | `Enter 6-digit delivery pincode` | Input placeholder text |

---

## Project Structure

```text
delhivery-delivery-time-checker/
├── delhivery-delivery-time-checker.php   # Plugin bootstrap, GitHub URI & activation defaults
├── uninstall.php                         # Clean removal of options & transients
├── readme.txt                            # WordPress.org style readme
├── README.md                             # Plugin documentation
├── includes/
│   ├── class-ddtc-settings.php           # Defaults, retrieval, sanitization
│   ├── class-ddtc-api.php                # Delhivery API client & TAT/date logic
│   ├── class-ddtc-admin.php              # Admin settings page, setup notice & live test AJAX
│   └── class-ddtc-frontend.php           # Shortcode, WooCommerce hook, public AJAX
└── assets/
    ├── css/
    │   ├── ddtc-admin.css
    │   └── ddtc-frontend.css
    └── js/
        ├── ddtc-admin.js
        └── ddtc-frontend.js
```

---

## Requirements

- WordPress 5.8 or higher
- PHP 7.4 or higher
- An active Delhivery One / Express API token (no credentials or private store data are included in this repository)

## License

Licensed under the [GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html).
