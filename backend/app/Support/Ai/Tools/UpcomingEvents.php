<?php

namespace App\Support\Ai\Tools;

use App\Models\User;
use App\Support\CalendarEvents;
use Carbon\CarbonImmutable;

class UpcomingEvents implements AiTool
{
    public function __construct(private readonly CalendarEvents $events) {}

    public function name(): string
    {
        return 'upcoming_events';
    }

    public function description(): string
    {
        return "Calendar events from today for the next N days (default 7): project dates, action items due, approved leave, the user's reminders and meetings.";
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => [
            'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 31],
        ], 'additionalProperties' => false];
    }

    public function managersOnly(): bool
    {
        return false;
    }

    public function run(User $user, array $input): array
    {
        $today = CarbonImmutable::now(config('app.display_timezone'));
        $days = (int) ($input['days'] ?? 7);
        $events = array_slice($this->events->between($user, $today->toDateString(), $today->addDays($days)->toDateString()), 0, 40);

        return [
            'summary' => $events === [] ? "Nothing on the calendar in the next {$days} days." : "On the calendar in the next {$days} days:",
            'items' => array_map(fn (array $e) => [
                'date' => $e['date'], 'time' => $e['time'] ?? null, 'type' => $e['type'], 'title' => $e['title'],
                'label' => $e['date'].(isset($e['time']) ? ' '.$e['time'] : '').' · '.str_replace('_', ' ', $e['type']).' · '.$e['title'],
            ], $events),
        ];
    }
}
