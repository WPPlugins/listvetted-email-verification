=== ListVetted Email Verification ===
Contributors: ryan666
Tags: email verification, email validation, spam, disposable email, woocommerce
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Verify emails on registration, comments, WooCommerce, Contact Form 7 and WPForms with the ListVetted API. Never blocks real visitors on timeouts.

== Description ==

ListVetted Email Verification checks addresses before they reach your database. It blocks invalid addresses (no such mailbox, bad domain, typos), and can optionally block disposable, risky, unknown, role (info@, sales@) and free-provider addresses.

**Built to protect real visitors and your credits**

* **Fails open.** If the service is slow or unavailable, the address is accepted. A real customer is never blocked by a timeout.
* **Remembers results.** The same address is not checked or charged again within the number of days you choose.
* **Bot protection.** Limits checks per visitor so spam bots cannot use up your credits.
* **Typo help.** "Did you mean name@gmail.com?" for mistyped domains.
* **Allowlist.** Domains and addresses that are never checked, and an option to skip logged-in users.
* **Private log.** A 30-day log with masked addresses.
* **Credit alerts.** A notice if your account runs out of credits, and a test button that shows your balance.

**Works with**

WordPress registration, comments, WooCommerce checkout and registration, Contact Form 7 and WPForms. Developers can skip a check with the `lvev_skip_verification` filter.

**Requires a ListVetted account**

You need an API key from [app.listvetted.com](https://app.listvetted.com/). New accounts include free credits. Unknown results are refunded automatically.

== External service ==

This plugin sends the email addresses entered on the forms you enable to the ListVetted API (https://api.listvetted.com) so they can be verified. Nothing else is sent except your API key and the plugin version. Data is sent only when a visitor submits an address on an enabled form, when you press "Test connection" in the settings, and, only if you start it yourself under Users > Verify emails, the email addresses of your existing users for a one-time bulk check.

* Service: [listvetted.com](https://listvetted.com/)
* Terms of service: https://listvetted.com/terms/
* Privacy policy: https://listvetted.com/privacy-policy/

== Installation ==

1. Upload the plugin and activate it.
2. Go to Settings > ListVetted and paste your API key.
3. Choose which forms to check and what to block, then press "Test connection".

== Frequently Asked Questions ==

= What happens if ListVetted is down or slow? =
The address is accepted. Your visitors are never blocked because of a timeout.

= Does it store email addresses? =
The plugin log stores only a masked version (for example j***@example.com) and a salted hash, and is deleted after 30 days. To save credits, the verdict for each checked address (status and risk flags only, never the address itself) is cached as a WordPress transient keyed by the hash, for the number of days set in Settings (one day for unknown results), then removed automatically.

= Does every check use a credit? =
Each new address uses one credit. Cached repeats do not. Results that come back unknown are refunded.

== Changelog ==

= 1.1.3 =
* Readme: contributors updated.

= 1.1.2 =
* Privacy: the result cache no longer stores email addresses.

= 1.1.1 =
* Fix: WooCommerce block checkout (the default checkout) is now verified too.

= 1.1.0 =
* New: Users > Verify emails checks all existing users in one bulk job and adds an Email check column and filters to the Users list. Nothing is deleted automatically.
* Fix: privacy policy link.

= 1.0.1 =
* The log now shows when a result came from the cache.

= 1.0.0 =
* First release.
