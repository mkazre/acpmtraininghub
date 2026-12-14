# ACPM Training Hub

Learning platform for the Association of Construction Project Managers: public site, programme catalogue and checkout, learner area with CPD tracking and PrivySeal certificates, and the admin back office.

Built with Laravel 12, Filament 5 (admin at `/admin`), Livewire 4, Tailwind 4 and Vite. PHP 8.2+.

## Run it locally

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed      # seeds roles, settings, pages, menus and demo content
php artisan storage:link
php artisan serve
```

Demo content (sample programmes, learners and orders) is seeded only outside production.

| Role | Email | Password |
|---|---|---|
| Admin | admin@acpmtraininghub.test | ChangeMe!2026 |
| Editor | editor@acpmtraininghub.test | Editor!2026 |
| Team leader | teamlead@acpmtraininghub.test | Leader!2026 |
| Learner | learner@acpmtraininghub.test | Learner!2026 |

These passwords are public, so they are for local demos only. In production, set `ADMIN_EMAIL` and `ADMIN_PASSWORD` before seeding. If `ADMIN_PASSWORD` is not set, a random password is generated and printed once. Demo accounts are never created in production.

## Content rule

Text in `[square brackets]` is a placeholder for content ACPM supplies. Don't replace it with invented copy.

## Production checklist

Full step-by-step instructions for the Afrihost WHM server, including the course import, are in [DEPLOY.md](DEPLOY.md).

- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `APP_TIMEZONE=Africa/Johannesburg`, MySQL connection, SMTP mail, payment gateway keys.
- `php artisan migrate --force && php artisan db:seed --force` (demo content is skipped in production).
- `php artisan optimize && php artisan filament:optimize` after every deploy.
- Enable PHP OPcache on the server.
- Add the scheduler to cron (one entry runs every job below):

```cron
* * * * * cd /path/to/acpm-lms && php artisan schedule:run >> /dev/null 2>&1
```

## Scheduled jobs

Defined in `routes/console.php`. Each can be run by hand, and none sends the same email twice.

| Command | When | What it does |
|---|---|---|
| `acpm:drip-notify` | Daily 07:00 | Emails learners when a drip-fed lesson unlocks |
| `acpm:access-expiry` | Daily 07:15 | Warns learners 7 days before programme access ends |
| `acpm:nudge-inactive` | Tuesdays 09:00 | One reminder after 14 days without learning |
| `acpm:cart-reminders` | Hourly | One reminder for a signed-in cart idle 24 hours (up to 7 days) |
| `backup:run` / `backup:clean` | Daily 02:00 / 01:30 | Database and file backups |

Admins can switch any email type off under Settings → Emails.

## REST API (v1)

For integrations such as ACPM's membership system. Create a token in Admin → System → API tokens. The token is shown once, and only its hash is stored. Send it as `Authorization: Bearer acpm_…`. Requests are limited to 60 per minute.

| Method | Path | Ability | Notes |
|---|---|---|---|
| GET | `/api/v1/courses` | read | Published programmes; `?category=slug&per_page=50` |
| GET | `/api/v1/courses/{slug}` | read | One programme |
| GET | `/api/v1/users?email=` | read | Exact email lookup only (no bulk listing, for POPIA) |
| GET | `/api/v1/enrolments?email=&course=` | read | A learner's enrolments and progress |
| GET | `/api/v1/certificates/{number}` | read | Certificate validity |
| GET | `/api/v1/cpd?email=&year=` | read | CPD entries and total for a cycle year |
| POST | `/api/v1/enrolments` | write | `email`, `course` (slug), optional `first_name`, `last_name`, `send_welcome`. Creates the learner if needed and emails them a set-password link. Returns 201 for a new learner, 200 otherwise |

Errors come back as JSON `{"message": "…"}` with 401 (no or bad token), 403 (missing ability), 404 or 422 (validation).
