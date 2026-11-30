<?php

/*
| The fictional demo salon (php artisan app:demo). Never used in production.
*/

return [
    // Days of billed history to build (about 15 visits a weekday, more on
    // Saturdays). The browser tests use a short history to start quickly.
    'history_days' => (int) env('DEMO_HISTORY_DAYS', 90),

    // Set by app:demo --vat: bill the history with VAT at 7.5% exclusive.
    'vat' => false,
];
