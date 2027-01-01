<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryStatementScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A payout a channel announced: the third record. That it was announced does not say that it arrived. */
class ChannelPayout extends Model
{
    protected $table = 'channel_payouts';

    protected $fillable = ['source_id', 'reference', 'in_force', 'currency', 'amount', 'announced_on', 'expected_on', 'state', 'admin_id', 'taken_back_at'];

    protected $casts = ['source_id' => 'integer', 'amount' => 'decimal:6', 'announced_on' => 'date', 'expected_on' => 'date', 'taken_back_at' => 'datetime'];

    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryStatementScope(through: ['channel_statement_sources', 'source_id']));
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ChannelStatementSource::class, 'source_id');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(ChannelPayoutPart::class, 'payout_id');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(ChannelBankUse::class, 'payout_id');
    }

    public function scopeInForce(Builder $query): Builder
    {
        return $query->whereNotNull($this->qualifyColumn('in_force'));
    }
}
