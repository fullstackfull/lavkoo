<?php

namespace App\Models;

use App\Models\Concerns\RecordsEveryChangeAsOneAction;
use App\Models\Scopes\WithdrawalMethodMarketScope;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Class WithdrawalMethod
 *
 * @property int $id
 * @property string $method_name
 * @property array $method_fields
 * @property bool $is_default
 * @property bool $is_active
 * @property bool $vendor_status
 * @property bool $customer_status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @package App\Models
 */
class WithdrawalMethod extends Model
{
    use HasFactory;
    use RecordsEveryChangeAsOneAction;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'method_name',
        'method_fields',
        'is_default',
        'is_active',
        'vendor_status',
        'customer_status',
        'storefront_country',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    /** Which market a row is of decides who reads it; it is no part of what an app or a page is answered. */
    protected $hidden = ['storefront_country'];

    protected $casts = [
        'method_fields' => 'array',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'vendor_status' => 'boolean',
        'customer_status' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new WithdrawalMethodMarketScope(ofACountry: true));
    }

    protected function scopeOfStatus($query, $status): void
    {
        $query->where('is_active', $status);
    }

    public function vendor_withdraw_method(): HasMany
    {
        return $this->hasMany(VendorWithdrawMethodInfo::class, 'withdraw_method_id');
    }
}
