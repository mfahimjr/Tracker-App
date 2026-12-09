<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Spec 11.9: no Restricted_Data (reason, notes, attachment name) and no Attachment content
 * may reach the activity log or the application log.
 */
class LeaveRestrictedDataLoggingTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'SENTINEL-REASON-7f3a9c';

    private const NOTES = 'SENTINEL-NOTES-2b8e41';

    private const FILE_NAME = 'SENTINEL-FILENAME-c91d07';

    private const FILE_CONTENT = 'SENTINEL-CONTENT-5e60fa';

    private const UPDATED_REASON = 'SENTINEL-REASON-UPDATED-d4417b';

    private const UPDATED_NOTES = 'SENTINEL-NOTES-UPDATED-8a2c3e';

    private const UPDATED_FILE_NAME = 'SENTINEL-FILENAME-UPDATED-19bf62';

    private const UPDATED_FILE_CONTENT = 'SENTINEL-CONTENT-UPDATED-e07d55';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2030-03-04 02:00:00');
        CarbonImmutable::setTestNow('2030-03-04 02:00:00');
        $this->seed(RoleSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function pdf(string $name, string $marker): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name.'.pdf', "%PDF-1.4\n% {$marker}\n%%EOF\n");
    }

    public function test_submission_update_and_decision_log_no_restricted_data_or_attachment_content(): void
    {
        Storage::fake('local');

        /** @var list<string> $appLog */
        $appLog = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$appLog): void {
            $appLog[] = $event->level.' '.$event->message.' '.json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
        });

        $staff = $this->userWithRole('Staff');
        $manager = $this->userWithRole('CEO');
        $payload = ['type' => 'Medical', 'period' => 'Full', 'from' => '2030-03-05', 'to' => '2030-03-05'];

        $id = $this->actingAs($staff)->post('/api/v1/leaves', $payload + [
            'reason' => self::REASON,
            'notes' => self::NOTES,
            'attachment' => $this->pdf(self::FILE_NAME, self::FILE_CONTENT),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.attachment_name', self::FILE_NAME.'.pdf')
            ->json('data.id');

        // Multipart bodies are only parsed on POST, so the edit uses method spoofing.
        $this->actingAs($staff)->post("/api/v1/leaves/{$id}", $payload + [
            '_method' => 'PUT',
            'to' => '2030-03-06',
            'reason' => self::UPDATED_REASON,
            'notes' => self::UPDATED_NOTES,
            'attachment' => $this->pdf(self::UPDATED_FILE_NAME, self::UPDATED_FILE_CONTENT),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.attachment_name', self::UPDATED_FILE_NAME.'.pdf');

        $this->actingAs($manager)->postJson("/api/v1/leaves/{$id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'Approved');

        // Guard against a vacuous pass: create, update and status change were all audited.
        $activities = Activity::query()->get();
        $this->assertGreaterThanOrEqual(3, $activities->count());

        $sentinels = [
            self::REASON, self::NOTES, self::FILE_NAME, self::FILE_CONTENT,
            self::UPDATED_REASON, self::UPDATED_NOTES, self::UPDATED_FILE_NAME, self::UPDATED_FILE_CONTENT,
        ];

        foreach ($activities as $activity) {
            // Every column (description, properties, attribute changes) as stored.
            $row = json_encode($activity->getAttributes(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            foreach ($sentinels as $sentinel) {
                $this->assertStringNotContainsString($sentinel, $row, "Activity #{$activity->id} leaks {$sentinel}.");
            }
            $this->assertStringNotContainsString('attachment', strtolower((string) $activity->properties), "Activity #{$activity->id} logs attachment fields.");
        }

        foreach ($appLog as $entry) {
            foreach ($sentinels as $sentinel) {
                $this->assertStringNotContainsString($sentinel, $entry, "Application log leaks {$sentinel}.");
            }
        }
    }
}
