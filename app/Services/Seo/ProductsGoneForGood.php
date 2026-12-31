<?php

namespace App\Services\Seo;

use App\Models\Category;
use App\Models\Product;
use App\Models\Redirect;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Facades\Schema;

/**
 * The addresses of the products that were deleted. Such an address answers 410, "gone", and not 404: a search engine asks again and again for a page it
 * may only have missed, and drops one it is told is gone.
 *
 * An address is kept among the moved addresses of the shop, as a road that is closed: it leads nobody anywhere until a person opens it there, and then it
 * leads to the department the product stood in. So a deleted product is one more line on a page the shop already has.
 */
final class ProductsGoneForGood
{
    private const GONE = 410;

    private const PATH = '/product/';

    private const DEPARTMENT = '/category/';

    public function __construct(private readonly StorefrontMarketRows $markets, private readonly ProductCodeScope $products)
    {
    }

    /** To be told before the row goes. Deleting a product never fails for the sake of its address. */
    public function remember(Product $product): void
    {
        rescue(function () use ($product): void {
            if (blank($product->slug) || (int) $product->request_status !== 1 || !Schema::hasTable('redirects')) {
                return;
            }

            $department = Category::query()->find($product->category_id)?->wordInItsAddress();
            $market = $this->markets->stampFor('redirects', $this->products->countryOfProduct($product));

            Redirect::query()->firstOrCreate(['from_path' => self::PATH . $product->slug], [
                'to_path' => $department === null ? '/products' : self::DEPARTMENT . $department,
                'status_code' => self::GONE,
                'match_type' => 'exact',
                'is_active' => false,
                'created_by_type' => 'system',
                ...($market === null ? [] : [StorefrontMarketRows::COLUMN => $market]),
            ]);
        });
    }

    /** The road kept for a product that was here and is deleted, or null for an address no product had. */
    public function at(string $slug): ?Redirect
    {
        return Schema::hasTable('redirects')
            ? Redirect::query()->where('from_path', self::PATH . $slug)->where('status_code', self::GONE)->first()
            : null;
    }

    public function departmentOf(Redirect $road): ?int
    {
        return str_starts_with($road->to_path, self::DEPARTMENT)
            ? Category::query()->ledToBy(substr($road->to_path, strlen(self::DEPARTMENT)))->value('id')
            : null;
    }
}
