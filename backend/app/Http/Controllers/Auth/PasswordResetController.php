<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\PasswordRules;
use App\Models\User;
use App\Support\Sessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

// Spec 22. Responses never reveal whether an account exists.
class PasswordResetController extends Controller
{
    public const SENT = 'If an account exists for this email, we have sent a password reset link.';

    public const INVALID = 'This password reset link is invalid or has expired.';

    public function forgot(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $email = mb_strtolower(trim((string) $request->input('email')));

        // Only active users get a link; unknown, inactive and throttled requests look the same.
        if (User::query()->where('email', $email)->where('is_active', true)->exists()) {
            Password::broker()->sendResetLink(['email' => $email]);
        }

        return response()->json(['message' => self::SENT]);
    }

    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => PasswordRules::rules(),
        ]);
        $email = mb_strtolower(trim((string) $request->input('email')));

        if (! User::query()->where('email', $email)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['token' => self::INVALID]);
        }

        $status = Password::broker()->reset(
            ['email' => $email, 'token' => $request->input('token'), 'password' => $request->input('password')],
            function (User $user, string $password) {
                $user->forceFill(['password' => $password])->save();
                Sessions::endAllFor($user);
                activity()->causedBy($user)->performedOn($user)->log('password reset');
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => self::INVALID]);
        }

        return response()->json(['message' => 'Your password has been reset.']);
    }
}
