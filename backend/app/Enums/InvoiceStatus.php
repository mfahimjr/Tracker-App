<?php

namespace App\Enums;

// Stored statuses (master prompt section 13). Overdue is derived from the due date and balance,
// so it never goes stale. Keep in sync with INVOICE_STATUSES in frontend/src/lib/constants.ts.
enum InvoiceStatus: string
{
    case Draft = 'Draft';
    case Sent = 'Sent';
    case PartiallyPaid = 'Partially paid';
    case Paid = 'Paid';
    case Cancelled = 'Cancelled';
}
