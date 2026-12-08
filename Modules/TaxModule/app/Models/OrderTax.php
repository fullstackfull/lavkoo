<?php

namespace Modules\TaxModule\app\Models;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class OrderTax extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /**
     * `tax_rate` is cast like the three money columns beside it, and the two casts that named no column are gone.
     *
     * The migration declares `tax_rate` `double(23, 8)` -- the same money type as `tax_amount`, `before_tax_amount` and
     * `after_tax_amount` -- and it was the only one of the four left out, so the seller app's VAT report was handed one field as the
     * driver's string beside three numbers (`Api/v3/VendorTaxReportController` eager-loads `orderTaxes.tax` and returns the rows).
     * `Modules\TaxModule\app\Models\Tax` casts its own `tax_rate` already; this is the same column copied onto the order.
     *
     * `tax_percentage` and `store_id` were cast here and are created by no migration of this repository. A cast for an attribute that
     * does not exist never fires, so removing them changes nothing at runtime -- but a reader who believed them would look for columns
     * that are not there, and `EveryCastOfAModuleModelNamesAColumnThatExistsTest` now refuses a third.
     */
    protected $casts = [
        'tax_rate' => 'float',
        'tax_amount' => 'float',
        'before_tax_amount' => 'float',
        'after_tax_amount' => 'float',
        'order_id' => 'integer',
        'tax_id' => 'integer',
        'system_tax_setup_id' => 'integer',
    ];


    public function Orders(): HasMany
    {
        return $this->hasMany(Order::class, 'order_id');
    }

    public function store(): MorphTo
    {
        return $this->morphTo();
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }
}
