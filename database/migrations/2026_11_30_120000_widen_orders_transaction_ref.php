<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `orders.transaction_ref` holds 30 characters and a gateway reference can be 32.
 *
 * The installed database declares it `varchar(30)`. An OPP or HyperPay transaction id is thirty-two characters, and
 * `payment_requests.transaction_id` already keeps the same reference whole at `varchar(100)`. So the order kept a
 * shortened copy of a reference the payment kept in full, and the original-payment refund joins the two on it:
 *
 *   - on a lenient server the reference was silently cut, the join found no payment, and the buyer was refunded at
 *     TODAY's exchange rate instead of the rate they paid at -- a real difference in money, with nothing logged;
 *   - on a strict server the same INSERT is refused with error 1406 and the ORDER IS NEVER CREATED, which is the
 *     measured blast radius of hardening the connection at this column;
 *   - on SQLite neither happens, which is why no test in the repository could see it until a fixture declared the
 *     production width.
 *
 * Widened to 100 to match `payment_requests.transaction_id`, deliberately rather than to 32: the two columns hold the
 * same value and a reader should not have to know two widths for one reference. Chosen by the owner on 2026-11-30
 * over the alternative of joining through `payment_requests` instead, which would have left the order's own copy
 * wrong.
 *
 * **Lengthening a varchar changes no stored value**: every existing reference is at most 30 characters and stays
 * exactly as it is. Nothing is truncated and nothing is rewritten. The `down()` is deliberately not a narrowing --
 * see its own note.
 */
return new class extends Migration
{
    private const WIDTH = 100;

    public function up(): void
    {
        if (!Schema::hasTable('orders') || !Schema::hasColumn('orders', 'transaction_ref')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table): void {
            $table->string('transaction_ref', self::WIDTH)->nullable()->change();
        });
    }

    /**
     * Deliberately empty.
     *
     * Narrowing the column back to 30 would TRUNCATE every reference stored at its full length since this ran, and on
     * a strict server it would refuse outright and leave the migration half applied. A rollback that destroys payment
     * references is worse than no rollback: the column is wider than it needs to be and nothing reads a width.
     */
    public function down(): void
    {
    }
};
