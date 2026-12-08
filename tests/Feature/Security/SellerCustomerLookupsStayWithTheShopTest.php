<?php

namespace Tests\Feature\Security;

use App\Models\Seller;
use App\Models\User;
use App\Repositories\CustomerRepository;
use App\Services\Marketplace\CustomersASellerMayServe;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpToken;
use Tests\Support\BuildsSellerApiWorld;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;
use Tests\TestCase;

/**
 * A seller's customer lookups answer with the customers that shop has served, and nobody else's (A2-10).
 *
 * Four seller surfaces look customers up by name -- the till, the coupon picker, the order filter and the review filter -- and every one
 * of them read the whole `users` table. Three letters typed into any of them was answered with the name, the telephone number and the
 * e-mail address of every customer the platform has: customers of shops this seller has nothing to do with, and after the six markets
 * open, five other countries' customers as well.
 *
 * SERVED is an order: the shop is named on one of that customer's orders (`orders.seller_id` with `seller_is = 'seller'`). An IN-HOUSE
 * order carries the same `seller_id` by a convention of this schema and `seller_is = 'admin'`, so the pair is checked and not just the id
 * -- otherwise shop 1 would inherit every customer the platform's own store has ever sold to.
 *
 * **Off by default, and these cases drive both settings.** With the switch off every one of these lookups answers exactly what it answers
 * today, which is what makes this safe to ship: it takes something away -- a seller cannot pick a customer they have never sold to -- and
 * whether that trade is right is the owner's decision, recorded against the A2 criterion.
 */
class SellerCustomerLookupsStayWithTheShopTest extends TestCase
{
    use BuildsSellerApiWorld;
    use TeachesSqliteTheStringFunctionsOfMysql;

    private const OURS = 1;

    private const THEIRS = 2;

    private const NOBODYS = 3;

    /** The seven fields the seller app's own model reads, which is what both pickers may send. */
    private const FIELDS_THE_APP_READS = ['id', 'f_name', 'l_name', 'phone', 'image', 'email', 'wallet_balance'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerApiWorld();
        $this->createSellerApiTable('users', function (Blueprint $table): void {
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('image')->nullable();
            $table->decimal('wallet_balance', 40, 20)->default(0);
            $table->decimal('loyalty_point', 40, 20)->default(0);
            $table->string('street_address')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        // The picker eager-loads a customer's image row, so the table has to be there for the query to run at all.
        $this->createSellerApiTable('storages', function (Blueprint $table): void {
            $table->string('data_id')->nullable();
            $table->string('data_type')->nullable();
            $table->string('key')->nullable();
            $table->string('value')->nullable();
        });
        $this->createSellerApiTable('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_id')->nullable();
            // The discriminator the gate reads, in production's own shape: `customer_id` holds a GUEST's id too, out of `guest_users`'
            // own counter, so this column is the only thing that says which of the two an order belongs to.
            $table->tinyInteger('is_guest')->default(0);
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->timestamps();
        });

        foreach ([self::OURS, self::THEIRS, self::NOBODYS] as $id) {
            DB::table('users')->insert([
                'id' => $id,
                'f_name' => 'Customer',
                'l_name' => 'Number ' . $id,
                'phone' => '05512345' . $id . $id,
                'email' => 'customer' . $id . '@example.test',
                'street_address' => '12 Olaya Example Road',
                'loyalty_point' => 340,
            ]);
        }

        $this->anOrderOf(customerId: self::OURS, sellerId: self::SELLER, sellerIs: 'seller');
        $this->anOrderOf(customerId: self::THEIRS, sellerId: self::OTHER_SELLER, sellerIs: 'seller');
        $this->teachSqliteTheStringFunctionsOfMysql();
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();

        parent::tearDown();
    }

    private function anOrderOf(int $customerId, int $sellerId, string $sellerIs, bool $byAGuest = false): void
    {
        DB::table('orders')->insert([
            'customer_id' => $customerId,
            'is_guest' => $byAGuest ? 1 : 0,
            'seller_id' => $sellerId,
            'seller_is' => $sellerIs,
        ]);
    }

    private function narrowToServedCustomers(): void
    {
        config()->set('gcc.seller.customers_served_only', true);
    }

    /**
     * The customer ids the till lookup answers with, as the seller app reads them.
     *
     * `type=all` because the endpoint drops the first row of any other type, which is its own old behaviour and not this rule's.
     *
     * @return list<int>
     */
    private function tillAnswers(?int $as = self::SELLER): array
    {
        $response = $this->sellerApi('GET', 'pos/customers?type=all', as: $as);
        $response->assertOk();

        return array_map(static fn (array $customer): int => (int) $customer['id'], $response->json('customers'));
    }

    /** @return list<array<string, mixed>> the coupon picker's answer, synthetic first row and all */
    private function couponPickerAnswers(?int $as = self::SELLER): array
    {
        $response = $this->sellerApi('GET', 'coupon/customers', as: $as);
        $response->assertOk();

        return $response->json('customers');
    }

    public function test_with_the_switch_off_the_till_answers_with_every_customer_as_today(): void
    {
        $this->assertSame([self::OURS, self::THEIRS, self::NOBODYS], $this->tillAnswers());
    }

    public function test_the_till_answers_with_the_customers_this_shop_has_served(): void
    {
        $this->narrowToServedCustomers();

        $this->assertSame([self::OURS], $this->tillAnswers());
    }

    public function test_another_shops_till_answers_with_its_own_customers(): void
    {
        $this->narrowToServedCustomers();

        $this->assertSame([self::THEIRS], $this->tillAnswers(as: self::OTHER_SELLER));
    }

    /** An in-house order carries the shop's id with `seller_is = 'admin'`, and selling nothing is a shop that may look nobody up. */
    public function test_an_in_house_order_is_not_a_shops_customer(): void
    {
        DB::table('orders')->delete();
        $this->anOrderOf(customerId: self::NOBODYS, sellerId: self::SELLER, sellerIs: 'admin');
        $this->narrowToServedCustomers();

        $this->assertSame([], $this->tillAnswers());
    }

    /**
     * A GUEST order of this shop, filed under an id that is also a registered customer's, is not that customer's order (A2-10).
     *
     * A guest checkout writes `orders.customer_id` from `guest_users`' own auto-increment counter, which starts at 1 exactly as `users`'
     * does, so the integer 3 names both the third registered customer and the third guest. Matched by `customer_id` alone, the shop's
     * guest sale made NOBODYS -- a customer it has never sold to -- a customer it may look up by name, telephone number and e-mail
     * address. That is not a narrower leak than no gate at all: it is the gate handing over a stranger's row and calling it a customer.
     */
    public function test_a_guest_sale_of_this_shop_does_not_make_a_stranger_its_customer(): void
    {
        DB::table('orders')->delete();
        $this->anOrderOf(customerId: self::NOBODYS, sellerId: self::SELLER, sellerIs: 'seller', byAGuest: true);
        $this->narrowToServedCustomers();

        $this->assertSame([], $this->tillAnswers(), 'the shop sold to a guest, and a guest is nobody it may look up');
    }

    /** The same order through the other picker, which is a second query of the same rule. */
    public function test_the_coupon_picker_does_not_offer_a_stranger_a_guest_sale_names(): void
    {
        DB::table('orders')->delete();
        $this->anOrderOf(customerId: self::NOBODYS, sellerId: self::SELLER, sellerIs: 'seller', byAGuest: true);
        $this->narrowToServedCustomers();

        $ids = array_map(static fn (array $customer): int => (int) $customer['id'], $this->couponPickerAnswers());

        $this->assertSame([0], $ids, 'its own All Customer row, and no customer behind it');
    }

    /** And the customer the shop really did serve is still served, with a guest's order of their own id sitting beside it. */
    public function test_the_shops_own_customer_is_still_answered_beside_a_guest_order_of_the_same_id(): void
    {
        $this->anOrderOf(customerId: self::OURS, sellerId: self::SELLER, sellerIs: 'seller', byAGuest: true);
        $this->anOrderOf(customerId: self::NOBODYS, sellerId: self::SELLER, sellerIs: 'seller', byAGuest: true);
        $this->narrowToServedCustomers();

        $this->assertSame([self::OURS], $this->tillAnswers());
    }

    public function test_with_the_switch_off_the_coupon_picker_answers_with_every_customer_as_today(): void
    {
        $ids = array_map(static fn (array $customer): int => (int) $customer['id'], $this->couponPickerAnswers());

        $this->assertSame([0, self::OURS, self::THEIRS, self::NOBODYS], $ids, 'its own All Customer row first, then the table');
    }

    public function test_the_coupon_picker_answers_with_the_customers_this_shop_has_served(): void
    {
        $this->narrowToServedCustomers();

        $ids = array_map(static fn (array $customer): int => (int) $customer['id'], $this->couponPickerAnswers());

        $this->assertSame([0, self::OURS], $ids);
    }

    /**
     * The coupon picker sends the seven fields the app reads and no longer every column of a customer's row.
     *
     * It answered `User::get()->toArray()`, which is what the till's lookup did before E-04 named seven fields; the app decodes BOTH
     * pickers with the same model, so the same seven are what this one may send too.
     */
    public function test_the_coupon_picker_sends_the_fields_the_app_reads_and_no_others(): void
    {
        $customers = $this->couponPickerAnswers();
        $theRealOne = $customers[1];

        $this->assertSame(self::FIELDS_THE_APP_READS, array_keys($theRealOne));
        $this->assertSame('Customer', $theRealOne['f_name']);
        $this->assertArrayNotHasKey('loyalty_point', $theRealOne);
        $this->assertArrayNotHasKey('street_address', $theRealOne);
        $this->assertSame(['id' => 0, 'f_name' => 'All', 'l_name' => 'Customer'], $customers[0], 'and its own first row is untouched');
    }

    /** The admin screens pass no shop, so their picker reads the whole table whatever the switch says. */
    public function test_a_lookup_that_names_no_shop_is_not_narrowed(): void
    {
        $this->narrowToServedCustomers();

        $customers = User::query();
        app(CustomersASellerMayServe::class)->narrow(customers: $customers, sellerId: null);

        $this->assertSame([self::OURS, self::THEIRS, self::NOBODYS], $this->ids($customers->pluck('id')->all()));
    }

    /**
     * The repository seam the three vendor WEB pickers go through, driven as they drive it.
     *
     * The picker's label is built with MySQL's `IF()` and `CONCAT()`, which SQLite does not have, so the suite's own
     * {@see TeachesSqliteTheStringFunctionsOfMysql} supplies them with MySQL's semantics rather than this case being skipped.
     */
    public function test_the_web_picker_is_narrowed_by_the_shop_it_is_asked_for(): void
    {
        $this->narrowToServedCustomers();
        $repository = app(CustomerRepository::class);
        $request = Request::create('/vendor/orders/customers', 'GET');

        $ours = $repository->getCustomerNameList(request: $request, dataLimit: 'all', servedBySeller: self::SELLER);
        $everyone = $repository->getCustomerNameList(request: $request, dataLimit: 'all');

        $this->assertSame([self::OURS], $this->ids($ours->pluck('id')->all()));
        $this->assertSame([self::OURS, self::THEIRS, self::NOBODYS], $this->ids($everyone->pluck('id')->all()));
    }

    /**
     * A census, so a seller picker added later is not left reading the whole table.
     *
     * Every call of `getCustomerNameList()` in a VENDOR controller says which shop is asking; no admin one does, because narrowing the
     * admin panel's customer list is a different question with no answer yet -- a customer belongs to no market -- and is axis G's.
     */
    public function test_every_seller_picker_names_its_shop_and_no_admin_one_does(): void
    {
        $seller = $this->pickersOf('app/Http/Controllers/Vendor');
        $admin = $this->pickersOf('app/Http/Controllers/Admin');

        // The arguments are tokens joined by spaces, so the named argument reads `servedBySeller :` and a plain `str_contains` of
        // 'servedBySeller:' finds nothing in a call that has it.
        $namesItsShop = static fn (string $call): bool => preg_match('/\bservedBySeller\s*:/', $call) === 1;

        $this->assertSame(4, count($seller), 'the order filter twice, the customer picker and the review filter');
        $this->assertSame([], array_values(array_filter($seller, static fn (string $call): bool => !$namesItsShop($call))));
        $this->assertNotSame([], $admin);
        $this->assertSame([], array_values(array_filter($admin, $namesItsShop)));
    }

    /**
     * The shop a VENDOR PANEL request is, which is what the three web pickers hand the repository.
     *
     * The panel signs a staff member in as their employer, so this is the shop whether the owner or one of their staff is at the screen;
     * and a request with nobody signed in names no shop, which narrows nothing rather than narrowing to everything.
     */
    public function test_the_panel_names_the_shop_the_seller_is_signed_in_as(): void
    {
        $mayServe = app(CustomersASellerMayServe::class);

        $this->assertNull($mayServe->panelSeller(), 'nobody signed in is no shop');

        $this->actingAs(Seller::query()->findOrFail(self::OTHER_SELLER), 'seller');

        $this->assertSame(self::OTHER_SELLER, $mayServe->panelSeller());
    }

    /** The switch ships off, in the config and in the example file every installation copies. */
    public function test_the_narrowing_ships_off(): void
    {
        $this->assertFalse(app(CustomersASellerMayServe::class)->enabled());
        $this->assertMatchesRegularExpression(
            '/^GCC_SELLER_CUSTOMERS_SERVED_ONLY=false$/m',
            (string) file_get_contents(base_path('.env.example')),
        );
    }

    /**
     * @param list<mixed> $values
     * @return list<int>
     */
    private function ids(array $values): array
    {
        return array_map(static fn (mixed $value): int => (int) $value, $values);
    }

    /**
     * Every `getCustomerNameList()` CALL under a directory, with its arguments, found by tokens so the name in a docblock is not a call.
     *
     * @return list<string>
     */
    private function pickersOf(string $directory): array
    {
        $calls = [];

        foreach (glob(base_path($directory) . '/{,*/,*/*/}*.php', GLOB_BRACE) ?: [] as $file) {
            $tokens = array_values(array_filter(
                PhpToken::tokenize((string) file_get_contents($file)),
                static fn (PhpToken $token): bool => !$token->isIgnorable(),
            ));

            foreach ($tokens as $position => $token) {
                if ($token->text === 'getCustomerNameList' && ($tokens[$position + 1]->text ?? '') === '(') {
                    $calls[] = $this->argumentsAfter($tokens, $position + 1);
                }
            }
        }

        return $calls;
    }

    /** @param list<PhpToken> $tokens */
    private function argumentsAfter(array $tokens, int $openingBracket): string
    {
        $depth = 0;
        $arguments = '';

        for ($position = $openingBracket; $position < count($tokens); $position++) {
            $text = $tokens[$position]->text;
            $depth += $text === '(' ? 1 : ($text === ')' ? -1 : 0);
            $arguments .= $text . ' ';

            if ($depth === 0) {
                break;
            }
        }

        return $arguments;
    }
}
