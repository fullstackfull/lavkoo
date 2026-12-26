<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What the platform and the shop each bore of one discount on one order line, as it was settled when the order was placed.
 *
 * @property int $id
 * @property int $order_id
 * @property int $order_details_id
 * @property int|null $seller_id
 * @property string $seller_is
 * @property string $source
 * @property string|null $reference
 * @property string $taken_off
 * @property string $asked_who_pays
 * @property string $who_pays
 * @property float $shop_percent
 * @property int|null $agreement_id
 * @property float $discount
 * @property float $platform_amount
 * @property float $shop_amount
 * @property string|null $currency_code
 */
class OrderDiscountShare extends Model
{
    public const OFF_THE_GOODS = 'goods';

    public const OFF_THE_DELIVERY = 'delivery';

    protected $fillable = [
        'order_id', 'order_details_id', 'seller_id', 'seller_is', 'source', 'reference', 'taken_off', 'asked_who_pays', 'who_pays', 'shop_percent', 'agreement_id',
        'discount', 'platform_amount', 'shop_amount', 'currency_code', 'replaced_at',
    ];

    protected $casts = [
        'shop_percent' => 'float',
        'discount' => 'float',
        'platform_amount' => 'float',
        'shop_amount' => 'float',
        'replaced_at' => 'datetime',
    ];

    /** Those an edit has not replaced. */
    public function scopeInForce(Builder $query): Builder
    {
        return $query->whereNull($this->getTable() . '.replaced_at');
    }
}
