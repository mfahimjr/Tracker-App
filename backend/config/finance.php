<?php

// Master prompt sections 12 to 15. Money is stored as whole sen (section 22).
return [
    'currency' => 'MYR',

    // Transaction categories offered in the UI and accepted by the API.
    'categories' => [
        'Income' => ['Client payment', 'Grant', 'Refund received', 'Other income'],
        'Expense' => ['Software', 'Hosting', 'Equipment', 'Travel', 'Training', 'Office', 'Marketing', 'Professional fees', 'Contractors', 'Other expense'],
    ],

    // Default SST rate offered on new invoice lines, in percent.
    'default_tax_rate' => 8,

    // Default payment terms for new invoices, in days.
    'default_terms_days' => 30,
];
