<?php

namespace Tests\Feature\Pos;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * d:146 at the three tills: "KWD, BHD and OMR amounts keep three decimals through order, wallet and commission", for a sale made over the counter.
 * The order placed by a customer, its commission and the wallet are {@see \Tests\Feature\Marketplace\ThreeDecimalsThroughOrderCommissionAndWalletTest}.
 *
 * With `gcc.storefronts.sale_gate.needs_the_decimals_its_currency_uses` on (owner's decision 3.18; it ships off) a market whose money has three
 * decimals does not sell while the platform shows two, and the tills ask the same gate as the checkout (`gcc.storefronts.sale_gate.at_the_till`).
 * A refusal leaves everything where it was. Once the platform shows three, the same cart is sold and nothing of its price is lost: in cash, from
 * the customer's wallet, and with an amount taken off it by the cashier.
 *
 * Three units at 10.234 and not one, so that the figure of the sale, 30.702, is worked out by the till and is not the price that was typed. The
 * platform beside the storefront keeps dollars and shows riyals, so a till that counted the sale in the platform's money would say another figure.
 *
 * And with a tax: 12.5 % of three units at 10.232 is 3.837, a whole number of fils, so every till has one figure to say for it. The figure the cashier
 * reads off the screen is the one that is ordered, taxed, paid and taken from the wallet, whether the storefront charges a tax of its own, or none.
 * `gcc.pos.how_a_till_counts_a_sale` is as it ships.
 */
class ASaleOfThreeDecimalsAtTheTillTest extends SellerAppTillTestCase
{
    private const APP = 'the seller app';

    private const NEEDS_THE_DECIMALS = 'gcc.storefronts.sale_gate.needs_the_decimals_its_currency_uses';

    private const STOCK = 100;

    private const UNITS = 3;

    /** @return array<string, array{string}> */
    public static function tills(): array
    {
        return ['the admin panel' => [self::ADMIN_TILL], 'the vendor panel' => [self::VENDOR_TILL], 'the seller app' => [self::APP]];
    }

    /** @return array<string, array{string}> */
    public static function panels(): array
    {
        return array_diff_key(self::tills(), ['the seller app' => true]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function everyTillOfEveryMarketOfThreeDecimals(): iterable
    {
        foreach (self::tills() as $name => [$till]) {
            foreach (array_keys(self::MONEY_OF_THREE_DECIMALS) as $country) {
                yield "{$name}, {$country}" => [$till, $country];
            }
        }
    }

    /** A money no register and no standard defines is written with the number the platform was given, and one that is too short would lose a coin. */
    #[DataProvider('tills')]
    public function test_a_till_refuses_a_money_nothing_defines_while_the_platform_writes_it_too_short(string $till): void
    {
        $this->putOnTheShelfOf($till, price: 10.2);
        $this->sellTheShelfInTheOwnMoneyOf('KW');
        config(['gcc.storefronts.countries.KW.currency' => 'LVK', self::NEEDS_THE_DECIMALS => true]);
        DB::table('currencies')->where('code', 'KWD')->update(['code' => 'LVK']);
        $this->setTheShopsSetting('decimal_point_settings', 1);

        $this->assertRefusedAt($till, $this->sellAt($till, price: 10.2, shown: 30.6));
    }

    #[DataProvider('everyTillOfEveryMarketOfThreeDecimals')]
    public function test_a_till_sells_in_a_money_of_three_decimals_whatever_number_the_platform_was_given(string $till, string $country): void
    {
        $this->putOnTheShelfOf($till, price: 10.234);
        $this->sellTheShelfInTheOwnMoneyOf($country);
        $this->theCustomerHoldsInTheWalletOf($country, customerId: self::CUSTOMER, amount: 1000);
        config([self::NEEDS_THE_DECIMALS => true]);

        foreach (['cash', 'wallet'] as $paidWith) {
            $this->sellAt($till, price: 10.234, shown: 30.702, paidWith: $paidWith)->assertOk();
            $this->assertSame(
                ['order' => 30.702, 'as first written' => 30.702, 'paid' => 30.702, 'a unit of its line' => 10.234, 'taken off' => 0.0],
                $this->whatTheSaleSays(),
                $paidWith,
            );
            $order = $this->lastOrder();
            $this->assertSame([self::MONEY_OF_THREE_DECIMALS[$country]['code'], $country], [$order->currency_code, $order->storefront_country]);
        }

        $this->assertSame([30.702, 969.298], $this->whatLeftTheWalletAndWhatStayed(), 'of the 1000 the customer had');
    }

    /**
     * The customer holds 1000 of which 40 are dinars in Kuwait. A sale of dinars is paid from those: the first leaves 9.298, which the next is short of,
     * whatever they hold in riyals. And before Kuwait has a wallet of its own nothing is paid there from the platform's money.
     */
    #[DataProvider('tills')]
    public function test_a_sale_of_dinars_is_paid_from_the_wallet_of_kuwait_and_no_other(string $till): void
    {
        $this->putOnTheShelfOf($till, price: 10.234);
        $this->sellTheShelfInTheOwnMoneyOf('KW');
        $this->setTheShopsSetting('decimal_point_settings', 3);
        $heldInKuwait = static fn (): float => round((float) DB::table('customer_market_wallet_accounts')->where('market', 'KW')->value('balance'), 9);

        $this->sellAt($till, price: 10.234, shown: 30.702, paidWith: 'wallet');
        $this->assertSame([0, 0], [DB::table('orders')->count(), DB::table('wallet_transactions')->count()], 'the riyals bought dinars');

        $this->theCustomerHoldsInTheWalletOf('KW', customerId: self::CUSTOMER, amount: 40);
        $this->sellAt($till, price: 10.234, shown: 30.702, paidWith: 'wallet')->assertOk();
        $this->assertSame([1, 9.298], [DB::table('orders')->count(), $heldInKuwait()]);

        $this->sellAt($till, price: 10.234, shown: 30.702, paidWith: 'wallet');
        $this->assertSame([1, 9.298], [DB::table('orders')->count(), $heldInKuwait()], 'the riyals made up the difference');
    }

    /** The screen stops a cashier before the sale does, so the figure it compares is the wallet of the country the goods are sold in. */
    #[DataProvider('panels')]
    public function test_the_screen_of_a_till_has_the_wallet_of_the_goods_country(string $till): void
    {
        $this->putOnTheShelfOf($till, price: 10.234);
        $this->sellTheShelfInTheOwnMoneyOf('KW');
        $this->setTheShopsSetting('decimal_point_settings', 3);

        $this->assertSame([null, false], $this->theWalletOnTheScreenOf($till), 'Kuwait keeps no wallet, so the screen offers none');

        $this->theCustomerHoldsInTheWalletOf('KW', customerId: self::CUSTOMER, amount: 40.125);
        $this->assertSame([40.125, true], $this->theWalletOnTheScreenOf($till));
    }

    /** @return array{float|null, bool} what the script compares the sale with, and whether paying from the wallet is offered */
    private function theWalletOnTheScreenOf(string $till): array
    {
        $this->givenCartAtTill($till, [self::PRODUCT => ['quantity' => 1, 'price' => 10.234]], customerId: self::CUSTOMER);
        $screen = $this->actingAtTill($till)->post(($till === self::ADMIN_TILL ? '/admin' : '/vendor') . '/pos/change-customer', ['user_id' => self::CUSTOMER])->assertOk()->json('cart_view');
        preg_match('/customer-wallet-balance"\s+value="([^"]*)"/', $screen, $held);

        return [isset($held[1]) ? (float) $held[1] : null, str_contains($screen, 'value="wallet"')];
    }

    #[DataProvider('panels')]
    public function test_the_window_of_a_product_writes_its_prices_in_the_money_of_its_own_market(string $till): void
    {
        $this->putOnTheShelfOf($till, price: 10.234);
        $this->sellTheShelfInTheOwnMoneyOf('KW');

        $window = $this->actingAtTill($till)->postJson("/{$till}/pos/get-variant-price", ['id' => self::PRODUCT, 'quantity' => 1])->assertOk();

        $ofItsMarket = productMoney(product: DB::table('products')->first(), amount: 10.234);
        $this->assertStringContainsString('10.234', $ofItsMarket);
        $this->assertSame([$ofItsMarket, $ofItsMarket, $ofItsMarket], array_map($window->json(...), ['price', 'total_unit_price', 'discounted_unit_price']));
    }

    /** The cashier types it in the money on the screen, which is the storefront's. */
    #[DataProvider('everyTillOfEveryMarketOfThreeDecimals')]
    public function test_an_amount_the_cashier_takes_off_keeps_its_third_decimal(string $till, string $country): void
    {
        $this->putOnTheShelfOf($till, price: 10.234);
        $this->sellTheShelfInTheOwnMoneyOf($country);
        $this->setTheShopsSetting('decimal_point_settings', 3);

        $this->sellAt($till, price: 10.234, shown: 29.591, takenOff: 1.111)->assertOk();

        $this->assertSame(
            ['order' => 29.591, 'as first written' => 29.591, 'paid' => 29.591, 'a unit of its line' => 10.234, 'taken off' => 1.111],
            $this->whatTheSaleSays(),
        );
    }

    /** @return iterable<string, array{string, string, float|null}> a till, a market and the rate of the tax of its own, or null where it charges none */
    public static function everyTillAndTheTaxOfItsMarket(): iterable
    {
        foreach (self::everyTillOfEveryMarketOfThreeDecimals() as $name => [$till, $country]) {
            yield "{$name}, which charges none of its own" => [$till, $country, null];
        }
        foreach (self::tills() as $name => [$till]) {
            yield "{$name}, KW, which charges its own" => [$till, 'KW', 5.0];
        }
    }

    /**
     * The three tills tax what they sell by the platform's setup, whatever market the goods are of, and this class does not say whether they should.
     * It says that there is one tax: what the screen adds is what the order, its line and its tax row state and what the customer pays.
     */
    #[DataProvider('everyTillAndTheTaxOfItsMarket')]
    public function test_the_tax_on_the_screen_is_the_tax_of_the_sale_to_its_third_decimal(string $till, string $country, ?float $ownRate): void
    {
        $this->putOnTheShelfOf($till, price: 10.232);
        $this->sellTheShelfInTheOwnMoneyOf($country);
        $this->theCustomerHoldsInTheWalletOf($country, customerId: self::CUSTOMER, amount: 1000);
        $this->setTheShopsSetting('decimal_point_settings', 3);
        $this->taxTheShelf(type: 'order_wise', rates: ['VAT' => 12.5]);
        if ($ownRate !== null) {
            $this->giveTheStorefrontATaxOfItsOwn($country, rate: $ownRate);
        }

        $this->assertSame(['total' => 34.533, 'tax' => 3.837], $this->whatTheScreenSays($till, price: 10.232));

        foreach (['cash', 'wallet'] as $paidWith) {
            $this->sellAt($till, price: 10.232, shown: 34.533, paidWith: $paidWith)->assertOk();
            $this->assertSame(
                ['order' => 34.533, 'paid' => 34.533, 'its tax' => 3.837, 'the tax of its line' => [3.837], 'its tax rows' => [3.837]],
                $this->whatTheSaleSaysOfItsTax(),
                $paidWith,
            );
        }

        $this->assertSame([34.533, 965.467], $this->whatLeftTheWalletAndWhatStayed());
    }

    /** Of a tax that is not a whole number of fils, 3.83775, the panel shows what the order states, 3.837, and not the nearest fils. */
    #[DataProvider('panels')]
    public function test_a_tax_with_a_fraction_of_a_fils_is_cut_on_the_screen_where_the_sale_cuts_it(string $till): void
    {
        $this->putOnTheShelfOf($till, price: 10.234);
        $this->sellTheShelfInTheOwnMoneyOf('KW');
        $this->setTheShopsSetting('decimal_point_settings', 3);
        $this->taxTheShelf(type: 'order_wise', rates: ['VAT' => 12.5]);

        $this->assertSame(['total' => 34.539, 'tax' => 3.837], $this->whatTheScreenSays($till, price: 10.234));
        $this->sellAt($till, price: 10.234, shown: 34.539)->assertOk();

        $sale = $this->whatTheSaleSaysOfItsTax();
        $this->assertSame([34.539, 3.837], [$sale['order'], $sale['its tax']]);
    }

    /** A storefront whose money is the platform's is sold in riyals at the platform's rate, and is charged the tax its screen adds all the same. */
    #[DataProvider('tills')]
    public function test_a_storefront_that_sells_in_the_platforms_money_is_charged_the_tax_on_its_screen(string $till): void
    {
        $this->putOnTheShelfOf($till, price: 10.24);
        $this->sellTheShelfInTheOwnMoneyOf('KW');
        config(['gcc.storefronts.currency.enabled' => false]);
        $this->taxTheShelf(type: 'order_wise', rates: ['VAT' => 12.5]);

        $this->assertSame(['total' => 129.6, 'tax' => 14.4], $this->whatTheScreenSays($till, price: 10.24), 'at 3.75 riyals');
        $this->sellAt($till, price: 10.24, shown: 129.6, paidWith: 'wallet')->assertOk();

        $sale = $this->whatTheSaleSaysOfItsTax();
        $this->assertSame([34.56, [3.84], [3.84]], [$sale['order'], $sale['the tax of its line'], $sale['its tax rows']]);
        $this->assertSame([34.56, 965.44], $this->whatLeftTheWalletAndWhatStayed());
    }

    /** The riyal has two decimals and the platform shows two: a Saudi till sells the figure it always did, with that switch as it ships and on. */
    #[DataProvider('tills')]
    public function test_a_saudi_till_sells_what_it_always_sold(string $till): void
    {
        $this->putOnTheShelfOf($till, price: 100.25);

        foreach ([config(self::NEEDS_THE_DECIMALS), true] as $needsTheDecimals) {
            config([self::NEEDS_THE_DECIMALS => $needsTheDecimals]);
            $this->sellAt($till, price: 100.25, shown: 300.75)->assertOk();

            $this->assertSame(
                ['order' => 300.75, 'as first written' => 300.75, 'paid' => 300.75, 'a unit of its line' => 100.25, 'taken off' => 0.0],
                $this->whatTheSaleSays(),
            );
        }

        $this->assertSame(2, DB::table('orders')->count());
    }

    private function putOnTheShelfOf(string $till, float $price): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: self::STOCK, till: $till === self::APP ? self::VENDOR_TILL : $till, price: $price);
    }

    /** Three units sold to the customer, who hands over the figure on the screen or has it taken from their wallet. */
    private function sellAt(string $till, float $price, float $shown, string $paidWith = 'cash', float $takenOff = 0): TestResponse
    {
        if ($till === self::APP) {
            return $this->sellInTheApp(
                [$this->lineOf(self::PRODUCT, quantity: self::UNITS)],
                ['payment_method' => $paidWith, 'paid_amount' => $shown, 'extra_discount' => $takenOff],
            );
        }

        $this->givenCartAtTill($till, [self::PRODUCT => ['quantity' => self::UNITS, 'price' => $price]], customerId: self::CUSTOMER);
        if ($takenOff > 0) {
            $this->actingAtTill($till)->post("/{$till}/pos/update-discount", ['type' => 'amount', 'discount' => $takenOff])->assertJsonPath('extraDiscount', 'success');
        }

        return $this->placeSaleAtTill($till, amount: $shown, extra: ['type' => $paidWith]);
    }

    /**
     * The total a cashier reads for the three units, and the tax inside it: off the panel's own cart, as its page prints it, and for the app off the
     * quote it draws its cart from.
     *
     * @return array{total: float, tax: float}
     */
    private function whatTheScreenSays(string $till, float $price): array
    {
        if ($till === self::APP) {
            $quote = $this->quotedByTheApp([$this->lineOf(self::PRODUCT, quantity: self::UNITS)]);

            return ['total' => $quote['total'], 'tax' => round((float) cartAmount(cart: DB::table('products')->first(), amount: $quote['tax']), 9)];
        }

        $this->givenCartAtTill($till, [self::PRODUCT => ['quantity' => self::UNITS, 'price' => $price]], customerId: self::CUSTOMER);
        $cart = new DOMDocument();
        $cart->loadHTML(
            '<?xml encoding="utf-8"?>' . $this->actingAtTill($till)->post("/{$till}/pos/update-discount", ['type' => 'amount', 'discount' => 0])->json('view'),
            LIBXML_NOERROR,
        );
        $find = new DOMXPath($cart);

        return [
            'total' => (float) $find->evaluate('string(//input[@name="amount"]/@value)'),
            'tax' => (float) filter_var(
                $find->evaluate('string(//dt[contains(., "' . translate('VAT/TAX') . '")]/following-sibling::dd)'),
                FILTER_SANITIZE_NUMBER_FLOAT,
                FILTER_FLAG_ALLOW_FRACTION,
            ),
        ];
    }

    /** @return array<string, float|list<float>> */
    private function whatTheSaleSaysOfItsTax(): array
    {
        $order = $this->lastOrder();

        return [
            'order' => round((float) $order->order_amount, 9),
            'paid' => round((float) $order->paid_amount, 9),
            'its tax' => round((float) $order->total_tax_amount, 9),
            'the tax of its line' => $this->linesOfTheLastOrder('tax'),
            'its tax rows' => $this->taxRowsOfTheLastOrder(),
        ];
    }

    /** @return array{float, float} */
    private function whatLeftTheWalletAndWhatStayed(): array
    {
        return [$this->takenFromTheWallet(), round((float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'), 9)];
    }

    /** The app is told in a field it reads and a panel's page in a message it shows; neither leaves anything of the sale behind. */
    private function assertRefusedAt(string $till, TestResponse $answer): void
    {
        if ($till === self::APP) {
            $answer->assertStatus(422)->assertJsonPath('code', 'storefront_not_sellable');
        } else {
            $this->assertSame(['error'], $this->toastTypes());
        }

        $this->assertNothingWasSold(stock: self::STOCK);
    }

    /** @return array<string, float> */
    private function whatTheSaleSays(): array
    {
        $order = $this->lastOrder();
        [$unitPrice] = $this->linesOfTheLastOrder('price');

        return array_map(
            static fn (mixed $amount): float => round((float) $amount, 9),
            [
                'order' => $order->order_amount, 'as first written' => $order->init_order_amount, 'paid' => $order->paid_amount,
                'a unit of its line' => $unitPrice, 'taken off' => $order->extra_discount,
            ],
        );
    }
}
