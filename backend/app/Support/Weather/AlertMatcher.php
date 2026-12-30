<?php

namespace App\Support\Weather;

use App\Enums\NotificationCategory;
use App\Jobs\SendTrackerNotification;
use App\Models\Alert;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Models\WorkLocation;
use Carbon\CarbonImmutable;

/**
 * Who an alert concerns (tracker-2-phase4-integrations, requirements 4.2, 4.3 and 4.5): users whose work
 * location today, last clock-in, or profile state is in the alert's areas. Danger alerts also go to Managers
 * when a work location exists in those states. Notifications carry the alert id only, are in-app only, follow
 * each user's preferences, and are de-duplicated per user and alert by their key.
 */
class AlertMatcher
{
    /**
     * The states a user is in for alerts.
     *
     * @return list<string>
     */
    public function statesFor(User $user): array
    {
        $states = [];
        if ($user->state) {
            $states[] = $user->state;
        }
        $latest = AttendanceRecord::query()->with('workLocation:id,state')->where('user_id', $user->id)->latest('clock_in_at')->first();
        foreach ([$latest?->workLocation?->state, $latest?->state] as $state) {
            if ($state) {
                $states[] = $state;
            }
        }

        return array_values(array_unique($states));
    }

    /** @return list<int> */
    public function userIdsFor(Alert $alert): array
    {
        $states = (array) $alert->areas;
        if ($states === []) {
            return [];
        }
        [$start, $end] = $this->today();

        $byProfile = User::query()->where('is_active', true)->whereIn('state', $states)->pluck('id')->all();
        $today = AttendanceRecord::query()->whereBetween('clock_in_at', [$start, $end])
            ->where(fn ($q) => $q->whereIn('state', $states)->orWhereHas('workLocation', fn ($w) => $w->whereIn('state', $states)))
            ->pluck('user_id')->all();
        // Each user's most recent clock-in.
        $latestIds = AttendanceRecord::query()->selectRaw('MAX(id) as id')->groupBy('user_id')->pluck('id');
        $lastClockIn = AttendanceRecord::query()->whereIn('id', $latestIds)
            ->where(fn ($q) => $q->whereIn('state', $states)->orWhereHas('workLocation', fn ($w) => $w->whereIn('state', $states)))
            ->pluck('user_id')->all();

        $ids = array_unique(array_merge($byProfile, $today, $lastClockIn));
        if ($alert->severity === 'danger' && WorkLocation::query()->whereIn('state', $states)->exists()) {
            $ids = array_unique(array_merge($ids, SendTrackerNotification::managerIds()));
        }

        return array_values(array_map('intval', $ids));
    }

    public function notify(Alert $alert): void
    {
        if (! in_array($alert->severity, ['warning', 'danger'], true)) {
            return;
        }
        $ids = $this->userIdsFor($alert);
        if ($ids !== []) {
            SendTrackerNotification::dispatch($ids, NotificationCategory::Alerts, 'alert', 'alert:'.$alert->id, ['alert_id' => $alert->id]);
        }
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function today(): array
    {
        $now = CarbonImmutable::now(config('app.display_timezone'));

        return [$now->startOfDay()->utc(), $now->endOfDay()->utc()];
    }
}
