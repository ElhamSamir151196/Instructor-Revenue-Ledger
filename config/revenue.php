<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Platform Cut Percentage
    |--------------------------------------------------------------------------
    | The percentage of subscription revenue retained by the platform.
    | Instructors collectively receive (100 - platform_cut_pct)%.
    | This is the inverse of plan.instructor_share_pct and is used for
    | documentation / reporting purposes only; the authoritative value
    | is always plan.instructor_share_pct stored per-plan in the DB.
    */
    'platform_cut_pct'       => env('PLATFORM_CUT_PCT', 30),

    /*
    |--------------------------------------------------------------------------
    | Payout Queue Name
    |--------------------------------------------------------------------------
    | The Laravel queue on which ProcessInstructorPayoutJob is dispatched.
    | Run with: php artisan queue:work --queue=payouts
    */
    'payout_queue'           => env('PAYOUT_QUEUE', 'payouts'),

    /*
    |--------------------------------------------------------------------------
    | Idempotency Key Format
    |--------------------------------------------------------------------------
    | The format used to generate unique idempotency keys for payouts.
    | Placeholders {instructor_id} and {period} are replaced at runtime.
    | MUST remain stable — changing this format will break recovery of
    | in-flight payouts because checkStatus() uses the stored key.
    */
    'idempotency_key_format' => 'payout_{instructor_id}_{period}',

    // paymob
    'paymob_api_key'         => env('PAYMOB_API_KEY'),
    'paymob_integration_id'  => env('PAYMOB_INTEGRATION_ID'),
    'paymob_iframe_id'       => env('PAYMOB_IFRAME_ID'),
    'payment_provider'       => env('PAYMENT_PROVIDER', 'mock'),

];
