<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A product of the house that is running low or is sold out: how many are left, since when, and when the house was told. */
class LowShelf extends Model
{
    protected $fillable = ['product_id', 'left', 'told_at'];

    protected $casts = ['product_id' => 'integer', 'left' => 'integer', 'told_at' => 'datetime'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
