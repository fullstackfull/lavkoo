<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One place of ours that one scope of a carrier needs and nothing certain answers. There is never a second row for the same two. */
class CarrierPlaceQuestion extends Model
{
    public const AMBIGUOUS = 'ambiguous';

    public const MISSING = 'missing';

    public const CONFLICT = 'conflict';

    public const HELD = 'held';

    protected $table = 'carrier_place_questions';

    protected $guarded = [];

    protected $casts = [
        'scope_id' => 'integer',
        'place_id' => 'integer',
        'orders_waiting' => 'integer',
        'asked_at' => 'datetime',
        'answered_at' => 'datetime',
    ];

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('answered_at');
    }

    public function scope(): BelongsTo
    {
        return $this->belongsTo(CarrierPlaceScope::class, 'scope_id');
    }
}
