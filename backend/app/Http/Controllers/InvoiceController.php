<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Http\Requests\RecordPaymentRequest;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Mail\InvoiceMail;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Support\DirectoryTrash;
use App\Support\InvoiceFolders;
use App\Support\InvoicePayments;
use App\Support\InvoiceTotals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Master prompt section 13. Invoiced revenue and cash received are kept apart: an invoice is
 * never a transaction, and each recorded payment adds one Income transaction (section 12).
 */
class InvoiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Invoice::class);
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...array_column(InvoiceStatus::cases(), 'value'), 'Overdue'])],
            'project_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Invoice::query()->with('project:id,name')->withCount('documents')
            ->when(($data['status'] ?? null) === 'Overdue', fn (Builder $q) => $q->overdue())
            ->when(isset($data['status']) && $data['status'] !== 'Overdue', fn (Builder $q) => $q->where('status', $data['status']))
            ->when($data['project_id'] ?? null, fn (Builder $q, $id) => $q->where('project_id', $id))
            ->when($data['from'] ?? null, fn (Builder $q, $from) => $q->whereDate('issue_date', '>=', $from))
            ->when($data['to'] ?? null, fn (Builder $q, $to) => $q->whereDate('issue_date', '<=', $to));
        $term = trim((string) ($data['search'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
            $query->where(fn (Builder $q) => $q->whereRaw("LOWER(number) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(client_name) LIKE ? ESCAPE '!'", [$like]));
        }

        return InvoiceResource::collection(
            $query->orderByDesc('issue_date')->orderByDesc('id')->paginate((int) ($data['per_page'] ?? 20))->withQueryString()
        );
    }

    public function show(Invoice $invoice): InvoiceResource
    {
        $this->authorize('view', $invoice);

        return new InvoiceResource($this->loadDetail($invoice));
    }

    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        $invoice = DB::transaction(function () use ($request) {
            $invoice = new Invoice($request->safe()->except(['items', 'discount_sen']) + [
                'status' => InvoiceStatus::Draft,
                'created_by' => $request->user()->id,
            ]);
            $invoice->save();
            $this->writeItems($invoice, $request->validated('items'), (int) $request->validated('discount_sen', 0));

            return $invoice;
        });

        return (new InvoiceResource($this->loadDetail($invoice)))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(StoreInvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        $this->authorize('update', $invoice);
        abort_if(in_array($invoice->status, [InvoiceStatus::Paid, InvoiceStatus::Cancelled], true), Response::HTTP_CONFLICT,
            "A {$invoice->status->value} invoice cannot be edited.");

        DB::transaction(function () use ($request, $invoice) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $invoice->fill($request->safe()->except(['items', 'discount_sen']))->save();
            if ($request->has('items') || $request->has('discount_sen')) {
                $items = $request->validated('items') ?? $invoice->items->map(fn ($i) => $i->only(['description', 'quantity', 'unit_price_sen', 'tax_rate']))->all();
                $this->writeItems($invoice, $items, (int) $request->validated('discount_sen', $invoice->discount_sen));
            }
        });

        return new InvoiceResource($this->loadDetail($invoice->refresh()));
    }

    /** Only drafts are deleted; an issued invoice is cancelled so its number stays accounted for. */
    public function destroy(Request $request, Invoice $invoice, InvoiceFolders $folders, DirectoryTrash $trash): Response
    {
        $this->authorize('delete', $invoice);
        abort_if($invoice->status !== InvoiceStatus::Draft, Response::HTTP_CONFLICT, 'Only drafts can be deleted. Cancel an issued invoice instead.');
        // Requirement 11.6: the attachments and their folder go to the Trash with the draft.
        if ($folder = $folders->find($invoice)) {
            $trash->trashFolder($folder, $request->user());
        }
        $invoice->delete();

        return response()->noContent();
    }

    /** Draft to Sent. Emails the client when an address is set (simulated outbox in demo use). */
    public function send(Invoice $invoice): InvoiceResource
    {
        $this->authorize('update', $invoice);
        abort_if($invoice->status !== InvoiceStatus::Draft, Response::HTTP_CONFLICT, 'Only drafts can be sent.');
        $invoice->update(['status' => InvoiceStatus::Sent, 'sent_at' => now()]);
        if ($invoice->client_email) {
            Mail::to($invoice->client_email)->queue(new InvoiceMail($invoice));
        }

        return new InvoiceResource($this->loadDetail($invoice));
    }

    public function cancel(Invoice $invoice): InvoiceResource
    {
        $this->authorize('update', $invoice);
        abort_if(! in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Sent], true) || $invoice->paid_sen > 0,
            Response::HTTP_CONFLICT, 'Only unpaid drafts and sent invoices can be cancelled. Remove the payments first.');
        $invoice->update(['status' => InvoiceStatus::Cancelled, 'cancelled_at' => now()]);

        return new InvoiceResource($this->loadDetail($invoice));
    }

    public function recordPayment(RecordPaymentRequest $request, Invoice $invoice): JsonResponse
    {
        DB::transaction(fn () => InvoicePayments::record(
            $invoice,
            (int) $request->validated('amount_sen'),
            $request->validated('paid_on'),
            PaymentMethod::from($request->validated('method')),
            $request->validated('reference'),
            $request->validated('notes'),
            $request->user()->id,
        ));

        return (new InvoiceResource($this->loadDetail($invoice->refresh())))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** Removing a payment also removes its ledger transaction, so cash and balance stay in step. */
    public function destroyPayment(Invoice $invoice, InvoicePayment $payment): InvoiceResource
    {
        $this->authorize('update', $invoice);
        abort_if($payment->invoice_id !== $invoice->id, Response::HTTP_NOT_FOUND);
        InvoicePayments::remove($invoice, $payment);

        return new InvoiceResource($this->loadDetail($invoice->refresh()));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function writeItems(Invoice $invoice, array $items, int $discountSen): void
    {
        $lines = array_map(fn (array $i) => [
            'description' => trim((string) $i['description']),
            'quantity' => $i['quantity'],
            'unit_price_sen' => (int) $i['unit_price_sen'],
            'tax_rate' => $i['tax_rate'] ?? 0,
        ], array_values($items));
        $totals = InvoiceTotals::compute($lines, $discountSen);

        if ($totals['total_sen'] < $invoice->paid_sen) {
            throw ValidationException::withMessages(['items' => 'The new total is less than what has already been paid.']);
        }

        $invoice->items()->delete();
        foreach ($lines as $position => $line) {
            $invoice->items()->create($line + $totals['lines'][$position] + ['position' => $position]);
        }
        $invoice->forceFill([
            'subtotal_sen' => $totals['subtotal_sen'],
            'discount_sen' => $totals['discount_sen'],
            'tax_sen' => $totals['tax_sen'],
            'total_sen' => $totals['total_sen'],
        ])->save();
        $invoice->unsetRelation('items');
    }

    private function loadDetail(Invoice $invoice): Invoice
    {
        return $invoice->load(['items', 'payments', 'project:id,name', 'creator:id,name', 'paymentLinks'])->loadCount('documents');
    }
}
