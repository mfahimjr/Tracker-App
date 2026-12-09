<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactApiTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/contacts')->assertUnauthorized();
    }

    public function test_staff_can_add_a_contact_linked_to_projects(): void
    {
        $staff = $this->userWithRole('Staff');
        $project = Project::factory()->create();

        $this->actingAs($staff)->postJson('/api/v1/contacts', [
            'group' => 'Client', 'name' => 'Nora Chua', 'email' => 'nora@example.com', 'tags' => ['key account'],
            'project_ids' => [$project->id],
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Nora Chua')
            ->assertJsonPath('data.tags.0', 'key account')
            ->assertJsonPath('data.projects.0.id', $project->id)
            ->assertJsonPath('data.can_delete', true);
    }

    public function test_validates_group_email_and_phone(): void
    {
        $staff = $this->userWithRole('Staff');

        $this->actingAs($staff)->postJson('/api/v1/contacts', [
            'group' => 'Vendor', 'name' => '', 'email' => 'not-an-email', 'phone' => '<script>',
        ])->assertUnprocessable()->assertJsonValidationErrors(['group', 'name', 'email', 'phone']);
    }

    public function test_filters_by_group_and_search_and_hides_archived(): void
    {
        $staff = $this->userWithRole('Staff');
        Contact::factory()->create(['group' => 'Client', 'name' => 'Alpha Person', 'organisation' => 'Zeta Corp']);
        Contact::factory()->create(['group' => 'Partner', 'name' => 'Beta Person']);
        Contact::factory()->create(['group' => 'Client', 'name' => 'Gamma Person', 'archived_at' => now()]);

        $this->actingAs($staff)->getJson('/api/v1/contacts?group=Client')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($staff)->getJson('/api/v1/contacts?search=zeta')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Alpha Person');
        $this->actingAs($staff)->getJson('/api/v1/contacts?archived=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Gamma Person');
    }

    public function test_archive_and_restore(): void
    {
        $staff = $this->userWithRole('Staff');
        $contact = Contact::factory()->create();
        $payload = ['group' => 'Client', 'name' => $contact->name];

        $this->actingAs($staff)->putJson("/api/v1/contacts/{$contact->id}", $payload + ['archived' => true])
            ->assertOk()->assertJsonPath('data.archived', true);
        $this->actingAs($staff)->putJson("/api/v1/contacts/{$contact->id}", $payload + ['archived' => false])
            ->assertOk()->assertJsonPath('data.archived', false);
    }

    public function test_only_managers_or_the_creator_delete(): void
    {
        $staff = $this->userWithRole('Staff');
        $admin = $this->userWithRole('Admin');
        $contact = Contact::factory()->create();
        $own = Contact::factory()->create(['created_by' => $staff->id]);

        $this->actingAs($staff)->deleteJson("/api/v1/contacts/{$contact->id}")->assertForbidden();
        $this->actingAs($staff)->deleteJson("/api/v1/contacts/{$own->id}")->assertNoContent();
        $this->actingAs($admin)->deleteJson("/api/v1/contacts/{$contact->id}")->assertNoContent();
    }

    public function test_csv_export_lists_filtered_contacts(): void
    {
        $staff = $this->userWithRole('Staff');
        Contact::factory()->create(['group' => 'Client', 'name' => 'Alpha Person']);
        Contact::factory()->create(['group' => 'Partner', 'name' => 'Beta Person']);

        $csv = $this->actingAs($staff)->get('/api/v1/contacts/export?group=Partner')->assertOk()->streamedContent();

        $this->assertStringContainsString('Beta Person', $csv);
        $this->assertStringNotContainsString('Alpha Person', $csv);
    }
}
