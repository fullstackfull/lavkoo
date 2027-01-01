<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One file a shipping company settles by. It counts only while it is taken. */
class CarrierStatement extends Model
{
    public const PREVIEW = 'preview';

    public const TAKEN = 'taken';

    public const TAKEN_BACK = 'taken_back';

    protected $table = 'carrier_statements';

    protected $guarded = [];

    protected $casts = [
        'fees_are_kept_from_the_cash' => 'boolean', 'first_day' => 'date', 'last_day' => 'date', 'names' => 'array', 'taken_at' => 'datetime', 'taken_back_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(CarrierStatementLine::class, 'carrier_statement_id');
    }

    /** @param Builder<self> $query */
    public function scopeOfAccount(Builder $query, string $provider, string $accountKey): void
    {
        $query->where('provider', $provider)->where('account_key', $accountKey);
    }
}
