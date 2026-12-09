<?php

namespace App\Http\Controllers;

use App\Enums\InvitationStatus;
use App\Http\Requests\StoreInvitationRequest;
use App\Http\Resources\InvitationResource;
use App\Mail\InvitationMail;
use App\Models\Invitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;

// Spec 23: Managers invite people by email. Accounts are by invitation only.
class InvitationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Invitation::class);
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return InvitationResource::collection(
            Invitation::query()->open()->with('inviter')->orderByDesc('sent_at')->orderByDesc('id')
                ->paginate((int) ($data['per_page'] ?? 25))->withQueryString()
        );
    }

    public function store(StoreInvitationRequest $request): JsonResponse
    {
        $this->authorize('create', Invitation::class);
        $user = $request->user();

        $invitation = new Invitation($request->safe()->only(['email', 'name', 'role']) + ['invited_by' => $user->id]);
        $token = $invitation->issueToken();
        $invitation->save();

        Mail::to($invitation->email)->queue(new InvitationMail($invitation->load('inviter'), $token));
        $this->log($request, $invitation, 'invitation sent');

        return (new InvitationResource($invitation))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function resend(Request $request, Invitation $invitation): InvitationResource
    {
        $this->authorize('update', $invitation);
        $this->assertOpen($invitation);

        // Spec 23.11: a new token stops the previous link working.
        $token = $invitation->issueToken();
        $invitation->save();

        Mail::to($invitation->email)->queue(new InvitationMail($invitation->load('inviter'), $token));
        $this->log($request, $invitation, 'invitation resent');

        return new InvitationResource($invitation);
    }

    public function revoke(Request $request, Invitation $invitation): InvitationResource
    {
        $this->authorize('update', $invitation);
        $this->assertOpen($invitation);

        $invitation->forceFill(['revoked_at' => now()])->save();
        $this->log($request, $invitation, 'invitation revoked');

        return new InvitationResource($invitation->load('inviter'));
    }

    private function assertOpen(Invitation $invitation): void
    {
        abort_if(
            in_array($invitation->status(), [InvitationStatus::Accepted, InvitationStatus::Revoked], true),
            Response::HTTP_CONFLICT,
            'This invitation has already been '.strtolower($invitation->status()->value).'.',
        );
    }

    private function log(Request $request, Invitation $invitation, string $event): void
    {
        activity()->causedBy($request->user())->performedOn($invitation)
            ->withProperties(['email' => $invitation->email, 'role' => $invitation->role])->log($event);
    }
}
