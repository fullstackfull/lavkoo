<?php

namespace App\Services\CourierCash;

use App\Models\CourierCashLine;
use App\Models\CourierCashStatement;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\FiguresOfAStatement;
use App\Services\Payments\StatementSheet;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Takes the sheet of a courier, finds the order of each line, and says which orders are settled by it. No money moves and no order changes. */
final class CourierStatements
{
    /** The names a column goes by when the shop did not write down what its courier calls it. */
    public const COLUMNS = [
        'reference' => ['tracking_number', 'tracking_no', 'tracking', 'awb', 'awb_number', 'waybill', 'shipment_number', 'shipment_id', 'reference', 'reference_number', 'order_number', 'order_no', 'order_id', 'order', 'invoice_no'],
        'collected' => ['cod_amount', 'cod', 'cash_collected', 'collected_amount', 'collected', 'cash_on_delivery', 'cash', 'amount'],
        'fee' => ['delivery_fee', 'shipping_fee', 'delivery_charge', 'shipping_charge', 'service_fee', 'total_fees', 'fees', 'fee', 'charges', 'charge'],
    ];

    /** Without its fees a sheet can still be matched. */
    private const NEEDED = ['reference', 'collected'];

    private const MOST_LINES = 5000;

    private const AT_A_TIME = 500;

    private const LINES_NAMED_IN_A_REFUSAL = 10;

    public function __construct(private readonly CashOfCouriers $cash)
    {
    }

    /**
     * @param array{number: string, currency: string, paid_on?: ?string, paid_out?: ?string, note?: ?string, names?: array<string, ?string>} $told
     * @throws StatementNotTaken
     */
    public function take(string $courier, array $told, string $file, ?int $by): CourierCashStatement
    {
        $names = array_filter($told['names'] ?? [], static fn (?string $name): bool => trim((string) $name) !== '');
        $lines = $this->linesIn(file: $file, names: $names, currency: $told['currency']);
        $orders = $this->ordersOf(courier: $courier, references: array_column($lines, 'reference'));
        $this->mustBeMine(courier: $courier, orders: array_values($orders));

        try {
            $statement = DB::transaction(static function () use ($courier, $told, $names, $file, $by, $lines, $orders): CourierCashStatement {
                $statement = CourierCashStatement::create([
                    'courier' => $courier,
                    'number' => $told['number'],
                    'currency' => $told['currency'],
                    'paid_on' => $told['paid_on'] ?? null,
                    'paid_out' => $told['paid_out'] ?? null,
                    'names_of_columns' => $names,
                    'note' => $told['note'] ?? null,
                    'sheet_in_force' => hash('sha256', $courier . '|' . hash_file('sha256', $file)),
                    'admin_id' => $by,
                ]);
                $rows = array_map(static fn (array $line): array => $line + [
                    'courier_cash_statement_id' => $statement->id, 'courier' => $courier, 'currency' => $told['currency'],
                    'order_id' => $orders[mb_strtolower($line['reference'])] ?? null, 'created_at' => now(), 'updated_at' => now(),
                ], $lines);
                foreach (array_chunk($rows, self::AT_A_TIME) as $chunk) {
                    CourierCashLine::insert($chunk);
                }

                return $statement;
            });
        } catch (UniqueConstraintViolationException) {
            throw new StatementNotTaken(translate('this_very_sheet_was_taken_already'));
        }

        $this->settle(courier: $courier, orders: array_values($orders));

        return $statement;
    }

    /**
     * @param list<int> $orders
     * @throws StatementNotTaken where the cash is followed on the page of the company's account, which would count it a second time
     */
    private function mustBeMine(string $courier, array $orders): void
    {
        if ($this->cash->amongThoseOfTheDesk($courier, $orders) !== []) {
            throw new StatementNotTaken(translate('the_statements_of_this_company_are_taken_on_the_page_of_its_account'));
        }
    }

    /** The lines of a sheet that was taken by mistake stop counting. They stay to be read. */
    public function takeBack(CourierCashStatement $statement): bool
    {
        $isMine = DB::transaction(static function () use ($statement): bool {
            $isMine = CourierCashStatement::whereKey($statement->id)->whereNull('taken_back_at')->update(['taken_back_at' => now(), 'sheet_in_force' => null]) === 1;
            if ($isMine) {
                $statement->lines()->update(['is_in_force' => false, 'is_settled' => false]);
            }

            return $isMine;
        });

        if ($isMine) {
            $this->settle(courier: $statement->courier, orders: $statement->lines()->whereNotNull('order_id')->distinct()->pluck('order_id')->all());
        }

        return $isMine;
    }

    /**
     * A sum of one order that no sheet names: it came another way, or nobody waits for it any more.
     *
     * @throws StatementNotTaken
     */
    public function writeByHand(string $courier, int $orderId, string $amount, string $note, ?int $by): void
    {
        $this->mustBeMine(courier: $courier, orders: [$orderId]);
        DB::transaction(function () use ($courier, $orderId, $amount, $note, $by): void {
            Order::query()->whereKey($orderId)->lockForUpdate()->value('id');
            $orders = $this->cash->ordersOf($courier)->whereKey($orderId)->get();
            $cash = $this->cash->of(orders: $orders, courier: $courier)[$orderId] ?? null;
            if ($cash === null || !$cash->hasArrived || !$cash->left()->isPositive()) {
                throw new StatementNotTaken(translate('nothing_is_owed_for_this_order'));
            }
            if (!Money::of($amount)->isPositive() || Money::of($amount)->compareTo($cash->left()) > 0) {
                throw new StatementNotTaken(translate('write_a_sum_that_is_not_more_than_what_is_still_owed'));
            }

            CourierCashLine::create([
                'courier' => $courier, 'reference' => (string) $orderId, 'order_id' => $orderId, 'currency' => $cash->currency,
                'collected' => Money::of($amount)->toStorage(), 'note' => $note, 'admin_id' => $by,
            ]);
        });
        $this->settle(courier: $courier, orders: [$orderId]);
    }

    /**
     * @param Collection<int, CourierCashLine> $lines
     * @return array<int, array{state: StateOfALine, cash: ?CashOfAnOrder}> by the number of the line
     */
    public function statesOf(string $courier, Collection $lines): array
    {
        $cash = [];
        foreach ($lines->pluck('order_id')->filter()->unique()->chunk(self::AT_A_TIME) as $chunk) {
            $cash += $this->cash->of(orders: $this->cash->ordersOf($courier)->whereIn('orders.id', $chunk)->get(), courier: $courier);
        }

        return $lines->mapWithKeys(static fn (CourierCashLine $line): array => [$line->id => [
            'state' => StateOfALine::of(currency: $line->currency, cash: $cash[$line->order_id] ?? null),
            'cash' => $cash[$line->order_id] ?? null,
        ]])->all();
    }

    /** @param Collection<int, CourierCashLine> $lines */
    public function sumOf(Collection $lines, string $column): Money
    {
        return Money::sum($lines->pluck($column));
    }

    /**
     * @param array<string, string> $names
     * @return list<array{line: int, reference: string, collected: string, fee: string}>
     * @throws StatementNotTaken
     */
    private function linesIn(string $file, array $names, string $currency): array
    {
        $columns = self::COLUMNS;
        foreach ($names as $field => $name) {
            $columns[$field] = [StatementSheet::nameOf($name)];
        }

        $sheet = StatementSheet::read(file: $file, columns: $columns, needed: array_values(array_unique([...self::NEEDED, ...array_keys($names)])));
        if ($sheet === null) {
            throw new StatementNotTaken(translate('no_line_of_the_sheet_names_these_columns_write_what_the_courier_calls_them'));
        }

        $written = array_values(array_filter($sheet['lines'], static fn (array $line): bool => $line['reference'] !== ''));
        if ($written === []) {
            throw new StatementNotTaken(translate('the_sheet_has_no_lines'));
        }
        if (count($written) > self::MOST_LINES) {
            throw new StatementNotTaken(translate('the_sheet_is_too_long_split_it') . ' ' . number_format(self::MOST_LINES));
        }

        $figures = [
            'collected' => new FiguresOfAStatement(lines: array_map(static fn (array $line): array => ['written' => $line['collected'], 'currency' => $currency], $written)),
            'fee' => new FiguresOfAStatement(lines: array_map(static fn (array $line): array => ['written' => $line['fee'], 'currency' => $currency], $written)),
        ];
        $lines = [];
        $notClear = [];
        foreach ($written as $line) {
            $read = array_map(
                static fn (string $field): ?string => $line[$field] === '' ? '0' : $figures[$field]->amountOf(written: $line[$field], currency: $currency),
                ['collected' => 'collected', 'fee' => 'fee'],
            );
            in_array(null, $read, true)
                ? $notClear[] = $line['line']
                : $lines[] = [
                    'line' => $line['line'], 'reference' => mb_substr($line['reference'], 0, 191), 'collected' => Money::of($read['collected'])->toStorage(), 'fee' => Money::of($read['fee'])->abs()->toStorage(),
                ];
        }
        if ($notClear !== []) {
            throw new StatementNotTaken(translate('it_is_not_clear_what_the_figures_of_these_lines_mean') . ' ' . implode(', ', array_slice($notClear, 0, self::LINES_NAMED_IN_A_REFUSAL)));
        }

        return $lines;
    }

    /**
     * The order of each reference, where it names exactly one of the courier's: a line that could be two stays for a person.
     *
     * @param list<string> $references
     * @return array<string, int>
     */
    private function ordersOf(string $courier, array $references): array
    {
        $found = [];
        foreach (array_chunk(array_values(array_unique($references)), self::AT_A_TIME) as $chunk) {
            $asked = array_fill_keys(array_map(mb_strtolower(...), $chunk), true);
            foreach ($this->cash->ordersOf($courier)->with('providerFulfillments')->where(static fn ($either) => $either
                ->whereIn('orders.third_party_delivery_tracking_id', $chunk)
                ->orWhereIn('orders.id', array_filter($chunk, ctype_digit(...)))
                ->orWhereHas('providerFulfillments', static fn ($parcel) => $parcel->where(static fn ($name) => $name
                    ->whereIn('provider_reference', $chunk)->orWhereIn('provider_secondary_reference', $chunk)->orWhereIn('tracking_number', $chunk)->orWhereIn('reference', $chunk))))->get() as $order) {
                foreach (self::referencesOf($order) as $isItsNumber => $names) {
                    foreach (array_intersect_key($names, $asked) as $name => $_) {
                        $found[$name][$isItsNumber][$order->id] = true;
                    }
                }
            }
        }

        // What the courier calls a parcel comes before the number of an order, which another courier's number may look like.
        return array_filter(array_map(static function (array $by): ?int {
            $orders = array_keys($by[0] ?? $by[1]);

            return count($orders) === 1 ? $orders[0] : null;
        }, $found));
    }

    /** @return array{array<string, true>, array<string, true>} what a courier calls the parcels of an order, and the number of the order */
    private static function referencesOf(Order $order): array
    {
        $names = $order->providerFulfillments->flatMap(static fn (ProviderFulfillment $parcel): array => [$parcel->provider_reference, $parcel->provider_secondary_reference, $parcel->tracking_number, $parcel->reference])
            ->push($order->third_party_delivery_tracking_id)->filter()->map(static fn (mixed $name): string => mb_strtolower((string) $name));

        return [array_fill_keys($names->all(), true), [(string) $order->id => true]];
    }

    /** @param list<int> $orders */
    private function settle(string $courier, array $orders): void
    {
        foreach (array_chunk(array_unique($orders), self::AT_A_TIME) as $chunk) {
            $cash = $this->cash->of(orders: $this->cash->ordersOf($courier)->whereIn('orders.id', $chunk)->get(), courier: $courier);
            $settled = array_keys(array_filter($cash, static fn (CashOfAnOrder $of): bool => $of->hasArrived && !$of->left()->isPositive()));
            CourierCashLine::inForce()->where('courier', $courier)->whereIn('order_id', $settled)->update(['is_settled' => true]);
            CourierCashLine::inForce()->where('courier', $courier)->whereIn('order_id', array_diff($chunk, $settled))->update(['is_settled' => false]);
        }
    }
}
