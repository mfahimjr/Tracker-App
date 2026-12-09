<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ends a user's sessions after a password change or reset (spec 3.4, 22.6).
 */
class Sessions
{
    public static function endAllFor(User $user, ?string $except = null): void
    {
        // A new remember token invalidates every remember-me cookie.
        $user->setRememberToken(Str::random(60));
        $user->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when($except !== null, fn ($q) => $q->where('id', '!=', $except))
                ->delete();
        }
    }
}
