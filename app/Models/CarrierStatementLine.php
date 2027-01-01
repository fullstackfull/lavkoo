<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One amount of one row of a statement. The name and the phone of a customer that stand beside it in the file are not kept. */
class CarrierStatementLine extends Model
{
    public const WAITS = 'waits';

    public const COUNTED = 'counted';

    /** Told by another statement before, and not counted a second time. */
    public const REPEATED = 'repeated';

    /** The sum of the rows above it. */
    public const A_TOTAL = 'a_total';

    /** An amount that names neither an order nor a parcel. */
    public const NAMELESS = 'nameless';

    public const NET = 'net';

    protected $table = 'carrier_statement_lines';

    protected $guarded = [];

    protected $casts = ['row_number' => 'integer', 'day' => 'date', 'difference_closed_at' => 'datetime'];

    public function statement(): BelongsTo
    {
        return $this->belongsTo(CarrierStatement::class, 'carrier_statement_id');
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(ProviderFulfillment::class, 'provider_fulfillment_id');
    }
}
