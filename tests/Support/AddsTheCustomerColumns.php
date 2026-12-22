<?php

namespace Tests\Support;

use App\Services\Identity\CustomerColumns;

/**
 * The two columns this programme adds to `users`, from their own shipped migrations: the canonical phone number (A2-06) and the shop that
 * added the customer (A2-10).
 *
 * A world builds `users` as the installation dump has it, without them, because that is the table a store serves from until it has migrated.
 * A test that is about one of the columns adds them here, after the table is there.
 */
trait AddsTheCustomerColumns
{
    protected function addTheCustomerColumns(): void
    {
        foreach (['2027_02_21_113700_add_canonical_phone_to_users_table.php', '2027_02_21_113800_add_the_adding_shop_to_users_table.php'] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }

        // Something may have asked for a column before it was there, and a "no" is remembered for half a minute.
        app(CustomerColumns::class)->forget();
    }
}
