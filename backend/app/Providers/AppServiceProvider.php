<?php

namespace App\Providers;

use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\Contact;
use App\Models\Invitation;
use App\Models\Invoice;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\Reminder;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\Transaction;
use App\Notifications\Channels\CategorizedDatabaseChannel;
use App\Policies\AnnouncementPolicy;
use App\Policies\AttendanceRecordPolicy;
use App\Policies\ContactPolicy;
use App\Policies\FinancePolicy;
use App\Policies\InvitationPolicy;
use App\Policies\LeaveRequestPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\ReminderPolicy;
use App\Policies\TaskPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\DevCommands;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Every database notification stores its category and idempotency key (spec 12.1).
        $this->app->bind(DatabaseChannel::class, CategorizedDatabaseChannel::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(LeaveRequest::class, LeaveRequestPolicy::class);
        Gate::policy(AttendanceRecord::class, AttendanceRecordPolicy::class);
        Gate::policy(Contact::class, ContactPolicy::class);
        Gate::policy(Announcement::class, AnnouncementPolicy::class);
        Gate::policy(Reminder::class, ReminderPolicy::class);
        Gate::policy(Invitation::class, InvitationPolicy::class);
        Gate::policy(Invoice::class, FinancePolicy::class);
        Gate::policy(Transaction::class, FinancePolicy::class);
        Gate::policy(Subscription::class, FinancePolicy::class);

        // Reset links open the SPA page, built from FRONTEND_URL (spec 30.2).
        ResetPassword::createUrlUsing(fn (object $user, string $token) => config('app.frontend_url')
            .'/reset-password?token='.urlencode($token).'&email='.urlencode($user->getEmailForPasswordReset()));

        // The log mailer is the simulated outbox for local and demo use only: in production it would
        // silently swallow password resets and invitations.
        if ($this->app->isProduction() && config('mail.default') === 'log') {
            Log::warning('MAIL_MAILER=log in production: email is written to the log and never delivered.');
        }

        // `composer dev` also runs the Scheduler, which delivers reminders (spec 30.4).
        DevCommands::artisan('schedule:work', 'scheduler');

        // Leave listeners (LeaveSubmitted, LeaveDecided) are registered by event auto-discovery;
        // an Event::listen here would register them twice (spec 13.1, 13.2).
    }
}
