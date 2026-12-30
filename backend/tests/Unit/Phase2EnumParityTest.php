<?php

namespace Tests\Unit;

use App\Enums\InvitationStatus;
use App\Enums\LeadTime;
use App\Enums\NotificationCategory;
use App\Enums\Theme;
use BackedEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Backend half of the parity check (spec 32.12). The oracle arrays must match
 * frontend/src/lib/constants.phase2.test.ts so a change on either side fails a test.
 */
class Phase2EnumParityTest extends TestCase
{
    /**
     * @return array<string, array{class-string<BackedEnum>, list<int|string>}>
     */
    public static function enums(): array
    {
        return [
            'Theme' => [Theme::class, ['light', 'dark', 'system']],
            'LeadTime' => [LeadTime::class, [0, 60, 1440]],
            'NotificationCategory' => [NotificationCategory::class, ['leave', 'reminders', 'action_items', 'project_deadlines', 'announcements', 'attendance', 'billing', 'alerts']],
            'InvitationStatus' => [InvitationStatus::class, ['Pending', 'Expired', 'Accepted', 'Revoked']],
        ];
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     * @param  list<int|string>  $expected
     */
    #[DataProvider('enums')]
    public function test_enum_values_match_the_frontend_oracle(string $enum, array $expected): void
    {
        $this->assertSame($expected, array_map(fn (BackedEnum $case) => $case->value, $enum::cases()));
    }
}
