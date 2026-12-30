# Implementation Plan: Phase 5 Platform

## Overview

Deliver the integrations page, user administration, org settings, audit log, security hardening, DataTable, performance work, accessibility, translation and documentation. Order matters: safeguards and the audit log come first because later screens record into them, and translation comes last so strings are moved once. Tasks marked with `*` are optional tests.

## Tasks

- [ ] 1. Audit log foundation
  - [ ] 1.1 Create `audit_events` migration, append-only model, `Support/Audit::record()` and the `audit:prune` command with schedule
    - _Requirements: 5.1, 5.2, 5.3, 5.5, 5.6_
  - [ ] 1.2 Record sign-in, sign-out, password change and reset, invitation and Directories permission events through listeners and calls
    - _Requirements: 5.1_
  - [ ] 1.3 Implement `AuditLogController` (union with activity log, filters, CSV) and policy
    - _Requirements: 5.4_
  - [ ] 1.4* Write property test for append-only and secret-free entries
    - **Property 5**
    - **Validates: Requirements 5.3, 5.5**

- [ ] 2. User administration
  - [ ] 2.1 Add migration for `users.locale`, `last_login_at`, `deactivated_at` where missing, and record `last_login_at` on sign-in
    - _Requirements: 2.8, 10.2_
  - [ ] 2.2 Implement `RoleSafeguards` with row locking, and `UserAdminPolicy`
    - _Requirements: 3.1, 3.2, 3.3_
  - [ ] 2.3 Implement `UserAdminController`, FormRequests, Resources and routes (list, show, update, deactivate, reactivate, send reset, revoke sessions)
    - _Requirements: 2.1 to 2.6, 3.4_
  - [ ] 2.4 Extend `Support/Sessions` to revoke tokens and sessions, and cancel invitations and Gmail connections on deactivation
    - _Requirements: 2.5_
  - [ ] 2.5 Record every action in the audit log and block hard delete
    - _Requirements: 2.9, 2.10_
  - [ ] 2.6* Write property tests for the last CEO rule, the role matrix and deactivation
    - **Property 1**, **Property 2**, **Property 3**
    - **Validates: Requirements 2.5, 3.1, 3.2, 3.3**
  - [ ] 2.7 Write feature tests for each endpoint and the read-only Roles endpoint
    - _Requirements: 3.5, 12.2_

- [ ] 3. Organisation settings
  - [ ] 3.1 Create `org_settings` and `holidays` migrations, models, seeder from config defaults, controller, FormRequests and routes
    - _Requirements: 4.1, 4.2, 4.4_
  - [ ] 3.2 Add `OrgCalendar` and make `LeaveDays` and `LeaveConflicts` use it with config fallback
    - _Requirements: 4.3_
  - [ ] 3.3* Write property test that default settings preserve leave results, and run the existing leave tests
    - **Property 9**
    - **Validates: Requirements 4.3, 4.6**
  - [ ] 3.4 Extend `/app-config` with the non-sensitive subset and audit changes
    - _Requirements: 4.2, 4.5_

- [ ] 4. Integrations page backend
  - [ ] 4.1 Create `IntegrationRegistry` and adapters' `status()` and `test()` for BNM, DOSM and Billplz, and register those from the Phase 4 integrations and AI specs when present
    - _Requirements: 1.2, 1.4_
  - [ ] 4.2 Implement `IntegrationController@index/test` with limiter, audit entry and recent Billplz webhook events without payloads
    - _Requirements: 1.1, 1.3, 1.4, 1.6_
  - [ ] 4.3* Write property test that responses never contain secret values
    - **Property 4**
    - **Validates: Requirements 1.3**
  - [ ] 4.4 Write feature tests with Staff denial and failing adapters
    - _Requirements: 1.7, 12.2_

- [ ] 5. Security hardening
  - [ ] 5.1 Add `SecurityHeaders` middleware and a CSP for the built app, with tests
    - _Requirements: 6.3_
  - [ ] 5.2 Review and set session cookie config, session regeneration test
    - _Requirements: 6.4_
  - [ ] 5.3 Implement `LoginThrottle` lockout and `PasswordRules`, wire into sign-in, reset, change and invitation acceptance
    - _Requirements: 6.6, 6.7_
  - [ ] 5.4* Write property tests for lockout uniformity and password rules
    - **Property 7**, **Property 8**
    - **Validates: Requirements 6.6, 6.7**
  - [ ] 5.5 Write `RouteAuthorisationTest` with the allow-list, limiter existence test, error format test and webhook replay test
    - _Requirements: 6.2, 6.5, 6.9, 6.11_
    - **Property 6**
  - [ ] 5.6 Run `composer audit`, `npm audit`, secret scan and fix findings
    - _Requirements: 6.8, 6.10_
  - [ ] 5.7 Write `docs/security-review.md` and the data protection note
    - _Requirements: 6.1, 6.12_

- [ ] 6. Checkpoint
  - Run `php artisan test` and `vendor/bin/pint`. Ask the user if questions arise.

- [ ] 7. Frontend admin screens
  - [ ] 7.1 Turn Settings into tabs, add `api/admin.ts` and hooks
    - _Requirements: 2.1, 3.5_
  - [ ] 7.2 Build Users tab (list, edit, deactivate, reactivate, reset, sessions, invitations merged)
    - _Requirements: 2.2 to 2.8_
  - [ ] 7.3 Build Roles tab, Organisation tab (with holidays) and Integrations tab with test action and labels
    - _Requirements: 1.2, 1.5, 3.5, 4.1_
  - [ ] 7.4 Build Audit log tab with filters and export
    - _Requirements: 5.7_
  - [ ] 7.5 Write component tests for tab visibility by role and the integrations page failure states
    - _Requirements: 1.7, 12.4_

- [ ] 8. DataTable
  - [ ] 8.1 Build `DataTable`, `useTableState`, `ColumnMenu` and toolbar with unit tests
    - **Property 12**
    - _Requirements: 7.1, 7.2, 7.3_
  - [ ] 8.2 Migrate the new Users and Audit log tables, then Projects, Attendance, Leave, Relations, Invoices, Transactions, Subscriptions and Directories, one task each, running the page tests after each
    - _Requirements: 7.5, 7.7_
  - [ ] 8.3 Add server-side CSV export hooks where modules lack them
    - _Requirements: 7.4_

- [ ] 9. Performance
  - [ ] 9.1 Create `QueryBudget` helper and tests for every list and summary endpoint
    - **Property 13**
    - _Requirements: 8.2_
  - [ ] 9.2 Run `EXPLAIN` on list queries, add missing indexes in migrations, record in `docs/performance.md`
    - _Requirements: 8.1_
  - [ ] 9.3 Document and review cache keys and invalidation, set `staleTime` per hook
    - _Requirements: 8.3, 8.5_
  - [ ] 9.4 Add `demo:load-test-data`, bundle size budget script, lazy load heavy viewers, measure and record results
    - _Requirements: 8.4, 8.6, 8.7, 8.8_

- [ ] 10. Accessibility
  - [ ] 10.1 Add `SkipLink`, `usePageTitle`, live regions, focus return and focus-on-first-error behaviour
    - _Requirements: 9.5, 9.7_
  - [ ] 10.2 Add `vitest-axe` tests for every page and fix violations
    - _Requirements: 9.1, 9.2, 9.4_
  - [ ] 10.3 Audit keyboard use of shell, calendar, Board and Timeline views, dialogs and menus and fix findings
    - _Requirements: 9.3, 9.6_
  - [ ] 10.4 Write `docs/accessibility.md` with the manual checklist and results
    - _Requirements: 9.8_

- [ ] 11. Checkpoint
  - Run all backend and frontend tests. Ask the user if questions arise.

- [ ] 12. Translation
  - [ ] 12.1 Build `I18nProvider`, `useT`, `useFormat`, lazy catalogues, locale detection and the Language setting with `PATCH` on the profile
    - **Property 11**
    - _Requirements: 10.1, 10.2, 10.5_
  - [ ] 12.2 Add the `i18n-check` script and the hard-coded string lint, run in `npm test`
    - **Property 10**
    - _Requirements: 10.7_
  - [ ] 12.3 Add `SetLocale`, `lang/en`, `lang/ms`, enum labels, `NotificationPresenter` and mail translation by recipient Locale
    - _Requirements: 10.4, 10.6_
  - [ ] 12.4 Move strings module by module (shell, auth, dashboard, projects, leave, attendance, relations, finance, directories, profile, settings, assistant), one task each, running tests after each
    - _Requirements: 10.3, 10.9_
  - [ ] 12.5 Check long Malay text in navigation, buttons and tables, and fix layout
    - _Requirements: 10.8_

- [ ] 13. Documentation and release
  - [ ] 13.1 Update the README, write `docs/architecture.md`, `docs/runbook.md`, `docs/user-guide.md` (English and Malay) and `docs/release-checklist.md`
    - _Requirements: 11.1, 11.2, 11.4, 11.5, 11.6_
  - [ ] 13.2 Add `docs:routes`, generate `docs/api-routes.md` and `RouteDocsTest`
    - _Requirements: 11.3_
  - [ ] 13.3 Update preservation and QA checklists, steering files and Remaining Work notes
    - _Requirements: 11.7_
  - [ ] 13.4 Run `UnauthenticatedRejectionPropertyTest`, `GuardTest`, `php artisan test`, `vendor/bin/pint`, `npm run lint`, `npm run build`, frontend tests and list changed existing tests with reasons
    - _Requirements: 12.1, 12.3, 12.4_

- [ ] 14. Final checkpoint
  - Ensure all tests pass. Ask the user if questions arise.
