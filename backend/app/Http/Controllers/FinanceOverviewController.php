<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Billing overview (master prompt section 12). Invoiced revenue counts issued invoices by
 * issue date; cash counts completed transactions by date. A payment is cash received, not
 * new revenue, so nothing is counted twice.
 */
class FinanceOverviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);
        $today = CarbonImmutable::parse(Invoice::todayLocal());
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = $data['from'] ?? $today->startOfYear()->toDateString();
        $to = $data['to'] ?? $today->toDateString();

        $issued = Invoice::query()->issued()->whereDate('issue_date', '>=', $from)->whereDate('issue_date', '<=', $to);
        $open = Invoice::query()->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::PartiallyPaid->value]);
        $overdue = Invoice::query()->overdue();
        $cash = fn (TransactionType $type) => (int) Transaction::query()
            ->where('type', $type->value)->where('status', TransactionStatus::Completed->value)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->sum('amount_sen');
        $income = $cash(TransactionType::Income);
        $expense = $cash(TransactionType::Expense);

        $byProject = (clone $issued)->leftJoin('projects', 'projects.id', '=', 'invoices.project_id')
            ->selectRaw('invoices.project_id, projects.name as project_name, SUM(invoices.total_sen) as total')
            ->groupBy('invoices.project_id', 'projects.name')->orderByDesc('total')->limit(8)->get()
            ->map(fn ($r) => ['project_id' => $r->project_id, 'name' => $r->project_name ?? 'No project', 'total_sen' => (int) $r->total]);

        $byCategory = Transaction::query()->where('type', TransactionType::Expense->value)
            ->where('status', TransactionStatus::Completed->value)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->selectRaw('category, SUM(amount_sen) as total')->groupBy('category')->orderByDesc('total')->get()
            ->map(fn ($r) => ['category' => $r->category, 'total_sen' => (int) $r->total]);

        return response()->json(['data' => [
            'from' => $from,
            'to' => $to,
            'invoiced_sen' => (int) (clone $issued)->sum('total_sen'),
            'collected_sen' => (int) InvoicePayment::query()->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->sum('amount_sen'),
            'outstanding_sen' => (int) (clone $open)->sum('total_sen') - (int) (clone $open)->sum('paid_sen'),
            'outstanding_count' => (clone $open)->count(),
            'overdue_sen' => (int) (clone $overdue)->sum('total_sen') - (int) (clone $overdue)->sum('paid_sen'),
            'overdue_count' => (clone $overdue)->count(),
            'income_sen' => $income,
            'expense_sen' => $expense,
            'net_cash_flow_sen' => $income - $expense,
            'revenue_by_project' => $byProject->values(),
            'expense_by_category' => $byCategory->values(),
            'monthly' => $this->monthly($today),
        ]]);
    }

    /**
     * Completed income and expense for the last six months, oldest first.
     *
     * @return list<array{month: string, income_sen: int, expense_sen: int}>
     */
    private function monthly(CarbonImmutable $today): array
    {
        $start = $today->startOfMonth()->subMonths(5);
        $rows = Transaction::query()->where('status', TransactionStatus::Completed->value)
            ->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $today->toDateString())
            ->get(['date', 'type', 'amount_sen']);

        $months = [];
        for ($m = $start; $m <= $today; $m = $m->addMonth()) {
            $months[$m->format('Y-m')] = ['month' => $m->format('Y-m'), 'income_sen' => 0, 'expense_sen' => 0];
        }
        foreach ($rows as $row) {
            $key = $row->date->format('Y-m');
            $months[$key][$row->type === TransactionType::Income ? 'income_sen' : 'expense_sen'] += $row->amount_sen;
        }

        return array_values($months);
    }
}
