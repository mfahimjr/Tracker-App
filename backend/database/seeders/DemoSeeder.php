<?php

namespace Database\Seeders;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Enums\TaskPriority;
use App\Models\Project;
use App\Models\ProjectStageStatus;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskSubtask;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Deterministic synthetic data (spec 13, master prompt section 21).
 * Structure is fixed by the seed. Dates are offsets from today so the data stays recent.
 * Password is for local and demo use only.
 */
class DemoSeeder extends Seeder
{
    public const SEED = 20260101;

    public const PASSWORD = 'demo1234';

    private const GIVEN = [
        'Aiman', 'Balqis', 'Chen', 'Darwish', 'Elena', 'Farid', 'Grace', 'Hakim', 'Irdina', 'Jun',
        'Kavita', 'Lukman', 'Mei', 'Nadia', 'Omar', 'Priya', 'Qistina', 'Rafiq', 'Sofia', 'Tariq',
        'Umar', 'Vivian', 'Wei', 'Xander', 'Yasmin', 'Zack', 'Amira', 'Bryan', 'Caleb', 'Dian',
        'Evelyn', 'Faizal',
    ];

    private const FAMILY = [
        'Hassan', 'Lim', 'Tan', 'Rahman', 'Nair', 'Wong', 'Ismail', 'Kaur', 'Abdullah', 'Lee',
        'Yusof', 'Chong', 'Krishnan', 'Ahmad', 'Ng', 'Salleh', 'Pillai', 'Ong', 'Omar', 'Chin',
    ];

    private const EXAMPLE_NAMES = [
        'AI Workflow Automation Platform',
        'Digital Business Analytics Dashboard',
        'Smart Community Management System',
        'Enterprise Knowledge Assistant',
        'Customer Engagement Automation',
        'AI Training Management Portal',
        'Intelligent Document Search Platform',
        'Digital Attendance Management System',
        'Business Accelerator Dashboard',
        'Automated Reporting Platform',
    ];

    private const NAME_PREFIX = ['Smart', 'Unified', 'Cloud', 'Insight', 'Rapid'];

    private const NAME_NOUN = ['Inventory Portal', 'Scheduling Suite', 'Feedback Hub', 'Compliance Tracker'];

    public const CLIENTS = [
        'Aurora Logistics', 'Bayu Retail Group', 'Cendana Health', 'Delta Harbour Services', 'Eastwind Energy',
        'Fernhill Education', 'Garuda Foods', 'Highland Hospitality', 'Indigo Media', 'Jasmine Textiles',
        'Kelana Travel', 'Lumen Finance', 'Meridian Construction', 'Nusa Agritech', 'Orchid Pharma',
        'Pinnacle Insurance', 'Quartz Mining', 'Rimba Forestry', 'Sutera Fashion', 'Tiara Property',
        'Unity Telecom', 'Vista Automotive', 'Wira Security', 'Xylem Water Works', 'Zenith Manufacturing',
    ];

    private const VERBS = [
        'Draft', 'Review', 'Prepare', 'Confirm', 'Update', 'Test', 'Document', 'Schedule', 'Finalise', 'Present',
    ];

    private const OBJECTS = [
        'requirements summary', 'wireframes', 'data model', 'API integration', 'user training deck',
        'deployment checklist', 'status report', 'budget estimate', 'stakeholder feedback', 'security review',
        'test plan', 'handover notes', 'onboarding guide', 'risk register', 'demo script',
    ];

    /** Fixed profile order, 30 entries: 6 completed, 12 ongoing, 4 overdue, 4 upcoming, 4 on hold. */
    private const PROFILES = [
        'completed', 'ongoing', 'ongoing', 'overdue', 'upcoming', 'completed', 'ongoing', 'hold', 'overdue', 'ongoing',
        'ongoing', 'completed', 'hold', 'ongoing', 'upcoming', 'overdue', 'ongoing', 'completed', 'ongoing', 'upcoming',
        'hold', 'ongoing', 'completed', 'overdue', 'ongoing', 'upcoming', 'ongoing', 'completed', 'hold', 'ongoing',
    ];

    public function run(): void
    {
        // Never in production, even when run directly with db:seed --class: the accounts share a known password.
        if (app()->environment('production')) {
            return;
        }

        // Idempotent, so it also runs on a database seeded before Directories existed.
        $this->call(DirectoryFolderSeeder::class);

        // Seeding twice would duplicate data, so stop when the demo CEO already exists.
        $rng = new Randomizer(new Mt19937(self::SEED));
        $users = $this->buildUserPlan($rng);
        if (User::where('email', $users[0]['email'])->exists()) {
            return;
        }

        $today = CarbonImmutable::now('UTC')->startOfDay();
        $now = CarbonImmutable::now('UTC');

        DB::transaction(function () use ($rng, $users, $today, $now) {
            $hash = Hash::make(self::PASSWORD);
            $created = [];
            foreach ($users as $u) {
                $user = User::create([
                    'name' => $u['name'],
                    'email' => $u['email'],
                    'password' => $hash,
                    'is_active' => true,
                    'notification_settings' => [],
                ]);
                $user->assignRole($u['role']);
                $created[] = $user;
            }

            $leaders = array_slice($created, 0, 4); // CEO and Admins own projects
            $staff = array_slice($created, 4);
            $counts = $this->taskCounts($rng);

            foreach (self::PROFILES as $i => $profile) {
                $this->seedProject($rng, $i, $profile, $leaders, $staff, $counts[$i], $today, $now);
            }
            $this->seedPhase2Extras($today, $now);
        });
    }

    /** @return list<array{name:string,email:string,role:string}> */
    private function buildUserPlan(Randomizer $rng): array
    {
        $given = $rng->shuffleArray(self::GIVEN);
        $family = $rng->shuffleArray(self::FAMILY);
        $plan = [];
        $seen = [];
        for ($i = 0; $i < 30; $i++) {
            $g = $given[$i];
            $f = $family[($i * 7) % count($family)];
            $local = strtolower($g.'.'.$f);
            $email = $local.'@example.com';
            $n = 1;
            while (isset($seen[$email])) {
                $email = $local.(++$n).'@example.com';
            }
            $seen[$email] = true;
            $plan[] = [
                'name' => "$g $f",
                'email' => $email,
                'role' => $i === 0 ? 'CEO' : ($i <= 3 ? 'Admin' : 'Staff'),
            ];
        }

        return $plan;
    }

    /** @return list<int> 30 counts in 6..14 summing to exactly 300 */
    private function taskCounts(Randomizer $rng): array
    {
        $counts = [];
        for ($i = 0; $i < 30; $i++) {
            $counts[] = $rng->getInt(6, 14);
        }
        while (($diff = 300 - array_sum($counts)) !== 0) {
            $i = $rng->getInt(0, 29);
            if ($diff > 0 && $counts[$i] < 14) {
                $counts[$i]++;
            } elseif ($diff < 0 && $counts[$i] > 6) {
                $counts[$i]--;
            }
        }

        return $counts;
    }

    /**
     * @param  list<User>  $leaders
     * @param  list<User>  $staff
     */
    private function seedProject(
        Randomizer $rng, int $i, string $profile, array $leaders, array $staff, int $taskCount,
        CarbonImmutable $today, CarbonImmutable $now,
    ): void {
        // Dates by profile.
        switch ($profile) {
            case 'completed':
                $deadline = $today->subDays($rng->getInt(10, 120));
                $start = $deadline->subDays($rng->getInt(60, 150));
                break;
            case 'overdue':
                $deadline = $today->subDays($rng->getInt(3, 40));
                $start = $today->subDays($rng->getInt(90, 200));
                break;
            case 'upcoming':
                $start = $today->addDays($rng->getInt(7, 60));
                $deadline = $start->addDays($rng->getInt(60, 150));
                break;
            case 'hold':
                $start = $today->subDays($rng->getInt(30, 120));
                $deadline = $today->addDays($rng->getInt(15, 120));
                break;
            default: // ongoing
                $start = $today->subDays($rng->getInt(20, 120));
                $deadline = $today->addDays($rng->getInt(10, 120));
        }

        // Stages: Complete before k, active at k, Not started after. Rank never increases.
        $k = $rng->getInt(0, 9);
        $statuses = [];
        for ($s = 0; $s < 10; $s++) {
            $statuses[$s] = match ($profile) {
                'completed' => StageStatus::Complete,
                'upcoming' => $i % 8 < 4 ? StageStatus::NotSet : StageStatus::NotStarted,
                default => $s < $k ? StageStatus::Complete
                    : ($s === $k ? ($profile === 'hold' ? StageStatus::OnHold : StageStatus::InProgress) : StageStatus::NotStarted),
            };
        }
        if ($profile === 'upcoming') {
            $k = 0;
        }

        $name = $i < 10
            ? self::EXAMPLE_NAMES[$i]
            : self::NAME_PREFIX[($i - 10) % 5].' '.self::NAME_NOUN[intdiv($i - 10, 5)];

        $project = Project::create([
            'name' => $name,
            'client_name' => self::CLIENTS[$rng->getInt(0, count(self::CLIENTS) - 1)],
            'description' => "Synthetic demonstration project for $name.",
            'owner_id' => $leaders[$rng->getInt(0, count($leaders) - 1)]->id,
            'start_date' => $start->toDateString(),
            'deadline' => $deadline->toDateString(),
        ]);

        $memberCount = $rng->getInt(3, 6);
        $picked = array_slice($rng->shuffleArray($staff), 0, $memberCount);
        $memberIds = array_map(fn (User $u) => $u->id, $picked);
        $project->members()->sync(array_values(array_unique([...$memberIds, $project->owner_id])));
        $taskOwners = array_values(array_unique([...$memberIds, $project->owner_id]));

        foreach (LifecycleStage::ordered() as $stage) {
            ProjectStageStatus::create([
                'project_id' => $project->id,
                'stage' => $stage,
                'status' => $statuses[$stage->value],
            ]);
        }

        // Tasks.
        $span = $start->diffInDays($deadline) + ($profile === 'overdue' ? 14 : 0);
        $cutoff = $start->addDays((int) floor($span * ($k + 0.5) / 10));
        $priorities = TaskPriority::cases();
        for ($t = 0; $t < $taskCount; $t++) {
            $due = $start->addDays($rng->getInt(0, $span));
            $done = match ($profile) {
                'completed' => true,
                'upcoming' => false,
                default => $due->lessThan($cutoff) || $rng->getInt(1, 100) <= 60,
            };

            $completedAt = null;
            if ($done) {
                $limit = $due->addDays(3);
                if ($limit->greaterThan($today)) {
                    $limit = $today;
                }
                $days = max(0, (int) $start->diffInDays($limit));
                $completedAt = $start->addDays($rng->getInt(0, $days))
                    ->setTime($rng->getInt(9, 17), $rng->getInt(0, 59));
                if ($completedAt->greaterThan($now)) {
                    $completedAt = $now;
                }
            }

            Task::create([
                'project_id' => $project->id,
                'text' => self::VERBS[$rng->getInt(0, 9)].' '.self::OBJECTS[$rng->getInt(0, 14)],
                'owner_id' => $taskOwners[$rng->getInt(0, count($taskOwners) - 1)],
                'due_date' => $due->toDateString(),
                'priority' => $priorities[$rng->getInt(0, 2)],
                'completed_at' => $completedAt,
            ]);
        }
    }

    /**
     * tracker-2-phase2-extras: synthetic subtasks and comments, and completion dates for completed
     * projects spread over the last 12 months so the analytics charts have a trend. A separate
     * random stream keeps everything seeded above unchanged. Contact photos stay empty on purpose.
     */
    private function seedPhase2Extras(CarbonImmutable $today, CarbonImmutable $now): void
    {
        $rng = new Randomizer(new Mt19937(self::SEED + 2));
        $notes = ['Looks good to me.', 'Waiting on the client for this.', 'Done, please review.', 'Moved the due date after the call.', 'Need one more round of feedback.'];
        $steps = ['Collect inputs', 'Draft the first version', 'Internal review', 'Send to client', 'Apply feedback'];

        foreach (Project::with(['tasks', 'members', 'stageStatuses'])->orderBy('id')->get() as $project) {
            $memberIds = $project->members->pluck('id')->all();
            foreach ($project->tasks as $n => $task) {
                if ($n % 3 === 0) {
                    foreach (array_slice($rng->shuffleArray($steps), 0, $rng->getInt(2, 4)) as $position => $text) {
                        TaskSubtask::create(['task_id' => $task->id, 'text' => $text, 'done' => $task->completed_at !== null && $rng->getInt(0, 9) < 8, 'position' => $position]);
                    }
                }
                if ($n % 5 === 0 && $memberIds !== []) {
                    for ($c = $rng->getInt(1, 3); $c > 0; $c--) {
                        TaskComment::create(['task_id' => $task->id, 'user_id' => $memberIds[$rng->getInt(0, count($memberIds) - 1)], 'body' => $notes[$rng->getInt(0, count($notes) - 1)]]);
                    }
                }
            }
            if ($project->stageStatuses->isNotEmpty() && $project->stageStatuses->every(fn ($r) => $r->status === StageStatus::Complete)) {
                $done = $today->subDays($rng->getInt(5, 355))->setTime(12, 0);
                ProjectStageStatus::where('project_id', $project->id)->toBase()->update(['updated_at' => min($done, $now)]);
            }
        }
    }
}
