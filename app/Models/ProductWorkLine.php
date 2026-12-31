<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One product of a work: what was asked for it, and what it was before and after. */
class ProductWorkLine extends Model
{
    public const WAITING = 'waiting';
    public const DONE = 'done';
    public const REFUSED = 'refused';
    public const TAKEN_BACK = 'taken_back';

    /** It was changed again since, so the work that is taken back leaves it as it is. */
    public const KEPT = 'kept';

    protected $fillable = ['product_work_id', 'product_id', 'line', 'name', 'state', 'asked', 'change', 'reason'];

    protected $casts = ['product_work_id' => 'integer', 'product_id' => 'integer', 'line' => 'integer', 'asked' => 'array', 'change' => 'array'];

    public function work(): BelongsTo
    {
        return $this->belongsTo(ProductWork::class, 'product_work_id');
    }
}
