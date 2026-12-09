<?php

namespace App\Support;

use App\Enums\LeadTime;
use App\Enums\NotificationCategory;
use App\Enums\Theme;
use App\Models\User;

/**
 * A user's Preferences, stored in users.notification_settings (spec 4.3).
 * Missing values fall back to the defaults, so old rows need no migration.
 */
class Preferences
{
    /**
     * @return array{theme: string, lead_time: int, channels: array{in_app: bool, email: bool}, categories: array<string, bool>}
     */
    public static function defaults(): array
    {
        return [
            'theme' => Theme::System->value,
            'lead_time' => LeadTime::OneHourBefore->value,
            'channels' => ['in_app' => true, 'email' => true],
            'categories' => array_fill_keys(array_column(NotificationCategory::cases(), 'value'), true),
        ];
    }

    /**
     * @return array{theme: string, lead_time: int, channels: array{in_app: bool, email: bool}, categories: array<string, bool>}
     */
    public static function for(User $user): array
    {
        $stored = is_array($user->notification_settings) ? $user->notification_settings : [];
        $prefs = self::defaults();

        if (Theme::tryFrom((string) ($stored['theme'] ?? '')) !== null) {
            $prefs['theme'] = $stored['theme'];
        }
        if (isset($stored['lead_time']) && LeadTime::tryFrom((int) $stored['lead_time']) !== null) {
            $prefs['lead_time'] = (int) $stored['lead_time'];
        }
        foreach (['in_app', 'email'] as $channel) {
            if (isset($stored['channels'][$channel])) {
                $prefs['channels'][$channel] = (bool) $stored['channels'][$channel];
            }
        }
        foreach (array_keys($prefs['categories']) as $category) {
            if (isset($stored['categories'][$category])) {
                $prefs['categories'][$category] = (bool) $stored['categories'][$category];
            }
        }

        return $prefs;
    }

    /**
     * Merge validated partial input over the stored Preferences and save them.
     *
     * @param  array<string, mixed>  $input
     */
    public static function update(User $user, array $input): array
    {
        $prefs = self::for($user);
        if (array_key_exists('theme', $input)) {
            $prefs['theme'] = $input['theme'];
        }
        if (array_key_exists('lead_time', $input)) {
            $prefs['lead_time'] = (int) $input['lead_time'];
        }
        foreach ($input['channels'] ?? [] as $key => $on) {
            $prefs['channels'][$key] = (bool) $on;
        }
        foreach ($input['categories'] ?? [] as $key => $on) {
            $prefs['categories'][$key] = (bool) $on;
        }

        $user->forceFill(['notification_settings' => $prefs])->save();

        return $prefs;
    }

    public static function wantsInApp(User $user, NotificationCategory $category): bool
    {
        $prefs = self::for($user);

        return $prefs['channels']['in_app'] && $prefs['categories'][$category->value];
    }

    public static function wantsEmail(User $user, NotificationCategory $category): bool
    {
        $prefs = self::for($user);

        return $prefs['channels']['email'] && $prefs['categories'][$category->value];
    }

    public static function leadMinutes(User $user): int
    {
        return self::for($user)['lead_time'];
    }
}
