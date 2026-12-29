<?php

namespace App\Support\Ai;

use App\Http\Controllers\MeetingController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\TaskController;
use App\Http\Requests\StoreMeetingRequest;
use App\Http\Requests\StoreReminderRequest;
use App\Http\Requests\StoreTaskRequest;
use App\Models\AssistantProposal;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\DB;

/**
 * Carries out a confirmed Proposal (tracker-2-phase4-ai, requirements 7.3 and 7.6). Each type runs the same
 * FormRequest and controller action as the normal form, as the confirming user, so validation, policies and
 * side effects are identical. Validation errors come back as 422 and leave the Proposal open to fix.
 */
class ProposalExecutor
{
    /** Parameters the user may change on the card before confirming. */
    public const EDITABLE = [
        'create_action_item' => ['project_id', 'text', 'owner_id', 'due', 'priority', 'description'],
        'create_reminder' => ['text', 'remind_at', 'recipient_id'],
        'draft_leave' => ['type', 'from', 'to', 'period', 'reason'],
        'create_meeting' => ['title', 'starts_at', 'ends_at', 'project_id', 'attendee_user_ids', 'agenda', 'location'],
    ];

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed> the result stored on the Proposal
     */
    public function confirm(AssistantProposal $proposal, User $user, Request $request, array $overrides = []): array
    {
        $params = array_merge($proposal->params, array_intersect_key($overrides, array_flip(self::EDITABLE[$proposal->type] ?? [])));

        $result = match ($proposal->type) {
            'create_action_item' => $this->actionItem($params, $request),
            'create_reminder' => $this->reminder($params + ['recipient_id' => $user->id], $request),
            'create_meeting' => $this->meeting($params, $request),
            // Requirement 7.1: a draft is never submitted. The Frontend opens the leave form pre-filled.
            'draft_leave' => ['kind' => 'leave_draft', 'prefill' => array_intersect_key($params, array_flip(self::EDITABLE['draft_leave']))],
            default => abort(422, 'Unknown proposal type.'),
        };

        DB::transaction(function () use ($proposal, $params, $result, $user) {
            $proposal->forceFill(['status' => 'confirmed', 'params' => $params, 'result' => $result])->save();
            activity('assistant')->causedBy($user)->performedOn($proposal)
                ->withProperties(['type' => $proposal->type, 'source' => 'assistant', 'result' => $result['kind'] ?? null])
                ->event('confirmed')->log('assistant proposal confirmed');
        });

        return $result;
    }

    /** @param  array<string, mixed>  $params */
    private function actionItem(array $params, Request $request): array
    {
        $project = Project::query()->find((int) ($params['project_id'] ?? 0));
        abort_if($project === null, 422, 'Choose a project for the action item.');
        $form = $this->form(StoreTaskRequest::class, $request, [
            'text' => $params['text'] ?? null, 'owner_id' => $params['owner_id'] ?? null, 'due' => $params['due'] ?? null,
            'priority' => $params['priority'] ?? 'Medium', 'description' => $params['description'] ?? null,
        ]);
        $data = $this->data(app(TaskController::class)->store($form, $project));

        return ['kind' => 'task', 'id' => $data['id'], 'project_id' => $project->id, 'text' => $data['text']];
    }

    /** @param  array<string, mixed>  $params */
    private function reminder(array $params, Request $request): array
    {
        $form = $this->form(StoreReminderRequest::class, $request, [
            'text' => $params['text'] ?? null, 'remind_at' => $params['remind_at'] ?? null,
            'recipient_id' => $params['recipient_id'] ?? null, 'send_email' => false,
        ]);
        $data = $this->data(app(ReminderController::class)->store($form));

        return ['kind' => 'reminder', 'id' => $data['id'], 'remind_at' => $data['remind_at']];
    }

    /** @param  array<string, mixed>  $params */
    private function meeting(array $params, Request $request): array
    {
        $form = $this->form(StoreMeetingRequest::class, $request, array_intersect_key($params, array_flip(self::EDITABLE['create_meeting'])));
        $data = $this->data(app(MeetingController::class)->store($form));

        return ['kind' => 'meeting', 'id' => $data['id'], 'title' => $data['title']];
    }

    /**
     * A FormRequest of the given class built from the current request with new input, validated the normal way
     * (authorize, prepareForValidation, rules, after). Throws ValidationException as a form submit would.
     *
     * @template T of FormRequest
     *
     * @param  class-string<T>  $class
     * @param  array<string, mixed>  $input
     * @return T
     */
    private function form(string $class, Request $request, array $input): FormRequest
    {
        /** @var T $form */
        $form = $class::createFrom($request, new $class);
        $form->setMethod('POST');
        $form->replace(array_filter($input, fn ($v) => $v !== null));
        $form->setContainer(app())->setRedirector(app(Redirector::class));
        $form->setUserResolver($request->getUserResolver());
        $form->validateResolved();

        return $form;
    }

    /** @return array<string, mixed> */
    private function data(JsonResponse $response): array
    {
        return (array) ($response->getData(true)['data'] ?? []);
    }
}
