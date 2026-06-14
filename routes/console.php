<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Schedule
|--------------------------------------------------------------------------
|
| revenue:allocate  — runs on the 28th of every month at 23:00.
|                     Gives the full month's data time to settle before
|                     closing the books.
|
| payout:run        — runs on the 1st of every month at 08:00.
|                     Dispatches payment jobs for the previous month's
|                     outstanding earnings.
|
| Both commands are idempotent; running them manually at any time is safe.
|
*/

Schedule::command('revenue:allocate')->monthlyOn(28, '23:00');
Schedule::command('payout:run')->monthlyOn(1, '08:00');