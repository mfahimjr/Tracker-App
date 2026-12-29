<?php

namespace App\Support\Ai;

use App\Models\User;
use App\Support\Ai\Tools\AiTool;
use App\Support\Ai\Tools\FinanceOverview;
use App\Support\Ai\Tools\GetProject;
use App\Support\Ai\Tools\ListInvoices;
use App\Support\Ai\Tools\ListMyActionItems;
use App\Support\Ai\Tools\ListProjects;
use App\Support\Ai\Tools\MyLeaveBalance;
use App\Support\Ai\Tools\SearchDocuments;
use App\Support\Ai\Tools\TeamOnLeave;
use App\Support\Ai\Tools\UpcomingEvents;

/**
 * The Tools a user's Assistant may call (tracker-2-phase4-ai, requirements 6.1 and 6.3). Finance Tools are
 * never offered to Staff. `propose_action` is the one way to suggest a change; the loop stores it as a Proposal.
 */
class ToolRegistry
{
    public const PROPOSE = 'propose_action';

    private const TOOLS = [
        ListProjects::class, GetProject::class, ListMyActionItems::class, MyLeaveBalance::class, TeamOnLeave::class,
        UpcomingEvents::class, SearchDocuments::class, ListInvoices::class, FinanceOverview::class,
    ];

    /**
     * @return array<string, AiTool> by name
     */
    public function for(User $user): array
    {
        $manager = $user->hasAnyRole(['CEO', 'Admin']);
        $tools = [];
        foreach (self::TOOLS as $class) {
            $tool = app($class);
            if (! $tool->managersOnly() || $manager) {
                $tools[$tool->name()] = $tool;
            }
        }

        return $tools;
    }

    /**
     * Definitions for the provider, the read-only Tools then propose_action.
     *
     * @param  array<string, AiTool>  $tools
     * @return list<array{name: string, description: string, schema: array<string, mixed>}>
     */
    public function definitions(array $tools): array
    {
        $defs = array_values(array_map(fn (AiTool $t) => ['name' => $t->name(), 'description' => $t->description(), 'schema' => $t->schema()], $tools));
        $defs[] = [
            'name' => self::PROPOSE,
            'description' => 'Prepare a change for the user to confirm: create_action_item {project_id, text, owner_id?, due?, priority?}, '
                .'create_reminder {text, remind_at as YYYY-MM-DDTHH:mm Malaysia time, recipient_id?}, '
                .'draft_leave {type, from, to, period?, reason?} (opens a pre-filled form, never submits), '
                .'create_meeting {title, starts_at as YYYY-MM-DDTHH:mm, ends_at?, project_id?, attendee_user_ids?, agenda?}. '
                .'Nothing changes until the user confirms.',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['type' => 'string', 'enum' => array_keys(ProposalTypes::SCHEMAS)],
                    'params' => ['type' => 'object'],
                ],
                'required' => ['type', 'params'],
                'additionalProperties' => false,
            ],
        ];

        return $defs;
    }
}
