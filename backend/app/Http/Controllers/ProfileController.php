<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdatePhotoRequest;
use App\Http\Requests\UpdatePreferencesRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Preferences;
use App\Support\Sessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Master prompt section 19: the signed-in user's personal information, photo, password and preferences.
class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        $oldEmail = $user->email;

        $user->fill($request->safe()->only(['name', 'email', 'phone', 'state']))->save();

        if ($user->wasChanged('email')) {
            activity()->causedBy($user)->performedOn($user)
                ->withProperties(['old_email' => $oldEmail, 'new_email' => $user->email])
                ->log('email changed');
        }

        return new UserResource($user);
    }

    public function updatePhoto(UpdatePhotoRequest $request): UserResource
    {
        $user = $request->user();
        $file = $request->file('photo');
        $disk = Storage::disk('local');

        // Random name on the private disk (spec 2.6); a new name also changes the photo URL (spec 2.9).
        $path = $disk->putFileAs('profile-photos', $file, Str::random(40).'.'.$file->extension());
        if ($path === false) {
            throw new \RuntimeException('The photo could not be stored.');
        }

        $previous = $user->photo_path;
        $user->forceFill(['photo_path' => $path])->save();
        if ($previous) {
            $disk->delete($previous);
        }

        return new UserResource($user);
    }

    public function destroyPhoto(Request $request): UserResource
    {
        $user = $request->user();
        if ($user->photo_path) {
            Storage::disk('local')->delete($user->photo_path);
            $user->forceFill(['photo_path' => null])->save();
        }

        return new UserResource($user);
    }

    /** Spec 2.7, 2.8: any signed-in user may see a colleague's photo. */
    public function photo(User $user): StreamedResponse
    {
        $disk = Storage::disk('local');
        if (! $user->photo_path || ! $disk->exists($user->photo_path)) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return $disk->response($user->photo_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function updatePassword(UpdatePasswordRequest $request): Response
    {
        $user = $request->user();
        $user->forceFill(['password' => $request->validated('password')])->save();

        // Spec 3.4: end every other session and rotate remember-me, but keep this session signed in.
        Sessions::endAllFor($user, except: $request->session()->getId());
        $request->session()->regenerate();

        activity()->causedBy($user)->performedOn($user)->log('password changed');

        return response()->noContent();
    }

    public function preferences(Request $request): JsonResponse
    {
        return response()->json(['data' => Preferences::for($request->user())]);
    }

    public function updatePreferences(UpdatePreferencesRequest $request): JsonResponse
    {
        return response()->json(['data' => Preferences::update($request->user(), $request->validated())]);
    }
}
