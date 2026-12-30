# Design Document

## Overview

Three adapters join the existing `App\Support` integration pattern: `Geocoder`, `Weather` and `GmailSender`. Each has a demo or simulator implementation selected by config, a status method read by the integrations status service, and fake-HTTP tests. Network work runs in queued jobs or scheduled commands so user requests never wait on a third party.

## Architecture

```mermaid
flowchart LR
    subgraph Frontend
        ATT[AttendancePage] --> AB[AlertBanner]
        DB[Dashboard] --> AC[AlertsCard]
        ST[SettingsPage] --> GC[GmailConnectCard]
        RM[Reminders, Relations] --> CD[GmailComposeDialog]
    end
    AB & AC & GC & CD --> Api[api/alerts.ts, api/gmail.ts]
    Api --> R[routes/api.php]
    R --> AlC[AlertController] & GmC[GmailController]
    AttC[AttendanceController] -->|after commit| GJ[GeocodeAttendance job] --> Geo[Geocoder]
    Sch[Scheduler] --> FA[alerts:fetch] --> Wx[WeatherService] --> Norm[AlertNormaliser] --> DBa[(alerts)]
    DBa --> Match[AlertMatcher] --> Notif[AlertNotification]
    GmC --> GAuth[GmailOAuth] & SJ[SendGmailMessage job] --> GS[GmailSender]
    Status[IntegrationStatus] --> Geo & Wx & GS
```

## Components and Interfaces

### Backend

- `config/services.php` additions: `geocoding` (`mode`, `provider`, `base_url`, `key`, `contact`, `timeout`), `weather` and `flood` (`mode`, `base_url`, `timeout`), `gmail` (`mode`, `client_id`, `client_secret`, `redirect`). `.env.example` gets the matching variables with demo defaults.
- `Support/Geocoding/Geocoder` interface, `DemoGeocoder` (nearest of a small table of Malaysian places within 50 km, otherwise "Demo address, Malaysia"), `NominatimGeocoder`, `GoogleGeocoder`. `GeocoderManager` picks the implementation and falls back to demo when config is incomplete. Results cached with `Cache::remember` for 30 days on a rounded coordinate key.
- `GeocodeAttendance` job (queue `integrations`, `RateLimited` middleware at 1 per second, 3 tries, backoff 10, 60, 300 seconds). Dispatched with `afterCommit` from `AttendanceController`.
- Migration adds to `attendance_records`: `address`, `state`, `district`, `geocoded_at`, `geocode_source`. `work_locations` gains `state`, `district`.
- `MapsLink::coordinates(string)` parses `@lat,lng`, `?q=lat,lng` and `/place/.../@lat,lng` forms, and returns null for others.
- `Support/Weather/WeatherService` with `DemoWeatherSource`, `DataGovMyWeatherSource` and `FloodSource` implementations. `AlertNormaliser` maps source fields to the `alerts` row and severity. `alerts:fetch` command (weather every 30 minutes, flood every 15) uses `updateOrCreate` on `(source, external_id)` and marks missing ones expired in one transaction.
- `alerts` table: id, source, external_id, type, severity, title, body, areas json, issued_at, expires_at, source_url, expired_at, timestamps. Index on `(expired_at, type)` and a unique `(source, external_id)`.
- `AlertMatcher` returns users for an Alert by state, from the day's Work_Location, last attendance state or `users.state` (new nullable column editable in Profile). `AlertNotification` (database, queued, type `alert`) stores `alert_id` only. `NotificationPresenter` gets an `alert` case.
- `AlertController` (`index`, `show`, `refresh` for Managers) with `AlertResource`. Throttle on refresh is 1 per minute.
- Gmail: `GmailOAuth` (builds authorisation URL with PKCE challenge, state stored in the session with expiry, exchanges the code through the HTTP client), `GmailConnection` model with `encrypted` casts on tokens, `GmailSender` interface with `SimulatorGmailSender` (writes to the `mail` log channel without body) and `GoogleGmailSender` (refreshes access token when near expiry, builds RFC 5322 message via Symfony Mime, calls the Gmail send endpoint with base64url), `SendGmailMessage` job, `GmailMessage` model for the record, `GmailController` and `GmailPolicy`. Rate limits via `RateLimiter::for('gmail-send')`.
- `IntegrationStatus` service returns an entry per integration: `name`, `mode`, `configured`, `reason`, `last_success_at`, `last_failure_at`. Adapters write these to a small `integration_runs` table (name, outcome, at, short error). `GET /api/v1/integrations/status` for Managers.
- Guard tests: extend `GuardTest` for the Gmail callback route exception, and add `GmailNotInSystemMailTest` scanning `app/Notifications`, `app/Listeners`, `app/Mail`.

### Frontend

- `api/alerts.ts`, `api/gmail.ts`, hooks `useAlerts`, `useGmail`.
- `features/alerts/{AlertsCard,AlertBanner,AlertBadge}.tsx`. Severity uses icon and text label. The Dashboard card is placed in the grid with the other KPI cards.
- `features/attendance`: address line in the history table and the location panel, Manager retry action, work location form with "Suggest coordinates" and confirmation.
- `features/gmail/{GmailConnectCard,GmailComposeDialog}.tsx`, used in Settings, Reminders and the Relations slide-over.
- The Profile page gets a State select for alert matching.

## Data Models

| Table | Change |
| --- | --- |
| `attendance_records` | adds address, state, district, geocoded_at, geocode_source |
| `work_locations` | adds state, district |
| `users` | adds state (nullable) |
| `alerts` | new, see above |
| `gmail_connections` | user_id (unique), google_email, access_token (encrypted), refresh_token (encrypted), expires_at, scopes, status (`active`, `needs_reconnect`), timestamps |
| `gmail_messages` | id, user_id, recipients json, subject, status, google_message_id, error_code, related_type, related_id, timestamps |
| `integration_runs` | id, name, outcome, error (short), created_at |

## Correctness Properties

### Property 1: Geocoding never affects clock-in
For any geocoder outcome (success, failure, timeout, malformed), the attendance record created by clock-in is identical in its core fields, and the response status is unchanged. **Validates: 2.1, 2.8**

### Property 2: Demo modes make no network calls
For any adapter in demo or simulator mode, running every public method performs zero HTTP requests. **Validates: 1.3, 3.6, 6.1**

### Property 3: Maps link parsing
For any generated coordinate pair and supported link format, parsing returns the same pair within rounding, and for unsupported forms returns null. **Validates: 2.3**

### Property 4: Alert upsert is idempotent
For any list of source items, fetching twice yields the same `alerts` rows, expired items are marked, and a failed fetch leaves rows unchanged. **Validates: 3.3, 3.4**

### Property 5: Alert notifications are matched and de-duplicated
For any alert and user set, exactly the users matching by area receive one notification each, at severity warning or danger, and a repeat run creates none. **Validates: 4.2, 4.3**

### Property 6: Alert text is plain and bounded
For any source text, stored title and body contain no markup that renders as HTML and are within the limit. **Validates: 3.5**

### Property 7: OAuth state binding
For any callback, the exchange happens exactly when the state matches the stored, unexpired value for that session, and tokens never appear in responses or logs. **Validates: 6.3, 6.4, 6.5, 8.3**

### Property 8: Email headers are injection free
For any generated recipients and subject, a value with CR or LF is rejected, and an accepted message has exactly the intended headers. **Validates: 7.2**

### Property 9: Gmail send limits and ownership
For any sequence of sends, requests beyond the limits return 429, and no user can read another's history unless a Manager, and no body is stored. **Validates: 7.3, 7.4, 7.5**

### Property 10: System mail never uses Gmail
No class in the notification, listener and mail namespaces references the Gmail sender. **Validates: 7.8, 7.9**

## Error Handling

- Provider errors in jobs are recorded in `integration_runs` with a short code, retried with backoff and never surfaced to the clock-in user.
- Weather and flood fetch failures keep old rows and show "Last updated" with a stale warning after 3 hours.
- Gmail: 401 or `invalid_grant` marks `needs_reconnect`. 429 and 5xx retry then mark the message `failed` with the code. Validation errors return 422 with field errors. No connection returns 409 with a stable code `gmail_not_connected`.
- OAuth callback errors redirect to Settings with a generic message and no provider details.

## Testing Strategy

- `Http::fake()` for every adapter, with recorded sample payloads in `tests/Fixtures/`.
- Property style tests for Properties 1 to 9 with seeded generators, and a scan test for Property 10.
- Feature tests per endpoint with Staff, Manager and cross-user cases.
- Vitest for the alert card and banner (severity text), compose dialog (connected, not connected, validation errors) and the attendance address display.
- Manual QA: demo labels, live sandbox checks with a real Google test user when credentials are available, and Nominatim rate behaviour.
