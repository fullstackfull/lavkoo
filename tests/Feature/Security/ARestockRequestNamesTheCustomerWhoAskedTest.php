<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\RestAPI\v1\CartController as AppCartController;
use App\Http\Controllers\Web\CartController as WebCartController;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsTheRestockRequestTables;

/**
 * Who a "tell me when it is back" request belongs to.
 *
 * A restock request is a promise to tell somebody something later, so it is worth only as much as the name on it.
 * `RestockProductService::getProductRestockRequestAddData()` takes that name from `auth('customer')->id()` and
 * `restock_product_customers.customer_id` is nullable, so the website's half wrote a row naming NOBODY for any caller who was signed in
 * to nothing: `routes/web/routes.php` carries no `customer` middleware on `product-restock-request` -- `order-again`, two lines above it,
 * carries `['customer', 'storefront.sellable']` -- and the `$user` the method read was never used again.
 *
 * Three things followed, and the first is the one that lasts:
 *
 *  - the seller is told somebody wants the product back, with nobody to tell when it comes back;
 *  - the de-duplication read is `getFirstWhere(['restock_product_id' => ..., 'customer_id' => ..., 'variant' => ...])`, so the SECOND
 *    such caller matched the first one's null and was answered `Already_Requested` -- one anonymous row per product, whoever asked;
 *  - the answer carries `fcm_topic`, the notification topic of that restock request, to a caller the shop cannot name.
 *
 * The app's own half has always refused that caller: {@see \App\Http\Controllers\RestAPI\v1\CartController::addProductRestockRequest()}
 * runs its whole body inside `if ($product && $user != 'offline')` and answers 403 `invalid_product`. The website's button shows the
 * login modal before it posts, so nothing a shopper does reaches this -- which is exactly why it was never noticed.
 *
 * What is NOT changed here is the product question beside the gate, whose `&&` is deliberate: a request for a product that is merely
 * inactive is taken as it always was, and only a product another storefront sells is refused. Both halves are pinned by
 * {@see \Tests\Feature\Storefront\StorefrontCartEdgesTest}, which also drives this method.
 */
class ARestockRequestNamesTheCustomerWhoAskedTest extends ApiAddressTestCase
{
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsTheRestockRequestTables;

    private const THE_PRODUCT = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCartWorld();
        $this->seedTwoCountries();
        $this->buildTheRestockRequestTables();
    }

    public function test_a_caller_who_is_signed_in_to_nothing_files_no_restock_request(): void
    {
        $answer = $this->askTheWebsite(self::THE_PRODUCT)->getData(true);

        $this->assertSame('error', $answer['status']);
        $this->assertSame(translate('please_login_your_account'), $answer['message']);
        $this->assertSame(0, DB::table('restock_products')->count(), 'a caller the shop cannot name opened a restock request');
        $this->assertSame(0, DB::table('restock_product_customers')->count(), 'a restock request was filed naming nobody');
    }

    /** The topic is the handle on the notification this request will send: it is not handed to a caller with no name. */
    public function test_the_notification_topic_is_not_handed_to_a_caller_who_is_signed_in_to_nothing(): void
    {
        $this->assertArrayNotHasKey('fcm_topic', $this->askTheWebsite(self::THE_PRODUCT)->getData(true));
    }

    public function test_the_request_a_signed_in_customer_files_names_them(): void
    {
        $customer = $this->makeCustomer();
        $this->actingAs($customer, 'customer');

        $this->assertSame('success', $this->askTheWebsite(self::THE_PRODUCT)->getData(true)['status']);

        $this->assertSame(1, DB::table('restock_product_customers')->count());
        $this->assertSame($customer->id, (int) DB::table('restock_product_customers')->value('customer_id'));
    }

    /** The de-duplication read asks who is asking, so one customer's request is not another's answer. */
    public function test_a_second_customer_asking_for_the_same_product_files_their_own_request(): void
    {
        $first = $this->makeCustomer();
        $second = $this->makeCustomer();

        $this->actingAs($first, 'customer');
        $this->askTheWebsite(self::THE_PRODUCT);

        $this->actingAs($second, 'customer');
        $this->assertSame('success', $this->askTheWebsite(self::THE_PRODUCT)->getData(true)['status']);

        $this->assertSame(1, DB::table('restock_products')->count(), 'one product, one restock request');
        $this->assertSame(
            [$first->id, $second->id],
            DB::table('restock_product_customers')->orderBy('id')->pluck('customer_id')->map(fn ($id) => (int) $id)->all()
        );
    }

    public function test_the_same_customer_asking_twice_is_told_it_is_already_requested(): void
    {
        $this->actingAs($this->makeCustomer(), 'customer');

        $this->askTheWebsite(self::THE_PRODUCT);
        $answer = $this->askTheWebsite(self::THE_PRODUCT)->getData(true);

        $this->assertSame('warning', $answer['status']);
        $this->assertSame(translate('Already_Requested'), $answer['message']);
        $this->assertSame(1, DB::table('restock_product_customers')->count());
    }

    /** The app's half, read as the pair it is: the same caller, the same refusal, in the sentence that surface already says. */
    public function test_the_app_refuses_the_same_caller_with_its_own_sentence(): void
    {
        $answer = app(AppCartController::class)->addProductRestockRequest(
            Request::create('/api/v1/cart/add-restock-request', 'POST', ['id' => self::THE_PRODUCT])
        );

        $this->assertSame(403, $answer->getStatusCode());
        $this->assertSame(translate('invalid_product'), $answer->getData(true)['message']);
        $this->assertSame(0, DB::table('restock_product_customers')->count());
    }

    private function askTheWebsite(int $productId): JsonResponse
    {
        return app(WebCartController::class)->addProductRestockRequest(
            Request::create('/cart/product-restock-request', 'POST', ['id' => $productId, 'product_variation_code' => ''])
        );
    }
}
