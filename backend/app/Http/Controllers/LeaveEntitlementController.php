<?php

namespace App\Http\Controllers;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Http\Requests\StoreLeaveEntitlementRequest;
use App\Http\Resources\LeaveEntitlementResource;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\LeaveBalances;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

// Spec 8.2-8.8: Manager-only view and edit of yearly Entitlements. Authorisation goes through
// LeaveRequestPolicy::manageEntitlements.
class LeaveEntitlementController extends Controller
{
    /** Every active user's Entitlement per capped type, with Default_Entitlement where no row exists. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('manageEntitlements', LeaveRequest::class);

        $year = (int) ($request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ])['year'] ?? CarbonImmutable::now(config('app.display_timezone'))->year);

        $users = User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        // Three queries in total, regardless of the number of users.
        $stored = LeaveEntitlement::query()->where('year', $year)->whereIn('user_id', $users->modelKeys())
            ->get()->keyBy(fn (LeaveEntitlement $e) => $e->user_id.'|'.$e->type->value);

        $taken = LeaveRequest::query()
            ->whereIn('user_id', $users->modelKeys())
            ->whereYear('start_date', $year)
            ->active()
            ->get(['user_id', 'type', 'status', 'days'])
            ->groupBy(fn (LeaveRequest $l) => $l->user_id.'|'.$l->type->value);

        $rows = [];
        foreach ($users as $user) {
            foreach (LeaveEntitlement::DEFAULTS as $type => $default) {
                $key = $user->id.'|'.$type;
                $ofType = $taken->get($key, collect());
                $usage = [
                    'user_name' => $user->name,
                    'used' => (float) $ofType->where('status', LeaveStatus::Approved)->sum('days'),
                    'pending' => (float) $ofType->where('status', LeaveStatus::Pending)->sum('days'),
                ];

                if ($entitlement = $stored->get($key)) {
                    $entitlement->setAttribute('user_name', $usage['user_name']);
                    $entitlement->setAttribute('used', $usage['used']);
                    $entitlement->setAttribute('pending', $usage['pending']);
                    $rows[] = $entitlement;
                } else {
                    $rows[] = ['user_id' => $user->id, 'year' => $year, 'type' => $type, 'days' => $default] + $usage;
                }
            }
        }

        return LeaveEntitlementResource::collection($rows);
    }

    public function update(StoreLeaveEntitlementRequest $request): LeaveEntitlementResource
    {
        $this->authorize('manageEntitlements', LeaveRequest::class);

        $data = $request->validated();
        $employee = User::findOrFail($data['user_id']);
        $year = (int) $data['year'];
        $type = LeaveType::from($data['type']);

        // Spec 8.7: never drop the entitlement below days already approved or pending.
        $balance = collect(LeaveBalances::for($employee, $year))->firstWhere('type', $type->value);
        $committed = $balance['used'] + $balance['pending'];
        if ((float) $data['days'] < $committed) {
            throw ValidationException::withMessages([
                'days' => "Cannot be below the {$committed} days already used or pending.",
            ]);
        }

        $entitlement = LeaveEntitlement::updateOrCreate(
            ['user_id' => $employee->id, 'year' => $year, 'type' => $type->value],
            ['days' => $data['days']],
        );
        $entitlement->setAttribute('user_name', $employee->name);
        $entitlement->setAttribute('used', $balance['used']);
        $entitlement->setAttribute('pending', $balance['pending']);

        return new LeaveEntitlementResource($entitlement);
    }
}
