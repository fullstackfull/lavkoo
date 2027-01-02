<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryStatementScope;
use App\Services\Odoo\Channels\MovementKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One signed movement of a statement, as the shop sees it: above nought it gets, below nought is taken from it. */
class ChannelStatementLine extends Model
{
    protected $table = 'channel_statement_lines';

    protected $fillable = ['statement_id', 'source_id', 'line', 'kind', 'tax_of', 'label', 'order_reference', 'package_reference', 'item_reference', 'sku', 'fulfilled_by', 'funded_by', 'currency', 'amount', 'tax_inside', 'original_currency', 'original_amount', 'provider_rate', 'happened_on', 'in_force', 'alike_key', 'may_repeat', 'decided_by', 'decided_at'];

    protected $casts = ['statement_id' => 'integer', 'source_id' => 'integer', 'line' => 'integer', 'kind' => MovementKind::class, 'tax_of' => MovementKind::class, 'amount' => 'decimal:6', 'tax_inside' => 'decimal:6', 'original_amount' => 'decimal:6', 'provider_rate' => 'decimal:10', 'happened_on' => 'date', 'may_repeat' => 'boolean', 'decided_at' => 'datetime'];

    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryStatementScope(through: ['channel_statement_sources', 'source_id']));
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(ChannelStatement::class, 'statement_id');
    }

    public function scopeInForce(Builder $query): Builder
    {
        return $query->whereNotNull($this->qualifyColumn('in_force'));
    }
}
