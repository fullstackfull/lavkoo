<?php

namespace Tests\Support;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\ProductCard;
use App\Models\ProductCardOffer;
use App\Models\ProductCardRequest;
use App\Services\ProductCards\JoiningOfOffers;
use App\Services\ProductCards\PlacesOfOffers;
use App\Services\ProductCards\ProductCards;
use App\Services\Storefront\HomeCountry;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;

/** Three sellers of one lamp: the shop itself (11), a seller (12) and another seller (13). Nothing stands on a card until a test joins it. */
trait SharesCards
{
    use OpensTheWholeShop;

    protected const HOUSE = WholeShop::IN_HOUSE_PRODUCT;
    protected const OURS = WholeShop::PRODUCT;
    protected const THEIRS = WholeShop::OTHER_PRODUCT;

    protected function openTheShopOfCards(): void
    {
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        foreach (['product_card_requests', 'product_card_offers', 'product_cards', 'stock_clearance_products', 'reviews', 'shipping_methods', 'shipping_types'] as $table) {
            DB::table($table)->delete();
        }
        foreach ([[1, 'admin', 5], [WholeShop::SHOP_ID, 'seller', 12], [WholeShop::OTHER_SHOP_ID, 'seller', 12]] as [$creator, $type, $cost]) {
            DB::table('shipping_methods')->insert(['creator_id' => $creator, 'creator_type' => $type, 'title' => 'By road', 'cost' => $cost, 'duration' => '2 days', 'status' => 1]);
        }
        DB::table('products')->update(['discount' => 0, 'barcode' => '6281000000014', 'storefront_country' => HomeCountry::code()]);
        DB::table('product_search_index')->delete();
        $this->say(setting: 'shipping_method', value: 'sellerwise_shipping');
        $this->turn(on: true);
    }

    protected function say(string $setting, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $setting], ['value' => $value]);
        Cache::flush();
    }

    protected function turn(bool $on): void
    {
        $this->say(setting: ProductCards::SETTING, value: $on ? '1' : '0');
    }

    /** @param array<string, mixed> $values */
    protected function change(int $product, array $values): void
    {
        DB::table('products')->where('id', $product)->update($values);
        $this->placesAgain();
    }

    protected function placesAgain(): void
    {
        app(PlacesOfOffers::class)->refreshAll();
        Cache::flush();
    }

    protected function request(int $product, int $with, ?int $seller = null): ProductCardRequest
    {
        return ProductCardRequest::query()->create(['product_id' => $product, 'with_product_id' => $with, 'seller_id' => $seller, 'status' => ProductCardRequest::WAITING, 'waits_as' => ProductCardRequest::pair($product, $with)]);
    }

    protected function join(int $product, int $with): ProductCard
    {
        $card = app(JoiningOfOffers::class)->join(request: $this->request(product: $product, with: $with), adminId: 1);
        Cache::flush();

        return $card;
    }

    protected function allThree(): ProductCard
    {
        $this->join(product: self::OURS, with: self::HOUSE);

        return $this->join(product: self::THEIRS, with: self::HOUSE);
    }

    /** @return list<int> the offers of the card, the first of them first */
    protected function places(): array
    {
        return ProductCardOffer::query()->orderBy('place')->pluck('product_id')->all();
    }

    protected function asAdmin(): static
    {
        return $this->flushHeaders()->actingAs(Admin::query()->findOrFail(1), 'admin');
    }

    /** @return list<int> the products an app that knows cards is told in this list */
    protected function inTheApp(string $path, bool $knowsCards = true): array
    {
        return collect($this->answerOfTheApp(path: $path, knowsCards: $knowsCards)->json('products'))->pluck('id')->all();
    }

    protected function answerOfTheApp(string $path, bool $knowsCards = true): TestResponse
    {
        $this->flushHeaders();

        return $this->withHeaders($knowsCards ? [ProductCards::HEADER => '1'] : [])->getJson($path)->assertOk();
    }

    /**
     * @param array<string, mixed> $by
     * @return list<int>
     */
    protected function filteredInTheApp(array $by = []): array
    {
        return collect($this->flushHeaders()->withHeaders([ProductCards::HEADER => '1'])
            ->postJson('/api/v1/products/filter', ['guest_id' => WholeShop::GUEST_ID, 'limit' => 10, 'offset' => 1] + $by)->assertOk()->json('products'))->pluck('id')->all();
    }
}
