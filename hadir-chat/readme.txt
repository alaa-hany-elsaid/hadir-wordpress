=== Hadir Chat – Live Chat, AI, WhatsApp Login & WooCommerce ===
Contributors: hadirchat
Tags: live chat, whatsapp, woocommerce, otp, arabic
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Hadir's chat window with your WhatsApp, Messenger, Telegram and Instagram, forms into conversations, AI that learns your pages, WhatsApp login and WooCommerce.

== Description ==

**حاضر شات – Live Chat, AI, WhatsApp Login & WooCommerce**

Hadir Chat connects your site to your [Hadir](https://hadir.chat) account, the Arabic-first customer support inbox for WhatsApp, Instagram, Messenger, Telegram, email and your website. **This plugin connects to the Hadir service** (see "External services" below) and does nothing without a Hadir account.

The plugin is deliberately thin. Every option is chosen in your Hadir dashboard (Settings, Integrations, WordPress) and the plugin does only what Hadir has switched on for your site. Every automation and every WhatsApp-code option starts off.

**For any site**

* **Live chat**: your Hadir website channel's chat window, in the page's language (Arabic right-to-left or English; WPML and Polylang aware). Available on every Hadir plan, the Free plan included.
* **«Contact us on» inside the chat window**: buttons for the WhatsApp, Messenger, Telegram and Instagram channels you connected in Hadir, each opening a chat on that app.
* **Where it shows**: pages to include or exclude, and on or off on phones, chosen in Hadir.
* **Visitor context for your team**: the page, the referrer and the visit's UTM tags, and for a logged-in user their name and email, verified with the chat's identity signature (computed on your server; the secret never reaches a browser).
* **Forms into conversations**: Contact Form 7, WPForms, Elementor Forms and Gravity Forms submissions of the forms you pick open a conversation in Hadir, with the visitor as a contact. Spam the form plugin caught is never sent.
* **Hadir AI learns from your site**: the published pages and posts you choose become knowledge for Hadir AI, kept up to date as you edit them, with each answer citing the page. Private, password-protected and noindex pages are left out.
* **A chat button inside a page**: the `[hadir_chat_launcher]` shortcode, a block and an Elementor widget.
* **WhatsApp login (Hadir Verify)**: log in without a password, verify the phone at registration, reset a password and confirm a login in two steps for the roles you choose, all with a code on WhatsApp. The `[hadir_chat_whatsapp_login]` shortcode and a block place the login anywhere. If codes cannot be sent, your site's normal password login keeps working: nobody is locked out.

**With WooCommerce** (only when WooCommerce is active)

* **Orders in Hadir**: connect the store once (WooCommerce asks you to approve Hadir) and your team sees each customer's orders and current cart in the conversation, changes an order's status and adds notes from there, and sends a product from your catalogue. Connecting a store uses one store of your Hadir plan.
* **Phone verification at checkout**: a WhatsApp code, required or optional per payment method (for example required for cash on delivery), with a quick sign-in when the number has an account.
* **Abandoned cart**: on the classic checkout and the block checkout, like Salla, Zid and other stores: once a shopper types a phone or an email and leaves, the cart is kept for the reminder. One short line under the phone field says the store may remind them on WhatsApp. Hadir keeps opt-outs, quiet hours and daily and weekly limits.
* **Notify me when available**: a form on sold-out products; shoppers who agree are told once when it is back.
* **On a product page** the chat opens with the product as context for your team.

Arabic and English, right-to-left ready. Compatible with WooCommerce High-Performance Order Storage and the block checkout.

= Connecting =

1. Install and activate the plugin.
2. Open **Hadir Chat** in your admin and press **Connect to Hadir**.
3. Sign in to Hadir if needed, choose the account and the website channel, and press **Allow**.

No WordPress or Hadir password is stored: Hadir gives your site its own access key, which you can revoke from the plugin (**Disconnect**) or from Hadir. If your host blocks the way back from Hadir, paste the connect code on the same page.

= Updates =

The copy of the plugin downloaded from hadir.chat receives its updates from ota.hadir.chat through the standard WordPress updates screen. WordPress checks that each update package matches its published SHA-256 checksum before installing it, and does not install a package that does not match. The copy from WordPress.org is updated by WordPress.org.

== External services ==

This plugin connects your site to the Hadir service (https://hadir.chat), operated by Hadir. It is required for the plugin to do anything.

* **When you connect**: your site's address and the one-time connect code are sent to Hadir, which answers with your site's access key.
* **About every five minutes, and when Hadir tells your site its settings changed**: your site asks Hadir for its settings (signed by Hadir). The answer includes your website channel's identity secret, which stays on your server.
* **Once a day and after updates**: your site's name, WordPress and plugin versions, whether WooCommerce is active, and the names of your forms, public post types, user roles and payment methods (for the pickers in Hadir).
* **Chat window (when switched on)**: your visitors' browsers load Hadir's chat window script from your Hadir installation. What visitors type, the page, referrer and UTM tags, and a logged-in user's name and email are sent to Hadir.
* **Forms (only the forms you pick)**: the submitted fields and the page address.
* **Hadir AI learning (when switched on)**: the title, link and text of the published pages of the types you choose, and a note when one is removed.
* **WhatsApp codes (when switched on)**: the phone number, the visitor's IP address and the code they type are sent to Hadir, which sends and checks the code on WhatsApp. The code is never stored on your site.
* **Abandoned cart (once the shopper types a phone or an email at checkout)**: the shopper's phone or email, name, country and cart.
* **Notify me when available (only with the shopper's consent)**: the phone number, the product's name and link.
* **Update check (the copy downloaded from hadir.chat only)**: about every six hours WordPress reads https://ota.hadir.chat/wordpress/hadir-chat.json with a plain request that carries no information about your site, and downloads the update package from ota.hadir.chat when you update.

Hadir's terms: https://hadir.chat/en/terms. Hadir's privacy policy: https://hadir.chat/en/privacy.

The plugin collects nothing for itself and has no tracking.

== Frequently Asked Questions ==

= Where are the settings? =

In your Hadir dashboard: Settings, Integrations, WordPress. The plugin's own page shows whether your site is connected, which Hadir account, and what is switched on.

= Does a site use a store of my Hadir plan? =

No. The plugin works on every Hadir plan, the Free plan included (WhatsApp codes, abandoned cart, notify me when available and Hadir AI learning from the site start on the Start plan); a site is a website channel, and only connecting its WooCommerce store uses a store of your plan.

= What if WhatsApp codes cannot be sent? =

Your site's normal login, registration, password reset and checkout keep working, and your Hadir dashboard tells you why codes are not being sent. Codes are counted and priced like any Hadir Verify code in your plan.

= What happens when I uninstall the plugin? =

Hadir is told the site is gone (which also disconnects its WooCommerce store in Hadir), the webhooks Hadir added to WooCommerce are removed, and the plugin's own settings and the WhatsApp numbers it verified are deleted. Your orders, products and customers are never touched.

== Screenshots ==

1. The Hadir Chat page in your admin: connected, and what Hadir has switched on.
2. The chat window with «Contact us on» WhatsApp, Messenger, Telegram and Instagram.
3. The WordPress page in Hadir's dashboard, where every option is chosen.
4. Log in with WhatsApp: the number, then the code.
5. Phone verification at checkout for cash on delivery.
6. A WooCommerce customer's orders and open cart inside a Hadir conversation.
7. A form submission arriving as a conversation in Hadir.

== Changelog ==

= 1.1.0 =
* One-action setup: «Connect with Hadir», then «Allow», and the site's chat is live, in the site's own colour, greeting and name, in a channel your team sees. On a WooCommerce site one more «Approve», and «Turn on the basics» for order messages.
* A signed-in WooCommerce customer is told to Hadir, signed on your server, so Hadir AI can answer about their own orders without a one-time code. The identity is asked after each page load and never written into a page, so a page cache can never show one customer's identity to another visitor; it is cleared on sign-out. The phone number is no longer sent.
* Hadir AI learns every page again after learning is switched off and on, or after a reconnect.
* The store's name, address, e-mail and opening hours (through the hadir_chat_company_facts filter) go to Hadir AI once per change.
* Page titles and product names reach the conversation as plain text (no «&#8211;»).

= 1.0.6 =
* Abandoned cart works like on Salla and Zid: no consent box at checkout. Once a shopper types a phone or an email and leaves, the cart goes to Hadir for the reminder, on the classic and the block checkout. One short line under the phone field says the store may remind them on WhatsApp. Hadir keeps opt-outs, quiet hours and the daily and weekly limits.
* «أعلمني عند التوفر» is unchanged.

= 1.0.4 =
* Abandoned cart now works on WooCommerce's block checkout (Cart & Checkout blocks) too: once the shopper ticks the consent box and types a phone or an email, the cart is reported to Hadir as on the classic checkout. Nothing is sent without the tick, and nothing runs when abandoned cart is not on your Hadir plan. Carts with an email and no phone are reported on both checkouts.

= 1.0.3 =
* Settings: a feature that is not on your Hadir plan (WhatsApp codes, abandoned cart, notify me when available, Hadir AI learning from the site) shows greyed with «Available from the Start plan», and the verification template card is hidden while WhatsApp codes are not on your plan. Readme: the plugin is available on every Hadir plan, the Free plan included. A locked feature never runs on the site; normal WordPress login and registration are untouched.

= 1.0.2 =
* WhatsApp login: a «Create verification template» button in the settings creates the verification template in your own WhatsApp Business account, once, on your click; its review status (and Meta's reason if rejected) shows in the settings. Normal WordPress login keeps working whatever the status.

= 1.0.1 =
* Readme: the plugin is available on Hadir's Start, Growth and Business plans (not the Free plan); FAQ wording on sites and stores.

= 1.0.0 =
* One-click connect to Hadir (no password stored), disconnect, and a connect code for hosts that block the way back.
* Hadir's chat window in the page's language (WPML, Polylang), with «Contact us on» WhatsApp, Messenger, Telegram and Instagram inside it; include/exclude pages; on or off on phones.
* Visitor context for your team: page, referrer, UTM tags, the product on a product page, and a logged-in user's verified identity.
* Forms into conversations: Contact Form 7, WPForms, Elementor Forms, Gravity Forms.
* Hadir AI learns from your published pages and posts.
* Chat launcher: shortcode, block and Elementor widget.
* WhatsApp codes through Hadir Verify: login, registration, password reset, two-step login, and WooCommerce checkout per payment method; never a lockout.
* WooCommerce: store connect, orders and the current cart in Hadir's conversations, order actions, abandoned cart with consent, notify me when available.
* WooCommerce detected at runtime: switching WooCommerce off keeps every WordPress feature, switching it back on restores the store features without reconnecting.
* Updates from ota.hadir.chat in the standard WordPress updates screen, each package checked against its published SHA-256 checksum.

== Upgrade Notice ==

= 1.0.6 =
Abandoned cart reminders for every shopper who leaves checkout, without a consent box.

= 1.0.4 =
Abandoned cart on the WooCommerce block checkout.

= 1.0.3 =
Shows the features that are not on your Hadir plan as locked in the settings.

= 1.0.2 =
Adds the «Create verification template» button for WhatsApp login.

= 1.0.1 =
Readme corrections only; no change to how the plugin works.

= 1.0.0 =
First release.
