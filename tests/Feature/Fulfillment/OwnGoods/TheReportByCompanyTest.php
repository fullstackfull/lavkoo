<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HowItIsBooked;
use App\Enums\Fulfillment\WhoShipsOutcome;
use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\CarrierMoneyLine;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\Candidate;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\OwnGoods\FrozenDecision;
use App\Services\Fulfillment\Report\KindOfService;
use App\Services\Fulfillment\Report\ReportByCompany;
use App\Services\Fulfillment\Report\RowOfACompany;
use App\Services\OperationalCosts\CostLedger;
use App\Services\OperationalCosts\Data\CostDraft;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Companies are compared inside one market, period and kind of service; an estimate says so, and no two currencies are added. */
class TheReportByCompanyTest extends OwnGoodsTestCase
{
    private int $orderId = 500;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_11_07_100000_create_operational_cost_tables.php', '2026_11_08_100000_add_state_before_dispute_to_operational_cost_entries.php'] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        config(['operational_costs.enabled' => true, 'operational_costs.base_currency' => 'SAR']);
    }

    public function test_each_account_is_told_by_itself(): void
    {
        $this->sent(self::SWIFT, ['delivered_at' => now()->addHours(10), 'status' => FulfillmentStatus::Delivered]);
        $this->sent(self::SWIFT, ['delivered_at' => now()->addHours(20), 'status' => FulfillmentStatus::Delivered]);
        $this->sent(self::SWIFT, ['returned_at' => now(), 'status' => FulfillmentStatus::Returned]);
        $this->sent(self::SWIFT, ['delivered_at' => now(), 'returned_at' => now()->addDay(), 'status' => FulfillmentStatus::Returned]);
        $this->sent(self::HILL);

        $rows = $this->report()->keyBy('provider');

        $this->assertSame([4, 4, 3, 1, 1, 10.0], [$rows['swift']->parcels, $rows['swift']->orders(), $rows['swift']->delivered, $rows['swift']->refused, $rows['swift']->returned, $rows['swift']->meanHours()]);
        $this->assertSame([1, 0, null], [$rows['hill']->parcels, $rows['hill']->delivered, $rows['hill']->meanHours()]);
    }

    public function test_an_estimate_is_marked_and_gives_way_to_what_was_really_charged(): void
    {
        $parcel = $this->sent(self::SWIFT);
        $cost = $this->report()->sole()->costOfAnOrder()['SAR'];
        $this->assertSame([21.5, true], [$cost['amount']->toFloat(), $cost['is_estimate']]);

        $this->charge($parcel, '18', 'SAR');
        $cost = $this->report()->sole()->costOfAnOrder()['SAR'];
        $this->assertSame([18.0, false], [$cost['amount']->toFloat(), $cost['is_estimate']]);
    }

    public function test_two_currencies_stay_two_figures(): void
    {
        $this->charge($this->sent(self::SWIFT), '18', 'SAR');
        $this->charge($this->sent(self::SWIFT), '1.255', 'OMR');

        $this->assertSame(['SAR' => 18.0, 'OMR' => 1.255], array_map(static fn (array $each): float => $each['amount']->toFloat(), $this->report()->sole()->costOfAnOrder()));
    }

    public function test_only_what_was_promised_can_be_late(): void
    {
        $this->sent(self::SWIFT);
        $this->sent(self::SWIFT, promisedOn: now()->subDays(2));
        $this->sent(self::SWIFT, promisedOn: now()->addDays(2));

        $this->assertSame([2, 1], [$this->report()->sole()->promised, $this->report()->sole()->late]);
    }

    public function test_cash_that_waits_is_what_was_delivered_and_not_paid_over(): void
    {
        $order = $this->order();
        DB::table('orders')->where('id', $order->id)->update($this->partPaid());
        $parcel = $this->release($this->direct($order->refresh(), $this->runningAccount()));
        $this->assertSame([], $this->report()->sole()->waiting);

        $parcel->forceFill(['delivered_at' => now(), 'status' => FulfillmentStatus::Delivered])->save();
        $row = $this->report()->sole();
        $this->assertSame([700.0, 1], [$row->waiting['SAR']->toFloat(), $row->cashNobodyToldOf]);
    }

    public function test_a_parcel_over_a_border_another_market_and_another_month_stand_apart(): void
    {
        $abroad = $this->sent(self::SWIFT);
        DB::table('orders')->where('id', $abroad->order_id)->update(['shipping_address_data' => json_encode(['country' => 'KW'])]);
        $this->sent(self::SWIFT, ['submitted_at' => now()->subMonths(3)]);
        $this->sent(self::SWIFT);

        $this->assertSame([1, 1], [$this->report()->sole()->parcels, $this->report(KindOfService::Abroad)->sole()->parcels]);
        $this->assertCount(0, $this->report(KindOfService::Supply));
    }

    public function test_the_rent_of_a_shelf_is_shown_beside_and_is_no_cost_of_an_order(): void
    {
        $this->charge($this->sent(self::SWIFT), '18', 'SAR');
        CarrierMoneyLine::create(['provider' => self::SWIFT, 'account_key' => '', 'told_by' => CarrierMoneyLine::STATEMENT, 'external_key' => 'RENT', 'kind' => CarrierMoneyLine::CHARGE, 'component' => 'storage_monthly',
            'amount' => 300, 'currency' => 'SAR', 'happened_at' => now()]);
        $row = $this->report()->sole();

        $this->assertSame([18.0, 300.0], [$row->costOfAnOrder()['SAR']['amount']->toFloat(), $row->withoutAParcel['SAR']->toFloat()]);
    }

    public function test_the_answer_of_the_rules_is_what_is_written_down_with_the_parcel(): void
    {
        $chosen = new Candidate(new AccountOfACompany(self::SWIFT, 7), CarrierRole::DeliveryInside, 'next_day', HowItIsBooked::ByItself, ruleId: 12, ruleTitle: 'The north', price: new KeptPrice('19.5', 'SAR', days: 2));
        $columns = FrozenDecision::of(new WhoShips(WhoShipsOutcome::Chosen, $chosen, version: 3))->asColumns();

        $this->assertSame(['delivery_inside', 'next_day', 'rule:12:v3', 'The north', '19.5', 'SAR', now()->addDays(2)->toDateString()],
            array_values(array_intersect_key($columns, array_flip(['role', 'service', 'rule_reference', 'reason', 'price', 'price_currency', 'promised_on']))));
    }

    /** @return Collection<int, RowOfACompany> */
    private function report(KindOfService $kind = KindOfService::Inside): Collection
    {
        return app(ReportByCompany::class)->of('SA', $kind, now()->subDays(20), now()->addDay());
    }

    private function order(): Order
    {
        return $this->orderOf([1 => [1, 1000.0]], orderId: $this->orderId++);
    }

    private function sent(string $carrier, array $with = [], ?CarbonInterface $promisedOn = null): ProviderFulfillment
    {
        $decision = new FrozenDecision(role: 'delivery_inside', price: '21.5', priceCurrency: 'SAR', promisedOn: $promisedOn);
        $parcel = $this->release($this->direct($this->order(), $this->runningAccount($carrier), decision: $decision));
        $parcel->forceFill($with)->save();

        return $parcel;
    }

    private function charge(ProviderFulfillment $parcel, string $amount, string $currency): void
    {
        app(CostLedger::class)->record(new CostDraft(subjectType: 'shipment', subjectId: $parcel->id, component: CostComponent::Shipping, state: CostState::Actual, amount: Money::of($amount), currency: $currency,
            periodDate: now(), source: 'carrier_wallet', identity: 'made-up', orderId: $parcel->order_id, providerFulfillmentId: $parcel->id, provider: $parcel->provider));
    }
}
