<?php

namespace App\Enums;

// Per-stage status (spec 6.3). Keep in sync with frontend/src/lib/constants.ts.
enum StageStatus: string
{
    case Complete = 'Complete';
    case InProgress = 'In progress';
    case OnHold = 'On hold';
    case NotStarted = 'Not started';
    case NotSet = 'Not set';

    /** Position used by the frontend (0 to 4). */
    public function index(): int
    {
        return match ($this) {
            self::Complete => 0,
            self::InProgress => 1,
            self::OnHold => 2,
            self::NotStarted => 3,
            self::NotSet => 4,
        };
    }

    /** Advancement rank used by the seeder: later stages never rank higher. */
    public function rank(): int
    {
        return match ($this) {
            self::Complete => 3,
            self::InProgress, self::OnHold => 2,
            self::NotStarted => 1,
            self::NotSet => 0,
        };
    }
}
