# Going live on acpmtraininghub.com

How to replace the old WordPress site on `acpmtraininghub.com` with this LMS on the Afrihost dedicated server (WHM/cPanel), including the course migration.

The old site keeps running on the main domain until Phase 4, and the copy on `old.acpmtraininghub.com` is never touched. Downtime is under a minute in Phase 4, and Phase 4 can be undone in one step. Root access is not needed: everything runs in cPanel and its Terminal.

The cPanel account that owns acpmtraininghub.com is `acptrnhb` (home folder `/home/acptrnhb`). Every username, path and database name below already uses it.

**Time needed:** about 1–2 hours. Do Phase 4 at a quiet time.

**You need:** WHM root login, and the WordPress export file `acpmtraininghub.WordPress.2026-12-13.xml` (not in GitHub: it contains personal data).

---

## Phase 1: Safety nets

1. **Full backup of the account.** WHM → List Accounts → click the cPanel icon for the account → **Backup** → **Download a Full Account Backup** → Generate Backup. Download the file to your PC when it's ready and keep it.
2. **HTTPS for the old site** (for visitors of the old site only; going live doesn't depend on it). Either:
   - **cPanel:** Tools → Security → **SSL/TLS Status** → the **Run AutoSSL** button above the table of domains; or
   - **WHM:** type "AutoSSL" in the search box (top left) → **Manage AutoSSL** → **Manage Users** tab → search `acptrnhb` → **Check acptrnhb**.

   "Validated via HTTP-based Domain Control Validation" only means the check passed; the certificate is installed when AutoSSL runs. The `*.old.acpmtraininghub.com` wildcard failing is harmless.
3. **Hide the old site from Google** (optional). In the old site's WordPress admin: Settings → Reading → tick **Discourage search engines from indexing this site**.

## Phase 2: Prepare the server

1. **PHP 8.3 with the right extensions.** WHM → **EasyApache 4** → **Customize**.
   - **PHP Versions:** tick `ea-php83`.
   - **PHP Extensions:** make sure these are ticked for `ea-php83`: `bcmath`, `curl`, `exif`, `fileinfo`, `gd`, `iconv`, `intl`, `mbstring`, `mysqlnd`, `opcache`, `pdo`, `sodium`, `xml`, `zip`.
   - **Review** → **Provision**, and wait for it to finish.
2. **PHP limits.** WHM → **MultiPHP INI Editor** → Editor Mode → `ea-php83`. Set:
   - `memory_limit = 512M`
   - `upload_max_filesize = 128M`
   - `post_max_size = 128M`
   - `max_execution_time = 300`
3. **Shell access for the account.** WHM → **Manage Shell Access** → `acptrnhb` → **Normal Shell**.
4. **Database.** In the account's cPanel → **MySQL® Database Wizard**:
   - Database name: `acpmlms` (cPanel saves it as `acptrnhb_acpmlms`).
   - User: `acpmlms` (saved as `acptrnhb_acpmlms`), with a strong password. Save the password.
   - Privileges: **ALL PRIVILEGES**.
5. **Email delivery.** The site sends emails (password resets, certificates, reminders) through the server. In cPanel → **Email Deliverability**, find acpmtraininghub.com. cPanel will warn that the records aren't valid, because your DNS lives at Domains.co.za. Copy the two records it suggests into Domains.co.za's DNS manager:
   - **DKIM**: a TXT record named `default._domainkey`.
   - **SPF**: a TXT record on the domain itself. If one already exists (starts with `v=spf1`), don't add a second one. Add the server to the existing one instead, e.g. `+ip4:41.76.213.91` before the final `~all`.

## Phase 3: Install the LMS (the old site is still live)

All commands in this guide run in **cPanel's Terminal**: cPanel → Tools → Advanced → **Terminal** (or search "Terminal" in cPanel). No root access is needed.

If Terminal isn't listed in cPanel:
- check Phase 2, step 3 (Shell Access), then
- WHM → **Feature Manager** → **Edit** the feature list used by the account's package → tick **Terminal** → Save.
- Alternatively, connect from your laptop with PowerShell: `ssh acptrnhb@41.76.213.91` and the cPanel password.

Each time you open a new Terminal, first run `alias php=/opt/cpanel/ea-php83/root/usr/bin/php` and `cd ~/acpm-lms` (the server's default `php` may be an older version).

### 3.1 Get the code

```bash
cd ~
alias php=/opt/cpanel/ea-php83/root/usr/bin/php
php -v                      # must say PHP 8.3
which composer              # usually /usr/local/bin/composer or /opt/cpanel/composer/bin/composer

git clone https://github.com/mkazre/acpmtraininghub.git acpm-lms
cd acpm-lms
cp .env.example .env
php $(which composer) install --no-dev --optimize-autoloader
php artisan key:generate
```

If `which composer` prints nothing, install Composer first:

```bash
mkdir -p ~/bin
php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
php composer-setup.php --install-dir=$HOME/bin --filename=composer && rm composer-setup.php
```

### 3.2 Settings (`.env`)

Open `~/acpm-lms/.env` in cPanel → **File Manager** (Settings → tick **Show Hidden Files**) and change these lines, keeping everything else:

```dotenv
APP_NAME="ACPM Training Hub"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://acpmtraininghub.com
APP_TIMEZONE=Africa/Johannesburg
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=acptrnhb_acpmlms
DB_USERNAME=acptrnhb_acpmlms
DB_PASSWORD="the database password from Phase 2"

SESSION_SECURE_COOKIE=true

MAIL_MAILER=sendmail
MAIL_FROM_ADDRESS=noreply@acpmtraininghub.com
MAIL_FROM_NAME="ACPM Training Hub"

ADMIN_EMAIL=your-real-email@example.com
ADMIN_PASSWORD="a strong password for the first admin login"
```

Payment gateway keys (`PAYFAST_MERCHANT_ID`, `PAYFAST_MERCHANT_KEY`, `PAYFAST_PASSPHRASE`, `PAYFAST_SANDBOX=false`) are only needed once courses are sold online. All the imported courses are free or by invitation.

### 3.3 Database and site content

```bash
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
```

This creates the tables, your admin account, the settings, menus, programme categories and the site's pages. No demo content is created in production.

### 3.4 Import the courses

1. Upload `acpmtraininghub.WordPress.2026-12-13.xml` from your laptop with cPanel → File Manager into `/home/acptrnhb/` (the home folder, **not** `public_html`).
2. Run it **before Phase 4**, while the old site still answers on the main domain, so the files download from there:

```bash
php -d memory_limit=1G artisan acpm:import-wordpress ~/acpmtraininghub.WordPress.2026-12-13.xml
```

If you ever run it after Phase 4, add `--source-url=http://old.acpmtraininghub.com` (or `https://` once old. has its certificate).

It takes a few minutes and downloads about 250 MB of course files from the old site. You should see 22 courses, 21 lessons, 20 quizzes, 173 questions, 21 certificates and 1 group. Three warnings about the "CDOD Digitalization and Temporary Works" draft are expected: those files no longer exist on the old servers.

The import can be run again at any time. It updates what is there and never duplicates.

3. Delete the `.xml` file from the server afterwards (it contains personal data).

### 3.5 Speed it up

```bash
php artisan optimize
php artisan filament:optimize
```

### 3.6 Preview before switching (recommended)

1. cPanel → **Domains** → **Create A New Domain**: `new.acpmtraininghub.com`. Untick "Share document root" and set the document root to `acpm-lms/public`.
2. At Domains.co.za, add an **A record**: host `new`, value `41.76.213.91`.
3. Run AutoSSL for the account again (Phase 1, step 2).
4. Open `https://new.acpmtraininghub.com`, log in at `/admin` with `ADMIN_EMAIL` / `ADMIN_PASSWORD`, and check the courses, a lesson and a certificate preview.

## Phase 4: Switch the main domain (under a minute of downtime)

The main domain serves whatever is in `public_html`. The switch renames the WordPress folder and puts a shortcut (symlink) to the LMS in its place.

**First, make sure the old. site doesn't live inside `public_html`.** cPanel → **Domains**: look at the Document Root column for `old.acpmtraininghub.com`.
- If it is **`/old.acpmtraininghub.com`** (or anything outside `public_html`): go ahead.
- If it is **`/public_html/old`** (inside `public_html`): stop and ask before continuing, because renaming `public_html` would take the old site down too.

In cPanel → **Terminal**:

```bash
cd ~
mv public_html public_html_wordpress
ln -s /home/acptrnhb/acpm-lms/public public_html
ls -l public_html      # should show: public_html -> /home/acptrnhb/acpm-lms/public
```

Then WHM → **MultiPHP Manager** → tick `acpmtraininghub.com` → set PHP to **8.3** → Apply.

Open `https://acpmtraininghub.com` (use a private window). You should see the new site. The old WordPress files are kept, untouched, in `public_html_wordpress`.

**To undo** (old site back in seconds):

```bash
cd ~
rm public_html
mv public_html_wordpress public_html
```

and set the domain's PHP version back in MultiPHP Manager if WordPress needs the old one.

## Phase 5: After going live

1. **Cron job** (required: certificates, emails and reminders depend on it). cPanel → **Cron Jobs** → Common Settings: **Once Per Minute**. Command:

   ```
   cd /home/acptrnhb/acpm-lms && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
   ```

2. **Remove the admin password from `.env`.** Delete the `ADMIN_PASSWORD` line now that the account exists (it is never used again), then run `php artisan optimize`.
3. **Test email.** Log out, use **Forgot password** with your admin email, and check that the email arrives (and isn't in spam).
4. **Review the imported courses** in `/admin` → Programmes:
   - The 17 drafts are unpublished, as on the old site.
   - Add CPD credits per course (the export has none).
   - Courses marked "closed" show **By invitation**. Change access to Free or Paid where needed.
5. **Settings.** `/admin` → Settings: check the contact details, social links and the announcement bar.
6. **Old links.** LearnDash course links (`/courses/…`) keep working. Other old addresses can be sent to new pages in `/admin` → Redirects.
7. **Google.** In Google Search Console, submit `https://acpmtraininghub.com/sitemap.xml`.
8. **Clean-up after about 30 days.** Once you're happy, delete the `public_html_wordpress` folder and the `new.` subdomain. The full backup from Phase 1 remains your copy.

## Updating the site later

```bash
cd ~/acpm-lms
alias php=/opt/cpanel/ea-php83/root/usr/bin/php
git pull
php $(which composer) install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan filament:optimize
```

## Still to do after launch

- **Quiz answers.** WordPress exports don't include them. Export the table `wp_learndash_pro_quiz_question` from the old site's database (cPanel → phpMyAdmin → select the table → Export → SQL). Until the answers are imported, learners can't pass the imported quizzes or receive certificates.
- **Learner accounts and history.** They aren't in the export either. Learners can register on the new site, or their accounts can be migrated from the old database later.
- **CIC videos.** The 27th–30th CIC YouTube videos are private or deleted. ACPM needs to make them unlisted or supply new links.
