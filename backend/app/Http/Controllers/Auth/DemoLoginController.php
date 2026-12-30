<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\DemoLoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class DemoLoginController extends Controller
{
    /**
     * Local environment only (the route is not registered elsewhere). Spec 5.7, 5.8.
     */
    public function __invoke(DemoLoginRequest $request): UserResource
    {
        $user = User::role($request->validated('role'), 'web')
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($user === null) {
            throw ValidationException::withMessages([
                'role' => ['No active user with this role exists. Run the seeders.'],
            ]);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return new UserResource($user);
    }
}
