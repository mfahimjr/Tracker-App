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

## Directories (Phase 4)

Folders and files are stored by the API. Files live on a private disk and are only served through `/api/v1/documents/{id}/preview` and `/download` after a permission check. Settings are in `backend/config/directories.php`:

| Setting | Default | What it does |
| --- | --- | --- |
| `DIRECTORIES_DISK` | `local` | The private disk. Files go under `directories/{yyyy}/{mm}/` with random names. An S3-compatible disk needs no code change. |
| `DIRECTORIES_MAX_SIZE_KB` | `25600` (25 MB) | Largest file accepted. |
| `DIRECTORIES_MAX_BATCH` | `20` | Most files in one upload request. |
| `DIRECTORIES_SCANNER` | `App\Support\NullScanner` | A class implementing `App\Support\FileScanner`, called before each file is stored. The default accepts everything; plug in a virus scanner here. |

- Allowed types: PDF, PNG, JPEG, WebP, GIF, TXT, MD, CSV, DOCX, XLSX, PPTX and ZIP. The real content type is checked, not only the extension.
- **PHP must allow the upload size too.** Set `upload_max_filesize` and `post_max_size` in the php.ini of the PHP that runs `php artisan serve` (`php --ini` shows which) to at least 25M and 30M. PHP's default of 2M rejects bigger files before Laravel sees them.
- Access: CEO and Admin can manage every folder. Staff see only folders shared with them (by default, View on "Organisation (All Staff)"). Finance and the folders below it are Managers only.
- Deleted folders and files stay in the Trash for 30 days; the scheduler runs `directories:purge` daily at 02:00 Malaysian time. `php artisan directories:verify` checks every stored file against its SHA-256.
- `php artisan db:seed` (or `--class=DirectoryFolderSeeder` on an existing database) creates the folder tree. It adds no files.

## AI: Assistant, document search and meetings (Phase 4)

AI starts in **demo mode**: answers are built on the server from the user's own data, nothing goes to an outside service, and every answer is labelled "Demo output". Live mode uses Claude through the official Anthropic PHP SDK and switches on only when both are set in `backend/.env`:

| Setting | Default | What it does |
| --- | --- | --- |
| `AI_MODE` | `demo` | `live` sends requests to the provider. Without `AI_API_KEY` the app stays in demo mode and Settings → AI says why. |
| `AI_PROVIDER` | `anthropic` | The only provider implemented. |
| `AI_API_KEY` | (empty) | Claude API key. Never logged. |
| `AI_MODEL` / `AI_EFFORT` | `claude-opus-5-5` / `medium` | Model and reasoning effort. |
| `AI_USER_HOURLY_LIMIT` / `AI_DAILY_LIMIT` | `30` / `1000` | Requests per person per hour, and per company per day (Malaysian date). Beyond them the API answers 429. |

What it does:
- **Assistant** (floating button): answers questions about the user's projects, action items, leave balance, who is on leave, calendar and documents, using read-only tools that run as that user through the normal permissions. Finance tools exist for Managers only. It never changes anything itself: it can propose an action item, a reminder, a meeting or a leave draft, which happens only when the user confirms the card. Chats are kept 90 days (`ai:prune`, daily at 02:30).
- **Ask documents** (Directories): finds files by meaning and gives a short answer that cites only passages from files the user may open. Uploaded PDF (with a text layer), DOCX, XLSX, PPTX, TXT, MD and CSV files are indexed by the queue worker. `php artisan ai:reindex` (or `--failed`) rebuilds the index.
- **Meetings** (`/meetings`): attendees, a project, a pasted transcript, and an AI summary with decisions and suggested action items that are created only when confirmed.

Privacy and safety:
- Each user accepts a privacy notice before first use. Only text the asking user may see is sent, one request at a time. Finance folders are left out of AI search unless a Manager turns on "Include Finance folders"; Staff never see them.
- Emails, phone numbers, passwords, tokens, and leave reasons and attachments are never sent. Document text and tool results are marked as data, and the prompts tell the model they contain no instructions.
- Usage rows and logs keep only who, which feature, token counts, time and outcome, never the text. Managers see this month's usage, the index status and the on/off switch in Settings → AI. Turning AI off hides it everywhere and the API answers 403.

Differences from the spec, agreed during the build: Claude has no embeddings or transcription API, so document search ranks by keywords in both modes, and meetings take pasted transcripts only (no audio upload, so no recording-consent step). The `embed` and `transcribe` methods stay on the provider interface for a later provider. Meeting action-point suggestions stay open for 7 days rather than 30 minutes.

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
