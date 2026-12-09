<?php

namespace App\Mail;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

// Spec 23.2: inviter, Role, Accept_Page link and expiry in the Display_Timezone. The plain token lives only here.
class InvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Invitation $invitation, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You are invited to Tracker');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.invitation', with: [
            'name' => $this->invitation->name,
            'inviter' => $this->invitation->inviter?->name ?? 'A manager',
            'role' => $this->invitation->role,
            'url' => config('app.frontend_url').'/invitations/'.$this->token,
            'expires' => $this->invitation->expires_at->setTimezone(config('app.display_timezone'))->format('j M Y, g:i A').' (MYT)',
        ]);
    }
}
