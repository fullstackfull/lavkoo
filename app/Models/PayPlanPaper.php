<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A plan a provider confirmed in writing: how many payments, how far apart, for which amounts and until when. It counts once a second person approved it. */
class PayPlanPaper extends Model
{
    protected $fillable = [
        'gateway', 'market', 'currency', 'product', 'payments', 'first_share', 'remainder', 'gap_unit', 'gap_count', 'fees', 'minimum', 'maximum', 'valid_from', 'valid_until',
        'source', 'terms_url', 'written_by',
    ];

    protected $casts = [
        'payments' => 'integer', 'gap_count' => 'integer', 'first_share' => 'decimal:4', 'fees' => 'decimal:3', 'minimum' => 'decimal:3', 'maximum' => 'decimal:3',
        'valid_from' => 'date', 'valid_until' => 'date', 'approved_at' => 'datetime', 'revoked_at' => 'datetime', 'written_by' => 'integer', 'approved_by' => 'integer',
    ];

    public function scopeInForce(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->whereNotNull('approved_at')->whereNull('revoked_at')->whereDate('valid_from', '<=', $today)->whereDate('valid_until', '>=', $today);
    }
}
