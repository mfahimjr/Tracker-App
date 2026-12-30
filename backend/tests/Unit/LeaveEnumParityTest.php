<?php

namespace Tests\Unit;

use App\Enums\LeaveAction;
use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use BackedEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Backend half of Property 19 (Requirements 1.3, 16.10). The oracle arrays must match
 * frontend/src/lib/constants.leave.test.ts so a change on either side fails a test.
 */
class LeaveEnumParityTest extends TestCase
{
    /**
     * @return array<string, array{class-string<BackedEnum>, list<string>}>
     */
    public static function enums(): array
    {
        return [
            'LeaveType' => [LeaveType::class, ['Annual', 'Medical', 'Unpaid', 'Replacement']],
            'LeavePeriod' => [LeavePeriod::class, ['Full', 'AM', 'PM']],
            'LeaveStatus' => [LeaveStatus::class, ['Pending', 'Approved', 'Rejected', 'Cancelled']],
            'LeaveAction' => [LeaveAction::class, ['Submitted', 'Updated', 'Approved', 'Rejected', 'Cancelled', 'Clarification requested']],
        ];
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     * @param  list<string>  $expected
     */
    #[DataProvider('enums')]
    public function test_enum_values_match_the_frontend_oracle(string $enum, array $expected): void
    {
        $this->assertSame($expected, array_map(fn (BackedEnum $case) => $case->value, $enum::cases()));
    }
}
