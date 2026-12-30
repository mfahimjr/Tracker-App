# Structure

Monorepo with two independent apps. The root has no build tooling.

```
Tracker/
├── backend/                 Laravel API
│   ├── app/Http/Controllers/    one controller per resource (Auth/ for guest flows)
│   ├── app/Http/Requests/       FormRequests (validation)
│   ├── app/Http/Resources/      API Resources (output shape)
│   ├── app/Models/, app/Enums/, app/Policies/
│   ├── app/Support/             domain helpers and integration adapters (InvoiceTotals, Costing,
│   │                            ExchangeRates, DosmReference, Billplz, NotificationPresenter, ...)
│   ├── app/Jobs/, app/Mail/, app/Notifications/, app/Console/Commands/
│   ├── routes/api.php           API routes (web middleware group for session auth; webhooks outside it)
│   ├── routes/console.php       scheduled commands
│   ├── database/{migrations,factories,seeders}/
│   ├── config/                  incl. finance, notifications, services (integration modes)
│   └── tests/{Feature,Unit}/
├── frontend/                React SPA
│   └── src/
│       ├── api/             fetch client + endpoint modules
│       ├── auth/            AuthContext, useAuth
│       ├── hooks/           TanStack Query hooks per module
│       ├── store/           DataProvider, useMe, demo data (Directories only)
│       ├── feedback/        toast/feedback provider
│       ├── theme/           theme provider and account sync
│       ├── config/          navigation, lifecycle
│       ├── lib/             constants (mirror backend enums), format and time helpers
│       ├── layout/          AppShell, TopBar, Sidebar, bell, command palette, quick-create
│       ├── components/      shared UI (ui.tsx, FormDialog, TabSwitcher, Assistant)
│       ├── features/        module parts (billing, dashboard, leave, notifications, profile, projects, ...)
│       └── pages/           one route page per module (*Page.tsx); guest/ for pages without the shell
├── docs/                    feature preservation and QA checklists, remaining-work reports
├── Tracker.html             original prototype (reference only)
└── Tracker_2.0_Master_Prompt.docx   requirements
```

## Where things go
- New endpoint: route in `routes/api.php`, controller, FormRequest, Resource, feature test.
- New screen: `pages/XPage.tsx`, a lazy route in `App.tsx`, an entry in `config/navigation.ts`. Put module-specific subcomponents and helpers in `features/<module>/`.
- New API call: add a function in `frontend/src/api/` that uses `client.ts`.
- Generated or vendor directories (`vendor/`, `node_modules/`, `storage/`) are not edited by hand.
