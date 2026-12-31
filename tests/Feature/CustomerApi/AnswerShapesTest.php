<?php

namespace Tests\Feature\CustomerApi;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsLedgerTables;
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
    use BuildsLedgerTables;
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
        // The two ledgers as their own migrations leave them, from the shared builder: a statement whose table this
        // file invented would be a contract about this file.
        $this->createWalletAndLoyaltyLedgers();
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
                $table->integer('referred_by')->nullable();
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
        (require database_path('migrations/2027_05_05_100000_let_a_broadcast_lead_to_a_page.php'))->up();

        // What the list joins to decide whether this customer has seen a notification.
        Schema::dropIfExists('notification_seens');
        Schema::create('notification_seens', static function (Blueprint $table): void {
            $table->id();
            $table->integer('notification_id')->nullable();
            $table->integer('user_id')->nullable();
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
            answer: $this->answerOf(uri: $uri, signedIn: $signedIn, storefront: CustomerV1Shapes::MARKET),
            name: $name,
            endpoint: strtoupper($method) . ' ' . $uri,
            directory: CustomerV1Shapes::DIRECTORY,
            updateVariable: CustomerV1Shapes::UPDATE,
            carryOver: 'carry the file into lavkooapp.',
        );
    }

    /**
     * The same answers, asked by an app that has never heard of a storefront: NO `X-Storefront` header, anywhere in
     * the journey -- not on the checkout that places the order and not on the read that follows it.
     *
     * **This is M2-17's staged-upgrade clause, and it is the half the contract above cannot see.** Every case above
     * names the market in a header, so all of them would stay green on a platform that answered a headerless app
     * with a 500, an empty list or a narrower body -- and a headerless app is every version of `lavkooapp` released
     * before this programme, still on phones while the flag is being turned on market by market. What makes the two
     * comparable is that the contract is recorded on the DEFAULT market and a request that names no storefront
     * resolves to that same default, so the answer a phone from last year gets has to be the answer in the file.
     *
     * It compares and never records (`record: false`): a regeneration run drives both cases, and without that the
     * committed contract would be whichever of the two ran last, which is the comparison comparing an answer with
     * itself.
     */
    #[DataProvider('everyAnswerTheAppReads')]
    public function test_an_app_that_names_no_storefront_is_answered_the_same_shape(string $name, string $method, string $uri, bool $signedIn): void
    {
        $this->assertAnswerIsTheRecordedShape(
            answer: $this->answerOf(uri: $uri, signedIn: $signedIn, storefront: null),
            name: $name,
            endpoint: strtoupper($method) . ' ' . $uri,
            directory: CustomerV1Shapes::DIRECTORY,
            updateVariable: CustomerV1Shapes::UPDATE,
            carryOver: 'carry the file into lavkooapp.',
            record: false,
        );
    }

    /** @param string|null $storefront the market the app names, or null for an app that names none. */
    private function answerOf(string $uri, bool $signedIn, ?string $storefront): TestResponse
    {
        [$customer, $orderId] = $this->aCustomerWithAnOrder($storefront);
        $uri = str_replace(CustomerV1Shapes::ORDER, (string) $orderId, $uri);

        $request = $signedIn ? $this->asCustomer($customer) : $this;

        return $request->withHeaders($this->storefrontHeader($storefront))->getJson($uri);
    }

    /**
     * A customer who has placed one order through the real checkout, and whose cart has a row left in it.
     *
     * The order is placed FIRST and the cart filled again afterwards, because placing it empties the cart, and the
     * cart answer would otherwise be the shape of an EMPTY cart -- which is a different shape, and not the one the
     * app's cart screen is written against.
     *
     * @param string|null $storefront the market the checkout names, or null for an app that names none
     * @return array{0: User, 1: int}
     */
    private function aCustomerWithAnOrder(?string $storefront): array
    {
        $customer = $this->makeCustomer();
        // The address is made BEFORE the order, because the checkout copies it onto the order and the answer carries
        // that copy: an order placed without one answers `shipping_address_data` as an EMPTY list, and the app's whole
        // reading of the address block on an order screen then goes unchecked. It also gives the address book its row.
        $this->makeLegacyAddress($customer->id);
        $this->fillTheCartFrom(customer: $customer, country: CustomerV1Shapes::MARKET, productId: self::PRODUCT);

        $orderId = (int) $this->asCustomer($customer)
            ->withHeaders($this->storefrontHeader($storefront))
            ->getJson(self::PLACE_ORDER)
            ->assertOk()
            ->json('order_ids.0');

        $this->fillTheCartFrom(customer: $customer, country: CustomerV1Shapes::MARKET, productId: self::PRODUCT);
        $this->giveThemARowInEveryListThisContractCovers($customer);
        $this->flushHeaders();

        return [$customer, $orderId];
    }

    /**
     * One row in each list whose answer would otherwise be EMPTY, and the two settings that let two of them answer at
     * all.
     *
     * **A shape recorded from an empty list is a contract about nothing.** `"empty"` is what the recorder writes for a
     * list it saw no element of -- the README says so in as many words -- so an address book, a wallet statement, a
     * points statement and a notification list with nothing in them record the envelope and not one key of a row, and
     * the app's whole reading of those rows goes unchecked. The first recording of this contract had exactly that in
     * four of its twelve files, which is how this method came to exist.
     *
     * The wallet and the points also have to be SWITCHED ON: both controllers answer an empty list when their
     * programme is off, so the two settings are part of what makes the answer an answer. The address book's row is
     * made earlier, before the order, for the reason given there.
     */
    private function giveThemARowInEveryListThisContractCovers(User $customer): void
    {
        $this->setSetting('wallet_status', 1);
        $this->setSetting('loyalty_point_status', 1);

        DB::table('wallet_transactions')->insert([
            'user_id' => $customer->id, 'transaction_id' => (string) Str::uuid(), 'credit' => 50, 'debit' => 0,
            'admin_bonus' => 0, 'balance' => 50, 'transaction_type' => 'add_fund', 'payment_method' => 'ssl_commerz',
            'reference' => 'a top-up', 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('loyalty_point_transactions')->insert([
            'user_id' => $customer->id, 'transaction_id' => (string) Str::uuid(), 'credit' => 100, 'debit' => 0,
            'balance' => 100, 'transaction_type' => 'order_place', 'reference' => 'an order', 'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('notifications')->insert([
            'sent_by' => 'admin', 'sent_to' => 'customer', 'title' => 'A notice', 'description' => 'what it says',
            'notification_count' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
