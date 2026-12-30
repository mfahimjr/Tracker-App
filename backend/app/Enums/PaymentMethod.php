<?php

namespace App\Enums;

// Labels only: no card or bank details are stored (master prompt section 14).
enum PaymentMethod: string
{
    case BankTransfer = 'Bank transfer';
    case Fpx = 'FPX';
    case Card = 'Card';
    case Cash = 'Cash';
    case Cheque = 'Cheque';
    case Billplz = 'Billplz';
    case Other = 'Other';
}
