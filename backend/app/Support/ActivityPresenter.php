<?php

namespace App\Support;

use App\Enums\LifecycleStage;
use App\Models\Project;
use App\Models\ProjectStageStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * tracker-2-phase2-extras, requirement 4.4. Builds activity text at request time from stored
 * identifiers, so a renamed user shows the current name and a deleted subject shows "Unavailable".
 * Loads each record type once per page.
 */
class ActivityPresenter
{
    public const UNAVAILABLE = 'Unavailable';

    /** @var Collection<int, User> */
    private Collection $users;

    /** @var array<string, Collection<int, mixed>> */
    private array $subjects = [];

    /**
     * @param  iterable<Activity>  $activities
     */
    public function __construct(iterable $activities)
    {
        $userIds = [];
        $ids = ['project' => [], 'stage' => [], 'task' => []];
        foreach ($activities as $a) {
            $userIds[] = $a->causer_id;
            $userIds[] = $a->properties['user_id'] ?? null;
            foreach (['attributes', 'old'] as $bag) {
                $userIds[] = $a->attribute_changes[$bag]['owner_id'] ?? null;
            }
            $kind = $this->kind($a);
            if ($kind) {
                $ids[$kind][] = (int) $a->subject_id;
            }
        }
        $this->users = User::query()->whereKey(array_values(array_filter(array_unique($userIds))))->get(['id', 'name'])->keyBy('id');
        $this->subjects = [
            'project' => Project::query()->findMany($ids['project'], ['id', 'name'])->keyBy('id'),
            'stage' => ProjectStageStatus::query()->findMany($ids['stage'], ['id', 'project_id', 'stage'])->keyBy('id'),
            'task' => Task::query()->findMany($ids['task'], ['id', 'text'])->keyBy('id'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Activity $a): array
    {
        $kind = $this->kind($a);
        $label = $this->label($a, $kind);
        $actor = $a->causer_id ? $this->users->get($a->causer_id) : null;
        $actorName = $actor?->name ?? ($a->causer_id ? self::UNAVAILABLE : 'System');

        return [
            'id' => $a->id,
            'event' => $a->event,
            'actor' => $actor ? ['id' => $actor->id, 'name' => $actor->name] : null,
            'subject' => ['type' => $kind ?? 'project', 'id' => $a->subject_id ? (int) $a->subject_id : null, 'label' => $label],
            'text' => $this->text($a, $actorName, $kind, $label),
            'changes' => $this->changes($a),
            'created_at' => $a->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    private function kind(Activity $a): ?string
    {
        return match ($a->subject_type) {
            Project::class => 'project',
            ProjectStageStatus::class => 'stage',
            Task::class => 'task',
            default => null,
        };
    }

    private function label(Activity $a, ?string $kind): string
    {
        $subject = $kind ? $this->subjects[$kind]->get((int) $a->subject_id) : null;
        // A deleted task still has its old text in the stored change set.
        $stored = $a->attribute_changes['old']['text'] ?? $a->attribute_changes['attributes']['text'] ?? $a->attribute_changes['attributes']['name'] ?? $a->attribute_changes['old']['name'] ?? null;

        return match ($kind) {
            'project' => $subject?->name ?? $stored ?? self::UNAVAILABLE,
            'stage' => $subject ? $subject->stage->label() : (($s = $a->attribute_changes['attributes']['stage'] ?? $a->attribute_changes['old']['stage'] ?? null) !== null
                ? (LifecycleStage::tryFrom((int) $s)?->label() ?? self::UNAVAILABLE) : self::UNAVAILABLE),
            'task' => $subject?->text ?? $stored ?? self::UNAVAILABLE,
            default => self::UNAVAILABLE,
        };
    }

    private function text(Activity $a, string $actor, ?string $kind, string $label): string
    {
        if (in_array($a->event, ['member_added', 'member_removed'], true)) {
            $member = $this->users->get((int) ($a->properties['user_id'] ?? 0))?->name ?? self::UNAVAILABLE;

            return $actor.($a->event === 'member_added' ? ' added ' : ' removed ').$member.($a->event === 'member_added' ? ' to the team' : ' from the team');
        }
        $noun = match ($kind) {
            'stage' => 'stage',
            'task' => 'action item',
            default => 'project',
        };
        $verb = match ($a->event) {
            'created' => 'created',
            'deleted' => 'deleted',
            default => 'updated',
        };
        // A task that changed to done reads better as a completion.
        if ($kind === 'task' && $a->event === 'updated' && ($a->attribute_changes['attributes']['completed_at'] ?? null) !== null && ($a->attribute_changes['old']['completed_at'] ?? null) === null) {
            return $actor.' completed action item "'.$label.'"';
        }

        return $actor.' '.$verb.' '.$noun.' "'.$label.'"';
    }

    /**
     * @return list<array{field: string, old: mixed, new: mixed}>
     */
    private function changes(Activity $a): array
    {
        $new = $a->attribute_changes['attributes'] ?? [];
        $old = $a->attribute_changes['old'] ?? [];
        $rows = [];
        foreach (array_unique([...array_keys($new), ...array_keys($old)]) as $field) {
            $rows[] = [
                'field' => $field,
                'old' => $this->value($field, $old[$field] ?? null),
                'new' => $this->value($field, $new[$field] ?? null),
            ];
        }

        return $rows;
    }

    private function value(string $field, mixed $value): mixed
    {
        if ($field === 'owner_id' && $value !== null) {
            return $this->users->get((int) $value)?->name ?? self::UNAVAILABLE;
        }
        if ($field === 'stage' && $value !== null) {
            return LifecycleStage::tryFrom((int) $value)?->label() ?? $value;
        }

        return $value;
    }
}
