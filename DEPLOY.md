# Going live on acpmtraininghub.com

How to replace the old WordPress site on `acpmtraininghub.com` with this LMS on the Afrihost dedicated server, including the course migration.

**No terminal or SSH is needed.** Everything is done in WHM, cPanel, File Manager and a browser-based setup page.

- The old site keeps running on the main domain until the last step.
- The copy on `old.acpmtraininghub.com` is never touched.
- The switch takes under a second and can be undone in File Manager.

The cPanel account that owns acpmtraininghub.com is `acptrnhb` (home folder `/home/acptrnhb`).

**Time needed:** about an hour.

**You need:**
- **The deployment package** `acpm-training-hub-deploy.zip`, and the **setup key** that comes with it. Both are supplied separately and never put in GitHub.
- **The WordPress export file** `acpmtraininghub.WordPress.2026-12-13.xml`, on your computer.

---

## Phase 1: Back up the old site

WHM → **List Accounts** → click the cPanel icon for `acptrnhb` → **Backup** → **Download a Full Account Backup** → Generate Backup. When it's ready, download it to your computer and keep it.

## Phase 2: Prepare the server

1. **PHP 8.3 for the main domain.** WHM → **MultiPHP Manager** → tick `acpmtraininghub.com` → choose **PHP 8.3** → **Apply**. Also check that **PHP-FPM** is **On** for it, in the same table.
   - If 8.3 isn't in the list, it isn't installed: WHM → **EasyApache 4** → Customize → PHP Versions → tick `ea-php83` → Review → Provision. Or ask Afrihost to install it.
   - The old WordPress site keeps working on PHP 8.3. If it shows errors, it doesn't matter for long: the copy on `old.` is separate, and the main domain switches to the new site later today.
2. **PHP limits.** WHM → **MultiPHP INI Editor** → Editor Mode → **PHP 8.3**. Set:
   - `memory_limit = 512M`
   - `upload_max_filesize = 128M`
   - `post_max_size = 128M`
   - `max_execution_time = 300`

   Save.
3. **Database.** In cPanel (WHM → List Accounts → cPanel icon) → **MySQL® Database Wizard**:
   - Database name: `acpmlms` (cPanel saves it as `acptrnhb_acpmlms`).
   - User: `acpmlms` (saved as `acptrnhb_acpmlms`), with a strong password. **Write the password down.**
   - Privileges: tick **ALL PRIVILEGES** → Make Changes.
4. **Email delivery** (so password resets and certificates arrive). cPanel → **Email Deliverability** → acpmtraininghub.com. Copy the two records it suggests into Domains.co.za's DNS manager (that's where your DNS is managed):
   - **DKIM:** a TXT record named `default._domainkey`.
   - **SPF:** a TXT record on the domain itself. If one already exists (starts with `v=spf1`), don't add a second: add `+ip4:41.76.213.91` to the existing one, before `~all`.

## Phase 3: Upload the package

1. cPanel → **File Manager**. Open the **home folder** (`/home/acptrnhb`, the folder that *contains* `public_html`).
2. Click **Upload** and upload `acpm-training-hub-deploy.zip`. Wait until it shows 100%, then go back to File Manager.
3. Right-click the zip → **Extract** → extract to `/home/acptrnhb` → **Extract File(s)**. This creates:
   - **`acpm-lms`**, the new site, next to `public_html`.
   - **`public_html/acpm-setup`**, the setup page.
4. Delete the zip file.

## Phase 4: Run the setup page

Open **https://acpmtraininghub.com/acpm-setup/** and enter the setup key. The page walks you through five steps. Each step can be repeated safely.

1. **Check the server.** Every line should say **OK**. Anything marked **Fix** comes with an instruction: follow it, then click **Check again**.
2. **Connect the database.** Enter the database name and user (`acptrnhb_acpmlms`) and the password from Phase 2. The page tests the connection and saves the settings.
3. **Install the site.** Enter your admin email and a strong password (at least 12 characters). This creates the database tables, the site pages, menus, programme categories and your admin account. The password is not saved in any file.
4. **Import the courses.** Choose `acpmtraininghub.WordPress.2026-12-13.xml` from your computer and click **Import courses**. Leave the "old site's files" field empty: the old site is still on the main domain, and the files download from there.
   - It takes a few minutes; keep the page open.
   - **Expected result:** 22 courses, 21 lessons, 20 quizzes, 173 questions and 21 certificates, with about 250 MB of course files downloaded.
   - **Expected warnings:** three, about the "CDOD Digitalization and Temporary Works" draft (those files no longer exist).
   - **If the page stops or times out:** click **Import courses** again. It continues where it left off and never duplicates.
5. **Go live.**
   - First, in cPanel → **Domains**, check the **Document Root** of `old.acpmtraininghub.com`. It must not be inside `public_html`: `/old.acpmtraininghub.com` is fine, `/public_html/old` is not. If it is inside, stop and ask.
   - Tick the box and click **Go live now**. The page renames `public_html` to `public_html_wordpress` and links the main domain to the new site. It also switches itself off and deletes the uploaded export file.

Open **https://acpmtraininghub.com** in a private window: you should see the new site. Log in at **https://acpmtraininghub.com/admin**.

**To undo:** cPanel → File Manager → home folder.
1. Delete `public_html` (after the switch it is only a link; deleting it removes nothing else).
2. Rename `public_html_wordpress` back to `public_html`.

## Phase 5: After going live

1. **Cron job** (for reminder emails, backups and clean-ups). cPanel → **Cron Jobs** → Common Settings: **Once Per Minute (\* \* \* \* \*)**. Command:

   ```
   cd /home/acptrnhb/acpm-lms && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
   ```

   Click **Add New Cron Job**. Certificates and account emails are sent immediately and do not depend on it. Email campaigns, requests to leads and the Glue Up update do need it.
2. **Test email.** Log out, click **Forgot password**, enter your admin email, and check that the email arrives (look in spam too). Then open **System → Notifications** in the admin panel, add the ACPM staff addresses that should hear about sign-ups, orders and problems, save, and click **Send a test**.
3. **Review the imported courses** in `/admin` → **Programmes**:
   - The 17 drafts are unpublished, as on the old site.
   - Add CPD credits per course (the export has none).
   - Courses marked "closed" show **By invitation**. Change access to Free or Paid where needed.
4. **Settings.** `/admin` → **Settings**: check the contact details, social links and the announcement bar.
5. **Old links.** LearnDash course links (`/courses/…`) keep working. Other old addresses can be redirected in `/admin` → **Redirects**.
6. **Google.** In Google Search Console, submit `https://acpmtraininghub.com/sitemap.xml`.
7. **After about 30 days,** once you're happy: delete the `public_html_wordpress` folder. The backup from Phase 1 remains your copy of the old site.

## Updating the site later

**Small updates (a zip named `acpm-patch-…`):** upload it to the home folder `/home/acptrnhb`, extract it there, allow it to overwrite, then delete the zip. That is all: the site notices the new `VERSION` file and clears its own caches and applies any database changes on the next visit.

**Full packages (these can change the database):**

1. You'll receive a new package and setup key.
2. In File Manager, delete `acpm-lms/storage/app/setup.lock`.
3. Upload the zip to the home folder and extract it there. Allow it to overwrite. Your settings (`.env`), uploads and database are not in the package and are kept.
4. Open https://acpmtraininghub.com/acpm-setup/, enter the new key, and click **Run the update**. The tool switches itself off again afterwards.
5. Delete the folder `acpm-lms/public/acpm-setup`.

## Members, leads and companies from Glue Up

1. In Glue Up, export the **contacts**, the **companies** and the **members** to Excel.
2. Open **System → Import from Glue Up** in the admin panel, add the three files and click **Check the files**. This shows what would happen; nothing is saved yet.
3. Click **Import now**. Nobody gets an email. The files are removed from the website afterwards.

New exports can be imported at any time: records that are already there are recognised and only new ones are added. Glue Up's connection gives active members and companies, but not leads, so new leads need a new contacts export.

- **Renewals.** **ACPM members → Renewal rules** sets how many days members keep their member prices after their membership ends (30 to start with), and whether renewal reminders are emailed (off to start with). The reminders need the cron job.
- **Leads become members** with **Make member** on the Leads page once they have paid, or by themselves when Glue Up lists them as an active member.
- **ID numbers** are stored encrypted with the `APP_KEY` in `.env`. Keep a safe copy of that key: without it the ID numbers cannot be read again.

## Files and videos at Bunny

1. Download a full backup in cPanel first.
2. In the admin panel, open **System → Bunny storage**. Fill in the two storage zones, the pull zone address and the video library, then **Save** and click **Test connection**.
3. Switch on **Save new files at Bunny** and save. Refresh the page.
4. Click **Move existing files** and keep the page open. It can be stopped and continued.
5. Open a few materials, images and certificates. Then click **Free up space on the hosting**. Each file is compared with the copy at Bunny before it is removed.
6. **Delete old full backups** removes the daily copies of the whole website that used to pile up on the hosting. From this version on, the daily backup holds the database only and is stored at Bunny.

- The highest video quality (480p, 720p or 1080p) is under **System → Settings → Videos**. Videos are managed under **Learning → Videos**.
- If Bunny cannot be reached, new files stay on the hosting and are sent later by the cron job.
- The private storage zone must never be connected to a pull zone.
- The website knows which files are at Bunny from its database. Do not rename or move files in the Bunny dashboard.

## Still to do after launch

- **Quiz answers.** WordPress exports don't include them. In the new site's admin, open **Quizzes → Import old answers → Import answers**. It reads them from the old site on the same server. Until then, learners can't pass the imported quizzes or receive certificates.
- **Learner accounts and history.** They aren't in the export either. Learners can register on the new site, or their accounts can be migrated from the old database later.
- **CIC videos.** The 27th–30th CIC YouTube videos are private or deleted. ACPM needs to make them unlisted or supply new links.

---

### For developers: building the package

The package is the repository plus production dependencies. It is built outside the repo and is never committed, because it contains the setup key.

- `composer install --no-dev --optimize-autoloader` publishes Filament's assets.
- `public/build` is committed.
- The bridge `deploy/bridge/` goes to `public_html/acpm-setup/`.
- A random key goes in `acpm-lms/deploy/setup.key` (gitignored).
- For a patch, change the text in `VERSION` and zip only the changed files under `acpm-lms/`, with `VERSION` as the last entry so nothing runs before every file is there. `php deploy/make-patch.php ../deploy-package/acpm-patch-N.zip` does this. `bootstrap/refresh-after-update.php` then clears the route, config and view caches, and `App\Support\PendingMigrations` runs new migrations on the next web request. Migrations in a patch must be safe to repeat.
- Upload limits are in `public/.user.ini`. MultiPHP INI Editor can overwrite that file.
- "View online only" materials are turned into page images by the admin's browser (`resources/js/material-converter.js`), so the server needs no LibreOffice or ImageMagick. `public/vendor/pdfjs` holds the fonts and decoders for it, copied from `node_modules/pdfjs-dist`.
- The tool is `deploy/setup.php`. It boots Laravel's console kernel without web middleware, so it works before the database exists.
