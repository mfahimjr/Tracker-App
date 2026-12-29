# Requirements Document

## Introduction

This spec adds three Phase 4 integrations: attendance geocoding, weather and flood alerts, and Gmail. Each follows the existing integration pattern (`BNM_MODE`, `DOSM_MODE`, `BILLPLZ_MODE`): it starts in a labelled demo or simulator mode, needs no account to run locally, and never switches to live without configuration (master prompt section 20).

Existing groundwork:
- `AttendanceController`, `AttendanceRecord`, `WorkLocation` and `App\Support\LocationVerifier` record clock-in with browser coordinates and accuracy, a Google Maps link for OnSite, and distance from a work location. The map is an illustration.
- Reminders and password reset send mail through the `log` mailer to a `mail` log channel. The leave notification classes must stay database-only (guard test `LeaveNotificationChannelTest`).
- A "Compose Gmail" link exists on reminders and opens a Gmail compose window in the browser.
- `config/services.php` holds integration modes. Adapters live in `app/Support`. The notification centre, `NotificationPresenter` and scheduled commands exist.

Out of scope:
- A full mail client: reading, searching or syncing the user's inbox.
- Sending from Gmail on behalf of the company mailbox for system email. System email keeps the configured mailer.
- Real-time weather maps, radar or a flood map. Only text alerts and a status card are shown.
- Push notifications to phones.

Assumptions taken without asking, to be confirmed at review:
- **Geocoding provider:** an `Geocoder` interface with `demo` (offline lookup table of Malaysian sample places, labelled) and `live` modes. The live provider is configurable (default OpenStreetMap Nominatim for low volume, or Google Geocoding with a key). Nominatim's usage policy requires an identifying User-Agent and at most 1 request per second, so lookups run in a queue with a limiter.
- **Weather and flood source:** the Malaysian government open data API (data.gov.my) for MET Malaysia forecasts and warnings, with a `demo` mode of fixed labelled samples. Flood information uses the public water level data from JPS (Jabatan Pengairan dan Saliran) if its endpoint is available and licensed for this use. The exact endpoints are confirmed during implementation and kept in config, and the spec does not depend on them.
- **Alerts are advisory** and show the source, issue time and a link. They never block clock-in.
- **Areas:** alerts are matched to Work Locations by state or district stored on the Work Location. Staff working from home use the state of their last clock-in or their profile state if set.
- **Gmail:** each user connects their own Google account with OAuth 2.0 (authorisation code flow with PKCE). Only the scope to send mail (`gmail.send`) is requested. Tokens are encrypted at rest. The user's Google Cloud project, consent screen and verification are deployment steps outside this spec.
- **Gmail use:** send a reminder email, an announcement summary or a custom email from Tracker as the user, with the sent message stored as a record (recipient, subject, time, status) but not the body.
- **Time zone:** all displays use Asia/Kuala_Lumpur, instants are UTC ending in `Z`.

## Glossary

- **Tracker**, **Frontend**, **Backend**, **Manager**, **Work_Location**: as in earlier specs.
- **Geocoder**: The Backend interface offering `reverse(lat, lng)` and `forward(address)`.
- **Geocode_Result**: A formatted address, state, district and country, with the provider and a timestamp.
- **Weather_Service**: The Backend adapter for forecasts and warnings.
- **Alert**: A weather warning or flood notice with source, severity, areas, issue time, expiry and link.
- **Alert_Area**: A Malaysian state and optional district.
- **Gmail_Connection**: A user's stored OAuth grant to send mail.
- **Gmail_API**: The Backend endpoints under `/api/v1/gmail`.
- **Integration_Mode**: `demo`, `simulator` or `live` as appropriate to each adapter.

## Requirements

### Requirement 1: Geocoder adapter and modes

**User Story:** As the owner of the system, I want geocoding to work without accounts and go live only by configuration.

#### Acceptance Criteria

1. THE Tracker SHALL read `GEOCODING_MODE` (default `demo`), provider, base URL, key and contact email from `config/services.php`.
2. IF `GEOCODING_MODE=live` and a required setting is missing, THEN THE Tracker SHALL stay in demo mode and report the reason on the integrations status.
3. WHILE the mode is demo, THE Backend SHALL make no network call, and results SHALL be labelled "Demo address".
4. THE live adapter SHALL send an identifying User-Agent, a timeout of 10 seconds, at most 1 request per second per provider (through a queue limiter), and SHALL cache results for 30 days keyed by coordinates rounded to 4 decimal places.
5. THE Tracker SHALL never send names or other personal data to the geocoding provider, only coordinates or an address string.
6. IF the provider fails or times out, THEN THE Tracker SHALL record the failure, keep the attendance record unchanged and retry up to 3 times with backoff.

### Requirement 2: Attendance geocoding

**User Story:** As a manager reviewing attendance, I want to see a readable address for each clock-in.

#### Acceptance Criteria

1. WHEN an attendance record with coordinates is created, THE Tracker SHALL queue a reverse geocoding job after the response, and SHALL NOT delay or fail clock-in if geocoding is slow or down.
2. THE Tracker SHALL store the Geocode_Result on the record (`address`, `state`, `district`, `geocoded_at`, `geocode_source`) and SHALL leave them null when unavailable.
3. WHEN an OnSite record has a Google Maps link and no coordinates, THE Tracker SHALL extract coordinates from the link when the link contains them, and SHALL NOT call a provider to resolve shortened links.
4. THE Attendance page and the CSV export SHALL show the address and, for managers, the state and district.
5. THE Tracker SHALL show the address to the record's owner and managers only, and the Attendance API SHALL apply the existing visibility rules.
6. THE Tracker SHALL provide a Manager action to retry geocoding for a record, and a command `attendance:geocode-missing` to process records without an address from the last 30 days.
7. THE Work_Location form SHALL offer forward geocoding of an address (Managers only) to suggest coordinates, which the Manager confirms before saving, and SHALL show the Geocode_Result's provider label.
8. THE address SHALL be treated as informational. THE verification result of `LocationVerifier` SHALL NOT depend on it.

### Requirement 3: Weather and flood data adapter

**User Story:** As the owner of the system, I want weather and flood data fetched safely and cached.

#### Acceptance Criteria

1. THE Tracker SHALL read `WEATHER_MODE` and `FLOOD_MODE` (default `demo`) and their base URLs and timeouts from `config/services.php`, with the same missing-configuration rule as Requirement 1.2.
2. THE Weather_Service SHALL fetch forecasts and warnings on a schedule every 30 minutes, and flood notices every 15 minutes, and SHALL store normalised Alerts in `alerts` with source, external id, type (`weather`, `flood`), severity (`info`, `watch`, `warning`, `danger`), title, body, areas, issued_at, expires_at and source_url.
3. THE Tracker SHALL de-duplicate Alerts by source and external id, update changed ones, and mark Alerts expired after `expires_at` or when the source no longer lists them.
4. THE Tracker SHALL keep the last good data when a fetch fails, record the failure with the time, and show "Last updated" on every display.
5. THE Tracker SHALL sanitise and truncate source text to 2,000 characters and SHALL treat it as plain text.
6. THE demo mode SHALL provide labelled samples including one warning and one flood notice for at least two states, so the feature can be demonstrated.
7. THE Tracker SHALL show the source and a "Demo data" label in demo mode, and SHALL NOT present demo data as real.

### Requirement 4: Alert matching and notification

**User Story:** As a staff member or manager, I want to be told about warnings that affect where I work.

#### Acceptance Criteria

1. THE Tracker SHALL add `state` and `district` to Work_Location, editable by Managers, with the states of Malaysia as the allowed values.
2. THE Tracker SHALL match an Alert to a user when the Alert's areas include the state of the user's Work_Location assigned for the day, their last clock-in state, or the state on their profile.
3. WHEN a new Alert of severity `warning` or `danger` matches users, THE Tracker SHALL create one in-app notification per user per Alert, de-duplicated by user and Alert, with identifiers only, and SHALL respect the user's notification preferences.
4. THE `NotificationPresenter` SHALL build the text from the stored Alert and show "Alert no longer available" when it is expired and removed.
5. THE Tracker SHALL notify Managers of danger-level alerts for any state where a Work_Location exists, and SHALL NOT send email for alerts.
6. THE notification links SHALL open the Alert detail.

### Requirement 5: Alerts display

**User Story:** As a user, I want to see current weather and flood alerts in the app.

#### Acceptance Criteria

1. THE Dashboard SHALL show an "Alerts" card listing active Alerts for the user's areas, with severity text and icon in addition to colour, source, issue time and "Last updated".
2. THE Attendance page SHALL show a banner when an active `warning` or `danger` Alert matches the selected Work_Location, with a link, and the banner SHALL NOT block clock-in.
3. THE Tracker SHALL provide `GET /api/v1/alerts` (active, filter by state and type, paginated) and `GET /api/v1/alerts/{alert}` to signed-in users.
4. THE Tracker SHALL provide a Manager-only `POST /api/v1/alerts/refresh`, limited to 1 per minute, that queues a fetch.
5. THE Frontend SHALL show loading, empty ("No active alerts") and error states.

### Requirement 6: Gmail connection

**User Story:** As a user, I want to connect my Gmail so Tracker can send emails as me.

#### Acceptance Criteria

1. THE Tracker SHALL read `GMAIL_MODE` (`simulator` default, `live`), the Google client id, secret and redirect URI from `config/services.php`. WHILE the mode is simulator, THE Tracker SHALL make no call to Google, connect a labelled demo account and write sent emails to the `mail` log channel.
2. THE Gmail_API SHALL provide `GET /api/v1/gmail/status`, `POST /api/v1/gmail/connect` (returns the authorisation URL), `GET /api/v1/gmail/callback` and `DELETE /api/v1/gmail/connection`.
3. THE connect flow SHALL use the authorisation code flow with PKCE, a random `state` bound to the user session and expiring in 10 minutes, and the single scope `https://www.googleapis.com/auth/gmail.send` plus the minimum identity scope to read the account email address.
4. THE Tracker SHALL reject a callback with a missing, wrong or expired `state` with a safe error page, and SHALL NOT log codes or tokens.
5. THE Tracker SHALL store the refresh token and the access token encrypted (Laravel encrypted casts), with expiry, scopes and the Google account email, and SHALL never return tokens to the client.
6. WHEN the user disconnects, THE Tracker SHALL revoke the token with Google in live mode and delete the stored tokens, even if revocation fails.
7. IF Google reports the grant revoked or invalid, THEN THE Tracker SHALL mark the connection `needs_reconnect`, notify the user once and stop sending.
8. THE Settings page SHALL show the connection status, the connected address, connect and disconnect actions, and the simulator label.

### Requirement 7: Sending email with Gmail

**User Story:** As a user, I want to send an email from Tracker through my Gmail.

#### Acceptance Criteria

1. THE Gmail_API SHALL provide `POST /api/v1/gmail/send` with `to` (1 to 10 addresses), `subject` (1 to 200 characters), `body` (plain text up to 20,000 characters) and optional `related_type` and `related_id`, and SHALL return 409 when the user has no active connection.
2. THE Tracker SHALL validate addresses, reject header injection (carriage return or line feed in any header field) with 422 and build the MIME message with proper encoding of non-ASCII subject and body.
3. THE Tracker SHALL send through a queued job with retries on 429 and 5xx, and SHALL record each send in `gmail_messages` with user, recipients, subject, status (`queued`, `sent`, `failed`), Google message id, error code and time, and SHALL NOT store the body.
4. THE Tracker SHALL limit sends to 50 per user per day and 10 per minute, configurable, and SHALL return 429 when exceeded.
5. THE Tracker SHALL show only the user's own send history to them, and all history to Managers without recipients' bodies.
6. THE existing "Compose Gmail" link on reminders SHALL become a "Send via Gmail" action that opens a compose dialog prefilled with the reminder text when the user is connected, and SHALL keep opening the browser compose window when not connected.
7. THE Tracker SHALL let Relations contact pages open the same compose dialog with the contact's email prefilled.
8. THE Tracker SHALL NOT use Gmail for password resets, invitations, notifications or leave messages.
9. THE `LeaveNotificationChannelTest` guard SHALL keep passing, and a new test SHALL assert that no listener or notification class under `app/Notifications` references the Gmail sender.

### Requirement 8: Authorisation, privacy and operations

**User Story:** As the owner of the system, I want these integrations secure and observable.

#### Acceptance Criteria

1. THE Tracker SHALL put every new route behind authentication except the Gmail callback, which SHALL require the session and the `state` check, and `UnauthenticatedRejectionPropertyTest` SHALL be updated for that single exception with a test showing it rejects a missing session.
2. THE Tracker SHALL expose the status of each integration (mode, configured, last success, last failure, reason) through a service that the Phase 5 integrations page reads, and SHALL include it in `GET /api/v1/integrations/status` for Managers.
3. THE Tracker SHALL never include keys, tokens or secrets in responses, logs, error messages or the status service.
4. THE Tracker SHALL include a feature test per endpoint, with Staff denial for Manager-only endpoints, cross-user denial for Gmail history, and fake HTTP responses for every adapter.
5. THE Tracker SHALL document each mode, variable, quota and policy (including Nominatim limits and Google verification steps) in the README and `.env.example`.
6. THE Tracker SHALL schedule the alert fetches and `attendance:geocode-missing` in `routes/console.php`, and `composer dev` SHALL continue to run the scheduler.
7. THE Frontend SHALL pass `npm run lint` and `npm run build` and have component tests for the alerts card, the attendance banner and the Gmail compose dialog.
8. THE Tracker SHALL update the preservation and QA checklists.
