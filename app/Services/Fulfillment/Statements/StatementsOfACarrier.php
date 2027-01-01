<?php

namespace App\Services\Fulfillment\Statements;

use App\Enums\Fulfillment\CarrierRole;
use App\Events\CarrierStatementChanged;
use App\Models\CarrierDesk;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierStatement;
use App\Models\CarrierStatementLine;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\CostsOfACarrier;
use App\Services\Fulfillment\Depots\MoneyOfACarrier;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Takes the statements of a shipping company. A file is shown before it counts, counts once however often and under whatever name it is brought, and can be taken
 * back. A line another statement told before is marked and not counted again. Nothing here settles an order or moves money.
 */
class StatementsOfACarrier
{
    public const SWITCH = 'takes_statements';

    public function __construct(
        private readonly CarrierDesks $desks,
        private readonly MoneyOfACarrier $money,
        private readonly CostsOfACarrier $costs,
        private readonly TransfersOfAStatement $transfers,
        private readonly AuditLogger $audit,
        private readonly StandingOfAccounts $standing,
    ) {
    }

    /**
     * Reads a file and keeps what it says for somebody to look at. Nothing counts yet.
     *
     * @throws NotDone
     */
    public function preview(string $provider, string $accountKey, string $file, string $fileName, ?bool $isDayFirst = null, bool $feesAreKept = false, ?int $by = null): CarrierStatement
    {
        $desk = $this->deskThatReads($provider, $accountKey);
        ['names' => $names, 'lines' => $lines] = SheetOfACarrier::read($file, $desk->money_currency, $isDayFirst);
        if ($lines === []) {
            throw new NotDone(translate('this_file_has_no_amounts'));
        }

        return $this->keep($provider, $accountKey, $lines, $names, $fileName, $feesAreKept, $by);
    }

    /**
     * The same for lines another reader has read already: each with `row_number`, `kind`, `component`, `amount`, `currency`, the references, `day` and `state`.
     *
     * @param list<array<string, mixed>> $lines
     */
    public function keep(string $provider, string $accountKey, array $lines, array $names, string $fileName, bool $feesAreKept, ?int $by): CarrierStatement
    {
        $this->deskThatReads($provider, $accountKey);
        $rows = collect($lines)->map(static fn (array $line): string => (string) json_encode(Arr::except($line, ['row_number', 'state']), JSON_UNESCAPED_UNICODE))->sort()->values();
        $fingerprint = hash('sha256', $rows->implode("\n"));

        return DB::transaction(function () use ($provider, $accountKey, $lines, $names, $fileName, $feesAreKept, $by, $fingerprint): CarrierStatement {
            $this->lockTheDesk($provider, $accountKey);
            $known = CarrierStatement::query()->ofAccount($provider, $accountKey)->where('fingerprint', $fingerprint)->whereIn('state', [CarrierStatement::PREVIEW, CarrierStatement::TAKEN])->first();
            if ($known?->state === CarrierStatement::TAKEN) {
                throw new NotDone(translate('this_file_was_taken_already') . ' #' . $known->id);
            }
            if ($known !== null) {
                $known->update(['fees_are_kept_from_the_cash' => $feesAreKept]);

                return $known;
            }
            $days = array_filter(array_column($lines, 'day'));
            $statement = CarrierStatement::create([
                'provider' => $provider, 'account_key' => $accountKey, 'file_name' => mb_substr($fileName, 0, 190), 'fingerprint' => $fingerprint, 'state' => CarrierStatement::PREVIEW,
                'fees_are_kept_from_the_cash' => $feesAreKept, 'first_day' => $days === [] ? null : min($days), 'last_day' => $days === [] ? null : max($days), 'names' => $names, 'brought_by' => $by,
            ]);
            foreach (collect($lines)->map(fn (array $line): array => $line + [
                'carrier_statement_id' => $statement->id, 'identity' => self::identityOf($line), 'created_at' => now(), 'updated_at' => now(),
                'provider_fulfillment_id' => $this->money->parcelOf($provider, $accountKey, $line['order_reference'], $line['shipment_reference'])?->id,
            ])->chunk(200) as $some) {
                CarrierStatementLine::insert($some->values()->all());
            }

            return $statement;
        });
    }

    /** Somebody looked at it and says that it counts. */
    public function take(CarrierStatement $statement, ?int $by): CarrierStatement
    {
        $desk = $this->deskThatReads($statement->provider, $statement->account_key);
        $touched = DB::transaction(function () use ($statement, $desk, $by): Collection {
            $this->lockTheDesk($statement->provider, $statement->account_key);
            $statement->refresh();
            if ($statement->state !== CarrierStatement::PREVIEW) {
                throw new NotDone(translate('this_is_settled_already'));
            }
            $statement->fill(['state' => CarrierStatement::TAKEN, 'in_force' => $statement->fingerprint, 'taken_at' => now(), 'taken_by' => $by])->save();

            $lines = $statement->lines()->orderBy('row_number')->orderBy('id')->get();
            $before = $this->countedBefore($statement, $lines);
            foreach ($lines->where('state', CarrierStatementLine::WAITS) as $line) {
                $line->provider_fulfillment_id ??= $this->money->parcelOf($statement->provider, $statement->account_key, $line->order_reference, $line->shipment_reference)?->id;
                $same = $this->takeTheSame($before, $line);
                $same === null ? $this->count($statement, $line, $desk) : $line->fill(['state' => CarrierStatementLine::REPEATED, 'repeats_line_id' => $same->id]);
                $line->save();
            }
            $this->transfers->write($statement, $lines);
            $this->audit->record(action: 'carrier_statement.taken', subject: $statement, after: $statement->only(['provider', 'account_key', 'file_name', 'fingerprint']));

            return $lines->pluck('provider_fulfillment_id')->filter()->unique();
        }, attempts: 3);
        $this->book($desk, $touched);
        event(new CarrierStatementChanged((int) $statement->id, isTaken: true));

        return $statement->refresh();
    }

    /** A statement that was wrong is taken back with all it did. One that a later statement leans on stays until that one is taken back. */
    public function takeBack(CarrierStatement $statement, string $because, ?int $by): void
    {
        $touched = DB::transaction(function () use ($statement, $because, $by): Collection {
            $this->lockTheDesk($statement->provider, $statement->account_key);
            $statement->refresh();
            if ($statement->state !== CarrierStatement::TAKEN) {
                throw new NotDone(translate('this_is_settled_already'));
            }
            $later = CarrierStatementLine::query()->whereIn('repeats_line_id', $statement->lines()->select('id'))->value('carrier_statement_id');
            if ($later !== null) {
                throw new NotDone(translate('a_later_statement_repeats_lines_of_this_one') . ' #' . $later);
            }
            $lines = $statement->lines()->get();
            CarrierMoneyLine::query()->ofAccount($statement->provider, $statement->account_key)->where('told_by', CarrierMoneyLine::STATEMENT)
                ->whereIn('external_key', $lines->pluck('counted_key')->filter())->delete();
            $this->transfers->withdraw($statement);
            $statement->lines()->update(['counted_key' => null, 'repeats_line_id' => null]);
            $statement->fill(['state' => CarrierStatement::TAKEN_BACK, 'in_force' => null, 'taken_back_at' => now(), 'taken_back_by' => $by, 'taken_back_because' => mb_substr($because, 0, 500)])->save();
            $this->audit->record(action: 'carrier_statement.taken_back', subject: $statement, after: ['because' => $because]);

            return $lines->pluck('provider_fulfillment_id')->filter()->unique();
        }, attempts: 3);
        foreach ($touched as $parcelId) {
            $this->costs->giveBackWhatNoLineTells((int) $parcelId);
        }
        $this->book($this->desks->of($statement->provider, $statement->account_key), $touched);
        event(new CarrierStatementChanged((int) $statement->id, isTaken: false));
    }

    /** What was only looked at leaves nothing behind. */
    public function throwAway(CarrierStatement $statement): void
    {
        DB::transaction(function () use ($statement): void {
            $this->lockTheDesk($statement->provider, $statement->account_key);
            if ($statement->refresh()->state !== CarrierStatement::PREVIEW) {
                throw new NotDone(translate('this_is_settled_already'));
            }
            $statement->lines()->delete();
            $statement->delete();
        });
    }

    /** @throws NotDone where the switch is off, or the owner did not give the account this role */
    private function deskThatReads(string $provider, string $accountKey): CarrierDesk
    {
        $desk = $this->desks->mustBeOn($provider, $accountKey, self::SWITCH);
        $why = $this->standing->ofConfig($this->desks->account($provider, $accountKey))->whyNotInRole(CarrierRole::ReadingStatements, null);

        return $why === [] ? $desk : throw new NotDone((new NotAllowed($why))->getMessage());
    }

    private function count(CarrierStatement $statement, CarrierStatementLine $line, CarrierDesk $desk): void
    {
        $line->state = CarrierStatementLine::COUNTED;
        if ($line->kind === CarrierStatementLine::NET) {
            return;
        }
        $line->counted_key = $line->identity . ':' . $line->id;
        $isPaidElsewhere = $line->component !== null && ($desk->paid_through !== null || in_array($line->component, $desk->fees_in_package ?? [], true));
        CarrierMoneyLine::create([
            'provider' => $statement->provider, 'account_key' => $statement->account_key, 'told_by' => CarrierMoneyLine::STATEMENT, 'external_key' => $line->counted_key,
            'kind' => $isPaidElsewhere ? CarrierMoneyLine::COVERED : $line->kind, 'component' => $line->component, 'amount' => $line->amount, 'currency' => $line->currency,
            'order_reference' => $line->order_reference, 'shipment_reference' => $line->shipment_reference, 'bill_number' => 'S' . $statement->id,
            'provider_fulfillment_id' => $line->provider_fulfillment_id, 'order_id' => $line->parcel?->order_id, 'happened_at' => $line->day ?? $statement->last_day ?? now(),
        ]);
    }

    /** @return Collection<string, Collection<int, CarrierStatementLine>> what other statements that count have told, by what it is */
    private function countedBefore(CarrierStatement $statement, Collection $lines): Collection
    {
        return $lines->pluck('identity')->unique()->chunk(500)
            ->flatMap(static fn (Collection $some): Collection => CarrierStatementLine::query()->whereIn('identity', $some)->where('state', CarrierStatementLine::COUNTED)->where('kind', '<>', CarrierStatementLine::NET)
                ->whereIn('carrier_statement_id', CarrierStatement::query()->ofAccount($statement->provider, $statement->account_key)->where('state', CarrierStatement::TAKEN)->whereKeyNot($statement->id)->select('id'))->orderBy('id')->get())
            ->groupBy('identity');
    }

    /** The line that told the same: with the same transfer, or while one of the two names none. Two transfers of one parcel are two payments. Each is taken once. */
    private function takeTheSame(Collection $before, CarrierStatementLine $line): ?CarrierStatementLine
    {
        $known = $before->get($line->identity, collect());
        $same = $known->first(static fn (CarrierStatementLine $told): bool => $told->transfer_reference === $line->transfer_reference)
            ?? $known->first(static fn (CarrierStatementLine $told): bool => $told->transfer_reference === null || $line->transfer_reference === null);
        $same === null || $before->put($line->identity, $known->reject(static fn (CarrierStatementLine $told): bool => $told->is($same)));

        return $same;
    }

    private function book(CarrierDesk $desk, Collection $parcels): void
    {
        if ($desk->books_costs) {
            $parcels->each(fn (int $parcelId): int => $this->costs->book($parcelId));
        }
    }

    /** Two statements of one account are never taken at the same moment. */
    private function lockTheDesk(string $provider, string $accountKey): void
    {
        CarrierDesk::query()->where('provider', $provider)->where('account_key', $accountKey)->lockForUpdate()->value('id');
    }

    /** @param array<string, mixed> $line */
    private static function identityOf(array $line): string
    {
        return hash('sha256', implode('|', [$line['order_reference'], $line['shipment_reference'], $line['kind'], $line['component'], Money::of($line['amount'])->toStorage(), $line['currency'], $line['day']]));
    }
}
