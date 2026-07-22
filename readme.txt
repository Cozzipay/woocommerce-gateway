=== Cozzipay Payment Gateway ===
Contributors: cozzipay
Tags: payment gateway, woocommerce, cozzipay, payout, wallet
Requires at least: 5.8
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Accept payments via Cozzipay wallet at WooCommerce checkout. Send payouts to users. Multi-currency support.

== Description ==

Cozzipay Payment Gateway integrates your WooCommerce store with the Cozzipay payment platform, enabling:

* **Checkout Payments** — Customers pay from their Cozzipay wallet balance
* **Merchant Payouts** — Send earnings to affiliates, vendors, or freelancers via Cozzipay
* **Multi-Currency** — Accept payments in USD, NGN, GBP, EUR, and more
* **Webhook-Driven** — Real-time order status updates via secure webhooks
* **WooCommerce Native** — Works with standard WooCommerce checkout flow

= How It Works =

1. Customer selects "Pay with Cozzipay" at checkout
2. They're redirected to the secure Cozzipay payment page
3. Customer enters email and transaction PIN to pay from their wallet
4. On success, they're redirected back and the order is marked as paid
5. Webhook confirms payment even if customer doesn't return

= Payouts =

Send money to any Cozzipay user directly from your WordPress admin:

* Single payouts by email or @tag
* Batch payouts (coming soon)
* Transaction log with status tracking
* Webhook notifications for payout completion

= Requirements =

* WordPress 5.8 or higher
* WooCommerce 6.0 or higher
* PHP 7.4 or higher
* A Cozzipay merchant account ([Sign up here](https://merchant.cozzipay.com/signup))

== Installation ==

1. Upload the `cozzipay-payment-gateway` folder to `/wp-content/plugins/`
2. Activate the plugin in WordPress
3. Go to **Cozzipay > Settings** in your admin panel
4. Enter your API keys from your Cozzipay merchant dashboard
5. Add the displayed Webhook URL to your Cozzipay webhook settings
6. Enable the gateway in **WooCommerce > Settings > Payments**

== Frequently Asked Questions ==

= Do customers need a Cozzipay account? =

Yes. Customers pay from their Cozzipay wallet balance. They can sign up at cozzipay.com if they don't have an account.

= What currencies are supported? =

USD, NGN, GBP, EUR, GHS, KES, ZAR, CAD, and AUD. The checkout automatically handles currency conversion.

= Is it secure? =

Yes. No card data touches your server. Payments are processed on Cozzipay's secure infrastructure. Webhooks are verified with HMAC-SHA256 signatures.

= How do I get API keys? =

1. Sign up at merchant.cozzipay.com
2. Go to API Keys in your merchant dashboard
3. Generate a new key pair (test or live)
4. Copy the public and secret keys into the plugin settings

== Changelog ==

= 1.0.0 =
* Initial release
* WooCommerce payment gateway integration
* Payout functionality
* Webhook handler for real-time updates
* Admin settings page
* Transaction log

== Upgrade Notice ==

= 1.0.0 =
First release.
