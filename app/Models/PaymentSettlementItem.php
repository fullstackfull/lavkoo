<?php

namespace App\Models;

use App\Services\Payments\Settlements\Enums\ItemKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * One collection, refund or dispute of a gateway, with what was expected of it on that day. Amounts are signed as the shop sees them: a refund is below nought.
 *
 * What was expected is written once: an empty figure may be filled in when somebody sets the rules it waited for, and a rate or a tariff of a later day never
 * works a written one out again.
 *
 * @property int $id
 * @property ItemKind $kind
 * @property string $attempt_key
 * @property string $paid_currency
 * @property string $paid_amount
 * @property string|null $settled_currency
 * @property string|null $settled_amount before any fee; null where nobody can say it yet
 * @property string|null $expected_fee
 * @property string|null $expected_share the part of the fee that is for the customer's instalments
 * @property string|null $programme the bank, the lending company or the network of outlets
 * @property string|null $expected_fee_tax
 * @property string|null $expected_net
 * @property CarbonImmutable $happened_on
 * @property CarbonImmutable|null $expected_on
 */
class PaymentSettlementItem extends Model
{
    protected $table = 'payment_settlement_items';

    protected $guarded = ['id'];

    protected $casts = [
        'kind' => ItemKind::class,
        'parent_id' => 'integer',
        'order_id' => 'integer',
        'merchant_account_id' => 'integer',
        'profile_id' => 'integer',
        'company_id' => 'integer',
        'order_amount' => 'string',
        'paid_amount' => 'string',
        'settled_amount' => 'string',
        'rate' => 'string',
        'rate_day' => 'immutable_date',
        'books_amount' => 'string',
        'books_rate' => 'string',
        'expected_fee' => 'string',
        'expected_share' => 'string',
        'expected_fee_tax' => 'string',
        'expected_net' => 'string',
        'worked_out_by' => 'array',
        'happened_on' => 'immutable_date',
        'expected_on' => 'immutable_date',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $item): void {
            $rewritten = array_filter(array_keys($item->getDirty()), static fn (string $column): bool => $column !== 'updated_at' && $item->getRawOriginal($column) !== null);
            if ($rewritten !== []) {
                throw new LogicException('What was expected of a payment is written once.');
            }
        });
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PaymentSettlementProfile::class, 'profile_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentGatewayAccount::class, 'merchant_account_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function ties(): HasMany
    {
        return $this->hasMany(PaymentSettlementTie::class, 'item_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(PaymentSettlementShare::class, 'item_id');
    }

    public function differences(): HasMany
    {
        return $this->hasMany(PaymentSettlementDifference::class, 'item_id');
    }

    public function scopeOfLiveMoney(Builder $query): Builder
    {
        return $query->where('environment', 'live');
    }
}
