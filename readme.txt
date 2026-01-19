=== NOWPayments for MemberPress ===
Contributors: coderpress
Tags: memberpress, payment, cryptocurrency, nowpayments
Requires at least: 5.0
Tested up to: 6.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Allow MemberPress users to checkout with 300+ cryptocurrencies via NOWPayments. Supports one-time payments and lifetime memberships.

== Description ==

NOWPayments for MemberPress is a payment gateway plugin that integrates NOWPayments cryptocurrency payment processing with MemberPress membership plugin.

**Features:**

* Support for 300+ cryptocurrencies
* One-time payment processing
* Lifetime membership payments
* Sandbox mode for testing
* Secure webhook handling
* HMAC signature verification
* Full MemberPress integration
* Action hooks for Pro plugin integration

**Supported Payment Types:**

* One-time payments
* Lifetime memberships

**Recurring Subscriptions:**

Recurring subscription support is available in the Pro version: NOWPayments for MemberPress Pro. The Pro plugin works seamlessly with this free version using action hooks.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/nowpayments-memberpress` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Make sure MemberPress is installed and activated.
4. Go to MemberPress > Settings > Payment Methods and add NOWPayments gateway.
5. Configure your API keys and settings.

== Frequently Asked Questions ==

= Do I need a NOWPayments account? =

Yes, you need to create an account at https://nowpayments.io/ and get your API keys.

= Does this support subscriptions? =

The free version supports one-time payments and lifetime memberships. For recurring subscriptions, you need the Pro version: NOWPayments for MemberPress Pro.

= Can I test payments? =

Yes, enable Sandbox mode in the gateway settings to test with NOWPayments sandbox environment.

= How does the Pro version work? =

The Pro version extends this free plugin using WordPress action hooks. Both plugins work together seamlessly.

== Changelog ==

= 1.0.0 =
* Initial release
* One-time payment support
* Lifetime membership support
* Webhook handling
* Sandbox mode support
* Action hooks for Pro plugin integration

== Upgrade Notice ==

= 1.0.0 =
Initial release of NOWPayments for MemberPress.
