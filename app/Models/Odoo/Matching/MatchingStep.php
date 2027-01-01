<?php

namespace App\Models\Odoo\Matching;

use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step of the trail. It is only ever added to. */
class MatchingStep extends Model
{
    protected $table = 'odoo_matching_steps';

    protected $guarded = [];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'created_at' => 'datetime',
        'by_admin' => 'integer',
    ];

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static fn (): bool => false);
        static::deleting(static fn (): bool => false);
    }

    /** @return BelongsTo<Admin, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(related: Admin::class, foreignKey: 'by_admin');
    }
}
