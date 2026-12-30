<?php

namespace App\Models;

use App\Models\Concerns\KeepsFieldsForItsOwner;
use App\Models\Scopes\SellerMarketOrderScope;
use App\Models\Scopes\StaffCountryOrderScope;
use App\Traits\HidesCustomerBalances;
use App\Services\Address\AddressSnapshot;
use App\Services\Privacy\ReaderOfTheAnswer;
use App\Traits\DemoMaskingTrait;
use Carbon\Carbon;
use DateTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $customer_id
 * @property bool $is_guest
 * @property string $customer_type
 * @property string $payment_status
 * @property string $order_status
 * @property string $payment_method
 * @property string $transaction_ref
 * @property string $payment_by
 * @property string $payment_note
 * @property float $order_amount
 * @property float $init_order_amount
 * @property float $total_tax_amount
 * @property string $tax_type
 * @property string $tax_model
 * @property float $paid_amount
 * @property float $bring_change_amount
 * @property string $bring_change_amount_currency
 * @property float $admin_commission
 * @property bool $is_pause
 * @property string $cause
 * @property string $shipping_address
 * @property DateTime $created_at
 * @property DateTime $updated_at
 * @property float $discount_amount
 * @property string $discount_type
 * @property string $coupon_code
 * @property string $coupon_discount_bearer
 * @property string $shipping_responsibility
 * @property int $shipping_method_id
 * @property float $shipping_cost
 * @property bool $is_shipping_free
 * @property string $order_group_id
 * @property string $verification_code
 * @property bool $verification_status
 * @property int $seller_id
 * @property string $seller_is
 * @property object $shipping_address_data
 * @property int $delivery_man_id
 * @property Carbon|null $deliveryman_assigned_at
 * @property float $deliveryman_charge
 * @property DateTime $expected_delivery_date
 * @property string $order_note
 * @property int $billing_address
 * @property object $billing_address_data
 * @property string $order_type
 * @property float $extra_discount
 * @property string $extra_discount_type
 * @property float $refer_and_earn_discount
 * @property string $free_delivery_bearer
 * @property bool $checked
 * @property string $shipping_type
 * @property string $delivery_type
 * @property string $delivery_service_name
 * @property string $third_party_delivery_tracking_id
 */
class Order extends Model
{
    use HidesCustomerBalances;
    use DemoMaskingTrait;
    use KeepsFieldsForItsOwner;

    /** What the platform and the rider earn on the order. */
    private const FOR_ITS_OWNER = ['admin_commission' => 0, 'deliveryman_charge' => 0];

    protected $fillable = [
        'id',
        'customer_id',
        'is_guest',
        'customer_type',
        'payment_status',
        'order_status',
        'payment_method',
        'transaction_ref',
        'payment_by',
        'payment_note',
        'order_amount',
        'init_order_amount',
        'edit_due_amount',
        'edit_return_amount',
        'total_tax_amount',
        'tax_type',
        'tax_model',
        'paid_amount',
        'bring_change_amount',
        'bring_change_amount_currency',
        'admin_commission',
        'is_pause',
        'cause',
        'shipping_address',
        'discount_type',
        'discount_amount',
        'coupon_code',
        'coupon_discount_bearer',
        'shipping_responsibility',
        'shipping_method_id',
        'shipping_cost',
        'is_shipping_free',
        'order_group_id',
        'verification_code',
        'verification_status',
        'seller_id',
        'seller_is',
        'shipping_address_data',
        'delivery_man_id',
        'deliveryman_assigned_at',
        'deliveryman_charge',
        'expected_delivery_date',
        'order_note',
        'billing_address',
        'billing_address_data',
        'order_type',
        'extra_discount',
        'extra_discount_type',
        'refer_and_earn_discount',
        'free_delivery_bearer',
        'checked',
        'shipping_type',
        'delivery_type',
        'delivery_service_name',
        'third_party_delivery_tracking_id',
        'edited_status',
        'updated_at'
    ];

    protected $casts = [
        'customer_id' => 'integer',
        'is_guest' => 'boolean',
        'customer_type' => 'string',
        'payment_status' => 'string',
        'order_status' => 'string',
        'payment_method' => 'string',
        'transaction_ref' => 'string',
        'payment_by' => 'string',
        'payment_note' => 'string',
        'order_amount' => 'float',
        'init_order_amount' => 'float',
        'total_tax_amount' => 'float',
        'tax_type' => 'string',
        'tax_model' => 'string',
        'refer_and_earn_discount' => 'float',
        'paid_amount' => 'float',
        'bring_change_amount' => 'float',
        'bring_change_amount_currency' => 'string',
        'admin_commission' => 'float',
        'is_pause' => 'boolean',
        'cause' => 'string',
        'shipping_address' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'discount_amount' => 'float',
        'discount_type' => 'string',
        'coupon_code' => 'string',
        'coupon_discount_bearer' => 'string',
        'shipping_responsibility' => 'string',
        'shipping_method_id' => 'integer',
        'shipping_cost' => 'float',
        'is_shipping_free' => 'boolean',
        'order_group_id' => 'string',
        'verification_code' => 'string',
        'verification_status' => 'boolean',
        'seller_id' => 'integer',
        'seller_is' => 'string',
        'shipping_address_data' => 'object',
        'delivery_man_id' => 'integer',
        'deliveryman_assigned_at' => 'datetime',
        'deliveryman_charge' => 'float',
        'order_note' => 'string',
        'billing_address' => 'integer',
        'billing_address_data' => 'object',
        'order_type' => 'string',
        'extra_discount' => 'float',
        'extra_discount_type' => 'string',
        'free_delivery_bearer' => 'string',
        'checked' => 'boolean',
        'shipping_type' => 'string',
        'delivery_type' => 'string',
        'delivery_service_name' => 'string',
        'third_party_delivery_tracking_id' => 'string',
        'edited_status' => 'integer',
        // The two amounts an order edit leaves behind. Cast like every other money column on this model -- without it
        // these two are the only ones that reach an API response as the raw DECIMAL STRING the driver returns, so the
        // seller app reads `order_amount: 201.0` beside `edit_due_amount: "0.000000000000"` from the same row, and the
        // number of decimals depends on whether `2026_05_07_000001` has been run. `edited_status`, added by the same
        // migration as these two, was cast; they were missed.
        'edit_due_amount' => 'float',
        'edit_return_amount' => 'float',
    ];

    protected function isReadByItsOwner(ReaderOfTheAnswer $reader): bool
    {
        return ($this->attributes['seller_is'] ?? null) === 'seller' && $reader->isTheShop(sellerId: $this->attributes['seller_id'] ?? null);
    }

    protected function asOthersReadIt(array $attributes): array
    {
        $isTheirs = app(ReaderOfTheAnswer::class)->isTheRider(riderId: $this->attributes['delivery_man_id'] ?? null);

        return array_replace($attributes, array_intersect_key($isTheirs ? Arr::except(self::FOR_ITS_OWNER, 'deliveryman_charge') : self::FOR_ITS_OWNER, $attributes));
    }

    /** A guest order stores the guest_id in customer_id, so a registered customer's id alone can match a guest's order. */
    public function scopeOwnedByCustomer(Builder $query, int|string|null $customerId): Builder
    {
        return $query->where('customer_id', $customerId)->where('is_guest', 0);
    }

    /**
     * The orders of any of these registered customers, for a search that matched customers by name rather than by id.
     *
     * The plural of the rule above and for the same reason: the courier's own order search plucked the ids of the customers whose name
     * matched and read `whereIn('customer_id', ...)`, so a guest's order whose guest id equalled one of them was listed under a name that
     * was not the buyer's.
     *
     * @param array<array-key, int|string>|Collection<array-key, int|string> $customerIds
     */
    public function scopeOwnedByCustomers(Builder $query, array|Collection $customerIds): Builder
    {
        return $query->whereIn('customer_id', $customerIds)->where('is_guest', 0);
    }

    /** The statuses of an order that has not finished: the parcel is still the shop's to deliver, cancel or return. */
    public const ON_ITS_WAY = ['pending', 'confirmed', 'processing', 'out_for_delivery'];

    /**
     * The only two values `orders.payment_status` may hold, on the model that owns the column.
     *
     * Every surface that lets a person change it asked for this list in its own words: three API controllers spelled `in:paid,unpaid`
     * and the two panels asked for nothing at all, which is how `payment_status` could be written as any string a POST carried. One
     * definition, because the whole platform reads this column by `== 'paid'`: a value that is neither leaves an order permanently
     * un-payable, un-earnable and invisible to every report, with no error anywhere.
     */
    public const PAYMENT_STATUSES = ['paid', 'unpaid'];

    /**
     * The eight values `orders.order_status` may hold, on the model that owns the column.
     *
     * Five surfaces write this column straight from a request and none of them asked what the word was: both order panels, both seller
     * APIs' `order_detail_status`, and the seller app's combined order edit. Two surfaces did ask -- the admin's bulk action and the
     * courier's app -- each with a narrower list of its own, which is a role rule and stays.
     *
     * One definition, because a word outside this list is not an error anywhere: the stock writers read it as "not returned, failed or
     * canceled" and DEDUCT the line's units, the status reaches `order_details.delivery_status` as well, the order leaves every list the
     * panels and the apps build out of these eight, and the person who typed it is answered `status_change_successfully`.
     */
    public const ORDER_STATUSES = ['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered', 'canceled', 'returned', 'failed'];

    /**
     * What `deliveryman_charge` may be set to. It is money the platform OWES a courier for a delivery, so it is a number and it is never
     * below zero; the column is `DECIMAL NOT NULL DEFAULT 0`, and zero -- a delivery that earns the courier nothing -- is a figure an
     * operator may legitimately record.
     *
     * Five screens write it from a posted figure and none of them asked. A negative charge is not a refusal downstream either:
     * {@see \App\Services\DeliveryManWalletService::creditTheDelivery()} ADDS it to the balance and only then returns early on a charge of
     * zero or less, so the early return skipped the ledger ROW and not the money -- a courier lost what a delivery said it owed them, with
     * nothing in the books naming the delivery.
     *
     * Whether the field has to BE there is each writer's own rule and is stated where it is asked: the two `delivery-charge-date-update`
     * endpoints and both panels' amount-and-date screen assign this column unconditionally, so for them it is `['required', ...]`, while the
     * seller app's order-edit screen writes it only when it is posted.
     */
    public const DELIVERY_CHARGE_RULES = ['numeric', 'min:0'];

    /** What `order_type` holds of an order rung up at a till, whichever of the three tills it was. */
    private const COUNTER_SALE = 'POS';

    /**
     * Whether this order was rung up at a till, which changes what two of its columns say. `extra_discount` is what the cashier took off, as
     * an amount or as a percentage, where every other order keeps the delivery money of a free delivery in it. And its coupon is borne by
     * whoever sold it: a shop's till finds only the coupons its shop bears, and the admin's sells the platform's own goods.
     */
    public function isACounterSale(): bool
    {
        return $this->order_type === self::COUNTER_SALE;
    }

    /**
     * What the cashier took off a counter sale, in money, and nothing on any other order. A percentage is stored as it was typed; the till
     * took it of the goods after their own discounts and the coupon, which is what
     * {@see \App\Utils\OrderManager::getOrderTotalPriceSummary()} reads it as for the order's own pages.
     */
    public function whatTheCashierTookOff(float $goodsAfterTheirDiscounts): float
    {
        $goodsAfterTheCoupon = $goodsAfterTheirDiscounts - $this->discount_amount;

        return match (true) {
            !$this->isACounterSale() => 0,
            $this->extra_discount_type === 'percent' => $goodsAfterTheCoupon * $this->extra_discount / 100,
            default => (float) $this->extra_discount,
        };
    }

    /**
     * The customer's own orders that have not finished, which is the question both account-deletion routes ask before closing an account.
     *
     * One place, because the two routes asked it twice and differently: the website counted by `customer_id` alone, so a GUEST whose id
     * happened to equal the customer's -- `guest_users` has its own counter, starting at 1 like the customers' -- refused that customer
     * their own account closure, while the app let the same person through.
     */
    public function scopeOnItsWayForCustomer(Builder $query, int|string|null $customerId): Builder
    {
        return $query->ownedByCustomer($customerId)->whereIn('order_status', self::ON_ITS_WAY);
    }

    public function details(): HasMany
    {
        return $this->hasMany(OrderDetail::class)->orderBy('seller_id', 'ASC');
    }

    /** The provider-side children of this order (M5AZN / Torod Point shipments). */
    public function providerFulfillments(): HasMany
    {
        return $this->hasMany(ProviderFulfillment::class, 'order_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function sellerName(): HasOne
    {
        return $this->hasOne(OrderDetail::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function shipping(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class, 'shipping_method_id');
    }

    public function shippingAddress(): BelongsTo
    {
        return $this->belongsTo(ShippingAddress::class, 'shipping_address');
    }

    public function billingAddress(): BelongsTo
    {
        return $this->belongsTo(ShippingAddress::class, 'billing_address');
    }

    public function deliveryMan(): BelongsTo
    {
        return $this->belongsTo(DeliveryMan::class, 'delivery_man_id');
    }

    /* delivery_man_review -> deliveryManReview */
    public function deliveryManReview(): HasOne
    {
        return $this->hasOne(Review::class, 'order_id')->whereNotNull('delivery_man_id');
    }

    /* order_transaction -> orderTransaction */
    public function orderTransaction(): HasOne
    {
        return $this->hasOne(OrderTransaction::class, 'order_id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_code', 'code');
    }

    /* order_status_history -> orderStatusHistory */
    public function orderStatusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    /* order_details -> orderDetails */
    public function orderDetails(): HasMany
    {
        return $this->hasMany(OrderDetail::class, 'order_id');
    }

    public function refundRequest(): HasOne
    {
        return $this->hasOne(RefundRequest::class, 'order_id');
    }

    /* offline_payments -> offlinePayments */
    public function offlinePayments(): BelongsTo
    {
        return $this->belongsTo(OfflinePayments::class, 'id', 'order_id');
    }

    /* verification_images -> verificationImages */
    public function verificationImages(): HasMany
    {
        return $this->hasMany(OrderDeliveryVerification::class, 'order_id');
    }

    public function orderEditHistory()
    {
        return $this->hasMany(OrderEditHistory::class, 'order_id');
    }

    public function latestEditHistory(): HasOne
    {
        return $this->hasOne(OrderEditHistory::class, 'order_id')
            ->where(function ($query) {
                $query->where('order_due_amount', '>', 0)
                    ->orWhere('order_return_amount', '>', 0);
            })
            ->when(($this->edit_due_amount <= 0) || ($this->edit_return_amount <= 0),
                function ($query) {
                    $query->where(function ($q) {
                        $q->whereIn('order_due_payment_status', ['paid', 'unpaid'])
                            ->orWhereIn('order_return_payment_status', ['pending', 'returned']);
                    });
                }
            )
            ->latest('id');
    }


    public function getBillingAddressDataAttribute($value)
    {
        if (blank($value) || empty((array) $value)) {
            return null;
        }
        $decoded = is_string($value) ? json_decode($value) : $value;
        return empty((array) $decoded) ? null : $decoded;
    }

    public function getShippingAddressDataAttribute($value)
    {
        if (blank($value) || empty((array) $value)) {
            return null;
        }
        $decoded = is_string($value) ? json_decode($value) : $value;
        return empty((array) $decoded) ? null : $decoded;
    }

    /**
     * The delivery address as the order was placed with it, or null when it kept none. An old copy (no region, city or National
     * Address keys) and one that was encoded twice by mistake both read as the address they hold.
     *
     * @return array<string, mixed>|null
     */
    public function shippingAddressSnapshot(): ?array
    {
        return self::decodeAddressSnapshot(stored: $this->attributes['shipping_address_data'] ?? null);
    }

    /** @return array<string, mixed>|null */
    public function billingAddressSnapshot(): ?array
    {
        return self::decodeAddressSnapshot(stored: $this->attributes['billing_address_data'] ?? null);
    }

    /** The city the order delivers to: the one in the copy it kept, and the saved address it points to only when the copy names none. */
    public function deliveryCity(): ?string
    {
        $copy = $this->shippingAddressSnapshot();
        $keptCity = $copy === null ? null : AddressSnapshot::cityName($copy);

        return $keptCity ?? $this->shippingAddress?->city;
    }

    private static function decodeAddressSnapshot(mixed $stored): ?array
    {
        for ($pass = 0; $pass < 2 && is_string($stored); $pass++) {
            $stored = json_decode($stored, true);
        }

        return is_array($stored) && $stored !== [] ? $stored : null;
    }


    protected static function boot(): void
    {
        parent::boot();
        static::addGlobalScope(new StaffCountryOrderScope());
        static::addGlobalScope(new SellerMarketOrderScope());
        //static::addGlobalScope(new RememberScope);
    }
}
