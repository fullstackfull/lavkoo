<?php

namespace App\Models\Odoo\Matching;

use App\Enums\Odoo\MatchState;
use App\Models\Scopes\StaffCountryCompanyRowScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** How the records of one event stand to each other now. */
class MatchingItem extends Model
{
    protected $table = 'odoo_matching_items';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:6',
        'other_amount' => 'decimal:6',
        'difference' => 'decimal:6',
        'company_amount' => 'decimal:6',
        'company_difference' => 'decimal:6',
        'happened_on' => 'date:Y-m-d',
        'due_on' => 'date:Y-m-d',
        'state' => MatchState::class,
        'document_state' => MatchState::class,
        'stock_state' => MatchState::class,
        'settlement_state' => MatchState::class,
        'bank_state' => MatchState::class,
        'tax_state' => MatchState::class,
        'aspects' => 'array',
        'evidence' => 'array',
        'is_pending' => 'boolean',
        'compared_at' => 'datetime',
    ];

    /** An employee of some countries reads the rows of their own companies. Inert for whoever is not narrowed, and for every run. */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryCompanyRowScope());
    }

    /** What people call it: the number on its first paper, and only where there is none the name of the event. */
    public function name(): string
    {
        return (string) (($this->evidence[0]['reference'] ?? '') ?: $this->event);
    }

    /** @return HasOne<MatchingCase, $this> */
    public function case(): HasOne
    {
        return $this->hasOne(related: MatchingCase::class, foreignKey: 'odoo_matching_item_id');
    }

    /** @return HasMany<MatchingRef, $this> */
    public function refs(): HasMany
    {
        return $this->hasMany(related: MatchingRef::class, foreignKey: 'odoo_matching_item_id');
    }

    /** @return BelongsTo<MatchingLimit, $this> */
    public function limit(): BelongsTo
    {
        return $this->belongsTo(related: MatchingLimit::class, foreignKey: 'odoo_matching_limit_id');
    }
}
