<?php

namespace App\Enums;

// Keep in sync with THEMES in frontend/src/lib/constants.ts.
enum Theme: string
{
    case Light = 'light';
    case Dark = 'dark';
    case System = 'system';
}
