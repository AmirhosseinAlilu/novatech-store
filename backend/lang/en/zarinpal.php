<?php

return [
    '-9' => 'Validation error in parameters sent to the payment gateway.',
    '-10' => 'Invalid IP address or merchant ID.',
    '-11' => 'Merchant ID is not active. Please contact ZarinPal support.',
    '-12' => 'Maximum number of failed payment attempts exceeded.',
    '-15' => 'Payment terminal is currently suspended.',
    '-16' => 'Merchant verification level is insufficient for this operation.',
    '-30' => 'Financial transaction failed.',
    '-31' => 'Transaction failed and no funds were deducted.',
    '-32' => 'Transaction amount does not match the paid amount.',
    '-33' => 'Invalid revenue-sharing percentage or fee.',
    '-34' => 'Maximum allowed transaction limit exceeded.',
    '-40' => 'Invalid metadata parameters.',
    '-50' => 'Paid amount does not match the settled amount.',
    '-51' => 'Transaction failed or duplicate.',
    '-52' => 'Unexpected error on the ZarinPal gateway server.',
    '-53' => 'Payment authority is invalid or has expired.',
    '-54' => 'Provided payment authority is invalid.',
    '100' => 'Payment completed successfully.',
    '101' => 'Transaction has already been verified successfully.',
    'generic' => 'Payment gateway communication error. Please try again.',
];
