<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryStatementScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Whoever sends the shop statements of its money: one marketplace account, gateway or carrier, of one company, country and currency. */
class ChannelStatementSource extends Model
{
    protected $table = 'channel_statement_sources';

    protected $fillable = ['kind', 'provider', 'name', 'account_id', 'legal_entity_id', 'storefront_country', 'currency', 'bank_account_id', 'template', 'names_of_columns', 'decided_kinds', 'costs_are_written', 'days_to_arrive', 'is_active', 'identity', 'admin_id'];

    protected $casts = ['account_id' => 'integer', 'legal_entity_id' => 'integer', 'bank_account_id' => 'integer', 'names_of_columns' => 'array', 'decided_kinds' => 'array', 'days_to_arrive' => 'integer', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryStatementScope());
    }

    public function statements(): HasMany
    {
        return $this->hasMany(ChannelStatement::class, 'source_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SalesChannelAccount::class, 'account_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(ChannelBankAccount::class, 'bank_account_id');
    }
}
