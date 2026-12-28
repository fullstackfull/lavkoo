<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsReportScreenSales;
use Tests\Support\BuildsWhatACustomerSaidAndHolds;

/**
 * The screens of the two panels where one row, or one page, is one sale: a settlement, an expense, a claim, a refund, a delivery, an order of a
 * customer or of a vendor. Each of them printed that sale in the panel's own currency, so 39.608 dinars read 148.53SAR on the page and 39.608KD in
 * the file downloaded from it, and a person decided a refund by reading riyals nobody had paid.
 *
 * This is no total and no decision: a sale records its currency, and the cell reads it. The SAME sale is therefore made twice here, once in Kuwait
 * and once with nothing recorded, and every screen is read off the page its real route serves. The Kuwaiti one prints the figures as they are stored,
 * in dinars and at three decimals; the other goes on printing them at the operator's riyal, which is 3.75 of the unit they are held in.
 *
 * What the cells of these documents are called at source is counted in {@see \Tests\Feature\Storefront\OrderCurrencyOnEverySurfaceTest}.
 */
class ARowOfOneSalePrintsTheMoneyItWasSoldInTest extends ApiAddressTestCase
{
    use BuildsReportScreenSales;
    use BuildsWhatACustomerSaidAndHolds;

    /** The sale that records no currency, and the claim made on it. */
    private const PLATFORMS = 101;

    /** The same sale and the same claim, of the storefront that sells in dinars. */
    private const KUWAITS = 102;

    private const COURIER = 1;

    /**
     * One settlement, column by column: the goods, their discount, the coupon, the referral's discount, what is left, the tax, the delivery, the
     * order, the courier's charge, what the platform gave of it, what the vendor gave of it, the commission and what the vendor keeps.
     */
    private const SETTLED_IN_DINARS = [
        '40.008KD', '1.600KD', '2.400KD', '0.400KD', '38.008KD', '0.800KD', '3.200KD', '39.608KD',
        '1.200KD', '0.400KD', '2.400KD', '2.000KD', '36.408KD',
    ];

    private const SETTLED_IN_RIYALS = [
        '150.03SAR', '6.00SAR', '9.00SAR', '1.50SAR', '142.53SAR', '3.00SAR', '12.00SAR', '148.53SAR',
        '4.50SAR', '1.50SAR', '9.00SAR', '7.50SAR', '136.53SAR',
    ];

    /** The same sale as an order: its total, three discounts, delivery, tax, the commission its own row holds, which is none, and the courier. */
    private const ORDERED_IN_DINARS = ['39.608KD', '1.600KD', '2.400KD', '0.400KD', '3.200KD', '0.800KD', '0.000KD', '1.200KD'];

    private const ORDERED_IN_RIYALS = ['148.53SAR', '6.00SAR', '9.00SAR', '1.50SAR', '12.00SAR', '3.00SAR', '0.00SAR', '4.50SAR'];

    /** What was due and what was given back when an order was edited, two columns of the platform's tables: neither sale was. */
    private const NO_EDIT_IN_DINARS = ['0.000KD', '0.000KD'];

    private const NO_EDIT_IN_RIYALS = ['0.00SAR', '0.00SAR'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        $this->buildWhatACustomerSaidAndHolds();
        $this->givenTheCourierWalletTable();
        DB::table('delivery_men')->insert(['id' => self::COURIER, 'seller_id' => self::FIRST_VENDOR, 'f_name' => 'Courier', 'is_active' => 1]);

        $this->sellAndClaim(orderId: self::PLATFORMS, money: self::NOTHING_RECORDED);
        $this->sellAndClaim(orderId: self::KUWAITS, money: self::DINARS);
    }

    /** The lists that hold both sales, whose panel each is on, and every amount its table prints. */
    public static function lists(): array
    {
        return [
            'the settlements a vendor reads' => ['vendor', 'transaction/order-list', [...self::SETTLED_IN_DINARS, ...self::SETTLED_IN_RIYALS]],
            'the settlements the platform reads' => ['admin', 'transaction/order-transaction-list', [
                ...self::SETTLED_IN_DINARS, ...self::NO_EDIT_IN_DINARS, '1.600KD', ...self::SETTLED_IN_RIYALS, ...self::NO_EDIT_IN_RIYALS, '6.00SAR',
            ]],
            'the orders the platform reports on' => ['admin', 'report/order', [
                ...self::ORDERED_IN_DINARS, ...self::NO_EDIT_IN_DINARS, ...self::ORDERED_IN_RIYALS, ...self::NO_EDIT_IN_RIYALS,
            ]],
            'the orders a vendor reports on' => ['vendor', 'report/order-report', [...self::ORDERED_IN_DINARS, ...self::ORDERED_IN_RIYALS]],
            "one vendor's settlements, as the platform reads them" => ['admin', 'vendors/view/1/transaction', [
                '39.608KD', '39.608KD', '2.000KD', '0.000KD', '0.800KD', '148.53SAR', '148.53SAR', '7.50SAR', '0.00SAR', '3.00SAR',
            ]],
            'the expenses a vendor reads' => ['vendor', 'transaction/expense-list', ['2.400KD', '9.00SAR']],
            'the claims the platform decides' => ['admin', 'refund-section/refund/list/pending', ['35.600KD', '133.50SAR']],
            'the claims a vendor decides' => ['vendor', 'refund/index/pending', ['35.600KD', '133.50SAR']],
            'the refunds that were paid' => ['admin', 'report/transaction/refund-transaction-list', ['35.600KD', '133.50SAR']],
            'the orders of a customer' => ['admin', 'customer/view/{buyer}', ['39.608KD', '148.53SAR']],
            'the orders of a vendor' => ['admin', 'vendors/view/1/order', ['39.608KD', '148.53SAR']],
            "a vendor's courier, delivery by delivery" => ['vendor', 'delivery-man/wallet/earning/1', ['1.200KD', '4.50SAR']],
        ];
    }

    #[DataProvider('lists')]
    public function test_each_row_is_printed_in_the_money_of_its_own_sale(string $panel, string $list, array $amounts): void
    {
        $this->openThePanel(of: $panel);

        $this->assertEqualsCanonicalizing($amounts, $this->printedInTheTableOf("/{$panel}/{$list}"));

        $this->printABlockPerCurrency();
        $this->assertEqualsCanonicalizing($amounts, $this->printedInTheTableOf("/{$panel}/{$list}"), 'how a TOTAL is printed is no matter of a row');
    }

    /** A coupon the platform gave, and what it gave for a referral, are its own expense on a vendor's sale. */
    public function test_an_expense_of_the_platform_is_printed_in_the_money_of_the_sale_it_was_borne_on(): void
    {
        DB::table('orders')->update(['coupon_discount_bearer' => 'inhouse']);
        $this->openThePanel(of: 'admin');

        $this->assertEqualsCanonicalizing(['2.800KD', '10.50SAR'], $this->printedInTheTableOf('/admin/transaction/expense-transaction-list'));
    }

    /** The platform's own couriers are the only ones its earning statement lists. */
    public function test_a_courier_of_the_platform_is_shown_each_charge_in_the_money_of_the_order_delivered(): void
    {
        DB::table('delivery_men')->update(['seller_id' => 0]);
        $this->openThePanel(of: 'admin');

        $charges = $this->printedInTheTableOf('/admin/delivery-man/order-wise-earning/' . self::COURIER);

        $this->assertEqualsCanonicalizing(['1.200KD', '4.50SAR'], $charges);
    }

    /**
     * The page a claim is decided on, in both panels: the goods, their discount, the coupon, the referral's discount, the tax, what is left, and what
     * the buyer would be given. Both pages open with the sum the claim holds, read the rest as a receipt, and name that sum again in the window that
     * answers, the platform's in two of them; the two panels work the sixth figure out differently, which is older than this.
     */
    public function test_a_claim_is_decided_on_the_figures_the_buyer_paid(): void
    {
        $figures = [
            self::KUWAITS => ['40.008KD', '1.600KD', '2.400KD', '0.400KD', '0.800KD', '39.208KD', '36.408KD'],
            self::PLATFORMS => ['150.03SAR', '6.00SAR', '9.00SAR', '1.50SAR', '3.00SAR', '147.03SAR', '136.53SAR'],
        ];

        foreach ($figures as $sale => $paid) {
            [$goods, $discount, $coupon, $referral, $tax, $left, $back] = $paid;
            $claimed = $sale === self::KUWAITS ? '35.600KD' : '133.50SAR';

            $this->openThePanel(of: 'vendor');
            $this->assertSame(
                [$claimed, $goods, $discount, $tax, $left, $coupon, $referral, $back, $claimed],
                $this->amountsIn($this->servedAt('/vendor/refund/details/' . $sale)),
            );

            $this->openThePanel(of: 'admin');
            $this->assertSame(
                [$claimed, $goods, $discount, $tax, $left, $coupon, $referral, $back, $claimed, $claimed],
                $this->amountsIn($this->servedAt('/admin/refund-section/refund/details/' . $sale)),
            );
        }
    }

    /**
     * What was paid is the line's figure and what is claimed is the claim's, and each has a record of its own. The downloaded lists read them so, and
     * a screen that read one record for both would name a currency for money it never held.
     */
    public function test_the_sale_is_read_from_the_line_and_the_claim_from_the_claim(): void
    {
        DB::table('refund_requests')->where('id', self::KUWAITS)->update(['currency_code' => 'AED']);

        foreach (['admin' => 'refund-section/refund', 'vendor' => 'refund'] as $panel => $refunds) {
            $this->openThePanel(of: $panel);

            $decidedOn = $this->amountsIn($this->servedAt("/{$panel}/{$refunds}/details/" . self::KUWAITS));
            $this->assertContains('36.40AED', $decidedOn, "{$panel}: the amount to give back is the claim's");
            $this->assertCount(6, preg_grep('/KD$/', $decidedOn), "{$panel}: the six figures of the sale are the line's");

            $claims = $panel === 'admin' ? "/admin/{$refunds}/list/pending" : "/vendor/{$refunds}/index/pending";
            $this->assertEqualsCanonicalizing(['35.60AED', '133.50SAR'], $this->printedInTheTableOf($claims));
        }
    }

    /**
     * Forty of the goods and 0.008, 1.6 off them and 2.4 by a coupon of the vendor's, 0.4 off for a referral, 0.8 of tax and 3.2 of delivery: 39.608.
     * The courier's charge is 1.2 of it and the commission 2, and 35.6 is claimed back and was given back.
     *
     * @param array{currency_code: ?string, currency_rate: float|int|null} $money
     */
    private function sellAndClaim(int $orderId, array $money): void
    {
        $this->sell($orderId, 39.608, $money, [
            'discount_amount' => 2.4, 'discount_type' => 'coupon_discount', 'coupon_code' => 'SHOP', 'coupon_discount_bearer' => 'seller',
            'refer_and_earn_discount' => 0.4, 'shipping_cost' => 3.2, 'total_tax_amount' => 0.8,
            'delivery_type' => 'self_delivery', 'delivery_man_id' => self::COURIER, 'deliveryman_charge' => 1.2,
        ], ['price' => 40.008, 'discount' => 1.6, 'tax' => 0.8], ['admin_commission' => 2, 'tax' => 0.8]);

        $line = DB::table('order_details')->where('order_id', $orderId)->first();
        $claim = $money + [
            'order_id' => $orderId, 'order_details_id' => $line->id, 'amount' => 35.6, 'created_at' => now(), 'updated_at' => now(),
        ];

        DB::table('refund_requests')->insert($claim + [
            'id' => $orderId, 'product_id' => $line->product_id, 'customer_id' => $this->buyer->id, 'status' => 'pending',
            'refund_reason' => 'It arrived broken',
        ]);
        DB::table('refund_transactions')->insert($claim + [
            'refund_id' => $orderId, 'payment_for' => 'Refund Request', 'payer_id' => 1, 'payment_receiver_id' => $this->buyer->id,
            'paid_by' => 'seller', 'paid_to' => 'customer', 'payment_method' => 'cash', 'payment_status' => 'paid', 'transaction_type' => 'Refund',
        ]);
    }

    private function servedAt(string $url): string
    {
        return $this->get(str_replace('{buyer}', (string) $this->buyer->id, $url))->assertOk()->getContent();
    }

    /** @return list<string> every amount in the rows of the page's table, repeats and all */
    private function printedInTheTableOf(string $url): array
    {
        $this->assertSame(1, preg_match('#<tbody.*?</tbody>|<(ul|ol|div)[^>]*\sdata-k-rows.*?</\1>#s', $this->servedAt($url), $rows), "{$url} serves no list");

        return $this->amountsIn($rows[0]);
    }

    /** @return list<string> every amount in the order a reader meets it, repeats and all, without the space that stands before its currency */
    private function amountsIn(string $html): array
    {
        preg_match_all('/-?[\d,]+\.\d{2,3}(?:SAR|KD|AED)/', str_replace("\u{00A0}", '', $html), $amounts);

        return $amounts[0];
    }
}
