# Auto-deploy: how it works

Every time you push (or edit a file on github.com and commit) to the `main` branch,
GitHub Actions uploads the site to your hosting account over FTP. Only changed files are sent.
Watch progress under the repo's **Actions** tab. A green tick means the site is live.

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

3. Actions tab > "Deploy to hosting" > Run workflow (or push any change). Done.

## Updating the site later
Edit `index.html` or replace images in `images/` (on github.com: open file > pencil icon > Commit).
The site updates within about a minute. To change prices or hamper contents, edit the `__HAMPERS` data
inside `index.html`, plus the matching text in the page.

## If it fails
- Login error: wrong FTP host, username or password.
- Files land in the wrong place: fix `FTP_DIR` (e.g. `public_html/` for the main domain).
- Timeout: try `FTP_PROTOCOL` = `ftp`, or ask your host which protocol they support.

## Clean page addresses (no #)
`trillionjoy.ng/collection`, `/our-story`, `/corporate-gifting` and `/contact` are real folders generated from `index.html` by `make-pages.py`.
After editing `index.html` by hand, run `python3 make-pages.py` (the deploy workflow does it for you), and upload the folders too if you upload manually.
`.htaccess` lets `/collection` open without redirecting to `/collection/` (Apache/LiteSpeed hosts): `DirectorySlash Off` stops the redirect, and the
rewrite rule below it serves the folder's `index.html` (without that rule those addresses answer 403 Forbidden). Folder listings stay disabled.

## Changing the WhatsApp number or business email
Both live in ONE place: the first line inside `<head>` of `index.html`:
`window.TJ_CONFIG={"whatsapp":"2347016799207","email":"info@trillionjoy.ng"}`
Write the WhatsApp number in international form with no `+` or spaces (e.g. `2347016799207`), then commit.
The deploy runs `make-pages.py`, which updates every WhatsApp link, the number shown in the Contact section,
the cart's "Order via WhatsApp" button and all the page copies. If the number is written in the wrong form,
the deploy stops with a message instead of publishing broken links.
The email works the same way: every "Order via email" link, the address shown in the Contact section and footer,
the cart's "Order via email" button and the business details for Google all follow `TJ_CONFIG.email`.
An invalid address also stops the deploy with a message.
