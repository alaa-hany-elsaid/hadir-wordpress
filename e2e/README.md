# Hadir Chat: end-to-end test

A disposable WordPress + WooCommerce, with the plugin from `dist/hadir-chat.zip`,
connected to a **staging** Hadir, to check the whole path:
connect → webhooks → order sync → order action, both sides.

Not for a laptop: Hadir talks to the site over public HTTPS (WooCommerce's key
grant posts the keys to Hadir, Hadir registers webhooks and reads orders over
WooCommerce's REST API, and pings the plugin), so the site needs a real DNS name
and certificate. Run it on a throwaway Linux server.

## What you need

- A Linux server with Docker Compose v2, `curl`, `jq`, `unzip`, ports 80 and 443 open.
- A DNS name pointing at it (for example `wp-e2e.example.com`). Caddy gets the certificate.
- A **staging** Hadir (never production) where:
  - the platform setting `woocommerce_enabled` is on (super admin → platform settings);
  - the **test** account has `hadir_wordpress`, `hadir_stores` and room for one store
    (owner rule: test only on the test accounts);
  - you have an administrator access token on that account;
  - for the order-action step, a conversation on a channel of that account whose
    contact's phone is `TEST_PHONE`.
- The zip: `bin/build-zip.sh` in the repository (the runner builds it if missing).

## Run

```bash
cd e2e
cp .env.example .env      # fill in every value; .env is gitignored
./run-e2e.sh up           # WordPress, WooCommerce, the plugin, two products, COD on
./run-e2e.sh connect      # prints the two approvals to do in a browser
./run-e2e.sh check        # plugin connected, 4 Hadir webhooks active, Hadir sees the store
./run-e2e.sh order        # a COD order → «آخر حدث وصل» moves, the order is synced
./run-e2e.sh action       # «تم التسليم» + a customer note from Hadir → read back in WooCommerce
./run-e2e.sh chat         # chat window on /, not on /checkout, no identity secret in the page, «تواصل معنا عبر»
./run-e2e.sh forms        # a Contact Form 7 submission → a conversation (WPForms Lite installed too)
./run-e2e.sh knowledge    # a published page → «حاضر AI» document; unpublished → removed
./run-e2e.sh otp          # WhatsApp login (type the code you got), unknown number, rate limit (429)
./run-e2e.sh fallback     # with codes unavailable: fallback answer, reason in Hadir, password login intact
./run-e2e.sh cod          # COD checkout verification + COD question + notifications (guided, manual)
./run-e2e.sh down         # removes containers AND volumes
```

Each step stops with `FAIL: …` and a non-zero exit when what it checks is not true.

For `otp` the staging account also needs «حاضر Verify» (`hadir_verify`) with an approved
authentication template on its WhatsApp number, and `TEST_PHONE` must be a WhatsApp number you
can read. For `fallback`, first make codes unavailable on staging (daily cap 0 in Hadir Verify, or
the flag off). Elementor Pro and Gravity Forms are paid plugins: with a licence, add a form, pick it
on the WordPress page in Hadir and submit once; the conversation must appear like the CF7 one.

## What is checked where

| Step | WordPress side | Hadir side |
|---|---|---|
| connect | the plugin holds a site token (never printed) and the account name | the site row, its website channel |
| WooCommerce connect | WooCommerce created a REST key for Hadir; 4 webhooks (order.created/updated/deleted, product.updated) | the store, 90 days of orders backfilled with no message sent |
| order | a COD order for `TEST_PHONE` | the signed webhook arrived («آخر حدث وصل»), the order re-read and kept |
| action | the order is `completed`; a customer note exists | the action is logged in the order's timeline |

Also worth checking by hand while it runs (screenshots for the report):

- Hadir → the conversation: the pinned order card and the customer's orders panel show the
  WooCommerce order with its status in Arabic and English.
- Hadir → Settings → Integrations → WordPress: turn on the chat window and the WhatsApp
  button; within a minute (the ping) the site shows both; add `/checkout` to the excluded
  pages and check it disappears there.
- With «السلة المتروكة» on: the checkout shows one notice line under the phone field (no box);
  type a phone, leave;
  the cart appears as a `cart.abandoned` store event; place an order and it is recovered.
- With «أعلمني عند التوفر» on (and `hadir_back_in_stock` on the account): the sold-out product
  shows the form; restock it (`wp wc product update <id> --stock_quantity=5`) and the request
  is answered through the back-in-stock journey.

## Clean up

`./run-e2e.sh down`, then disconnect the store and the site in the staging Hadir if they
are still listed, and delete the server.
