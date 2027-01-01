<?php

/*
| The lists of places a carrier gives out (App\Services\Geography\Matching). Nothing here switches anything on: that is the panel's.
*/
return [
    // One run of the background job reads for this long and goes on where it stopped the next time.
    'seconds_of_a_run' => 50,
    'pages_of_a_level' => 5000,
    'tries_of_a_page' => 3,
    'wait_between_tries_ms' => 500,
    // A reading nobody went on with for this long is given up.
    'hours_of_a_reading' => 24,
    'days_between_readings' => 7,
    // Between two readings new orders are looked at this often. No carrier is asked for it.
    'minutes_between_looks' => 60,
    // After a reading that failed or stopped, one after the other.
    'hours_after_a_failure' => [1, 6, 24],
    // A list shorter than this part of the last whole one is not believed, whatever the carrier says of it.
    'least_part_of_the_last_list' => 0.5,
    // The settings of an account that say WHICH account it is. No secret is among them.
    'settings_that_name_an_account' => ['company_id', 'merchant_id', 'account_number', 'store_id', 'client_id'],
];
