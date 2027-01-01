<?php

namespace App\Services\Payments\Settlements;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Which merchant account an assignment of the engine is of. Null while the engine keeps none, and then no profile is guessed. */
class AccountOfAnAssignment
{
    private const TABLE = 'payment_account_assignments';

    public function of(int $assignment): ?int
    {
        if (!Schema::hasTable(self::TABLE)) {
            return null;
        }
        $account = DB::table(self::TABLE)->where('id', $assignment)->value('account_id');

        return $account === null ? null : (int) $account;
    }
}
