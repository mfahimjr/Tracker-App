<?php

namespace App\Support\Gmail;

use App\Models\GmailConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google OAuth 2.0 authorisation code flow with PKCE (tracker-2-phase4-integrations, requirements 6.3 to 6.7).
 * The `state` and code verifier live in the user's session and expire after 10 minutes. Codes and tokens are
 * never logged or returned to the client.
 */
class GmailOAuth
{
    public const SCOPES = ['openid', 'email', 'https://www.googleapis.com/auth/gmail.send'];

    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    private const SESSION_KEY = 'gmail_oauth';

    public function authorisationUrl(Request $request): string
    {
        $state = Str::random(48);
        $verifier = Str::random(96);
        $request->session()->put(self::SESSION_KEY, ['state' => $state, 'verifier' => $verifier, 'expires' => now()->addMinutes(10)->timestamp]);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => config('services.gmail.client_id'),
            'redirect_uri' => config('services.gmail.redirect'),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * The code verifier when `state` matches the one stored for this session and has not expired (Property 7).
     * The stored value is used once either way.
     */
    public function verifierFor(Request $request, ?string $state): ?string
    {
        $stored = $request->session()->pull(self::SESSION_KEY);
        if (! is_array($stored) || ! is_string($state) || $state === '' || ($stored['expires'] ?? 0) < now()->timestamp) {
            return null;
        }

        return hash_equals((string) $stored['state'], $state) ? (string) $stored['verifier'] : null;
    }

    /**
     * @return array{access_token: string, refresh_token: ?string, expires_in: int, scope: string, email: ?string}
     *
     * @throws GmailFailed
     */
    public function exchange(string $code, string $verifier): array
    {
        $tokens = $this->token([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'code_verifier' => $verifier,
            'redirect_uri' => config('services.gmail.redirect'),
        ]);
        try {
            $info = Http::timeout((int) config('services.gmail.timeout'))->withToken($tokens['access_token'])->acceptJson()->get(self::USERINFO_URL);
        } catch (ConnectionException) {
            throw new GmailFailed('unreachable', true);
        }

        return $tokens + ['email' => $info->successful() ? ($info->json('email') ?: null) : null];
    }

    /**
     * A fresh access token for the connection, saving it; marks the grant revoked on invalid_grant.
     *
     * @throws GmailFailed
     */
    public function refresh(GmailConnection $connection): string
    {
        if (blank($connection->refresh_token)) {
            throw new GmailFailed('invalid_grant', false, true);
        }
        $tokens = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $connection->refresh_token]);
        $connection->forceFill(['access_token' => $tokens['access_token'], 'expires_at' => now()->addSeconds($tokens['expires_in'])])->save();

        return $tokens['access_token'];
    }

    /** Best effort (requirement 6.6): the stored tokens are deleted whatever Google answers. */
    public function revoke(GmailConnection $connection): bool
    {
        $token = $connection->refresh_token ?: $connection->access_token;
        if (blank($token)) {
            return false;
        }
        try {
            return Http::timeout((int) config('services.gmail.timeout'))->asForm()->post(self::REVOKE_URL, ['token' => $token])->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    /**
     * @param  array<string, string>  $form
     * @return array{access_token: string, refresh_token: ?string, expires_in: int, scope: string}
     */
    private function token(array $form): array
    {
        try {
            $response = Http::timeout((int) config('services.gmail.timeout'))->asForm()->acceptJson()->post(self::TOKEN_URL, $form + [
                'client_id' => config('services.gmail.client_id'),
                'client_secret' => config('services.gmail.client_secret'),
            ]);
        } catch (ConnectionException) {
            throw new GmailFailed('unreachable', true);
        }
        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw $this->failure($response);
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'refresh_token' => $response->json('refresh_token'),
            'expires_in' => (int) ($response->json('expires_in') ?? 3600),
            'scope' => (string) ($response->json('scope') ?? ''),
        ];
    }

    private function failure(Response $response): GmailFailed
    {
        $error = (string) ($response->json('error') ?? 'http_'.$response->status());

        return match (true) {
            $error === 'invalid_grant' || $response->status() === 401 => new GmailFailed('invalid_grant', false, true),
            $response->status() === 429 => new GmailFailed('rate_limited', true),
            $response->serverError() => new GmailFailed('server_error', true),
            default => new GmailFailed(mb_substr(preg_replace('/[^a-z0-9_]/i', '', $error) ?: 'error', 0, 40)),
        };
    }
}
