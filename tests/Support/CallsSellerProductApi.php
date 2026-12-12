<?php

namespace Tests\Support;

use App\Http\Controllers\RestAPI\v2\seller\ProductController as ProductControllerV2;
use App\Http\Controllers\RestAPI\v3\seller\ProductController as ProductControllerV3;
use App\Models\Seller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The seller apps' add and edit of a product (API v2 and v3), driven so that nothing is ever created: each request is made to fail on a field that has
 * nothing to do with the code (no price), so what is read is only whether the code was one of the refusals. The seller is number 5, approved, with a shop.
 * The test class builds the product table first (BuildsCodeScopeCatalog) and calls createSellerTables() and useTaxIncludedPrices() in its set-up.
 */
trait CallsSellerProductApi
{
    private const SELLER_TOKEN = 'a-seller-token-that-is-longer-than-thirty-characters';

    private function createSellerTables(): void
    {
        Schema::dropIfExists('sellers');
        Schema::create('sellers', function ($table) {
            $table->id();
            $table->string('status')->nullable();
            $table->text('auth_token')->nullable();
            $table->softDeletes();
        });
        DB::table('sellers')->insert(['id' => 5, 'status' => 'approved', 'auth_token' => self::SELLER_TOKEN]);

        Schema::dropIfExists('shops');
        Schema::create('shops', function ($table) {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
        });
        DB::table('shops')->insert(['id' => 1, 'seller_id' => 5]);

        foreach (['digital_product_variations', 'product_seos'] as $table) {
            Schema::dropIfExists($table);
            Schema::create($table, function ($definition) {
                $definition->id();
                $definition->unsignedBigInteger('product_id');
            });
        }
    }

    /** A store whose prices already include tax: the tax set-up the validators ask for is answered from the cache instead of the tax module's tables. */
    private function useTaxIncludedPrices(): void
    {
        Cache::put('tax_system_type_vendor_with_vat', [
            'SystemTaxVat' => ['tax_ids' => [], 'additionalData' => [], 'tax_type' => 'order_wise'],
            'SystemTaxVatType' => 'order_wise', 'is_included' => 1, 'productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => collect([]),
        ], 3600);
    }

    /** @return array<string, mixed> everything the add and edit validators ask for, except the price */
    private function fields(string $code): array
    {
        return [
            'name' => json_encode(['Serum']), 'lang' => json_encode(['en']), 'description' => json_encode(['A serum']),
            'colors' => '[]', 'images' => '[]', 'color_image' => '[]', 'tags' => '[]', 'choice' => '[]', 'choice_no' => '[]', 'choice_attributes' => '[]',
            'category_id' => 1, 'product_type' => 'physical', 'unit' => 'pc', 'thumbnail' => 'thumbnail.webp', 'discount_type' => 'flat',
            'discount' => 0, 'shipping_cost' => 0, 'minimum_order_qty' => 1, 'code' => $code,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $files what the seller uploaded, if anything: the upload checks of both versions read the files, not only the input
     */
    private function sellerRequest(string $uri, array $input, array $files = []): Request
    {
        $request = Request::create($uri, 'POST', $input, [], $files, ['HTTP_AUTHORIZATION' => 'Bearer ' . self::SELLER_TOKEN]);
        $request['seller'] = (new Seller())->forceFill(['id' => 5]);
        $this->app->instance('request', $request);

        return $request;
    }

    /** @return list<string> the fields the answer refuses */
    private function refusals(JsonResponse $response): array
    {
        return array_map(static fn (array $error): string => $error['code'], $response->getData(true)['errors'] ?? []);
    }

    private function v3Add(string $code): array
    {
        return $this->refusals($this->v3AddAnswer($code));
    }

    private function v3Update(int $productId, string $code): array
    {
        return $this->refusals($this->v3UpdateAnswer($productId, $code));
    }

    /**
     * @param array<string, mixed> $files
     * @param array<string, mixed> $extra fields of this request that differ from the ordinary physical product (the digital ones, for instance)
     */
    private function v3AddAnswer(string $code, array $files = [], array $extra = []): JsonResponse
    {
        $input = array_merge($this->fields($code), $extra);

        return app(ProductControllerV3::class)->add_new($this->sellerRequest('/api/v3/seller/products/add', $input, $files));
    }

    /**
     * @param array<string, mixed> $files
     * @param array<string, mixed> $extra
     */
    private function v3UpdateAnswer(int $productId, string $code, array $files = [], array $extra = []): JsonResponse
    {
        $input = array_merge($this->fields($code), $extra);

        return app(ProductControllerV3::class)->updateProduct($this->sellerRequest("/api/v3/seller/products/update/{$productId}", $input, $files), $productId);
    }

    /**
     * What the answer says about one field, rather than only which fields it refuses.
     *
     * @return list<string>
     */
    private function refusalsAboutTheField(JsonResponse $response, string $field): array
    {
        $said = [];
        foreach ($response->getData(true)['errors'] ?? [] as $error) {
            if ($error['code'] === $field) {
                $said[] = $error['message'];
            }
        }

        return $said;
    }

    /** @return array<string, mixed> what the v2 add and edit validators ask for, except the price */
    private function v2Fields(string $code): array
    {
        return [
            'name' => ['Serum'], 'lang' => ['en'], 'description' => ['A serum'], 'category_id' => 1, 'product_type' => 'physical', 'unit' => 'pc',
            'images' => ['image.webp'], 'thumbnail' => 'thumbnail.webp', 'discount_type' => 'flat', 'tax' => 0, 'purchase_price' => 5, 'discount' => 0,
            'shipping_cost' => 0, 'minimum_order_qty' => 1, 'code' => $code,
        ];
    }

    private function v2Add(string $code): array
    {
        return $this->refusals($this->v2AddAnswer($code));
    }

    private function v2Update(int $productId, string $code): array
    {
        return $this->refusals($this->v2UpdateAnswer($productId, $code));
    }

    /**
     * @param array<string, mixed> $extra fields of this request that differ from the ordinary physical product -- a price, for instance,
     *                                    which `v2Fields()` leaves out so that a request about the code creates nothing
     */
    private function v2AddAnswer(string $code, array $extra = []): JsonResponse
    {
        $input = array_merge($this->v2Fields($code), $extra);

        return app(ProductControllerV2::class)->add_new($this->sellerRequest('/api/v2/seller/products/add', $input));
    }

    /** @param array<string, mixed> $extra */
    private function v2UpdateAnswer(int $productId, string $code, array $extra = []): JsonResponse
    {
        $input = array_merge($this->v2Fields($code), $extra);

        return app(ProductControllerV2::class)->update($this->sellerRequest("/api/v2/seller/products/update/{$productId}", $input), $productId);
    }
}
