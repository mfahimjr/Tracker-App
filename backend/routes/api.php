<?php

use App\Http\Controllers\AiNoticeController;
use App\Http\Controllers\AiSearchController;
use App\Http\Controllers\AiSettingController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AppConfigController;
use App\Http\Controllers\AssistantConversationController;
use App\Http\Controllers\AssistantProposalController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\DemoLoginController;
use App\Http\Controllers\Auth\InvitationAcceptController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactPhotoController;
use App\Http\Controllers\CostingScenarioController;
use App\Http\Controllers\DashboardAnalyticsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentFileController;
use App\Http\Controllers\DocumentVersionController;
use App\Http\Controllers\ExchangeRateController;
use App\Http\Controllers\FinanceOverviewController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\FolderGrantController;
use App\Http\Controllers\GmailController;
use App\Http\Controllers\IntegrationStatusController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceDocumentController;
use App\Http\Controllers\LeaveEntitlementController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentLinkController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectActivityController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDocumentController;
use App\Http\Controllers\ProjectMemberController;
use App\Http\Controllers\ProjectStageController;
use App\Http\Controllers\ProjectViewController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TaskCommentController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskSubtaskController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\UserOptionController;
use App\Http\Controllers\WorkLocationController;
use Illuminate\Support\Facades\Route;

// Spec 7.5, Auth. Session cookies and CSRF, so these routes run the web middleware group.
Route::middleware('web')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/app-config', [AppConfigController::class, 'show']);

    // Spec 22, 24, 31.3: guest endpoints. Each throttle has its own prefix, so its counter is separate.
    Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1,forgot');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1,reset');
    Route::get('/invitations/{token}', [InvitationAcceptController::class, 'show'])->middleware('throttle:10,1,invite-lookup');
    Route::post('/invitations/{token}/accept', [InvitationAcceptController::class, 'accept'])->middleware('throttle:10,1,invite-accept');

    // Spec 5.7, 5.8: registered in the local environment only.
    if (app()->environment('local')) {
        Route::post('/demo-login', DemoLoginController::class)->middleware('throttle:10,1');
    }

    Route::middleware('auth:web')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        // Spec 9.1: every /api/v1 route needs authentication.
        Route::prefix('v1')->group(function () {
            Route::apiResource('projects', ProjectController::class);
            Route::patch('/projects/{project}/stages/{stage}', [ProjectStageController::class, 'update'])
                ->whereNumber('stage')->where('stage', '[0-9]');
            Route::get('/projects/{project}/activity', [ProjectActivityController::class, 'index']);
            Route::middleware('throttle:60,1,project-members')->group(function () {
                Route::post('/projects/{project}/members', [ProjectMemberController::class, 'store']);
                Route::delete('/projects/{project}/members/{user}', [ProjectMemberController::class, 'destroy']);
            });
            Route::get('/projects/{project}/tasks', [TaskController::class, 'index']);
            Route::post('/projects/{project}/tasks', [TaskController::class, 'store']);
            Route::get('/tasks/{task}/subtasks', [TaskSubtaskController::class, 'index']);
            Route::get('/tasks/{task}/comments', [TaskCommentController::class, 'index']);
            Route::middleware('throttle:60,1,task-details')->scopeBindings()->group(function () {
                Route::post('/tasks/{task}/subtasks', [TaskSubtaskController::class, 'store']);
                Route::patch('/tasks/{task}/subtasks/{subtask}', [TaskSubtaskController::class, 'update']);
                Route::delete('/tasks/{task}/subtasks/{subtask}', [TaskSubtaskController::class, 'destroy']);
                Route::post('/tasks/{task}/comments', [TaskCommentController::class, 'store']);
                Route::patch('/tasks/{task}/comments/{comment}', [TaskCommentController::class, 'update']);
                Route::delete('/tasks/{task}/comments/{comment}', [TaskCommentController::class, 'destroy']);
            });
            Route::patch('/tasks/{task}', [TaskController::class, 'update']);
            Route::delete('/tasks/{task}', [TaskController::class, 'destroy']);
            Route::get('/project-views', [ProjectViewController::class, 'index']);
            Route::middleware('throttle:60,1,project-views')->group(function () {
                Route::post('/project-views', [ProjectViewController::class, 'store']);
                Route::patch('/project-views/{view}', [ProjectViewController::class, 'update']);
                Route::delete('/project-views/{view}', [ProjectViewController::class, 'destroy']);
            });
            Route::get('/users', [UserOptionController::class, 'index']);
            Route::get('/calendar', [CalendarController::class, 'index']);
            Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
            Route::get('/dashboard/analytics', [DashboardAnalyticsController::class, 'show']);

            // Master prompt section 9, Leave.
            Route::get('/leaves/balances', [LeaveRequestController::class, 'balances']);
            Route::get('/leaves/roster', [LeaveRequestController::class, 'roster']);
            // Spec 9.1, 9.4: static paths must precede leaves/{leave}.
            Route::get('/leaves/calendar', [LeaveRequestController::class, 'calendar']);
            Route::get('/leaves/availability', [LeaveRequestController::class, 'availability']);
            Route::get('/leaves/summary', [LeaveRequestController::class, 'summary']);
            Route::apiResource('leaves', LeaveRequestController::class)->only(['index', 'show'])
                ->parameters(['leaves' => 'leave']);
            // Spec 11.3: private Attachment, streamed only after the controller's visibility check.
            Route::get('/leaves/{leave}/attachment', [LeaveRequestController::class, 'attachment']);

            // Spec 8.5, 8.6, 12.5: yearly Entitlements, Manager only (checked in the controller).
            Route::get('/leave-entitlements', [LeaveEntitlementController::class, 'index']);

            // Spec 12.6: Leave_API writes share one 30/min bucket per user. The "leave" prefix
            // keeps it separate from other throttled routes, which would otherwise share the key.
            Route::middleware('throttle:30,1,leave')->group(function () {
                // Update also covers POST with _method=PUT (multipart Attachment uploads).
                Route::apiResource('leaves', LeaveRequestController::class)->only(['store', 'update'])
                    ->parameters(['leaves' => 'leave']);
                Route::post('/leaves/{leave}/approve', [LeaveRequestController::class, 'approve']);
                Route::post('/leaves/{leave}/reject', [LeaveRequestController::class, 'reject']);
                Route::post('/leaves/{leave}/request-clarification', [LeaveRequestController::class, 'requestClarification']);
                Route::post('/leaves/{leave}/cancel', [LeaveRequestController::class, 'cancel']);
                Route::put('/leave-entitlements', [LeaveEntitlementController::class, 'update']);
            });

            // Master prompt section 10, e-Attendance.
            Route::get('/attendance', [AttendanceController::class, 'index']);
            Route::get('/attendance/summary', [AttendanceController::class, 'summary']);
            Route::get('/attendance/export', [AttendanceController::class, 'export']);
            Route::post('/attendance/clock-in', [AttendanceController::class, 'clockIn'])->middleware('throttle:20,1');
            Route::post('/attendance/clock-out', [AttendanceController::class, 'clockOut'])->middleware('throttle:20,1');
            Route::patch('/attendance/{record}/review', [AttendanceController::class, 'review']);
            Route::post('/attendance/{record}/geocode', [AttendanceController::class, 'geocode'])->middleware('throttle:20,1,geocode-retry');
            // tracker-2-phase4-integrations 2.7, 4.1: Managers edit work locations (checked in the controller).
            Route::post('/work-locations', [WorkLocationController::class, 'store']);
            Route::patch('/work-locations/{workLocation}', [WorkLocationController::class, 'update']);
            Route::post('/work-locations/suggest', [WorkLocationController::class, 'suggest'])->middleware('throttle:10,1,geocode-suggest');

            // tracker-2-phase4-integrations 5.3, 5.4 and 8.2. Refresh and status are Managers only (checked in the controllers).
            Route::get('/alerts', [AlertController::class, 'index']);
            Route::post('/alerts/refresh', [AlertController::class, 'refresh'])->middleware('throttle:1,1,alerts-refresh');
            Route::get('/alerts/{alert}', [AlertController::class, 'show'])->whereNumber('alert');
            Route::get('/integrations/status', IntegrationStatusController::class);

            // tracker-2-phase4-integrations 6 and 7. The callback is reached by Google's redirect, with the
            // session cookie, and checks the state bound to that session.
            Route::get('/gmail/status', [GmailController::class, 'status']);
            Route::post('/gmail/connect', [GmailController::class, 'connect'])->middleware('throttle:10,1,gmail-connect');
            Route::get('/gmail/callback', [GmailController::class, 'callback'])->middleware('throttle:10,1,gmail-callback');
            Route::delete('/gmail/connection', [GmailController::class, 'disconnect']);
            Route::post('/gmail/send', [GmailController::class, 'send'])->middleware('throttle:gmail-send');
            Route::get('/gmail/messages', [GmailController::class, 'messages']);
            Route::get('/work-locations', [AttendanceController::class, 'locations']);

            // Master prompt section 11, Relations.
            Route::get('/contacts/export', [ContactController::class, 'export']);
            Route::apiResource('contacts', ContactController::class);
            Route::get('/contacts/{contact}/photo', [ContactPhotoController::class, 'show']);
            Route::middleware('throttle:30,1,contact-photo')->group(function () {
                Route::post('/contacts/{contact}/photo', [ContactPhotoController::class, 'store']);
                Route::delete('/contacts/{contact}/photo', [ContactPhotoController::class, 'destroy']);
            });

            // Master prompt section 7, Announcements.
            Route::apiResource('announcements', AnnouncementController::class)->except('show');
            Route::post('/announcements/{announcement}/approve', [AnnouncementController::class, 'approve']);
            Route::post('/announcements/{announcement}/reject', [AnnouncementController::class, 'reject']);

            // Master prompt section 19, Profile and Settings.
            Route::get('/profile/preferences', [ProfileController::class, 'preferences']);
            Route::get('/users/{user}/photo', [ProfileController::class, 'photo']);
            Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:6,1,password');
            Route::middleware('throttle:30,1,profile')->group(function () {
                Route::patch('/profile', [ProfileController::class, 'update']);
                Route::post('/profile/photo', [ProfileController::class, 'updatePhoto']);
                Route::delete('/profile/photo', [ProfileController::class, 'destroyPhoto']);
                Route::patch('/profile/preferences', [ProfileController::class, 'updatePreferences']);
            });

            // Master prompt section 18, Reminders.
            Route::get('/reminders', [ReminderController::class, 'index']);
            Route::get('/reminders/{reminder}', [ReminderController::class, 'show']);
            Route::middleware('throttle:30,1,reminders')->group(function () {
                Route::post('/reminders', [ReminderController::class, 'store']);
                Route::patch('/reminders/{reminder}', [ReminderController::class, 'update']);
                Route::delete('/reminders/{reminder}', [ReminderController::class, 'destroy']);
            });

            // Spec 15, Notification centre. Static paths precede {id}.
            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
            Route::middleware('throttle:60,1,notifications')->group(function () {
                Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
                Route::post('/notifications/{id}/read', [NotificationController::class, 'read']);
            });

            // Spec 19, Search_API.
            Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:60,1,search');

            // Master prompt sections 12 to 15, Finance. CEO and Admin only (FinancePolicy).
            Route::get('/finance/overview', FinanceOverviewController::class);
            Route::get('/invoices', [InvoiceController::class, 'index']);
            Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);
            Route::get('/transactions/export', [TransactionController::class, 'export']);
            Route::get('/transactions', [TransactionController::class, 'index']);
            Route::get('/subscriptions/summary', [SubscriptionController::class, 'summary']);
            Route::get('/subscriptions', [SubscriptionController::class, 'index']);
            Route::get('/subscriptions/{subscription}', [SubscriptionController::class, 'show']);
            Route::get('/exchange-rates', [ExchangeRateController::class, 'index']);
            Route::get('/reference/inflation', [ExchangeRateController::class, 'inflation']);
            Route::get('/costing-scenarios', [CostingScenarioController::class, 'index']);
            Route::middleware('throttle:60,1,finance')->group(function () {
                Route::post('/invoices', [InvoiceController::class, 'store']);
                Route::patch('/invoices/{invoice}', [InvoiceController::class, 'update']);
                Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy']);
                Route::post('/invoices/{invoice}/send', [InvoiceController::class, 'send']);
                Route::post('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel']);
                Route::post('/invoices/{invoice}/payments', [InvoiceController::class, 'recordPayment']);
                Route::delete('/invoices/{invoice}/payments/{payment}', [InvoiceController::class, 'destroyPayment']);
                Route::post('/invoices/{invoice}/payment-link', [PaymentLinkController::class, 'store']);
                Route::post('/payment-links/{link}/refresh', [PaymentLinkController::class, 'refresh']);
                Route::post('/subscriptions', [SubscriptionController::class, 'store']);
                Route::patch('/subscriptions/{subscription}', [SubscriptionController::class, 'update']);
                Route::delete('/subscriptions/{subscription}', [SubscriptionController::class, 'destroy']);
                Route::post('/subscriptions/{subscription}/renew', [SubscriptionController::class, 'renew']);
                Route::post('/subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel']);
                Route::post('/exchange-rates/sync', [ExchangeRateController::class, 'sync']);
                Route::post('/costing-scenarios/preview', [CostingScenarioController::class, 'preview']);
                Route::post('/costing-scenarios', [CostingScenarioController::class, 'store']);
                Route::put('/costing-scenarios/{scenario}', [CostingScenarioController::class, 'update']);
                Route::delete('/costing-scenarios/{scenario}', [CostingScenarioController::class, 'destroy']);
                Route::post('/transactions', [TransactionController::class, 'store']);
                Route::patch('/transactions/{transaction}', [TransactionController::class, 'update']);
                Route::delete('/transactions/{transaction}', [TransactionController::class, 'destroy']);
            });

            // tracker-2-phase4-directories. Access is decided per request by DirectoryPolicy (404 when hidden).
            Route::get('/directories/tree', [FolderController::class, 'tree']);
            Route::get('/folders/{folder}/documents', [DocumentController::class, 'forFolder']);
            Route::get('/folders/{folder}/grants', [FolderGrantController::class, 'index']);
            Route::get('/documents', [DocumentController::class, 'index']);
            // Static path before documents/{document}.
            Route::get('/documents/tags', [DocumentController::class, 'tags']);
            Route::get('/documents/{document}', [DocumentController::class, 'show'])->whereNumber('document');
            Route::get('/documents/{document}/versions', [DocumentVersionController::class, 'index']);
            Route::get('/trash', [TrashController::class, 'index']);
            Route::get('/invoices/{invoice}/documents', [InvoiceDocumentController::class, 'index']);
            Route::get('/projects/{project}/documents', [ProjectDocumentController::class, 'index']);
            // Requirement 9.4: downloads and previews share one 120 per minute bucket per user.
            Route::middleware('throttle:120,1,directory-download')->scopeBindings()->group(function () {
                Route::get('/documents/{document}/preview', [DocumentFileController::class, 'preview']);
                Route::get('/documents/{document}/download', [DocumentFileController::class, 'download']);
                Route::get('/documents/{document}/versions/{version}/download', [DocumentFileController::class, 'downloadVersion']);
            });
            // Requirement 3.8: 60 upload requests per minute per user.
            Route::middleware('throttle:60,1,directory-upload')->group(function () {
                Route::post('/folders/{folder}/documents', [DocumentController::class, 'store']);
                Route::post('/documents/{document}/versions', [DocumentVersionController::class, 'store']);
                Route::post('/invoices/{invoice}/documents', [InvoiceDocumentController::class, 'store']);
            });
            Route::middleware('throttle:60,1,directories')->scopeBindings()->group(function () {
                Route::post('/folders', [FolderController::class, 'store']);
                Route::patch('/folders/{folder}', [FolderController::class, 'update']);
                Route::delete('/folders/{folder}', [FolderController::class, 'destroy']);
                Route::put('/folders/{folder}/grants', [FolderGrantController::class, 'update']);
                Route::delete('/folders/{folder}/grants', [FolderGrantController::class, 'destroy']);
                Route::patch('/documents/{document}', [DocumentController::class, 'update']);
                Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);
                Route::post('/documents/{document}/versions/{version}/restore', [DocumentVersionController::class, 'restore']);
                Route::post('/trash/{type}/{id}/restore', [TrashController::class, 'restore'])->whereNumber('id');
                Route::delete('/trash/{type}/{id}', [TrashController::class, 'destroy'])->whereNumber('id');
                Route::delete('/invoices/{invoice}/documents/{document}', [InvoiceDocumentController::class, 'destroy']);
            });

            // tracker-2-phase4-ai. Settings are Managers only (checked in the controller). Everything else needs
            // AI turned on and the privacy notice accepted; provider calls share the hourly limit (requirement 1.8).
            Route::get('/ai/settings', [AiSettingController::class, 'show']);
            Route::put('/ai/settings', [AiSettingController::class, 'update']);
            Route::middleware('ai.enabled')->group(function () {
                Route::get('/ai/notice', [AiNoticeController::class, 'show']);
                Route::post('/ai/notice', [AiNoticeController::class, 'accept']);
                Route::middleware(['ai.notice', 'throttle:'.config('ai.user_hourly_limit').',60,ai'])->group(function () {
                    Route::post('/ai/documents/search', AiSearchController::class);
                    Route::post('/assistant/conversations/{conversation}/messages', [AssistantConversationController::class, 'message']);
                    Route::post('/meetings/{meeting}/summarise', [MeetingController::class, 'summarise']);
                });
                Route::middleware('ai.notice')->group(function () {
                    Route::get('/assistant/conversations', [AssistantConversationController::class, 'index']);
                    Route::post('/assistant/conversations', [AssistantConversationController::class, 'store']);
                    Route::get('/assistant/conversations/{conversation}', [AssistantConversationController::class, 'show']);
                    Route::delete('/assistant/conversations/{conversation}', [AssistantConversationController::class, 'destroy']);
                    Route::post('/assistant/proposals/{proposal}/confirm', [AssistantProposalController::class, 'confirm'])->middleware('throttle:30,1,proposals');
                    Route::post('/assistant/proposals/{proposal}/dismiss', [AssistantProposalController::class, 'dismiss']);
                });
            });
            // Meetings are records and work with AI off; only summarising needs AI (above).
            Route::apiResource('meetings', MeetingController::class);

            // Spec 23, Invitations (Managers only, checked by InvitationPolicy).
            Route::get('/invitations', [InvitationController::class, 'index']);
            Route::post('/invitations/{invitation}/revoke', [InvitationController::class, 'revoke']);
            Route::middleware('throttle:10,1,invitations')->group(function () {
                Route::post('/invitations', [InvitationController::class, 'store']);
                Route::post('/invitations/{invitation}/resend', [InvitationController::class, 'resend']);
            });
        });
    });
});

// Billplz callback and the payment simulator: no session, so outside the web group (no CSRF).
// The callback is trusted only through its X Signature; the simulator exists only in simulator mode.
Route::post('/webhooks/billplz', [PaymentLinkController::class, 'callback'])->middleware('throttle:120,1,billplz');
Route::get('/payment-simulator/{bill}', [PaymentLinkController::class, 'simulatorShow'])->middleware('throttle:30,1,simulator');
Route::post('/payment-simulator/{bill}/pay', [PaymentLinkController::class, 'simulatorPay'])->middleware('throttle:10,1,simulator-pay');
