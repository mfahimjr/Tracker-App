# Requirements Document

## Introduction

This spec completes Phase 2 of the Tracker 2.0 upgrade. Master prompt section 29 (`Tracker_2.0_Master_Prompt.docx`) defines Phase 2 as "Dashboard, Projects, Calendar, Leave, e-Attendance, Relations, Announcements, Profile and Reminders; replace memory state with persistent APIs". After `tracker-2-foundation`, `tracker-ui-refresh` and `tracker-2-leave`, Dashboard, Projects, Leave, e-Attendance, Relations and Announcements already run on the Laravel API. This spec moves Profile and Reminders off the in-browser demo store and adds the shell features chosen for this slice. It cites master prompt sections 5 to 7, 18, 19 and 21 to 28.

The Profile page reads `profile` and `reminders` from the in-memory demo store (`frontend/src/store/demo.ts`, with the types `Profile`, `NotifySettings` and `Reminder` in `store/types.ts`). A reload loses every edit, reminder recipients come from the prototype `TEAM` list, and no reminder is ever delivered. The application has no notification screen, Calendar page, command palette, quick-create menu, password reset or invitation flow.

Existing groundwork in the repository, which this spec builds on and may amend:

- `users` has `phone`, `photo_path`, `is_active`, `notification_settings` (json, nullable), `email_verified_at` and `password`. The `password_reset_tokens` and `sessions` tables exist. `UserResource` returns `photo_url`, which is always null today, and `DemoSeeder` sets `notification_settings` to `[]`.
- The `notifications` table exists (migration `2026_12_08_010651`). `App\Notifications\LeaveNotification` is queued, database-only and of type `leave`, and stores only `leave_id`, `action` and `history_id`. The listeners `NotifyManagersOfSubmission` and `NotifyApplicantOfDecision` deduplicate on recipient, action and `history_id`.
- `QUEUE_CONNECTION=database` and `MAIL_MAILER=log`. `composer dev` (`php artisan dev`) starts the server, a queue listener and Vite, but no scheduler, and `routes/console.php` schedules nothing.
- `CalendarController` (`GET /api/v1/calendar`) returns project start, project deadline, action item due and approved leave events. `frontend/src/features/dashboard/CalendarPanel.tsx` has month, week and agenda views.
- `AuthController` serves `POST /api/login` (10 per minute), logout and me. Demo login exists in the local environment only.
- `GuardTest` fails if a route URI matches `/register|demo-reset|reset-demo/i`. `UnauthenticatedRejectionPropertyTest` requires every `api/v1` route to answer 401 without a session. `LeaveNotificationChannelTest` scans every file in `app/Listeners` and `app/Notifications` for mail and Gmail references.

This spec supersedes `tracker-2-leave` Requirement 13.8 (no notification screen) and `tracker-2-foundation` Requirement 4.1 (sidebar groups). It keeps `tracker-2-leave` Requirement 13.7: leave notifications send no email.

Requirements by area:

| Area | Master prompt | Requirements |
| --- | --- | --- |
| A. Profile and Settings | 19 | 1 to 7 |
| B. Reminders | 18 | 8 to 11 |
| C. Notification centre | 5, 18 | 12 to 16 |
| D. Calendar | 5, 7, 18 | 17 and 18 |
| E. Command palette and quick-create | 5 | 19 to 21 |
| F. Password reset and invitations | 6, 24 | 22 to 25 |
| G. Shell, demo data, operations and quality | 21 to 28 | 26 to 32 |

In scope: the areas above, with their APIs, scheduled jobs, authorisation, synthetic seed data, documentation and tests.

Out of scope:

- Phase 5: Organisation Settings, full user management (deactivating users, changing roles), the role-permission editor, the API Integrations page and the audit-log viewer. Invitations get only the minimal manager screen of Requirement 23.
- Phase 4: the Gmail API (OAuth). The existing "Compose Gmail" link stays as it is. Also Directories, documents, meetings, and weather or flood alerts.
- Phase 3: finance notifications (outstanding invoices, confirmed payments, renewals), and invoices and subscription renewals on the calendar. Invoices and documents join the palette and quick-create when their modules reach the API.
- Bahasa Melayu translation, which is cross-cutting.
- The Admin-only Reset Demo Data action (section 21).
- Creating the first account in a production database. No production bootstrap exists today, and this spec adds none.

Assumptions taken without asking, to be confirmed at review:

- **Invitations:** CEO and Admin may invite, each with the Role Admin or Staff. Nobody invites a CEO through the app, and Staff cannot invite. Any Manager may resend or revoke any open invitation. An invitation expires 72 hours after it is sent.
- **Reminder recipients:** Staff set reminders only for themselves, following "manage personal reminders" (section 6). Managers may set reminders for any active user. Only the creator edits or deletes a reminder. A user sees the reminders they created or receive, and no others.
- **Lead time** is the recipient's "Remind me" preference (section 19), not a field of each reminder. A reminder is delivered at its due time minus the recipient's lead time. A sent reminder can be deleted but not edited.
- **Reminder times** are entered and shown as Asia/Kuala_Lumpur wall-clock time, whatever the browser's timezone. The API accepts `YYYY-MM-DDTHH:mm` in the display timezone (`config('app.display_timezone')`), stores the UTC instant, and returns UTC ISO 8601 ending in `Z`, like the other timestamps. Malaysia has no daylight saving, so each local time maps to exactly one UTC instant.
- **Email:** only reminders, password resets and invitations send email in this spec. A reminder is emailed when it has the email option and the recipient's Email channel is on. Every other notification is in-app only. The demo "simulated outbox" (section 25) is the `log` mailer writing to its own `mail` log channel, so reset and invitation links appear in that file in local use. Configuring a live mailer is a deployment step outside this spec.
- **Changing your email** needs the current password. Changing name, phone or photo does not.
- **Theme** moves to the user record so that it follows the user across devices. Local storage keeps a copy, so the theme still applies before first paint and on the sign-in pages.
- **Language:** no language preference is stored or shown. The translation spec adds it together with the translations, so the UI never offers a setting that does nothing.
- **Notification preferences** apply to notifications created after a change. Existing notifications stay.
- **Notification text:** every notification stores identifiers only, as leave notifications do today. The API builds the text when it lists notifications and applies the viewer's permissions, so leave and attendance restrictions hold and deleted records show as unavailable.
- **Deadline notifications:** an action item notifies its owner on its due date and once more when it is overdue. A project notifies its owner and members when its deadline is 7 days away or less, and once more when it is overdue. Overdue notices are created only during the 7 days after the date, so the first run on old data floods nobody. Dates are compared in the display timezone.
- **Billing alerts:** the Profile inbox keeps its demo overdue-invoice alerts (a preserved feature) but shows them to Managers only, matching the Billing restriction. A Billing switch in the Managers' notification preferences controls them until Phase 3 brings real finance notifications.
- **Send via Gmail** on a reminder opens a Gmail compose window addressed to the recipient. It no longer marks the reminder sent, because delivery is now automatic.
- **Profile photos** are stored on the private disk and served to signed-in users through the API, like leave attachments, instead of the public `storage` link that `UserResource` assumes today.
- **Profile and Settings** are two pages, as in the section 5 sidebar. Profile keeps its nine preserved features. Settings holds Personal information, Appearance, Security, Notification preferences and, for Managers, Invitations. Both pages edit the same server data.
- **Mail guard test:** `LeaveNotificationChannelTest` is narrowed to the leave notification and listener classes, so leave notifications stay database-only while the classes added here may send mail.

## Glossary

- **Tracker**: The Tracker 2.0 web application, comprising the Frontend and the Backend.
- **Frontend**: The React and TypeScript single-page application in `frontend/`.
- **Backend**: The Laravel API in `backend/`.
- **Shell**: The application layout made of the Sidebar, the Top_Bar and the routed page (`frontend/src/layout/`).
- **Sidebar**: The collapsible left navigation, and the mobile drawer that replaces it below 768 pixels.
- **Top_Bar**: The header of the Shell with breadcrumbs, page title and the controls of Requirement 26.
- **Demo_Workspace_Indicator**: The persistent label identifying the Pepper Labs Demo Workspace, defined in `tracker-2-foundation`.
- **Role**: One of CEO, Admin or Staff.
- **Manager**: A user whose Role is CEO or Admin.
- **Active_User**: A user whose `is_active` flag is true.
- **Display_Timezone**: Asia/Kuala_Lumpur (UTC+8, no daylight saving), read from `config('app.display_timezone')`.
- **Policy**: A Laravel authorization policy that decides whether a user may act on a record.
- **Abilities**: The permissions of the signed-in user that the Auth_API returns, derived from the Policies: create a project, create an action item, apply for leave, create a contact, create a Reminder, set Reminders for other users, create an announcement and manage Invitations.
- **Activity_Log**: The Spatie activity log.
- **Auth_API**: The Backend endpoints outside `/api/v1` for sessions and guests: `/api/login`, `/api/logout`, `/api/me`, `/api/forgot-password`, `/api/reset-password`, `/api/invitations/{token}` and `/api/invitations/{token}/accept`.
- **Profile_API**: The Backend endpoints under `/api/v1/profile` for the signed-in user's Personal_Information, Photo, password and Preferences.
- **Personal_Information**: A user's name, email, phone and Photo.
- **Photo**: A profile image (JPG, PNG or WebP, at most 2 MB) stored on the private disk.
- **Password_Rules**: A new password has at least 8 and at most 72 characters and matches its confirmation.
- **Theme**: One of Light, Dark or System, as defined in `tracker-2-foundation`.
- **Channel**: A delivery route for notifications: In-app (the Notification_Centre) or Email.
- **Notification_Category**: One of Leave, Reminders, Action items, Project deadlines, Announcements, Attendance or Billing. Billing has no notification source in this spec; its switch controls the demo overdue-invoice alerts of the Profile inbox.
- **Lead_Time**: One of At due time (0 minutes), 1 hour before (60 minutes) or 1 day before (1,440 minutes).
- **Preferences**: A user's Theme, the In-app and Email Channel switches, one switch per Notification_Category, and the Lead_Time, stored on the Backend.
- **Profile_Page**: The Frontend page `ProfilePage.tsx` at `/profile`.
- **Settings_Page**: The Frontend page at `/settings` with the tabs Personal information, Appearance, Security, Notification preferences and Invitations.
- **Reminder**: A note with text, a Recipient, a Remind_At time, an email option, a creator and a Reminder_Status.
- **Recipient**: The Active_User a Reminder is addressed to.
- **Remind_At**: The due date and time of a Reminder, stored in UTC.
- **Delivery_Time**: The Remind_At of a Reminder minus the Lead_Time of its Recipient.
- **Reminder_Status**: Scheduled (not yet processed by the Reminder_Dispatcher) or Sent (processed). What a Sent Reminder delivered depends on the Recipient's Preferences.
- **Own_Reminder**: For a viewer, a Reminder that the viewer created or receives.
- **Reminder_API**: The Backend endpoints under `/api/v1/reminders`.
- **Reminder_Dispatcher**: The scheduled Backend command and the queued jobs that process Reminders whose Delivery_Time has passed.
- **Deadline_Check**: The scheduled Backend command that creates action item and project deadline Notifications.
- **Open_Action_Item**: An action item without a completion time.
- **Open_Project**: A project with at least one lifecycle stage whose status is not Complete.
- **Scheduler**: The Laravel Scheduler, configured in `routes/console.php`.
- **Queue_Worker**: A Laravel queue worker on the `database` connection.
- **Simulated_Outbox**: The `log` mailer writing to the `mail` log channel (`storage/logs/mail.log`), which stands in for real email delivery in local and demo use (master prompt section 25).
- **Notification**: One database notification for one recipient, in one Notification_Category, referring to one Related_Record.
- **Related_Record**: The leave request, Reminder, action item, project, announcement or attendance record that a Notification refers to.
- **Idempotency_Key**: A string that identifies the source event of a Notification. A recipient holds at most one Notification per Idempotency_Key.
- **Notification_API**: The Backend endpoints under `/api/v1/notifications`.
- **Bell**: The Top_Bar button that shows the unread Notification count and opens the notification panel.
- **Notifications_Page**: The Frontend page at `/notifications`.
- **Notification_Centre**: The Bell, its panel and the Notifications_Page.
- **Calendar_API**: The Backend endpoint `GET /api/v1/calendar`.
- **Calendar_View**: The shared Frontend calendar component used by the Calendar_Page and the Dashboard project calendar, built from `CalendarPanel.tsx`.
- **Calendar_Page**: The Frontend page at `/calendar`.
- **Command_Palette**: The search dialog that opens with Ctrl+K or Cmd+K.
- **Search_API**: The Backend endpoint `GET /api/v1/search`.
- **Quick_Create_Menu**: The Top_Bar menu that opens create forms for new records.
- **Reset_Link**: A Frontend URL carrying a single-use password reset token that is valid for 60 minutes.
- **Invitation**: An offer of an account to one email address, with a name, a Role, a single-use token, the inviting Manager, a sent time and an expiry time.
- **Invitation_Status**: Pending (not accepted, not revoked, before the expiry time), Expired (not accepted, not revoked, after the expiry time), Accepted or Revoked.
- **Invitation_API**: The Manager endpoints under `/api/v1/invitations`.
- **Accept_Page**: The Frontend page at `/invitations/:token` where an invitee sets a password.
- **Guest_Pages**: The Frontend pages available without a session: Login, Forgot password, Reset password and the Accept_Page.
- **Leave_API**: The Backend endpoints under `/api/v1/leaves`, defined in `tracker-2-leave`.
- **Applicant**: The user for whom a leave request is made, as defined in `tracker-2-leave`.
- **Demo_Store**: The in-memory data of `frontend/src/store/demo.ts`, served through `DataProvider` and `useData`.
- **Seeder**: The deterministic Laravel demo seeders called by `DatabaseSeeder`.
- **Synthetic_Data**: Fictional data created by the Seeder, using `example.com` addresses and no real personal data.
- **Preservation_Checklist**: The document `docs/feature-preservation-checklist.md`.
- **README**: The root `README.md` of the repository, which holds the setup and run instructions.

## Requirements

### Requirement 1: Personal information

**User Story:** As a user, I want to view and edit my name, email and phone, so that colleagues see correct details and my changes persist.

#### Acceptance Criteria

1. WHEN a user signs in through `POST /api/login` or an authenticated user requests `GET /api/me`, THE Auth_API SHALL return the user's id, name, email, phone, Role, photo URL, Preferences and Abilities.
2. WHEN an authenticated user submits valid data to `PATCH /api/v1/profile`, THE Profile_API SHALL update only the supplied name, email and phone, and return the updated user.
3. IF the name is empty after trimming or longer than 255 characters, THEN THE Profile_API SHALL respond with status 422 and a field-level message on the name.
4. IF the email is not a valid address, is longer than 255 characters, or belongs to another user in any letter case, THEN THE Profile_API SHALL respond with status 422 and a field-level message on the email.
5. IF the phone is longer than 30 characters or contains a character other than a digit, space, plus sign, hyphen or parenthesis, THEN THE Profile_API SHALL respond with status 422 and a field-level message on the phone.
6. IF a request changes the email without the user's correct current password, THEN THE Profile_API SHALL respond with status 422 and a field-level message on the current password, and keep the stored email.
7. THE Profile_API SHALL store an email trimmed and in lower case.
8. THE Profile_API SHALL ignore any Role, active flag, password or user id supplied to `PATCH /api/v1/profile`.
9. WHEN a user's email changes, THE Backend SHALL record an Activity_Log entry with the acting user and the old and new email.

### Requirement 2: Profile photo

**User Story:** As a user, I want to upload and remove a profile photo, so that colleagues recognise me.

#### Acceptance Criteria

1. WHEN an authenticated user uploads a valid image to `POST /api/v1/profile/photo`, THE Profile_API SHALL store the image as the user's Photo and return the updated user.
2. THE Profile_API SHALL accept only JPG, PNG and WebP images of at most 2 MB, validated by content type and extension.
3. IF the upload is missing, is not an accepted image type or exceeds 2 MB, THEN THE Profile_API SHALL respond with status 422 and a field-level message, and keep the previous Photo.
4. WHEN a Photo is replaced or removed, THE Backend SHALL delete the previous file from storage.
5. WHEN an authenticated user requests `DELETE /api/v1/profile/photo`, THE Profile_API SHALL remove the Photo and return the updated user with a null photo URL.
6. THE Backend SHALL store each Photo on the private disk under a random file name and SHALL expose no Photo through a public URL.
7. WHEN an authenticated user requests `GET /api/v1/users/{id}/photo` for a user who has a Photo, THE Backend SHALL stream the Photo with its content type.
8. IF the named user has no Photo, THEN THE Backend SHALL respond with status 404 to a photo request.
9. WHEN a Photo changes, THE Backend SHALL return a different photo URL, so that browsers load the new image instead of a cached one.

### Requirement 3: Password change

**User Story:** As a user, I want to change my password, so that I control access to my account.

#### Acceptance Criteria

1. WHEN an authenticated user submits the correct current password and a new password that meets the Password_Rules to `PUT /api/v1/profile/password`, THE Profile_API SHALL store the new password hashed and respond with status 204.
2. IF the current password is wrong, THEN THE Profile_API SHALL respond with status 422 and a field-level message on the current password, and keep the old password.
3. IF the new password fails the Password_Rules or equals the current password, THEN THE Profile_API SHALL respond with status 422 and a field-level message on the new password.
4. WHEN a password is changed, THE Backend SHALL end every other session of that user, invalidate the user's remember-me tokens, and keep the current session signed in.
5. WHEN a password is changed, THE Backend SHALL record an Activity_Log entry with the acting user and without any password value.

### Requirement 4: Preferences

**User Story:** As a user, I want my appearance and notification choices saved to my account, so that they apply on every device.

#### Acceptance Criteria

1. WHEN an authenticated user requests `GET /api/v1/profile/preferences`, THE Profile_API SHALL return the user's Preferences.
2. WHEN an authenticated user submits valid values to `PATCH /api/v1/profile/preferences`, THE Profile_API SHALL store only the supplied values and return the full Preferences.
3. WHERE a user has no stored value for a preference, THE Profile_API SHALL use the default: Theme System, In-app on, Email on, every Notification_Category on, and Lead_Time 1 hour before.
4. IF a Theme, Lead_Time, Channel or Notification_Category value is not one of the defined values, THEN THE Profile_API SHALL respond with status 422 and a field-level message.
5. FOR ALL valid Preferences, storing and then reading the Preferences SHALL return the stored values (round trip).
6. THE Backend SHALL define Theme, Lead_Time and Notification_Category as PHP backed enums in `App\Enums`.
7. THE Frontend SHALL define Theme, Lead_Time and Notification_Category in `frontend/src/lib/constants.ts` with the same values and order as the Backend enums.

### Requirement 5: Theme follows the account

**User Story:** As a user, I want my theme choice to follow me to any device, so that Tracker looks the way I set it wherever I sign in.

#### Acceptance Criteria

1. WHEN the user selects a Theme in the Top_Bar, the Appearance tab or the Profile_Page, THE Frontend SHALL apply the Theme immediately, store the Theme in local storage, and save the Theme to the user's Preferences.
2. WHEN the signed-in user's data loads, THE Frontend SHALL apply the Theme from the Preferences and store the Theme in local storage.
3. WHILE no user is signed in, THE Frontend SHALL apply the Theme stored in local storage, and the System Theme when none is stored.
4. IF saving the Theme fails, THEN THE Frontend SHALL keep the selected Theme applied and show an error toast.
5. THE Frontend SHALL keep applying the stored Theme before first paint, as `tracker-2-foundation` Requirement 3.4 requires.

### Requirement 6: Settings page

**User Story:** As a user, I want one Settings page for my personal information, appearance, security and notifications, so that I can manage my account in one place.

#### Acceptance Criteria

1. THE Settings_Page SHALL show the tabs Personal information, Appearance, Security and Notification preferences, and SHALL show the Invitations tab to users with the manage-Invitations Ability.
2. THE Settings_Page SHALL keep the selected tab in the URL, so that a reload shows the same tab.
3. THE Settings_Page SHALL provide, on the Personal information tab, a form for name, email and phone that asks for the current password when the email changes, and Change photo and Remove photo controls.
4. THE Settings_Page SHALL offer, on the Appearance tab, the Themes Light, Dark and System, and SHALL apply a selection immediately.
5. THE Settings_Page SHALL provide, on the Security tab, a change-password form with current password, new password and confirmation fields, each with a show or hide control, and a Sign out action.
6. THE Settings_Page SHALL provide, on the Notification preferences tab, a Lead_Time selector, switches for the In-app and Email Channels, and switches for the Leave, Reminders, Action items, Project deadlines and Announcements categories, plus the Attendance and Billing categories for Managers.
7. WHEN the user saves a change, THE Settings_Page SHALL persist the change through the Profile_API, refresh the signed-in user's data, and show a toast.
8. IF the Backend returns field errors, THEN THE Settings_Page SHALL show each message next to its field.
9. WHILE a form is saving, THE Settings_Page SHALL disable the submit control of that form and show a progress label.
10. IF a Profile_API request fails for a reason other than validation, THEN THE Settings_Page SHALL show an error message with a retry action.
11. WHEN the user activates Sign out, THE Frontend SHALL call the logout endpoint and show the Login page.

### Requirement 7: Profile page on live data

**User Story:** As a user, I want the Profile page to keep its features but use my real account, so that what I change there persists.

#### Acceptance Criteria

1. THE Profile_Page SHALL read the user's Personal_Information, Preferences, Notifications and Reminders from the Backend, and SHALL read only the demo invoices from the Demo_Store.
2. THE Profile_Page SHALL keep the nine Profile features of the Preservation_Checklist: the header with Photo or initial, name, Role and email; change and remove Photo; edit profile and edit single fields; notification settings with the remind-me Lead_Time; the inbox; set, edit and delete Reminders; Send via Gmail and Compose Gmail; the theme switch; and Log out with the signed-in email.
3. WHEN the user edits the Personal_Information, Photo or Preferences on the Profile_Page, THE Profile_Page SHALL save the change through the Profile_API, so that the Settings_Page, Top_Bar and Sidebar show the new values without a reload.
4. WHEN the user changes the email on the Profile_Page, THE Profile_Page SHALL ask for the current password.
5. THE Profile_Page SHALL show the notification settings with the same controls as the Notification preferences tab of the Settings_Page.
6. THE Profile_Page SHALL list in the inbox the user's five most recent Notifications, with a link to the Notifications_Page.
7. WHERE the user is a Manager with the Billing switch on, THE Profile_Page SHALL also show in the inbox the overdue invoices of the Demo_Store, labelled as demo data.
8. WHEN the user chooses a Photo, THE Profile_Page SHALL check that the file is a JPG, PNG or WebP image of at most 2 MB before upload, and SHALL show the Backend message when the Backend refuses the upload.
9. WHEN the user reloads the page, THE Profile_Page SHALL show the same Personal_Information, Photo, Preferences and Reminders that were saved.

### Requirement 8: Reminder data and time handling

**User Story:** As a developer, I want reminders stored with unambiguous times, so that each reminder fires at the moment the user chose.

#### Acceptance Criteria

1. THE Backend SHALL store Reminders in a `reminders` table created by a migration, with foreign keys to the creator and the Recipient, an index on each foreign key, and an index on Remind_At and the sent time.
2. THE Backend SHALL store Remind_At and the sent time as UTC timestamps.
3. THE Reminder_API SHALL accept Remind_At as `YYYY-MM-DDTHH:mm` in the Display_Timezone and convert the value to UTC for storage.
4. THE Reminder_API SHALL return Remind_At and the sent time as UTC ISO 8601 strings ending in `Z`.
5. FOR ALL valid Remind_At inputs, creating a Reminder and formatting the returned Remind_At in the Display_Timezone as `YYYY-MM-DDTHH:mm` SHALL give back the input (round trip).
6. THE Frontend SHALL show Reminder times in the Display_Timezone whatever the browser's timezone, and SHALL prefill the edit form with the stored time in the Display_Timezone.
7. FOR ALL UTC instants with minute precision, the Frontend conversion to a Display_Timezone `YYYY-MM-DDTHH:mm` value and back SHALL give back the same instant (round trip).
8. THE Backend SHALL provide a factory for Reminders.
9. THE Backend SHALL record create, update and delete events of Reminders in the Activity_Log with the acting user.

### Requirement 9: Reminders API

**User Story:** As a user, I want to create, edit and delete reminders, so that I and my colleagues are prompted at the right time.

#### Acceptance Criteria

1. WHEN an authenticated user submits valid data to `POST /api/v1/reminders`, THE Reminder_API SHALL create a Reminder with that user as creator and return the Reminder with status 201.
2. THE Reminder_API SHALL accept the fields text, Recipient, Remind_At and email option.
3. THE Reminder_API SHALL return each Reminder with its id, text, Recipient, creator, Remind_At, email option, Reminder_Status, sent time, and whether the viewer may edit and delete the Reminder.
4. WHERE the authenticated user is a Manager, THE Reminder_API SHALL accept any Active_User as Recipient.
5. IF a Staff user creates or edits a Reminder with a Recipient other than the Staff user, THEN THE Reminder_API SHALL respond with status 403.
6. IF the text is empty after trimming or longer than 500 characters, THEN THE Reminder_API SHALL respond with status 422 and a field-level message on the text.
7. IF the Recipient is not an Active_User, THEN THE Reminder_API SHALL respond with status 422 and a field-level message on the Recipient.
8. IF a supplied Remind_At is malformed or not later than the current time, THEN THE Reminder_API SHALL respond with status 422 and a field-level message on Remind_At.
9. WHEN the creator submits valid data to `PATCH /api/v1/reminders/{id}` for a Scheduled Reminder, THE Reminder_API SHALL update only the supplied fields and return the Reminder.
10. IF the Reminder is Sent, THEN THE Reminder_API SHALL respond with status 409 to an edit.
11. WHEN the creator requests `DELETE /api/v1/reminders/{id}`, THE Reminder_API SHALL delete the Reminder and respond with status 204.
12. IF a user other than the creator edits or deletes a Reminder, THEN THE Reminder_API SHALL respond with status 403.
13. WHEN a user requests `GET /api/v1/reminders/{id}` for an Own_Reminder, THE Reminder_API SHALL return the Reminder.
14. IF a user requests `GET /api/v1/reminders/{id}` for a Reminder that is not an Own_Reminder, THEN THE Reminder_API SHALL respond with status 403.
15. WHEN an authenticated user requests `GET /api/v1/reminders`, THE Reminder_API SHALL return a paginated list of that user's Own_Reminders, with Scheduled Reminders first by Remind_At ascending, then Sent Reminders by Remind_At descending.
16. WHERE the request supplies a scope of created or received, a Reminder_Status or a date range, THE Reminder_API SHALL filter the list accordingly.
17. WHERE the request supplies a `per_page` value, THE Reminder_API SHALL return that many items, up to a maximum of 100, and SHALL use 25 when no value is supplied.
18. IF a filter value is invalid, THEN THE Reminder_API SHALL respond with status 422.
19. THE Reminder_API SHALL load the creator and Recipient of listed Reminders without issuing one query per Reminder.

### Requirement 10: Reminder delivery

**User Story:** As a recipient, I want reminders delivered on time through the channels I chose, exactly once, so that I can rely on them.

#### Acceptance Criteria

1. THE Scheduler SHALL run the Reminder_Dispatcher every minute without overlapping runs.
2. WHEN the Reminder_Dispatcher runs, THE Backend SHALL queue the processing of every Scheduled Reminder whose Delivery_Time is at or before the current time.
3. THE Backend SHALL compute each Delivery_Time from the Lead_Time that the Recipient has at the time of the run.
4. WHEN the Backend processes a Reminder, THE Backend SHALL mark the Reminder Sent with the UTC processing time.
5. WHILE the Recipient's In-app Channel and Reminders switch are on, WHEN the Backend processes a Reminder, THE Backend SHALL create one Notification in the Reminders category for the Recipient.
6. WHILE the email option of the Reminder, the Recipient's Email Channel and the Recipient's Reminders switch are on, WHEN the Backend processes a Reminder, THE Backend SHALL queue one email to the Recipient's address with the Reminder text, the creator and the Remind_At in the Display_Timezone.
7. IF the Recipient is not an Active_User when the Backend processes the Reminder, THEN THE Backend SHALL mark the Reminder Sent and create no Notification and no email.
8. FOR ALL Reminders, any number of repeated or overlapping Reminder_Dispatcher runs and job retries SHALL produce one sent time, at most one Notification and at most one email per Reminder (idempotence).
9. THE Backend SHALL send Reminder email through the configured mailer and SHALL use no Gmail interface.

### Requirement 11: Reminders on the Profile page

**User Story:** As a user, I want to manage reminders on the Profile page, so that I can set, review and remove them in one place.

#### Acceptance Criteria

1. THE Profile_Page SHALL list the user's Own_Reminders with the columns Reminder, From, To, When, Email and Status, with server pagination.
2. THE Profile_Page SHALL show each Reminder_Status as text and not by colour alone.
3. THE Profile_Page SHALL provide a reminder form with text, Recipient, date and time, and email option fields, and SHALL show the field-level messages from the Backend.
4. WHERE the user has the Ability to set Reminders for other users, THE Profile_Page SHALL offer every Active_User as Recipient in the reminder form, loaded from the Backend.
5. WHILE the user lacks the Ability to set Reminders for other users, THE Profile_Page SHALL set the Recipient of the reminder form to the signed-in user and hide the Recipient selector.
6. THE Profile_Page SHALL show Edit on the Scheduled Reminders that the user created, and Delete on every Reminder that the user created.
7. WHEN the user requests a deletion, THE Profile_Page SHALL ask for confirmation before calling the Backend.
8. WHEN the user creates, edits or deletes a Reminder, THE Profile_Page SHALL persist the change through the Reminder_API, refresh the Reminder and calendar data, and show a toast.
9. WHEN the user activates Send via Gmail on a Reminder, THE Profile_Page SHALL open a Gmail compose window addressed to the Recipient's email with the Reminder text and time, and SHALL leave the Reminder_Status unchanged.
10. THE Profile_Page SHALL keep the Compose Gmail action, which opens an empty Gmail compose window.
11. IF the user has no Reminders, THEN THE Profile_Page SHALL show an empty state with a Set reminder action.

### Requirement 12: Notification storage and idempotency

**User Story:** As a developer, I want every notification stored once with a category and a source key, so that the centre can filter notifications and duplicates never appear.

#### Acceptance Criteria

1. THE Backend SHALL store each Notification in the `notifications` table with its recipient, Notification_Category, Idempotency_Key, identifier payload, read time and UTC creation time, and with an index on recipient and read time.
2. THE Backend SHALL build each Idempotency_Key from the source event: the leave history entry and action, the Reminder, the action item and due date, the project and deadline, the announcement and decision, or the attendance record.
3. FOR ALL sources and recipients, creating a Notification any number of times with the same Idempotency_Key, including from concurrent jobs, SHALL leave exactly one Notification for that recipient and key.
4. THE Backend SHALL store only identifiers in a Notification payload, and SHALL keep text, leave reasons, notes, attachment names, coordinates and map links out of the payload.
5. THE Backend SHALL keep the payload (`leave_id`, `action`, `history_id`) and the type `leave` of leave Notifications, and SHALL assign every existing leave Notification to the Leave category.
6. THE Backend SHALL create Notifications in queued jobs or queued listeners, after the database transaction of the source event commits.
7. IF the recipient's In-app Channel or the recipient's switch for the Notification_Category is off, THEN THE Backend SHALL skip that recipient.

### Requirement 13: Event-driven notification sources

**User Story:** As a user, I want to hear about requests and decisions that concern me, so that I can act on them promptly.

#### Acceptance Criteria

1. WHEN a leave request is submitted, THE Backend SHALL notify every active Manager other than the Applicant in the Leave category, as `tracker-2-leave` Requirement 13.3 defines.
2. WHEN a leave request is approved, rejected, sent for clarification or cancelled by a Manager, THE Backend SHALL notify the Applicant in the Leave category, as `tracker-2-leave` Requirement 13.4 defines.
3. WHEN a Staff user submits an announcement for approval, THE Backend SHALL notify every active Manager in the Announcements category.
4. WHEN a Manager approves or rejects an announcement written by another user, THE Backend SHALL notify the author in the Announcements category.
5. WHEN a clock-in is recorded with a verification other than Verified, THE Backend SHALL notify every active Manager other than the employee in the Attendance category.
6. THE Backend SHALL send no email for leave, announcement and attendance Notifications.

### Requirement 14: Scheduled deadline notifications

**User Story:** As a project member, I want to hear about due and overdue work, so that deadlines are not missed.

#### Acceptance Criteria

1. THE Scheduler SHALL run the Deadline_Check every hour without overlapping runs.
2. WHEN the Deadline_Check runs on the due date of an Open_Action_Item, THE Backend SHALL notify the owner of the action item in the Action items category that the item is due today.
3. WHEN the Deadline_Check runs on any of the 7 days after the due date of an Open_Action_Item, THE Backend SHALL notify the owner in the Action items category that the item is overdue.
4. WHEN the Deadline_Check runs on any day from 7 days before the deadline of an Open_Project up to and including the deadline, THE Backend SHALL notify the project owner and members in the Project deadlines category that the deadline is near.
5. WHEN the Deadline_Check runs on any of the 7 days after the deadline of an Open_Project, THE Backend SHALL notify the project owner and members in the Project deadlines category that the project is overdue.
6. THE Backend SHALL compare dates in the Display_Timezone, and SHALL include the due date or deadline in the Idempotency_Key, so that each notice is created once per date and a changed date can notify again.
7. IF a recipient is not an Active_User, THEN THE Backend SHALL skip that recipient.
8. THE Backend SHALL notify each project owner or member once per notice, including an owner who is also a member.
9. THE Backend SHALL read the 7-day windows from `config/notifications.php`.
10. FOR ALL action items, projects and run times, the Deadline_Check SHALL create exactly the Notifications that criteria 2 to 8 define (model-based property).

### Requirement 15: Notification API

**User Story:** As a user, I want to read, filter and clear my notifications, so that I can keep track of what needs attention.

#### Acceptance Criteria

1. WHEN an authenticated user requests `GET /api/v1/notifications`, THE Notification_API SHALL return a paginated list of that user's Notifications, newest first, with 20 items per page by default and at most 100.
2. WHERE the request supplies the Unread filter or a Notification_Category, THE Notification_API SHALL return only the matching Notifications.
3. THE Notification_API SHALL return each Notification with its id, Notification_Category, title, description, read state, UTC creation time, and the type and identifiers of the Related_Record.
4. THE Notification_API SHALL build the title and description at request time from the Related_Record and the viewer's permissions.
5. THE Notification_API SHALL keep leave reasons, notes and attachment names, and attendance coordinates, accuracy, distance and map links, out of every title and description, and SHALL label the leave type with the masking that the Leave_API applies.
6. IF the Related_Record no longer exists or the user may no longer view the Related_Record, THEN THE Notification_API SHALL return the Notification with the description "This item is no longer available" and without a Related_Record.
7. WHEN an authenticated user requests `GET /api/v1/notifications/unread-count`, THE Notification_API SHALL return the number of that user's unread Notifications.
8. WHEN the recipient requests `POST /api/v1/notifications/{id}/read`, THE Notification_API SHALL set the read time when none is set and return the Notification.
9. WHEN an authenticated user requests `POST /api/v1/notifications/read-all`, THE Notification_API SHALL mark every unread Notification of that user read and return the number marked.
10. WHERE the read-all request supplies a Notification_Category, THE Notification_API SHALL mark only the Notifications of that category read.
11. FOR ALL Notifications, marking a Notification read a second time SHALL keep the first read time (idempotence).
12. FOR ALL users, the unread count SHALL equal the number of that user's Notifications without a read time.
13. IF a user requests a Notification of another user, THEN THE Notification_API SHALL respond with status 404.
14. IF a filter value is invalid, THEN THE Notification_API SHALL respond with status 422.
15. THE Notification_API SHALL load the Related_Records of a page without issuing one query per Notification.

### Requirement 16: Bell and Notifications page

**User Story:** As a user, I want a bell with an unread count and a notifications page, so that I notice new items from any page.

#### Acceptance Criteria

1. THE Top_Bar SHALL show the Bell with the unread count, displayed as "9+" above nine, and with an accessible name that states the count.
2. WHILE the browser tab is visible, THE Frontend SHALL refresh the unread count every 60 seconds and when the window regains focus.
3. WHEN the user activates the Bell, THE Frontend SHALL open a panel with the 8 most recent Notifications, a Mark all as read action and a link to the Notifications_Page.
4. WHEN the user presses Escape in the Bell panel, THE Frontend SHALL close the panel and return focus to the Bell.
5. THE Notifications_Page SHALL show the user's Notifications with All and Unread filters, a category filter, server pagination, a Mark read action on each unread Notification, and a Mark all as read action.
6. THE Notifications_Page SHALL offer Leave, Reminders, Action items, Project deadlines and Announcements in the category filter, and also Attendance for Managers.
7. THE Notification_Centre SHALL mark unread Notifications with text or an icon in addition to colour, and SHALL show the category, title, description and time in the Display_Timezone of each Notification.
8. WHEN the user selects a Notification that has a Related_Record, THE Frontend SHALL mark the Notification read and open the Related_Record as Requirement 27 defines.
9. WHEN Notifications are marked read, THE Frontend SHALL update the unread count, the Bell panel and the Notifications_Page without a reload.
10. WHILE Notifications are loading, THE Notification_Centre SHALL show skeleton placeholders.
11. IF loading Notifications fails, THEN THE Notification_Centre SHALL show an error message with a retry action.
12. IF no Notification matches the current filter, THEN THE Notification_Centre SHALL show an empty state.

### Requirement 17: Calendar API

**User Story:** As a user, I want the calendar feed to include my reminders, so that one calendar shows everything I plan around.

#### Acceptance Criteria

1. WHEN an authenticated user requests `GET /api/v1/calendar` with a date range, THE Calendar_API SHALL return the existing project start, project deadline, action item due and approved leave events, and one event for each Own_Reminder whose Remind_At falls on a day of the range in the Display_Timezone.
2. THE Calendar_API SHALL return each Reminder event with the Reminder id, text, date and time of day in the Display_Timezone, and Reminder_Status.
3. FOR ALL users and date ranges, the Calendar_API SHALL return each Own_Reminder in the range exactly once and no other Reminder (property).
4. THE Calendar_API SHALL return with each leave event whether the viewer may open the leave request.
5. THE Calendar_API SHALL keep the existing range validation, project visibility and leave-type masking.

### Requirement 18: Calendar page

**User Story:** As a user, I want a full calendar page with several views and a project filter, so that I can plan around deadlines, leave and reminders.

#### Acceptance Criteria

1. THE Frontend SHALL provide the Calendar_Page at `/calendar`.
2. THE Calendar_View SHALL offer Month, Week, Day and Agenda views, with Previous, Next and Today controls.
3. THE Calendar_View SHALL show project start dates, project deadlines, action item due dates, approved leave and the viewer's Own_Reminders, each with a type label in addition to colour, and a legend.
4. THE Calendar_View SHALL show the time of each Reminder event in the Display_Timezone.
5. THE Calendar_View SHALL provide a project filter that lists the projects the viewer may view.
6. WHILE a project is selected in the filter, THE Calendar_View SHALL show only the start, deadline and action item events of that project.
7. WHEN the user selects an event, THE Calendar_View SHALL open the Related_Record of the event as Requirement 27 defines, opening a leave event as the leave request for viewers who may open the request and as the Daily Leave roster of that date for other viewers.
8. THE Calendar_Page SHALL keep the view, date and project filter in the URL, so that a reload shows the same calendar.
9. THE Calendar_Page SHALL provide a New reminder action that opens the reminder form with the selected date.
10. THE Frontend SHALL keep the Dashboard project calendar, built on the same Calendar_View, with a link to the Calendar_Page.
11. WHEN the user activates the Calendar shortcut of a project on the Projects page, THE Frontend SHALL open the Calendar_Page filtered to that project.
12. THE Calendar_View SHALL give each day cell an accessible name with the date and the number of events.

### Requirement 19: Search API

**User Story:** As a user, I want one search across my projects, action items, contacts and reminders, so that I can open any record without browsing for it.

#### Acceptance Criteria

1. WHEN an authenticated user requests `GET /api/v1/search` with a query, THE Search_API SHALL return up to 5 projects, 5 action items, 5 contacts and 5 Reminders that match the query, each type ordered by title.
2. THE Search_API SHALL match the query case-insensitively as a substring of the project name, client and code, the action item text, the contact name, organisation, email and designation, and the Reminder text.
3. THE Search_API SHALL return only the projects the user may view, the action items of those projects, the contacts that are not archived, and the user's Own_Reminders.
4. THE Search_API SHALL return each result with its type, id, title, subtitle, and the identifiers the Frontend needs to open the result.
5. IF the query is shorter than 2 or longer than 100 characters after trimming, THEN THE Search_API SHALL respond with status 422.
6. THE Search_API SHALL treat `%`, `_` and `!` in the query as literal characters.
7. FOR ALL users, queries and data, every result SHALL be visible to the user and match the query, and each type SHALL contain the first visible matches by title up to the limit (model-based property).

### Requirement 20: Command palette

**User Story:** As a user, I want a keyboard-driven palette, so that I can reach pages and records without leaving the keyboard.

#### Acceptance Criteria

1. WHEN the user presses Ctrl+K or Cmd+K on an authenticated page, THE Frontend SHALL open the Command_Palette with focus in the search field.
2. THE Top_Bar SHALL show a search control that opens the Command_Palette and shows the keyboard shortcut.
3. THE Command_Palette SHALL list the navigation pages that the user's Role may see, filtered by the query, and the Search_API results grouped by type.
4. THE Command_Palette SHALL call the Search_API only for queries of at least 2 characters, after 250 milliseconds without typing.
5. WHEN the user presses the Up or Down arrow key, THE Command_Palette SHALL move the active result.
6. WHEN the user presses Enter, THE Command_Palette SHALL open the active result as Requirement 27 defines and close.
7. WHEN the user presses Escape or selects outside the dialog, THE Command_Palette SHALL close and return focus to the element that was focused before the palette opened.
8. WHILE the Command_Palette is open, THE Command_Palette SHALL keep keyboard focus inside the dialog and announce the number of results to assistive technology.
9. WHILE a Search_API request is pending, THE Command_Palette SHALL show a loading indicator.
10. IF a Search_API request fails, THEN THE Command_Palette SHALL show an error message and keep the page results.
11. IF nothing matches the query, THEN THE Command_Palette SHALL show a "No results" message.

### Requirement 21: Quick-create menu and Abilities

**User Story:** As a user, I want a quick-create menu that offers only what I may create, so that I can add common records from any page.

#### Acceptance Criteria

1. THE Auth_API SHALL compute each Ability returned with the current user from the Policy that authorises the matching endpoint.
2. FOR ALL users, each Ability SHALL equal the decision of that Policy for the user (property).
3. THE Top_Bar SHALL show a New control that opens the Quick_Create_Menu with the entries Project, Action item, Leave application, Contact, Reminder and Announcement.
4. THE Quick_Create_Menu SHALL show only the entries whose Ability the user has.
5. WHEN the user selects an entry, THE Frontend SHALL open the create form for that record type, and for an action item SHALL include a project selector that lists the projects the user may add action items to.
6. WHEN a record is created from the Quick_Create_Menu, THE Frontend SHALL show a toast with a link to the new record and refresh the affected data.
7. IF the Backend refuses the record, THEN THE Frontend SHALL show the field-level messages in the form.
8. THE Quick_Create_Menu SHALL be operable by keyboard, close on Escape, and return focus to the New control.

### Requirement 22: Forgot and reset password

**User Story:** As a user who forgot my password, I want to reset it by email, so that I can sign in again without help.

#### Acceptance Criteria

1. WHEN a guest submits an email to `POST /api/forgot-password`, THE Auth_API SHALL respond with status 200 and the message "If an account exists for this email, we have sent a password reset link."
2. WHEN the submitted email belongs to an Active_User, THE Backend SHALL queue an email with a Reset_Link to that address.
3. IF the submitted email belongs to no Active_User, or the password broker throttles the request, THEN THE Auth_API SHALL queue no email and return the response of criterion 1.
4. IF the email is missing or is not a valid address, THEN THE Auth_API SHALL respond with status 422 and a field-level message.
5. FOR ALL emails of active, inactive and unknown accounts, the forgot-password response status and body SHALL be identical (property).
6. WHEN a guest submits a valid token, email, new password and confirmation to `POST /api/reset-password`, THE Auth_API SHALL store the new password hashed, delete the token, end every session of that user, invalidate the user's remember-me tokens, and respond with status 200.
7. IF the token is invalid, expired or already used, or the email belongs to no Active_User, THEN THE Auth_API SHALL respond with status 422 and the message "This password reset link is invalid or has expired." in every case.
8. IF the new password fails the Password_Rules, THEN THE Auth_API SHALL respond with status 422 and a field-level message on the password.
9. THE Backend SHALL keep each Reset_Link valid for 60 minutes and for one use.
10. WHEN a password is reset, THE Backend SHALL record an Activity_Log entry for the user without the token or the password.

### Requirement 23: Invitations for Managers

**User Story:** As a manager, I want to invite people by email with a name and role, so that only invited people get accounts.

#### Acceptance Criteria

1. WHEN a Manager submits a valid email, name and Role to `POST /api/v1/invitations`, THE Invitation_API SHALL create a Pending Invitation, queue an invitation email to that address, and return the Invitation with status 201.
2. THE Backend SHALL include in the invitation email the inviting Manager's name, the Role, the Accept_Page link and the expiry time in the Display_Timezone.
3. THE Invitation_API SHALL accept the Roles Admin and Staff.
4. IF the requested Role is not Admin or Staff, THEN THE Invitation_API SHALL respond with status 422 and a field-level message on the Role.
5. IF a Staff user requests an Invitation_API endpoint, THEN THE Invitation_API SHALL respond with status 403.
6. IF the email is invalid, belongs to an existing user, or belongs to a Pending or Expired Invitation, compared case-insensitively, THEN THE Invitation_API SHALL respond with status 422 and a field-level message on the email.
7. IF the name is empty after trimming or longer than 255 characters, THEN THE Invitation_API SHALL respond with status 422 and a field-level message on the name.
8. THE Backend SHALL set the expiry time of each Invitation to 72 hours after the Invitation is sent, reading the lifetime from configuration.
9. THE Backend SHALL generate each Invitation token from at least 32 random bytes, SHALL store only a hash of the token, and SHALL place the plain token only in the invitation email.
10. WHEN a Manager requests `GET /api/v1/invitations`, THE Invitation_API SHALL return a paginated list of the Pending and Expired Invitations, newest first, each with email, name, Role, inviting Manager, sent time, expiry time and Invitation_Status, and without the token.
11. WHEN a Manager requests `POST /api/v1/invitations/{id}/resend` for a Pending or Expired Invitation, THE Invitation_API SHALL replace the token so that the previous link stops working, set a new expiry time, queue a new email, and return the Invitation.
12. WHEN a Manager requests `POST /api/v1/invitations/{id}/revoke` for a Pending or Expired Invitation, THE Invitation_API SHALL set the Invitation_Status to Revoked and return the Invitation.
13. IF a resend or revoke request targets an Accepted or Revoked Invitation, THEN THE Invitation_API SHALL respond with status 409.
14. WHEN an Invitation is created, resent, revoked or accepted, THE Backend SHALL record an Activity_Log entry with the acting user and without the token.
15. FOR ALL inviter Roles and requested Roles, THE Invitation_API SHALL create an Invitation exactly when the inviter is a Manager and the requested Role is Admin or Staff (property).
16. THE Settings_Page SHALL list, on the Invitations tab, the Pending and Expired Invitations with the Invitation_Status as text, and SHALL provide Invite, Resend and Revoke actions, a confirmation before Revoke, field-level errors, and a toast after each action.

### Requirement 24: Accepting an invitation

**User Story:** As an invitee, I want to set my password from the invitation link, so that I can start using Tracker.

#### Acceptance Criteria

1. WHEN a guest requests `GET /api/invitations/{token}` for a Pending Invitation, THE Auth_API SHALL return the email, name, Role and expiry time of the Invitation.
2. IF the token matches no Pending Invitation, THEN THE Auth_API SHALL respond with status 404 and the message "This invitation link is invalid or has expired." whether the token is unknown or the Invitation is Accepted, Revoked or Expired.
3. WHEN a guest submits a password and confirmation that meet the Password_Rules to `POST /api/invitations/{token}/accept` for a Pending Invitation, THE Auth_API SHALL create an Active_User with the email, name and Role of the Invitation, mark the email as verified, set the Invitation_Status to Accepted, sign the new user in, and return the user with status 201.
4. WHERE the accept request supplies a name, THE Auth_API SHALL use that name for the new user.
5. IF the password fails the Password_Rules, THEN THE Auth_API SHALL respond with status 422 and a field-level message, and keep the Invitation Pending.
6. IF a user with the email of the Invitation already exists at acceptance, THEN THE Auth_API SHALL respond with status 409 and create no user.
7. FOR ALL Invitations, any number of accept requests, including concurrent ones, SHALL create at most one user (property).

### Requirement 25: Guest pages

**User Story:** As a guest, I want clear pages to reset my password and accept an invitation, so that I can get into Tracker on my own.

#### Acceptance Criteria

1. THE Frontend SHALL provide the Guest_Pages Forgot password at `/forgot-password`, Reset password at `/reset-password` and the Accept_Page at `/invitations/:token`, with the branding layout of the Login page.
2. THE Frontend SHALL show on the Login page a "Forgot password?" link to the Forgot password page.
3. WHEN the guest submits the Forgot password form, THE Frontend SHALL show the confirmation message from the Backend, whatever the email, and a link back to the Login page.
4. THE Frontend SHALL read the token and email from the Reset_Link on the Reset password page, and SHALL provide new password and confirmation fields with show or hide controls.
5. WHEN the reset succeeds, THE Frontend SHALL show the Login page with the message "Your password has been reset. Sign in with your new password."
6. IF the Backend refuses the reset token, THEN THE Frontend SHALL show on the Reset password page the message from the Backend and a link to request a new Reset_Link.
7. THE Accept_Page SHALL show the invitee's name, email and Role, a name field, and password and confirmation fields with show or hide controls.
8. IF the invitation link is invalid or expired, THEN THE Accept_Page SHALL show the message from the Backend and a link to the Login page.
9. WHEN the invitee accepts the Invitation, THE Frontend SHALL show the Dashboard signed in as the new user.
10. THE Guest_Pages SHALL check required fields before calling the Backend and show each Backend field error next to its field.
11. WHILE a user is signed in, THE Frontend SHALL redirect the Guest_Pages to the Dashboard.
12. THE Tracker SHALL offer no public sign-up page or endpoint.

### Requirement 26: Shell and navigation

**User Story:** As a user, I want the new features reachable from the sidebar and the top bar on any device, so that I can use them wherever I am.

#### Acceptance Criteria

1. THE Sidebar SHALL group links under Workspace (Dashboard, Projects, Calendar), People (Leave, e-Attendance, Relations), Finance (Billing), Resources (Directories) and System (Notifications, Settings, Profile), and the System group SHALL replace the Account group.
2. THE Top_Bar SHALL show the Demo_Workspace_Indicator, the search control, the New control, the Bell, the Theme switcher and the profile menu next to the breadcrumbs and page title.
3. THE Top_Bar SHALL show in the profile menu the user's Photo or initials, name and Role, links to Profile and Settings, and Sign out.
4. WHILE the viewport width is below 768 pixels, THE Top_Bar SHALL show the search, New and Bell controls as icon buttons with accessible names and without clipped content.
5. THE Frontend SHALL load the pages added by this spec as lazy routes.
6. THE Frontend SHALL give the Calendar_Page, the Notifications_Page and the Settings_Page each a title, a short description, a primary action, loading placeholders, an empty state and an error state with a retry action.
7. THE Frontend SHALL make the new pages and Shell controls operable by keyboard with a visible focus indicator, with targets of at least 24 by 24 pixels, status shown with text or an icon in addition to colour, and WCAG 2.2 AA contrast in the Light and Dark Themes.
8. WHILE the viewport width is below 768 pixels, THE Frontend SHALL render the tables and calendars of the new pages as stacked cards or horizontally scrollable regions without clipped content.

### Requirement 27: Record links

**User Story:** As a user, I want links from notifications, the calendar and search to open the exact record, so that I do not have to look for it.

#### Acceptance Criteria

1. THE Frontend SHALL open a project or action item on the Projects page with that project open, through the existing `?open=` link.
2. WHEN the Leave page opens with a leave request id in the URL, THE Frontend SHALL show the details of that leave request.
3. WHEN the Leave page opens with a date in the URL, THE Frontend SHALL keep showing the Daily Leave roster of that date.
4. WHEN the Profile_Page opens with a Reminder id in the URL, THE Profile_Page SHALL open the edit form for the creator of a Scheduled Reminder and the Reminder details for other viewers.
5. WHEN the Relations page opens with a contact id in the URL, THE Frontend SHALL show the details of that contact.
6. WHEN the e-Attendance page opens with the needs-review filter in the URL, THE Frontend SHALL list the attendance records that need review.
7. WHEN the Dashboard opens with an announcement status in the URL, THE Frontend SHALL apply that status filter to the Dashboard announcements panel.
8. THE Frontend SHALL open an announcement submission with the Pending filter and an announcement decision with the filter of the decided status.
9. IF the record named in the URL does not exist or the user may not view the record, THEN THE Frontend SHALL show the message "This item is not available" above the normal page content.

### Requirement 28: Demo store retirement

**User Story:** As a developer, I want the demo store to hold only the modules that are not on the API yet, so that profile and reminder data have one source of truth.

#### Acceptance Criteria

1. THE Frontend SHALL remove `profile` and `reminders` from the Demo_Store and the types `Profile`, `NotifySettings` and `Reminder` from `store/types.ts`, and SHALL use API types for profile and Reminder data instead.
2. THE Demo_Store SHALL hold only invoices, subscriptions, transactions and the Directories tree.
3. THE Frontend SHALL remove the `TEAM` constant and load Reminder recipients from the Active_Users returned by the Backend.
4. THE Frontend SHALL return from the `useMe` hook the name, email, phone, Photo and Role of the signed-in user as returned by the Backend.
5. THE Frontend SHALL call every new endpoint through a module in `frontend/src/api/` that uses `client.ts`.
6. THE Frontend SHALL define Invitation_Status in `frontend/src/lib/constants.ts` with the same values and order as the Backend enum.
7. THE Preservation_Checklist SHALL record the changes of this spec: the nine Profile features as Improved, the Projects calendar shortcut opening the Calendar_Page, and a Demo_Store that holds only Billing and Directories data.

### Requirement 29: Synthetic seed data

**User Story:** As a developer, I want deterministic synthetic reminders, notifications and invitations, so that I can demonstrate these features without real data.

#### Acceptance Criteria

1. THE Seeder SHALL create 50 Reminders with fictional text for seeded users.
2. THE Seeder SHALL give each Reminder created by a Staff user that Staff user as Recipient, and each Reminder created by a Manager a seeded Active_User as Recipient.
3. THE Seeder SHALL spread Remind_At over the 30 days before and after the seeding time, with at least 15 Sent Reminders, at least 20 Scheduled Reminders, at least 3 Scheduled Reminders within the next 24 hours, and both values of the email option.
4. THE Seeder SHALL mark a Reminder Sent exactly when its Delivery_Time is before the seeding time, with a sent time between the Delivery_Time and the seeding time.
5. THE Seeder SHALL give the first active CEO, the first active Admin and the first active Staff user each a Sent Reminder from the last 3 days, so that each demo sign-in shows unread Notifications.
6. THE Seeder SHALL create the Notifications that Requirements 10, 13 and 14 define for the seeded records whose source event falls within the 30 days before the seeding time, with the same Idempotency_Keys and with creation times between the source event and the seeding time.
7. THE Seeder SHALL mark seeded Notifications older than 3 days as read and leave the newer ones unread.
8. THE Seeder SHALL create 3 Pending Invitations and 1 Expired Invitation to fictional `example.com` addresses, with random tokens that are never shown or sent.
9. WHEN the Seeder runs twice with the same seed and seeding time on fresh databases, THE Seeder SHALL produce identical Reminders, Notifications and Invitations, apart from generated ids and tokens.
10. WHEN the Seeder runs on a database seeded before this spec, THE Seeder SHALL add the Reminders, Notifications and Invitations once and leave the existing records unchanged.
11. WHEN the Reminder_Dispatcher or the Deadline_Check runs after seeding, THE Backend SHALL create no duplicate of a seeded Notification.
12. WHILE the application environment is production, THE Seeder SHALL skip the seeding of this spec.
13. THE Seeder SHALL use only Synthetic_Data and SHALL read only the seeded `example.com` users and the records that the Seeder created.

### Requirement 30: Configuration and documentation

**User Story:** As a developer, I want the queue, scheduler and simulated outbox configured and documented, so that reminders, resets and invitations work on a fresh install.

#### Acceptance Criteria

1. THE Backend SHALL define `FRONTEND_URL=http://localhost:5173`, `MAIL_MAILER=log` and `MAIL_LOG_CHANNEL=mail` in `.env.example`, and SHALL keep every password and secret value there empty.
2. THE Backend SHALL build Reset_Links and Accept_Page links from `FRONTEND_URL`.
3. THE Backend SHALL provide a `mail` log channel that writes to `storage/logs/mail.log` as the Simulated_Outbox.
4. WHEN a developer runs `composer dev`, THE Backend SHALL start the Scheduler worker next to the existing server, queue listener and Vite processes.
5. THE README SHALL explain how to run the Queue_Worker and the Scheduler locally, with `composer dev` or with `php artisan queue:work` and `php artisan schedule:work`, and in production, with a cron entry that runs `php artisan schedule:run` every minute and a supervised `php artisan queue:work`.
6. THE README SHALL state that demo email goes to `storage/logs/mail.log` and reaches no real recipient while the `log` mailer is configured.

### Requirement 31: Authorisation and rate limits

**User Story:** As an administrator, I want server-side access control and rate limits on every new endpoint, so that users only reach what their Role allows and guests cannot abuse the sign-in flows.

#### Acceptance Criteria

1. THE Backend SHALL mount the Profile_API, Reminder_API, Notification_API, Search_API, Invitation_API and the photo endpoint under `/api/v1` with the `web` and `auth:web` middleware.
2. IF an unauthenticated request reaches an `/api/v1` endpoint, THEN THE Backend SHALL respond with status 401.
3. THE Backend SHALL mount the forgot-password, reset-password, invitation lookup and invitation accept endpoints outside `/api/v1` in the `web` middleware group, like `POST /api/login`.
4. THE Backend SHALL authorise Reminders through a `ReminderPolicy` and Invitations through an `InvitationPolicy`, and SHALL scope every Notification query to the signed-in user.
5. IF an authenticated user performs an action that a Policy denies, THEN THE Backend SHALL respond with status 403.
6. THE Backend SHALL register no route whose URI matches `register`, `demo-reset` or `reset-demo`.
7. THE Backend SHALL limit forgot-password and reset-password requests to 5 per minute per IP address.
8. THE Backend SHALL limit invitation lookup and accept requests to 10 per minute per IP address.
9. THE Backend SHALL limit Invitation create and resend requests to 10 per minute per user.
10. THE Backend SHALL limit password change requests to 6 per minute per user.
11. THE Backend SHALL limit the other Profile_API write requests and the Reminder_API write requests to 30 per minute per user, and Notification_API write requests to 60 per minute per user.
12. THE Backend SHALL limit Search_API requests to 60 per minute per user.
13. IF a client exceeds a rate limit, THEN THE Backend SHALL respond with status 429.
14. THE Backend SHALL validate all new input in FormRequest classes and return all new output through API Resources.
15. THE Backend SHALL write no password, reset token, Invitation token or Photo content to the application log.

### Requirement 32: Quality gates

**User Story:** As a maintainer, I want automated checks, so that regressions are caught.

#### Acceptance Criteria

1. THE Backend SHALL include a feature test for each endpoint added in this spec, covering success, validation failure, unauthenticated or guest access, and forbidden cases.
2. THE Backend SHALL include tests that an email change needs the current password, that email uniqueness ignores letter case, and that a profile update ignores Role, active flag and password fields.
3. THE Backend SHALL include tests that Photos are validated, stored privately, replaced with deletion of the old file, and answered with status 404 when absent.
4. THE Backend SHALL include tests that a password change ends the other sessions, that a reset ends all sessions, that reset tokens expire and work once, and that the forgot-password and reset responses reveal no account existence.
5. THE Backend SHALL include tests of the invitation Role rules, token hashing, expiry, token replacement on resend, revocation, and single acceptance under concurrent requests.
6. THE Backend SHALL include tests of the Reminder permission rules, the Remind_At round trip, delivery at the Delivery_Time for each Lead_Time, idempotent delivery under repeated runs, inactive Recipients, and the Channel and category switches.
7. THE Backend SHALL include tests that each notification source notifies the right recipients in the right category, that Idempotency_Keys prevent duplicates, that titles and descriptions keep restricted data out, and that the unread count and mark-read rules hold.
8. THE Backend SHALL include tests that the Scheduler registers the Reminder_Dispatcher every minute and the Deadline_Check every hour, both without overlapping runs.
9. THE Backend SHALL include tests that calendar Reminder events, search results and Abilities follow the visibility and Policy rules.
10. THE Backend SHALL include tests that the Seeder meets the counts and rules of Requirement 29 and is deterministic.
11. THE Backend SHALL narrow the mail and Gmail scan of `LeaveNotificationChannelTest` to the leave notification and listener classes, and SHALL keep `GuardTest` and `UnauthenticatedRejectionPropertyTest` unchanged and passing.
12. THE Tracker SHALL include a parity test that compares the Frontend constants for Theme, Lead_Time, Notification_Category and Invitation_Status with the Backend enums.
13. THE Frontend SHALL include component tests for the Settings_Page, the Profile_Page on live data, the Bell and Notifications_Page, the Calendar_Page, the Command_Palette, the Quick_Create_Menu, the Guest_Pages and the Theme synchronisation.
14. THE Frontend SHALL update the navigation test for the System group.
15. WHEN the checks run, `php artisan test`, `npm test`, `npm run lint` and `npm run build` SHALL all pass without errors.
