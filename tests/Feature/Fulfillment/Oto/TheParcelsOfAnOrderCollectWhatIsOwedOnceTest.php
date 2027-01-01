<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\PaymentMode;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\CodPolicy;
use App\Services\Fulfillment\ConfiguredProvider;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\FulfillmentMoney;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\ProviderConnectionManager;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\FakeGulfAdapter;

/** The parcels of one order together take at the door exactly what is owed, whatever number of them one carrier brings and whenever they leave. */
class TheParcelsOfAnOrderCollectWhatIsOwedOnceTest extends FulfillmentTestCase
{
    private const CASH = ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableProvider(ProviderCode::TorodPoint);
        foreach ([1, 2, 3] as $product) {
            $this->makeProduct($product, ProviderCode::TorodPoint);
        }
    }

    public function test_one_parcel_collects_everything_as_it_always_did(): void
    {
        $this->makeOrder(100, self::CASH + ['order_amount' => 115, 'paid_amount' => 15]);
        $first = $this->parcelOf(orderId: 100, productId: 1, lineTotal: 100);

        $this->assertSame('100.00', (string) $first->cod_amount);
        $this->assertSame('115.00', (string) $first->total_amount);
    }

    public function test_a_parcel_that_follows_one_on_the_road_asks_only_for_what_was_added(): void
    {
        $this->makeOrder(100, self::CASH + ['order_amount' => 100]);
        $first = $this->parcelOf(orderId: 100, productId: 1, lineTotal: 100);
        $first->forceFill(['status' => FulfillmentStatus::Delivered])->save();

        DB::table('orders')->where('id', 100)->update(['order_amount' => 130]);
        $second = $this->parcelOf(orderId: 100, productId: 2, lineTotal: 30);

        $this->assertSame('100.00', (string) $first->refresh()->cod_amount);
        $this->assertSame('30.00', (string) $second->cod_amount);
    }

    public function test_two_parcels_that_have_not_left_share_it_by_what_is_in_them(): void
    {
        [$first, $second] = $this->twoParcelsThatHaveNotLeft(amount: 100.01, lineTotals: [60, 40]);

        $this->assertSame(60.01, $this->collectedBy($first));
        $this->assertSame(40.0, $this->collectedBy($second));
    }

    /** The one that has left keeps its figure; what the other asks for is the rest, not a share counted afresh. */
    public function test_what_a_courier_was_told_is_taken_off_before_the_rest_is_shared(): void
    {
        [$first, $second] = $this->twoParcelsThatHaveNotLeft(amount: 100, lineTotals: [60, 40]);
        $first->forceFill(['status' => FulfillmentStatus::InTransit, 'cod_amount' => 55])->save();

        $this->assertSame(45.0, $this->collectedBy($second));
    }

    public function test_an_order_of_which_more_was_already_asked_than_is_owed_waits_for_a_person(): void
    {
        $this->makeOrder(100, self::CASH + ['order_amount' => 100]);
        $this->parcelOf(orderId: 100, productId: 1, lineTotal: 100)->forceFill(['status' => FulfillmentStatus::Delivered])->save();

        DB::table('orders')->where('id', 100)->update(['order_amount' => 80]);
        $second = $this->parcelOf(orderId: 100, productId: 2, lineTotal: 30);

        $this->assertSame(FulfillmentStatus::Held, $second->status);
        $this->assertSame(HoldReason::MIXED_COD_BLOCKED, $second->hold_reason);
        $this->assertSame('0.00', (string) $second->cod_amount);
    }

    public function test_a_parcel_that_came_back_leaves_its_cash_uncollected_and_nobody_else_is_asked_for_it(): void
    {
        [$first, $second] = $this->twoParcelsThatHaveNotLeft(amount: 100, lineTotals: [60, 40]);
        $first->forceFill(['status' => FulfillmentStatus::Returned, 'cod_amount' => 60])->save();

        $this->assertSame(40.0, $this->collectedBy($second));
    }

    public function test_paid_in_the_meantime_no_parcel_collects(): void
    {
        [$first, $second] = $this->twoParcelsThatHaveNotLeft(amount: 100, lineTotals: [60, 40]);
        DB::table('orders')->where('id', 100)->update(['payment_status' => 'paid']);

        foreach ([$first, $second] as $parcel) {
            $money = $this->moneyOf($parcel);
            $this->assertSame(PaymentMode::Prepaid, $money->paymentMode);
            $this->assertSame(0.0, $money->codAmount);
        }
    }

    public function test_three_parcels_of_three_decimals_come_to_the_fils(): void
    {
        config(['fulfillment.currency' => 'KWD']);
        DB::table('currencies')->where('id', 1)->update(['code' => 'KWD']);
        $this->makeOrder(100, self::CASH + ['order_amount' => 10.001]);
        $parcels = [];
        foreach ([1, 2, 3] as $product) {
            $parcels[] = $this->parcelOf(orderId: 100, productId: $product, lineTotal: 3.333, apart: true);
        }

        $asked = array_map($this->collectedBy(...), $parcels);

        $this->assertSame([3.335, 3.333, 3.333], $asked);
        $this->assertSame(10001, (int) round(array_sum($asked) * 1000));
    }

    /** @return array<string, array{string}> */
    public static function waysToPayLater(): array
    {
        return array_map(static fn (string $way): array => [$way], array_combine(
            ['tabby', 'tamara', 'deema', 'madfu', 'taly'],
            ['tabby', 'tamara', 'deema', 'madfu', 'taly'],
        ));
    }

    #[DataProvider('waysToPayLater')]
    public function test_an_order_paid_later_through_a_provider_carries_no_cash(string $way): void
    {
        $this->makeOrder(100, ['payment_method' => $way, 'payment_status' => 'paid', 'order_amount' => 100, 'paid_amount' => 0]);
        $parcels = [$this->parcelOf(orderId: 100, productId: 1, lineTotal: 60, apart: true), $this->parcelOf(orderId: 100, productId: 2, lineTotal: 40, apart: true)];

        foreach ($parcels as $parcel) {
            $this->assertSame(0.0, $this->collectedBy($parcel));
            $this->assertSame(PaymentMode::Prepaid, $this->moneyOf($parcel)->paymentMode);
        }
    }

    /** A carrier that is only an entry of the configuration is verified by its account as the two with a case are. */
    public function test_a_configured_carrier_may_share_cash_once_its_account_is_verified(): void
    {
        config(['fulfillment.cod.allow_mixed' => true, 'fulfillment.providers.' . FakeGulfAdapter::CODE => [
            'label' => 'Fake Gulf Express', 'reference_code' => 'FG', 'adapter' => FakeGulfAdapter::class, 'secret_keys' => [],
        ]]);
        $this->enableProvider(ProviderCode::TorodPoint, ['cod_verified' => true]);
        $policy = app(CodPolicy::class);
        $both = [ProviderCode::TorodPoint->value, FakeGulfAdapter::CODE];

        $this->assertFalse($policy->mixedCodAllowed(providers: $both, hasInHouse: false));

        app(ProviderConnectionManager::class)->save(
            provider: ConfiguredProvider::fromConfig(FakeGulfAdapter::CODE),
            enabled: true,
            baseUrl: null,
            settings: ['cod_verified' => true],
            secrets: [],
        );

        $this->assertTrue($policy->mixedCodAllowed(providers: $both, hasInHouse: false));
        $this->assertFalse($policy->mixedCodAllowed(providers: $both, hasInHouse: true));
        $this->assertFalse($policy->mixedCodAllowed(providers: [...$both, 'nobody_knows_it'], hasInHouse: false));
    }

    /** @param bool $apart a parcel of its own although another of the same carrier has not left, as goods that stand in two places are sent */
    private function parcelOf(int $orderId, int $productId, float $lineTotal, bool $apart = false): ProviderFulfillment
    {
        $detail = $this->addLine($orderId, $productId, 1, $lineTotal, ProviderCode::TorodPoint);
        if ($apart) {
            $number = ProviderFulfillment::where('order_id', $orderId)->count() + 1;
            $parcel = ProviderFulfillment::create([
                'reference' => $orderId . '-TP' . $number, 'order_id' => $orderId, 'provider' => ProviderCode::TorodPoint->value, 'generation' => $number,
                'idempotency_key' => 'apart-' . $number, 'status' => FulfillmentStatus::Pending, 'currency' => 'SAR',
            ]);
            ProviderFulfillmentItem::where('order_detail_id', $detail)->update(['provider_fulfillment_id' => $parcel->id, 'status' => ProviderFulfillmentItem::STATUS_ROUTED]);

            return $parcel;
        }
        app(FulfillmentRouter::class)->route($orderId);

        return ProviderFulfillmentItem::where('order_detail_id', $detail)->firstOrFail()->fulfillment;
    }

    /**
     * @param array{float, float} $lineTotals
     * @return array{ProviderFulfillment, ProviderFulfillment}
     */
    private function twoParcelsThatHaveNotLeft(float $amount, array $lineTotals): array
    {
        $this->makeOrder(100, self::CASH + ['order_amount' => $amount]);

        return [
            $this->parcelOf(orderId: 100, productId: 1, lineTotal: $lineTotals[0], apart: true),
            $this->parcelOf(orderId: 100, productId: 2, lineTotal: $lineTotals[1], apart: true),
        ];
    }

    private function moneyOf(ProviderFulfillment $parcel): MoneyAssessment
    {
        $money = app(FulfillmentMoney::class);

        return $money->assess(
            order: Order::findOrFail($parcel->order_id),
            provider: ProviderCode::TorodPoint,
            shipmentItems: $parcel->items()->get(),
            allItems: $money->allItems($parcel->order_id),
        );
    }

    private function collectedBy(ProviderFulfillment $parcel): float
    {
        return $this->moneyOf($parcel)->codAmount;
    }
}
