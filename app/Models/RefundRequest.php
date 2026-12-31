<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryRefundScope;
use App\Traits\HidesCustomerBalances;
use App\Traits\StorageTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RefundRequest extends Model
{
    use HidesCustomerBalances;
    use HasFactory,StorageTrait;

    /**
     * The four words `refund_requests.status` may hold, on the model that owns the column.
     *
     * Both panels asked for this list in their own words -- `Admin\RefundStatusRequest` and `Vendor\RefundStatusRequest` each spelled
     * `in:pending,approved,rejected,refunded` -- and the seller app's two routes asked `required` and nothing else, then wrote
     * `$refund->status = $request->refund_status` with whatever arrived.
     *
     * What a word outside the list costs is not a bad string in a column. None of the handler's three `== 'pending'|'approved'|'rejected'`
     * branches match it, so `order_details.refund_request` keeps the number it had while the request's own status becomes the word; no
     * `OrderStatusEvent` is dispatched, so the customer is told nothing; the route answers 200 and "refund status updated successfully!";
     * and {@see \App\Http\Controllers\Admin\Order\RefundController::index()} lists refunds by this column, one tab per word, so the
     * request appears under no tab and no operator can reach it again.
     *
     * One definition, because this is one vocabulary: the panels now ask the list rather than repeat it, and the app routes ask it at all.
     */
    public const STATUSES = ['pending', 'approved', 'rejected', 'refunded'];

    protected $fillable = [
        'order_details_id',
        'customer_id',
        'status',
        'approved_count',
        'denied_count',
        'amount',
        'product_id',
        'order_id',
        'refund_reason',
        'images',
        'approved_note',
        'rejected_note',
        'payment_info',
        'change_by',
    ];
    protected $casts = [
        'order_details_id' => 'integer',
        'customer_id' => 'integer',
        'status'=>'string',
        'amount' => 'float',
        'product_id' => 'integer',
        'order_id' => 'integer',
        'refund_reason'=>'string',
        'approved_note'=>'string',
        'rejected_note'=>'string',
        'payment_info'=>'string',
        'change_by'=>'string',
        'images' => 'array',
        'quantity' => 'integer',
        'exchange_order_id' => 'integer',
        'is_guest' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryRefundScope());
    }

    public function customer():BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }
    public function product():BelongsTo
    {
        return $this->belongsTo(Product::class,'product_id');
    }
    /* order_details->orderDetails */
    public function orderDetails():BelongsTo
    {
        return $this->belongsTo(OrderDetail::class,'order_details_id');
    }
    public function order():BelongsTo
    {
        return $this->belongsTo(Order::class,'order_id');
    }
    /* refund_status->refundStatus */
    public function refundStatus():HasMany
    {
        return $this->hasMany(RefundStatus::class,'refund_request_id');
    }
    public function getImagesFullUrlAttribute():array|null
    {
        $images = [];
        $value = $this->images;
        if ($value){
            foreach ($value as $item){
                $item = isset($item['image_name']) ? (array)$item : ['image_name' => $item, 'storage' => 'public'];
                $images[] =  $this->storageLink('refund',$item['image_name'],$item['storage'] ?? 'public');
            }
        }
        return $images;
    }
    protected $appends = ['images_full_url'];
}
