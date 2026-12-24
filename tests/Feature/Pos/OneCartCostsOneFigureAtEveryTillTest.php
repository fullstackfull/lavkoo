<?php

namespace Tests\Feature\Pos;

use App\Models\Order;
use App\Services\Customer\WalletOrderDebit;
use App\Services\Pos\HowATillCountsASale;
use App\Services\Storefront\StorefrontCurrency;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What one cart costs at the admin's till, at the vendor's and at the seller app's, under both readings of
 * `gcc.pos.how_a_till_counts_a_sale` ({@see HowATillCountsASale}), through the three routes that write the sale.
 *
 * As the setting ships the three answers are the ones the tills have always given and they disagree. Under `as_the_checkout_does` one figure is
 * the order's amount, its first amount, what a sale that is not cash records as paid, what the balance is measured against and what leaves the
 * wallet, at all three; the taxes of the lines and of the tax rows are whole cents that add up to the order's. That this figure is the
 * checkout's is asked here of the checkout's own rule, and in `Wallet\WalletDebitBoundaryCharacterizationTest` of the checkout itself.
 */
class OneCartCostsOneFigureAtEveryTillTest extends SellerAppTillTestCase
{
    private const APP = 'the seller app';

    private const TILLS = [self::ADMIN_TILL, self::VENDOR_TILL, self::APP];

    /** The first product of each owner: the admin's till sells the shop's own goods and the other two a seller's. */
    private const FIRST_PRODUCT = [self::ADMIN_TILL => 501, self::VENDOR_TILL => 901, self::APP => 901];

    /** The admin's till looks a code up among the platform's own coupons, so there the same money off has a coupon of its own. */
    private const PLATFORMS_COUPON = 'PLATFORMSOWN';

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('users')->where('id', self::CUSTOMER)->update(['wallet_balance' => 100000]);
    }

    /** @return array<string, array{0: string}> */
    public static function tills(): array
    {
        return array_combine(self::TILLS, array_map(static fn (string $till): array => [$till], self::TILLS));
    }

    // ---- as the setting ships --------------------------------------------------------------------------------------------

    /** 237.26 and its 15% come to 272.849. The panels floor it, the app's till does not round, and the checkout takes 272.85. */
    public function test_as_shipped_one_cart_costs_three_figures(): void
    {
        $this->stockTheShelves(lines: [[237.26, 1]]);
        $this->taxTheShelf(type: 'order_wise');

        $charged = array_map(fn (string $till): float => $this->sellFromTheWallet($till, lines: [[237.26, 1]])['order_amount'], self::TILLS);

        $this->assertSame([272.84, 272.84, 272.849], $charged);
        $this->assertSame(272.85, WalletOrderDebit::forOrderAmount(272.849)->amountInUsd());
    }

    /** With a rate the panels floor in riyals and divide the floored figure back, so a whole number of cents is charged one that is not. */
    public function test_as_shipped_a_rate_takes_two_tenths_of_a_cent_off_at_the_panels(): void
    {
        $this->stockTheShelves(lines: [[10.01, 1]]);
        $this->showTheShopInRiyalsAtARate();

        $charged = array_map(fn (string $till): float => $this->sellFromTheWallet($till, lines: [[10.01, 1]])['order_amount'], self::TILLS);

        $this->assertSame([10.008, 10.008, 10.01], $charged);
    }

    /** A receipt adds the parts of a sale up again, so a panel's prints 29.997 for a sale that was charged 29.99. */
    public function test_as_shipped_a_receipt_adds_the_parts_up_again(): void
    {
        $sale = ['percent' => 10.0];
        $this->stockTheShelves(lines: [[33.33, 1]], sale: $sale);

        foreach ([self::ADMIN_TILL => 29.99, self::VENDOR_TILL => 29.99, self::APP => 29.997] as $till => $charged) {
            $this->assertSame($charged, $this->sellFromTheWallet($till, lines: [[33.33, 1]], sale: $sale)['order_amount']);
            $this->assertSame(29.997, $this->onTheReceipt('totalAmount'), "the total on the receipt of {$till}");
        }
    }

    public function test_a_word_the_setting_does_not_know_is_read_as_it_ships(): void
    {
        config([HowATillCountsASale::SETTING => 'as_the_cashier_likes']);
        $this->stockTheShelves(lines: [[237.26, 1]]);
        $this->taxTheShelf(type: 'order_wise');

        $charged = array_map(fn (string $till): float => $this->sellFromTheWallet($till, lines: [[237.26, 1]])['order_amount'], self::TILLS);

        $this->assertSame([272.84, 272.84, 272.849], $charged);
        $this->assertSame(HowATillCountsASale::AS_EACH_TILL_DOES_TODAY, HowATillCountsASale::reading());
    }

    // ---- as the checkout does --------------------------------------------------------------------------------------------

    /**
     * @return array<string, array{0: list<array{0: float, 1: int, 2?: float}>, 1: array<string, mixed>, 2: float, 3: float, 4: list<float>}>
     *         the lines (price, units, percent off the product), what else the sale carries, what it costs unrounded and rounded, each line's tax
     */
    public static function carts(): array
    {
        return [
            'one line whose tax ends in a tenth of a cent' => [[[237.26, 1]], ['taxes' => ['VAT' => 15.0]], 272.849, 272.85, [35.59]],
            // 0.165 a line and 0.495 in all: fifty cents, and the two that are missing after 0.16 three times go to the first two lines.
            'three equal lines, whose missing cents go in line order' => [
                [[1.10, 1], [1.10, 1], [1.10, 1]], ['taxes' => ['VAT' => 15.0]], 3.795, 3.8, [0.17, 0.17, 0.16],
            ],
            // 7.70 and 0.77 of tax lose nothing to whole cents, so the one missing cent is the last line's although it is the smallest.
            'the missing cent goes to the line the cut took it from' => [
                [[5.0, 1], [2.0, 1], [0.70, 1], [0.05, 1]], ['taxes' => ['VAT' => 10.0]], 8.525, 8.53, [0.5, 0.2, 0.07, 0.01],
            ],
            // A half a float cannot hold: the sum is 21.314999999999998, and the grid the panels count on makes 21.31 of it.
            'a coupon that leaves half a cent' => [
                [[10.10, 1], [10.10, 1], [10.10, 1]], ['taxes' => ['VAT' => 5.0], 'coupon' => 10.0], 21.315, 21.32, [0.34, 0.34, 0.34],
            ],
            'a product discount, a coupon and a percentage, under two taxes' => [
                [[33.33, 3, 10.0], [12.49, 2]],
                ['taxes' => ['VAT' => 15.0, 'Municipality fee' => 5.0], 'coupon' => 7.77, 'percent' => 10.0],
                115.77708, 115.78, [15.11, 4.19],
            ],
            // 15.075 and 5.025 of one line's 20.10: rounded one by one its two rows would come to 20.11.
            'two taxes that each end in half a cent' => [
                [[100.50, 1]], ['taxes' => ['VAT' => 15.0, 'Municipality fee' => 5.0]], 120.6, 120.6, [20.1],
            ],
            // The app writes the 15% off with two decimals, 12.16 for 12.156, before it takes it off, and so asks for 79.21.
            'a percentage the app rounds before it adds up' => [
                [[81.04, 1]], ['taxes' => ['VAT' => 15.0], 'percent' => 15.0], 79.2166, 79.22, [10.33],
            ],
            'an amount off, and no tax' => [[[33.335, 3]], ['off' => 0.01], 99.995, 100.0, [0.0]],
            'a price that holds its tax already' => [[[33.335, 1]], ['taxes' => ['VAT' => 15.0], 'included' => true], 33.335, 33.34, [0.0]],
        ];
    }

    /** And what the till shows is what the customer pays: cash at that figure is neither refused nor written down as short, at any of the three. */
    #[DataProvider('carts')]
    public function test_one_cart_costs_the_checkouts_figure_at_every_till(
        array $lines,
        array $sale,
        float $unrounded,
        float $costs,
        array $lineTaxes,
    ): void {
        $this->countAsTheCheckout();
        $this->stockTheShelves(lines: $lines, sale: $sale);

        $this->assertSame($costs, WalletOrderDebit::forOrderAmount($unrounded)->amountInUsd(), 'the checkout');
        foreach (self::TILLS as $till) {
            $this->assertSame(
                ['order_amount' => $costs, 'init_order_amount' => $costs, 'paid_amount' => $costs, 'debit' => $costs],
                $this->sellFromTheWallet($till, lines: $lines, sale: $sale),
                "from the wallet at {$till}",
            );
            $this->assertTheTaxAddsUp(till: $till, lineTaxes: $lineTaxes);

            $this->sellAt($till, lines: $lines, sale: $sale, type: 'cash')->assertOk();
            $this->assertSame([$costs, $costs], [$this->orderFigure('order_amount'), $this->orderFigure('paid_amount')], "in cash at {$till}");
            $this->assertSame([$costs, 0.0], [$this->onTheReceipt('totalAmount'), $this->onTheReceipt('changeAmount')], "on the receipt of {$till}");
        }
    }

    /**
     * What a float loses depends on the order it adds up in: under this coupon the three lines come to 16.48 one way round and to 16.49 the other.
     * A cashier may key them in either, a panel's screen shows them as they were keyed and its sale takes them by product, and it is one cart.
     */
    public function test_the_order_the_goods_are_keyed_in_moves_no_cent(): void
    {
        $lines = [[198.94, 1], [271.05, 2], [214.66, 1]];
        $sale = ['taxes' => ['VAT' => 5.0], 'coupon' => 940.0];
        $this->countAsTheCheckout();
        $this->stockTheShelves(lines: $lines, sale: $sale);

        foreach ([$lines, array_reverse($lines, preserve_keys: true)] as $asKeyed) {
            foreach (self::TILLS as $till) {
                $this->assertSame(16.48, $this->sellFromTheWallet($till, lines: $asKeyed, sale: $sale)['order_amount'], "charged at {$till}");
            }
            foreach ([self::ADMIN_TILL, self::VENDOR_TILL] as $panel) {
                $this->assertSame(16.48, $this->shownBy($panel, lines: $asKeyed, sale: $sale), "on the screen of {$panel}");
            }
        }
    }

    /** With a rate the panels print the sale floored and the app prints it rounded. Each is what a customer was asked for, and pays for the sale. */
    #[DataProvider('cartsAtARate')]
    public function test_with_a_rate_every_till_charges_the_stored_figure(
        array $lines,
        array $sale,
        float $costs,
        float $atAPanel,
        float $inTheApp,
        array $lineTaxes,
    ): void {
        $this->countAsTheCheckout();
        $this->stockTheShelves(lines: $lines, sale: $sale);
        $this->showTheShopInRiyalsAtARate();

        foreach ([self::ADMIN_TILL => $atAPanel, self::VENDOR_TILL => $atAPanel, self::APP => $inTheApp] as $till => $shown) {
            $this->assertSame(
                ['order_amount' => $costs, 'init_order_amount' => $costs, 'paid_amount' => $costs, 'debit' => $costs],
                $this->sellFromTheWallet($till, lines: $lines, sale: $sale),
                "from the wallet at {$till}",
            );
            $this->assertTheTaxAddsUp(till: $till, lineTaxes: $lineTaxes);
            $this->assertSame($shown, $this->shownBy($till, lines: $lines, sale: $sale), "on the screen of {$till}");

            $this->sellAt($till, lines: $lines, sale: $sale, type: 'cash')->assertOk();
            $this->assertSame($costs, $this->orderFigure('order_amount'));
            $this->assertSame(max($costs, round($shown / 3.75, 9)), $this->orderFigure('paid_amount'), "in cash at {$till}");
        }
    }

    /**
     * The lines and what else the sale carries, what it costs, what a panel and the app show for it in riyals, and the tax of each line.
     *
     * @return array<string, array{0: list<array{0: float, 1: int}>, 1: array<string, mixed>, 2: float, 3: float, 4: float, 5: list<float>}>
     */
    public static function cartsAtARate(): array
    {
        return [
            'a price' => [[[10.01, 1]], [], 10.01, 37.53, 37.54, [0.0]],
            // A cashier types it in the money on the screen: 3.33 riyals are 0.888 of the stored unit, at each till. The sale is 427.425 riyals.
            'an amount off' => [[[100.0, 1]], ['taxes' => ['VAT' => 15.0], 'off' => 3.33], 113.98, 427.42, 427.42, [14.87]],
        ];
    }

    /**
     * What a shop chooses to PRINT decides no figure of a sale: the places are the checkout's, and its wallet debit takes two. A shop that prints
     * no decimals asks for 272 at a panel and for 273 in the app, and one that prints three asks for 272.849 in the app. Each pays for the sale.
     */
    #[DataProvider('decimalsAShopPrints')]
    public function test_the_places_are_the_checkouts_and_not_the_ones_the_shop_prints(
        int   $decimals,
        float $atAPanel,
        float $inTheApp,
        float $paidInTheApp,
    ): void {
        $this->countAsTheCheckout();
        $this->stockTheShelves(lines: [[237.26, 1]], sale: ['taxes' => ['VAT' => 15.0]]);
        $this->setTheShopsSetting('decimal_point_settings', $decimals);

        foreach ([self::ADMIN_TILL => $atAPanel, self::VENDOR_TILL => $atAPanel, self::APP => $inTheApp] as $till => $shown) {
            $this->assertSame($shown, $this->shownBy($till, lines: [[237.26, 1]]), "on the screen of {$till}");
            $this->sellAt($till, lines: [[237.26, 1]], type: 'cash')->assertOk();

            $this->assertSame(
                [272.85, $till === self::APP ? $paidInTheApp : 272.85],
                [$this->orderFigure('order_amount'), $this->orderFigure('paid_amount')],
                "in cash at {$till}",
            );
            $this->assertTheTaxAddsUp(till: $till, lineTaxes: [35.59]);
        }
    }

    /**
     * The decimals the shop prints, what a panel shows for 272.849, what the app shows, and what the app then records as paid.
     *
     * @return array<string, array{0: int, 1: float, 2: float, 3: float}>
     */
    public static function decimalsAShopPrints(): array
    {
        return ['none' => [0, 272.0, 273.0, 273.0], 'three' => [3, 272.85, 272.849, 272.85]];
    }

    /** What is handed over beyond the sale is still written as it was stated, so that the change can be read off the order. */
    #[DataProvider('tills')]
    public function test_cash_beyond_the_figure_shown_is_recorded_as_it_was_stated(string $till): void
    {
        $this->countAsTheCheckout();
        $this->stockTheShelves(lines: [[10.01, 1]]);
        $this->showTheShopInRiyalsAtARate();

        $this->sellAt($till, lines: [[10.01, 1]], type: 'cash', cash: 50.0)->assertOk();

        $this->assertSame([10.01, round(50 / 3.75, 9)], [$this->orderFigure('order_amount'), $this->orderFigure('paid_amount')]);
    }

    /**
     * Only the figure the till shows is forgiven what its printing cut off. A halala less is a halala short: the app's till refuses it, and a
     * panel, whose browser says both what its screen showed and what was handed over, writes it down as it was stated for somebody to see.
     */
    #[DataProvider('tills')]
    public function test_cash_a_halala_below_the_figure_shown_is_never_recorded_as_paid_in_full(string $till): void
    {
        $this->countAsTheCheckout();
        $this->stockTheShelves(lines: [[10.01, 1]]);
        $this->showTheShopInRiyalsAtARate();
        $short = round($this->shownBy($till, lines: [[10.01, 1]]) - 0.01, 2);

        if ($till === self::APP) {
            $this->sellAt($till, lines: [[10.01, 1]], type: 'cash', cash: $short)->assertForbidden();
            $this->assertSame(0, DB::table('orders')->count());

            return;
        }

        $this->placeSaleAtTill($till, amount: $short, extra: ['type' => 'cash', 'paid_amount' => $short])->assertOk();
        $this->assertSame([10.01, round($short / 3.75, 9)], [$this->orderFigure('order_amount'), $this->orderFigure('paid_amount')]);
    }

    /** A card pays the sale. What is typed beside it is the screen's rounding, and the app's till wrote that down. */
    #[DataProvider('tills')]
    public function test_a_card_records_the_sales_own_figure_as_paid(string $till): void
    {
        $this->countAsTheCheckout();
        $this->stockTheShelves(lines: [[10.01, 1]]);
        $this->showTheShopInRiyalsAtARate();

        $this->sellAt($till, lines: [[10.01, 1]], type: 'card')->assertOk();

        $this->assertSame([10.01, 10.01], [$this->orderFigure('order_amount'), $this->orderFigure('paid_amount')]);
    }

    /**
     * The balance is measured against the figure that is then taken, rounded and in the stored unit: a cent below it is refused before a sale
     * is begun, and a wallet that holds just that is emptied.
     */
    #[DataProvider('tills')]
    public function test_the_balance_is_measured_against_the_figure_that_is_taken(string $till): void
    {
        $this->countAsTheCheckout();
        $this->stockTheShelves(lines: [[237.26, 1]], sale: ['taxes' => ['VAT' => 15.0]]);
        $this->showTheShopInRiyalsAtARate();
        $sell = fn () => $this->sellAt($till, lines: [[237.26, 1]], type: 'wallet')->assertOk();

        DB::table('users')->where('id', self::CUSTOMER)->update(['wallet_balance' => 272.84]);
        $this->assertFalse($this->beginsASale($sell), 'the sale was begun before its balance was judged');
        $this->assertSame(272.84, $this->balance());

        DB::table('users')->where('id', self::CUSTOMER)->update(['wallet_balance' => 272.85]);
        $this->assertTrue($this->beginsASale($sell));
        $this->assertSame([1, 272.85, 0.0], [DB::table('orders')->count(), $this->takenFromTheWallet(), $this->balance()]);
    }

    /**
     * A tax the admin switched off is charged by neither the checkout nor the seller app's till. The panels asked for a product's taxes without
     * asking whether they are on, so there it was still charged, and under the shipped reading it still is.
     */
    #[DataProvider('taxTypesReadOffTheProduct')]
    public function test_a_tax_that_is_switched_off_is_charged_nowhere(string $taxType): void
    {
        $lines = [[100.0, 1]];
        $this->stockTheShelves(lines: $lines);
        $this->taxTheShelf(type: $taxType, rates: ['VAT' => 15.0, 'A tax of last year' => 5.0]);
        DB::table('taxes')->where('name', 'A tax of last year')->update(['is_active' => 0]);

        $charged = fn (): array => array_map(fn (string $till): float => $this->sellFromTheWallet($till, lines: $lines)['order_amount'], self::TILLS);

        $this->assertSame([120.0, 120.0, 115.0], $charged(), 'as shipped');
        $this->countAsTheCheckout();
        $this->assertSame([115.0, 115.0, 115.0], $charged(), 'as the checkout does');
    }

    /** @return array<string, array{0: string}> */
    public static function taxTypesReadOffTheProduct(): array
    {
        return ['by product' => ['product_wise'], 'by category' => ['category_wise']];
    }

    /** A posted percentage can take a cost as far below zero as a figure goes. The sale is refused before anything is shared out over its lines. */
    #[DataProvider('percentagesNobodyMeans')]
    public function test_a_discount_that_is_no_discount_is_refused_before_it_is_counted(string $percentage): void
    {
        $this->countAsTheCheckout();
        $this->stockTheShelves(lines: [[100.0, 1]]);
        $this->taxTheShelf(type: 'order_wise');

        $answer = $this->sellInTheApp(
            [$this->lineOf(self::FIRST_PRODUCT[self::APP])],
            ['payment_method' => 'cash', 'paid_amount' => 100, 'extra_discount' => $percentage, 'extra_discount_type' => 'percent'],
        );

        $this->assertRefusedOnTheScreen($answer, 'Amount can not be negative or zero');
    }

    /** @return array<string, array{0: string}> */
    public static function percentagesNobodyMeans(): array
    {
        return ['a little more than all of it' => ['101'], 'as much as a figure holds' => ['1e300'], 'more than a figure holds' => ['1e400']];
    }

    // ---- a storefront that trades in dinars -------------------------------------------------------------------------------

    /**
     * Goods priced at 10.015 dinars, which is a whole number of fils. The checkout debits a dinar order at two decimals until
     * `gcc.wallet.debit_in_the_markets_minor_unit` is on, and at three from then on, and the tills go with it.
     */
    #[DataProvider('dinarSales')]
    public function test_a_dinar_sale_is_counted_at_the_checkouts_places(bool $inItsOwnMinorUnit, float $costs): void
    {
        $this->countAsTheCheckout();
        $this->stockTheShelves(lines: [[10.015, 1]]);
        $this->sellTheShelfInKuwaitsOwnMoney();
        $this->theCustomerHoldsInTheWalletOf('KW', customerId: self::CUSTOMER, amount: 1000);
        config([WalletOrderDebit::MARKET_MINOR_UNIT_SWITCH => $inItsOwnMinorUnit]);

        $atTheCheckout = app(StorefrontCurrency::class)->within('KW', static fn (): float => WalletOrderDebit::forOrderAmount(10.015)->amountInUsd());
        $this->assertSame($costs, $atTheCheckout, 'the checkout');
        foreach (self::TILLS as $till) {
            $this->assertSame(
                ['order_amount' => $costs, 'init_order_amount' => $costs, 'paid_amount' => $costs, 'debit' => $costs],
                $this->sellFromTheWallet($till, lines: [[10.015, 1]]),
                "from the wallet at {$till}",
            );
            $this->assertSame('KWD', $this->lastOrder()->currency_code, 'the sale was not written in dinars, so this proves nothing about them');

            $this->sellAt($till, lines: [[10.015, 1]], type: 'cash')->assertOk();
            $this->assertSame([$costs, $costs], [$this->orderFigure('order_amount'), $this->orderFigure('paid_amount')], "in cash at {$till}");
        }
    }

    /** @return array<string, array{0: bool, 1: float}> */
    public static function dinarSales(): array
    {
        return ['the switch off, as it ships' => [false, 10.02], 'the switch on' => [true, 10.015]];
    }

    // ---- the three tills ------------------------------------------------------------------------------------------------

    private function countAsTheCheckout(): void
    {
        config([HowATillCountsASale::SETTING => HowATillCountsASale::AS_THE_CHECKOUT_DOES]);
    }

    /**
     * Puts one cart's goods on the shelf of each owner, with the taxes and the coupon the sale is made under.
     *
     * @param list<array{0: float, 1: int, 2?: float}> $lines
     * @param array<string, mixed> $sale
     */
    private function stockTheShelves(array $lines, array $sale = []): void
    {
        foreach ([self::ADMIN_TILL, self::VENDOR_TILL] as $till) {
            foreach ($lines as $index => $line) {
                $productId = self::FIRST_PRODUCT[$till] + $index;
                $this->shelfProduct(id: $productId, stock: 100, till: $till, price: $line[0]);
                DB::table('products')->where('id', $productId)->update(['discount' => $line[2] ?? 0, 'discount_type' => 'percent']);
            }
        }
        if (isset($sale['taxes'])) {
            $this->taxTheShelf(type: 'order_wise', rates: $sale['taxes'], included: $sale['included'] ?? false);
        }
        if (isset($sale['coupon'])) {
            $this->makeTheShopsCoupon(['discount' => $sale['coupon']]);
            $this->makeTheShopsCoupon([
                'code' => self::PLATFORMS_COUPON, 'added_by' => 'admin', 'coupon_bearer' => 'inhouse', 'seller_id' => null,
                'discount' => $sale['coupon'],
            ]);
        }
    }

    /** Sells one cart at one till: with the cash its screen asks for, unless the customer hands over something else. */
    private function sellAt(string $till, array $lines, array $sale = [], string $type = 'wallet', ?float $cash = null): TestResponse
    {
        $shown = $this->shownBy($till, lines: $lines, sale: $sale);
        if ($till === self::APP) {
            return $this->sellInTheApp(
                $this->theAppsCart($lines),
                ['payment_method' => $type, 'paid_amount' => $cash ?? $shown] + $this->theAppsDiscounts($sale),
            );
        }

        return $this->placeSaleAtTill($till, amount: $shown, extra: ['type' => $type, 'paid_amount' => $cash ?? $shown]);
    }

    /** The total a till shows for this cart: the figure its screen posts, or the one the app adds up from the server's quote. */
    private function shownBy(string $till, array $lines, array $sale = []): float
    {
        if ($till === self::APP) {
            return $this->quotedByTheApp($this->theAppsCart($lines), $this->theAppsDiscounts($sale))['total'];
        }

        $linesOfTheTill = [];
        foreach ($lines as $index => $line) {
            $linesOfTheTill[self::FIRST_PRODUCT[$till] + $index] = ['quantity' => $line[1], 'price' => $line[0]];
        }
        $this->givenCartAtTill($till, $linesOfTheTill, customerId: self::CUSTOMER);
        $this->takeOffAtThePanel($till, sale: $sale);
        $screen = (string) $this->actingAtTill($till)
            ->post("/{$till}/pos/quantity-update", ['key' => self::FIRST_PRODUCT[$till], 'quantity' => 0, 'quantity_in_stock' => 10])->json('view');
        $this->assertSame($this->fieldNamed('amount', $screen), $this->fieldNamed('paid_amount', $screen), 'the total and the amount asked for');

        return $this->fieldNamed('amount', $screen);
    }

    /** What a cashier takes off a counter, typed where each panel has it typed: the code of a coupon first, and then an extra discount. */
    private function takeOffAtThePanel(string $panel, array $sale): void
    {
        if (isset($sale['coupon'])) {
            $code = $panel === self::ADMIN_TILL ? self::PLATFORMS_COUPON : self::COUPON;
            $this->actingAtTill($panel)->post("/{$panel}/pos/coupon-discount", ['coupon_code' => $code])->assertJsonPath('coupon', 'success');
        }
        [$figure, $type] = $this->extraDiscountOf($sale);
        if ($figure !== null) {
            $this->actingAtTill($panel)->post("/{$panel}/pos/update-discount", ['type' => $type, 'discount' => $figure])
                ->assertJsonPath('extraDiscount', 'success');
        }
    }

    private function fieldNamed(string $name, string $screen): float
    {
        $this->assertSame(1, preg_match('/<input[^>]*\bname="' . $name . '"[^>]*>/', $screen, $field), "the screen has no field named {$name}");
        $this->assertSame(1, preg_match('/\bvalue="([^"]*)"/', $field[0], $value));

        return (float) $value[1];
    }

    /** @return list<array<string, mixed>> */
    private function theAppsCart(array $lines): array
    {
        return array_map(
            fn (array $line, int $index): array => $this->lineOf(self::FIRST_PRODUCT[self::APP] + $index, quantity: $line[1]),
            $lines,
            array_keys($lines),
        );
    }

    /** @return array<string, mixed> */
    private function theAppsDiscounts(array $sale): array
    {
        $coupon = isset($sale['coupon']) ? ['coupon_code' => self::COUPON, 'coupon_discount_amount' => $sale['coupon']] : [];
        [$figure, $type] = $this->extraDiscountOf($sale);

        return $coupon + array_filter(['extra_discount' => $figure, 'extra_discount_type' => $type]);
    }

    /** @return array{0: float|null, 1: string|null} the figure of a sale's extra discount and whether it is a percentage or an amount */
    private function extraDiscountOf(array $sale): array
    {
        return match (true) {
            isset($sale['percent']) => [$sale['percent'], 'percent'],
            isset($sale['off']) => [$sale['off'], 'amount'],
            default => [null, null],
        };
    }

    /** @return array{order_amount: float, init_order_amount: float, paid_amount: float, debit: float} the four figures of a wallet sale */
    private function sellFromTheWallet(string $till, array $lines, array $sale = []): array
    {
        DB::table('wallet_transactions')->delete();
        $this->sellAt($till, lines: $lines, sale: $sale)->assertOk();

        return [
            'order_amount' => $this->orderFigure('order_amount'),
            'init_order_amount' => $this->orderFigure('init_order_amount'),
            'paid_amount' => $this->orderFigure('paid_amount'),
            'debit' => $this->takenFromTheWallet(),
        ];
    }

    /** @param list<float> $lineTaxes */
    private function assertTheTaxAddsUp(string $till, array $lineTaxes): void
    {
        $this->assertSame($lineTaxes, $this->linesOfTheLastOrder('tax'), "the tax of each line at {$till}");
        $this->assertSame(round(array_sum($lineTaxes), 9), $this->orderFigure('total_tax_amount'), "the order's tax at {$till}");

        $rows = $this->taxRowsOfTheLastOrder();
        $inWholeCents = array_map(static fn (float $row): float => round($row, 2), $rows);
        $this->assertSame($inWholeCents, $rows, "a tax row at {$till} is not a whole number of cents");
        if ($rows !== []) {
            $this->assertSame(round(array_sum($lineTaxes), 9), round(array_sum($rows), 9), "the tax rows at {$till}");
        }
    }

    /** One row of the summary that the receipt, the invoice, the order page and the order's e-mail all print the last order from. */
    private function onTheReceipt(string $row): float
    {
        return round((float) OrderManager::getOrderTotalPriceSummary(order: Order::with('details')->latest('id')->first())[$row], 9);
    }

    private function orderFigure(string $column): float
    {
        return round((float) $this->lastOrder()->{$column}, 9);
    }

    private function balance(): float
    {
        return round((float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'), 9);
    }
}
