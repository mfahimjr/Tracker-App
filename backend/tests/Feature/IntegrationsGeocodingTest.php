<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\IntegrationRun;
use App\Models\WorkLocation;
use App\Support\Geocoding\GeocoderManager;
use App\Support\MapsLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

// tracker-2-phase4-integrations, requirements 1, 2 and 8.2.
class IntegrationsGeocodingTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    private const NOMINATIM_OK = [
        'display_name' => 'Jalan Ampang, Kuala Lumpur, Malaysia',
        'address' => ['road' => 'Jalan Ampang', 'city' => 'Kuala Lumpur', 'state' => 'Kuala Lumpur', 'country' => 'Malaysia'],
    ];

    private function live(): void
    {
        config(['services.geocoding.mode' => 'live', 'services.geocoding.provider' => 'nominatim', 'services.geocoding.contact' => 'ops@example.com']);
    }

    private function clockIn($user, array $body)
    {
        return $this->actingAs($user)->postJson('/api/v1/attendance/clock-in', $body);
    }

    public function test_demo_clock_in_gets_a_labelled_address_shown_to_owner_and_managers(): void
    {
        Http::preventStrayRequests();
        $staff = $this->userWithRole('Staff');

        $this->clockIn($staff, ['place' => 'WFH', 'latitude' => 3.158, 'longitude' => 101.712])->assertCreated();

        $record = AttendanceRecord::sole();
        $this->assertStringStartsWith('Demo address near KLCC', $record->address);
        $this->assertSame('W.P. Kuala Lumpur', $record->state);
        $this->assertSame('demo', $record->geocode_source);
        $row = $this->actingAs($staff)->getJson('/api/v1/attendance')->json('data.0');
        $this->assertSame($record->address, $row['address']);
        $this->assertArrayNotHasKey('state', $row);
        $this->actingAs($this->userWithRole('Admin'))->getJson('/api/v1/attendance')->assertJsonPath('data.0.state', 'W.P. Kuala Lumpur');
    }

    /**
     * Feature: tracker-2-phase4-integrations, Property 1: Geocoding never affects clock-in
     *
     * Validates: Requirements 2.1, 2.8
     */
    public function test_any_geocoder_outcome_leaves_clock_in_unchanged(): void
    {
        $this->live();
        $outcomes = [
            'ok' => fn () => Http::response(self::NOMINATIM_OK),
            'error' => fn () => Http::response('oops', 500),
            'timeout' => fn () => throw new ConnectionException('timed out'),
            'malformed' => fn () => Http::response('not json', 200),
            'empty' => fn () => Http::response(['error' => 'Unable to geocode']),
        ];
        $current = 'ok';
        Http::fake(['nominatim.openstreetmap.org/*' => function () use (&$current, $outcomes) {
            return $outcomes[$current]();
        }]);
        foreach ($outcomes as $name => $reply) {
            // Each outcome starts without a cached address.
            Cache::flush();
            $current = $name;
            $user = $this->userWithRole('Staff');

            $response = $this->clockIn($user, ['place' => 'WFH', 'latitude' => 3.1579, 'longitude' => 101.7116, 'accuracy' => 15]);

            $response->assertCreated()->assertJsonPath('data.verification', 'Verified', "outcome {$name}");
            $record = AttendanceRecord::where('user_id', $user->id)->sole();
            $this->assertSame([3.1579, 101.7116, 15], [$record->latitude, $record->longitude, $record->accuracy_m]);
            $name === 'ok' ? $this->assertNotNull($record->address) : $this->assertNull($record->address, "outcome {$name}");
        }
        $this->assertTrue(IntegrationRun::where('name', 'geocoding')->where('outcome', 'failure')->exists());
    }

    public function test_live_nominatim_identifies_itself_sends_only_coordinates_and_caches(): void
    {
        $this->live();
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response(self::NOMINATIM_OK)]);
        $geocoder = app(GeocoderManager::class);

        $first = $geocoder->reverse(3.15791, 101.71162);
        $second = $geocoder->reverse(3.15789, 101.71158);

        $this->assertSame('W.P. Kuala Lumpur', $first->state);
        $this->assertSame($first->address, $second->address);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $r) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $this->assertSame(['lat', 'lon', 'format', 'zoom', 'addressdetails'], array_keys($q));

            return str_contains($r->header('User-Agent')[0] ?? '', 'ops@example.com');
        });
    }

    public function test_live_without_a_contact_stays_in_demo_and_says_why(): void
    {
        config(['services.geocoding.mode' => 'live', 'services.geocoding.contact' => null]);

        $status = app(GeocoderManager::class)->status();

        $this->assertSame('demo', $status['mode']);
        $this->assertStringContainsString('GEOCODING_CONTACT_EMAIL', $status['reason']);
    }

    public function test_onsite_link_coordinates_are_used_and_short_links_are_never_resolved(): void
    {
        Http::preventStrayRequests();
        $staff = $this->userWithRole('Staff');

        $this->clockIn($staff, ['place' => 'OnSite', 'map_link' => 'https://www.google.com/maps/place/Site/@5.4141,100.3288,17z'])->assertCreated();
        $this->assertSame('Pulau Pinang', AttendanceRecord::sole()->state);

        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-out')->assertOk();
        $this->clockIn($staff, ['place' => 'OnSite', 'map_link' => 'https://maps.app.goo.gl/AbCdEf123'])->assertCreated();
        $this->assertNull(AttendanceRecord::latest('id')->first()->address);
    }

    /**
     * Feature: tracker-2-phase4-integrations, Property 3: Maps link parsing
     *
     * Validates: Requirements 2.3
     */
    public function test_maps_links_return_their_coordinates_or_null(): void
    {
        mt_srand(20261230);
        for ($i = 0; $i < 200; $i++) {
            $lat = round(mt_rand(-8999999, 8999999) / 100000, 5);
            $lng = round(mt_rand(-17999999, 17999999) / 100000, 5);
            $links = [
                "https://www.google.com/maps/@{$lat},{$lng},15z",
                "https://www.google.com/maps?q={$lat},{$lng}",
                "https://maps.google.com/?ll={$lat},{$lng}&z=12",
                "https://www.google.com/maps/place/Some+Place/@{$lat},{$lng},17z/data=x",
                'https://www.google.com/maps/search/?api=1&query='.rawurlencode("{$lat},{$lng}"),
            ];
            foreach ($links as $link) {
                [$a, $b] = MapsLink::coordinates($link) ?? [null, null];
                $this->assertEqualsWithDelta($lat, $a, 0.00001, $link);
                $this->assertEqualsWithDelta($lng, $b, 0.00001, $link);
            }
        }
        foreach (['https://maps.app.goo.gl/x1Y2', 'https://www.google.com/maps/place/KLCC', 'not a link', '', null] as $none) {
            $this->assertNull(MapsLink::coordinates($none));
        }
    }

    public function test_manager_retry_and_missing_command(): void
    {
        $this->live();
        Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()->push('down', 500)->whenEmpty(Http::response(self::NOMINATIM_OK))]);
        $staff = $this->userWithRole('Staff');
        $this->clockIn($staff, ['place' => 'WFH', 'latitude' => 3.1579, 'longitude' => 101.7116])->assertCreated();
        $record = AttendanceRecord::sole();
        $this->assertNull($record->address);

        $this->actingAs($staff)->postJson("/api/v1/attendance/{$record->id}/geocode")->assertForbidden();
        // Live lookups are limited to one a second.
        $this->travel(2)->seconds();
        $this->actingAs($this->userWithRole('Admin'))->postJson("/api/v1/attendance/{$record->id}/geocode")->assertAccepted();
        $this->assertNotNull($record->refresh()->address);

        $record->forceFill(['address' => null])->save();
        Cache::flush();
        $this->travel(2)->seconds();
        $this->artisan('attendance:geocode-missing')->expectsOutputToContain('Queued 1')->assertSuccessful();
        $this->assertNotNull($record->refresh()->address);
    }

    public function test_managers_edit_work_locations_and_get_suggestions(): void
    {
        Http::preventStrayRequests();
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $body = ['name' => 'Penang branch', 'latitude' => 5.41, 'longitude' => 100.33, 'radius_m' => 300, 'state' => 'Pulau Pinang'];

        $this->actingAs($staff)->postJson('/api/v1/work-locations', $body)->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/work-locations/suggest', ['address' => 'George Town'])->assertForbidden();
        $id = $this->actingAs($admin)->postJson('/api/v1/work-locations', $body)->assertCreated()->json('data.id');
        $this->actingAs($admin)->patchJson("/api/v1/work-locations/{$id}", ['state' => 'Narnia'])->assertUnprocessable();
        $this->actingAs($admin)->patchJson("/api/v1/work-locations/{$id}", ['district' => 'Timur Laut'])->assertOk();
        $this->assertSame(['Pulau Pinang', 'Timur Laut'], [WorkLocation::find($id)->state, WorkLocation::find($id)->district]);

        $this->actingAs($admin)->postJson('/api/v1/work-locations/suggest', ['address' => 'Office in George Town'])->assertOk()
            ->assertJsonPath('demo', true)->assertJsonPath('data.state', 'Pulau Pinang')->assertJsonPath('data.source', 'demo');
    }

    public function test_integration_status_is_for_managers_and_holds_no_secrets(): void
    {
        config(['services.geocoding.key' => 'GEO-SECRET-KEY', 'services.gmail.client_secret' => 'GMAIL-SECRET', 'ai.api_key' => 'AI-SECRET']);

        $this->actingAs($this->userWithRole('Staff'))->getJson('/api/v1/integrations/status')->assertForbidden();
        $response = $this->actingAs($this->userWithRole('Admin'))->getJson('/api/v1/integrations/status')->assertOk();

        $this->assertSame(['geocoding', 'weather', 'flood', 'gmail', 'ai'], array_column($response->json('data'), 'name'));
        foreach (['GEO-SECRET-KEY', 'GMAIL-SECRET', 'AI-SECRET'] as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent());
        }
    }
}
