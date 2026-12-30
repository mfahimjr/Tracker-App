<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Http\Requests\StoreSubscriptionRequest;
use App\Http\Resources\SubscriptionResource;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\SubscriptionRenewal;
use App\Models\Transaction;
use App\Support\ExchangeRates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Software subscriptions (master prompt section 14): original currency and its MYR value at the
 * latest BNM or demo rate, renewals that post an expense to the ledger, and spend summaries.
 */
class SubscriptionController extends Controller
{
    private const WITH = ['owner:id,name', 'project:id,name'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Subscription::class);
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(SubscriptionStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $query = Subscription::query()->with(self::WITH)
            ->when($data['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s));
        $term = trim((string) ($data['search'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
            $query->where(fn (Builder $q) => $q->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(COALESCE(vendor, '')) LIKE ? ESCAPE '!'", [$like]));
        }

        return SubscriptionResource::collection(
            $query->orderByRaw("CASE status WHEN 'Active' THEN 0 WHEN 'Paused' THEN 1 ELSE 2 END")->orderBy('next_billing_date')->orderBy('id')->get()
        );
    }

    public function show(Subscription $subscription): SubscriptionResource
    {
        $this->authorize('view', $subscription);

        return new SubscriptionResource($subscription->load([...self::WITH, 'renewals']));
    }

    public function store(StoreSubscriptionRequest $request, ExchangeRates $rates): JsonResponse
    {
        $subscription = new Subscription($request->validated() + [
            'status' => SubscriptionStatus::Active,
            'created_by' => $request->user()->id,
        ]);
        $this->convert($subscription, $rates);
        $subscription->save();

        return (new SubscriptionResource($subscription->load(self::WITH)))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(StoreSubscriptionRequest $request, Subscription $subscription, ExchangeRates $rates): SubscriptionResource
    {
        $this->authorize('update', $subscription);
        abort_if($subscription->status === SubscriptionStatus::Cancelled, Response::HTTP_CONFLICT, 'A cancelled subscription cannot be edited.');
        $subscription->fill($request->validated());
        if ($subscription->isDirty(['currency', 'amount_minor'])) {
            $this->convert($subscription, $rates);
        }
        $subscription->save();

        return new SubscriptionResource($subscription->load(self::WITH));
    }

    public function destroy(Subscription $subscription): Response
    {
        $this->authorize('delete', $subscription);
        abort_if($subscription->renewals()->exists(), Response::HTTP_CONFLICT, 'This subscription has renewals on record. Cancel it instead.');
        $subscription->delete();

        return response()->noContent();
    }

    public function cancel(Subscription $subscription): SubscriptionResource
    {
        $this->authorize('update', $subscription);
        $subscription->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_on' => Invoice::todayLocal()]);

        return new SubscriptionResource($subscription->load(self::WITH));
    }

    /**
     * Records the charge due on the next billing date at the latest rate, adds an Expense
     * transaction, and moves the next billing date on by one cycle.
     */
    public function renew(Request $request, Subscription $subscription, ExchangeRates $rates): SubscriptionResource
    {
        $this->authorize('update', $subscription);
        abort_if($subscription->status !== SubscriptionStatus::Active, Response::HTTP_CONFLICT, 'Only active subscriptions renew.');

        DB::transaction(function () use ($request, $subscription, $rates) {
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            $billedOn = $subscription->next_billing_date->toDateString();
            abort_if($billedOn > CarbonImmutable::parse(Invoice::todayLocal())->addDays(7)->toDateString(), Response::HTTP_CONFLICT,
                'This renewal is not due yet. Renewals can be recorded up to 7 days early.');
            $rate = $rates->latest($subscription->currency);
            $myr = ExchangeRates::toSen($subscription->amount_minor, $rate['rate']);

            $transaction = Transaction::create([
                'date' => min($billedOn, Invoice::todayLocal()),
                'type' => TransactionType::Expense,
                'category' => 'Software',
                'description' => "{$subscription->name} renewal",
                'counterparty' => $subscription->vendor,
                'reference' => $subscription->currency === 'MYR' ? null : sprintf('%s %s at %s (%s)', $subscription->currency, number_format($subscription->amount_minor / 100, 2), $rate['rate'], $rate['source']),
                'project_id' => $subscription->project_id,
                'amount_sen' => $myr,
                'payment_method' => $subscription->payment_method,
                'status' => TransactionStatus::Completed,
                'created_by' => $request->user()->id,
            ]);
            SubscriptionRenewal::create([
                'subscription_id' => $subscription->id,
                'billed_on' => $billedOn,
                'currency' => $subscription->currency,
                'amount_minor' => $subscription->amount_minor,
                'exchange_rate' => $rate['rate'],
                'myr_amount_sen' => $myr,
                'transaction_id' => $transaction->id,
                'recorded_by' => $request->user()->id,
            ]);
            $subscription->update(['next_billing_date' => $subscription->next_billing_date->addMonthsNoOverflow($subscription->cycle->months())]);
        });

        return new SubscriptionResource($subscription->refresh()->load([...self::WITH, 'renewals']));
    }

    /** Monthly and yearly MYR cost of active subscriptions, renewals in the next 30 days, spend by vendor and department. */
    public function summary(): JsonResponse
    {
        $this->authorize('viewAny', Subscription::class);
        $today = CarbonImmutable::parse(Invoice::todayLocal());
        $active = Subscription::query()->where('status', SubscriptionStatus::Active->value)->get();
        $monthly = $active->sum(fn (Subscription $s) => $s->monthlyMyrSen());
        $group = fn (string $key) => $active->groupBy(fn (Subscription $s) => $s->{$key} ?: 'Unassigned')
            ->map(fn ($rows, $label) => ['label' => $label, 'monthly_myr_sen' => $rows->sum(fn (Subscription $s) => $s->monthlyMyrSen())])
            ->sortByDesc('monthly_myr_sen')->values();

        return response()->json(['data' => [
            'active_count' => $active->count(),
            'monthly_myr_sen' => $monthly,
            'yearly_myr_sen' => $monthly * 12,
            'upcoming' => $active->filter(fn (Subscription $s) => $s->next_billing_date->toDateString() <= $today->addDays(30)->toDateString())
                ->sortBy('next_billing_date')->values()
                ->map(fn (Subscription $s) => ['id' => $s->id, 'name' => $s->name, 'next_billing_date' => $s->next_billing_date->toDateString(), 'myr_amount_sen' => $s->myr_amount_sen]),
            'by_vendor' => $group('vendor'),
            'by_department' => $group('department'),
            'renewal_spend_myr_sen' => (int) SubscriptionRenewal::query()->whereDate('billed_on', '>=', $today->startOfYear()->toDateString())->sum('myr_amount_sen'),
        ]]);
    }

    private function convert(Subscription $subscription, ExchangeRates $rates): void
    {
        $rate = $rates->latest($subscription->currency);
        $subscription->forceFill([
            'exchange_rate' => $rate['rate'],
            'rate_date' => $rate['date'],
            'rate_source' => $rate['source'],
            'myr_amount_sen' => ExchangeRates::toSen($subscription->amount_minor, $rate['rate']),
        ]);
    }
}
