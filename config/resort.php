<?php

return [
    'deposit_percentage' => (float) env('RESORT_DEPOSIT_PERCENTAGE', 35),
    'check_in_time' => env('RESORT_CHECK_IN_TIME'),
    'check_out_time' => env('RESORT_CHECK_OUT_TIME'),
    'cancellation_notice_hours' => env('RESORT_CANCELLATION_NOTICE_HOURS'),
    'reschedule_notice_hours' => env('RESORT_RESCHEDULE_NOTICE_HOURS'),
];
