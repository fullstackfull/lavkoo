<?php

namespace Tests\Feature\CustomerApi;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsWhatOrderAnswersRead;
use Tests\Support\ComparesRecordedAnswerShapes;
use Tests\Support\CustomerV1Shapes;
use Tests\Support\KeepsOrderDebugLogClean;

/**
 * The customer app's half of the contract the seller app already has: a change to a v1 ANSWER the customer app
 * parses cannot be made without a red test in the same commit.
 *
 * **The seller app had this and the customer app did not, and the asymmetry WAS the defect.**
 * `tests/Feature/SellerV3/AnswerShapesTest` records 32 seller answers into `docs/gcc/seller-v3-shapes`, and
 * `lavkooappseller` compares its own parsers against that recording through `tool/sync_seller_v3_shapes.sh`.
 * Nothing of the kind existed for `lavkooapp`, so the customer answers were guarded by exactly what the seller
 * answers used to be guarded by, and it is not enough: `ApiSnapshotService` compares routes, methods, auth,
 * permissions, rate limits and request FIELDS, and the words response and shape do not occur in it; and the app's
 * own tests parse payloads a person captured by hand, so they notice a change to the APP's parser and never a
 * change to the SERVER's answer. A key the server renamed reached a device.
 *
 * The answers here are the ones that need a checkout to have happened: the markets the app may offer, the customer's
 * own record with the two balances the market answers, the order history and one order from three further sides, the
 * cart, the address book, the wallet, the points and the notification list. `/api/v1/config` and
 * `/api/v1/app-health` are driven by {@see ConfigAnswerShapeTest} on the world their own suites use, and the list is
 * named once in {@see CustomerV1Shapes}.
 *
 * Shapes and not bodies, for the three reasons the seller file gives: a golden body fails when a seed changes, which
 * trains people to regenerate it without reading; a golden body of this API would carry a customer's name, phone and
 * address into the repository; and two bodies differ in a hundred places where the one that matters is the key that
 * went away.
 *
 * Regenerate deliberately, never by hand:
 * `CUSTOMER_V1_SHAPES_UPDATE=1 vendor/bin/phpunit -c phpunit.mysql.xml tests/Feature/CustomerApi`.
 *
 * What this does NOT claim. The world is the inferred six-storefront checkout world of the other storefront tests,
 * not the installation dump, so a key a real column would add is not here; each answer is of a shop with a little of
 * everything rather than of every state a screen has; and the list is a NAMED list, so a route added to the customer
 * API is not added here by itself.
 */
class AnswerShapesTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsWhatOrderAnswersRead;
    use ComparesRecordedAnswerShapes;
    use KeepsOrderDebugLogClean;

    /** The Saudi product of the six-storefront world. */
    private const PRODUCT = 1;

    private const PLACE_ORDER = '/api/v1/customer/order/place';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->addWhatTheOrderAnswersRead();
        $this->addWhatTheseTwoAnswersAlsoRead();
        $this->rememberOrderDebugLog();
    }

    /**
     * Two reads of this list the shared checkout world does not provide, because nothing had asked for them.
     *
     * `customer/info` counts the people a customer referred (`users.referred_by`), and the notification list reads
     * the `notifications` table. Both are INFERRED from the controllers that read them, like every other builder
     * here, and the market columns come from the real migration rather than from a guess at it -- the same choice
     * `BroadcastMarketTest` makes about the same table.
     */
    private function addWhatTheseTwoAnswersAlsoRead(): void
    {
        if (!Schema::hasColumn('users', 'referred_by')) {
            Schema::table('users', static function (Blueprint $table): void {
                $table->unsignedBigInteger('referred_by')->nullable();
            });
        }

        Schema::dropIfExists('notifications');
        Schema::create('notifications', static function (Blueprint $table): void {
            $table->id();
            $table->string('sent_by')->nullable();
            $table->string('sent_to')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('notification_count')->default(0);
            $table->string('image')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_30_100000_add_markets_to_notifications_table.php'))->up();

        // What the list joins to decide whether this customer has seen a notification.
        Schema::dropIfExists('notification_seens');
        Schema::create('notification_seens', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('notification_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->timestamps();
        });
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool}> */
    public static function everyAnswerTheAppReads(): array
    {
        return CustomerV1Shapes::ofTheCheckoutWorld();
    }

    #[DataProvider('everyAnswerTheAppReads')]
    public function test_the_answer_is_the_shape_the_app_was_written_against(string $name, string $method, string $uri, bool $signedIn): void
    {
        $this->assertAnswerIsTheRecordedShape(
            answer: $this->answerOf(uri: $uri, signedIn: $signedIn),
            name: $name,
            endpoint: strtoupper($method) . ' ' . $uri,
            directory: CustomerV1Shapes::DIRECTORY,
            updateVariable: CustomerV1Shapes::UPDATE,
            carryOver: 'carry the file into lavkooapp.',
        );
    }

    private function answerOf(string $uri, bool $signedIn): TestResponse
    {
        [$customer, $orderId] = $this->aCustomerWithAnOrder();
        $uri = str_replace(CustomerV1Shapes::ORDER, (string) $orderId, $uri);

        $request = $signedIn
            ? $this->asCustomer($customer)->withHeader('X-Storefront', CustomerV1Shapes::MARKET)
            : $this->withHeader('X-Storefront', CustomerV1Shapes::MARKET);

        return $request->getJson($uri);
    }

    /**
     * A customer who has placed one order through the real checkout, and whose cart has a row left in it.
     *
     * The order is placed FIRST and the cart filled again afterwards, because placing it empties the cart, and the
     * cart answer would otherwise be the shape of an EMPTY cart -- which is a different shape, and not the one the
     * app's cart screen is written against.
     *
     * @return array{0: User, 1: int}
     */
    private function aCustomerWithAnOrder(): array
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: CustomerV1Shapes::MARKET, productId: self::PRODUCT);

        $orderId = (int) $this->asCustomer($customer)
            ->withHeader('X-Storefront', CustomerV1Shapes::MARKET)
            ->getJson(self::PLACE_ORDER)
            ->assertOk()
            ->json('order_ids.0');

        $this->fillTheCartFrom(customer: $customer, country: CustomerV1Shapes::MARKET, productId: self::PRODUCT);
        $this->flushHeaders();

        return [$customer, $orderId];
    }
}
