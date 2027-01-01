<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryStatementScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The detailed statement of a channel for one period: the second of the four records a settlement leaves. */
class ChannelStatement extends Model
{
    protected $table = 'channel_statements';

    protected $fillable = ['source_id', 'file_id', 'came_by', 'number', 'is_numbered_there', 'in_force', 'currency', 'period_from', 'period_until', 'opening_stated', 'payable_stated', 'closing_stated', 'admin_id', 'approved_at', 'approved_by', 'taken_back_at'];

    protected $casts = ['source_id' => 'integer', 'file_id' => 'integer', 'is_numbered_there' => 'boolean', 'period_from' => 'date', 'period_until' => 'date', 'opening_stated' => 'decimal:6', 'payable_stated' => 'decimal:6', 'closing_stated' => 'decimal:6', 'approved_at' => 'datetime', 'taken_back_at' => 'datetime'];

    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryStatementScope(through: ['channel_statement_sources', 'source_id']));
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ChannelStatementSource::class, 'source_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ChannelStatementLine::class, 'statement_id');
    }

    public function payoutParts(): HasMany
    {
        return $this->hasMany(ChannelPayoutPart::class, 'statement_id');
    }

    public function scopeInForce(Builder $query): Builder
    {
        return $query->whereNotNull($this->qualifyColumn('in_force'));
    }
}
