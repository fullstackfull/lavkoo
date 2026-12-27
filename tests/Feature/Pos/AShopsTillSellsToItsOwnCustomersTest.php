<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use App\Events\CustomerRegistrationEvent;
use App\Models\Seller;
use App\Models\User;
use App\Services\Identity\CustomerColumns;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AddsTheCustomerColumns;

/**
 * Whom a shop's till sells to, in the vendor's panel and in the seller app, through their own routes (A2-10,
 * {@see \App\Services\Pos\TillCustomers}).
 *
 * With `gcc.seller.customers_served_only` on there are three ways to a customer at a shop's counter, and these cases walk each of them to a
 * sale: somebody who has bought here, somebody the cashier has just added, and somebody who says the whole of their number. Everybody else
 * is an id nobody has: their name is not printed and no sale is filed under them.
 *
 * The third way gives a masked name and nothing else until the first sale, so every case of it also asserts what is NOT in the answer.
 *
 * Off is today's till, and the platform's own till is never limited; both are pinned at the end.
 */
final class AShopsTillSellsToItsOwnCustomersTest extends PosTillTestCase
{
    use AddsTheCustomerColumns;

    private const PRODUCT = 941;

    /** Has an own order in this shop. */
    private const OURS = 51;

    /** Has an own order in the shop beside it, and none here. */
    private const THEIRS = 52;

    private const OTHER_SHOP = 8;

    private const THEIR_NUMBER = '+966551234567';

    private const SELLER_TOKEN = 'the-seller-apps-token-0123456789abcdefghij';

    /** What the row of a stranger holds, none of which a till may be told. */
    private const WHAT_A_STRANGER_IS = ['Dana', 'Khalil', 'dana@example.test', '551234567', '0551234567', 'Olaya'];

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([CustomerRegistrationEvent::class]);
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('password')->nullable();
        });
        $this->addTheCustomerColumns();
        $this->shelfProduct(id: self::PRODUCT, stock: 20, till: self::VENDOR_TILL);

        $this->aCustomer(id: self::OURS, firstName: 'Sara', lastName: 'Alharbi', email: 'sara@example.test', phone: '+966559990001');
        $this->aCustomer(id: self::THEIRS, firstName: 'Dana', lastName: 'Khalil', email: 'dana@example.test', phone: self::THEIR_NUMBER);
        $this->anOrderOf(customerId: self::OURS, sellerId: self::SELLER_ID);
        $this->anOrderOf(customerId: self::THEIRS, sellerId: self::OTHER_SHOP);

        config()->set('gcc.seller.customers_served_only', true);
        $this->givenCartAtTill(self::VENDOR_TILL, [self::PRODUCT => 1]);
    }

    private function aCustomer(int $id, string $firstName, string $lastName, string $email, string $phone, float $wallet = 0): void
    {
        User::query()->forceCreate([
            'id' => $id, 'f_name' => $firstName, 'l_name' => $lastName, 'email' => $email, 'phone' => $phone,
            'street_address' => 'Olaya St 3', 'wallet_balance' => $wallet,
        ]);
    }

    private function anOrderOf(int $customerId, int $sellerId): void
    {
        DB::table('orders')->insert([
            'id' => 100000 + $customerId, 'customer_id' => $customerId, 'is_guest' => 0, 'seller_id' => $sellerId, 'seller_is' => 'seller',
            'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
        ]);
    }

    private function pick(int $customerId, string $till = self::VENDOR_TILL): TestResponse
    {
        return $this->actingAtTill($till)->post('/' . $till . '/pos/change-customer', ['user_id' => $customerId])->assertOk();
    }

    private function whoHolds(mixed $number): TestResponse
    {
        return $this->actingAtTill(self::VENDOR_TILL)->getJson('/vendor/pos/customer-by-number?' . http_build_query(['number' => $number]))->assertOk();
    }

    /** The sale the counter is on, and what was written of it. */
    private function sell(array $extra = []): TestResponse
    {
        return $this->placeSaleAtTill(self::VENDOR_TILL, amount: 100.0, extra: $extra);
    }

    /** @return list<int> whose the sales of this shop's till are, the oldest first */
    private function whoWasSoldTo(): array
    {
        return DB::table('orders')->where('id', '<', 100000 + self::OURS)->orWhere('id', '>', 100000 + self::THEIRS)
            ->orderBy('id')->pluck('customer_id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    private function assertTellsNothingOf(array $whatTheyAre, TestResponse $answer): void
    {
        foreach ($whatTheyAre as $detail) {
            $this->assertStringNotContainsString($detail, (string) $answer->getContent());
        }
    }

    public function test_a_customer_who_has_bought_here_is_at_the_counter_by_name_and_is_sold_to(): void
    {
        $header = $this->pick(self::OURS)->json('view');

        $this->assertStringContainsString('Sara Alharbi', $header);
        $this->assertSame('saved-customer-' . self::OURS, session(SessionKey::CURRENT_USER));

        $this->sell()->assertOk();

        $this->assertSame([self::OURS], $this->whoWasSoldTo());
    }

    /** Another shop's customer and an id nobody has are one answer: a walk-in's counter, with the goods still on it. */
    public function test_a_customer_of_another_shop_is_answered_as_an_id_nobody_has(): void
    {
        foreach ([self::THEIRS, 999999] as $notOurs) {
            $this->givenCartAtTill(self::VENDOR_TILL, [self::PRODUCT => 1]);

            $answer = $this->pick($notOurs);

            $this->assertTellsNothingOf(self::WHAT_A_STRANGER_IS, $answer);
            $this->assertStringContainsString('Product ' . self::PRODUCT, $answer->json('cart_view'));
            $counter = (string) session(SessionKey::CURRENT_USER);
            $this->assertStringStartsWith('walk-in-customer-', $counter);
            $onIt = array_column(array_filter((array) session($counter), 'is_array'), 'id');
            $this->assertSame([self::PRODUCT], $onIt, 'the goods stay on the counter that is sold from next');
        }
    }

    /** The counter is named after its customer in the session, so the sale asks again, before anything is written. */
    public function test_a_sale_is_not_filed_under_another_shops_customer(): void
    {
        $this->givenCartAtTill(self::VENDOR_TILL, [self::PRODUCT => 1], customerId: self::THEIRS);

        $answer = $this->sell();

        $this->assertSame([], $answer->json());
        $this->assertSame(['error'], $this->toastTypes());
        $this->assertSame([], $this->whoWasSoldTo());
        $this->assertSame(20, $this->readings(self::PRODUCT)['current_stock']);
    }

    /** @return array<string, array{string}> one number, in the ways a customer says it and a cashier types it */
    public static function theWholeOfTheirNumber(): array
    {
        return [
            'as it is stored' => ['+966551234567'],
            'with 00 in front' => ['00966551234567'],
            'as it is dialled at home' => ['0551234567'],
            'without the leading zero' => ['551234567'],
            'with spaces and dashes' => ['+966 55-123 45 67'],
            'in Arabic digits' => ['٠٥٥١٢٣٤٥٦٧'],
        ];
    }

    #[DataProvider('theWholeOfTheirNumber')]
    public function test_the_whole_of_a_number_finds_a_masked_name_and_the_sale_can_be_made(string $number): void
    {
        $found = $this->whoHolds($number);

        $this->assertSame([['id' => self::THEIRS, 'text' => 'D*** K***']], $found->json());

        $answer = $this->pick(self::THEIRS);

        $this->assertStringContainsString('D*** K***', $answer->json('view'));
        $this->assertTellsNothingOf(self::WHAT_A_STRANGER_IS, $answer);

        $this->sell()->assertOk();

        $this->assertSame([self::THEIRS], $this->whoWasSoldTo());
        $counter = $this->pick(self::THEIRS)->json('view');
        $this->assertStringContainsString('Dana Khalil', $counter, 'from the first sale on they are a customer of this shop');
    }

    /** @return array<string, array{mixed}> */
    public static function lessThanTheWholeOfIt(): array
    {
        return [
            'the last digits' => ['1234567'],
            'one digit short' => ['055123456'],
            'one digit too many' => ['05512345678'],
            'the first letters of a name' => ['Dana'],
            'an e-mail address' => ['dana@example.test'],
            'nothing' => [''],
            'a list' => [['0551234567']],
            'a number nobody has' => ['0551230000'],
        ];
    }

    #[DataProvider('lessThanTheWholeOfIt')]
    public function test_nothing_shorter_than_the_whole_number_finds_anybody(mixed $typed): void
    {
        $this->assertSame([], $this->whoHolds($typed)->json());

        $answer = $this->pick(self::THEIRS);

        $this->assertStringNotContainsString('D***', $answer->json('view'));
        $this->assertStringStartsWith('walk-in-customer-', (string) session(SessionKey::CURRENT_USER));
    }

    /** The shop's own customer is found by their number as well, as the list prints them. */
    public function test_the_shops_own_customer_is_found_in_full(): void
    {
        $this->assertSame([['id' => self::OURS, 'text' => 'Sara Alharbi (+966559990001)']], $this->whoHolds('0559990001')->json());
    }

    /** A Saudi and an Emirati mobile are both written 05 and eight digits at home: at a counter that works in the Emirates it is the Emirati one. */
    public function test_a_number_without_its_country_is_read_in_the_market_the_shop_works_in(): void
    {
        $this->aCustomer(id: 53, firstName: 'Mariam', lastName: 'Haddad', email: 'mariam@example.test', phone: '+971551234567');
        $this->assertSame('D*** K***', $this->whoHolds('0551234567')->json('0.text'), 'a shop that is held to no market reads it as the platform does');

        $this->theShopWorksInTheEmiratesAlone();

        $this->assertSame('M*** H***', $this->whoHolds('0551234567')->json('0.text'));
        $this->assertSame('D*** K***', $this->whoHolds(self::THEIR_NUMBER)->json('0.text'), 'a number that names its country is that country\'s');
    }

    private function theShopWorksInTheEmiratesAlone(): void
    {
        (require database_path('migrations/2026_12_10_100000_create_seller_market_scopes_table.php'))->up();
        DB::table(SellerMarketScope::TABLE)->insert([
            'seller_id' => self::SELLER_ID, 'staff_id' => SellerMarketScope::OWNER_STAFF_ID, 'country' => 'AE', 'created_at' => now(), 'updated_at' => now(),
        ]);
        config()->set([SellerMarketScope::SWITCH => true, 'gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);
    }

    /** What a shop was told stays with it: the shop beside it has to be told the number itself. */
    public function test_a_number_told_to_one_shop_opens_nobody_at_the_next(): void
    {
        $this->whoHolds(self::THEIR_NUMBER);
        DB::table('sellers')->insert(['id' => 9, 'f_name' => 'Next door', 'status' => 'approved', 'pos_status' => 1]);
        DB::table('shops')->insert(['id' => 9, 'seller_id' => 9, 'author_type' => 'vendor', 'name' => 'Next door']);

        $answer = $this->actingAs((new Seller())->forceFill(['id' => 9, 'f_name' => 'Next door']), 'seller')
            ->post('/vendor/pos/change-customer', ['user_id' => self::THEIRS])->assertOk();

        $this->assertStringNotContainsString('D*** K***', $answer->json('view'));
        $this->assertStringStartsWith('walk-in-customer-', (string) session(SessionKey::CURRENT_USER));
    }

    /** A counter is not a directory: the numbers of people who are no customers of the shop are answered sixty times an hour. */
    public function test_an_hour_of_strangers_numbers_has_an_end_and_the_shops_own_customers_have_none(): void
    {
        for ($asked = 0; $asked < 60; $asked++) {
            RateLimiter::hit('till-customer-by-number:' . self::SELLER_ID, 3600);
        }

        $this->assertSame([], $this->whoHolds(self::THEIR_NUMBER)->json());
        $this->assertSame(self::OURS, $this->whoHolds('0559990001')->json('0.id'));

        $this->travel(61)->minutes();

        $this->assertSame(self::THEIRS, $this->whoHolds(self::THEIR_NUMBER)->json('0.id'));
    }

    /** A balance is not a name: the wallet of somebody the shop knows by their number alone pays nothing, and pays once they are a customer. */
    public function test_a_wallet_pays_from_the_second_sale_on(): void
    {
        DB::table('users')->where('id', self::THEIRS)->update(['wallet_balance' => 500]);
        $this->whoHolds(self::THEIR_NUMBER);
        $this->givenCartAtTill(self::VENDOR_TILL, [self::PRODUCT => 1], customerId: self::THEIRS);

        $refused = $this->sell(['type' => 'wallet']);

        $this->assertSame([], $this->whoWasSoldTo(), (string) $refused->getContent());

        $this->sell(['type' => 'cash'])->assertOk();
        $this->givenCartAtTill(self::VENDOR_TILL, [self::PRODUCT => 1], customerId: self::THEIRS);
        $this->sell(['type' => 'wallet'])->assertOk();

        $this->assertSame([self::THEIRS, self::THEIRS], $this->whoWasSoldTo());
        $this->assertSame(400.0, (float) DB::table('users')->where('id', self::THEIRS)->value('wallet_balance'));
    }

    // ---- a customer the cashier adds ----

    /** @return array<string, string> the add-a-customer form of the till */
    private function newCustomer(string $phone, string $email = 'huda@example.test'): array
    {
        return [
            'f_name' => 'Huda', 'l_name' => 'Alqahtani', 'email' => $email, 'phone' => $phone, 'country' => 'Saudi Arabia',
            'city' => 'Jeddah', 'zip_code' => '21589', 'address' => 'Tahlia St 4',
        ];
    }

    private function add(array $customer): TestResponse
    {
        return $this->actingAtTill(self::VENDOR_TILL)->postJson(route('vendor.customer.add'), $customer);
    }

    public function test_a_customer_added_at_the_till_is_sold_to_at_once(): void
    {
        $this->addThePasswordResetsTable();

        $this->add($this->newCustomer(phone: '+966557770001'))->assertOk()->assertJson(['success' => true]);
        $added = User::query()->where('email', 'huda@example.test')->sole();

        $this->assertSame(self::SELLER_ID, $added->added_by_seller_id);
        $this->assertStringContainsString('Huda Alqahtani', $this->pick($added->id)->json('view'));

        $this->sell()->assertOk();

        $this->assertSame([$added->id], $this->whoWasSoldTo());
    }

    /**
     * The number belongs to a customer of another shop. The form says that it is registered and not whose it is, and the cashier has a way on:
     * the number the customer just said finds them.
     */
    public function test_a_number_of_another_shops_customer_is_refused_by_the_form_and_found_by_the_till(): void
    {
        config()->set('gcc.identity.canonical_phone.checked', true);
        $this->addThePasswordResetsTable();

        $refused = $this->add($this->newCustomer(phone: '0551234567'))->assertStatus(422);

        $this->assertSame([['error_code' => 'phone', 'message' => translate('Already_registered')]], $refused->json('errors'));
        $this->assertTellsNothingOf(self::WHAT_A_STRANGER_IS, $refused);
        $this->assertSame(2, User::query()->count());

        $this->pick($this->whoHolds('0551234567')->json('0.id'));
        $this->sell()->assertOk();

        $this->assertSame([self::THEIRS], $this->whoWasSoldTo());
    }

    private function addThePasswordResetsTable(): void
    {
        Schema::create('password_resets', static function (Blueprint $table): void {
            $table->id();
            $table->string('identity')->nullable();
            $table->string('token')->nullable();
            $table->string('user_type')->default('customer');
            $table->timestamps();
        });
    }

    // ---- the same counter in the seller app ----

    private function inTheApp(): static
    {
        if (!Schema::hasColumn('sellers', 'auth_token')) {
            Schema::table('sellers', static fn (Blueprint $table) => $table->text('auth_token')->nullable());
            DB::table('sellers')->where('id', self::SELLER_ID)->update(['auth_token' => self::SELLER_TOKEN]);
        }

        return $this->withHeader('Authorization', 'Bearer ' . self::SELLER_TOKEN);
    }

    /** @return list<array<string, mixed>> the customers the app shows for what the cashier typed */
    private function theAppLists(string $typed = ''): array
    {
        return $this->inTheApp()->getJson('/api/v3/seller/pos/customers?' . http_build_query(['type' => 'all', 'name' => $typed]))
            ->assertOk()->json('customers');
    }

    private function sellInTheApp(int $customerId, string $paymentMethod = 'cash'): TestResponse
    {
        $line = [
            'id' => self::PRODUCT, 'quantity' => 1, 'price' => 100.0, 'discounted_price' => 100.0, 'discount' => 0, 'applied_tax_amount' => 0,
            'variant' => null, 'variation' => [],
        ];

        return $this->inTheApp()->postJson('/api/v3/seller/pos/place-order', [
            'customer_id' => $customerId, 'cart' => [$line], 'modified_cart' => [$line], 'payment_method' => $paymentMethod,
            'paid_amount' => 100.0, 'fulfillment' => 'instant', 'total_tax_amount' => 0,
        ]);
    }

    public function test_the_app_lists_the_shops_own_customers_and_sells_to_nobody_elses(): void
    {
        $this->assertSame([self::OURS], array_column($this->theAppLists(), 'id'));
        $this->assertSame([], $this->theAppLists('Dana'));

        $name = DB::table('users')->where('id', self::OURS)->first(['f_name', 'l_name']);
        $this->assertSame([self::OURS], array_column($this->theAppLists("{$name->f_name} {$name->l_name}"), 'id'), 'the name as the list shows it');
        $this->assertSame([], $this->theAppLists("{$name->f_name} Nobody"));

        // The app shows a 200 that names no order and keeps the cart. Any other status it takes for a lost connection, and empties the cart.
        foreach ([self::THEIRS, 999] as $notOurs) {
            $this->assertSame(['message' => translate('no_customer_found')], $this->sellInTheApp($notOurs)->assertOk()->json());
        }
        $this->assertSame([], $this->whoWasSoldTo());

        $this->sellInTheApp(self::OURS)->assertOk();
        $this->sellInTheApp(0)->assertOk();

        $this->assertSame([self::OURS, 0], $this->whoWasSoldTo());
    }

    /** Asked without `type=all`, the app's list leaves out the walk-in's row, the first of the whole table, and no customer of the shop. */
    public function test_the_app_leaves_the_walk_in_out_of_the_list_and_not_the_first_of_the_shops_own_customers(): void
    {
        $withoutTheWalkIn = fn (): array => array_column(
            $this->inTheApp()->getJson('/api/v3/seller/pos/customers?type=')->assertOk()->json('customers'),
            'id',
        );
        $this->assertSame([self::OURS], $withoutTheWalkIn());

        $this->aCustomer(id: 54, firstName: 'Walking', lastName: 'Customer', email: 'walking@example.test', phone: '000000000000');
        DB::table('users')->where('id', 54)->update(['id' => 0]);
        $this->sellInTheApp(0)->assertOk();

        $this->assertSame([0, self::OURS], array_column($this->theAppLists(), 'id'));
        $this->assertSame([self::OURS], $withoutTheWalkIn());
    }

    public function test_the_app_finds_a_masked_name_by_the_whole_number_and_the_sale_can_be_made(): void
    {
        $this->assertSame([], $this->theAppLists('055123456'), 'one digit short');

        $this->assertSame(
            [['id' => self::THEIRS, 'f_name' => 'D***', 'l_name' => 'K***', 'phone' => null, 'image' => null, 'email' => null, 'wallet_balance' => null]],
            $this->theAppLists('055 123-4567'),
        );
        $this->sellInTheApp(self::THEIRS)->assertOk();

        $this->assertSame([self::THEIRS], $this->whoWasSoldTo());
        $this->assertSame(['Sara', 'Dana'], array_column($this->theAppLists(), 'f_name'), 'and is a customer of the shop from then on');
    }

    /** A market with accounts of its own is asked for a balance by the customer's id, the one true field of a masked name. */
    public function test_the_app_is_told_no_balance_of_somebody_known_by_their_number_alone(): void
    {
        User::query()->whereKey(self::THEIRS)->update(['wallet_balance' => 900]);
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.market_accounts.enabled' => true,
            'gcc.storefronts.market_accounts.answers_for' => ['SA'],
        ]);
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->contextOfRecordedCountry('SA'));

        $this->assertSame([null], array_column($this->theAppLists(self::THEIR_NUMBER), 'wallet_balance'));
    }

    public function test_in_the_app_the_wallet_of_somebody_known_by_their_number_alone_does_not_pay(): void
    {
        User::query()->whereKey(self::THEIRS)->update(['wallet_balance' => 900]);
        DB::table('business_settings')->updateOrInsert(['type' => 'wallet_status'], ['value' => 1]);
        $this->theAppLists(self::THEIR_NUMBER);

        $this->sellInTheApp(self::THEIRS, paymentMethod: 'wallet')->assertJsonMissingPath('order_id');

        $this->assertSame([], $this->whoWasSoldTo());
        $this->assertSame(900.0, (float) User::query()->whereKey(self::THEIRS)->value('wallet_balance'));
    }

    public function test_a_customer_added_in_the_app_is_sold_to_at_once(): void
    {
        $this->addThePasswordResetsTable();

        $this->inTheApp()->postJson('/api/v3/seller/pos/customer-store', $this->newCustomer(phone: '+966557770001'))->assertOk();
        $added = User::query()->where('email', 'huda@example.test')->sole();

        $this->assertSame(self::SELLER_ID, $added->added_by_seller_id);
        $this->assertSame([self::OURS, $added->id], array_column($this->theAppLists(), 'id'));
        $this->sellInTheApp($added->id)->assertOk();
        $this->assertSame([$added->id], $this->whoWasSoldTo());
    }

    /** A release reaches the servers before its migration has run: no shop is written down then, and a customer is added as they are today. */
    public function test_before_the_migration_has_run_a_customer_is_added_as_today(): void
    {
        $this->addThePasswordResetsTable();
        (require database_path('migrations/2027_02_21_113800_add_the_adding_shop_to_users_table.php'))->down();
        app(CustomerColumns::class)->forget();

        $this->add($this->newCustomer(phone: '+966557770001'))->assertOk()->assertJson(['success' => true]);
        $this->inTheApp()->postJson('/api/v3/seller/pos/customer-store', $this->newCustomer(phone: '+966557770002', email: 'noura@example.test'))
            ->assertOk();

        $this->assertFalse(Schema::hasColumn('users', 'added_by_seller_id'));
        $this->assertSame(2, User::query()->whereIn('phone', ['+966557770001', '+966557770002'])->count());
    }

    public function test_in_the_app_a_number_of_another_shops_customer_is_refused_by_the_form_and_found_by_the_list(): void
    {
        config()->set('gcc.identity.canonical_phone.checked', true);
        $this->addThePasswordResetsTable();

        $refused = $this->inTheApp()->postJson('/api/v3/seller/pos/customer-store', $this->newCustomer(phone: '0551234567'))->assertForbidden();

        $this->assertSame([['code' => 'phone', 'message' => translate('Already_registered')]], $refused->json('errors'));
        $this->assertTellsNothingOf(self::WHAT_A_STRANGER_IS, $refused);

        $this->sellInTheApp($this->theAppLists('0551234567')[0]['id'])->assertOk();

        $this->assertSame([self::THEIRS], $this->whoWasSoldTo());
        $this->assertSame(2, User::query()->count());
    }

    // ---- what does not change ----

    public function test_with_the_switch_off_the_app_lists_and_sells_to_every_customer(): void
    {
        config()->set('gcc.seller.customers_served_only', false);

        $this->assertSame([self::OURS, self::THEIRS], array_column($this->theAppLists(), 'id'));
        $this->assertSame([], $this->theAppLists(self::THEIR_NUMBER), 'and looks for what is typed among the names');
        $this->sellInTheApp(self::THEIRS)->assertOk();

        $this->assertSame([self::THEIRS], $this->whoWasSoldTo());
    }

    public function test_with_the_switch_off_a_till_sells_to_every_customer_and_finds_nobody_by_number(): void
    {
        config()->set('gcc.seller.customers_served_only', false);

        $this->assertSame([], $this->whoHolds(self::THEIR_NUMBER)->json());
        $this->assertStringContainsString('Dana Khalil', $this->pick(self::THEIRS)->json('view'));
        $this->sell()->assertOk();

        $this->assertSame([self::THEIRS], $this->whoWasSoldTo());
    }

    public function test_the_platforms_own_till_reads_every_customer(): void
    {
        $this->shelfProduct(id: 942, stock: 5, till: self::ADMIN_TILL);
        $this->givenCartAtTill(self::ADMIN_TILL, [942 => 1]);

        $this->assertStringContainsString('Dana Khalil', $this->pick(self::THEIRS, till: self::ADMIN_TILL)->json('view'));
        $this->placeSaleAtTill(self::ADMIN_TILL, amount: 100.0)->assertOk();

        $this->assertSame([self::THEIRS], $this->whoWasSoldTo());
    }
}
