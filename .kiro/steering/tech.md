# Tech Stack

## Backend (`backend/`)
- PHP ^8.3, Laravel 13, MySQL 8 or MariaDB 10.4+ (this machine: XAMPP MariaDB on 3306, db `tracker`), database sessions, database queue
- Required timestamps in migrations use `->useCurrent()`: servers with `explicit_defaults_for_timestamp=OFF` otherwise add a hidden `ON UPDATE CURRENT_TIMESTAMP`
- Auth: Laravel Sanctum, session cookie + CSRF (routes use the `web` middleware group, `auth:web`)
- Packages: spatie/laravel-permission, spatie/laravel-activitylog, spatie/laravel-medialibrary
- Tests: PHPUnit 12 (`tests/Feature`, `tests/Unit`). Formatting: Laravel Pint (`.editorconfig` applies)
- API served on `http://localhost:8000` locally

## Frontend (`frontend/`)
- React 19, TypeScript, Vite 8, Tailwind CSS 4 (`@tailwindcss/vite`)
- React Router 7, TanStack Query 5
- Lint: oxlint (`.oxlintrc.json`)
- Vite dev server proxies `/api` and `/sanctum` to `localhost:8000`

## Commands
Backend (run in `backend/`):
- `composer setup`: install, create `.env`, key, migrate, build assets
- `composer dev` (`php artisan dev`): API server, queue listener, scheduler and Vite
- `composer test` or `php artisan test`: run tests
- `vendor/bin/pint`: format PHP
- `php artisan migrate`, `php artisan db:seed --class=RoleSeeder`

Frontend (run in `frontend/`):
- `npm install`, `npm run dev`, `npm run build` (runs `tsc -b`), `npm run lint`

## Conventions
- Money is whole sen (integers) end to end; never floats.
- Backend: thin controllers, validation in FormRequests (`app/Http/Requests`), output via API Resources (`app/Http/Resources`). Enums go in `App\Enums`. Add a feature test for each endpoint.
- Frontend: function components with hooks, `.tsx` for components and `.ts` otherwise. Call the API only through `src/api/client.ts`. The client sends credentials and handles the XSRF token. It throws `ApiError`, with Laravel 422 `errors` as `{ field: [msg] }`.
- Context pattern: split into `context.ts`, `Provider.tsx` and `useX.ts` (see `auth/`, `store/`, `feedback/`).
- Stage, status, leave, place, notification, finance and currency constants in `frontend/src/lib/constants.ts` and `config/lifecycle.ts` must stay in sync with the backend enums.
- Style: no semicolons, single quotes, 2-space indent in the frontend. Short comments that explain why and cite the spec section when relevant.
- Do not commit `.env`. Do not hand-edit lock files.
