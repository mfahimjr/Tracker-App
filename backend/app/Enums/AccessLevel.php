<?php

namespace App\Enums;

/** Ordered View < Edit < Manage (tracker-2-phase4-directories, requirement 5). */
enum AccessLevel: string
{
    case View = 'view';
    case Edit = 'edit';
    case Manage = 'manage';

    public function rank(): int
    {
        return match ($this) {
            self::View => 1,
            self::Edit => 2,
            self::Manage => 3,
        };
    }

    public function atLeast(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    public static function highest(?self $a, ?self $b): ?self
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return $a->rank() >= $b->rank() ? $a : $b;
    }
}
