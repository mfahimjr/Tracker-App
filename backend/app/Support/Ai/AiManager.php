<?php

namespace App\Support\Ai;

use App\Models\AiUsage;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resolves the provider from configuration and runs every AI request through one gate: the on/off switch,
 * the company daily limit, timing and a usage row (tracker-2-phase4-ai, requirements 1.2, 1.3, 1.7, 1.8, 9.3).
 */
class AiManager
{
    private ?AiProvider $resolved = null;

    public function __construct(private readonly DemoAiProvider $demo) {}

    /**
     * @return array{mode: string, configured: bool, reason: ?string, provider: string}
     */
    public function status(): array
    {
        $wanted = config('ai.mode') === 'live';
        $provider = (string) config('ai.provider');
        $reason = null;
        if ($wanted && $provider !== 'anthropic') {
            $reason = "AI_PROVIDER \"{$provider}\" is not supported. Running in demo mode.";
        } elseif ($wanted && blank(config('ai.api_key'))) {
            $reason = 'AI_MODE is live but AI_API_KEY is not set. Running in demo mode.';
        }
        $live = $wanted && $reason === null;

        return ['mode' => $live ? 'live' : 'demo', 'configured' => $live, 'reason' => $reason, 'provider' => $live ? $provider : 'demo'];
    }

    public function provider(): AiProvider
    {
        return $this->resolved ??= $this->status()['mode'] === 'live' ? app(AnthropicAiProvider::class) : $this->demo;
    }

    /** Lets tests swap in a scripted provider. */
    public function use(AiProvider $provider): void
    {
        $this->resolved = $provider;
    }

    public function enabled(): bool
    {
        return (bool) Setting::read('ai.enabled', true);
    }

    public function includeFinance(): bool
    {
        return (bool) Setting::read('ai.include_finance', false);
    }

    /**
     * Runs one provider request and records it. Only ids, counts, time and outcome are kept.
     *
     * @param  callable(AiProvider): AiResult  $request
     *
     * @throws AiUnavailable
     */
    public function call(?User $user, string $feature, callable $request): AiResult
    {
        $this->guardDailyLimit();
        $provider = $this->provider();
        $started = hrtime(true);
        $outcome = 'ok';
        $result = null;
        try {
            return $result = $request($provider);
        } catch (AiUnavailable $e) {
            $outcome = $e->status === 429 ? 'limited' : 'unavailable';
            throw $e;
        } catch (Throwable $e) {
            $outcome = 'error';
            throw $e;
        } finally {
            $ms = (int) ((hrtime(true) - $started) / 1_000_000);
            AiUsage::create([
                'user_id' => $user?->id,
                'feature' => $feature,
                'mode' => $provider->mode(),
                'tokens_in' => $result?->tokensIn ?? 0,
                'tokens_out' => $result?->tokensOut ?? 0,
                'duration_ms' => $ms,
                'outcome' => $outcome,
            ]);
            Log::info('ai request', ['user_id' => $user?->id, 'feature' => $feature, 'mode' => $provider->mode(),
                'tokens_in' => $result?->tokensIn ?? 0, 'tokens_out' => $result?->tokensOut ?? 0, 'duration_ms' => $ms, 'outcome' => $outcome]);
        }
    }

    /** Requirement 1.8: the company-wide daily cap, counted per Malaysian calendar day. */
    private function guardDailyLimit(): void
    {
        $now = CarbonImmutable::now(config('app.display_timezone'));
        $key = 'ai:daily:'.$now->toDateString();
        $count = (int) Cache::get($key, 0);
        if ($count >= (int) config('ai.daily_limit')) {
            $retry = (int) $now->diffInSeconds($now->endOfDay(), true) + 1;
            throw new AiUnavailable('The daily AI limit for the company has been reached. Try again tomorrow.', 429, $retry);
        }
        Cache::put($key, $count + 1, $now->endOfDay());
    }
}
