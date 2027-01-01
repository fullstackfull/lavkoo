<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryStatementScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An account of one company at its bank, in one currency. */
class ChannelBankAccount extends Model
{
    protected $table = 'channel_bank_accounts';

    protected $fillable = ['name', 'ending', 'legal_entity_id', 'storefront_country', 'currency', 'is_active', 'admin_id'];

    protected $casts = ['legal_entity_id' => 'integer', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryStatementScope());
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ChannelBankLine::class, 'bank_account_id');
    }
}
