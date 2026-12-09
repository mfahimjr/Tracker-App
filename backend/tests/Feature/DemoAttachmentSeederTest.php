<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoAttachmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoAttachmentSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_medical_slips_download(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);

        $leave = LeaveRequest::query()->where('attachment_name', DemoAttachmentSeeder::NAME)->firstOrFail();
        $this->assertSame(0, LeaveRequest::query()->where('attachment_name', DemoAttachmentSeeder::NAME)->whereNull('attachment_path')->count());

        $response = $this->actingAs($leave->user)->get("/api/v1/leaves/{$leave->id}/attachment")->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $response->streamedContent());
    }
}
