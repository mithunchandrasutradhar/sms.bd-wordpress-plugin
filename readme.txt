=== sms.bd ===
Contributors: smsbd
Tags: sms, woocommerce, otp, notifications, sms gateway
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect your sms.bd account to WordPress and WooCommerce: OTP login/registration, order notifications, SMS templates, logs and a developer API.

== Description ==

sms.bd is a general-purpose WordPress SMS framework built on the sms.bd API (https://sms.bd/api). It provides:

* A secure API connection screen with balance display and connection testing.
* A centralized SMS sending engine (`smsbd()->send()`) used by every feature.
* OTP-based login, registration and standalone mobile verification, with rate limiting and abuse protection — available both as shortcodes (`[smsbd_login]`, `[smsbd_register]`, `[smsbd_phone_verify]`) and built directly into WooCommerce's own My Account login/registration forms, so customers use the store's normal login/register screens.
* Optional mandatory SMS two-factor authentication on WooCommerce login, and OTP-verified mobile numbers on WooCommerce registration — both on/off per store.
* Optional OTP verification step on WooCommerce classic checkout before an order can be placed.
* Deep WooCommerce order-notification integration (new order, pending, processing, on-hold, completed, cancelled, failed, refunded), with admin alerts (payment failed, order cancelled, refund, low/out of stock, new customer).
* A template manager with dynamic variables, character/segment estimation, and default templates.
* A searchable, privacy-conscious SMS log with masked phone numbers.
* A Custom CSS field (Settings → Advanced) to restyle the plugin's widgets and admin pages without editing files.
* Developer hooks, filters, shortcodes and a REST API.

This is the MVP (Release 1) scope of the full product specification, extended with native WooCommerce login/registration/checkout OTP integration. Bulk SMS, automation rules, delivery-report polling, and form-plugin adapters are planned for later releases.

== Installation ==

1. Upload the `smsbd-wordpress` folder to `/wp-content/plugins/`.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Follow the Setup Wizard to connect your sms.bd API key and configure Sender ID, WooCommerce and OTP options.

== Frequently Asked Questions ==

= Does this require WooCommerce? =

No. WooCommerce integration is optional and only loads when WooCommerce is active.

= Where do I get an API key? =

Sign up at https://sms.bd and see the API documentation at https://sms.bd/api.

== Changelog ==

= 1.0.0 =
* Initial MVP release.
