<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\LocationVerifier;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    private WorkLocation $office;

    protected function setUp(): void
    {
        parent::setUp();
        // 10:00 in Kuala Lumpur.
        Carbon::setTestNow('2030-03-04 02:00:00');
        $this->seed(RoleSeeder::class);
        $this->office = WorkLocation::create([
            'name' => 'HQ', 'latitude' => 3.1478, 'longitude' => 101.6953, 'radius_m' => 200, 'is_office' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_requires_authentication(): void
    {
        $this->postJson('/api/v1/attendance/clock-in', ['place' => 'WFO'])->assertUnauthorized();
    }

    public function test_haversine_distance_matches_a_known_value(): void
    {
        // One degree of latitude is about 111.2 km.
        $this->assertEqualsWithDelta(111_195, LocationVerifier::distanceMetres(0, 0, 1, 0), 50);
    }

    public function test_clock_in_inside_office_geofence_is_verified_with_server_time(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-in', [
            'place' => 'WFO', 'latitude' => 3.1479, 'longitude' => 101.6954, 'accuracy' => 12,
        ])->assertCreated()
            ->assertJsonPath('data.verification', 'Verified')
            ->assertJsonPath('data.site', 'HQ')
            ->assertJsonPath('data.clock_in_at', '2030-03-04T02:00:00Z');
    }

    public function test_clock_in_outside_geofence_is_flagged(): void
    {
        $staff = $this->userWithRole('Staff');

        $res = $this->actingAs($staff)->postJson('/api/v1/attendance/clock-in', [
            'place' => 'WFO', 'latitude' => 3.1578, 'longitude' => 101.6953, 'accuracy' => 10,
        ])->assertCreated()->assertJsonPath('data.verification', 'Outside configured area');

        $this->assertGreaterThan(1000, $res->json('data.distance_m'));
    }

    public function test_low_accuracy_and_missing_location_are_flagged(): void
    {
        $staff = $this->userWithRole('Staff');
        $other = $this->userWithRole('Staff');

        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-in', [
            'place' => 'WFO', 'latitude' => 3.1478, 'longitude' => 101.6953, 'accuracy' => 500,
        ])->assertCreated()->assertJsonPath('data.verification', 'Low GPS accuracy');

        $this->actingAs($other)->postJson('/api/v1/attendance/clock-in', ['place' => 'WFH'])
            ->assertCreated()->assertJsonPath('data.verification', 'Location unavailable');
    }

    public function test_on_site_requires_a_google_maps_link_and_checks_its_coordinates(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-in', ['place' => 'OnSite'])
            ->assertUnprocessable()->assertJsonValidationErrors('map_link');
        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-in', [
            'place' => 'OnSite', 'map_link' => 'https://evil.example.com/maps?q=1,1',
        ])->assertUnprocessable()->assertJsonValidationErrors('map_link');

        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-in', [
            'place' => 'OnSite', 'map_link' => 'https://www.google.com/maps?q=3.0733,101.5185',
            'latitude' => 3.0734, 'longitude' => 101.5186, 'accuracy' => 8,
        ])->assertCreated()->assertJsonPath('data.verification', 'Verified');
    }

    public function test_short_map_link_without_a_site_needs_manual_review(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-in', [
            'place' => 'OnSite', 'map_link' => 'https://maps.app.goo.gl/abc123', 'latitude' => 3.0, 'longitude' => 101.5, 'accuracy' => 5,
        ])->assertCreated()->assertJsonPath('data.verification', 'Manual review required');
    }

    public function test_cannot_clock_in_twice_and_clock_out_closes_the_record(): void
    {
        $staff = $this->userWithRole('Staff');
        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-in', ['place' => 'WFH', 'latitude' => 3.0, 'longitude' => 101.5, 'accuracy' => 5])
            ->assertCreated();

        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-in', ['place' => 'WFH'])
            ->assertUnprocessable()->assertJsonValidationErrors('place');

        Carbon::setTestNow('2030-03-04 10:30:00');
        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-out')
            ->assertOk()->assertJsonPath('data.duration_seconds', 30600);

        $this->actingAs($staff)->postJson('/api/v1/attendance/clock-out')->assertUnprocessable();
    }

    public function test_staff_see_own_history_and_managers_see_the_team(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        AttendanceRecord::factory()->create(['user_id' => $staff->id]);
        AttendanceRecord::factory()->create();

        $this->actingAs($staff)->getJson('/api/v1/attendance')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($admin)->getJson('/api/v1/attendance')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_date_filter_uses_the_malaysian_day(): void
    {
        $admin = $this->userWithRole('Admin');
        // 23:30 UTC on 3 March is 07:30 on 4 March in Kuala Lumpur.
        AttendanceRecord::factory()->create(['clock_in_at' => '2030-03-03 23:30:00', 'clock_out_at' => '2030-03-04 08:00:00']);
        AttendanceRecord::factory()->create(['clock_in_at' => '2030-03-03 10:00:00', 'clock_out_at' => '2030-03-03 11:00:00']);

        $this->actingAs($admin)->getJson('/api/v1/attendance?from=2030-03-04&to=2030-03-04')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_only_managers_review_flagged_records(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $record = AttendanceRecord::factory()->create(['user_id' => $staff->id, 'verification' => 'Outside configured area']);

        $this->actingAs($staff)->patchJson("/api/v1/attendance/{$record->id}/review", ['note' => 'ok'])->assertForbidden();
        $this->actingAs($admin)->patchJson("/api/v1/attendance/{$record->id}/review", ['note' => 'Client site'])
            ->assertOk()->assertJsonPath('data.review.note', 'Client site');
    }

    public function test_summary_reports_team_figures_to_managers_only(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        AttendanceRecord::factory()->open()->create(['user_id' => $staff->id, 'clock_in_at' => '2030-03-04 01:00:00']);

        $this->actingAs($staff)->getJson('/api/v1/attendance/summary')
            ->assertOk()->assertJsonPath('data.team', null)->assertJsonPath('data.today_seconds', 3600);

        $this->actingAs($admin)->getJson('/api/v1/attendance/summary')
            ->assertOk()->assertJsonPath('data.team.present', 1)->assertJsonPath('data.team.clocked_in_now', 1);
    }

    public function test_csv_export_is_scoped_and_neutralises_formulas(): void
    {
        $staff = User::factory()->create(['name' => '=HYPERLINK("x")']);
        $staff->assignRole('Staff');
        AttendanceRecord::factory()->create(['user_id' => $staff->id]);
        AttendanceRecord::factory()->create();

        $csv = $this->actingAs($staff)->get('/api/v1/attendance/export')->assertOk()->streamedContent();

        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(2, $lines);
        $this->assertStringStartsWith('"\'=HYPERLINK', $lines[1]);
    }
}
