<?php

namespace Tests\Feature\Security;

use App\Models\PurchaseOrder;
use App\Services\Marketplace\PurchaseOrderService;
use App\Utils\Helpers;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\PublicAddresses;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * Goods of the house are received and their cost is written. Every address of the shop, of the sellers' apps and of the riders' app is then asked for it: pages, the customer
 * API, feeds and files alike. {@see NothingPrivateReachesAPublicAnswerTest} asks the same of every other column.
 */
final class TheCostOfReceivedGoodsReachesNoCustomerTest extends TestCase
{
    use OpensTheWholeShop;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const COST = 7391.37;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->readsAMissingColumnOnPurpose('whereJsonContains() on SQLite reads "json_each"."value", which no table declares');

        DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['purchase_price' => 0]);
        $order = app(PurchaseOrderService::class)->create(
            supplierId: 1,
            sellerId: null,
            attributes: ['currency' => 'SAR'],
            items: [['product_id' => WholeShop::IN_HOUSE_PRODUCT, 'qty_ordered' => 5, 'unit_cost' => self::COST]],
        );
        app(PurchaseOrderService::class)->place($order);
        app(PurchaseOrderService::class)->receiveAll(PurchaseOrder::find($order->id));
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_no_answer_says_what_the_house_paid(): void
    {
        $this->assertSame(self::COST, (float) DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->value('purchase_price'));

        $addresses = app(PublicAddresses::class);
        $carriesTheKey = $saysTheCost = [];
        foreach ([null => $addresses->ofTheShop(), WholeShop::OTHER_SHOP_TOKEN => $addresses->ofTheSellersApps(), WholeShop::RIDER_TOKEN => $addresses->ofTheRidersApp()] as $token => $asked) {
            foreach ($asked as $address => $paths) {
                $text = implode('', array_map(fn (string $path): string => $this->answerOf(path: $path, token: (string) $token), $paths));
                $carriesTheKey = str_contains($text, 'purchase_price') ? [...$carriesTheKey, $address] : $carriesTheKey;
                $saysTheCost = preg_match('/7,?391\.37/', $text) === 1 ? [...$saysTheCost, $address] : $saysTheCost;
            }
        }

        $this->assertSame([], $saysTheCost);
        $this->assertContains('api/v1/products/details/{slug}', $carriesTheKey, 'the released apps need the key, which answers 0');
    }

    private function answerOf(string $path, string $token): string
    {
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->app['session']->flush();
        Helpers::currency_load();
        $token === '' ? $this->withSession(['guest_id' => WholeShop::GUEST_ID]) : $this->withToken($token);

        $level = DB::transactionLevel();
        DB::beginTransaction();
        // The invoice is written straight to the output.
        ob_start();
        try {
            $answer = $this->get('/' . ltrim($path, '/') . '?' . http_build_query([
                'guest_id' => WholeShop::GUEST_ID, 'order_id' => WholeShop::GUESTS_ORDER, 'product_id' => WholeShop::IN_HOUSE_PRODUCT, 'seller_id' => 0, 'shop_id' => 0,
                'name' => 'lamp', 'search' => 'lamp', 'data_from' => 'search', 'currency_code' => 'SAR', 'limit' => 20, 'offset' => 1,
            ]), str_starts_with($path, 'api/') ? ['Accept' => 'application/json'] : []);

            return $answer->baseResponse instanceof StreamedResponse ? $answer->streamedContent() : (string) $answer->getContent();
        } finally {
            ob_end_clean();
            DB::rollBack($level);
        }
    }
}
