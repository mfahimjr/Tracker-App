<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

// Spec 12.2. `from` and `to` are ISO dates, `to` is not before `from`, range at most 100 days.
class CalendarRequest extends FormRequest
{
    public const MAX_RANGE_DAYS = 100;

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
                function (string $attribute, mixed $value, \Closure $fail) {
                    $from = $this->input('from');
                    if (! is_string($from) || ! is_string($value)) {
                        return;
                    }
                    try {
                        $days = CarbonImmutable::createFromFormat('!Y-m-d', $from)
                            ->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $value), true);
                    } catch (\Throwable) {
                        return;
                    }
                    if ($days > self::MAX_RANGE_DAYS) {
                        $fail('The date range may not exceed '.self::MAX_RANGE_DAYS.' days.');
                    }
                },
            ],
        ];
    }
}
