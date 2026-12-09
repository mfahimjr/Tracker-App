# Tracker

Internal business management app for Pepperlabs. Monorepo with two independent apps:

- `backend/`: Laravel 13 API (session cookie auth with Sanctum)
- `frontend/`: React 19 + TypeScript + Vite SPA

## Requirements

- **PHP 8.3 or later.** Verified on PHP 8.4.
- Composer 2
- Node.js 20.19+ (or 22.12+) and npm
- MySQL 8 or MariaDB 10.4+ with an empty database named `tracker`. `.env.example` uses port 3307; XAMPP's MariaDB listens on 3306, so set `DB_PORT` to match.

## Backend setup

Run in `backend/`:

```powershell
composer install
copy .env.example .env
php artisan key:generate
```

Edit `backend/.env` and set `DB_PASSWORD` (and `DB_USERNAME`/`DB_PORT` if yours differ). Never commit `.env`.

```powershell
php artisan migrate
php artisan db:seed
php artisan serve
```

- `php artisan db:seed` creates the roles and the deterministic synthetic demo data (fictional users on `example.com`, plus 15 reminders, 15 notifications, 4 invitations, 30 invoices, about 100 transactions, 12 subscriptions, demo exchange rates and 3 costing scenarios). It skips the demo data when `APP_ENV=production`.
- The API is served on `http://localhost:8000`.
- To seed only the roles: `php artisan db:seed --class=RoleSeeder`.

## Queue worker, scheduler and email

Reminders, notifications and email run in the background:

- The **queue worker** sends notifications and email. Without one, queued jobs wait in the `jobs` table.
- The **scheduler** delivers due reminders every minute (`reminders:dispatch`) and creates due and overdue deadline notices every hour (`notifications:deadlines`).

Locally, `composer dev` starts everything together: the API server, a queue listener, the scheduler and Vite. To run them separately, use three terminals in `backend/`:

```powershell
php artisan serve
php artisan queue:work
php artisan schedule:work
```

In production, add a cron entry that runs the scheduler every minute and keep a worker running under a process supervisor (for example Supervisor or systemd):

```
* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
php artisan queue:work --tries=3
```

**Demo email goes nowhere.** With `MAIL_MAILER=log` and `MAIL_LOG_CHANNEL=mail` (the defaults in `.env.example`), every email, including reminders, password reset links and invitation links, is written to `backend/storage/logs/mail.log` and reaches no real recipient. Open that file to follow a reset or invitation link locally. Links point at `FRONTEND_URL` (default `http://localhost:5173`). Configuring a real mailer is a deployment step.

**Accounts are by invitation only.** There is no public sign-up. A CEO or Admin invites people from **Settings → Invitations**; the invitee sets a password from the emailed link, which expires after 72 hours.

On a new production database, create the first CEO from the console (it asks for the password and refuses once a CEO exists):

```powershell
php artisan db:seed --class=RoleSeeder
php artisan tracker:create-ceo ceo@yourcompany.com "Full Name"
```

## Finance integrations (Phase 3)

Every finance integration starts in a mode that needs no account, and switches only when you set it in `backend/.env`. Missing keys never switch anything to live.

| Setting | Default | What it does |
| --- | --- | --- |
| `BNM_MODE` | `demo` | `demo` stores fixed rates labelled **Demo**. `live` fetches the Bank Negara Malaysia rates (no token needed) from `https://api.bnm.gov.my/public/exchange-rate`, and falls back to labelled demo rates if BNM cannot be reached. The scheduler syncs daily at 12:30 Malaysian time; run `php artisan rates:sync` to sync now. |
| `DOSM_MODE` | `demo` | `live` reads consumer price inflation (`cpi_headline_inflation`) from OpenDOSM at `https://api.data.gov.my`. Shown on the Costing tab as a reference figure, never as an expense. |
| `BILLPLZ_MODE` | `simulator` | `simulator` creates payment links that open a local, clearly labelled checkout page and move no money. `sandbox` and `live` need `BILLPLZ_API_KEY`, `BILLPLZ_COLLECTION_ID` and `BILLPLZ_X_SIGNATURE_KEY` from the Billplz dashboard (Settings → Keys & Integration). |

For Billplz sandbox or live, set the callback URL on the bill to `APP_URL/api/webhooks/billplz`, which must be reachable from the internet (for local testing, use a tunnel). An invoice is marked paid only when a callback with a valid X Signature arrives, and each event is processed once; the browser redirect after checkout changes nothing.

## Frontend setup

Run in `frontend/`:

```powershell
npm install
npm run dev
```

The Vite dev server proxies `/api` and `/sanctum` to `http://localhost:8000`, so start the backend first.

## Checks

```powershell
# backend/
php artisan test
vendor/bin/pint

# frontend/
npm run lint
npm test
npm run build
```

## Docs

- [Feature preservation checklist](docs/feature-preservation-checklist.md)
- [QA checklist](docs/qa-checklist.md)
