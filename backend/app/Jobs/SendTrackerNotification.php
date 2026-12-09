<?php

namespace App\Jobs;

use App\Enums\NotificationCategory;
use App\Models\User;
use App\Notifications\TrackerNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Creates one notification per recipient after the source transaction commits
 * (spec 12.6). The channel skips recipients who turned the category off and
 * the unique key drops duplicates.
 */
class SendTrackerNotification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, int>  $recipientIds
     * @param  array<string, int|string|null>  $payload
     */
    public function __construct(
        public array $recipientIds,
        public NotificationCategory $category,
        public string $type,
        public string $key,
        public array $payload,
    ) {
        $this->afterCommit();
    }

    public function handle(): void
    {
        User::query()->whereKey(array_unique($this->recipientIds))->where('is_active', true)->get()
            ->each(fn (User $user) => $user->notifyNow(
                new TrackerNotification($this->category, $this->type, $this->key, $this->payload)
            ));
    }

    /** Active Managers, optionally without one user. */
    public static function managerIds(?int $except = null): array
    {
        return User::role(['CEO', 'Admin'], 'web')->where('is_active', true)
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->pluck('id')->all();
    }
}
