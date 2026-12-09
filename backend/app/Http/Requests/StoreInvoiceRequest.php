<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create and edit an invoice (master prompt section 13). Money arrives in sen as integers,
 * so the browser never sends floating-point ringgit.
 */
class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Invoice::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')],
            'client_name' => [$required, 'string', 'max:150'],
            'client_email' => ['nullable', 'email', 'max:255'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'issue_date' => [$required, 'date_format:Y-m-d'],
            'due_date' => [$required, 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'discount_sen' => ['sometimes', 'integer', 'min:0', 'max:100000000000'],
            'terms' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => [$required, 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:99999999', 'decimal:0,2'],
            'items.*.unit_price_sen' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'items.*.tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one line.',
            'items.min' => 'Add at least one line.',
            'items.*.description.required' => 'Describe each line.',
            'items.*.quantity.min' => 'Quantities must be above zero.',
            'due_date.after_or_equal' => 'The due date cannot be before the issue date.',
        ];
    }
}
