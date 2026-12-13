<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Scopes\StaffCountryShippingScope;
use App\Services\Storefront\StorefrontCategoryShippingCosts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Class SellerProduct
 *
 * @property int $id Primary
 * @property int $seller_id
 * @property int $category_id
 * @property float $cost
 * @property bool $multiply_qty
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @package App\Models
 */
class CategoryShippingCost extends Model
{
    use HasFactory;

    /**
     * What a per-category delivery charge may be set to: money an operator types, so a number, and never below zero. Zero is legitimate --
     * it is free delivery for that category, and every one of these screens writes a zero itself for a category that has no row yet.
     *
     * Four screens write this column and not one of them asked for anything. The figure reaches
     * `currencyConverter(float|null $amount = 0, ...)` on the two panels, where a word is a TypeError -- an `Error` and not an `Exception`,
     * so no controller's `catch (Exception)` sees it and the operator meets a 500. The seller app's two routes convert with
     * `Convert::usd()`, which is `floatval()`, so the same word was stored as free delivery with a 200 and "successfully updated". A figure
     * below zero was stored as typed by all four, and it is money off the bill: a cart line's charge is `cost * quantity` while the row's
     * `multiply_qty` switch is on, {@see \App\Utils\CartManager::get_shipping_cost()} SUMs those lines with no clamp, and the order banks
     * the total. Both forms already carry `type="number" min="0"` on the input, so the browser refused what the server took.
     *
     * `required` names a refusal that already existed rather than a new one: an empty field was that same TypeError on the panels and a
     * silent zero on the seller app's routes, so the field was never optional -- it was answered with a 500 instead of a message.
     */
    public const COST_RULES = ['required', 'numeric', 'min:0'];

    /**
     * Whether the charge is multiplied by the quantity: a yes or a no, which is all the column holds.
     *
     * This is the seller app's two routes, which wrote `$request->multiply_qty[$key]` straight into the column; the app sends `List<int>`
     * of 0 and 1, which is what `boolean` takes. The panels never posted it as a figure at all -- each sends the ids whose switch is on and
     * the writer answers 1 or 0 by membership -- so there is nothing for this rule to do there.
     */
    public const MULTIPLY_QUANTITY_RULES = ['required', 'boolean'];

    protected $casts = [
        'id' => 'integer',
        'seller_id' => 'integer',
        'category_id' => 'integer',
        'cost' => 'float',
        'multiply_qty' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $fillable = [
        'seller_id',
        'category_id',
        'cost',
        'multiply_qty',
        // The market this cost was typed for (H1-14); empty on every cost of a one-market platform.
        'storefront_country',
    ];

    public function category():BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * The shipping rows an employee restricted to some countries may see (GCC-14c slice 6).
     *
     * Registered here rather than asked for at each call site, so a list, a counter, a picker or a lookup by id written anywhere is narrowed
     * the same way. It does nothing at all for a request no country was bound to, which is every request of the storefront side and every
     * request while the staff country scopes are off.
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new StaffCountryShippingScope());
    }

    /**
     * Only the category costs of a storefront (H1-14).
     *
     * The rule lives in `App\Services\Storefront\StorefrontCategoryShippingCosts`, which narrows nothing while
     * storefronts are off or before the migration has run, so a basket of a one-market platform is priced by the same
     * query it always was.
     *
     * @param Builder<self> $query
     *
     * @return Builder<self>
     */
    public function scopeForStorefront(Builder $query, ?string $country = null): Builder
    {
        return app(StorefrontCategoryShippingCosts::class)->narrow($query, $country);
    }
}
