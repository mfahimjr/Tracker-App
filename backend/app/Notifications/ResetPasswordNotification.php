<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

// Spec 22.2: the reset email is queued. The link points at the SPA (see AppServiceProvider).
class ResetPasswordNotification extends ResetPassword implements ShouldQueue
{
    use Queueable;
}
