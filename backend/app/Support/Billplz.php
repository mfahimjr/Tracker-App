<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\PaymentLink;
use App\Models\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Billplz payment links (master prompt section 13). An invoice is marked paid only by a
 * verified, signed callback, processed once per event; never by the customer's browser
 * returning to the site. "simulator" mode needs no account and is labelled as such.
 */
class Billplz
{
    public function mode(): string
    {
        $mode = (string) config('services.billplz.mode');

        return in_array($mode, ['sandbox', 'live'], true) ? $mode : 'simulator';
    }

    public function isConfigured(): bool
    {
        return $this->mode() === 'simulator'
            || (config('services.billplz.api_key') && config('services.billplz.collection_id') && config('services.billplz.x_signature_key'));
    }

    /** Creates a bill for the invoice balance. Earlier pending links for the invoice expire. */
    public function createLink(Invoice $invoice, ?int $userId): PaymentLink
    {
        if (! in_array($invoice->status->value, ['Sent', 'Partially paid'], true) || $invoice->balanceSen() <= 0) {
            abort(Response::HTTP_CONFLICT, 'Payment links are for sent invoices with a balance.');
        }
        if (! $this->isConfigured()) {
            throw ValidationException::withMessages(['billplz' => "Billplz {$this->mode()} mode needs BILLPLZ_API_KEY, BILLPLZ_COLLECTION_ID and BILLPLZ_X_SIGNATURE_KEY."]);
        }

        $amount = $invoice->balanceSen();
        [$billId, $url] = $this->mode() === 'simulator'
            ? $this->simulatedBill()
            : $this->remoteBill($invoice, $amount);

        return DB::transaction(function () use ($invoice, $amount, $billId, $url, $userId) {
            PaymentLink::query()->where('invoice_id', $invoice->id)->where('status', 'pending')->update(['status' => 'expired']);

            return PaymentLink::create([
                'invoice_id' => $invoice->id,
                'provider' => 'billplz',
                'mode' => $this->mode(),
                'bill_id' => $billId,
                'url' => $url,
                'amount_sen' => $amount,
                'status' => 'pending',
                'created_by' => $userId,
            ]);
        });
    }

    /** @return array{0: string, 1: string} */
    private function simulatedBill(): array
    {
        $billId = 'sim_'.Str::lower(Str::random(16));

        return [$billId, config('app.frontend_url').'/pay/simulator/'.$billId];
    }

    /** @return array{0: string, 1: string} */
    private function remoteBill(Invoice $invoice, int $amount): array
    {
        $response = $this->http()->asForm()->post('/bills', [
            'collection_id' => config('services.billplz.collection_id'),
            'email' => $invoice->client_email ?: 'accounts@example.com',
            'name' => Str::limit($invoice->client_name, 250, ''),
            'amount' => $amount,
            'description' => "Invoice {$invoice->number}",
            'callback_url' => rtrim((string) config('app.url'), '/').'/api/webhooks/billplz',
            'redirect_url' => config('app.frontend_url').'/pay/return',
            'reference_1_label' => 'Invoice',
            'reference_1' => $invoice->number,
        ]);
        if ($response->failed()) {
            throw ValidationException::withMessages(['billplz' => 'Billplz refused the bill: '.($response->json('error.message') ?? $response->status())]);
        }

        return [(string) $response->json('id'), (string) $response->json('url')];
    }

    private function http(): PendingRequest
    {
        $base = $this->mode() === 'live' ? config('services.billplz.live_url') : config('services.billplz.sandbox_url');

        return Http::baseUrl((string) $base)
            ->timeout((int) config('services.billplz.timeout'))
            ->withBasicAuth((string) config('services.billplz.api_key'), '');
    }

    /** The key that signs callbacks: the account's X Signature key, or a local key for the simulator. */
    public function signatureKey(): string
    {
        return $this->mode() === 'simulator'
            ? hash_hmac('sha256', 'billplz-simulator', (string) config('app.key'))
            : (string) config('services.billplz.x_signature_key');
    }

    /**
     * Billplz X Signature: every field except x_signature, as key+value, sorted, joined with "|",
     * then HMAC-SHA256 with the X Signature key.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function sign(array $payload, string $key): string
    {
        unset($payload['x_signature']);
        $parts = [];
        foreach ($payload as $field => $value) {
            $parts[] = $field.(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
        }
        sort($parts, SORT_STRING);

        return hash_hmac('sha256', implode('|', $parts), $key);
    }

    /**
     * Process a callback once. Returns the outcome recorded for the event.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleCallback(array $payload): string
    {
        $billId = (string) ($payload['id'] ?? '');
        $valid = $billId !== '' && is_string($payload['x_signature'] ?? null)
            && hash_equals(self::sign($payload, $this->signatureKey()), $payload['x_signature']);
        $eventId = $billId.':'.($payload['state'] ?? '').':'.($payload['paid_at'] ?? '');

        // An unsigned or forged callback is logged but never claims the event id, so it cannot
        // block the genuine callback that follows.
        if (! $valid) {
            Log::warning('Billplz callback rejected: bad signature', ['bill_id' => $billId]);

            return 'rejected';
        }

        try {
            $event = WebhookEvent::create([
                'provider' => 'billplz',
                'event_id' => Str::limit($eventId, 128, ''),
                'payload' => array_diff_key($payload, ['x_signature' => true]),
                'signature_valid' => $valid,
            ]);
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        $outcome = $this->apply($payload);
        $event->update(['outcome' => $outcome, 'processed_at' => now()]);

        return $outcome;
    }

    /** @param array<string, mixed> $payload */
    private function apply(array $payload): string
    {
        $paid = filter_var($payload['paid'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (! $paid) {
            return 'not_paid';
        }

        return DB::transaction(function () use ($payload) {
            $link = PaymentLink::query()->where('bill_id', (string) $payload['id'])->lockForUpdate()->first();
            if ($link === null) {
                return 'unknown_bill';
            }
            if ($link->status === 'paid') {
                return 'already_paid';
            }
            $invoice = $link->invoice;
            $amount = (int) ($payload['paid_amount'] ?? $payload['amount'] ?? $link->amount_sen);
            // A link paid after the balance was settled some other way needs a person to look at it.
            if (! in_array($invoice->status->value, ['Sent', 'Partially paid'], true) || $amount > $invoice->balanceSen()) {
                $link->update(['status' => 'paid', 'paid_at' => now()]);

                return 'needs_review';
            }
            $paidOn = isset($payload['paid_at'])
                ? CarbonImmutable::parse((string) $payload['paid_at'])->setTimezone(config('app.display_timezone'))->toDateString()
                : Invoice::todayLocal();
            $payment = InvoicePayments::record($invoice, $amount, min($paidOn, Invoice::todayLocal()), PaymentMethod::Billplz, $link->bill_id, 'Paid online through Billplz ('.$link->mode.')', null);
            $link->update(['status' => 'paid', 'paid_at' => now(), 'invoice_payment_id' => $payment->id]);

            return 'recorded';
        });
    }

    /**
     * Status check for sandbox and live bills: asks Billplz and applies a paid state through the
     * same once-only path as callbacks. Simulator links only change through the simulator.
     */
    public function refresh(PaymentLink $link): PaymentLink
    {
        if ($link->mode === 'simulator' || $link->status !== 'pending') {
            return $link;
        }
        $bill = $this->http()->get('/bills/'.$link->bill_id)->throw()->json();
        if (($bill['paid'] ?? false) === true) {
            $payload = [
                'id' => $link->bill_id,
                'paid' => 'true',
                'state' => 'paid',
                'amount' => (string) ($bill['amount'] ?? $link->amount_sen),
                'paid_amount' => (string) ($bill['paid_amount'] ?? $link->amount_sen),
                'paid_at' => (string) ($bill['paid_at'] ?? now()->toIso8601String()),
            ];
            $payload['x_signature'] = self::sign($payload, $this->signatureKey());
            $this->handleCallback($payload);
        }

        return $link->refresh();
    }

    /** The simulator's "Pay now": a callback signed exactly as Billplz would sign it. */
    public function simulatePayment(PaymentLink $link): string
    {
        $payload = [
            'id' => $link->bill_id,
            'collection_id' => 'simulator',
            'paid' => 'true',
            'state' => 'paid',
            'amount' => (string) $link->amount_sen,
            'paid_amount' => (string) $link->amount_sen,
            'paid_at' => now()->toIso8601String(),
            'url' => $link->url,
        ];
        $payload['x_signature'] = self::sign($payload, $this->signatureKey());

        return $this->handleCallback($payload);
    }
}
