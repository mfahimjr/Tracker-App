<?php

namespace App\Support\Ai\Tools;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\User;

/** Managers only: invoice summaries, never line items or payment records (requirement 6.3). */
class ListInvoices implements AiTool
{
    public function name(): string
    {
        return 'list_invoices';
    }

    public function description(): string
    {
        return 'Summaries of invoices: open (sent or partly paid), overdue, or the latest of all. Amounts are in RM.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => [
            'status' => ['type' => 'string', 'enum' => ['open', 'overdue', 'all']],
        ], 'additionalProperties' => false];
    }

    public function managersOnly(): bool
    {
        return true;
    }

    public function run(User $user, array $input): array
    {
        if (! $user->can('viewAny', Invoice::class)) {
            return ['summary' => 'You cannot see invoices.', 'items' => []];
        }
        $status = $input['status'] ?? 'open';
        $invoices = Invoice::query()
            ->when($status === 'open', fn ($q) => $q->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::PartiallyPaid->value]))
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->orderByDesc('issue_date')->limit(20)->get(['id', 'number', 'client_name', 'status', 'due_date', 'total_sen', 'paid_sen']);
        $rm = fn (int $sen) => 'RM '.number_format($sen / 100, 2);

        return [
            'summary' => $invoices->isEmpty() ? "No {$status} invoices." : ucfirst($status).' invoices ('.$invoices->count().'):',
            'items' => $invoices->map(fn (Invoice $i) => [
                'number' => $i->number, 'client' => $i->client_name, 'status' => $i->displayStatus(), 'due' => $i->due_date->toDateString(),
                'total' => $rm($i->total_sen), 'balance' => $rm($i->total_sen - $i->paid_sen),
                'label' => $i->number.' · '.$i->client_name.' · '.$i->displayStatus().' · balance '.$rm($i->total_sen - $i->paid_sen).' · due '.$i->due_date->toDateString(),
            ])->all(),
        ];
    }
}
