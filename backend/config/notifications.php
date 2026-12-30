<?php

// Deadline_Check windows, in days (spec 14.9).
return [
    // Project deadline notices start this many days before the deadline.
    'deadline_warning_days' => 7,

    // Overdue notices are created only during this many days after the date,
    // so the first run on old data floods nobody.
    'overdue_window_days' => 7,
];
