<?php

namespace Tests\Feature;

use App\Enums\AccessLevel;
use App\Models\AiUsage;
use App\Models\Setting;
use App\Models\User;
use App\Support\Ai\DemoAiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\MakesAiDocuments;
use Tests\Concerns\MakesDirectories;
use Tests\TestCase;

// tracker-2-phase4-ai, requirements 1, 3, 4 and 9.4.
class AiSearchApiTest extends TestCase
{
    use CreatesUsers, MakesAiDocuments, MakesDirectories, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // Requirement 1.4: demo mode never calls out.
        Http::preventStrayRequests();
    }

    private function accepted(string $role): User
    {
        $user = $this->userWithRole($role);
        $user->forceFill(['ai_notice_accepted_at' => now()])->save();

        return $user;
    }

    private function search(User $user, array $body)
    {
        return $this->actingAs($user)->postJson('/api/v1/ai/documents/search', $body);
    }

    public function test_requires_authentication_and_the_notice(): void
    {
        $this->postJson('/api/v1/ai/documents/search', ['query' => 'holiday'])->assertUnauthorized();

        $user = $this->userWithRole('Admin');
        $this->search($user, ['query' => 'holiday'])->assertForbidden()->assertJsonPath('code', 'ai_notice_required');

        $this->actingAs($user)->postJson('/api/v1/ai/notice')->assertOk();
        $this->search($user, ['query' => 'holiday'])->assertOk();
        $this->assertNotNull($user->refresh()->ai_notice_accepted_at);
    }

    public function test_turning_ai_off_returns_403_everywhere(): void
    {
        $admin = $this->accepted('Admin');
        $this->actingAs($admin)->putJson('/api/v1/ai/settings', ['enabled' => false])->assertOk()->assertJsonPath('data.enabled', false);

        $this->search($admin, ['query' => 'holiday'])->assertForbidden()->assertJsonPath('code', 'ai_disabled');
        $this->actingAs($admin)->getJson('/api/app-config')->assertJsonPath('ai.enabled', false);
    }

    public function test_staff_cannot_change_ai_settings(): void
    {
        $staff = $this->accepted('Staff');

        $this->actingAs($staff)->getJson('/api/v1/ai/settings')->assertForbidden();
        $this->actingAs($staff)->putJson('/api/v1/ai/settings', ['enabled' => false])->assertForbidden();
        $this->assertNull(Setting::read('ai.enabled'));
    }

    public function test_answer_cites_only_returned_passages_and_is_labelled_demo(): void
    {
        $admin = $this->accepted('Admin');
        $folder = $this->folder('Operations');
        $this->storedDocument($folder, 'leave-policy.txt', "Annual leave policy.\n\nStaff get 14 days of annual leave a year.");
        $this->storedDocument($folder, 'menu.txt', 'Lunch menu for the office party.');

        $response = $this->search($admin, ['query' => 'how many days of annual leave', 'answer' => true])->assertOk();

        $response->assertJsonPath('data.demo', true)->assertJsonPath('data.results.0.document.name', 'leave-policy.txt');
        $answer = (string) $response->json('data.answer');
        $this->assertStringContainsString('14 days', $answer);
        preg_match_all('/\[(\d+)\]/', $answer, $m);
        $valid = array_column($response->json('data.citations'), 'n');
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $n) {
            $this->assertContains((int) $n, $valid);
        }
        $this->assertSame(['Operations'], $response->json('data.citations.0.folder_path'));
    }

    public function test_nothing_relevant_means_no_answer(): void
    {
        $admin = $this->accepted('Admin');
        $this->storedDocument($this->folder(), 'menu.txt', 'Lunch menu for the office party.');

        $this->search($admin, ['query' => 'quarterly tax filing', 'answer' => true])->assertOk()
            ->assertJsonPath('data.answer', null)->assertJsonCount(0, 'data.results')
            ->assertJsonPath('data.message', 'Nothing relevant was found in the documents you can open.');
        $this->assertSame(0, AiUsage::count());
    }

    public function test_staff_never_get_finance_or_hidden_folders_and_finance_is_off_for_managers_by_default(): void
    {
        $staff = $this->accepted('Staff');
        $admin = $this->accepted('Admin');
        $shared = $this->folder('Organisation');
        $this->grant($shared, 'Staff', AccessLevel::View);
        $finance = $this->folder('Finance', null, true);
        $hidden = $this->folder('Engineering');
        $this->storedDocument($shared, 'handbook.txt', 'The budget handbook explains travel claims.');
        $this->storedDocument($finance, 'budget.txt', 'Confidential budget for next year.');
        $this->storedDocument($hidden, 'design.txt', 'Engineering budget notes.');

        $names = fn (User $u) => array_column(array_column($this->search($u, ['query' => 'budget'])->json('data.results'), 'document'), 'name');

        $this->assertSame(['handbook.txt'], $names($staff));
        $this->assertEqualsCanonicalizing(['handbook.txt', 'design.txt'], $names($admin));

        Setting::write('ai.include_finance', true);
        $this->assertContains('budget.txt', $names($admin));
        $this->assertNotContains('budget.txt', $names($staff));
    }

    public function test_trashed_documents_drop_out_and_return_on_restore(): void
    {
        $admin = $this->accepted('Admin');
        $document = $this->storedDocument($this->folder(), 'roadmap.txt', 'Product roadmap for the launch.');

        $document->delete();
        $this->search($admin, ['query' => 'roadmap'])->assertJsonCount(0, 'data.results');

        $document->restore();
        $this->search($admin, ['query' => 'roadmap'])->assertJsonCount(1, 'data.results');
    }

    public function test_wildcards_in_the_query_are_literal(): void
    {
        $admin = $this->accepted('Admin');
        $this->storedDocument($this->folder(), 'a.txt', 'Plain words only here.');

        $this->search($admin, ['query' => '%% __ %_'])->assertOk()->assertJsonCount(0, 'data.results');
    }

    /**
     * Feature: tracker-2-phase4-ai, Property 8: Logs and usage never hold content
     *
     * Validates: Requirements 1.7, 9.3
     */
    public function test_usage_and_logs_hold_no_content(): void
    {
        $admin = $this->accepted('Admin');
        $this->storedDocument($this->folder(), 'secret.txt', 'The launch codename is BLUEHERON for the spring release.');
        Log::spy();

        $this->search($admin, ['query' => 'launch codename spring', 'answer' => true])->assertOk();

        $usage = AiUsage::sole();
        $this->assertSame('search_answer', $usage->feature);
        $this->assertSame('demo', $usage->mode);
        $this->assertStringNotContainsString('BLUEHERON', json_encode($usage->toArray()));
        Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context = []) {
            $this->assertStringNotContainsString('BLUEHERON', $message.json_encode($context));
            $this->assertStringNotContainsString('codename', $message.json_encode($context));

            return true;
        });
    }

    /**
     * Feature: tracker-2-phase4-ai, Property 2: Demo provider is deterministic
     *
     * Validates: Requirements 1.4, 1.5
     */
    public function test_demo_provider_returns_the_same_output_for_the_same_input(): void
    {
        mt_srand(20261230);
        $demo = new DemoAiProvider;
        $words = ['projects', 'leave balance', 'remind me to call Aina', 'invoices', 'find the policy', 'hello', 'on leave', 'calendar'];
        $tools = array_map(fn ($n) => ['name' => $n, 'description' => '', 'schema' => []],
            ['list_projects', 'my_leave_balance', 'team_on_leave', 'upcoming_events', 'search_documents', 'list_invoices', 'propose_action']);

        for ($i = 0; $i < 50; $i++) {
            $question = $words[mt_rand(0, count($words) - 1)].' '.mt_rand(1, 99);
            $messages = [['role' => 'user', 'content' => $question]];
            $a = $demo->complete('system', $messages, $tools);
            $b = $demo->complete('system', $messages, $tools);

            $this->assertEquals($a, $b);
            $this->assertTrue($a->demo);
        }
    }

    /**
     * Feature: tracker-2-phase4-ai, Property 10: Rate limits hold
     *
     * Requests past the hourly limit return 429 and never reach the provider.
     *
     * Validates: Requirements 1.8
     */
    public function test_requests_beyond_the_hourly_limit_get_429(): void
    {
        $admin = $this->accepted('Admin');
        $this->storedDocument($this->folder(), 'a.txt', 'Alpha project status.');
        $limit = (int) config('ai.user_hourly_limit');

        for ($i = 0; $i < $limit; $i++) {
            $this->search($admin, ['query' => 'alpha status', 'answer' => true])->assertOk();
        }
        $this->search($admin, ['query' => 'alpha status', 'answer' => true])->assertStatus(429);

        $this->assertSame($limit, AiUsage::count());
    }

    public function test_company_daily_limit_returns_429_with_retry_after(): void
    {
        config(['ai.daily_limit' => 1]);
        $admin = $this->accepted('Admin');
        $this->storedDocument($this->folder(), 'a.txt', 'Alpha project status.');

        $this->search($admin, ['query' => 'alpha status', 'answer' => true])->assertOk();
        $this->search($admin, ['query' => 'alpha status', 'answer' => true])->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_live_mode_without_a_key_stays_in_demo_and_reports_why(): void
    {
        config(['ai.mode' => 'live', 'ai.api_key' => null]);
        $admin = $this->accepted('Admin');

        $this->actingAs($admin)->getJson('/api/v1/ai/settings')->assertOk()
            ->assertJsonPath('data.status.mode', 'demo')
            ->assertJsonPath('data.status.reason', 'AI_MODE is live but AI_API_KEY is not set. Running in demo mode.');
    }
}
