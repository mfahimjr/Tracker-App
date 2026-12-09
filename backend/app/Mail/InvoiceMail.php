<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

// Master prompt section 13: email the invoice. In demo use the log mailer keeps it in the simulated outbox.
class InvoiceMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Invoice {$this->invoice->number} from Pepper Labs");
    }

    public function content(): Content
    {
        $invoice = $this->invoice->loadMissing('items');

        return new Content(text: 'mail.invoice', with: [
            'invoice' => $invoice,
            'money' => fn (int $sen) => 'RM '.number_format($sen / 100, 2),
        ]);
    }
}
