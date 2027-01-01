<?php

namespace App\Services\Odoo\Matching;

use App\Models\Odoo\OdooWriteRow;
use App\Services\Odoo\Data\OdooScope;
use Illuminate\Support\Facades\Schema;

/** What was sent to Odoo and may or may not be there. The engine keeps it until the record is found or a person decides; here it is an open difference of the company. */
class WritesInDoubt
{
    /** Of whatever month: which one it would have been written into is part of what nobody knows. */
    public function countOf(OdooScope $scope): int
    {
        return Schema::hasTable('odoo_writes') ? OdooWriteRow::query()->where('scope_id', $scope->id)->whereIn('state', OdooWriteRow::MAY_BE_THERE)->count() : 0;
    }
}
