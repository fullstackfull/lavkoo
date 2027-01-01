<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryStatementScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One line the bank wrote: the only proof here that money arrived. */
class ChannelBankLine extends Model
{
    protected $table = 'channel_bank_lines';

    protected $fillable = ['bank_account_id', 'file_id', 'came_by', 'line', 'booked_on', 'value_on', 'currency', 'amount', 'charge', 'sent_currency', 'sent_amount', 'reference', 'description', 'in_force', 'alike_key', 'may_repeat', 'reversed_by_id'];

    protected $casts = ['bank_account_id' => 'integer', 'file_id' => 'integer', 'line' => 'integer', 'booked_on' => 'date', 'value_on' => 'date', 'amount' => 'decimal:6', 'charge' => 'decimal:6', 'sent_amount' => 'decimal:6', 'may_repeat' => 'boolean', 'reversed_by_id' => 'integer'];

    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryStatementScope(through: ['channel_bank_accounts', 'bank_account_id']));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChannelBankAccount::class, 'bank_account_id');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(ChannelBankUse::class, 'bank_line_id');
    }

    public function scopeInForce(Builder $query): Builder
    {
        return $query->whereNotNull($this->qualifyColumn('in_force'));
    }
}
