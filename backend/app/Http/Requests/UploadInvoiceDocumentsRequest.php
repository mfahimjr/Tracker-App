<?php

namespace App\Http\Requests;

use App\Models\Invoice;

/** Invoice attachments: same rules as a folder upload, authorised through the invoice (Managers only). */
class UploadInvoiceDocumentsRequest extends UploadDocumentsRequest
{
    public function authorize(): bool
    {
        /** @var Invoice $invoice */
        $invoice = $this->route('invoice');

        return $this->user()->can('update', $invoice);
    }
}
