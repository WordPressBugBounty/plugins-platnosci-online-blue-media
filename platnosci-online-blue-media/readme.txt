=== Autopay ===
Contributors: inspirelabs
Tags: woocommerce, bluemedia, autopay
Requires at least: 6.0
Requires PHP: 7.4
Tested up to: 7.2
WC requires at least: 7.9
WC tested up to: 11.3.2
Stable tag: 5.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Autopay is a payment module that enables cashless transactions in a shop based on the WordPress platform (WooCommerce).

== Description ==

Autopay is a payment module that enables cashless transactions in a shop based on the WordPress platform (WooCommerce). If you do not already have the plugin, you can download it [here](https://github.com/bluepayment-plugin/autopay-payments/releases).

**The Autopay payment plugin offers a range of functionalities to support sales on your shop:**

- The most popular payment methods in Poland and Europe
  - Online transfers ([Pay By Link](https://autopay.pl/baza-wiedzy/blog/ecommerce/platnosc-pay-by-link-na-czym-polega-i-co-mozesz-dzieki-niej-zyskac))
  - Fast bank transfers
  - [BLIK](https://autopay.pl/rozwiazania/blik)
  - Visa Mobile
  - [Google Pay](https://autopay.pl/rozwiazania/google-pay)
  - [Apple Pay](https://autopay.pl/rozwiazania/apple-pay)
  - Instalment payments
  - Recurring payments
  - International payments
- The most popular sales methods for the WooCommerce platform
- buy as a guest / buy as a registered user
- step checkout or block checkout
- payment processing with redirection to an external payment page or remaining directly on the shop (selected methods: cards, BLIK)
- test environment support (implementation of test transactions for correct installation and configuration of the plug-in)
- deferred and instalment payments
- native integration into Google Analytics 4 from within the Autopay payment plug-in
- automatic verification of the correct configuration of authorization data in the plug-in
- multilingual support – automatic adaptation to the store language (EN,
  DE, IT, ES); for other languages, the interface is displayed in English
- ability to manually change the order of Autopay payment methods in the
  WooCommerce panel using drag & drop
- native integration with the [Flexible Subscriptions](https://wordpress.org/plugins/flexible-subscriptions/) WooCommerce extension – card payments for subscription products, with automatic renewals, manual renewal/repayment, and subscription cancellation kept in sync with Autopay

[Register your shop!](https://autopay.pl/oferta/platnosci-online?utm_campaign=woocommerce&utm_source=woocommerce_description&utm_medium=offer_cta#kalkulator)


**Requirements for installing the plug-in**

- WordPress - tested on versions `6.0` to `7.1.3`
- WooCommerce plugin - tested on versions `7.9.0` to `11.2.1`
- PHP version min. `7.4`
- (optional) [Flexible Subscriptions](https://wordpress.org/plugins/flexible-subscriptions/) - required only if you want to sell subscription products with card payment renewals through Autopay


= Reporting a security vulnerability =

To report a security vulnerability in the Autopay for WooCommerce plugin, email [plugins@autopay.eu](mailto:plugins@autopay.eu). Please include the affected plugin version, a description of the issue and, if available, steps to reproduce it.

Please keep the details private and avoid posting them on the WordPress.org support forum or in a public GitHub issue.

== Installation	 ==

Install the plugin via the WordPress admin panel:

1. Download the plugin.
2. Go to the Plugins > Add New tab and then select the downloaded installation file.
3. After installing the plugin, activate the module.
4. Go to the WooCommerce ➝ Settings ➝ Payments tab.
5. Select Autopay to proceed to the configuration.

## Configure the plugin
Log in to the dashboard and go to the **Payments** tab and find the **Autopay** method. Select **Configure** to start configuring the plugin. Or select the appropriate option on the toggle to **enable** / **disable** the operation of the plugin on your shop.

If you encountered a problem while installing the plugin, visit our [FAQ section.](https://developers.autopay.pl/online/wtyczki/woocommerce#najcz%C4%99%C5%9Bciej-zadawane-pytania)

### Authentication

The ‘Authentication’ tab will allow you to enter your Autopay account credentials into the plugin, as well as determine whether you want Autopay payments to work on a test or production environment.
1. **Test environment**.
	- set to **yes** - This is used to test the integration and configuration of the Autopay plugin on your shop. In the test environment, the payer will not be charged for any purchases and you will not receive payment for any sales. Transactions will only be virtual. Remember never to send transactions for transactions paid in test mode!
	- set to **no** - The plugin runs on a production environment. In other words, transactions and payments are really happening. The payer is financially charged for the purchase and the merchant receives funds from Autopay for the sales made.
2. **Service ID** - This is the ID of your Autopay account. You will find it when you log into your account, select ‘Service Settings’ from the menu and then for the ‘Service Technical Configuration’ section click on the ‘Select’ button. The service ID is the value of the ‘Service ID’.
3. **Configuration key (hash)** - This is the value dedicated to your site in your Autopay account. You will find it when you log into your account, select ‘**Site Settings**’ from the menu and then for the ‘Site Technical Configuration’ section click on the ‘Select’ button. It is signed as Configuration key (hash)
> Test environment a Service identifier and Configuration key (hash)
The values of the Service ID and Configuration Key are different for the test and production environment. If you have set up a new Autopay account and do not yet have access to the test environment you can obtain it [by sending an access request](https://developers.autopay.pl/kontakt?utm_campaign=help&utm_source=woocommerce_documentation&utm_medium=text_link).
>
> Select the verification category, fill in your details and in the body of the message provide the id of your current service and request the creation of a test environment for your shop.

== Screenshots ==

1. View of the fields to be completed
2. Payment methods available


== Changelog ==

### 5.2.0 (17.12.2026) ###
* Added: support for recurring BLIK payments (BLIK Recurring) with Flexible Subscriptions.
* Added: BLIK Recurring activation verification and notifications for failed activations.
* Improved: subscription renewal diagnostics in the admin panel.
* Improved: appearance, consistency and accessibility (WCAG 2.1 A/AA) of the payment method list in classic and block checkout.
* Fixed: Google Pay payment processing in block checkout.
* Fixed: BLIK payment status verification and display.
* Changed: custom CSS saved in the plugin is switched off once during the update to this version, because the checkout it was written for has been rebuilt. The CSS itself is kept, so it can be reviewed against the new checkout and switched back on. Stores with no custom CSS are unaffected.

### 5.1.2 (30.11.2026) ###
* Security: improved order handling, payment notification processing and admin-side data handling. Immediate update is recommended.

### 5.1.1 (26.11.2026) ###
* Fixed: multi-currency support — a payment is now always made in the currency of the order, with the payment methods and their settings (including the Google Pay mode) matched to that currency. Previously the store's base currency was used, so a customer could be charged the wrong amount or have the payment rejected.
* Fixed: for a currency the store has not enabled in Autopay, the payment method is no longer offered, and a payment already started stops with a clear message.
* Fixed: the Google Pay script is now loaded only where the Google Pay button actually appears, so stores without Google Pay no longer create any Google cookies. The script can also be switched off with the `autopay_filter_can_load_google_pay_scripts` filter.
* Fixed: on the "Pay for order" page Google Pay now shows the amount and currency of the order being paid (previously 0).

### 5.1.0 (26.10.2026) ###
* Security: improved payment notification handling and order status processing. Immediate update is recommended.
* Added: integration with "Flexible Subscriptions" for WooCommerce, supporting recurring card payments, automatic renewals, manual renewal payments and one-time additional payments.
* Added: synchronization of subscription card activation/deactivation (RPAN/RPDN) and subscription cancellation, deactivation and suspension with Autopay.
* Added: support for mixed carts containing subscription and one-time products.
* Added: automatic filtering of payment channels as the cart changes in classic and block checkout.
* Added: recurring payment logs and subscription/order diagnostics.
* Added: a payment link for failed Autopay renewals in the WooCommerce customer "Failed order" email, when that email is enabled in the store settings.

### 5.0.5 (28.09.2026) ###
* Fixed: the BLIK Pay Later and instalments payment descriptions displayed as raw HTML code instead of formatted text on checkout.

### 5.0.4 (22.09.2026) ###
* Fixed: the ITN confirmation response sent back to Autopay declared an invalid `standalone=""` XML pseudo-attribute, causing Autopay to reject the response with an XML parse error ("Invalid XML pseudo-attribute 'standalone'"). The attribute is no longer emitted.

### 5.0.3 (17.09.2026) ###
* Fixed: improved Apple Pay availability detection during checkout, preventing empty Apple Pay sections from appearing on unsupported devices and browsers, including when checkout scripts are loaded in a different order.
* Fixed: improved Google Pay error handling to prevent incomplete configuration data from disrupting the payment section during checkout.

### 5.0.2 (14.09.2026) ###
* Fixed: High-Performance Order Storage (HPOS) compatibility declared; order meta reads/writes across the plugin switched to the HPOS-safe order meta API.
* Fixed: payment channel selector on the "Pay for order" (order-pay) page — it previously rendered as a plain description instead of the actual list of payment channels.
* Fixed: BLIK-0 payment on the order-pay page now redirects to the order-received page after payment is started, instead of reloading the order-pay page.
* Fixed: retrying a payment (Google Pay, BLIK with redirect, or the default channel) on the order-pay page after a previous attempt now correctly redirects to the payment gateway again, instead of silently failing with the order left unpaid.
* Fixed: payment channel list on the order-pay page could stay permanently hidden due to a timing issue with WooCommerce's own checkout script; the channel list now always displays.
* Fixed: gateway list API was being called on every page load; it is now only called where actually needed, and channel filtering on the order-pay page was corrected.
* Fixed: Apple Pay / Google Pay wallet group position and internal group configuration, restored after an earlier wallet group-type split.
* Fixed: recording a retry payment attempt for an order that was already tracked internally no longer fails silently — it now updates the existing status record instead of attempting a duplicate database insert.
* Fixed: the minimum PHP version check now correctly enforces PHP 7.4 (the plugin's actual requirement); previously the check only enforced PHP 7.2, allowing the plugin to run — and potentially fail — on unsupported PHP versions.
* Fixed: gateway list cache invalidation (triggered by a site language change) now also clears the WordPress object cache, preventing stale payment channel data from being served on hosts using persistent object caching (Redis/Memcached).
* Security: customer personal data (name, email, phone, IP address, bank account number) is now redacted from ITN debug logs before being written to disk.
* Improved: express payment redirect now auto-detects from order meta when the URL parameter is absent, improving reliability of the redirect-to-gateway flow.
* Fixed: several internal diagnostics/logging bugs found during an internal refactor of the gateway class (a payment channel group title not displaying, a fatal error when an order contained virtual products only, incorrect GA4 event data types, and a PHP 7.4 compatibility issue with typed properties).

### 5.0.1 (22.07.2026) ###
* Fixed: XSS vulnerabilities — escaped output across all admin templates and settings fields using `esc_html_e()`, `esc_attr_e()`, `esc_url()`, and `wp_kses_post()` instead of unescaped `_e()` / `echo`.
* Fixed: CSRF protection hardened — nonce verification added to payment-on-account-page handler, CSS editor, and legacy configuration importer.
* Fixed: input sanitization improved — added `wp_unslash()` before `sanitize_text_field()` across all `$_POST`/`$_GET` reads; BLIK code validated as exactly 6 digits.
* Fixed: Test Connection security — added `current_user_can('manage_woocommerce')` check; previously unauthenticated users could trigger test transactions.
* Fixed: open redirect vulnerability — replaced `wp_redirect()` with `wp_safe_redirect()` combined with an explicit allowed-hosts list for the payment gateway domain.
* Fixed: direct file access guard — added `defined('ABSPATH') || exit` to all PHP source files.
* Fixed: stored CSS output sanitized via `wp_strip_all_tags()` to prevent `</style>` breakout in the custom CSS editor.
* Fixed: debug log output — replaced `serialize()` and `print_r()` with `wp_json_encode()` to avoid accidental data exposure in logs.
* Fixed: Polish translations now load correctly — bundled `.mo` file is prioritised, resolving partial Polish UI under WordPress 6.7+ JIT loading.
* Fixed: removed redundant `load_plugin_textdomain()` call from `compatibility.php`.
* Fixed: plugin entry point file reverted to `bluemedia-woocommerce.php`.
* Fixed: settings page — reset button (`bm_reset_order`) now works correctly.
* Fixed: payment channels list — class attribute properly escaped.

### 5.0.0 (06.07.2026) ###
* Added: card payments through the Autopay widget on classic and block checkout.
* Fixed: PHP Deprecated notice on PHP 8.4+ during GA4 event handling for Google Pay payments.
* Updated: isolated GA4 Measurement Protocol library to version 0.1.6.
* Updated: isolated Guzzle dependency to version 7.12.3 to resolve security advisories.

### 4.9.3 (29.06.2026) ###
* Improved: admin panel typography using locally hosted Open Sans and Roboto Condensed fonts aligned with the new design system.
* Fixed: GA4 transaction attribution by linking purchase events to the user’s session data.
* Fixed: test connection endpoint security, and HMAC typing and signature comparison.

### 4.9.2 (22 June 2026) ###
* Added: a new setting to choose how Google Pay works — redirect to the Google Pay website or pay directly in your store
* Added: settings to match the logo to the checkout color scheme, including light and dark versions
* Improved: interface styles in the plugin settings and on checkout (checkboxes, buttons)
* Improved: button focus visibility and accessibility during keyboard navigation
* Fixed: an error on pages using the block editor when the payment method list could not be retrieved
* Fixed: the selected bank was not preserved after the checkout refreshed on classic checkout
* Fixed: compatibility with PHP 8.4 and 8.5 — resolved issues causing notices on newer PHP versions

### 4.9.1 (16 April 2026) ###
* Fixed: the **Payment started** WooCommerce order status (Advanced → Payment statuses) is now applied when the customer begins checkout payment (standard redirect, Google Pay, and BLIK‑0). Previously the order was always set to Pending payment, ignoring this setting.

### 4.9.0 (07 April 2026) ###
* Google Pay on checkout is aligned with WooCommerce: the method is offered when shoppers must accept terms and conditions using a checkbox (classic checkout settings and block checkout with the Terms block checkbox enabled)
* Block checkout: payment method list reflects the same Google Pay availability rules as on classic checkout
* Classic checkout: smoother handling of the place order button in combination with Autopay checkout scripts

### 4.8.3 (09 March 2026) ###
* Analytics component - a new optional setting: "ITN SUCCESS triggering the event ‘Completion of transaction’ instead of order status"

### 4.8.2 (17 February 2026) ###
* Improved webhook processing logic for better integration with third-party plugins
* Adding a multilingual readme

### 4.8.1 (2 February 2026) ###
* Added support for additional currencies: USD (US Dollar) and GBP (British Pound).
* Improvements in ITN processing
* Updated library versions (php-ga4-mp, GuzzleHTTP)
* Fixed handling of unsupported currencies
* Fixed in the “Login during checkout” flow
* Minor fixes and improvements

### 4.8.0 (14 January 2026) ###
* Translations of the plugin into Spanish, Italian and German have been added.
* The ability to edit the name and description of payment methods in the administration panel and their presentation on the checkout page has been added.
* Support for saving and reading the display order of payment methods on the checkout page has been added.
* The frontend layer has been adjusted to present payment methods according to the configured order on checkout.
* Paywall v3 – better support for payment option grouping.
* The ‘Test Connection’ function has been expanded with additional verification of the shop configuration on the customer's side.

### 4.7.1 (20 November 2025) ###
* Changes to messages for test connection for the new supported version of PHP 8.3
* Changes to the text of the plugin configuration instructions
* Changes to the currency verification logic on the website
* Fix for test connection verification when sandbox mode is enabled for the administrator
* Fixed an issue with the Autopay plugin working in conjunction with other currency plugins

### 4.7.0 (18 August 2025) ###
* Added: gatewayList/v3 Added - integration with new endpoint
    * Details:
		* Extended configuration parameters
		* Advanced communication with payment gateways
		* Support for more payment options
* Improved: Test Connection - PHP 8.3 integration updated

[You can find all previous changes on Our Github.](https://github.com/bluepayment-plugin/autopay-payments/blob/main/changelog.txt).
