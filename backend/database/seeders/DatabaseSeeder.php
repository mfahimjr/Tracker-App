<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Roles always. Synthetic demo data never in production (spec 13.9).
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        if (app()->environment('production')) {
            return;
        }

        // Drop the old prototype accounts (spec 13.8).
        User::where('email', 'like', '%@pepper.my')
            ->orWhere('email', 'siti@cloudco.my')
            ->get()
            ->each->delete();

        $this->call(DemoSeeder::class);
        // Separate seeder, so a database seeded before these modules existed still gets their data.
        $this->call(OperationsSeeder::class);
        $this->call(DemoAttachmentSeeder::class);
        $this->call(EngagementSeeder::class);
        $this->call(FinanceSeeder::class);
        $this->call(DirectoryFolderSeeder::class);
    }
}
