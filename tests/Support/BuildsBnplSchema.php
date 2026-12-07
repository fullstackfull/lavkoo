<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Schema;

/**
 * The tables the buy-now-pay-later core touches, built for an in-memory database.
 *
 * **Deliberately not `RefreshDatabase`**, for the reason `MyFatoorahTestCase` states and CLAUDE.md states before it: this
 * application's migrations assume the installed SQL dump is already in place, so `migrate:fresh` on an empty database dies on the
 * first migration that alters a dump table (`flash_deals`, as it happens).
 *
 * The two buy-now-pay-later tables come from **their real migrations**, run here rather than restated, so a test that fails
 * because a migration is wrong is a test doing its job -- and so that the unique keys the idempotency actually rests on are the
 * ones production will have, not a fixture's idea of them. `payment_requests` has no CREATE migration in this repository and is
 * built by the shared trait, at the scale the platform's own migration gives it.
 */
trait BuildsBnplSchema
{
    use BuildsPaymentRequestsTable;

    use RefusesToTouchALiveDatabase;

    protected function buildBnplSchema(): void
    {
        $this->refuseUnlessTheDatabaseIsThrowaway();

        Schema::dropIfExists('bnpl_attempt_operations');
        Schema::dropIfExists('bnpl_payment_attempts');

        foreach ([
            '2027_02_10_100000_create_bnpl_payment_attempts_table.php',
            '2027_02_10_100100_create_bnpl_attempt_operations_table.php',
        ] as $file) {
            (require database_path('migrations/' . $file))->up();
        }

        $this->createPaymentRequestsTable(fresh: true);
    }
}
