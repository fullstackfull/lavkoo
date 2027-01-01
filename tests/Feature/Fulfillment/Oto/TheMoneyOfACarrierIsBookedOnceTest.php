<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\OperationalCosts\CostComponent;
use App\Models\CarrierCashMovement;
use App\Models\CarrierMoneyLine;
use App\Models\OperationalCostEntry;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CashPaidOver;
use App\Services\Fulfillment\Depots\CostsOfACarrier;
use App\Services\Fulfillment\Depots\DeskDidNotAnswer;
use App\Services\Fulfillment\Depots\MoneyOfACarrier;
use App\Services\OperationalCosts\Invoices\InvoiceService;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;
use Tests\Support\Fulfillment\SimulatedOto;

/** Wallet, list of shipments, price list, bill and bank tell of the same money. It is a cost once, and a difference stays open until it is proved. */
class TheMoneyOfACarrierIsBookedOnceTest extends CarrierDeskTestCase
{
    private int $number = 0;

    public function test_switched_off_nothing_is_asked_and_nothing_written(): void
    {
        $this->assertRefused(fn () => $this->read());
        $this->assertRefused(fn () => app(MoneyOfACarrier::class)->readExpected($this->parcel('OT-1', [])));
        $this->assertSame([], $this->oto->calls);
        $this->assertSame(0, CarrierMoneyLine::query()->count() + CarrierCashMovement::query()->count());
    }

    public function test_read_but_not_booked_while_booking_is_off(): void
    {
        $this->switchOn(['reads_money'], with: ['money_currency' => 'SAR']);
        $this->parcel('OT-1', []);
        $this->charged('OT-1', 20);
        $this->assertSame(['told' => 1, 'without_a_parcel' => 0, 'booked' => 0], $this->read());
        $this->assertSame(0, OperationalCostEntry::query()->count());
    }

    public function test_one_shipping_told_by_wallet_list_and_price_list_is_one_cost_however_often_it_is_read(): void
    {
        $this->booksCosts();
        $parcel = $this->parcel('OT-1', []);
        $this->charged('OT-1', 20.125);
        $this->charged('OT-1', 1, ['transactionType' => 'otoFee', 'chargingType' => null]);
        $this->oto->lists['']['shipments'][] = ['orderId' => 'OT-1', 'shipmentNumber' => 'AWB1', 'shipmentType' => 'forward', 'dcCharge' => 21, 'currency' => 'SAR', 'dcInvoiceNumber' => '99999999999999999999', 'shipmentCreationDate' => '2026-12-10 10:00:00'];
        $this->oto->lists['']['expected'][] = ['ID' => 5, 'orderID' => 'OT-1', 'amount' => 19, 'transactionDate' => '2026-12-10 10:00:00', 'deliveryName' => 'Carrier'];
        foreach (range(1, 10) as $again) {
            $this->read();
        }
        app(MoneyOfACarrier::class)->readExpected($parcel);
        $this->read();

        $this->assertCosts($parcel, [CostComponent::Shipping->value => '20.1250', CostComponent::SpecialFee->value => '1.0000']);
        $row = $this->byParcel()->sole();
        $this->assertSame(['21.1250', '21.0000', '19.0000', '-0.8750'], array_map(static fn (string $of): string => number_format($row[$of]->toFloat(), 4, '.', ''), ['charged', 'billed', 'expected', 'difference']));
        $this->assertSame('99999999999999999999', $row['bill']);
    }

    public function test_a_refund_that_comes_later_takes_its_part_off_and_ends_with_one_figure(): void
    {
        $this->booksCosts();
        $parcel = $this->parcel('OT-1', []);
        $this->charged('OT-1', 20);
        $this->read();
        $this->charged('OT-1', 5, ['chargingType' => 'partialRefund']);
        $this->read();
        $this->read();
        $this->assertCosts($parcel, [CostComponent::Shipping->value => '15.0000']);
    }

    /** OTO calls a charge revoked whose amount "will be credited back". Until the refund is there nobody knows what was paid. */
    public function test_a_revoked_charge_is_no_cost_until_its_refund_is_there(): void
    {
        $this->booksCosts();
        $parcel = $this->parcel('OT-1', []);
        $this->charged('OT-1', 20, ['status' => 'revoked']);
        $this->read();
        $this->assertCosts($parcel, []);
        $this->charged('OT-1', 20, ['chargingType' => 'refund']);
        $this->charged('OT-1', 22);
        $this->read();
        $this->assertCosts($parcel, [CostComponent::Shipping->value => '22.0000']);
    }

    public function test_the_way_there_the_way_back_and_more_weight_are_apart(): void
    {
        $this->booksCosts();
        $parcel = $this->parcel('OT-1', []);
        $this->charged('OT-1', 20);
        $this->charged('OT-1', 12, ['shipmentType' => 'return']);
        $this->charged('OT-1', 3, ['chargingType' => 'additionalCharge', 'langKey' => 'extra_weight']);
        $this->read();
        $this->assertCosts($parcel, [CostComponent::Shipping->value => '20.0000', CostComponent::ReturnFee->value => '12.0000', CostComponent::ExtraWeight->value => '3.0000']);
    }

    public function test_filling_the_wallet_is_no_cost_and_a_charge_without_a_currency_is_not_booked(): void
    {
        $this->switchOn(['reads_money', 'books_costs']);
        $parcel = $this->parcel('OT-1', []);
        $this->charged('OT-1', 20);
        $this->charged(null, 1000, ['transactionType' => 'purchase', 'chargingType' => 'purchase']);
        $this->read();
        $this->assertCosts($parcel, []);
        $this->assertSame([CarrierMoneyLine::CHARGE, CarrierMoneyLine::TOP_UP], CarrierMoneyLine::query()->orderBy('id')->pluck('kind')->all());
        $this->booksCosts();
        $this->read();
        $this->assertCosts($parcel, [CostComponent::Shipping->value => '20.0000']);
    }

    public function test_an_approved_bill_takes_the_place_of_what_the_wallet_said_and_keeps_it(): void
    {
        $this->booksCosts();
        $parcel = $this->parcel('OT-1', []);
        $this->charged('OT-1', 20);
        $this->read();
        app(CostsOfACarrier::class)->giveWayToTheBill($parcel->id, CostComponent::Shipping, by: 1);
        $this->assertSame(0.0, (float) OperationalCostEntry::query()->where('subject_id', $parcel->id)->where('is_effective', true)->sum('amount'));
    }

    public function test_a_parcel_of_another_account_is_not_charged_for_this_one(): void
    {
        $this->booksCosts();
        $parcel = $this->parcel('OT-1', [], accountKey: 'KW');
        $this->charged('OT-1', 20);
        $this->assertSame(1, $this->read()['without_a_parcel']);
        $this->assertCosts($parcel, []);
    }

    public function test_a_reading_that_breaks_off_keeps_what_came_and_is_finished_by_the_next(): void
    {
        $this->booksCosts();
        $parcel = $this->parcel('OT-1', []);
        foreach (range(1, 100) as $filler) {
            $this->charged('X-' . $filler, 1);
        }
        $this->charged('OT-1', 20);
        $first = array_slice($this->oto->lists['']['credit'], 0, 100);
        $this->oto->once('creditTransactions', static fn () => SimulatedOto::says(['success' => true, 'transactions' => $first]));
        $this->oto->once('creditTransactions', static fn () => SimulatedOto::lost());
        try {
            $this->read();
            $this->fail('it was read');
        } catch (DeskDidNotAnswer) {
            $this->assertSame(100, CarrierMoneyLine::query()->count());
        }
        $this->read();
        $this->assertSame(101, CarrierMoneyLine::query()->count());
        $this->assertCosts($parcel, [CostComponent::Shipping->value => '20.0000']);
    }

    /** OTO's own example: 450 was asked for and 449 came. */
    public function test_a_transfer_that_is_short_stays_open_until_somebody_proves_the_difference(): void
    {
        $this->switchOn(['reads_money'], with: ['money_currency' => 'SAR']);
        $this->parcel('OT-1', [], with: ['payment_mode' => 'cod', 'cod_amount' => 450, 'status' => 'delivered', 'delivered_at' => '2026-12-05 12:00:00']);
        $this->oto->lists['']['cash'] = [
            ['id' => 1, 'transactionType' => 'approved', 'codReportId' => 9, 'transferredAmount' => 450, 'status' => 'completed', 'transactionDate' => '2026-12-08', 'reportStartDate' => '2026-12-01', 'reportEndDate' => '2026-12-07'],
            ['id' => 2, 'transactionType' => 'bankTransferRequest', 'requestedAmount' => 450, 'transferredAmount' => 449, 'status' => 'completed', 'transactionDate' => '2026-12-09'],
        ];
        $this->read();
        $cash = app(CashPaidOver::class);
        [$report, $transfer] = CarrierCashMovement::query()->orderBy('id')->get()->all();

        $this->assertFalse($cash->isOpen($report));
        $this->assertNull($cash->difference($transfer));
        $this->assertTrue($cash->isOpen($transfer));
        $this->assertSame(1.0, $cash->stillHeld(self::OTO, '')->toFloat());

        $cash->writeBankLine($transfer, 'BANK-77', '448.500', '2026-12-10', by: 1);
        $this->assertSame(1.5, $cash->difference($transfer)->toFloat());
        $this->assertTrue($cash->isOpen($transfer));
        // Reading the company again changes neither the line of the bank nor the difference.
        $this->read();
        $this->assertSame(1.5, $cash->difference($transfer->refresh())->toFloat());

        $cash->closeDifference($transfer, 'Fee of the transfer, statement of December', by: 1);
        $this->assertFalse($cash->isOpen($transfer->refresh()));
        // Another line of the bank is another difference.
        $cash->writeBankLine($transfer, 'BANK-78', '440', '2026-12-11', by: 1);
        $this->assertTrue($cash->isOpen($transfer->refresh()));
    }

    public function test_one_line_of_the_bank_pays_one_transfer(): void
    {
        $this->switchOn(['reads_money'], with: ['money_currency' => 'SAR']);
        $this->oto->lists['']['cash'] = array_map(static fn (int $id): array => ['id' => $id, 'transactionType' => 'bankTransferRequest', 'requestedAmount' => 10, 'transferredAmount' => 10, 'status' => 'completed', 'transactionDate' => '2026-12-09'], [1, 2]);
        $this->read();
        [$first, $second] = CarrierCashMovement::query()->orderBy('id')->get()->all();
        app(CashPaidOver::class)->writeBankLine($first, 'BANK-1', '10', '2026-12-10', by: 1);
        $this->assertRefused(fn () => app(CashPaidOver::class)->writeBankLine($second, 'BANK-1', '10', '2026-12-10', by: 1));
        $this->assertFalse(app(CashPaidOver::class)->isOpen($first));
        $this->assertRefused(fn () => app(CashPaidOver::class)->closeDifference($first, 'nothing', by: 1));
    }

    /** @param array<string, mixed> $with */
    /** The wallet is the word of the day; the bill that names the parcel is the last one, whichever of them comes first. */
    public function test_a_bill_takes_the_place_of_what_the_wallet_said(): void
    {
        $this->booksCosts();
        [$parcel, $later] = [$this->parcel('OT-1', []), $this->parcel('OT-2', [])];
        $this->charged('OT-1', 20);
        $this->read();
        $this->billed('B-1', 'OT-1', '21.500');
        $this->billed('B-2', 'OT-2', '18');
        $this->charged('OT-2', 19);
        $this->read();
        $this->read();
        $this->assertCosts($parcel, [CostComponent::Shipping->value => '21.5000']);
        $this->assertCosts($later, [CostComponent::Shipping->value => '18.0000']);
    }

    private function billed(string $number, string $parcel, string $amount): void
    {
        $invoices = app(InvoiceService::class);
        $told = $invoices->create([
            'kind' => 'service', 'party_type' => 'fulfillment_provider', 'provider_code' => self::OTO, 'party_name' => 'Carrier', 'invoice_number' => $number, 'invoice_date' => '2026-12-31', 'currency' => 'SAR', 'total' => $amount,
        ], [['cost_component' => CostComponent::Shipping->value, 'amount' => $amount, 'external_reference' => $parcel]], adminId: 1);
        $this->assertSame(1, $invoices->approve($told->invoice, 1));
    }

    private function charged(?string $order, float $amount, array $with = []): void
    {
        $this->oto->lists['']['credit'][] = $with + ['ID' => ++$this->number, 'orderID' => $order, 'transactionType' => 'dcFee', 'chargingType' => 'charge', 'shipmentType' => 'forward', 'status' => 'booked', 'amount' => $amount, 'transactionDate' => '2026-12-10 10:00:00', 'deliveryCompanyName' => 'Carrier'];
    }

    private function booksCosts(): void
    {
        $this->switchOn(['reads_money', 'books_costs'], with: ['money_currency' => 'SAR']);
    }

    /** @return array<string, int> */
    private function read(): array
    {
        return app(MoneyOfACarrier::class)->read(self::OTO, '', ...$this->days());
    }

    private function byParcel(): Collection
    {
        return app(MoneyOfACarrier::class)->byParcel(self::OTO, '', ...$this->days());
    }

    /** @param array<string, string> $expected by component */
    private function assertCosts(ProviderFulfillment $parcel, array $expected): void
    {
        $told = OperationalCostEntry::query()->where('subject_type', 'shipment')->where('subject_id', $parcel->id)->where('is_effective', true)->get()
            ->groupBy(static fn (OperationalCostEntry $entry): string => $entry->cost_component->value ?? $entry->cost_component)
            ->map(static fn ($same): string => number_format(Money::sum($same->pluck('amount')->all())->toFloat(), 4, '.', ''))->all();
        ksort($told);
        ksort($expected);
        $this->assertSame($expected, $told);
    }
}
