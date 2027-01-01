<?php

namespace App\Models;

use App\Enums\Fulfillment\FulfillmentStatus;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

/** One way a company goes for a parcel it has brought: to take goods back, to change them, or to collect cash. It moves no stock and gives no money back. */
class EntrustedErrand extends Model
{
    public const TAKE_BACK = 'take_back';
    public const EXCHANGE = 'exchange';
    public const COLLECT_CASH = 'collect_cash';

    public const ASKED = 'asked';
    public const MADE = 'made';
    public const REFUSED = 'refused';

    protected $table = 'entrusted_errands';

    protected $guarded = ['id'];

    protected $casts = ['cash' => 'float', 'status' => FulfillmentStatus::class, 'status_read_at' => 'datetime'];

    public function units(): HasMany
    {
        return $this->hasMany(EntrustedErrandUnit::class, 'entrusted_errand_id')->orderBy('id');
    }
}
