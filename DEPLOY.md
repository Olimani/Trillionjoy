# Auto-deploy: how it works

Every time you push (or edit a file on github.com and commit) to the `main` branch,
GitHub Actions uploads the site to your hosting account over FTP. Only changed files are sent.
It runs in three stages, shown under the repo's **Actions** tab:

1. **Build**: generates the page copies (`/collection`, `/contact`, ...) and the server price list from `index.html`
   with `make-pages.py`, and records a checksum of every file.
2. **Tests**: tests that exact build on PHP 8.5 with MariaDB and with MySQL.
3. **Upload**: uploads that exact same build (its checksums are checked again first). Nothing is regenerated in between.

If any test fails, nothing is uploaded and the live site stays as it was. Pushes to other branches run the
build and tests only and never upload. A green tick on the run means the site is live.
**A change takes about 5 minutes to appear on the site** (sometimes up to 10 when GitHub is busy).

## One-time setup
1. In your hosting control panel, create an FTP account limited to the site's domain folder
   (on Go54 DirectAdmin: FTP Management; the account in use is `deploy@trillionjoy.ng`). Note the FTP host, username and password.
2. In GitHub: repo > Settings > Secrets and variables > Actions > New repository secret. Add:

| Secret | Value |
|---|---|
| `FTP_SERVER` | FTP host, e.g. `ftp.trillionjoy.ng` or `mail.trillionjoy.ng` |
| `FTP_USERNAME` | the FTP username |
| `FTP_PASSWORD` | the FTP password |
| `FTP_DIR` | (optional) folder to upload to, default `public_html/`. Must end in `/` |
| `FTP_PROTOCOL` | (optional) `ftps` (default), `ftp` or `sftp` |
| `FTP_APP_DIR` | (optional, online orders only) folder for the order backend, e.g. `./` or `trillionjoy_app/`. While it is not set, the backend is not uploaded. See "Online orders" below |
| `FTP_APP_USERNAME` / `FTP_APP_PASSWORD` | (optional) a second FTP account for the backend folder. If not set, the main FTP account is used |

3. Actions tab > "Deploy to hosting" > Run workflow (or push any change). Done.

## Updating the site later
Edit `index.html` or replace images in `images/` (on github.com: open file > pencil icon > Commit).
That is all: the build regenerates every page copy from your edited `index.html`, so you do not need to run
anything yourself. The site updates in about 5 minutes. The run's summary page lists the page copies it
regenerated; the copies stored in GitHub may stay older than `index.html`, which is harmless because the
upload always uses the freshly built ones. To change prices or hamper contents, edit the `__HAMPERS` data
inside `index.html`, plus the matching text in the page.

## If it fails
- Login error: wrong FTP host, username or password.
- Files land in the wrong place: fix `FTP_DIR` (e.g. `public_html/` for the main domain).
- Timeout: try `FTP_PROTOCOL` = `ftp`, or ask your host which protocol they support.

## Clean page addresses (no #)
`trillionjoy.ng/collection`, `/our-story`, `/corporate-gifting` and `/contact` are real folders generated from `index.html` by `make-pages.py`.
The deploy workflow regenerates them from `index.html` every time, so after editing `index.html` on github.com you do not need to do anything else.
If you edit on your own computer, you can run `python3 make-pages.py` to refresh the copies in GitHub too (optional). If you ever upload by hand instead, run it first and upload the folders as well.
`.htaccess` lets `/collection` open without redirecting to `/collection/` (Apache/LiteSpeed hosts): `DirectorySlash Off` stops the redirect, and the
rewrite rule below it serves the folder's `index.html` (without that rule those addresses answer 403 Forbidden). Folder listings stay disabled.

## Changing the WhatsApp number or business email
Both live in ONE place: the first line inside `<head>` of `index.html`:
`window.TJ_CONFIG={"whatsapp":"2347016799207","email":"info@trillionjoy.ng","ordersApi":"staff"}`
(`ordersApi` is the online-ordering switch; see "Online orders" below. Change it only as described there.)
Write the WhatsApp number in international form with no `+` or spaces (e.g. `2347016799207`), then commit.
The build runs `make-pages.py`, which updates every WhatsApp link, the number shown in the Contact section,
the cart's "Order via WhatsApp" button and all the page copies. If the number is written in the wrong form,
the build stops with a message and nothing is uploaded, instead of publishing broken links.
The email works the same way: every "Order via email" link, the address shown in the Contact section and footer,
the cart's "Order via email" button and the business details for Google all follow `TJ_CONFIG.email`.
An invalid address also stops the deploy with a message.

---

# Online orders (Phase 3): Go54 set-up (DirectAdmin)

Online ordering is **not open to customers**: the code ships with `ordersApi` `"staff"` (staff testing only). It has three switches. Each defaults to off, and all three must be on before a
customer can place an order online. With any switch off, or anything missing or broken, the checkout keeps working
exactly as before: customers send their order by WhatsApp or email.

| Switch | Where | Off | On |
|---|---|---|---|
| Browser | `TJ_CONFIG.ordersApi` in `index.html` (deployed from GitHub) | `false` | `"staff"` (staff testing only), then `true` |
| Server | `orders_mode` in `~/trillionjoy_private/config.php` (on the server only) | `'off'` | `'staff_test'`, then `'live'` |
| Staff test | `/checkout#staff-test` asks for the staff test token (this browser tab only) | not entered | entered |

`TJ_CONFIG.ordersApi` accepts exactly three values. Anything else stops the deploy with a message.
- `false`: online ordering is off. `/checkout#staff-test` does nothing (no prompt, no banner), and a staff token
  left in a browser tab from earlier is forgotten.
- `"staff"`: customers still see only WhatsApp/email. Staff can open `/checkout#staff-test` and enter the token.
  Use it only during the staff test in Step 8. This is the setting in the code now (staff test).
- `true`: customers can place orders online (with WhatsApp/email still offered).

No Cloudflare or other proxy is used: Go54 serves the site directly. `trusted_proxies` stays empty, and the customer's
address is taken from the connection itself (`REMOTE_ADDR`). Do not change this unless a proxy in front of the site
is independently confirmed.

## Where the files live on Go54
Go54 hosts trillionjoy.ng on **DirectAdmin** with CloudLinux (account `trillio5`). The website folder is
`~/domains/trillionjoy.ng/public_html`; `~/public_html` is only a shortcut (symlink) to it.
```
/home/trillio5/
├── domains/trillionjoy.ng/                 where the deploy FTP account (deploy@trillionjoy.ng) starts
│   ├── public_html/                        the website (uploaded by GitHub Actions), plus the thin api/*.php entry files
│   ├── trillionjoy_app/                    the order code and PHPMailer (uploaded by GitHub Actions, NOT web-reachable), 700
│   └── trillionjoy_private  ->  /home/trillio5/trillionjoy_private     (a symlink)
└── trillionjoy_private/                    created on the server only. Never in GitHub, never touched by a deploy, 700
    ├── config.php                          passwords and settings, 600
    └── logs/                               app logs (no customer personal data), cron heartbeat, setup reports, 700
```
Why this shape: `api/orders.php` loads `trillionjoy_app/` from the folder above `public_html`, and the backend reads its
settings from `trillionjoy_private/` next to its own folder. The real settings folder sits higher up, in the account's home
folder, outside what the deploy FTP account can reach, so the FTP password stored in GitHub cannot read the database password.
The symlink lets PHP find it there. `api/orders.php` contains no logic and no secrets. If `trillionjoy_app` or the config is
missing, it answers "orders unavailable" and the checkout falls back to WhatsApp/email.

Below, every command uses `/usr/local/php85/bin/php`: the PHP 8.5 command line with the account's extensions (mbstring, intl,
curl). Do **not** use `/opt/alt/php85/usr/bin/php`: it lacks mbstring and intl on this server.

## Step 1: PHP 8.5 (done)
1. DirectAdmin > **Select PHP version** (CloudLinux PHP Selector): PHP 8.5 for the account, with `pdo_mysql`, `mbstring`,
   `openssl`, `ctype`, `filter`, `hash` and ideally `intl` enabled.
2. If the control panel ever writes a PHP handler block into `public_html/.htaccess`, copy those lines (they contain no
   secrets) into `.htaccess` in GitHub before the next deploy; otherwise the deploy overwrites them, which can silently switch
   the site to another PHP version (orders would then switch themselves off).

## Step 2: database (done)
1. DirectAdmin > **MySQL Management**: database `trillio5_Shop`, user `trillio5_tj_orders` with **only** `SELECT`, `INSERT`,
   `UPDATE`, `DELETE`. MariaDB 11.4 adds `DELETE HISTORY` and `SHOW CREATE ROUTINE` to such a user by itself; they cannot be
   unticked and have no effect here (no system-versioned tables, no stored routines).
2. Import `db/001_init.sql` once: MySQL Management > **phpMyAdmin** > click `trillio5_Shop` > Import > Go. The tables cannot
   be created by the limited user, which is correct. phpMyAdmin's "Static analysis" warnings about `CHECK` are cosmetic; the
   result line "Import has been successfully finished, 9 queries executed" is what counts. Never import a second time.

## Step 3: mailbox
1. DirectAdmin > **E-Mail Accounts**: `orders@trillionjoy.ng` with a strong password. SMTP: `mail.trillionjoy.ng`, port 465, SSL.
2. DirectAdmin > **DNS Management**: SPF and DKIM for `trillionjoy.ng` should exist (DKIM is switched on under E-Mail
   Accounts / DKIM). Add a DMARC record if there is none (start with `v=DMARC1; p=none; rua=mailto:info@trillionjoy.ng`).

## Step 4: private settings (done, on the server only)
1. `~/trillionjoy_private` and `~/trillionjoy_private/logs` (700), and `~/trillionjoy_private/config.php` (600) made from
   `server/config.example.php`, with `orders_mode` `'off'`. The two random keys are generated on the server, never typed.
2. The symlink: `ln -s /home/trillio5/trillionjoy_private /home/trillio5/domains/trillionjoy.ng/trillionjoy_private`
3. The backend folder: `mkdir -m 700 /home/trillio5/domains/trillionjoy.ng/trillionjoy_app`
4. Never paste these values into GitHub, chat or email. Never 777.

## Step 5: upload the order backend
GitHub > Settings > Secrets and variables > Actions > secret `FTP_APP_DIR` = `trillionjoy_app/` (relative to where the
deploy FTP account starts). Leave `FTP_APP_USERNAME` / `FTP_APP_PASSWORD` unset: the same account is used. The next deploy
from `main` uploads `server/` there with PHPMailer installed (never `config.php`).

## Step 6: cron jobs
DirectAdmin > **Cron Jobs** > add:
```
*/5 * * * *  /usr/local/php85/bin/php /home/trillio5/domains/trillionjoy.ng/trillionjoy_app/bin/send-emails.php >/dev/null 2>&1
17 3 * * *   /usr/local/php85/bin/php /home/trillio5/domains/trillionjoy.ng/trillionjoy_app/bin/cleanup.php >/dev/null 2>&1
```
The first sends order emails and retries failures. The second applies the retention policy (see "Privacy notice and retention").
Add them in DirectAdmin, not with `crontab -e`: DirectAdmin rewrites the crontab from its own list.

## Step 7: verify the real Go54 set-up (required)
The GitHub tests prove the code on PHP 8.5. This step proves **Go54's** PHP 8.5, database, mailbox and cron. In Terminal:
```
/usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/check-setup.php
```
It checks PHP version and extensions, PHPMailer version, that the config is outside `public_html` and not readable
by others, the database connection, tables, privileges, a write test, the mailbox login (no email is sent) and that the
cron job has run recently with PHP 8.5. It never prints passwords. Every line must say `ok` (warnings explained) before you
continue. The retention warnings are expected until the retention periods are decided.

## Step 8: staff test, then go live
1. `"ordersApi":"staff"` in `index.html` (deployed), and on the server:
   `sed -i "s/'orders_mode' => 'off'/'orders_mode' => 'staff_test'/" ~/trillionjoy_private/config.php`
   Customers still see WhatsApp/email only.
2. Show the staff test token on your own screen only (never paste it anywhere else):
   `grep staff_test_token ~/trillionjoy_private/config.php`
3. On your phone and on a computer, open `https://trillionjoy.ng/checkout#staff-test`, enter the token,
   and place 2 or 3 test orders. Check that:
   - the confirmation shows a reference such as `TJ-261211-ABCDE`, marked TEST, and says it is not a payment receipt;
   - both emails arrive (customer and team), with `[TEST]` in the subject and not in spam;
   - the orders appear in phpMyAdmin (`orders`, `is_test` = 1), and the `orders_needing_attention` view is empty after 30 minutes.
   Then open `/checkout#staff-test-off` to leave test mode. If you are not going live straight away, set
   `"ordersApi"` back to `false` and `orders_mode` back to `'off'`.
4. Remove the test orders: `/usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/cleanup.php --delete-test-orders`
5. Go live (approved 13 Dec 2026), in this order:
   1. Remove the staff test orders (step 4).
   2. On the server: `/usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/go-live.php live`
      (type `LIVE` to confirm). It sets `orders_mode` to `'live'` and the retention periods published at `/privacy`:
      order records 72 months, customer contact and delivery details 24 months.
   3. In GitHub, `"ordersApi":true` in `index.html` (this deploys automatically). Customers now see **Place order**.
   4. Back to staff testing or off at any time: `go-live.php staff` or `go-live.php off`.

## Online payment with Paystack (hamper amount only)
Customers can pay the **hamper subtotal** on Paystack's own payment page right after placing an order. The delivery charge
is still quoted and paid separately. Card details never touch this website. The browser never sends an amount: the server
charges the saved order's subtotal, and marks an order **paid only after asking Paystack itself** and checking the
reference, amount and currency (the return to the site and the webhook alone never count). A Paystack **test** key only
ever pays for staff test orders; a **live** key only for real orders while `orders_mode` is `'live'`.

### Set up in test mode (no real money)
1. Database: phpMyAdmin > `trillio5_Shop` > Import > `db/002_payments.sql` > Go (once, after this code is deployed).
2. Store the Paystack **test** secret key on the server (hidden prompt; never paste it into GitHub, chat or email):
   ```
   /usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/set-payments.php test
   ```
   The key is under Paystack Dashboard > Settings > API Keys & Webhooks, with the dashboard switched to **Test Mode**.
3. Same page, **Test** webhook URL: `https://trillionjoy.ng/api/paystack-webhook.php`
   (Test callback URL can stay empty: the site sends its own).
4. Run `check-setup.php` (Step 7): it must show "Online payment: TEST mode" and schema version 2.
5. Staff test (Step 8): after placing a test order, press **Pay ₦… now**, pay with a Paystack test card
   (shown on Paystack's test payment page), and check that the page says "Payment received", that the customer receipt and
   the team "Paid online" emails arrive with `[TEST]`, and that `hamper_payment_status` is `paid` in phpMyAdmin.
   Also try Cancel on the payment page: the order must stay unpaid.
6. Switch payments off at any time: `/usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/set-payments.php off`

### Daily check
phpMyAdmin > `payments_needing_attention`: a payment whose confirmed amount did not match the order (never marked paid),
or an order paid twice (refund the extra payment in the Paystack dashboard). `check-setup.php` also reports these.

### Live payments (real money)
Only once Paystack has activated the business for live payments:
1. Paystack Dashboard, switched to **Live Mode** > Settings > API Keys & Webhooks: set the **Live** webhook URL to
   `https://trillionjoy.ng/api/paystack-webhook.php`.
2. On the server (hidden prompt for the `sk_live_` key, then type `LIVE`):
   `/usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/set-payments.php live`
3. Real orders then show **Pay now**. Staff test orders can no longer be paid (a test key cannot pay for real orders,
   and a live key never pays for test orders). Back to test keys: `set-payments.php test`; payments off: `set-payments.php off`.

## Turning it off (rollback)
Fastest: `/usr/local/php85/bin/php ~/domains/trillionjoy.ng/trillionjoy_app/bin/go-live.php off` (sets `orders_mode` to `'off'`). Effective immediately; the checkout falls back to WhatsApp/email.
Orders already saved stay in the database. To also hide the online button, set `"ordersApi":false` in `index.html`.

## Daily checks
- phpMyAdmin > `orders_needing_attention` lists orders whose emails have not been sent after 30 minutes. Contact those
  customers directly. The order itself is safe: an email problem never affects a saved order.
- New orders also arrive by email at the `team_to` address.

## Known limitation: a duplicate email is possible
Each email is sent at most once per attempt and is retried until it is confirmed. It always uses the same Message-ID,
so most mail programs show a repeat as one message. But exactly-once delivery is **not** guaranteed. If the mail server
accepts a message and PHP stops (crash, timeout, server restart) before recording that it was sent, the email is sent
again on the next try. Such cases are marked `outcome_unknown` in `email_outbox`. The order itself is never duplicated.

## Privacy notice and retention
The privacy notice is published at `/privacy` (source: `docs/privacy.html`, built into the site by `make-pages.py`).
Retention: order and payment records 72 months; customer contact and delivery details erased 24 months after the order
date once the order is marked delivered or cancelled (mark orders `delivered` in phpMyAdmin so this can happen).
Short-lived technical data: rate-limit counters 48 hours, IP hashes 30 days, logs 30 days, test orders 30 days.
If the periods change, change them in both `config.php` and `docs/privacy.html`.
