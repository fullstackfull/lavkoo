<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryChannelAccountScope;
use Illuminate\Database\Eloquent\Model;

/** One outbound call to a sales channel, with everything secret or personal removed before it was stored. */
class SalesChannelApiLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'sales_channel_api_logs';

    protected $guarded = [];

    protected $casts = [
        'account_id' => 'integer',
        'request_summary' => 'array',
        'success' => 'boolean',
        'dry_run' => 'boolean',
    ];

    /**
     * A call was made for one ACCOUNT, so an employee of some countries reads the calls of the accounts that sell there; a call that names no
     * account is nobody's who is restricted (G1-12). Inert for every request that binds no country.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new StaffCountryChannelAccountScope());
    }
}
