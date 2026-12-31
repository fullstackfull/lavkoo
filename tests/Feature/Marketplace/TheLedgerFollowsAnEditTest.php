<?php

namespace Tests\Feature\Marketplace;

use App\Services\Marketplace\TheLedgerFollowsAnEdit;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\ReadsEveryRowOfTheBooks;

/**
 * `gcc.ledgers.follows_an_edit`: a sale, its edit, its delivery and its refund or its cancellation, in riyals and in dinars, and after every step the shop's
 * wallet, its ledger, its statement and the order say one thing.
 */
class TheLedgerFollowsAnEditTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;
    use ReadsEveryRowOfTheBooks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        // products.category_id is a column of the dump; the shelf of this world leaves it out.
        foreach (array_diff(['category_id', 'sub_category_id', 'sub_sub_category_id'], Schema::getColumnListing('products')) as $level) {
            Schema::table('products', static fn (Blueprint $table) => $table->string($level)->nullable());
        }
        $this->createTheLedgerOfTheCustomersWallet();
        $this->runTheMigration('2027_03_02_101500_create_order_item_commission_edits_table');
        $this->runTheMigration('2027_03_02_101600_add_commission_given_back_to_refund_transactions_table');
        config([TheLedgerFollowsAnEdit::SETTING => true, 'gcc.refunds.the_shop_gets_the_commission_back' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function runTheMigration(string $name): void
    {
        (require database_path("migrations/{$name}.php"))->up();
    }

    /** @return iterable<string, array{string, int, float, float, int, array{float, float}, array{float, float}}> the goods and the commission of one unit and of two */
    public static function sales(): iterable
    {
        yield 'dinars' => ['KW', self::KUWAITI_PRODUCT, 12.345, 0.125, self::MUNICIPALITY_FEE, [12.22, 0.917], [24.44, 1.833]];
        yield 'riyals' => ['SA', self::SAUDI_PRODUCT, 100.55, 2.15, self::VAT, [98.4, 7.38], [196.8, 14.76]];
    }

    /**
     * @param array{float, float} $one
     * @param array{float, float} $two
     */
    #[DataProvider('sales')]
    public function test_a_sale_edited_up_and_down_delivered_and_refunded_is_one_account(
        string $country, int $productId, float $price, float $discount, int $tax, array $one, array $two,
    ): void {
        $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: $price, discount: $discount, tax: $tax);
        $placed = DB::table('vendor_ledger_entries')->orderBy('id')->get()->toArray();
        $this->assertTheLedgerSays($order, ...$one);

        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        $this->assertTheLedgerSays($order, ...$two);
        $this->assertSame([[round($two[0] - $one[0], 4), 0.0], [0.0, round($two[1] - $one[1], 4)]], $this->entriesOfTheEdits(), 'the difference, as entries of its own');

        $this->saveTheOrderFromTheSellerApp($order, quantity: 1);
        $this->assertTheLedgerSays($order, ...$one);
        $this->assertCount(4, $this->entriesOfTheEdits());

        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        $this->deliverTheOrder($order);
        $this->assertTheLedgerSays($order, ...$two);
        $this->assertSame(round($two[0] - $two[1], 4), round($this->earnedByTheWallet() - $this->taxOf($order), 4), 'the wallet is paid what the ledger says');
        $this->assertEquals($placed, DB::table('vendor_ledger_entries')->orderBy('id')->limit(2)->get()->toArray(), 'the sale as it was placed is not rewritten');

        $this->returnTheGoodsOf($order);
        $this->assertSame([0.0, 0.0], [$this->balance(), $this->earnedByTheWallet()], 'all of it refunded leaves nothing in either');
        $this->assertTheChainHolds();
    }

    /** @param array{float, float} $one */
    #[DataProvider('sales')]
    public function test_an_edited_order_that_is_cancelled_leaves_the_wallet_alone(
        string $country, int $productId, float $price, float $discount, int $tax, array $one, array $two,
    ): void {
        $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: $price, discount: $discount, tax: $tax);
        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        $books = $this->everyRowOfTheBooks();

        $this->openTheAdminPanel();
        $this->postJson(route('admin.orders.status'), ['id' => $order->id, 'order_status' => 'canceled'])->assertOk();

        $after = $this->everyRowOfTheBooks();
        $this->assertSame('canceled', DB::table('orders')->where('id', $order->id)->value('order_status'));
        $this->assertSame([$books['vendor_ledger_entries'], $books['seller_wallets']], [$after['vendor_ledger_entries'], $after['seller_wallets']]);
    }

    public function test_an_edit_asked_for_twice_is_written_once_and_an_edit_that_changes_nothing_is_not_written(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 12.345, discount: 0.125);
        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        $edit = DB::table('order_edit_histories')->where('order_id', $order->id)->latest('id')->value('id');

        app(TheLedgerFollowsAnEdit::class)->record(orderId: $order->id, editId: $edit);
        // Asked again for the same edit after the line has moved: the edit has had its say.
        DB::table('order_item_commissions')->update(['commissionable_amount' => 1]);
        app(TheLedgerFollowsAnEdit::class)->record(orderId: $order->id, editId: $edit);
        DB::table('order_item_commissions')->update(['commissionable_amount' => 24.44]);

        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);

        $this->assertCount(2, $this->entriesOfTheEdits());
    }

    /** A line an edit adds is a sale of its own on the ledger, and one that an edit drops earns nothing and costs nothing. */
    public function test_a_line_that_an_edit_adds_is_recorded_and_one_that_it_drops_is_taken_off(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 10);
        $second = $this->anotherProductLike(self::KUWAITI_PRODUCT, price: 20);

        $this->saveTheOrderAs($order, [self::KUWAITI_PRODUCT => 10, $second => 20]);
        $this->assertTheLinesSay($order, [10.0, 20.0], commission: 2.25);
        $this->assertSame([], $this->entriesOfTheEdits(), 'the line that did not move has nothing to correct');

        $this->saveTheOrderAs($order, [$second => 20]);
        $this->assertTheLinesSay($order, [0.0, 20.0], commission: 1.5);
        $this->assertSame([[0.0, 10.0], [0.75, 0.0]], $this->entriesOfTheEdits());
        $this->assertTheChainHolds();
    }

    /** What the seller settled for already: the entries of an edit run in the currency of the sale and wait as long as it does. */
    public function test_the_entries_of_an_edit_wait_with_their_sale_and_run_in_its_currency(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 12.345, discount: 0.125);
        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        $entries = DB::table('vendor_ledger_entries')->get();
        $this->assertSame([1, 1], [$entries->unique('currency')->count(), $entries->unique('status')->count()]);

        $this->deliverTheOrder($order);
        app(VendorLedger::class)->releaseMatured(now()->addYear());

        $this->assertSame(['available'], DB::table('vendor_ledger_entries')->distinct()->pluck('status')->all());
    }

    public function test_an_order_whose_sale_is_not_on_the_ledger_writes_nothing(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 12.345, discount: 0.125);
        DB::table('vendor_ledger_entries')->delete();
        $recorded = DB::table('order_item_commissions')->get();

        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);

        $this->assertSame(0, DB::table('vendor_ledger_entries')->count());
        $this->assertEquals($recorded, DB::table('order_item_commissions')->get());
    }

    /** An order edited before the setting was on is reported and not put right by itself: its next edit takes what is recorded as the start. */
    public function test_turning_it_on_restates_no_order_until_that_order_is_edited(): void
    {
        config([TheLedgerFollowsAnEdit::SETTING => false]);
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55, discount: 2.15, tax: self::VAT);
        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);

        config([TheLedgerFollowsAnEdit::SETTING => true]);
        $this->assertSame([], $this->entriesOfTheEdits());
        $this->deliverTheOrder($order);
        $this->assertSame([], $this->entriesOfTheEdits());
    }

    public function test_before_its_migration_has_run_it_does_nothing(): void
    {
        (require database_path('migrations/2027_03_02_101500_create_order_item_commission_edits_table.php'))->down();
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55, discount: 2.15, tax: self::VAT);

        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);

        $this->assertSame([], $this->entriesOfTheEdits());
        $this->assertSame(91.02, $this->balance());
    }

    public function test_the_migration_is_not_rolled_back_while_an_edit_is_written_there(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55, discount: 2.15, tax: self::VAT);
        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);

        $this->expectException(\RuntimeException::class);
        (require database_path('migrations/2027_03_02_101500_create_order_item_commission_edits_table.php'))->down();
    }

    /** As it ships: every row that a sale, an edit, a delivery, a refund and a cancellation write is the row they wrote before the setting existed. */
    public function test_as_shipped_every_row_is_the_row_of_before(): void
    {
        $shipped = require base_path('config/gcc.php');
        config([
            TheLedgerFollowsAnEdit::SETTING => $shipped['ledgers']['follows_an_edit'],
            'gcc.refunds.the_shop_gets_the_commission_back' => $shipped['refunds']['the_shop_gets_the_commission_back'],
        ]);

        $books = [];
        foreach (['dinars' => ['KW', self::KUWAITI_PRODUCT, 12.345, 0.125], 'riyals' => ['SA', self::SAUDI_PRODUCT, 100.55, 2.15]] as $money => $sale) {
            $order = $this->sellThroughTheCheckout($sale[0], $sale[1], $sale[2], $sale[3], $sale[0] === 'KW' ? self::MUNICIPALITY_FEE : self::VAT);
            $books["{$money}, sold"] = $this->everyRowOfTheBooks();
            $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
            $books["{$money}, edited"] = $this->everyRowOfTheBooks();
            $this->deliverTheOrder($order);
            $books["{$money}, delivered"] = $this->everyRowOfTheBooks();
            $this->returnTheGoodsOf($order);
            $books["{$money}, refunded"] = $this->everyRowOfTheBooks();

            $second = $this->sellThroughTheCheckout($sale[0], $sale[1], $sale[2], $sale[3], $sale[0] === 'KW' ? self::MUNICIPALITY_FEE : self::VAT);
            $this->saveTheOrderFromTheSellerApp($second, quantity: 2);
            $this->openTheAdminPanel();
            $this->postJson(route('admin.orders.status'), ['id' => $second->id, 'order_status' => 'canceled'])->assertOk();
            $books["{$money}, cancelled"] = $this->everyRowOfTheBooks();
        }

        $this->assertTheBooksAreAsTheyWereRecorded('the-books-of-a-sale-as-shipped', $books);
    }

    /** @param list<float> $sold what each recorded line was sold for */
    private function assertTheLinesSay(object $order, array $sold, float $commission): void
    {
        $recorded = DB::table('order_item_commissions')->where('order_id', $order->id)->orderBy('id')->get();
        $this->assertEquals($sold, $recorded->pluck('commissionable_amount')->all());
        $this->assertSame(
            [$commission, $commission, round(array_sum($sold) - $commission, 4)],
            [
                round((float) $recorded->sum('commission_amount'), 4),
                round((float) DB::table('orders')->where('id', $order->id)->value('admin_commission'), 4),
                $this->balance(),
            ],
            'the lines, the order and the ledger',
        );
    }

    private function assertTheLedgerSays(object $order, float $sale, float $commission): void
    {
        $net = round($sale - $commission, 4);
        $entries = DB::table('vendor_ledger_entries')->whereIn('reference_type', ['order_details', 'order_edit'])->get();
        $sum = static fn (string $type): float => round((float) $entries->where('entry_type', $type)->sum('credit') - (float) $entries->where('entry_type', $type)->sum('debit'), 4);
        $this->assertSame([$sale, -$commission, $net], [$sum('order_earning'), $sum('commission_charge'), $this->balance()], 'the ledger');

        $this->assertSame($commission, round((float) DB::table('orders')->where('id', $order->id)->value('admin_commission'), 4), 'the order');
        $recorded = DB::table('order_item_commissions')->where('order_id', $order->id)->sole();
        $this->assertEquals([$sale, $commission, $net], [$recorded->commissionable_amount, $recorded->commission_amount, $recorded->seller_net_amount], 'the line');

        $fees = $this->sellerApp('get', "orders/{$order->id}/breakdown")->assertOk()->json('fees');
        $this->assertEquals([$sale, $commission, $net], [$fees['commissionable_amount'], $fees['commission_amount'], $fees['seller_receives']], 'the breakdown');
        $this->assertEqualsWithDelta($net, collect($fees['ledger'])->sum('credit') - collect($fees['ledger'])->sum('debit'), 0.00001, 'the ledger in the breakdown');

        $statement = $this->sellerApp('get', 'seller-center/statement')->assertOk()->json();
        $this->assertEquals($net, $statement['summary']['buckets']['balance'], 'the statement');
        $this->assertCount($entries->count(), $statement['entries']);
        $this->assertSame([$order->id], array_values(array_unique(array_column($statement['entries'], 'order_id'))), 'each entry names its order');

        $reconciliation = $this->sellerApp('get', 'seller-center/finance/reconciliation')->assertOk()->json();
        $this->assertEquals([$commission, $net], [$reconciliation['recorded']['commission'], $reconciliation['recorded']['net']], 'the reconciliation');
        $this->assertEquals($net, $reconciliation['credited']['amount']);
        $this->assertTheChainHolds();
    }

    /** Every entry's balance is the one before it, plus what it credits, less what it debits. */
    private function assertTheChainHolds(): void
    {
        $balance = 0.0;
        foreach (DB::table('vendor_ledger_entries')->orderBy('id')->get() as $entry) {
            $balance = round($balance + $entry->credit - $entry->debit, 4);
            $this->assertEquals($balance, $entry->balance_after, "entry {$entry->id}");
        }
    }

    private function balance(): float
    {
        return round((float) DB::table('vendor_ledger_entries')->sum(DB::raw('credit - debit')), 4);
    }

    private function earnedByTheWallet(): float
    {
        return round((float) DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->value('total_earning') - 1000, 4);
    }

    private function taxOf(object $order): float
    {
        return (float) DB::table('orders')->where('id', $order->id)->value('total_tax_amount');
    }

    /** @return list<array{float, float}> the credit and the debit of each entry an edit wrote */
    private function entriesOfTheEdits(): array
    {
        return DB::table('vendor_ledger_entries')->where('reference_type', 'order_edit')->orderBy('id')->get()
            ->map(static fn (object $entry): array => [round((float) $entry->credit, 4), round((float) $entry->debit, 4)])->all();
    }
}
