<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Leave calendar date range (requirement 9.2): `from` and `to` are ISO dates,
 * `to` is not before `from`, and the range spans at most 93 days inclusive.
 * Role checks are done by the controller, not here.
 */
class LeaveCalendarRequest extends FormRequest
{
    public const MAX_RANGE_DAYS = 93;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:from',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $from = $this->input('from');
                    if (! is_string($from) || ! is_string($value)) {
                        return;
                    }

                    try {
                        $span = CarbonImmutable::createFromFormat('!Y-m-d', $from)
                            ->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $value), true) + 1;
                    } catch (\Throwable) {
                        return;
                    }

                    if ($span > self::MAX_RANGE_DAYS) {
                        $fail('The date range may not exceed '.self::MAX_RANGE_DAYS.' days.');
                    }
                },
            ],
        ];
    }
}
