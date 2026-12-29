=== Hadir Chat – Live Chat, AI Replies and Store Orders ===
Contributors: hadirchat
Tags: live chat, chat, ai chatbot, woocommerce, customer support
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Live chat on your site, answered from your Hadir Chat inbox, with AI replies that learn from your pages and WooCommerce orders beside each chat.

== Description ==

Hadir Chat is a customer conversations inbox: your website chat, WhatsApp, Instagram, Messenger, Telegram and email in one place for your team. This plugin connects a WordPress site to it.

**This plugin is the connection to the Hadir Chat service** (see «External services» below). It needs a Hadir Chat account, and it does nothing until you connect your site on purpose. The settings live in your Hadir Chat dashboard; the plugin does only what is switched on there, and every automation starts off.

= For any site =

* **Live chat window** on your pages, in the page's language: Arabic right to left or English (WPML and Polylang aware). Include or exclude pages, on or off on phones.
* **«Contact us on» buttons** inside the chat window for the WhatsApp, Messenger, Telegram and Instagram accounts you connected in Hadir Chat.
* **Context for your team**: the page, the referrer and the visit's campaign tags, and for a logged-in user their name and email, verified with a signature computed on your server.
* **Forms as conversations**: submissions of the Contact Form 7, WPForms, Elementor Forms and Gravity Forms forms you pick open a conversation, with the visitor as a contact. Spam the form plugin caught is not sent.
* **AI replies that learn from your site**: the published pages and posts you choose become knowledge for «حاضر AI», Hadir Chat's assistant, and stay up to date as you edit them. Private, password-protected and noindex pages are left out. Your team decides whether AI replies are on.
* **A chat button inside a page**: a shortcode, a block and an Elementor widget.
* **Login codes**: log in without a password, verify a phone at registration, reset a password, or confirm a login in two steps, with a code sent on WhatsApp. If codes cannot be sent, the normal WordPress login keeps working.

= With WooCommerce =

These appear only when WooCommerce is active.

* **Orders beside the chat**: connect the store once (WooCommerce asks you to approve Hadir Chat) and your team sees each customer's orders and current cart in the conversation, changes an order's status, adds notes and sends a product link.
* **Phone check at checkout**: a code on WhatsApp, required or optional per payment method, for example for cash on delivery.
* **Abandoned cart**, with a consent box at checkout (classic and block checkout). Only shoppers who tick it are kept.
* **Notify me when available** on sold-out products, for shoppers who agree.

Compatible with WooCommerce High-Performance Order Storage and the block checkout.

= What is free and what needs a paid plan =

The plugin is free. Hadir Chat itself has a Free plan and paid plans, see https://hadir.chat/en/pricing.

* On every plan, the Free plan included: the live chat window, «Contact us on» buttons, visitor context, forms as conversations and the chat button.
* From the Start plan: login and checkout codes, abandoned cart, notify me when available, and AI learning from your site.
* Connecting a WooCommerce store uses one store of your Hadir Chat plan.
* Codes sent on WhatsApp are counted like any verification code in your plan; WhatsApp's own fees are charged by Meta to your WhatsApp Business account.

A feature that is not on your plan shows as unavailable on the plugin's page and does not run on your site. The service decides what a plan includes; nothing in the plugin is locked behind a key.

== External services ==

This plugin connects to the Hadir Chat service at https://app.hadir.chat, operated by Hadir Chat. Nothing is sent before a site administrator presses **Connect to Hadir**. What is sent, when, and why:

* **When you connect** (`/connect/wordpress`, `/api/wordpress/v1/exchange`): your site's address and the one-time connect code, so Hadir Chat can give your site its own access key. No WordPress password is sent or stored.
* **Settings, about every five minutes and when Hadir Chat says they changed** (`/api/wordpress/v1/config`): your site asks for its settings. The answer includes your website channel's identity secret, which stays on your server.
* **Once a day and after updates** (`/api/wordpress/v1/heartbeat`, `/api/wordpress/v1/site`): your site's name, the WordPress and plugin versions, whether WooCommerce is active, and the names of your forms, public post types, user roles and payment methods, so you can pick them in the dashboard.
* **Chat window, when switched on** (`/packs/js/sdk.js`, loaded by visitors' browsers): what visitors type in the chat, the page, the referrer and campaign tags, and for a logged-in user their name and email.
* **Forms, only the forms you pick** (`/api/wordpress/v1/events`): the submitted fields and the page address.
* **AI learning, when switched on** (`/api/wordpress/v1/events`): the title, link and text of the published pages of the types you choose, and a note when one is removed.
* **Codes, when switched on** (`/api/wordpress/v1/otp/…`): the phone number, the visitor's IP address and the code they type, so Hadir Chat can send and check the code. The code is never stored on your site.
* **WooCommerce store connection, on your click** (`/api/wordpress/v1/woocommerce/authorize`): WooCommerce's own approval screen gives Hadir Chat a key to read and update your orders, customers and products.
* **Abandoned cart, only after the shopper ticks the consent box** (`/api/wordpress/v1/events`): the shopper's phone or email, name, country and cart.
* **Notify me when available, only with the shopper's consent** (`/api/wordpress/v1/events`): the phone number and the product's name and link.
* **Update check, in the copy downloaded from hadir.chat only**: WordPress reads https://ota.hadir.chat/wordpress/hadir-chat.json with a plain request that carries nothing about your site.

Hadir Chat terms of use: https://hadir.chat/en/legal/terms. Privacy policy: https://hadir.chat/en/legal/privacy.

The plugin adds no tracking of its own and sends nothing to anyone else.

== Installation ==

1. Install **Hadir Chat** from Plugins, Add New, and activate it.
2. Open **Hadir Chat** in your admin menu and press **Connect to Hadir**.
3. Sign in to Hadir Chat (or create a free account), choose the account and the website channel, and press **Allow**. Then choose your options in the Hadir Chat dashboard: Settings, Integrations, WordPress.

If your host blocks the way back from Hadir Chat, paste the connect code shown there on the plugin's page.

== Frequently Asked Questions ==

= Do I need a Hadir Chat account? =

Yes. The plugin connects your site to Hadir Chat and does nothing on its own. You can create a free account at https://hadir.chat.

= Is it free? =

The plugin is free, and the live chat window works on Hadir Chat's Free plan. Login codes, abandoned cart, notify me when available and AI learning from your site need the Start plan or above. See https://hadir.chat/en/pricing.

= Does it work without WooCommerce? =

Yes. Every feature for any site works without WooCommerce. The store features appear only while WooCommerce is active, and come back without reconnecting if you switch it off and on.

= Does it support Arabic and right-to-left? =

Yes. The admin page and the chat window come in Arabic (right to left) and English, and the plugin ships with an Arabic translation.

= What data is sent, and when? =

Nothing until you connect. After that, only what the «External services» section lists, and the options you switch on in the dashboard decide the rest. Your WordPress passwords are never sent or stored.

= What if codes on WhatsApp cannot be sent? =

Your site's normal login, registration, password reset and checkout keep working, and the dashboard tells you why codes are not being sent.

= How do I disconnect or remove it? =

Press **Disconnect** on the plugin's page, or revoke the site in your Hadir Chat dashboard. Uninstalling the plugin also tells Hadir Chat the site is gone, removes the webhooks Hadir Chat added to WooCommerce, and deletes the plugin's settings and the phone numbers it verified. Your orders, products and customers are never touched.

= Where do I get help? =

Write to us from https://hadir.chat/en/contact, or from the chat in your Hadir Chat dashboard.

== Screenshots ==

1. The plugin's page in WordPress admin: connected, and what is switched on.
2. Connecting the site to Hadir Chat in one step.
3. The chat window on a store page, with «Contact us on» buttons.
4. A WooCommerce customer's order beside the conversation in the Hadir Chat inbox.
5. Login with a code sent on WhatsApp.
6. The plugin's page in Arabic, right to left.

== Changelog ==

= 1.0.5 =
* New name, «Hadir Chat – Live Chat, AI Replies and Store Orders», and a rewritten readme with every external service listed.
* Arabic translation updated.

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

= 1.0.5 =
New plugin name and readme; no change to how the plugin works.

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
