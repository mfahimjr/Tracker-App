# Implementation Plan: Geocoding, Weather and Flood Alerts, Gmail

## Overview

Add three adapters with demo modes, their jobs and schedules, API endpoints and UI. Backend is PHP/Laravel, frontend is TypeScript/React. Tasks marked with `*` are optional tests.

## Tasks

- [ ] 1. Configuration and status service
  - [ ] 1.1 Add `geocoding`, `weather`, `flood` and `gmail` blocks to `config/services.php` and `.env.example`
    - _Requirements: 1.1, 3.1, 6.1, 8.5_
  - [ ] 1.2 Create `integration_runs`, `IntegrationStatus` and `GET /api/v1/integrations/status` for Managers
    - _Requirements: 8.2, 8.3_

- [ ] 2. Geocoding
  - [ ] 2.1 Create migrations for attendance address columns, `work_locations.state/district` and `users.state`
    - _Requirements: 2.2, 4.1_
  - [ ] 2.2 Implement `Geocoder`, `DemoGeocoder`, `NominatimGeocoder`, `GoogleGeocoder`, `GeocoderManager` and caching
    - _Requirements: 1.1 to 1.5_
  - [ ] 2.3 Implement `MapsLink::coordinates`
    - _Requirements: 2.3_
  - [ ] 2.4 Implement `GeocodeAttendance` job with limiter and retries, dispatch after commit, `attendance:geocode-missing` and the schedule
    - _Requirements: 1.6, 2.1, 2.6, 8.6_
  - [ ] 2.5 Add the manager retry endpoint, work location forward geocoding and Resource changes with visibility rules
    - _Requirements: 2.4, 2.5, 2.7_
  - [ ] 2.6* Write property tests for clock-in independence, demo no-network and link parsing
    - **Property 1**, **Property 2**, **Property 3**
    - **Validates: Requirements 1.3, 2.1, 2.3, 2.8**
  - [ ] 2.7 Write feature tests with `Http::fake()` including failure and timeout
    - _Requirements: 8.4_

- [ ] 3. Weather and flood alerts
  - [ ] 3.1 Create the `alerts` migration, model, factory, `AlertResource`
    - _Requirements: 3.2_
  - [ ] 3.2 Implement sources (demo and data.gov.my, flood), `AlertNormaliser` and `alerts:fetch` with idempotent upsert and expiry, and the schedule
    - _Requirements: 3.1, 3.3, 3.4, 3.5, 3.6, 3.7_
  - [ ] 3.3 Implement `AlertMatcher`, `AlertNotification`, the `alert` case in `NotificationPresenter` and preference handling
    - _Requirements: 4.2 to 4.6_
  - [ ] 3.4 Implement `AlertController` (`index`, `show`, `refresh`) and routes
    - _Requirements: 5.3, 5.4_
  - [ ] 3.5* Write property tests for upsert idempotency, matching and text sanitising
    - **Property 4**, **Property 5**, **Property 6**
    - **Validates: Requirements 3.3, 3.4, 3.5, 4.2, 4.3**
  - [ ] 3.6 Write feature tests with recorded fixtures
    - _Requirements: 8.4_

- [ ] 4. Checkpoint
  - Run `php artisan test` and `vendor/bin/pint`. Ask the user if questions arise.

- [ ] 5. Gmail backend
  - [ ] 5.1 Create `gmail_connections` and `gmail_messages` migrations, models with encrypted casts
    - _Requirements: 6.5, 7.3_
  - [ ] 5.2 Implement `GmailOAuth` (PKCE, state), connect, callback and disconnect with revocation, and the guard test update
    - _Requirements: 6.2, 6.3, 6.4, 6.6, 8.1_
  - [ ] 5.3 Implement `GmailSender`, `SimulatorGmailSender`, `GoogleGmailSender`, `SendGmailMessage` job and `needs_reconnect` handling
    - _Requirements: 6.7, 7.2, 7.3_
  - [ ] 5.4 Implement `POST /gmail/send`, history endpoints, limiters and policy
    - _Requirements: 7.1, 7.4, 7.5_
  - [ ] 5.5* Write property tests for OAuth state, header injection, limits and ownership, and the scan test for system mail
    - **Property 7**, **Property 8**, **Property 9**, **Property 10**
    - **Validates: Requirements 6.3, 6.4, 7.2, 7.4, 7.5, 7.8, 7.9**
  - [ ] 5.6 Write feature tests with `Http::fake()` for Google endpoints
    - _Requirements: 8.4_

- [ ] 6. Checkpoint
  - Run `php artisan test`. Ask the user if questions arise.

- [ ] 7. Frontend alerts and geocoding
  - [ ] 7.1 Create `api/alerts.ts`, hooks, `AlertsCard` on the Dashboard and `AlertBanner` on Attendance
    - _Requirements: 5.1, 5.2, 5.5_
  - [ ] 7.2 Show addresses in the Attendance history and location panel, add the Manager retry and the Work Location suggest-coordinates flow, and the State select in Profile
    - _Requirements: 2.4, 2.7, 4.2_
  - [ ] 7.3 Write component tests for the card, banner and address display
    - _Requirements: 8.7_

- [ ] 8. Frontend Gmail
  - [ ] 8.1 Create `api/gmail.ts`, hooks, `GmailConnectCard` in Settings and the callback return handling
    - _Requirements: 6.8_
  - [ ] 8.2 Create `GmailComposeDialog` and wire it into Reminders and the Relations slide-over, keeping the browser compose fallback
    - _Requirements: 7.6, 7.7_
  - [ ] 8.3 Write component tests for the dialog states
    - _Requirements: 8.7_

- [ ] 9. Documentation and final checks
  - [ ] 9.1 Update README, `.env.example`, preservation and QA checklists
    - _Requirements: 8.5, 8.8_
  - [ ] 9.2 Run `UnauthenticatedRejectionPropertyTest`, `php artisan test`, `vendor/bin/pint`, `npm run lint`, `npm run build` and frontend tests
    - _Requirements: 8.1, 8.7_

- [ ] 10. Final checkpoint
  - Ensure all tests pass. Ask the user if questions arise.
