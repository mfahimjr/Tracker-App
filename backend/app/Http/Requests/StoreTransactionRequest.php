<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Master prompt section 15. The category must belong to the type (config/finance.php).
class StoreTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Transaction::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'date' => [$required, 'date_format:Y-m-d'],
            'type' => [$required, Rule::enum(TransactionType::class)],
            'category' => [$required, 'string', 'max:50'],
            'description' => [$required, 'string', 'max:255'],
            'counterparty' => ['nullable', 'string', 'max:150'],
            'reference' => ['nullable', 'string', 'max:100'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'amount_sen' => [$required, 'integer', 'min:1', 'max:100000000000'],
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'status' => [$required, Rule::enum(TransactionStatus::class)],
            'reconciled' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['type', 'category'])) {
                    return;
                }
                $current = $this->route('transaction');
                $type = $this->input('type', $current?->type?->value);
                $category = $this->input('category', $current?->category);
                if ($type && $category && ! in_array($category, config("finance.categories.{$type}", []), true)) {
                    $validator->errors()->add('category', "Choose a {$type} category.");
                }
            },
        ];
    }
}
