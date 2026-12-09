Dear {{ $invoice->client_name }},

Please find invoice {{ $invoice->number }} below.

Issued: {{ $invoice->issue_date->format('j M Y') }}
Due: {{ $invoice->due_date->format('j M Y') }}

@foreach ($invoice->items as $item)
- {{ $item->description }}: {{ rtrim(rtrim((string) $item->quantity, '0'), '.') }} x {{ $money($item->unit_price_sen) }} = {{ $money($item->line_total_sen) }}
@endforeach

Subtotal: {{ $money($invoice->subtotal_sen) }}
@if ($invoice->discount_sen > 0)
Discount: -{{ $money($invoice->discount_sen) }}
@endif
Tax: {{ $money($invoice->tax_sen) }}
Total due: {{ $money($invoice->total_sen) }}

@if ($invoice->terms)
Terms: {{ $invoice->terms }}
@endif

This is not an LHDN-validated e-invoice.

Pepper Labs Sdn Bhd
