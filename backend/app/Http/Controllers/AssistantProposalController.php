<?php

namespace App\Http\Controllers;

use App\Http\Resources\AssistantProposalResource;
use App\Models\AssistantProposal;
use App\Support\Ai\ProposalExecutor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * tracker-2-phase4-ai, requirement 7.3 to 7.5. Only the owner may confirm or dismiss, once, before expiry.
 * Another user's Proposal answers 403; an expired or used one answers 409. Neither performs anything.
 */
class AssistantProposalController extends Controller
{
    public function confirm(Request $request, AssistantProposal $proposal, ProposalExecutor $executor): JsonResponse
    {
        $data = $request->validate(['params' => ['sometimes', 'array']]);

        // Locks the row so two confirms of the same Proposal cannot both run.
        return DB::transaction(function () use ($request, $proposal, $executor, $data) {
            $locked = AssistantProposal::query()->lockForUpdate()->findOrFail($proposal->id);
            $this->guard($request, $locked);
            $result = $executor->confirm($locked, $request->user(), $request, $data['params'] ?? []);

            return response()->json(['data' => (new AssistantProposalResource($locked->refresh()))->resolve($request), 'result' => $result]);
        });
    }

    public function dismiss(Request $request, AssistantProposal $proposal): JsonResponse
    {
        $this->guard($request, $proposal);
        $proposal->forceFill(['status' => 'dismissed'])->save();

        return response()->json(['data' => (new AssistantProposalResource($proposal))->resolve($request)]);
    }

    private function guard(Request $request, AssistantProposal $proposal): void
    {
        abort_unless($proposal->user_id === $request->user()->id, 403, 'This suggestion belongs to someone else.');
        abort_if($proposal->status !== 'open', 409, 'This suggestion was already used or dismissed.');
        abort_if($proposal->isExpired(), 409, 'This suggestion has expired. Ask the Assistant again.');
    }
}
