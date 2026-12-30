<?php

namespace Database\Seeders;

use App\Enums\AnnouncementStatus;
use App\Enums\ContactGroup;
use App\Enums\LeaveAction;
use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\LocationVerification;
use App\Enums\WorkPlace;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\Contact;
use App\Models\LeaveApproval;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\LeaveDays;
use App\Support\LocationVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Deterministic synthetic data for leave, attendance, relations and announcements
 * (master prompt section 21). Runs after DemoSeeder and reuses its users and projects.
 * It has its own seed so the project data DemoSeeder produces is unchanged.
 * Every person, organisation, coordinate and phone number here is fictional.
 */
class OperationsSeeder extends Seeder
{
    public const SEED = 20260202;

    private const SITES = [
        ['Pepper Labs HQ (demo)', 'Level 8, Synthetic Tower, Kuala Lumpur', 3.1478, 101.6953, 200, true],
        ['Aurora Logistics hub (demo)', 'Shah Alam, Selangor', 3.0733, 101.5185, 300, false],
        ['Meridian Construction site (demo)', 'Cyberjaya, Selangor', 2.9213, 101.6559, 300, false],
        ['Cendana Health campus (demo)', 'Petaling Jaya, Selangor', 3.1073, 101.6067, 250, false],
    ];

    private const EXTERNAL_GIVEN = [
        'Adam', 'Bella', 'Carmen', 'Danial', 'Erin', 'Fikri', 'Gina', 'Haris', 'Ivy', 'Jasper',
        'Khairul', 'Lina', 'Marcus', 'Nora', 'Oscar', 'Puteri', 'Rizal', 'Shanti', 'Theo', 'Ummi',
    ];

    private const EXTERNAL_FAMILY = [
        'Aziz', 'Bakar', 'Chua', 'Devan', 'Foo', 'Ghani', 'Ho', 'Iskandar', 'Jalil', 'Kong',
        'Low', 'Mohan', 'Nordin', 'Phang', 'Razak', 'Sim', 'Teo', 'Wan', 'Yap', 'Zain',
    ];

    private const CLIENT_TITLES = [
        'Chief Executive Officer', 'Head of Operations', 'IT Director', 'Digital Transformation Lead',
        'Procurement Manager', 'Head of Customer Experience', 'Chief Technology Officer', 'Finance Director',
    ];

    private const PARTNERS = [
        'Kopi Cloud Hosting', 'Lantern Data Labs', 'Monsoon UX Studio', 'Nimbus Training Academy',
        'Orbit Security Advisory', 'Padi Analytics', 'Quill Content Works', 'Rantau Integration Partners',
        'Selasih Legal Advisory', 'Teratai Events', 'Ubin Hardware Supply', 'Varuna Venue Rentals',
        'Wau Media Production', 'Xenon Cloud Brokers', 'Yuzu Translation Services', 'Zamrud Research Group',
        'Angsana Audit Associates', 'Bunga Raya Logistics', 'Cempaka Print House', 'Durian Devworks',
    ];

    private const PARTNER_TITLES = [
        'Account Manager', 'Partnership Lead', 'Solutions Architect', 'Managing Partner', 'Business Development Manager',
    ];

    private const ANNOUNCEMENTS = [
        ['Lunch&Learn sessions this quarter', 'Project leads, please confirm your Lunch&Learn dates with the client by Friday.'],
        ['Office closed for maintenance', 'The office will be closed on Saturday for electrical maintenance. Work from home if needed.'],
        ['New expense submission process', 'Upload receipts to the Transactions page within seven days of purchase.'],
        ['Welcome our new team members', 'Please welcome the three new engineers joining the delivery team this month.'],
        ['Quarterly town hall', 'The quarterly town hall is on the last Thursday of the month at 3 pm in the main room.'],
        ['Security reminder', 'Lock your screen when away from your desk and never share passwords over chat.'],
        ['Client workshop schedule', 'Workflow presentation workshops are now on the shared calendar.'],
        ['Parking arrangements', 'Visitor parking bays are reserved for client meetings. Book them with the front desk.'],
        ['Training budget open', 'Each team member may request one external course this half year.'],
        ['CFA paper template updated', 'Use the new CFA paper template in Directories for all new submissions.'],
        ['Fire drill next week', 'A fire drill will take place on Wednesday at 10 am. Follow the wardens.'],
        ['Holiday leave planning', 'Submit year-end leave applications early so we can plan relief cover.'],
        ['New meeting room booking', 'Meeting rooms are now booked through the shared calendar.'],
        ['Hackathon sign-up', 'The internal AI hackathon is open for sign-up. Teams of three to five.'],
        ['Network upgrade', 'Wi-Fi will be upgraded on Sunday. Expect short interruptions.'],
        ['Immersion week guidelines', 'Read the immersion checklist before visiting client sites.'],
        ['Recycling drive', 'Bring old electronics to the pantry collection box this month.'],
        ['Updated travel guidelines', 'Book client site travel at least three working days ahead.'],
        ['Team building day', 'Team building day is planned for next month. Vote for the activity.'],
        ['Document naming convention', 'Name project files as PRJ-code, document type and version.'],
        ['Pantry refresh', 'The pantry has new coffee and tea options. Please keep it tidy.'],
        ['Mentoring programme', 'Senior staff can volunteer as mentors for the new joiners.'],
        ['Year-end closing', 'Finance closes the books on the 20th. Submit pending invoices before then.'],
        ['Client feedback survey', 'Ask your clients to complete the satisfaction survey after each milestone.'],
        ['Wellness talk', 'A wellness talk on healthy work habits is on Friday at lunch.'],
    ];

    private const LEAVE_REASONS = [
        'Annual' => ['Family trip', 'Personal matters', 'Wedding in the family', 'Year-end holiday', 'Moving house'],
        'Medical' => ['Medical appointment', 'Unwell, clinic visit', 'Follow-up check-up'],
        'Unpaid' => ['Extended family visit', 'Personal study leave'],
        'Replacement' => ['Replacement for weekend client event', 'Replacement for Lunch&Learn on Saturday'],
    ];

    /** @var array<int, array<string, true>> holding-request days by user id, for seedLeave() */
    private array $leaveBooked = [];

    /** @var array<int, array<int, array<string, float>>> holding-request days by user id, year and type */
    private array $leaveUsed = [];

    /** @var array<int, array<string, true>> approved full-day leave days by user id */
    private array $leaveApprovedDays = [];

    public function run(): void
    {
        // Never in production, even when run directly with db:seed --class (spec 15.10).
        if (app()->environment('production')) {
            return;
        }
        if (Contact::query()->exists() || WorkLocation::query()->exists()) {
            return;
        }
        $users = User::query()->where('email', 'like', '%@example.com')->orderBy('id')->get()->values();
        if ($users->isEmpty()) {
            return;
        }

        $rng = new Randomizer(new Mt19937(self::SEED));
        $tz = config('app.display_timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();

        DB::transaction(function () use ($rng, $users, $today) {
            $sites = $this->seedSites();
            $entitlements = $this->seedEntitlements($users, $today);
            $leave = $this->seedLeave($rng, $users, $today, $entitlements);
            $this->seedAttendance($rng, $users, $sites, $leave, $today);
            $this->seedContacts($rng, $users);
            $this->seedAnnouncements($rng, $users, $today);
        });
    }

    /** @return list<WorkLocation> */
    private function seedSites(): array
    {
        return array_map(fn (array $s) => WorkLocation::create([
            'name' => $s[0], 'address' => $s[1], 'latitude' => $s[2], 'longitude' => $s[3],
            'radius_m' => $s[4], 'is_office' => $s[5],
        ]), self::SITES);
    }

    /** @return array<int, array<int, array<string, float>>> days by user id, year and type */
    private function seedEntitlements($users, CarbonImmutable $today): array
    {
        $created = [];
        foreach ($users as $i => $user) {
            foreach ([$today->year, $today->year + 1] as $year) {
                foreach (LeaveEntitlement::DEFAULTS as $type => $days) {
                    // Leaders get two extra annual days (synthetic policy).
                    $extra = $type === 'Annual' && $i < 4 ? 2 : 0;
                    LeaveEntitlement::create(['user_id' => $user->id, 'year' => $year, 'type' => $type, 'days' => $days + $extra]);
                    $created[$user->id][$year][$type] = (float) ($days + $extra);
                }
            }
        }

        return $created;
    }

    /**
     * 60 applications from 60 days ago to 45 days ahead. No overlaps among one applicant's
     * holding requests, and capped types stay within the applicant's entitlement (spec 15.4, 15.5).
     * A planned set comes first so the demo always has leave today, a Staffing_Conflict and a
     * Pending Overlap whatever the random draw (spec 15.2, 15.7); random applications fill the rest.
     *
     * @param  array<int, array<int, array<string, float>>>  $entitlements
     * @return array<int, array<string, true>> approved full-day leave days by user id
     */
    private function seedLeave(Randomizer $rng, $users, CarbonImmutable $today, array $entitlements): array
    {
        $staff = $users->slice(1)->values(); // the CEO does not apply in the demo
        $managers = $users->slice(0, 4)->values();
        $this->leaveBooked = [];
        $this->leaveUsed = [];
        $this->leaveApprovedDays = [];

        $made = 0;
        foreach ($this->plannedLeave($rng, $staff, $today) as [$user, $type, $period, $start, $end, $status]) {
            $holding = $status === LeaveStatus::Pending || $status === LeaveStatus::Approved;
            if ($this->leaveFits($user, $type, $period, $start, $end, $entitlements, $holding)) {
                $this->createLeave($rng, $user, $type, $period, $start, $end, $status, $staff, $managers);
                $made++;
            }
        }

        while ($made < 60) {
            $user = $staff[$rng->getInt(0, $staff->count() - 1)];
            $roll = $rng->getInt(1, 100);
            $type = match (true) {
                $roll <= 55 => LeaveType::Annual,
                $roll <= 80 => LeaveType::Medical,
                $roll <= 92 => LeaveType::Replacement,
                default => LeaveType::Unpaid,
            };
            $start = $today->addDays($rng->getInt(-60, 45));
            if ($start->isWeekend()) {
                continue;
            }
            $period = $type === LeaveType::Annual && $rng->getInt(1, 100) <= 70
                ? LeavePeriod::Full
                : [LeavePeriod::Full, LeavePeriod::AM, LeavePeriod::PM][$rng->getInt(0, 2)];
            $length = $period === LeavePeriod::Full && $type === LeaveType::Annual ? $rng->getInt(1, 4) : 1;
            $end = $start->addDays($length - 1);
            // Checked as if holding: a later Rejected/Cancelled draw only makes it stricter.
            if (! $this->leaveFits($user, $type, $period, $start, $end, $entitlements, true)) {
                continue;
            }

            $status = $start->lessThan($today)
                ? ($rng->getInt(1, 100) <= 85 ? LeaveStatus::Approved : ($rng->getInt(0, 1) ? LeaveStatus::Rejected : LeaveStatus::Cancelled))
                : ($rng->getInt(1, 100) <= 55 ? LeaveStatus::Pending : LeaveStatus::Approved);
            $this->createLeave($rng, $user, $type, $period, $start, $end, $status, $staff, $managers);
            $made++;
        }

        return $this->leaveApprovedDays;
    }

    /**
     * Applications that make the demo show every case regardless of the random draw.
     * All are single weekday requests except the one covering today, which spans the weekend
     * when today is Saturday or Sunday. Single-day requests always sit inside one calendar year,
     * so near year end the conflict date may fall in January; entitlement rows exist for next year.
     *
     * @return list<array{0: User, 1: LeaveType, 2: LeavePeriod, 3: CarbonImmutable, 4: CarbonImmutable, 5: LeaveStatus}>
     */
    private function plannedLeave(Randomizer $rng, $staff, CarbonImmutable $today): array
    {
        $pool = $rng->shuffleArray($staff->all());
        $threshold = (int) config('leave.staffing_threshold');
        if ($threshold + 1 > count($pool)) {
            $this->command?->warn(sprintf(
                'Only %d seeded applicants for a staffing threshold of %d: the demo leave has no Staffing_Conflict.',
                count($pool), $threshold,
            ));
        }
        // Four more planned requests follow, all inside the 60.
        $size = min($threshold + 1, count($pool), 56);
        $types = [LeaveType::Annual, LeaveType::Medical, LeaveType::Replacement, LeaveType::Unpaid];
        $periods = [LeavePeriod::Full, LeavePeriod::AM, LeavePeriod::PM];
        $plan = [];

        // Staffing_Conflict (spec 9.5): more than the threshold of distinct applicants on one
        // weekday 3 to 5 days ahead. The Pending ones also overlap the others (spec 9.4).
        $conflictDay = $this->nearestWeekday($today->addDays(3), 1);
        for ($k = 0; $k < $size; $k++) {
            $status = $k % 2 === 0 ? LeaveStatus::Pending : LeaveStatus::Approved;
            $plan[] = [$pool[$k], $types[$k % 4], $periods[$k % 3], $conflictDay, $conflictDay, $status];
        }

        // Leave today, plus a Pending request of another applicant on the same days.
        [$from, $to] = $this->spanCovering($today);
        $plan[] = [$pool[$size % count($pool)], LeaveType::Annual, LeavePeriod::Full, $from, $to, LeaveStatus::Approved];
        $plan[] = [$pool[($size + 1) % count($pool)], LeaveType::Annual, LeavePeriod::Full, $from, $to, LeaveStatus::Pending];

        // Closed requests in the past so Rejected and Cancelled always appear.
        $past = $this->nearestWeekday($today->subDays(10), -1);
        $plan[] = [$pool[$rng->getInt(0, count($pool) - 1)], LeaveType::Annual, LeavePeriod::Full, $past, $past, LeaveStatus::Rejected];
        $plan[] = [$pool[$rng->getInt(0, count($pool) - 1)], LeaveType::Unpaid, LeavePeriod::AM, $past, $past, LeaveStatus::Cancelled];

        return $plan;
    }

    /** The day itself if it is a weekday, else the next ($step 1) or previous ($step -1) weekday. */
    private function nearestWeekday(CarbonImmutable $day, int $step): CarbonImmutable
    {
        while ($day->isWeekend()) {
            $day = $day->addDays($step);
        }

        return $day;
    }

    /**
     * Today on a weekday; on a weekend, Friday to Monday clamped to today's year, which still
     * includes at least one weekday.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function spanCovering(CarbonImmutable $today): array
    {
        if (! $today->isWeekend()) {
            return [$today, $today];
        }
        $from = $this->nearestWeekday($today, -1);
        $to = $this->nearestWeekday($today, 1);

        return [
            $from->year === $today->year ? $from : $today->startOfYear(),
            $to->year === $today->year ? $to : $today->endOfYear()->startOfDay(),
        ];
    }

    /**
     * Whether the request is valid on its own (one calendar year, not weekend-only) and, for a
     * holding request, neither overlaps the applicant's own holding requests nor exceeds the
     * entitlement of a capped type. Stricter than the API: an AM and a PM on the same day clash too.
     *
     * @param  array<int, array<int, array<string, float>>>  $entitlements
     */
    private function leaveFits(User $user, LeaveType $type, LeavePeriod $period, CarbonImmutable $start, CarbonImmutable $end, array $entitlements, bool $holding): bool
    {
        $days = LeaveDays::count($start, $end, $period);
        if ($end->lessThan($start) || $start->year !== $end->year || $days <= 0) {
            return false;
        }
        if (! $holding) {
            return true;
        }
        for ($d = $start; $d->lessThanOrEqualTo($end); $d = $d->addDay()) {
            if (isset($this->leaveBooked[$user->id][$d->toDateString()])) {
                return false;
            }
        }
        $cap = $entitlements[$user->id][$start->year][$type->value] ?? LeaveEntitlement::DEFAULTS[$type->value] ?? null;
        $used = $this->leaveUsed[$user->id][$start->year][$type->value] ?? 0.0;

        return $cap === null || $used + $days <= $cap;
    }

    private function createLeave(Randomizer $rng, User $user, LeaveType $type, LeavePeriod $period, CarbonImmutable $start, CarbonImmutable $end, LeaveStatus $status, $staff, $managers): void
    {
        $days = [];
        for ($d = $start; $d->lessThanOrEqualTo($end); $d = $d->addDay()) {
            $days[] = $d->toDateString();
        }
        $leaveDays = LeaveDays::count($start, $end, $period);

        $deciders = $managers->filter(fn (User $m) => $m->id !== $user->id)->values();
        $decider = $deciders[$rng->getInt(0, $deciders->count() - 1)];
        // Submitted 3 to 20 days before the start date, or before today for future leave, and decided
        // 2 to 48 hours later. Both fall before today, so no history entry postdates the seeding (spec 15.6).
        $appliedBefore = $start->min(CarbonImmutable::now(config('app.display_timezone'))->startOfDay());
        $submitted = $appliedBefore->subDays($rng->getInt(3, 20))->setTime($rng->getInt(9, 17), $rng->getInt(0, 59));
        $decidedAt = $submitted->addHours($rng->getInt(2, 48));
        $closed = $status !== LeaveStatus::Pending;
        $relief = $rng->getInt(1, 100) <= 60 ? $staff[$rng->getInt(0, $staff->count() - 1)] : null;
        $reasonList = self::LEAVE_REASONS[$type->value];

        $leave = LeaveRequest::create([
            'user_id' => $user->id,
            'type' => $type,
            'period' => $period,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days' => $leaveDays,
            'reason' => $reasonList[$rng->getInt(0, count($reasonList) - 1)],
            'attachment_name' => $type === LeaveType::Medical ? 'medical-slip-demo.pdf' : null,
            'relief_user_id' => $relief && $relief->id !== $user->id ? $relief->id : null,
            'status' => $status,
            'decided_by' => in_array($status, [LeaveStatus::Approved, LeaveStatus::Rejected], true) ? $decider->id : null,
            'decided_at' => in_array($status, [LeaveStatus::Approved, LeaveStatus::Rejected], true) ? $decidedAt->utc() : null,
        ]);
        $leave->timestamps = false;
        $leave->forceFill(['created_at' => $submitted->utc(), 'updated_at' => ($closed ? $decidedAt : $submitted)->utc()])->save();

        LeaveApproval::create(['leave_request_id' => $leave->id, 'actor_id' => $user->id, 'action' => LeaveAction::Submitted])
            ->forceFill(['created_at' => $submitted->utc()])->save();
        if ($closed) {
            $action = match ($status) {
                LeaveStatus::Approved => LeaveAction::Approved,
                LeaveStatus::Rejected => LeaveAction::Rejected,
                default => LeaveAction::Cancelled,
            };
            LeaveApproval::create([
                'leave_request_id' => $leave->id,
                'actor_id' => $status === LeaveStatus::Cancelled ? $user->id : $decider->id,
                'action' => $action,
                'note' => $status === LeaveStatus::Rejected ? 'Clashes with a client deadline. Please pick other dates.' : null,
            ])->forceFill(['created_at' => $decidedAt->utc()])->save();
        }

        if ($status === LeaveStatus::Pending || $status === LeaveStatus::Approved) {
            foreach ($days as $day) {
                $this->leaveBooked[$user->id][$day] = true;
            }
            $year = $start->year;
            $this->leaveUsed[$user->id][$year][$type->value] = ($this->leaveUsed[$user->id][$year][$type->value] ?? 0.0) + $leaveDays;
        }
        if ($status === LeaveStatus::Approved && $period === LeavePeriod::Full) {
            foreach ($days as $day) {
                $this->leaveApprovedDays[$user->id][$day] = true;
            }
        }
    }

    /**
     * About 700 records: 25 working days before today for every user, skipping approved full-day
     * leave and a few absences, plus today's clock-ins that have already happened.
     *
     * @param  list<WorkLocation>  $sites
     * @param  array<int, array<string, true>>  $leave
     */
    private function seedAttendance(Randomizer $rng, $users, array $sites, array $leave, CarbonImmutable $today): void
    {
        $office = $sites[0];
        $clientSites = array_slice($sites, 1);
        $now = CarbonImmutable::now(config('app.display_timezone'));
        $verifier = new LocationVerifier;

        $days = [];
        for ($d = $today->subDay(); count($days) < 25; $d = $d->subDay()) {
            if (! $d->isWeekend()) {
                $days[] = $d;
            }
        }
        if (! $today->isWeekend()) {
            $days[] = $today;
        }

        $rows = [];
        foreach (array_reverse($days) as $day) {
            foreach ($users as $user) {
                if (isset($leave[$user->id][$day->toDateString()]) || $rng->getInt(1, 100) <= 7) {
                    continue;
                }
                $in = $day->setTime(8, 0)->addMinutes($rng->getInt(0, 105));
                if ($in->greaterThan($now)) {
                    continue;
                }
                $out = $in->addMinutes($rng->getInt(480, 570));
                $open = $out->greaterThan($now);

                $roll = $rng->getInt(1, 100);
                $place = $roll <= 60 ? WorkPlace::Office : ($roll <= 85 ? WorkPlace::Home : WorkPlace::OnSite);
                $site = match ($place) {
                    WorkPlace::Office => $office,
                    WorkPlace::OnSite => $clientSites[$rng->getInt(0, count($clientSites) - 1)],
                    default => null,
                };

                // Mostly inside the geofence; a few outside it or with poor accuracy.
                $quality = $rng->getInt(1, 100);
                $offset = $quality <= 5 ? $rng->getInt(350, 900) : $rng->getInt(0, 120);
                $bearing = deg2rad($rng->getInt(0, 359));
                $base = $site ? [$site->latitude, $site->longitude] : [3.0 + $rng->getInt(0, 3000) / 10000, 101.5 + $rng->getInt(0, 3000) / 10000];
                $lat = round($base[0] + ($offset * cos($bearing)) / 111_320, 7);
                $lng = round($base[1] + ($offset * sin($bearing)) / (111_320 * cos(deg2rad($base[0]))), 7);
                $accuracy = $quality > 97 ? $rng->getInt(150, 400) : $rng->getInt(5, 40);
                $link = $place === WorkPlace::OnSite ? sprintf('https://www.google.com/maps?q=%.6f,%.6f', $site->latitude, $site->longitude) : null;

                $check = $verifier->verify($place, $lat, $lng, $accuracy, $link, $site);
                $reviewed = $check['verification'] !== LocationVerification::Verified && ! $open && $rng->getInt(1, 100) <= 50;

                $rows[] = [
                    'user_id' => $user->id,
                    'place' => $place->value,
                    'work_location_id' => $check['work_location_id'],
                    'site_name' => null,
                    'clock_in_at' => $in->utc()->toDateTimeString(),
                    'clock_out_at' => $open ? null : $out->utc()->toDateTimeString(),
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'accuracy_m' => $accuracy,
                    'distance_m' => $check['distance_m'],
                    'map_link' => $link,
                    'verification' => $check['verification']->value,
                    'review_note' => $reviewed ? 'Confirmed with the employee: working from the client car park.' : null,
                    'reviewed_by' => $reviewed ? $users[1]->id : null,
                    'reviewed_at' => $reviewed ? $out->addHour()->utc()->toDateTimeString() : null,
                    'created_at' => $in->utc()->toDateTimeString(),
                    'updated_at' => ($open ? $in : $out)->utc()->toDateTimeString(),
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            AttendanceRecord::query()->insert($chunk);
        }
    }

    private function seedContacts(Randomizer $rng, $users): void
    {
        $phone = fn (int $n) => sprintf('+60 00-000 %04d', $n); // placeholder, not dialable
        $n = 0;

        foreach ($users as $i => $user) {
            Contact::create([
                'group' => ContactGroup::Staff,
                'name' => $user->name,
                'designation' => $i === 0 ? 'Chief Executive Officer' : ($i <= 3 ? 'Operations Admin' : ['Consultant', 'Engineer', 'Analyst', 'Project Coordinator'][$i % 4]),
                'department' => $i <= 3 ? 'Management' : ['Delivery', 'Engineering', 'Training'][$i % 3],
                'phone' => $phone(++$n),
                'email' => $user->email,
                'organisation' => 'Pepper Labs Sdn Bhd',
                'created_by' => $users[1]->id,
            ]);
        }

        $people = [];
        foreach (self::EXTERNAL_GIVEN as $g) {
            foreach (self::EXTERNAL_FAMILY as $f) {
                $people[] = [$g, $f];
            }
        }
        $people = $rng->shuffleArray($people);
        $managers = $users->slice(0, 4)->values();
        $now = CarbonImmutable::now('UTC');

        $external = [];
        foreach (DemoSeeder::CLIENTS as $org) {
            $external[] = [ContactGroup::Client, $org, self::CLIENT_TITLES];
        }
        foreach (self::PARTNERS as $org) {
            $external[] = [ContactGroup::Partner, $org, self::PARTNER_TITLES];
        }

        foreach ($external as $k => [$group, $org, $titles]) {
            [$g, $f] = $people[$k];
            $slug = strtolower(preg_replace('/[^a-z]+/i', '-', $org));
            $contact = Contact::create([
                'group' => $group,
                'name' => "$g $f",
                'designation' => $titles[$rng->getInt(0, count($titles) - 1)],
                'department' => $group === ContactGroup::Client ? 'Management' : 'Partnerships',
                'phone' => $phone(++$n),
                'email' => strtolower("$g.$f").'@example.com',
                'organisation' => $org,
                'website' => 'https://'.trim($slug, '-').'.example.com',
                'address' => ['Kuala Lumpur', 'Petaling Jaya', 'Shah Alam', 'Cyberjaya', 'Johor Bahru', 'George Town'][$rng->getInt(0, 5)],
                'tags' => array_values(array_slice($rng->shuffleArray(['key account', 'decision maker', 'technical', 'finance', 'training']), 0, $rng->getInt(0, 2))),
                'manager_id' => $managers[$rng->getInt(0, $managers->count() - 1)]->id,
                'created_by' => $users[1]->id,
                'last_interaction_at' => $now->subDays($rng->getInt(1, 90)),
            ]);
            if ($group === ContactGroup::Client) {
                $contact->projects()->sync(Project::query()->where('client_name', $org)->pluck('id'));
            }
        }
    }

    private function seedAnnouncements(Randomizer $rng, $users, CarbonImmutable $today): void
    {
        $managers = $users->slice(0, 4)->values();
        foreach (self::ANNOUNCEMENTS as $i => [$title, $body]) {
            // 18 approved (3 pinned, 2 scheduled), 5 pending, 2 rejected.
            $status = $i < 18 ? AnnouncementStatus::Approved : ($i < 23 ? AnnouncementStatus::Pending : AnnouncementStatus::Rejected);
            $author = $users[$rng->getInt(0, $users->count() - 1)];
            $created = $today->subDays(($i < 18 ? $i * 3 : ($i - 18)) + $rng->getInt(0, 2))->setTime($rng->getInt(9, 17), 0);
            $now = CarbonImmutable::now(config('app.display_timezone'));
            if ($created->greaterThan($now)) {
                $created = $now->subHours(1);
            }
            $decider = $managers[$rng->getInt(0, $managers->count() - 1)];

            $a = Announcement::create([
                'title' => $title,
                'body' => $body,
                'author_id' => $author->id,
                'status' => $status,
                'pinned' => $i < 3,
                'publish_at' => in_array($i, [3, 4], true) ? $today->addDays(3 + $i)->toDateString() : null,
                'decided_by' => $status === AnnouncementStatus::Pending ? null : $decider->id,
                'decided_at' => $status === AnnouncementStatus::Pending ? null : $created->addHours(3)->utc(),
            ]);
            $a->timestamps = false;
            $a->forceFill(['created_at' => $created->utc(), 'updated_at' => $created->utc()])->save();
        }
    }
}
