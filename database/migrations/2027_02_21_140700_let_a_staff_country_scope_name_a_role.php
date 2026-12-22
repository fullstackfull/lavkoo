<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A staff country scope may name the role the employee works with in that country (GCC-14, g:254).
 *
 * The rows said WHERE an employee works and the one role on the employee said WHAT they may do, so an employee who looks after the orders of
 * Kuwait and the reports of Saudi Arabia had to hold both in both. A row may now carry a role of its own.
 *
 * Additive and nullable. A row that exists keeps it empty, and empty means the employee's own role, which is what every row means today.
 * **A row only takes away:** in its country the employee may do what their own role AND the role of the row both allow, so nothing written
 * here can hand out a permission. The rule lives in `StaffModuleAccess`, behind `gcc.staff.country_roles`, which ships off.
 *
 * No constraint on `admin_roles`, for the reason `granted_by` has none and one more of its own: deleting a role must not empty this column,
 * because an empty one means the employee's own role, and a deletion would then widen what the row had narrowed. A row that names a role
 * which is no longer there grants nothing in that country until an operator names another.
 */
return new class extends Migration {
    private const TABLE = 'admin_country_scopes';

    private const ROLE = 'admin_role_id';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::ROLE)) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->unsignedBigInteger(self::ROLE)->nullable();
        });
    }

    /** Refused while a row names a role: dropping the column would give the employee their whole own role back in that country. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::ROLE)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::ROLE)->exists()) {
            throw new RuntimeException(
                'Staff country scopes name a role for a country. Rolling this migration back would forget it, and the employee would hold '
                . 'their whole own role in that country again. Empty the roles first with gcc:staff-country:role --none.',
            );
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropColumn(self::ROLE);
        });
    }
};
