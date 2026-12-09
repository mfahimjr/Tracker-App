<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserOptionResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

// Active users for owner and member pickers. Authentication only (spec 7.4, 9.1).
class UserOptionController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return UserOptionResource::collection(
            User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
        );
    }
}
