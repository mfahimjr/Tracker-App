<?php

namespace App\Support\Gmail;

use App\Models\GmailConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Live sending through the Gmail API `users.messages.send` (tracker-2-phase4-integrations, requirements 7.2
 * and 7.3). The message is built by Symfony Mime, which encodes non-ASCII subjects and bodies, and sent as
 * base64url. The access token is refreshed when it is about to expire, and once more after a 401.
 */
class GoogleGmailSender implements GmailSender
{
    private const SEND_URL = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    public function __construct(private readonly GmailOAuth $oauth) {}

    public function send(GmailConnection $connection, array $to, string $subject, string $body): string
    {
        $raw = rtrim(strtr(base64_encode(self::mime((string) $connection->google_email, $to, $subject, $body)), '+/', '-_'), '=');

        $token = $connection->expires_at === null || $connection->expires_at->lessThan(now()->addMinute()) || blank($connection->access_token)
            ? $this->oauth->refresh($connection)
            : (string) $connection->access_token;

        $response = $this->post($token, $raw);
        if ($response->status() === 401) {
            $response = $this->post($this->oauth->refresh($connection), $raw);
        }
        if ($response->successful() && is_string($response->json('id'))) {
            return $response->json('id');
        }

        throw match (true) {
            $response->status() === 401 => new GmailFailed('invalid_grant', false, true),
            $response->status() === 429 => new GmailFailed('rate_limited', true),
            $response->serverError() => new GmailFailed('server_error', true),
            $response->status() === 403 => new GmailFailed('forbidden'),
            default => new GmailFailed('http_'.$response->status()),
        };
    }

    /**
     * RFC 5322 message with exactly From, To, Subject and the MIME headers. Header values with CR or LF are
     * rejected before this point (requirement 7.2).
     *
     * @param  list<string>  $to
     */
    public static function mime(string $from, array $to, string $subject, string $body): string
    {
        $email = (new Email)
            ->from(new Address($from))
            ->to(...array_map(fn (string $a) => new Address($a), $to))
            ->subject($subject)
            ->text($body);

        return $email->toString();
    }

    private function post(string $token, string $raw): Response
    {
        try {
            return Http::timeout((int) config('services.gmail.timeout'))->withToken($token)->acceptJson()->post(self::SEND_URL, ['raw' => $raw]);
        } catch (ConnectionException) {
            throw new GmailFailed('unreachable', true);
        }
    }
}
