<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

// Spec 12.9: the summary is cached for 60 seconds per user and Role, and cleared on any
// project or task write. A version number in the key lets one write invalidate every user
// without cache tags, which the database cache store does not support.
class DashboardCache
{
    public const TTL_SECONDS = 60;

    private const VERSION_KEY = 'dashboard-summary:version';

    public static function key(User $user): string
    {
        $roles = $user->getRoleNames()->sort()->implode(',');

        return sprintf('dashboard-summary:v%d:%d:%s', self::version(), $user->id, $roles);
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
    }

    private static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }
}
