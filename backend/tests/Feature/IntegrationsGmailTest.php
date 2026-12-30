<?php

namespace Tests\Feature;

use App\Models\GmailConnection;
use App\Models\GmailMessage;
use App\Models\User;
use App\Support\Gmail\GoogleGmailSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

// tracker-2-phase4-integrations, requirements 6, 7 and 8.3.
class IntegrationsGmailTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    private function live(): void
    {
        config([
            'services.gmail.mode' => 'live', 'services.gmail.client_id' => 'client-123', 'services.gmail.client_secret' => 'shh-secret',
            'services.gmail.redirect' => 'http://localhost:8000/api/v1/gmail/callback',
        ]);
    }

    private function connectLive(User $user, string $access = 'ya29.ACCESS', ?string $expires = '+1 hour'): GmailConnection
    {
        return GmailConnection::create([
            'user_id' => $user->id, 'google_email' => 'aina@gmail.com', 'access_token' => $access, 'refresh_token' => '1//REFRESH',
            'expires_at' => $expires ? now()->modify($expires) : null, 'scopes' => 'openid email https://www.googleapis.com/auth/gmail.send', 'status' => 'active',
        ]);
    }

    private function send(User $user, array $body = [])
    {
        return $this->actingAs($user)->postJson('/api/v1/gmail/send', $body + ['to' => ['client@example.com'], 'subject' => 'Hello', 'body' => 'Body text']);
    }

    public function test_simulator_connects_a_demo_account_and_logs_sends_without_the_body(): void
    {
        Http::preventStrayRequests();
        $log = tempnam(sys_get_temp_dir(), 'maillog');
        config(['logging.channels.mail.path' => $log]);
        $user = $this->userWithRole('Staff');

        $this->send($user)->assertStatus(409)->assertJsonPath('code', 'gmail_not_connected');
        $this->actingAs($user)->postJson('/api/v1/gmail/connect')->assertOk()->assertJsonPath('data.connected', true)->assertJsonPath('data.url', null);
        $this->actingAs($user)->getJson('/api/v1/gmail/status')->assertJsonPath('data.mode', 'simulator')->assertJsonPath('data.simulated', true);

        $this->send($user, ['body' => 'TOP SECRET BODY'])->assertAccepted()->assertJsonPath('data.simulated', true);

        $message = GmailMessage::sole();
        $this->assertSame('sent', $message->status);
        $this->assertStringStartsWith('sim-', $message->google_message_id);
        $this->assertFalse(Schema::hasColumn('gmail_messages', 'body'));
        $written = (string) file_get_contents($log);
        @unlink($log);
        $this->assertStringContainsString('Simulated Gmail send', $written);
        $this->assertStringContainsString('client@example.com', $written);
        $this->assertStringNotContainsString('TOP SECRET BODY', $written);
    }

    /**
     * Feature: tracker-2-phase4-integrations, Property 7: OAuth state binding
     *
     * Validates: Requirements 6.3, 6.4, 6.5, 8.3
     */
    public function test_connect_uses_pkce_and_the_callback_exchanges_only_for_the_stored_state(): void
    {
        $this->live();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.NEW', 'refresh_token' => '1//NEWREFRESH', 'expires_in' => 3599, 'scope' => 'openid email https://www.googleapis.com/auth/gmail.send']),
            'openidconnect.googleapis.com/*' => Http::response(['email' => 'aina@gmail.com']),
        ]);
        Log::spy();
        $user = $this->userWithRole('Staff');

        $response = $this->actingAs($user)->postJson('/api/v1/gmail/connect')->assertOk();
        parse_str((string) parse_url($response->json('data.url'), PHP_URL_QUERY), $q);
        $this->assertSame(['S256', 'offline', 'openid email https://www.googleapis.com/auth/gmail.send'], [$q['code_challenge_method'], $q['access_type'], $q['scope']]);
        $stored = session('gmail_oauth');
        $this->assertSame($stored['state'], $q['state']);
        $this->assertSame(rtrim(strtr(base64_encode(hash('sha256', $stored['verifier'], true)), '+/', '-_'), '='), $q['code_challenge']);

        $cases = [
            'missing' => [null, $stored],
            'wrong' => ['not-the-state', $stored],
            'expired' => [$stored['state'], ['expires' => now()->subMinute()->timestamp] + $stored],
            'no session' => [$stored['state'], null],
        ];
        foreach ($cases as $name => [$state, $session]) {
            $this->actingAs($user)->withSession(['gmail_oauth' => $session])
                ->get('/api/v1/gmail/callback?'.http_build_query(array_filter(['state' => $state, 'code' => '4/CODE'])))
                ->assertRedirect('http://localhost:5173/settings?tab=email&gmail=error');
        }
        Http::assertNothingSent();

        $this->actingAs($user)->withSession(['gmail_oauth' => $stored])->get('/api/v1/gmail/callback?state='.$stored['state'].'&code=4/CODE')
            ->assertRedirect('http://localhost:5173/settings?tab=email&gmail=connected');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/token') && $r['code_verifier'] === $stored['verifier'] && $r['code'] === '4/CODE');

        $row = DB::table('gmail_connections')->first();
        $this->assertNotSame('ya29.NEW', $row->access_token);
        $this->assertSame('ya29.NEW', GmailConnection::sole()->access_token);
        $status = $this->actingAs($user)->getJson('/api/v1/gmail/status')->assertJsonPath('data.email', 'aina@gmail.com')->getContent();
        foreach (['ya29.NEW', '1//NEWREFRESH', 'shh-secret', '4/CODE'] as $secret) {
            $this->assertStringNotContainsString($secret, $status);
        }
        Log::shouldNotHaveReceived('info', fn (...$args) => str_contains(json_encode($args), '4/CODE'));
    }

    public function test_callback_needs_a_session(): void
    {
        $this->live();
        $this->getJson('/api/v1/gmail/callback?state=x&code=y')->assertUnauthorized();
    }

    /**
     * Feature: tracker-2-phase4-integrations, Property 8: Email headers are injection free
     *
     * Validates: Requirements 7.2
     */
    public function test_header_injection_is_rejected_and_accepted_messages_have_only_the_intended_headers(): void
    {
        // Rejected sends count toward the per-minute limit, which is not under test here.
        $this->withoutMiddleware(ThrottleRequests::class);
        $user = $this->userWithRole('Staff');
        $this->actingAs($user)->postJson('/api/v1/gmail/connect');
        mt_srand(20261230);
        for ($i = 0; $i < 40; $i++) {
            $evil = ['x'.mt_rand(), "\r\nBcc: victim@example.com", "\nX-Injected: 1", "a\rb"][mt_rand(1, 3)];
            $field = mt_rand(0, 1) ? 'subject' : 'to';
            $body = $field === 'subject' ? ['subject' => 'Hi'.$evil] : ['to' => ['a@example.com'.$evil]];
            $this->send($user, $body)->assertUnprocessable();
        }
        $this->assertSame(0, GmailMessage::count());

        $mime = GoogleGmailSender::mime('aina@gmail.com', ['b@example.com', 'c@example.com'], 'Laporan bulanan: ringkasan ✓', "Salam,\nIni laporan.");
        [$head] = explode("\r\n\r\n", $mime, 2);
        $names = array_map(fn ($l) => strtolower(strtok($l, ':')), array_filter(explode("\r\n", preg_replace("/\r\n[ \t]+/", ' ', $head))));
        $this->assertEqualsCanonicalizing(['from', 'to', 'subject', 'message-id', 'mime-version', 'date', 'content-type', 'content-transfer-encoding'], $names);
        $this->assertStringContainsString('=?utf-8?', strtolower($head));
    }

    /**
     * Feature: tracker-2-phase4-integrations, Property 9: Gmail send limits and ownership
     *
     * Validates: Requirements 7.3, 7.4, 7.5
     */
    public function test_limits_and_history_ownership(): void
    {
        $user = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        foreach ([$user, $other] as $u) {
            $this->actingAs($u)->postJson('/api/v1/gmail/connect');
        }

        for ($i = 0; $i < 10; $i++) {
            $this->send($user, ['subject' => "Note {$i}"])->assertAccepted();
        }
        $this->send($user)->assertStatus(429);
        $this->send($other, ['subject' => 'Theirs'])->assertAccepted();

        $this->assertSame(10, count($this->actingAs($user)->getJson('/api/v1/gmail/messages')->json('data')));
        $this->assertSame(['Theirs'], array_column($this->actingAs($other)->getJson('/api/v1/gmail/messages')->json('data'), 'subject'));
        $this->assertSame(1, count($this->actingAs($other)->getJson('/api/v1/gmail/messages?all=1')->json('data')));
        $all = $this->actingAs($admin)->getJson('/api/v1/gmail/messages?all=1')->json('data');
        $this->assertCount(11, $all);
        $this->assertNotNull($all[0]['sender']);
        $this->assertArrayNotHasKey('body', $all[0]);
    }

    public function test_live_send_refreshes_tokens_and_a_revoked_grant_asks_to_reconnect_once(): void
    {
        $this->live();
        $user = $this->userWithRole('Staff');
        $this->connectLive($user, 'ya29.OLD', '+10 seconds');
        $revoked = false;
        Http::fake([
            'oauth2.googleapis.com/token' => function () use (&$revoked) {
                return $revoked ? Http::response(['error' => 'invalid_grant'], 400) : Http::response(['access_token' => 'ya29.FRESH', 'expires_in' => 3599]);
            },
            'gmail.googleapis.com/*' => function () use (&$revoked) {
                return $revoked ? Http::response([], 401) : Http::response(['id' => '18c2f0a1b2']);
            },
        ]);

        $this->send($user, ['subject' => 'Résumé ✓'])->assertAccepted();

        $this->assertSame(['sent', '18c2f0a1b2'], [GmailMessage::sole()->status, GmailMessage::sole()->google_message_id]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'messages/send') && $r->header('Authorization')[0] === 'Bearer ya29.FRESH' && ! str_contains($r['raw'], '+'));

        $revoked = true;
        GmailConnection::sole()->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->send($user)->assertAccepted();
        $this->assertSame('needs_reconnect', GmailConnection::sole()->status);
        $this->assertSame('failed', GmailMessage::latest('id')->first()->status);
        $this->assertSame(1, $user->notifications()->where('type', 'gmail_reconnect')->count());
        $this->send($user)->assertStatus(409);
    }

    public function test_server_errors_retry_and_client_errors_fail_with_a_code(): void
    {
        $this->live();
        $user = $this->userWithRole('Staff');
        $this->connectLive($user);
        Http::fake(['gmail.googleapis.com/*' => Http::sequence()->push([], 503)->push([], 403)]);

        $this->send($user)->assertAccepted();
        // A 503 is released for a later retry, so the record is still queued.
        $this->assertSame('queued', GmailMessage::sole()->status);

        $this->send($user)->assertAccepted();
        $this->assertSame(['failed', 'forbidden'], [GmailMessage::latest('id')->first()->status, GmailMessage::latest('id')->first()->error_code]);
    }

    public function test_disconnect_revokes_and_deletes_even_when_google_fails(): void
    {
        $this->live();
        $user = $this->userWithRole('Staff');
        $this->connectLive($user);
        Http::fake(['oauth2.googleapis.com/revoke' => Http::response('nope', 500)]);

        $this->actingAs($user)->deleteJson('/api/v1/gmail/connection')->assertNoContent();

        Http::assertSent(fn ($r) => str_contains($r->url(), '/revoke') && $r['token'] === '1//REFRESH');
        $this->assertSame(0, GmailConnection::count());
    }

    /**
     * Feature: tracker-2-phase4-integrations, Property 10: System mail never uses Gmail
     *
     * Validates: Requirements 7.8, 7.9
     */
    public function test_notifications_listeners_and_mail_never_reference_the_gmail_sender(): void
    {
        $scanned = 0;
        foreach (['app/Notifications', 'app/Listeners', 'app/Mail'] as $dir) {
            if (! is_dir(base_path($dir))) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir))) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $scanned++;
                    $this->assertDoesNotMatchRegularExpression('/Gmail|SendGmailMessage/i', (string) file_get_contents($file->getPathname()), $file->getPathname());
                }
            }
        }
        $this->assertGreaterThan(0, $scanned);
    }
}
