<?php

namespace App\Support\Ai\Tools;

use App\Http\Controllers\FinanceOverviewController;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\Request;
use stdClass;

/** Managers only: the Billing overview figures for this year to date, from the same controller as the page. */
class FinanceOverview implements AiTool
{
    public function name(): string
    {
        return 'finance_overview';
    }

    public function description(): string
    {
        return 'Year-to-date totals: invoiced, collected, outstanding, overdue, expenses and net cash flow, in RM.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => new stdClass, 'additionalProperties' => false];
    }

    public function managersOnly(): bool
    {
        return true;
    }

    public function run(User $user, array $input): array
    {
        if (! $user->can('viewAny', Invoice::class)) {
            return ['summary' => 'You cannot see finance figures.', 'items' => []];
        }
        $request = Request::create('/api/v1/finance/overview', 'GET');
        $request->setUserResolver(fn () => $user);
        $data = app(FinanceOverviewController::class)($request)->getData(true)['data'];
        $rm = fn ($sen) => 'RM '.number_format(((int) $sen) / 100, 2);
        $figures = [];
        foreach (['invoiced_sen' => 'Invoiced', 'collected_sen' => 'Collected', 'outstanding_sen' => 'Outstanding', 'overdue_sen' => 'Overdue',
            'expense_sen' => 'Expenses', 'net_cash_flow_sen' => 'Net cash flow'] as $key => $name) {
            if (array_key_exists($key, $data)) {
                $figures[] = ['name' => $name, 'value' => $rm($data[$key]), 'label' => $name.': '.$rm($data[$key])];
            }
        }

        return ['summary' => "Finance from {$data['from']} to {$data['to']}:", 'items' => $figures];
    }
}
