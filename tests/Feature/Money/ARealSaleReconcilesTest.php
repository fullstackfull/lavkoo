<?php

namespace Tests\Feature\Money;

use App\Services\Orders\Reconciliation\OrderDifference;
use App\Services\Storefront\RefundPayout;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\BuildsPaymentRequestsTable;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsTheCommissionLedger;

/**
 * The order reconciliation over orders the platform itself wrote (m:882): placed by the checkout, paid through the hook of a gateway, delivered and
 * refunded from the panel. The other class judges rows a test wrote by hand; this one says that the rows of a real sale are what the report takes to be right.
 */
class ARealSaleReconcilesTest extends ApiAddressTestCase
{
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;
    use BuildsPaymentRequestsTable;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsTheCommissionLedger;

    private const KUWAITI_PRODUCT = 3;

    private const SAUDI_PRODUCT = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildOrderCurrencySurfaceWorld();
        $this->createRefundWorld();
        $this->createTheLedgerOfTheCustomersWallet();
        $this->runOrderMoneyRowCurrencyMigration();
        $this->createPaymentRequestsTable();
    }

    public function test_a_card_sale_and_two_cash_sales_delivered_and_refunded_by_the_platform_reconcile(): void
    {
        $this->liveThroughAnOrder(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->liveThroughAnOrder(country: 'SA', productId: self::SAUDI_PRODUCT);
        $card = $this->payByCardFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->theGatewayCaptured($card);
        $this->deliverTheOrder($card);

        [$exitCode, $report] = $this->reconcile();

        $failed = array_values(array_filter($report['checks'], static fn (array $check): bool => $check['status'] === 'fail'));
        $this->assertSame([], $failed);
        $this->assertSame(0, $exitCode);
        $this->assertSame(['KW KWD' => 2, 'SA SAR' => 1], array_map(static fn (array $sum): int => $sum['rows'], $this->check($report, 'orders read')['facts']['by_market']));
    }

    /** Cash is the original payment of a cash sale, and the refund says so: at the money and the rate the order was sold in. */
    public function test_a_cash_sale_given_back_as_what_was_paid_reconciles(): void
    {
        (require database_path('migrations/2026_12_05_100000_add_original_payment_to_refund_transactions_table.php'))->up();
        config([RefundPayout::SETTING => true, 'gcc.storefronts.payment_accounts.enabled' => true]);
        $order = $this->liveThroughAnOrder(country: 'KW', productId: self::KUWAITI_PRODUCT);

        $this->assertSame('KWD', DB::table('refund_transactions')->where('order_id', $order->id)->value('original_payment_currency'), 'or this proves nothing');
        [$exitCode, $report] = $this->reconcile();

        $this->assertSame([], array_values(array_filter($report['checks'], static fn (array $check): bool => $check['status'] === 'fail')));
        $this->assertSame(0, $exitCode);
    }

    /** The control: the same sale, with one fils less captured than the order costs. */
    public function test_one_fils_less_captured_than_the_platform_sold_for_is_found(): void
    {
        $card = $this->payByCardFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->theGatewayCaptured($card, short: 0.001);

        [$exitCode, $report] = $this->reconcile();

        $this->assertSame(1, $exitCode);
        $found = $this->check($report, 'class E: ' . explode(': ', OrderDifference::PaymentAmount->value, 2)[1]);
        $this->assertSame(['KW KWD' => ['rows' => 1, 'amount' => '0.001 KWD']], $found['facts']['by_market']);
    }

    private function theGatewayCaptured(object $order, float $short = 0): void
    {
        DB::table('payment_requests')->insert([
            'id' => (string) Str::uuid(), 'payment_amount' => $order->order_amount - $short, 'currency_code' => $order->currency_code, 'is_paid' => 1,
            'success_hook' => 'digital_payment_success', 'transaction_id' => $order->transaction_ref, 'additional_data' => '{}',
        ]);
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function reconcile(): array
    {
        $exitCode = Artisan::call('orders:reconcile', ['--json' => true]);

        return [$exitCode, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)];
    }

    /** @return array<string, mixed> */
    private function check(array $report, string $name): array
    {
        return array_values(array_filter($report['checks'], static fn (array $check): bool => $check['name'] === $name))[0];
    }
}
