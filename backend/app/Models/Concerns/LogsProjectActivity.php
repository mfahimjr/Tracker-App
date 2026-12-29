<?php

namespace App\Models\Concerns;

// tracker-2-phase2-extras, requirement 4.1. Groups activity of a project, its stage statuses and its
// action items under one log name, so the project feed is a single indexed query. Spatie activitylog
// v5 has no hook to add project_id to the stored properties, so the log name carries it.
trait LogsProjectActivity
{
    public const LOG_PREFIX = 'project.';

    abstract protected function projectIdForLog(): int;

    /** Models call this from getLogNameToUse(), which a trait cannot override on top of LogsActivity. */
    protected function projectLogName(): string
    {
        return self::LOG_PREFIX.$this->projectIdForLog();
    }
}
