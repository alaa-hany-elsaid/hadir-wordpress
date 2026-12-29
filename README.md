# Hadir Chat for WordPress

A free WordPress and WooCommerce plugin that connects a site to [Hadir Chat](https://hadir.chat), the Arabic-first customer support inbox for WhatsApp, Instagram, Messenger, Telegram, email and live chat. It adds Hadir's chat window, turns form submissions into conversations, lets «حاضر AI» learn from the site's pages, offers WhatsApp login codes and, with WooCommerce, shows orders and carts in Hadir's conversations. Every option is chosen in the Hadir dashboard.

More: [hadir.chat/integrations/wordpress](https://hadir.chat/integrations/wordpress)

## Two builds

The plugin source is in `hadir-chat/`. `bin/build-zip.sh` packs it in two ways:

- `bin/build-zip.sh` makes `dist/hadir-chat.zip`, the copy downloaded from hadir.chat. It updates itself from Hadir's update server.
- `bin/build-zip.sh --wporg` makes `dist/hadir-chat-wporg.zip`, the WordPress.org copy. It has no updater and no `Update URI` header; WordPress.org serves its updates.

Neither build contains the tests, the end-to-end scripts or the repository tooling.

## License

GPL-2.0-or-later. See the plugin header in `hadir-chat/hadir-chat.php`.
