# «حاضر شات» — test on the owner's site, in Chrome

The owner signs in to wp-admin himself; everything else is clicked in Chrome,
one step at a time, with a screenshot (AR + EN where there is UI) for each
**Expected** line. Hadir side: **test account 46 or 47 only** — never a real
tenant. Before starting, on that account in Hadir (super admin): `hadir_wordpress`
on; for the store steps `hadir_stores` + the platform setting
`woocommerce_enabled`; for the code steps `hadir_verify` with the approved
authentication template on its WhatsApp number; for the AI step `hadir_ai` and
an assistant. Use a phone you can read (TEST PHONE) for every WhatsApp code.

Hadir paths below are under `https://app.hadir.chat/app/accounts/<46|47>/`.

## 0. Install

1. wp-admin → Plugins → Add New → Upload Plugin → `hadir-chat.zip` → Install → Activate.
   - **Expected:** «Hadir Chat – Live Chat, AI, WhatsApp Login & WooCommerce» (Arabic admin:
     «حاضر شات – …») active; a «حاضر شات» menu; nothing on the public site yet.

## 1. Connect

1. wp-admin → «حاضر شات» → «ربط مع حاضر».
   - **Expected:** Hadir's consent page «ربط <site> مع حاضر شات»; account 46/47 preselected
     (or choose it); channel «قناة موقع جديدة لـ <site>».
2. «سماح».
   - **Expected:** back in wp-admin: «رُبط موقعك بحاضر», account name shown, every row «متوقف».
   - **Check in Hadir:** Settings → Integrations → WordPress: the site listed, «آخر اتصال للإضافة»
     a few seconds ago, plugin 1.0.0. Inboxes: a new website channel named after the site.

## 2. Chat window and «تواصل معنا عبر»

1. Hadir → WordPress page: «نافذة المحادثة» on; channel = the new website channel; tick one
   connected WhatsApp and one other connected channel under «تواصل معنا عبر».
   - **Expected:** «حُفظ…».
2. Open the site's home page (a private window).
   - **Expected (within a minute):** Hadir's launcher; the chat opens in the page's language;
     section «تواصل معنا عبر» with the two channels; each opens wa.me / m.me / t.me / ig.me.
3. Hadir → «عدم إظهارها في هذه الصفحات»: `/checkout` → Save; open /checkout.
   - **Expected:** no launcher on /checkout, launcher elsewhere.
4. «إظهارها على الجوال» off; Chrome DevTools → phone size → reload.
   - **Expected:** no launcher on the phone size; turn it back on.
5. Logged in to WordPress, send a chat message.
   - **Check in Hadir:** the conversation's contact has the WordPress user's name and email
     (verified identity); conversation attributes show page_url, page_title, referrer/UTM
     (open the site once with `?utm_source=test`); on a product page, product_id/name/url.
6. View the page source.
   - **Expected:** no identity secret anywhere in the HTML.

## 3. Launcher inside a page

1. Edit a page → add the «Hadir Chat launcher» block (and, if Elementor is installed, the
   «Hadir Chat launcher» widget; or the `[hadir_chat_launcher]` shortcode) → publish.
   - **Expected:** the button on the page opens the chat window.

## 4. Forms (each one that is installed)

For Contact Form 7, WPForms, Elementor Pro Forms, Gravity Forms:

1. Make sure the site has one form with name, email, phone and message fields.
2. Hadir → WordPress → «النماذج ← محادثات»: tick the form (it appears after the plugin's daily
   report, or after reopening «حاضر شات» in wp-admin).
3. Submit the form on the site with TEST PHONE.
   - **Expected:** the form's own success message.
   - **Check in Hadir:** Conversations → a new conversation in the site's channel, the contact
     with TEST PHONE in E.164, the message «نموذج: <title>…» with the fields.
4. Submit the same form with obvious spam (if the form plugin has a spam filter) — no
   conversation. Submit an unticked form — no conversation.

## 5. «حاضر AI» learns from the site

1. Hadir → WordPress → «"حاضر AI" يتعلم من الموقع» on; types: Pages.
   - **Expected:** «الصفحات المتعلَّمة» rises over the next 15–30 minutes (full sync).
2. Publish a new page with a clear policy paragraph (returns, delivery).
   - **Check in Hadir:** «حاضر AI» → knowledge sources: the page, with its link; FAQs generated.
3. Ask «حاضر AI» in the chat window about that policy.
   - **Expected:** a correct answer citing the page.
4. Set the page to draft (or noindex in Yoast/Rank Math).
   - **Expected:** the source disappears from Hadir.

## 6. WhatsApp codes (Hadir Verify)

Turn each on in Hadir → WordPress → «رموز واتساب» as you reach it.

1. **Login:** on. wp-admin → Users → your test user → «Your WhatsApp number» → send → code →
   «Your WhatsApp number is saved». Log out → wp-login.php → «تسجيل الدخول عبر واتساب» →
   TEST PHONE → code.
   - **Expected:** signed in. An unknown number gets the same «if this number can be used here…»
     message and no WhatsApp message arrives.
   - **Check in Hadir:** Hadir Verify → logs: one code, source wordpress; usage counts it.
2. **Registration:** on (Settings → General → Anyone can register). wp-login.php?action=register
   (and My Account with WooCommerce) → phone → code → register.
   - **Expected:** without the code: «تحقق من رقمك على واتساب بالرمز لإنشاء حسابك.»; with it: the
     account is created and its profile shows the number.
3. **Reset:** on. Lost password → «استعد كلمة المرور برمز واتساب» → TEST PHONE → code.
   - **Expected:** WordPress's own «new password» screen.
4. **2FA:** tick «administrator». Log in with a password as an administrator who has the number.
   - **Expected:** «أكّد أنه أنت» page, a code arrives at once; after it, wp-admin.
5. **Rate limit:** press «send» 11 times within a minute.
   - **Expected:** «محاولات كثيرة…».
6. **Fallback:** in Hadir set Verify's daily cap to 0 (or remove `hadir_verify`), try a login code.
   - **Expected:** «رموز واتساب غير متاحة الآن. سجّل الدخول بكلمة المرور.»; the password login
     still works; 2FA lets the password login through.
   - **Check in Hadir:** WordPress page → amber note with the reason. Restore the cap.

## 7. WooCommerce (if active)

1. «حاضر شات» → «ربط متجر WooCommerce» → WooCommerce's approval page → Approve.
   - **Expected:** back in wp-admin «رُبط متجرك…».
   - **Check in Hadir:** Integrations → WooCommerce: the store, «بانتظار أول طلب», then orders of
     the last 90 days counted (no message sent to anyone).
2. Hadir → WooCommerce → tick the conversation's WhatsApp channel under «القنوات التي تقرأ…».
3. **Checkout code:** Hadir → «التحقق من الجوال عند الدفع»: «الدفع عند الاستلام» = «إلزامي».
   Checkout with COD:
   - **Expected:** the verify box; without the code the order is refused with
     «تحقق من رقم جوالك برمز واتساب…»; with it the order is placed. If the number has an
     account: «سجّل الدخول إلى حسابك» signs in.
4. **Order sync + webhooks:** after the order:
   - **Check in Hadir:** WooCommerce card «آخر حدث وصل» moves; the conversation's side panel shows
     the order (status in Arabic/English), the open cart while one exists, and the pinned order.
5. **Order action:** in the conversation → the order → «تغيير الحالة» → «مكتمل».
   - **Expected:** WooCommerce → Orders → the order is Completed; a customer note from Hadir
     appears on the order when sent as «للعميل».
6. **«إرسال منتج»:** search a product → «إرسال».
   - **Expected:** the message with name, price and link in the conversation (and on WhatsApp).
7. **COD question + notifications:** with «تأكيد الأوردرات» and «إشعارات العملاء» on for the store
   (store_notifications_woocommerce on the staging/installation), place a COD order.
   - **Expected:** the customer gets the COD question on WhatsApp; «تأكيد» moves the order to
     processing in WooCommerce; «طلب جديد» / status-change messages follow the rules.
8. **Abandoned cart:** «السلة المتروكة» on; at checkout check the line under the phone field
   («قد نذكّرك بسلتك على واتساب», no box), type TEST PHONE, leave.
   - **Check in Hadir:** the cart beside the contact's orders; the reminder after the delay
     (only if the abandoned-cart notification/journey is on); placing the order cancels it.
9. **Back in stock:** «أعلمني عند التوفر» on (and `hadir_back_in_stock`); on a sold-out product
   submit TEST PHONE with consent; restock it.
   - **Expected:** the back-in-stock journey message (if that journey is on).
10. Ask «فين طلبي؟» in WhatsApp.
    - **Expected:** «حاضر AI» answers with the order's status (only that customer's orders).

## 8. Disconnect and uninstall

1. «حاضر شات» → «فصل».
   - **Expected:** the launcher disappears from the site within seconds; codes stop.
   - **Check in Hadir:** WordPress page: the site is gone; the website channel and its
     conversations stay.
2. Connect again (step 1), then Plugins → Deactivate → Delete.
   - **Expected:** WordPress deletes the plugin.
   - **Check in Hadir:** WordPress page empty; WooCommerce card: the store disconnected;
     WooCommerce → Settings → Advanced → Webhooks: no Hadir webhooks left. WooCommerce orders,
     products and customers unchanged.
