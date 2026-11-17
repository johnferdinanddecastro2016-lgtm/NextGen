<?php

return [
    'gcash' => [
        'number' => env('RESORT_GCASH_NUMBER'),
        'account_name' => env('RESORT_GCASH_ACCOUNT_NAME'),
    ],
    'bank_transfer' => [
        'bank_name' => env('RESORT_BANK_NAME'),
        'account_number' => env('RESORT_BANK_ACCOUNT_NUMBER'),
        'account_name' => env('RESORT_BANK_ACCOUNT_NAME'),
    ],
];
