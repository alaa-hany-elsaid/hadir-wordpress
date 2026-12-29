#!/usr/bin/env bash
# Hadir Chat end to end, on a Linux server (README.md):
#
#   ./run-e2e.sh up        WordPress + WooCommerce + the plugin zip, two products
#                          (one in stock, one sold out), cash on delivery on
#   ./run-e2e.sh connect   prints the two manual approvals (Hadir, WooCommerce)
#   ./run-e2e.sh check     the site is connected, Hadir's webhooks are on WooCommerce
#   ./run-e2e.sh order     a COD order on the store → Hadir's «آخر حدث وصل» moves
#                          and the order is synced
#   ./run-e2e.sh action    «تم التسليم» + a customer note from Hadir's order
#                          actions API → read back from WooCommerce
#   ./run-e2e.sh chat      the chat window, «تواصل معنا عبر», page rules, identity
#   ./run-e2e.sh forms     Contact Form 7 + WPForms Lite submissions → conversations
#                          (Elementor Pro and Gravity Forms are paid: manual, README)
#   ./run-e2e.sh knowledge a page → «حاضر AI» document; noindex/draft → removed
#   ./run-e2e.sh otp       WhatsApp codes: login, registration, reset, 2FA, rate limit
#                          (reads the code you received on TEST_PHONE from stdin)
#   ./run-e2e.sh fallback  codes unavailable → the site's normal flow still works
#   ./run-e2e.sh cod       COD checkout: phone verification required; COD question
#   ./run-e2e.sh down      removes everything (containers and volumes)
#
# Needs docker compose v2, curl and jq. Reads .env (see .env.example). Prints
# no token: the Hadir token is only ever in a header.
set -euo pipefail
cd "$(dirname "$0")"
[ -f .env ] || { echo "copy .env.example to .env and fill it in" >&2; exit 2; }
set -a; . ./.env; set +a

compose() { docker compose --env-file .env "$@"; }
wp() { compose run --rm -T wpcli --path=/var/www/html --url="https://${WP_DOMAIN}" "$@"; }
hadir() {
  local method=$1 path=$2; shift 2
  curl -fsS -X "$method" "${HADIR_BASE_URL}/api/v1/accounts/${HADIR_ACCOUNT_ID}${path}" \
    -H "api-access-token: ${HADIR_API_TOKEN}" -H 'Content-Type: application/json' "$@"
}
step() { printf '\n== %s\n' "$*"; }
fail() { echo "FAIL: $*" >&2; exit 1; }

up() {
  [ -f ../dist/hadir-chat.zip ] || (cd .. && bin/build-zip.sh)
  step "containers"
  compose up -d db wordpress caddy
  for _ in $(seq 1 60); do wp core is-installed >/dev/null 2>&1 && break; wp db check >/dev/null 2>&1 && break; sleep 2; done
  step "WordPress"
  wp core is-installed >/dev/null 2>&1 || wp core install --url="https://${WP_DOMAIN}" --title="Hadir E2E" \
    --admin_user="${WP_ADMIN_USER}" --admin_password="${WP_ADMIN_PASSWORD:?}" --admin_email="${WP_ADMIN_EMAIL}" --skip-email
  wp rewrite structure '/%postname%/' --hard
  step "WooCommerce"
  wp plugin install woocommerce --activate
  wp option update woocommerce_default_country 'SA'
  wp option update woocommerce_currency 'SAR'
  wp wc payment_gateway update cod --enabled=true --user="${WP_ADMIN_USER}" >/dev/null
  step "Hadir Chat ($(unzip -p ../dist/hadir-chat.zip hadir-chat/hadir-chat.php | sed -n 's/^ \* Version: *//p'))"
  wp plugin install /hadir-dist/hadir-chat.zip --force --activate
  step "products"
  wp wc product create --name='عطر عود (E2E)' --regular_price=200 --manage_stock=true --stock_quantity=50 --user="${WP_ADMIN_USER}" --porcelain
  wp wc product create --name='عطر ورد (E2E, sold out)' --regular_price=150 --manage_stock=true --stock_quantity=0 --user="${WP_ADMIN_USER}" --porcelain
  echo "https://${WP_DOMAIN}/wp-admin/ is up"
}

connect() {
  cat <<TXT
Manual, in a browser (approvals are deliberately human):
  1. https://${WP_DOMAIN}/wp-admin/admin.php?page=hadir-chat  (log in as ${WP_ADMIN_USER})
  2. «Connect to Hadir» → sign in to ${HADIR_BASE_URL} with the TEST account → pick it → «سماح».
     Back in WordPress: "Your site is connected to Hadir".
  3. «Connect WooCommerce store» → WooCommerce's approval page → Approve.
     Back in WordPress: "Your WooCommerce store is connected".
  4. In Hadir: Settings → Integrations → WooCommerce → tick the conversation's channel
     (so the order panel reads this store). Then: ./run-e2e.sh check
TXT
}

check() {
  step "plugin connected"
  account=$(wp option get hadir_chat_account --format=json | jq -r '.name // empty')
  [ -n "$account" ] || fail "the plugin is not connected"
  echo "Hadir account: $account"
  step "Hadir's webhooks on WooCommerce"
  hooks=$(wp wc webhook list --user="${WP_ADMIN_USER}" --format=json | jq '[.[] | select(.delivery_url | contains("/webhooks/woocommerce/")) | select(.status == "active")] | length')
  [ "$hooks" -ge 4 ] || fail "expected 4 active Hadir webhooks, found $hooks"
  echo "$hooks active"
  step "Hadir sees the store"
  hadir GET /woocommerce_stores | jq -e --arg d "$WP_DOMAIN" '.stores[] | select(.site == $d) | {status, orders_count, last_event_at}'
}

order() {
  before=$(hadir GET /woocommerce_stores | jq -r --arg d "$WP_DOMAIN" '.stores[] | select(.site == $d) | .last_event_at // ""')
  product=$(wp wc product list --search='عطر عود' --user="${WP_ADMIN_USER}" --field=id | head -1)
  step "a COD order for ${TEST_PHONE}"
  id=$(wp wc shop_order create --user="${WP_ADMIN_USER}" --status=processing --payment_method=cod --payment_method_title='الدفع عند الاستلام' \
    --billing="{\"first_name\":\"اختبار\",\"last_name\":\"E2E\",\"phone\":\"${TEST_PHONE}\",\"email\":\"e2e-buyer@example.com\",\"country\":\"SA\"}" \
    --line_items="[{\"product_id\":${product},\"quantity\":1}]" --porcelain)
  echo "order #$id"
  echo "$id" > .last-order
  # WooCommerce delivers webhooks through Action Scheduler (WP-Cron): run it.
  for _ in $(seq 1 30); do
    wp action-scheduler run --hooks=woocommerce_deliver_webhook_async >/dev/null 2>&1 || wp cron event run --due-now >/dev/null 2>&1 || true
    after=$(hadir GET /woocommerce_stores | jq -r --arg d "$WP_DOMAIN" '.stores[] | select(.site == $d) | .last_event_at // ""')
    [ -n "$after" ] && [ "$after" != "$before" ] && break
    sleep 5
  done
  [ "${after:-}" != "$before" ] || fail "«آخر حدث وصل» did not move"
  echo "«آخر حدث وصل»: $after"
  hadir GET /woocommerce_stores | jq -e --arg d "$WP_DOMAIN" '.stores[] | select(.site == $d) | select(.orders_count >= 1) | .orders_count'
}

action() {
  id=$(cat .last-order 2>/dev/null) || fail "run ./run-e2e.sh order first"
  [ -n "${HADIR_CONVERSATION_DISPLAY_ID:-}" ] || fail "set HADIR_CONVERSATION_DISPLAY_ID"
  store=$(hadir GET /woocommerce_stores | jq -r --arg d "$WP_DOMAIN" '.stores[] | select(.site == $d) | .id')
  base="/conversations/${HADIR_CONVERSATION_DISPLAY_ID}/order_actions"
  step "context"
  version=$(hadir GET "${base}/context?store_integration_id=${store}&order_id=${id}" | jq -r '.order.version')
  [ -n "$version" ] && [ "$version" != null ] || fail "no order context (is the channel linked to the store and the contact's phone ${TEST_PHONE}?)"
  step "«تم التسليم» from Hadir"
  hadir POST "$base" -d "{\"store_integration_id\":${store},\"order_id\":\"${id}\",\"kind\":\"status\",\"version\":\"${version}\",\"params\":{\"status\":\"completed\"}}" | jq -e '.payload.state'
  sleep 3
  status=$(wp wc shop_order get "$id" --field=status --user="${WP_ADMIN_USER}")
  [ "$status" = completed ] || fail "WooCommerce says $status"
  echo "WooCommerce: completed"
  step "a customer note from Hadir"
  version=$(hadir GET "${base}/context?store_integration_id=${store}&order_id=${id}" | jq -r '.order.version')
  hadir POST "$base" -d "{\"store_integration_id\":${store},\"order_id\":\"${id}\",\"kind\":\"note\",\"version\":\"${version}\",\"params\":{\"text\":\"E2E note from Hadir\",\"visibility\":\"public\"}}" | jq -e '.payload.state'
  sleep 3
  wp wc shop_order_note list "$id" --user="${WP_ADMIN_USER}" --format=json | jq -e '[.[] | select(.note | contains("E2E note from Hadir")) | select(.customer_note == true)] | length == 1' >/dev/null || fail "the note is not on the order"
  echo "WooCommerce: customer note present"
}

site_json() { hadir GET /wordpress_sites | jq --arg d "$WP_DOMAIN" '.sites[] | select(.host == $d)'; }
site_id() { site_json | jq -r '.id'; }
site_set() { hadir PATCH "/wordpress_sites/$(site_id)" -d "{\"site\":$1}" >/dev/null; sleep 5; }
ajax() { curl -fsS -c .cookies -b .cookies "https://${WP_DOMAIN}/wp-admin/admin-ajax.php" "$@"; }
nonce() { curl -fsS -c .cookies -b .cookies "https://${WP_DOMAIN}/wp-login.php?action=hadir_chat_login" | sed -n 's/.*"nonce":"\([a-f0-9]*\)".*/\1/p' | head -1; }

chat() {
  step "chat window on, a website channel, one connected channel for «تواصل معنا عبر»"
  inbox=$(hadir GET /wordpress_sites | jq -r '.channels[0].id')
  channel=$(hadir GET /wordpress_sites | jq -r '[.contact_channels[] | select(.connected)][0].id // empty')
  site_set "{\"widget\":true,\"inbox_id\":${inbox},\"contact_channel_ids\":[${channel:-}],\"excluded_pages\":[\"/checkout\"]}"
  page=$(curl -fsS "https://${WP_DOMAIN}/")
  grep -q 'hadirChatWidget' <<<"$page" || fail "the widget is not on the home page"
  ! grep -q 'identity_secret' <<<"$page" || fail "the identity secret reached the page"
  ! curl -fsS "https://${WP_DOMAIN}/checkout/" | grep -q 'hadirChatWidget' || fail "the widget shows on an excluded page"
  echo "widget on /, not on /checkout, no secret in the page"
  [ -n "${channel:-}" ] && echo "«تواصل معنا عبر» channel ${channel}: open the chat on / and check the button (screenshot)"
}

forms() {
  step "Contact Form 7 + WPForms Lite"
  wp plugin install contact-form-7 wpforms-lite --activate >/dev/null
  wp cron event run hadir_chat_heartbeat >/dev/null 2>&1 || true
  form=$(wp post list --post_type=wpcf7_contact_form --field=ID | head -1)
  site_set "{\"forms\":[\"cf7:${form}\"]}"
  before=$(hadir GET "/conversations?status=all" | jq '.data.meta.all_count // 0')
  curl -fsS -X POST "https://${WP_DOMAIN}/wp-json/contact-form-7/v1/contact-forms/${form}/feedback" \
    -F "_wpcf7=${form}" -F "_wpcf7_unit_tag=wpcf7-f${form}-o1" -F 'your-name=اختبار E2E' -F 'your-email=e2e-form@example.com' \
    -F 'your-subject=E2E' -F 'your-message=رسالة من نموذج الاختبار' | jq -e '.status == "mail_sent"' >/dev/null || fail "CF7 did not accept the form"
  wp cron event run --due-now >/dev/null 2>&1 || true
  sleep 5
  after=$(hadir GET "/conversations?status=all" | jq '.data.meta.all_count // 0')
  [ "$after" -gt "$before" ] || fail "no conversation from the form"
  echo "a conversation per CF7 submission ($before → $after). WPForms: add a form in wp-admin, pick it in Hadir, submit once (README)."
}

knowledge() {
  step "«حاضر AI» learns a page"
  site_set '{"knowledge":{"enabled":true,"post_types":["page"]}}'
  id=$(wp post create --post_type=page --post_status=publish --post_title='سياسة الاسترجاع E2E' \
    --post_content='يمكنك استرجاع أي منتج خلال 14 يوماً من الاستلام بشرط أن يكون بحالته الأصلية ومعه الفاتورة.' --porcelain)
  wp cron event run --due-now >/dev/null 2>&1 || true
  sleep 10
  pages=$(site_json | jq '.knowledge.pages')
  [ "$pages" -ge 1 ] || fail "the page did not reach Hadir AI"
  echo "pages learned: $pages — ask «حاضر AI» about returns in the chat and check it cites the page (screenshot)"
  wp post update "$id" --post_status=draft >/dev/null
  wp cron event run --due-now >/dev/null 2>&1 || true
  sleep 5
  [ "$(site_json | jq '.knowledge.pages')" -lt "$pages" ] || fail "an unpublished page stayed in Hadir AI"
  echo "unpublished → removed"
}

read_code() { printf 'Code received on %s: ' "$TEST_PHONE" >&2; read -r code; echo "$code"; }

otp() {
  step "WhatsApp codes on: login, registration, reset, 2FA (administrator)"
  site_set '{"otp":{"login":true,"register":true,"reset":true,"two_factor_roles":["administrator"]}}'
  user=$(wp user create e2e-otp e2e-otp@example.com --role=subscriber --porcelain 2>/dev/null || wp user get e2e-otp --field=ID)
  wp user meta update "$user" hadir_chat_phone "$TEST_PHONE" >/dev/null
  rm -f .cookies; n=$(nonce)
  step "login"
  ajax -d "action=hadir_chat_otp_send&nonce=$n&purpose=login&phone=$TEST_PHONE" | jq -e '.success' >/dev/null || fail "send refused"
  ajax -d "action=hadir_chat_otp_verify&nonce=$n&code=$(read_code)" | jq -e '.data.redirect' >/dev/null || fail "the code did not sign in"
  echo "signed in with WhatsApp"
  step "an unknown number gets the same answer and no message"
  rm -f .cookies; n=$(nonce)
  ajax -d "action=hadir_chat_otp_send&nonce=$n&purpose=login&phone=+966500000001" | jq -e '.success' >/dev/null || fail "unknown number answered differently"
  step "rate limit: 11 sends in a minute"
  for _ in $(seq 1 11); do code=$(curl -s -o /dev/null -w '%{http_code}' -c .cookies -b .cookies "https://${WP_DOMAIN}/wp-admin/admin-ajax.php" \
    -d "action=hadir_chat_otp_send&nonce=$n&purpose=login&phone=+966500000001"); done
  [ "$code" = 429 ] || fail "no rate limit (last answer $code)"
  echo "429 after 10"
  cat <<TXT
Manual, in a browser (screenshots): registration (wp-login.php?action=register: the account is created only after
the code), reset (wp-login.php?action=hadir_chat_reset → the reset form opens), 2FA (log in as an administrator whose
profile has TEST_PHONE verified → the code page, then wp-admin).
TXT
}

fallback() {
  step "codes unavailable → the normal flow (set the staging account's Verify daily cap to 0, or remove hadir_verify)"
  rm -f .cookies; n=$(nonce)
  ajax -d "action=hadir_chat_otp_send&nonce=$n&purpose=login&phone=$TEST_PHONE" | jq -e '.data.fallback == true' >/dev/null || fail "no fallback answer"
  site_json | jq -e '.otp_fallback.error' || fail "the WordPress page does not say why"
  curl -fsS "https://${WP_DOMAIN}/wp-login.php" | grep -q 'user_pass' || fail "the password login is gone"
  echo "fallback answered, reason on the WordPress page, password login intact"
}

cod() {
  step "COD checkout needs the phone verified; COD question on WhatsApp («تأكيد الأوردرات» on the staging account)"
  site_set '{"otp":{"checkout":{"cod":"required"}}}'
  cat <<TXT
Manual, in a browser (screenshots): add the in-stock product to the cart, checkout with cash on delivery:
  - without the code → «Verify your phone with the WhatsApp code to use this payment method»
  - with the code → the order is placed; Hadir asks the customer on WhatsApp to confirm (COD question)
  - answer «تأكيد» → the order moves to processing in WooCommerce (./run-e2e.sh check shows the event)
Notifications: switch on «طلب جديد» in Hadir → Integrations → WooCommerce («إشعارات العملاء»,
store_notifications_woocommerce on the staging installation), place another order, see the message.
TXT
}

down() { compose down -v; rm -f .last-order .cookies; }

case "${1:-}" in
  up|connect|check|order|action|chat|forms|knowledge|otp|fallback|cod|down) "$1" ;;
  *) sed -n '2,23p' "$0"; exit 2 ;;
esac
