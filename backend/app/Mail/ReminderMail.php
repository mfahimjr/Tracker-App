<?php

namespace App\Mail;

use App\Models\Reminder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

// Spec 10.6: reminder text, creator and time in the Display_Timezone. Sent through the configured mailer.
class ReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Reminder $reminder) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Reminder: '.str($this->reminder->text)->limit(60));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.reminder', with: [
            'text' => $this->reminder->text,
            'creator' => $this->reminder->creator->name,
            'when' => $this->reminder->remind_at->setTimezone(config('app.display_timezone'))->format('j M Y, g:i A').' (MYT)',
            'url' => config('app.frontend_url').'/profile?reminder='.$this->reminder->id,
        ]);
    }
}
