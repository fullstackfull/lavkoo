<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cash a shipping company says it collected, or paid over to the bank of the shop. */
class CarrierCashMovement extends Model
{
    protected $table = 'carrier_cash_movements';

    protected $guarded = [];

    protected $casts = [
        'happened_at' => 'datetime',
        'period_from' => 'datetime',
        'period_until' => 'datetime',
        'received_day' => 'date',
        'difference_closed_at' => 'datetime',
        'difference_closed_by' => 'integer',
        'told' => 'array',
    ];

    public const REPORT = 'report';

    public const TRANSFER = 'transfer';

    public const TO_CREDIT = 'to_credit';

    public const OTHER = 'other';

    public const COMPLETED = 'completed';

    /** @param Builder<self> $query */
    public function scopeOfAccount(Builder $query, string $provider, string $accountKey): void
    {
        $query->where('provider', $provider)->where('account_key', $accountKey);
    }

    public function bankUses(): HasMany
    {
        return $this->hasMany(ChannelBankUse::class, 'carrier_cash_movement_id');
    }

    /** What the company calls it. */
    public function nameOfIt(): string
    {
        return (string) ($this->report_id ?? $this->external_key);
    }
}
