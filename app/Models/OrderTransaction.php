<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryOrderScope;
use App\Services\Staff\StaffCountryScope;
use App\Traits\HidesCustomerBalances;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\TaxModule\app\Models\OrderTax;

/**
 * Class OrderTransaction
 *
 * @property int $seller_id
 * @property int $shop_id
 * @property int $order_id
 * @property float $order_amount
 * @property float $seller_amount
 * @property float $admin_commission
 * @property string|null $received_by
 * @property string|null $status
 * @property float $delivery_charge
 * @property float $tax
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property int|null $customer_id
 * @property string|null $seller_is
 * @property string $delivered_by
 * @property string|null $payment_method
 * @property string|null $transaction_id
 *
 * @package App\Models
 */
class OrderTransaction extends Model
{
    use HidesCustomerBalances;
    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'seller_id',
        'shop_id',
        'order_id',
        'order_amount',
        'seller_amount',
        'admin_commission',
        'received_by',
        'status',
        'delivery_charge',
        'tax',
        'customer_id',
        'seller_is',
        'delivered_by',
        'payment_method',
        'transaction_id',
        'created_at',
        'updated_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'seller_id' => 'integer',
        'order_id' => 'integer',
        'order_amount' => 'float',
        'seller_amount' => 'float',
        'admin_commission' => 'float',
        'received_by' => 'integer',
        'payment_method' => 'string',
        'tax' => 'float',
        'delivery_charge' => 'float',
        'admin_expense' => 'float',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryOrderScope(subject: StaffCountryScope::SUBJECT_ORDER_TRANSACTIONS, orderIdColumn: 'order_id'));
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class, 'seller_id');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function orderDetails(): HasMany
    {
        return $this->hasMany(OrderDetail::class, 'order_id', 'order_id');
    }

    public function orderTaxes(): HasMany
    {
        return $this->hasMany(OrderTax::class, 'order_id', 'order_id')
            ->where('tax_for', 'tax_for_orders');
    }

    /**
     * The transactions of one registered customer's own orders (A2-10).
     *
     * `order_transactions.customer_id` carries a GUEST's id as readily as a customer's -- a guest checkout takes its id from
     * `guest_users`' own counter, whose floor is 1 exactly as the customers' is -- and this table has no `is_guest` column to tell the
     * two apart. The order it belongs to does, so the question is asked there: `Order::ownedByCustomer()`, through the relation this
     * table already has. The transaction's own column is kept beside it, so this only ever narrows what the filter answered.
     */
    public function scopeOfTheCustomersOwnOrders(Builder $query, int|string|null $customerId): Builder
    {
        return $query->where('customer_id', $customerId)
            ->whereHas('order', static fn (Builder $order): Builder => $order->ownedByCustomer(customerId: $customerId));
    }
}
