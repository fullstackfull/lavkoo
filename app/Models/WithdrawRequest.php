<?php

namespace App\Models;

use App\Models\Scopes\WithdrawalMethodMarketScope;
use App\Models\Scopes\StaffCountryPayoutScope;
use App\Models\Scopes\StaffCountryRiderMoneyScope;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Class WithdrawRequest
 *
 * @property int $id
 * @property int|null $seller_id
 * @property int|null $delivery_man_id
 * @property int|null $admin_id
 * @property string $amount
 * @property string|null $currency_code What the amount is counted in, where the wallet it was drawn from had one currency to name.
 * @property int|null $withdrawal_method_id
 * @property array $withdrawal_method_fields
 * @property string|null $transaction_note
 * @property int $approved
 * @property string|null $request_method_type
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @package App\Models
 */
class WithdrawRequest extends Model
{

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'seller_id',
        'delivery_man_id',
        'admin_id',
        'amount',
        'currency_code',
        'withdrawal_method_id',
        'withdrawal_method_fields',
        'transaction_note',
        'approved',
        'request_method_type',
        'updated_at'
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'withdrawal_method_fields' => 'array',
        'approved' => 'integer',
        'request_method_type' => 'string',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryPayoutScope(subject: StaffCountryScope::SUBJECT_SELLER_WITHDRAWS));
        static::addGlobalScope(new StaffCountryRiderMoneyScope());
    }

    /** A delivery man's request carries the seller's id too, but it is paid out of the delivery man's wallet, not the seller's. */
    public function scopeOfSeller($query, int|string $sellerId): void
    {
        $query->where('seller_id', $sellerId)->whereNull('delivery_man_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class, 'seller_id');
    }

    /*  delivery_men->deliveryMan*/
    public function deliveryMan(): BelongsTo
    {
        return $this->belongsTo(DeliveryMan::class, 'delivery_man_id');
    }

    /*  withdraw_method->deliveryMan*/
    public function withdrawMethod(): BelongsTo
    {
        // A paper keeps the method it was filed with, whoever reads it now.
        return $this->belongsTo(WithdrawalMethod::class, 'withdrawal_method_id')->withoutGlobalScope(WithdrawalMethodMarketScope::class);
    }
}
