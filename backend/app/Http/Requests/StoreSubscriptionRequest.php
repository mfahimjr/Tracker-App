<?php

namespace App\Http\Requests;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionCycle;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Master prompt section 14. The amount is per cycle, in minor units of its currency.
class StoreSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Subscription::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:150'],
            'vendor' => ['nullable', 'string', 'max:150'],
            'currency' => [$required, Rule::enum(Currency::class)],
            'amount_minor' => [$required, 'integer', 'min:1', 'max:100000000000'],
            'cycle' => [$required, Rule::enum(SubscriptionCycle::class)],
            'next_billing_date' => [$required, 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in([SubscriptionStatus::Active->value, SubscriptionStatus::Paused->value])],
            'owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'department' => ['nullable', 'string', 'max:100'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'reminder_days' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
