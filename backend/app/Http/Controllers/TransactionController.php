<?php

namespace App\Http\Controllers;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Resources\TransactionResource;
use App\Models\Transaction;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Master prompt section 15: the ledger, with filters and CSV export. CEO and Admin only.
class TransactionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Transaction::class);

        return TransactionResource::collection(
            $this->filtered($request)->with(['project:id,name', 'invoice:id,number', 'invoicePayment:id,transaction_id'])
                ->orderByDesc('date')->orderByDesc('id')
                ->paginate((int) $request->input('per_page', 20))->withQueryString()
        );
    }

    public function store(StoreTransactionRequest $request): JsonResponse
    {
        $transaction = Transaction::create($request->validated() + [
            'currency' => config('finance.currency'),
            'created_by' => $request->user()->id,
        ]);

        return (new TransactionResource($transaction->load(['project:id,name', 'invoice:id,number'])))
            ->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(StoreTransactionRequest $request, Transaction $transaction): TransactionResource
    {
        $this->authorize('update', $transaction);
        $data = $request->validated();
        // A payment's ledger row follows its invoice; only its reconciliation and notes change here.
        if ($transaction->invoicePayment()->exists()) {
            $data = array_intersect_key($data, array_flip(['reconciled', 'notes']));
        }
        $transaction->update($data);

        return new TransactionResource($transaction->load(['project:id,name', 'invoice:id,number', 'invoicePayment:id,transaction_id']));
    }

    public function destroy(Transaction $transaction): Response
    {
        $this->authorize('delete', $transaction);
        abort_if($transaction->invoicePayment()->exists(), Response::HTTP_CONFLICT, 'This records an invoice payment. Remove the payment from the invoice instead.');
        $transaction->delete();

        return response()->noContent();
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Transaction::class);
        $rows = $this->filtered($request)->with(['project:id,name', 'invoice:id,number'])->orderBy('date')->orderBy('id')->lazy()
            ->map(fn (Transaction $t) => [
                $t->date->toDateString(), $t->type->value, $t->category, $t->description, $t->counterparty, $t->reference,
                $t->project?->name, $t->invoice?->number, number_format($t->amount_sen / 100, 2, '.', ''), $t->currency,
                $t->payment_method?->value, $t->status->value, $t->reconciled ? 'Yes' : 'No',
            ]);

        return Csv::download('transactions.csv', [
            'Date', 'Type', 'Category', 'Description', 'Vendor or client', 'Reference', 'Project', 'Invoice',
            'Amount', 'Currency', 'Payment method', 'Status', 'Reconciled',
        ], $rows);
    }

    private function filtered(Request $request): Builder
    {
        $data = $request->validate([
            'type' => ['nullable', Rule::enum(TransactionType::class)],
            'status' => ['nullable', Rule::enum(TransactionStatus::class)],
            'category' => ['nullable', 'string', 'max:50'],
            'project_id' => ['nullable', 'integer'],
            'reconciled' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Transaction::query()
            ->when($data['type'] ?? null, fn (Builder $q, $v) => $q->where('type', $v))
            ->when($data['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($data['category'] ?? null, fn (Builder $q, $v) => $q->where('category', $v))
            ->when($data['project_id'] ?? null, fn (Builder $q, $v) => $q->where('project_id', $v))
            ->when(array_key_exists('reconciled', $data) && $data['reconciled'] !== null, fn (Builder $q) => $q->where('reconciled', (bool) $data['reconciled']))
            ->when($data['from'] ?? null, fn (Builder $q, $v) => $q->whereDate('date', '>=', $v))
            ->when($data['to'] ?? null, fn (Builder $q, $v) => $q->whereDate('date', '<=', $v));
        $term = trim((string) ($data['search'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
            $query->where(fn (Builder $q) => $q->whereRaw("LOWER(description) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(COALESCE(counterparty, '')) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(COALESCE(reference, '')) LIKE ? ESCAPE '!'", [$like]));
        }

        return $query;
    }
}
