<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\PasswordRules;
use App\Http\Resources\UserResource;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// Spec 24: an invitee sets a password from the invitation link.
class InvitationAcceptController extends Controller
{
    public const INVALID = 'This invitation link is invalid or has expired.';

    public function show(string $token): JsonResponse
    {
        $invitation = Invitation::findPending($token);
        abort_if($invitation === null, Response::HTTP_NOT_FOUND, self::INVALID);

        return response()->json(['data' => [
            'email' => $invitation->email,
            'name' => $invitation->name,
            'role' => $invitation->role,
            'expires_at' => $invitation->expires_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ]]);
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'password' => PasswordRules::rules(),
        ]);

        // Spec 24.7: the row lock serialises concurrent accepts, so at most one user is created.
        $user = DB::transaction(function () use ($token, $data) {
            $invitation = Invitation::query()->open()
                ->where('token_hash', Invitation::hashToken($token))->lockForUpdate()->first();
            if ($invitation === null || $invitation->expires_at->isPast()) {
                abort(Response::HTTP_NOT_FOUND, self::INVALID);
            }
            if (User::query()->where('email', $invitation->email)->exists()) {
                abort(Response::HTTP_CONFLICT, 'An account with this email already exists. Sign in instead.');
            }

            $name = trim((string) ($data['name'] ?? '')) ?: $invitation->name;
            $user = User::create([
                'name' => $name,
                'email' => $invitation->email,
                'password' => $data['password'],
                'is_active' => true,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole($invitation->role);

            $invitation->forceFill(['accepted_at' => now(), 'user_id' => $user->id])->save();
            activity()->causedBy($user)->performedOn($invitation)->log('invitation accepted');

            return $user;
        });

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
