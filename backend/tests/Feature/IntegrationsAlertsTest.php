<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\AttendanceRecord;
use App\Models\IntegrationRun;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\Weather\AlertNormaliser;
use App\Support\Weather\WeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

// tracker-2-phase4-integrations, requirements 3, 4 and 5.
class IntegrationsAlertsTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // 16:00 in Kuala Lumpur, inside the fixture's validity window.
        Carbon::setTestNow('2030-03-04 08:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function liveWeather(): void
    {
        config(['services.weather.mode' => 'live']);
    }

    private function fixture(): array
    {
        return json_decode((string) file_get_contents(base_path('tests/Fixtures/met_warning.json')), true);
    }

    private function alertNotifications(User $user): int
    {
        return $user->notifications()->where('type', 'alert')->count();
    }

    public function test_demo_fetch_stores_labelled_samples_without_network(): void
    {
        Http::preventStrayRequests();

        $this->artisan('alerts:fetch')->assertSuccessful();

        $this->assertSame(3, Alert::where('type', 'weather')->count());
        $this->assertSame(2, Alert::where('type', 'flood')->count());
        $this->assertTrue(Alert::all()->every(fn (Alert $a) => $a->demo && $a->isActive()));
        $this->assertGreaterThanOrEqual(2, count(array_unique(Alert::all()->flatMap(fn ($a) => $a->areas)->all())));
    }

    /**
     * Feature: tracker-2-phase4-integrations, Property 4: Alert upsert is idempotent
     *
     * Validates: Requirements 3.3, 3.4
     */
    public function test_fetching_twice_is_idempotent_missing_items_expire_and_failures_keep_rows(): void
    {
        $this->liveWeather();
        $items = $this->fixture();
        Http::fake(['api.data.gov.my/*' => function () use (&$items) {
            return $items === null ? Http::response('down', 503) : Http::response($items);
        }]);
        $weather = app(WeatherService::class);

        $weather->fetch('weather');
        $first = Alert::orderBy('id')->get(['id', 'external_id', 'title', 'severity'])->toArray();
        $again = $weather->fetch('weather');
        $this->assertSame(['created' => 0, 'updated' => 0, 'expired' => 0], array_intersect_key($again, array_flip(['created', 'updated', 'expired'])));
        $this->assertSame($first, Alert::orderBy('id')->get(['id', 'external_id', 'title', 'severity'])->toArray());

        $items = null;
        $this->assertFalse($weather->fetch('weather')['ok']);
        $this->assertSame(2, Alert::active()->count());
        $this->assertSame('Weather feed returned HTTP 503.', IntegrationRun::where('name', 'weather')->latest('id')->value('error'));

        $items = [$this->fixture()[0]];
        $weather->fetch('weather');
        $this->assertSame(1, Alert::active()->count());
        $this->assertSame(1, Alert::whereNotNull('expired_at')->count());
    }

    public function test_met_items_are_read_with_states_from_text_severity_and_plain_text(): void
    {
        $this->liveWeather();
        Http::fake(['api.data.gov.my/weather/warning*' => Http::response($this->fixture())]);

        app(WeatherService::class)->fetch('weather');

        $rain = Alert::where('severity', 'warning')->sole();
        $this->assertSame(['Kelantan', 'Terengganu'], $rain->areas);
        $this->assertSame('Continuous Rain Warning (Second Category): Continuous rain', $rain->title);
        $this->assertStringContainsString('Stay alert & avoid rivers.', $rain->body);
        $this->assertStringNotContainsString('<b>', $rain->body);
        $this->assertSame('2030-03-04 00:00:00', $rain->issued_at->utc()->format('Y-m-d H:i:s'));
        $wind = Alert::where('severity', 'watch')->sole();
        $this->assertEqualsCanonicalizing(['Sabah', 'W.P. Labuan'], $wind->areas);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'limit=50'));
    }

    /**
     * Feature: tracker-2-phase4-integrations, Property 6: Alert text is plain and bounded
     *
     * Validates: Requirements 3.5
     */
    public function test_alert_text_is_plain_and_bounded(): void
    {
        mt_srand(20261231);
        $pieces = ['<script>alert(1)</script>', '&lt;img src=x onerror=1&gt;', '<b>bold</b>', "\x07bell", 'rain ', '&amp;', '<a href="javascript:x">x</a>', "\u{200B}"];
        for ($i = 0; $i < 200; $i++) {
            $text = '';
            for ($j = 0, $n = mt_rand(1, 400); $j < $n; $j++) {
                $text .= $pieces[mt_rand(0, count($pieces) - 1)];
            }
            $clean = (string) AlertNormaliser::text($text);
            $this->assertLessThanOrEqual(AlertNormaliser::MAX_TEXT, mb_strlen($clean));
            $this->assertDoesNotMatchRegularExpression('/<\s*[a-z!\/]/i', $clean);
            $this->assertDoesNotMatchRegularExpression('/[\x00-\x08\x0B-\x1F\x7F]/', $clean);
        }
    }

    /**
     * Feature: tracker-2-phase4-integrations, Property 5: Alert notifications are matched and de-duplicated
     *
     * Validates: Requirements 4.2, 4.3, 4.5
     */
    public function test_notifications_go_to_matching_users_once(): void
    {
        $byProfile = $this->userWithRole('Staff');
        $byProfile->forceFill(['state' => 'Kelantan'])->save();
        $bySite = $this->userWithRole('Staff');
        $site = WorkLocation::create(['name' => 'KB office', 'latitude' => 6.12, 'longitude' => 102.23, 'radius_m' => 200, 'state' => 'Kelantan']);
        AttendanceRecord::create(['user_id' => $bySite->id, 'place' => 'WFO', 'work_location_id' => $site->id, 'clock_in_at' => now()->subDays(3), 'verification' => 'Verified']);
        $elsewhere = $this->userWithRole('Staff');
        $elsewhere->forceFill(['state' => 'Johor'])->save();
        $optedOut = $this->userWithRole('Staff');
        $optedOut->forceFill(['state' => 'Kelantan', 'notification_settings' => ['categories' => ['alerts' => false]]])->save();
        $admin = $this->userWithRole('Admin');

        $this->artisan('alerts:fetch')->assertSuccessful();

        // Demo: Kelantan has a weather danger and a flood danger; Johor only a watch.
        $this->assertSame(2, $this->alertNotifications($byProfile));
        $this->assertSame(2, $this->alertNotifications($bySite));
        $this->assertSame(0, $this->alertNotifications($elsewhere));
        $this->assertSame(0, $this->alertNotifications($optedOut));
        // Danger alerts reach Managers because a work location is in Kelantan.
        $this->assertSame(2, $this->alertNotifications($admin));

        $this->artisan('alerts:fetch')->assertSuccessful();
        $this->assertSame(2, $this->alertNotifications($byProfile));
        $data = $byProfile->notifications()->first()->data;
        $this->assertSame(['alert_id'], array_keys($data));
    }

    public function test_api_lists_my_alerts_filters_and_presents_expired_ones_as_unavailable(): void
    {
        $user = $this->userWithRole('Staff');
        $user->forceFill(['state' => 'Kelantan'])->save();
        $this->artisan('alerts:fetch')->assertSuccessful();

        $mine = $this->actingAs($user)->getJson('/api/v1/alerts?mine=1')->assertOk();
        $this->assertSame(['Kelantan'], $mine->json('meta.states'));
        $this->assertSame('danger', $mine->json('data.0.severity'));
        $this->assertTrue($mine->json('data.0.demo'));
        $this->assertNotNull($mine->json('meta.last_updated.weather'));
        $this->assertSame(['flood'], array_values(array_unique(array_column($this->actingAs($user)->getJson('/api/v1/alerts?type=flood')->json('data'), 'type'))));
        $this->actingAs($user)->getJson('/api/v1/alerts?state=Narnia')->assertUnprocessable();
        $id = $mine->json('data.0.id');
        $this->actingAs($user)->getJson("/api/v1/alerts/{$id}")->assertOk()->assertJsonPath('data.id', $id);

        Alert::query()->update(['expired_at' => now()]);
        $note = $this->actingAs($user)->getJson('/api/v1/notifications')->assertOk()->json('data.0');
        $this->assertSame('Alert no longer available', $note['description']);
    }

    public function test_only_managers_refresh_and_only_once_a_minute(): void
    {
        Http::preventStrayRequests();
        $this->actingAs($this->userWithRole('Staff'))->postJson('/api/v1/alerts/refresh')->assertForbidden();

        $admin = $this->userWithRole('Admin');
        $this->actingAs($admin)->postJson('/api/v1/alerts/refresh')->assertAccepted();
        $this->assertSame(5, Alert::count());
        $this->actingAs($admin)->postJson('/api/v1/alerts/refresh')->assertStatus(429);
    }
}
