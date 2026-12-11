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
1. In your hosting control panel (cPanel), create an FTP account limited to the site folder
   (cPanel > FTP Accounts). Note the FTP host, username and password.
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
`window.TJ_CONFIG={"whatsapp":"2347016799207","email":"info@trillionjoy.ng","ordersApi":false}`
(`ordersApi` is the online-ordering switch; see "Online orders" below. Leave it as it is.)
Write the WhatsApp number in international form with no `+` or spaces (e.g. `2347016799207`), then commit.
The build runs `make-pages.py`, which updates every WhatsApp link, the number shown in the Contact section,
the cart's "Order via WhatsApp" button and all the page copies. If the number is written in the wrong form,
the build stops with a message and nothing is uploaded, instead of publishing broken links.
The email works the same way: every "Order via email" link, the address shown in the Contact section and footer,
the cart's "Order via email" button and the business details for Google all follow `TJ_CONFIG.email`.
An invalid address also stops the deploy with a message.

---

# Online orders (Phase 3): Go54 cPanel set-up

Online ordering is **OFF** in this code. It has three switches. Each defaults to off, and all three must be on before a
customer can place an order online. With any switch off, or anything missing or broken, the checkout keeps working
exactly as before: customers send their order by WhatsApp or email.

| Switch | Where | Off | On |
|---|---|---|---|
| Browser | `TJ_CONFIG.ordersApi` in `index.html` (deployed from GitHub) | `false` | `"staff"` (staff testing only), then `true` |
| Server | `orders_mode` in `~/trillionjoy_private/config.php` (on the server only) | `'off'` | `'staff_test'`, then `'live'` |
| Staff test | `/checkout#staff-test` asks for the staff test token (this browser tab only) | not entered | entered |

`TJ_CONFIG.ordersApi` accepts exactly three values. Anything else stops the deploy with a message.
- `false`: online ordering is off. `/checkout#staff-test` does nothing (no prompt, no banner), and a staff token
  left in a browser tab from earlier is forgotten. This is the setting in the code today.
- `"staff"`: customers still see only WhatsApp/email. Staff can open `/checkout#staff-test` and enter the token.
  Use it only during the staff test in Step 8.
- `true`: customers can place orders online (with WhatsApp/email still offered).

No Cloudflare or other proxy is used: Go54 serves the site directly. `trusted_proxies` stays empty, and the customer's
address is taken from the connection itself (`REMOTE_ADDR`). Do not change this unless a proxy in front of the site
is independently confirmed.

## Where the files live on Go54
```
/home/<cpanel-user>/
├── public_html/                 the website (uploaded by GitHub Actions), plus api/orders.php only
├── trillionjoy_app/             the order code and PHPMailer (uploaded by GitHub Actions, NOT web-reachable)
└── trillionjoy_private/         created by you, by hand. Never in GitHub, never overwritten by a deploy
    ├── config.php               passwords and settings (permissions 600)
    └── logs/                    app logs (no customer personal data), cron heartbeat
```
`public_html/api/orders.php` contains no logic and no secrets. If `trillionjoy_app` or the config is missing, it
answers "orders unavailable" and the checkout falls back to WhatsApp/email.

## Step 1: PHP 8.5
1. cPanel > **MultiPHP Manager** (or **Select PHP Version**, depending on the Go54 plan): set `trillionjoy.ng` to PHP 8.5.
   Make sure these extensions are on: `pdo_mysql`, `mbstring`, `openssl`, `ctype`, `filter`, `hash`, and ideally `intl`.
2. **Important:** MultiPHP Manager may write a block like this into `public_html/.htaccess`:
   ```
   # php -- BEGIN cPanel-generated handler, do not edit
   ...
   # php -- END cPanel-generated handler, do not edit
   ```
   The next deploy would overwrite `.htaccess` from GitHub and remove it, which can silently switch the site back to
   the old PHP version. (Orders would then switch themselves off, but nothing would tell you why.) After changing the
   version, open `public_html/.htaccess` in File Manager. If such a block is there, copy those lines (they contain no
   secrets) so they can be added to `.htaccess` in GitHub before the next deploy.
3. Find the command-line PHP 8.5 path for cron. In cPanel > **Terminal**, run:
   ```
   ls /opt/cpanel/ea-php85/root/usr/bin/php /opt/alt/php85/usr/bin/php 2>/dev/null
   ```
   Use whichever path is printed (below it is written as `PHP85`). If neither exists or Terminal is not available,
   ask Go54 support: "What is the full path of the PHP 8.5 command-line binary for cron jobs?"

## Step 2: database
1. cPanel > **MySQL Databases** > Create New Database, e.g. `orders` (cPanel names it `<cpanel-user>_orders`).
2. Create a user, e.g. `<cpanel-user>_tjweb`, with a long generated password (use cPanel's Password Generator).
3. Add the user to the database with **only** these privileges: `SELECT`, `INSERT`, `UPDATE`, `DELETE`. Not "ALL PRIVILEGES".
4. cPanel > **phpMyAdmin** > select the new database > **Import** > choose `db/001_init.sql` from this repository > Go.
   (Importing needs your main cPanel login, which phpMyAdmin uses automatically, not the limited user.)

## Step 3: mailbox
1. cPanel > **Email Accounts** > Create `orders@trillionjoy.ng` with a strong password.
2. **Connect Devices** shows the SMTP host and port (usually `mail.trillionjoy.ng`, port 465 SSL).
3. cPanel > **Email Deliverability**: SPF and DKIM for `trillionjoy.ng` should show as valid. Use "Repair" if offered.
   Add a DMARC record if there is none (start with `v=DMARC1; p=none; rua=mailto:info@trillionjoy.ng`).

## Step 4: private settings (on the server only)
1. File Manager > your home folder (one level ABOVE `public_html`) > **+ Folder** `trillionjoy_private`, and inside it `logs`.
2. Copy `server/config.example.php` from GitHub into `trillionjoy_private/config.php` and fill in:
   database name, user and password; mailbox password; `ip_hash_key` and `staff_test_token`. Generate each of the
   last two separately in Terminal with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`.
   Leave `orders_mode` as `'off'`.
3. Permissions: `config.php` = **600**, `trillionjoy_private` and `logs` = **700**. Never 777.
4. Never paste these values into GitHub, chat or email.

## Step 5: upload the order backend
Recommended: cPanel > **FTP Accounts** > create a second FTP account whose Directory is `trillionjoy_app`
(at the top of your home folder, NOT inside `public_html`). Then in GitHub > Settings > Secrets > Actions add
`FTP_APP_DIR` = `./`, `FTP_APP_USERNAME`, `FTP_APP_PASSWORD`. The next deploy from `main` uploads `server/` there
with PHPMailer installed.
(If the main FTP account can see your whole home folder, set only `FTP_APP_DIR` = `trillionjoy_app/`, or the
path relative to where that account starts, and leave the two others unset.)

## Step 6: cron jobs
cPanel > **Cron Jobs** > add (replace `PHP85` with the path from Step 1 and `USER` with your cPanel username):
```
*/5 * * * *  PHP85 /home/USER/trillionjoy_app/bin/send-emails.php >/dev/null 2>&1
17 3 * * *   PHP85 /home/USER/trillionjoy_app/bin/cleanup.php >/dev/null 2>&1
```
The first sends order emails and retries failures. The second applies the retention policy (Step 9).

## Step 7: verify the real Go54 set-up (required)
The GitHub tests prove the code on PHP 8.5. This step proves **Go54's** PHP 8.5, database, mailbox and cron. In Terminal:
```
PHP85 ~/trillionjoy_app/bin/check-setup.php
```
It checks PHP version and extensions, PHPMailer version, that the config is outside `public_html` and not readable
by others, the database connection, tables, privileges (warns if the user has more than it needs), a write test,
the mailbox login (no email is sent) and that the cron job has run recently with PHP 8.5. It never prints passwords.
Every line must say `ok` (warnings explained) before you continue.

## Step 8: staff test, then go live
1. In `config.php` set `orders_mode` to `'staff_test'`, and in `index.html` in GitHub change `"ordersApi":false` to
   `"ordersApi":"staff"`. Customers still see WhatsApp/email only.
2. On your phone and on a computer, open `https://trillionjoy.ng/checkout#staff-test`, enter the staff test token,
   and place 2 or 3 test orders. Check that:
   - the confirmation shows a reference such as `TJ-261211-ABCDE`, marked TEST, and says it is not a payment receipt;
   - both emails arrive (customer and team), with `[TEST]` in the subject and not in spam;
   - the orders appear in phpMyAdmin (`orders`, `is_test` = 1), and the `orders_needing_attention` view is empty after 30 minutes.
   Then open `/checkout#staff-test-off` to leave test mode. If you are not going live straight away, set
   `"ordersApi"` back to `false` and `orders_mode` back to `'off'`.
3. Remove the test orders: `PHP85 ~/trillionjoy_app/bin/cleanup.php --delete-test-orders`.
4. Go live (needs your explicit approval): set `orders_mode` to `'live'` in `config.php`, and change `"ordersApi":"staff"` to
   `"ordersApi":true` in `index.html` in GitHub (this deploys automatically).

## Turning it off (rollback)
Fastest: set `orders_mode` to `'off'` in `config.php`. Effective immediately; the checkout falls back to WhatsApp/email.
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
A draft privacy notice is in `docs/privacy-notice-DRAFT.md`. It is **not** published. Before going live:
confirm the company details marked TO CONFIRM, decide the retention periods, then publish it at `/privacy`
and set `order_record_months` and `personal_data_months` in `config.php`. While those are empty, cleanup deletes nothing
except short-lived technical data (rate-limit counters after 48 hours, IP hashes after 30 days, logs after 30 days,
test orders after 30 days).
