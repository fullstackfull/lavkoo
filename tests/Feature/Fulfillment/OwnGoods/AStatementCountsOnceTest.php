<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Enums\OperationalCosts\CostComponent;
use App\Events\CarrierStatementChanged;
use App\Models\CarrierCashMovement;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierStatement;
use App\Models\CarrierStatementLine;
use App\Models\CarrierTransferPart;
use App\Models\OperationalCostEntry;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\CashPaidOver;
use App\Services\Fulfillment\Statements\CashOfAParcel;
use App\Services\Fulfillment\Statements\CashOfParcels;
use App\Services\Fulfillment\Statements\StatementsOfACarrier;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Delivered, taken, received and matched are four facts; a file counts once, a fee is one cost, and what does not agree stays open until somebody proves why. */
class AStatementCountsOnceTest extends OwnGoodsTestCase
{
    private const HEADER = ['Order Number', 'AWB', 'Date', 'Transfer Reference', 'Currency', 'COD Amount', 'Shipping Fee', 'COD Fee', 'VAT'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_11_07_100000_create_operational_cost_tables.php', '2026_11_08_100000_add_state_before_dispute_to_operational_cost_entries.php'] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        config(['operational_costs.enabled' => true, 'operational_costs.base_currency' => 'SAR']);
    }

    public function test_switched_off_no_file_is_read(): void
    {
        $this->carrierAccount();

        $this->assertNotDone(fn () => $this->preview([['X', '', '', '', 'SAR', '10', '', '', '']]));
        $this->assertSame(0, CarrierStatement::count());
    }

    public function test_a_file_that_was_only_looked_at_counts_nothing(): void
    {
        [$parcel] = $this->twoParcels();
        $statement = $this->preview([$this->row($parcel, '350')]);

        $this->assertSame([CarrierStatement::PREVIEW, 0, 0, null], [$statement->state, CarrierMoneyLine::count(), CarrierCashMovement::count(), $this->cashOf($parcel)->taken]);
        $this->statements()->throwAway($statement);
        $this->assertSame(0, CarrierStatement::count() + CarrierStatementLine::count());
    }

    public function test_the_four_facts_come_one_after_the_other(): void
    {
        [$first, $second] = $this->twoParcels();
        $this->assertSame([null, '0.000000', false], $this->short($first));

        $first->forceFill(['delivered_at' => now()])->save();
        $this->assertSame('350.000000', $this->cashOf($first)->waiting()->toStorage());

        $this->take([$this->row($first, '350', transfer: 'T-1'), $this->row($second, '350', transfer: 'T-1')]);
        $this->assertSame(['350.000000', '0.000000', false], $this->short($first));
        $transfer = CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->sole();
        $this->assertSame([700.0, 2], [(float) $transfer->amount, CarrierTransferPart::count()]);

        app(CashPaidOver::class)->writeBankLine($transfer, 'BANK-1', '700', today()->format('Y-m-d'), by: 1);
        $this->assertSame(['350.000000', '350.000000', true], $this->short($first));
        $this->assertFalse($this->cashOf($second)->isMatched(), 'nobody says that it was delivered');
        $this->assertSame('unpaid', DB::table('orders')->where('id', $first->order_id)->value('payment_status'), 'a statement settles no order');
    }

    public function test_the_same_file_counts_once_whatever_it_is_called_and_in_whatever_order_and_shape(): void
    {
        [$first, $second] = $this->twoParcels();
        $rows = [$this->row($first, '350', transfer: 'T-1', shipping: '20'), $this->row($second, '350', transfer: 'T-1', shipping: '20')];
        $this->take($rows);

        $this->assertNotDone(fn () => $this->preview($rows, 'again.csv'));
        $this->assertNotDone(fn () => $this->preview(array_reverse($rows), 'turned.csv'));
        $this->assertNotDone(fn () => $this->preview($rows, 'again.xlsx'));
        $this->assertSame([1, 4, 2], [CarrierStatement::count(), CarrierMoneyLine::count(), CarrierCashMovement::count()]);
    }

    public function test_a_wider_file_adds_only_what_is_new(): void
    {
        [$first, $second] = $this->twoParcels();
        $this->take([$this->row($first, '350', transfer: 'T-1', shipping: '20')]);
        $this->take([$this->row($first, '350', transfer: 'T-1', shipping: '20'), $this->row($second, '350', transfer: 'T-1', shipping: '21')]);

        $this->assertSame([2, 2], [CarrierStatementLine::where('state', CarrierStatementLine::REPEATED)->count(), CarrierTransferPart::count()]);
        $this->assertSame(['350.000000', '350.000000'], [$this->cashOf($first)->taken->toStorage(), $this->cashOf($second)->taken->toStorage()]);
        $this->assertSame(700.0, (float) CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->sole()->amount);
        $this->assertSame([20.0, 21.0], [$this->costOf($first, CostComponent::Shipping), $this->costOf($second, CostComponent::Shipping)]);
    }

    public function test_one_parcel_paid_over_in_two_transfers_is_two_payments(): void
    {
        [$parcel] = $this->twoParcels();
        $parcel->forceFill(['delivered_at' => now()])->save();
        $this->take([$this->row($parcel, '175', transfer: 'T-1'), $this->row($parcel, '175', transfer: 'T-2')]);

        foreach (CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->get() as $at => $transfer) {
            $this->assertFalse($this->cashOf($parcel)->isMatched());
            app(CashPaidOver::class)->writeBankLine($transfer, 'BANK-' . $at, '175', today()->format('Y-m-d'), by: 1);
        }
        $this->assertSame(['350.000000', '350.000000', true], $this->short($parcel));
    }

    public function test_a_short_deposit_stays_open_until_it_is_proved(): void
    {
        [$parcel] = $this->twoParcels();
        $parcel->forceFill(['delivered_at' => now()])->save();
        $this->take([$this->row($parcel, '350', transfer: 'T-1')]);
        $transfer = CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->sole();
        app(CashPaidOver::class)->writeBankLine($transfer, 'BANK-1', '340', today()->format('Y-m-d'), by: 1);

        $this->assertSame('10.000000', app(CashPaidOver::class)->difference($transfer->refresh())->toStorage());
        $this->assertFalse($this->cashOf($parcel)->isMatched());

        app(CashPaidOver::class)->closeDifference($transfer, 'CASE-77', by: 1);
        $this->assertTrue($this->cashOf($parcel)->isMatched());
    }

    public function test_less_cash_than_was_to_be_collected_is_open_with_a_reference_to_close_it(): void
    {
        [$parcel] = $this->twoParcels();
        $this->take([$this->row($parcel, '300')]);

        $this->assertSame([true, '-50.000000'], [$this->cashOf($parcel)->isOpen(), $this->cashOf($parcel)->difference()->toStorage()]);
        app(CashOfParcels::class)->closeDifference($parcel, 'CASE-12', by: 1);
        $this->assertSame([false, 'CASE-12', false], [$this->cashOf($parcel)->isOpen(), $this->cashOf($parcel)->proofOfTheDifference, $this->cashOf($parcel)->isMatched()]);
        $this->assertNotDone(fn () => app(CashOfParcels::class)->closeDifference($parcel, 'CASE-13', by: 1));
    }

    public function test_fees_kept_from_the_cash_are_written_beside_the_transfer(): void
    {
        [$first, $second] = $this->twoParcels();
        $this->take([$this->row($first, '350', transfer: 'T-1', shipping: '20', tax: '3'), $this->row($second, '350', transfer: 'T-1', shipping: '20', tax: '3')], feesAreKept: true);

        $this->assertSame([654.0, 46.0], [
            (float) CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->sole()->amount, (float) CarrierCashMovement::query()->where('kind', CarrierCashMovement::TO_CREDIT)->sole()->amount,
        ]);
        $this->assertTrue(app(CashPaidOver::class)->stillHeld(self::SWIFT, '', 'SAR')->isZero());
        $this->assertSame([20.0, 0.0], [$this->costOf($first, CostComponent::Shipping), $this->costOf($first, CostComponent::Other)], 'a tax is no cost of the parcel');
    }

    public function test_a_fee_inside_a_package_or_paid_through_a_platform_is_no_second_cost(): void
    {
        [$first, $second] = $this->twoParcels();
        $this->desk(['fees_in_package' => ['shipping']]);
        $this->take([$this->row($first, '350', shipping: '20', collecting: '4')]);
        $this->desk(['fees_in_package' => null, 'paid_through' => 'oto']);
        $this->take([$this->row($second, '350', shipping: '20', collecting: '4')]);

        $this->assertSame([0.0, 4.0], [$this->costOf($first, CostComponent::Shipping), $this->costOf($first, CostComponent::CodCollection)]);
        $this->assertSame([0.0, 0.0], [$this->costOf($second, CostComponent::Shipping), $this->costOf($second, CostComponent::CodCollection)]);
        $this->assertSame(3, CarrierMoneyLine::where('kind', CarrierMoneyLine::COVERED)->count());
    }

    public function test_what_the_wallet_told_is_not_booked_again_from_a_statement(): void
    {
        [$parcel] = $this->twoParcels();
        CarrierMoneyLine::create(['provider' => self::SWIFT, 'account_key' => '', 'told_by' => CarrierMoneyLine::WALLET, 'external_key' => 'W1', 'kind' => CarrierMoneyLine::CHARGE, 'component' => 'shipping',
            'amount' => 19, 'currency' => 'SAR', 'provider_fulfillment_id' => $parcel->id, 'order_id' => $parcel->order_id, 'happened_at' => now()]);
        $this->take([$this->row($parcel, '350', shipping: '20')]);

        $this->assertSame(19.0, $this->costOf($parcel, CostComponent::Shipping));
    }

    public function test_a_statement_taken_back_leaves_nothing_and_can_be_taken_again(): void
    {
        Event::fake([CarrierStatementChanged::class]);
        [$parcel] = $this->twoParcels();
        $rows = [$this->row($parcel, '350', transfer: 'T-1', shipping: '20')];
        $statement = $this->take($rows);
        $this->statements()->takeBack($statement, 'the wrong month', by: 1);

        $this->assertSame([0, 0, 0, 0.0], [CarrierMoneyLine::count(), CarrierCashMovement::count(), CarrierTransferPart::count(), $this->costOf($parcel, CostComponent::Shipping)]);
        $this->take($rows);
        $this->assertSame([20.0, '350.000000'], [$this->costOf($parcel, CostComponent::Shipping), $this->cashOf($parcel)->taken->toStorage()]);
        Event::assertDispatchedTimes(CarrierStatementChanged::class, 3);
    }

    public function test_a_statement_a_later_one_leans_on_is_taken_back_last(): void
    {
        [$first, $second] = $this->twoParcels();
        $earlier = $this->take([$this->row($first, '350')]);
        $later = $this->take([$this->row($first, '350'), $this->row($second, '350')]);

        $this->assertNotDone(fn () => $this->statements()->takeBack($earlier, 'wrong', by: 1));
        $this->statements()->takeBack($later, 'wrong', by: 1);
        $this->statements()->takeBack($earlier, 'wrong', by: 1);
        $this->assertSame(0, CarrierMoneyLine::count());
    }

    public function test_rials_of_oman_keep_their_baisa_and_are_never_added_to_riyals(): void
    {
        [$parcel] = $this->twoParcels();
        $parcel->forceFill(['currency' => 'OMR', 'cod_amount' => '12.345'])->save();
        $this->take([$this->row($parcel, '12.345', transfer: 'T-1', currency: 'OMR', shipping: '1.005'), $this->row($parcel, '5', transfer: 'T-1')]);

        $this->assertSame('12.345000', $this->cashOf($parcel)->taken->toStorage());
        $this->assertEqualsCanonicalizing([['OMR', 12.345], ['SAR', 5.0]], CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->get()->map(static fn (CarrierCashMovement $one): array => [$one->currency, (float) $one->amount])->all());
    }

    public function test_the_row_of_totals_and_an_amount_without_a_name_are_set_aside(): void
    {
        [$first, $second] = $this->twoParcels();
        $statement = $this->preview([$this->row($first, '350'), $this->row($second, '350'), ['', '', '', '', 'SAR', '700', '', '', ''], ['', '', '', '', 'SAR', '33', '', '', '']]);

        $this->assertSame([CarrierStatementLine::WAITS, CarrierStatementLine::WAITS, CarrierStatementLine::A_TOTAL, CarrierStatementLine::NAMELESS], $statement->lines()->orderBy('row_number')->pluck('state')->all());
    }

    public function test_what_could_mean_two_things_is_refused(): void
    {
        [$parcel] = $this->twoParcels();

        $this->assertNotDone(fn () => $this->preview([['', $parcel->tracking_number, '', '', 'SAR', '1,234', '', '', '']]));
        $this->assertNotDone(fn () => $this->preview([['', $parcel->tracking_number, '03/04/2027', '', 'SAR', '350', '', '', '']]));
        $this->assertNotDone(fn () => $this->preview([['', $parcel->tracking_number, '', '', 'SAR', 'about 350', '', '', '']]));
        $this->assertSame(0, CarrierStatement::count());
    }

    /** @return list<ProviderFulfillment> two booked parcels of an order of 1,000 of which 300 is paid: 350 at each door */
    private function twoParcels(): array
    {
        $order = $this->orderOf([1 => [2, 1000.0]], overrides: $this->partPaid());
        $account = $this->carrierAccount(switches: ['makes_parcels', 'takes_statements', 'books_costs']);

        return array_map(fn (int $ignored): ProviderFulfillment => $this->release($this->direct($order, $account, [1 => 1]))->refresh(), [1, 2]);
    }

    /** @return list<string> */
    private function row(ProviderFulfillment $parcel, string $cash, string $transfer = '', string $currency = 'SAR', string $shipping = '', string $collecting = '', string $tax = ''): array
    {
        return [$parcel->reference, (string) $parcel->tracking_number, '2026-12-20', $transfer, $currency, $cash, $shipping, $collecting, $tax];
    }

    /** @param list<list<string>> $rows */
    private function preview(array $rows, string $name = 'statement.csv', bool $feesAreKept = false): CarrierStatement
    {
        $file = tempnam(sys_get_temp_dir(), 'statement');
        if (str_ends_with($name, '.xlsx')) {
            $writer = new Writer();
            $writer->openToFile($file);
            foreach ([self::HEADER, ...$rows] as $row) {
                $writer->addRow(Row::fromValues($row));
            }
            $writer->close();
        } else {
            file_put_contents($file, implode("\n", array_map(static fn (array $row): string => '"' . implode('","', $row) . '"', [self::HEADER, ...$rows])));
        }

        try {
            return $this->statements()->preview(self::SWIFT, '', $file, $name, feesAreKept: $feesAreKept, by: 1);
        } finally {
            unlink($file);
        }
    }

    /** @param list<list<string>> $rows */
    private function take(array $rows, bool $feesAreKept = false): CarrierStatement
    {
        return $this->statements()->take($this->preview($rows, feesAreKept: $feesAreKept), by: 1);
    }

    private function statements(): StatementsOfACarrier
    {
        return app(StatementsOfACarrier::class);
    }

    private function desk(array $says): void
    {
        app(CarrierDesks::class)->save(self::SWIFT, '', $says, by: 1);
    }

    private function cashOf(ProviderFulfillment $parcel): CashOfAParcel
    {
        return app(CashOfParcels::class)->of(collect([$parcel->refresh()]))->sole();
    }

    /** @return array{?string, string, bool} taken, received, matched */
    private function short(ProviderFulfillment $parcel): array
    {
        $facts = $this->cashOf($parcel);

        return [$facts->taken?->toStorage(), $facts->received->toStorage(), $facts->isMatched()];
    }

    private function costOf(ProviderFulfillment $parcel, CostComponent $component): float
    {
        return Money::sum(OperationalCostEntry::query()->where('subject_type', 'shipment')->where('subject_id', $parcel->id)->where('cost_component', $component->value)->where('is_effective', true)->pluck('amount')->all())->toFloat();
    }
}
