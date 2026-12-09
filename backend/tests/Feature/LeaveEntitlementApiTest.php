<?php

namespace Tests\Feature;

use App\Models\LeaveEntitlement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveEntitlementApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/leave-entitlements')->assertUnauthorized();
        $this->putJson('/api/v1/leave-entitlements', [])->assertUnauthorized();
    }

    public function test_staff_is_forbidden(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->getJson('/api/v1/leave-entitlements')->assertForbidden();
        $this->actingAs($staff)->putJson('/api/v1/leave-entitlements', [
            'user_id' => $staff->id, 'year' => 2030, 'type' => 'Annual', 'days' => 10,
        ])->assertForbidden();
    }

    public function test_index_fills_defaults_for_users_without_a_row(): void
    {
        $manager = $this->userWithRole('Admin');
        $staff = $this->userWithRole('Staff');
        LeaveEntitlement::create(['user_id' => $staff->id, 'year' => 2030, 'type' => 'Annual', 'days' => 20]);

        $rows = collect($this->actingAs($manager)->getJson('/api/v1/leave-entitlements?year=2030')
            ->assertOk()->json('data'));

        $stored = $rows->first(fn ($r) => $r['user_id'] === $staff->id && $r['type'] === 'Annual');
        $this->assertSame(20.0, (float) $stored['days']);
        $this->assertFalse($stored['is_default']);

        $default = $rows->first(fn ($r) => $r['user_id'] === $staff->id && $r['type'] === 'Medical');
        $this->assertSame(LeaveEntitlement::DEFAULTS['Medical'], (float) $default['days']);
        $this->assertTrue($default['is_default']);

        $this->assertNull($rows->first(fn ($r) => $r['type'] === 'Unpaid'));
    }

    public function test_manager_update_persists(): void
    {
        $manager = $this->userWithRole('Admin');
        $staff = $this->userWithRole('Staff');
        $payload = ['user_id' => $staff->id, 'year' => 2030, 'type' => 'Annual', 'days' => 18.5];

        $this->actingAs($manager)->putJson('/api/v1/leave-entitlements', $payload)
            ->assertCreated() // a newly created model resource answers 201
            ->assertJsonPath('data.user_id', $staff->id)
            ->assertJsonPath('data.days', 18.5);

        $this->assertSame(18.5, (float) LeaveEntitlement::where('user_id', $staff->id)
            ->where('year', 2030)->where('type', 'Annual')->value('days'));

        // A second update overwrites the same row.
        $this->actingAs($manager)->putJson('/api/v1/leave-entitlements', ['days' => 12] + $payload)->assertOk();
        $this->assertSame(1, LeaveEntitlement::where('user_id', $staff->id)->count());
    }

    public function test_update_validation_failures(): void
    {
        $manager = $this->userWithRole('Admin');
        $staff = $this->userWithRole('Staff');

        $this->actingAs($manager)->putJson('/api/v1/leave-entitlements', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'year', 'type', 'days']);

        $base = ['user_id' => $staff->id, 'year' => 2030, 'type' => 'Annual', 'days' => 10];

        $this->actingAs($manager)->putJson('/api/v1/leave-entitlements', ['days' => 10.3] + $base)
            ->assertUnprocessable()->assertJsonValidationErrors('days');
        $this->actingAs($manager)->putJson('/api/v1/leave-entitlements', ['days' => -1] + $base)
            ->assertUnprocessable()->assertJsonValidationErrors('days');
        $this->actingAs($manager)->putJson('/api/v1/leave-entitlements', ['type' => 'Unpaid'] + $base)
            ->assertUnprocessable()->assertJsonValidationErrors('type');
    }
}
