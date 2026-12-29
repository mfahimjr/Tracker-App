<?php

namespace App\Support\Ai;

/**
 * The changes the Assistant may propose and the shape of their parameters (tracker-2-phase4-ai, requirement
 * 7.1). These checks only reject malformed proposals early; on confirm the action runs through the normal
 * FormRequest and controller, so the real validation and permissions apply then.
 */
final class ProposalTypes
{
    private const DATETIME = ['type' => 'string', 'maxLength' => 16];

    public const SCHEMAS = [
        'create_action_item' => [
            'type' => 'object',
            'properties' => [
                'project_id' => ['type' => 'integer'],
                'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
                'owner_id' => ['type' => ['integer', 'null']],
                'due' => ['type' => ['string', 'null'], 'format' => 'date'],
                'priority' => ['type' => 'string', 'enum' => ['Low', 'Medium', 'High']],
                'description' => ['type' => ['string', 'null'], 'maxLength' => 5000],
            ],
            'required' => ['project_id', 'text'],
            'additionalProperties' => false,
        ],
        'create_reminder' => [
            'type' => 'object',
            'properties' => [
                'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
                'remind_at' => self::DATETIME,
                'recipient_id' => ['type' => ['integer', 'null']],
            ],
            'required' => ['text', 'remind_at'],
            'additionalProperties' => false,
        ],
        'draft_leave' => [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'enum' => ['Annual', 'Medical', 'Unpaid', 'Replacement']],
                'from' => ['type' => 'string', 'format' => 'date'],
                'to' => ['type' => 'string', 'format' => 'date'],
                'period' => ['type' => 'string', 'enum' => ['Full', 'AM', 'PM']],
                'reason' => ['type' => ['string', 'null'], 'maxLength' => 2000],
            ],
            'required' => ['type', 'from', 'to'],
            'additionalProperties' => false,
        ],
        'create_meeting' => [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                'starts_at' => self::DATETIME,
                'ends_at' => ['type' => ['string', 'null'], 'maxLength' => 16],
                'project_id' => ['type' => ['integer', 'null']],
                'attendee_user_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 50],
                'agenda' => ['type' => ['string', 'null'], 'maxLength' => 5000],
                'location' => ['type' => ['string', 'null'], 'maxLength' => 300],
            ],
            'required' => ['title', 'starts_at'],
            'additionalProperties' => false,
        ],
    ];

    public const LABELS = [
        'create_action_item' => 'Create an action item',
        'create_reminder' => 'Create a reminder',
        'draft_leave' => 'Draft a leave request',
        'create_meeting' => 'Create a meeting',
    ];

    /** @param  array<string, mixed>  $params */
    public static function error(string $type, array $params): ?string
    {
        if (! isset(self::SCHEMAS[$type])) {
            return 'Unknown proposal type.';
        }

        return SchemaValidator::error($params, self::SCHEMAS[$type], 'params');
    }
}
