<?php

namespace App\Http\Controllers;

use App\Http\Resources\AssistantProposalResource;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Support\Ai\AssistantLoop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * tracker-2-phase4-ai, requirement 5.1 and 5.2. Every route is limited to the owner of the Conversation; any
 * other user gets 404, so ids reveal nothing.
 */
class AssistantConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $conversations = AssistantConversation::query()->where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')->limit(50)->get(['id', 'title', 'updated_at']);

        return response()->json(['data' => $conversations->map(fn ($c) => [
            'id' => $c->id, 'title' => $c->title, 'updated_at' => $c->updated_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        $conversation = AssistantConversation::create(['user_id' => $request->user()->id, 'title' => 'New chat']);

        return response()->json(['data' => $this->present($request, $conversation)], Response::HTTP_CREATED);
    }

    public function show(Request $request, AssistantConversation $conversation): JsonResponse
    {
        $this->owned($request, $conversation);

        return response()->json(['data' => $this->present($request, $conversation)]);
    }

    public function message(Request $request, AssistantConversation $conversation, AssistantLoop $loop): JsonResponse
    {
        $this->owned($request, $conversation);
        $data = $request->validate(['content' => ['required', 'string', 'min:1', 'max:4000']]);

        $turn = $loop->respond($request->user(), $conversation, trim($data['content']));

        return response()->json(['data' => [
            'message' => $this->presentMessage($turn['message']),
            'proposals' => AssistantProposalResource::collection($turn['proposals'])->resolve($request),
            'title' => $conversation->refresh()->title,
        ]]);
    }

    public function destroy(Request $request, AssistantConversation $conversation): Response
    {
        $this->owned($request, $conversation);
        $conversation->delete();

        return response()->noContent();
    }

    private function owned(Request $request, AssistantConversation $conversation): void
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);
    }

    /** @return array<string, mixed> */
    private function present(Request $request, AssistantConversation $conversation): array
    {
        $messages = $conversation->messages()->with('proposals')->get();

        return [
            'id' => $conversation->id,
            'title' => $conversation->title,
            'messages' => $messages->map(fn (AssistantMessage $m) => $this->presentMessage($m) + [
                'proposals' => AssistantProposalResource::collection($m->proposals)->resolve($request),
            ])->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentMessage(AssistantMessage $message): array
    {
        return [
            'id' => $message->id,
            'role' => $message->role,
            'content' => $message->content,
            'citations' => $message->citations ?? [],
            'demo' => $message->demo,
            'created_at' => $message->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
