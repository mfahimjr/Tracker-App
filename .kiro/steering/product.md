# Product

Tracker 2.0 is an internal business management app for Pepper Labs Sdn Bhd. It covers:

- Projects, tracked through a fixed 10-stage lifecycle (POC Agreement through CFA Paper) with per-stage statuses, deadlines and action items
- A Dashboard with KPI cards, charts, the lifecycle matrix, announcements and a calendar, plus a full Calendar page
- Leave (approval workflow, balances, roster), e-Attendance (geofenced clock-in, manager review) and Relations (Staff, Partner and Client contacts)
- Announcements, Reminders, a notification centre, Profile and Settings, password reset and invitation-only accounts
- Finance (CEO and Admin only): invoices with payments and Billplz payment links, transactions, subscriptions with BNM exchange rates, a Costing Calculator with OpenDOSM reference figures, and the Billing overview
- Directories (file tree and viewer), an AI Assistant panel, AI document search and Meetings with AI summaries

Payroll was removed and must not return. Roles: CEO, Admin, Staff (Spatie permissions); CEO and Admin are "Managers". Auth is cookie-session based (Laravel Sanctum SPA mode). Accounts are by invitation only; `php artisan tracker:create-ceo` creates the first CEO on a new database.

Source of truth for requirements: `Tracker_2.0_Master_Prompt.docx` (code comments cite its sections, or the requirement numbers of a spec under `.kiro/specs/`). `docs/Tracker_2.0_Remaining_Work_*.docx` tracks progress. `Tracker.html` at the root is the original prototype.

Status: Phases 1 to 3 of the master prompt are built, and Directories (Phase 4) runs on the server with versions, permissions, search, Trash and invoice attachments. AI features (`tracker-2-phase4-ai`) run in a labelled demo mode until `AI_MODE=live` and a key are set; live mode uses Claude. Integrations (Phase 3 finance, and Phase 4 geocoding, weather and flood alerts and Gmail) start in labelled demo or simulator modes (`BNM_MODE`, `DOSM_MODE`, `BILLPLZ_MODE`, `GEOCODING_MODE`, `WEATHER_MODE`, `FLOOD_MODE`, `GMAIL_MODE`) and never switch to live without configuration.
