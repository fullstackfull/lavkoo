<?php

namespace App\Models\Odoo\Matching;

use App\Models\Scopes\StaffCountryCompanyRowScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The frozen result of one month. */
class MatchingClosing extends Model
{
    protected $table = 'odoo_matching_closings';

    protected $guarded = [];

    protected $casts = [
        'period_from' => 'date:Y-m-d',
        'period_until' => 'date:Y-m-d',
        'cut_at' => 'datetime',
        'totals' => 'array',
        'blockers' => 'array',
        'bridge' => 'array',
        'books' => 'array',
        'approved_at' => 'datetime',
        'version' => 'integer',
        'frozen_by' => 'integer',
        'approved_by' => 'integer',
    ];

    public const FROZEN = 'frozen';
    public const ASKED = 'asked';
    public const APPROVED = 'approved';
    /** The month was frozen once more. */
    public const REPLACED = 'replaced';

    /** An employee of some countries reads the rows of their own companies. Inert for whoever is not narrowed, and for every run. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }

    /** @return HasMany<MatchingClosingItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(related: MatchingClosingItem::class, foreignKey: 'odoo_matching_closing_id');
    }

    /** Whether Odoo takes no entry of this month from anybody any more. A lock of one kind of document, or one with exceptions for advisers, leaves it open. */
    public function booksAreLocked(): bool
    {
        $wholeLocks = array_intersect_key($this->books['locks'] ?? [], ['fiscalyear_lock_date' => true, 'hard_lock_date' => true]);

        return $wholeLocks !== [] && max($wholeLocks) >= $this->period_until->format('Y-m-d');
    }
}
