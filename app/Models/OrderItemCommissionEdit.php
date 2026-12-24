<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What one edit of an order changed of the commission recorded for one of its lines.
 *
 * @property int $id
 * @property int $order_id
 * @property int $order_details_id
 * @property int $order_edit_history_id
 * @property int $seller_id
 * @property string $seller_is
 * @property float $commissionable_before
 * @property float $commissionable_after
 * @property float $commission_before
 * @property float $commission_after
 * @property string|null $currency
 */
class OrderItemCommissionEdit extends Model
{
    /** What a ledger entry of an edit is referenced by, with the id of a row of this table. */
    public const LEDGER_REFERENCE = 'order_edit';

    protected $fillable = [
        'order_id', 'order_details_id', 'order_edit_history_id', 'seller_id', 'seller_is',
        'commissionable_before', 'commissionable_after', 'commission_before', 'commission_after', 'currency',
    ];

    protected $casts = [
        'commissionable_before' => 'float',
        'commissionable_after' => 'float',
        'commission_before' => 'float',
        'commission_after' => 'float',
    ];
}
