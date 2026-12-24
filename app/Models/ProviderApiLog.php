<?php

namespace App\Models;

use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One outbound provider API call, with secrets removed and bodies truncated. Never holds credentials. */
class ProviderApiLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'provider_api_logs';

    protected $guarded = [];

    protected $casts = [
        'provider_fulfillment_id' => 'integer',
        'request_summary' => 'array',
        'response_status' => 'integer',
        'success' => 'boolean',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
    ];

    /**
     * The calls made under one account of a carrier. A call that names none was made under the platform-wide one, which is also every call from
     * before an account was written down.
     */
    public function scopeMadeUnder(Builder $calls, ProviderConfig $account): void
    {
        if ($account->country === '') {
            $calls->when(FulfillmentSchema::shipmentsNameTheirAccount(), static fn (Builder $named) => $named->whereNull(ShipmentAccounts::COLUMN));

            return;
        }

        $own = $account->idOfACountrysOwnAccount();
        // An account that was never opened has made no call, which is not the same as a call that names none.
        $own === null || !FulfillmentSchema::shipmentsNameTheirAccount() ? $calls->whereRaw('1 = 0') : $calls->where(ShipmentAccounts::COLUMN, $own);
    }
}
