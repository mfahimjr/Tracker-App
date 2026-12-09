<?php

namespace App\Enums;

// Fixed 10-stage project lifecycle (spec 6.3). Keep in sync with frontend/src/lib/constants.ts.
enum LifecycleStage: int
{
    case PocAgreement = 0;
    case FactFinding = 1;
    case RequirementMapping = 2;
    case WorkflowPresentation = 3;
    case Immersion = 4;
    case SolutionTraining = 5;
    case Finetuning = 6;
    case LunchAndLearn = 7;
    case PostLunchAndLearn = 8;
    case CfaPaper = 9;

    public function label(): string
    {
        return match ($this) {
            self::PocAgreement => 'POC Agreement',
            self::FactFinding => 'Fact Finding',
            self::RequirementMapping => 'Requirement Mapping',
            self::WorkflowPresentation => 'Workflow Presentation',
            self::Immersion => 'Immersion',
            self::SolutionTraining => 'Solution Training',
            self::Finetuning => 'Finetuning',
            self::LunchAndLearn => 'Lunch&Learn',
            self::PostLunchAndLearn => 'Post L&L',
            self::CfaPaper => 'CFA Paper',
        };
    }

    /** @return array<int, self> All stages in lifecycle order. */
    public static function ordered(): array
    {
        return self::cases();
    }
}
