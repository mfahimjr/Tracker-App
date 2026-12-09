<?php

namespace App\Enums;

// Keep in sync with NOTIFICATION_CATEGORIES in frontend/src/lib/constants.ts.
enum NotificationCategory: string
{
    case Leave = 'leave';
    case Reminders = 'reminders';
    case ActionItems = 'action_items';
    case ProjectDeadlines = 'project_deadlines';
    case Announcements = 'announcements';
    case Attendance = 'attendance';
    case Billing = 'billing';
}
