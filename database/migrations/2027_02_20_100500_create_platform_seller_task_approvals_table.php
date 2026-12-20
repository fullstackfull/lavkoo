<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The platform's decisions about a shop's own DELEGATED tasks, as a decision log (GCC-20 level 2, L2-6).
 *
 * **A row is a REQUIREMENT and never a grant.** The three tasks in scope are already in the seller's own permission catalogue, and a role that does not
 * list one is unaffected by anything here: an approved row only lets a permission the OWNER OF THE SHOP already delegated go on applying. Withholding
 * one, or writing none at all, can only narrow. That is the opposite of the power the owner's instruction for level 2 forbids -- the granting of an
 * additional permission, quoted in his own words in `docs/gcc/DECISIONS.md` -- and it is why this act belongs to the daily-operations class rather
 * than to the one above it.
 *
 * **Nothing reads it while `gcc.seller.task_approvals` is off**, which is how the platform ships. `SellerPermissionService` asks the switch before it
 * asks anything else, so a seller's staff screens, their tokens and their refusals are byte for byte what they were before this table existed, and
 * `DailyOperationsSellerTaskApprovalsTest` holds exactly that.
 *
 * **Append-only, for the reason `platform_market_notes` and `platform_market_settings` both settled.** The newest row of a (market, shop, task) triple
 * is the decision in force, so what the decision WAS is readable without the audit trail carrying the operator's note; the trail carries the row's id
 * and the decision, never the text. There is no unique index, because a decision reversed is a second row and not an overwritten one.
 */
return new class extends Migration {
    private const TABLE = 'platform_seller_task_approvals';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();

            $market = $table->char('storefront_country', 2);
            $task = $table->string('task', 64);
            $decision = $table->string('decision', 16);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $market->charset('ascii')->collation('ascii_bin');
                $task->charset('ascii')->collation('ascii_bin');
                $decision->charset('ascii')->collation('ascii_bin');
            }

            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('decided_by');
            $table->timestamp('decided_at');

            // Why the operator decided as they did, for the next operator to read. It is never copied into the audit line, as no value a request
            // carried ever is on this trail.
            $table->text('note')->nullable();

            $table->timestamps();

            $table->index(['storefront_country', 'seller_id', 'task', 'id'], 'platform_seller_task_approvals_current_index');
            // The seller permission seam asks one question of this table -- what is approved for this shop -- and asks it on a request that names no
            // market, because the class that knows a request's market is built FROM the permission service and cannot be asked by it.
            $table->index(['seller_id', 'task', 'id'], 'platform_seller_task_approvals_shop_index');
        });
    }

    /**
     * The table and its rows go, and nothing is left half-enforced: with it gone the permission service answers exactly what it answered before, which
     * is the same thing the switch being off answers.
     */
    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
