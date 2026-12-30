<?php

namespace App\Http\Controllers;

use App\Jobs\SendGmailMessage;
use App\Models\GmailConnection;
use App\Models\GmailMessage;
use App\Support\Gmail\GmailFailed;
use App\Support\Gmail\GmailManager;
use App\Support\Gmail\GmailOAuth;
use App\Support\IntegrationStatus;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * tracker-2-phase4-integrations, requirements 6 and 7. Each user connects their own Gmail with only the send
 * scope. Tokens never leave the server. In simulator mode nothing calls Google and a labelled demo account is
 * connected. System email (password resets, invitations, notifications, leave) never uses Gmail.
 */
class GmailController extends Controller
{
    public function status(Request $request, GmailManager $gmail): JsonResponse
    {
        $connection = GmailConnection::query()->where('user_id', $request->user()->id)->first();

        return response()->json(['data' => [
            'mode' => $gmail->status()['mode'],
            'connected' => $connection?->isActive() ?? false,
            'status' => $connection?->status,
            'email' => $connection?->google_email,
            'simulated' => $connection?->simulated ?? false,
            'limits' => ['daily' => (int) config('services.gmail.daily_limit'), 'per_minute' => (int) config('services.gmail.minute_limit')],
        ]]);
    }

    public function connect(Request $request, GmailManager $gmail, GmailOAuth $oauth): JsonResponse
    {
        $user = $request->user();
        if (! $gmail->live()) {
            GmailConnection::query()->updateOrCreate(['user_id' => $user->id], [
                'google_email' => 'demo-'.$user->id.'@gmail.simulator', 'access_token' => null, 'refresh_token' => null,
                'expires_at' => null, 'scopes' => implode(' ', GmailOAuth::SCOPES), 'status' => 'active', 'simulated' => true,
            ]);

            return response()->json(['data' => ['url' => null, 'connected' => true]]);
        }

        return response()->json(['data' => ['url' => $oauth->authorisationUrl($request), 'connected' => false]]);
    }

    /** Google sends the browser here. Errors go back to Settings with a generic message (requirement 6.4). */
    public function callback(Request $request, GmailManager $gmail, GmailOAuth $oauth): RedirectResponse
    {
        $back = fn (string $result) => redirect()->away(rtrim((string) config('app.frontend_url'), '/').'/settings?tab=email&gmail='.$result);
        $verifier = $oauth->verifierFor($request, $request->query('state'));
        if ($verifier === null || ! $gmail->live()) {
            return $back('error');
        }
        if ($request->query('error') || ! is_string($request->query('code'))) {
            return $back('denied');
        }

        try {
            $tokens = $oauth->exchange($request->query('code'), $verifier);
        } catch (GmailFailed $e) {
            IntegrationStatus::record('gmail', false, 'Connect failed: '.$e->errorCode);

            return $back('error');
        }
        if (! str_contains($tokens['scope'], 'gmail.send')) {
            return $back('scope');
        }

        GmailConnection::query()->updateOrCreate(['user_id' => $request->user()->id], [
            'google_email' => $tokens['email'], 'access_token' => $tokens['access_token'],
            // Google omits the refresh token when one was already issued; keep the stored one then.
            ...($tokens['refresh_token'] ? ['refresh_token' => $tokens['refresh_token']] : []),
            'expires_at' => now()->addSeconds($tokens['expires_in']), 'scopes' => $tokens['scope'], 'status' => 'active', 'simulated' => false,
        ]);
        IntegrationStatus::record('gmail', true);

        return $back('connected');
    }

    public function disconnect(Request $request, GmailManager $gmail, GmailOAuth $oauth): Response
    {
        $connection = GmailConnection::query()->where('user_id', $request->user()->id)->first();
        if ($connection !== null) {
            if (! $connection->simulated && $gmail->live()) {
                $oauth->revoke($connection);
            }
            $connection->delete();
        }

        return response()->noContent();
    }

    public function send(Request $request): JsonResponse
    {
        $noLineBreaks = function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && preg_match('/[\r\n]/', $value)) {
                $fail('Line breaks are not allowed here.');
            }
        };
        $data = $request->validate([
            'to' => ['required', 'array', 'min:1', 'max:10'],
            'to.*' => ['required', 'string', 'max:254', 'email:rfc', $noLineBreaks],
            'subject' => ['required', 'string', 'min:1', 'max:200', $noLineBreaks],
            'body' => ['required', 'string', 'max:20000'],
            'related_type' => ['nullable', Rule::in(['reminder', 'contact'])],
            'related_id' => ['nullable', 'integer', 'required_with:related_type'],
        ]);

        $connection = GmailConnection::query()->where('user_id', $request->user()->id)->first();
        if ($connection === null || ! $connection->isActive()) {
            return response()->json(['message' => $connection ? 'Reconnect Gmail in Settings to send email.' : 'Connect Gmail in Settings to send email.', 'code' => 'gmail_not_connected'], 409);
        }

        $message = GmailMessage::create([
            'user_id' => $request->user()->id,
            'recipients' => array_values(array_unique(array_map('trim', $data['to']))),
            'subject' => trim($data['subject']),
            'status' => 'queued',
            'related_type' => $data['related_type'] ?? null,
            'related_id' => $data['related_id'] ?? null,
            'simulated' => $connection->simulated,
        ]);
        SendGmailMessage::dispatch($message->id, $data['body']);

        return response()->json(['data' => $this->present($message->refresh(), false)], Response::HTTP_ACCEPTED);
    }

    /** Requirement 7.5: your own history; Managers see everyone's, with the sender. Bodies are never stored. */
    public function messages(Request $request): JsonResponse
    {
        $manager = $request->user()->hasAnyRole(['CEO', 'Admin']);
        $all = $manager && $request->boolean('all');
        $messages = GmailMessage::query()->with('user:id,name')
            ->when(! $all, fn ($q) => $q->where('user_id', $request->user()->id))
            ->orderByDesc('id')->paginate(25);

        return response()->json([
            'data' => collect($messages->items())->map(fn (GmailMessage $m) => $this->present($m, $all))->all(),
            'meta' => ['current_page' => $messages->currentPage(), 'last_page' => $messages->lastPage(), 'total' => $messages->total()],
        ]);
    }

    /** @return array<string, mixed> */
    private function present(GmailMessage $m, bool $withSender): array
    {
        $utc = fn ($t) => $t?->utc()->format('Y-m-d\TH:i:s\Z');

        return [
            'id' => $m->id,
            'to' => $m->recipients,
            'subject' => $m->subject,
            'status' => $m->status,
            'error_code' => $m->error_code,
            'simulated' => $m->simulated,
            'related_type' => $m->related_type,
            'related_id' => $m->related_id,
            'sent_at' => $utc($m->sent_at),
            'created_at' => $utc($m->created_at),
            'sender' => $withSender && $m->user ? ['id' => $m->user->id, 'name' => $m->user->name] : null,
        ];
    }
}
