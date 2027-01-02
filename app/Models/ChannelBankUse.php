<?php

namespace App\Models;

use App\Services\Odoo\Channels\MovementKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an amount of a bank line was used for: a payout that arrived, what a shipping company paid over, or a fee the bank line itself took. An amount is used once. */
class ChannelBankUse extends Model
{
    protected $table = 'channel_bank_uses';

    protected $fillable = ['bank_line_id', 'payout_id', 'carrier_cash_movement_id', 'statement_id', 'fee_kind', 'amount', 'settled', 'settled_currency', 'bank_fee', 'rate', 'rate_day', 'rate_from', 'exchange_difference', 'admin_id', 'taken_back_at'];

    protected $casts = ['bank_line_id' => 'integer', 'payout_id' => 'integer', 'carrier_cash_movement_id' => 'integer', 'statement_id' => 'integer', 'fee_kind' => MovementKind::class, 'amount' => 'decimal:6', 'settled' => 'decimal:6', 'bank_fee' => 'decimal:6', 'rate' => 'decimal:10', 'rate_day' => 'date', 'exchange_difference' => 'decimal:6', 'taken_back_at' => 'datetime'];

    public function bankLine(): BelongsTo
    {
        return $this->belongsTo(ChannelBankLine::class, 'bank_line_id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(ChannelPayout::class, 'payout_id');
    }

    public function carrierTransfer(): BelongsTo
    {
        return $this->belongsTo(CarrierCashMovement::class, 'carrier_cash_movement_id');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('taken_back_at'));
    }
}
