<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectFile;
use App\Models\DirectFileRow;
use App\Models\DirectParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\ShipmentTracker;
use App\Services\Fulfillment\Support\AppTime;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Files a person brings from a carrier: numbers of waybills, steps of parcels, and statements of collected cash. A file is looked at first, row by row, and
 * nothing changes by looking; taken, it is taken once, and a row that came in another file before is known.
 *
 * The columns are ours. They are not the company's template, which nobody here has seen. A statement is kept as the carrier wrote it, beside what the parcel
 * was to collect; it makes no entry in any book, and a parcel that was delivered is not money that arrived.
 */
class DirectFileDesk
{
    public const WAYBILLS = 'waybills';
    public const STEPS = 'steps';
    public const STATEMENT = 'statement';

    public const COLUMNS = [
        self::WAYBILLS => ['reference', 'waybill_number'],
        self::STEPS => ['waybill_number', 'state', 'happened_at'],
        self::STATEMENT => ['statement_number', 'waybill_number', 'collected', 'fees', 'transferred', 'currency', 'transferred_on'],
    ];

    /** The states a person may write, each one of ours. */
    public const STATES = ['processing', 'in_transit', 'out_for_delivery', 'delivery_postponed', 'delivery_failed', 'partially_delivered', 'delivered', 'returned'];

    public const NEW = 'new';
    public const REPEATED = 'repeated';
    public const UNKNOWN_PARCEL = 'unknown_parcel';
    public const CONFLICT = 'conflict';
    public const UNREADABLE = 'unreadable';
    /** Taken like a new one, and shown to somebody: the cash is not what the parcel was to collect. */
    public const DIFFERS = 'differs';

    public function __construct(private readonly ShipmentTracker $tracker, private readonly CarrierDesks $desks)
    {
    }

    /** An empty file with the columns. */
    public function template(string $kind, string $path): void
    {
        SheetsOfACarrier::write($path, self::COLUMNS[$kind], []);
    }

    /** What the file would do. @throws DirectRefusal where it is not such a file, or was taken already */
    public function look(ProviderConfig $account, string $kind, string $path, string $name, ?int $by = null): DirectFile
    {
        $this->mustBeReadHere($account, $kind);
        $rows = SheetsOfACarrier::read($path, self::COLUMNS[$kind]);
        $key = ['provider' => $account->provider->code(), 'account_id' => $account->accountId, 'kind' => $kind, 'fingerprint' => hash_file('sha256', $path)];
        $file = DirectFile::where($key)->first();
        if ($file?->state === DirectFile::TAKEN) {
            throw DirectRefusal::because('direct_file_was_taken_already');
        }

        return DB::transaction(function () use ($account, $kind, $name, $by, $rows, $key, $file): DirectFile {
            $file ??= DirectFile::create($key + ['name' => mb_substr($name, 0, 191), 'made_by' => $by]);
            $file->update(['rows_read' => count($rows)]);
            $file->rows()->delete();
            $seen = [];
            foreach ($rows as $at => $row) {
                $facts = $this->factsOf($account, $kind, $row);
                $once = self::onceOf($account, $kind, $facts);
                if (in_array($facts['verdict'], [self::NEW, self::DIFFERS], true) && (isset($seen[$once]) || DirectFileRow::where('taken_once', $once)->exists())) {
                    $facts['verdict'] = self::REPEATED;
                }
                $seen[$once] = true;
                DirectFileRow::create($facts + ['direct_file_id' => $file->id, 'line' => $at + 2]);
            }

            return $file->refresh();
        });
    }

    /** Takes the rows that were new when the file was looked at and still are. @return int how many were taken */
    public function take(DirectFile $file, ProviderConfig $account, ?int $by = null): int
    {
        if ($file->provider !== $account->provider->code() || $file->account_id !== $account->accountId) {
            throw DirectRefusal::because('provider_account_missing');
        }
        $this->mustBeReadHere($account, $file->kind);

        return DB::transaction(function () use ($file, $account, $by): int {
            $file = DirectFile::whereKey($file->id)->lockForUpdate()->firstOrFail();
            if ($file->state === DirectFile::TAKEN) {
                throw DirectRefusal::because('direct_file_was_taken_already');
            }
            $taken = 0;
            foreach ($file->rows()->whereIn('verdict', [self::NEW, self::DIFFERS])->orderBy('happened_at')->orderBy('line')->get() as $row) {
                $once = self::onceOf($account, $file->kind, $row->getAttributes());
                if (DirectFileRow::where('taken_once', $once)->exists() || !$this->takeRow($file->kind, $row)) {
                    $row->update(['verdict' => DirectFileRow::where('taken_once', $once)->exists() ? self::REPEATED : self::CONFLICT]);
                    continue;
                }
                $row->update(['taken_once' => $once]);
                $taken++;
            }
            $file->update(['state' => DirectFile::TAKEN, 'taken_at' => now(), 'rows_taken' => $taken, 'made_by' => $by ?? $file->made_by]);

            return $taken;
        });
    }

    /** @throws DirectRefusal where the desk of the carrier reads its statements */
    private function mustBeReadHere(ProviderConfig $account, string $kind): void
    {
        if ($kind === self::STATEMENT && $this->desks->readsStatementsOf($account)) {
            throw DirectRefusal::because('the_statements_of_this_account_are_read_at_its_desk');
        }
    }

    private function takeRow(string $kind, DirectFileRow $row): bool
    {
        $parcel = DirectParcel::whereKey($row->direct_parcel_id)->lockForUpdate()->first();
        if ($parcel === null || $kind === self::STATEMENT) {
            return $parcel !== null;
        }
        if ($kind === self::WAYBILLS) {
            if ($parcel->waybill_number !== null || !$this->tracker->linkProviderReference($parcel->provider_fulfillment_id, $parcel->reference, $row->waybill_number, 'by_hand')) {
                return false;
            }
            $parcel->update(['waybill_number' => $row->waybill_number, 'number_state' => DirectParcel::MADE, 'booking_state' => DirectParcel::MADE]);

            return true;
        }

        // The state machine of every other shipment decides here too: an older step, or one after the end, is noted and takes nothing back.
        $this->tracker->applyProviderStatus($parcel->provider_fulfillment_id, FulfillmentStatus::from($row->state_word), $row->happened_at, 'manual', $row->state_word);
        if ($parcel->status_at === null || $row->happened_at->gte($parcel->status_at)) {
            $parcel->update(['status_word' => $row->state_word, 'status_at' => $row->happened_at]);
        }

        return true;
    }

    /** @param array<string, string> $row @return array<string, mixed> the columns of the row, with what was found about it */
    private function factsOf(ProviderConfig $account, string $kind, array $row): array
    {
        $cut = static fn (string $column, int $length): ?string => mb_substr(ltrim($row[$column] ?? '', "'"), 0, $length) ?: null;
        $facts = ['reference' => $cut('reference', 60), 'waybill_number' => $cut('waybill_number', 80)];
        $parcels = DirectParcel::where('provider', $account->provider->code())->where('account_id', $account->accountId)->where('direction', DirectParcel::DELIVERY);
        $parcel = match (true) {
            $kind === self::WAYBILLS => $facts['reference'] === null ? null : $parcels->where('reference', $facts['reference'])->first(),
            default => $facts['waybill_number'] === null ? null : $parcels->where('waybill_number', $facts['waybill_number'])->first(),
        };
        $facts['direct_parcel_id'] = $parcel?->id;

        return match ($kind) {
            self::WAYBILLS => $facts + ['verdict' => $this->verdictOfAWaybill($account, $parcel, $facts['waybill_number'])],
            self::STEPS => $this->stepOf($facts, $parcel, $row),
            self::STATEMENT => $this->lineOfAStatement($facts, $parcel, $row, $cut('statement_number', 80)),
        };
    }

    private function verdictOfAWaybill(ProviderConfig $account, ?DirectParcel $parcel, ?string $number): string
    {
        return match (true) {
            $number === null => self::UNREADABLE,
            $parcel === null => self::UNKNOWN_PARCEL,
            $parcel->waybill_number === $number => self::REPEATED,
            // A second waybill for a parcel that has one is a second parcel at the company, and a number two parcels carry is a mistake of somebody.
            $parcel->channel !== DirectParcel::BY_HAND, $parcel->waybill_number !== null,
            DirectParcel::where('provider', $account->provider->code())->where('account_id', $account->accountId)->where('waybill_number', $number)->exists() => self::CONFLICT,
            default => self::NEW,
        };
    }

    /** @param array<string, mixed> $facts @param array<string, string> $row @return array<string, mixed> */
    private function stepOf(array $facts, ?DirectParcel $parcel, array $row): array
    {
        $state = strtolower($row['state'] ?? '');
        $at = self::moment($row['happened_at'] ?? '');
        $facts += ['state_word' => mb_substr($state, 0, 40) ?: null, 'happened_at' => $at];

        return $facts + ['verdict' => match (true) {
            !in_array($state, self::STATES, true), $at === null, $at->isFuture() => self::UNREADABLE,
            $parcel === null => self::UNKNOWN_PARCEL,
            $parcel->channel !== DirectParcel::BY_HAND => self::CONFLICT,
            default => self::NEW,
        }];
    }

    /** @param array<string, mixed> $facts @param array<string, string> $row @return array<string, mixed> */
    private function lineOfAStatement(array $facts, ?DirectParcel $parcel, array $row, ?string $statement): array
    {
        $amounts = array_map(static fn (string $column): ?float => is_numeric($row[$column] ?? '') ? (float) $row[$column] : null, ['collected' => 'collected', 'fees' => 'fees', 'transferred' => 'transferred']);
        $currency = strtoupper(mb_substr($row['currency'] ?? '', 0, 8));
        $shipment = $parcel === null ? null : ProviderFulfillment::find($parcel->provider_fulfillment_id);
        $facts += $amounts + ['statement_number' => $statement, 'currency' => $currency ?: null, 'transferred_on' => self::moment($row['transferred_on'] ?? '')?->toDateString(), 'expected' => $shipment?->cod_amount];

        return $facts + ['verdict' => match (true) {
            // An amount that is not written is not nought.
            $statement === null, $amounts['collected'] === null, $currency === '' => self::UNREADABLE,
            $shipment === null => self::UNKNOWN_PARCEL,
            $currency !== $shipment->currency => self::CONFLICT,
            abs($amounts['collected'] - (float) $shipment->cod_amount) >= 0.0005 => self::DIFFERS,
            default => self::NEW,
        }];
    }

    /** @param array<string, mixed> $facts */
    private static function onceOf(ProviderConfig $account, string $kind, array $facts): string
    {
        $moment = static fn (mixed $written): string => $written === null ? '' : Carbon::parse($written)->format('Y-m-d H:i:s');

        return hash('sha256', implode('|', [$account->provider->code(), $account->accountId, $kind, ...match ($kind) {
            self::WAYBILLS => [$facts['reference'], $facts['waybill_number']],
            self::STEPS => [$facts['waybill_number'], $facts['state_word'] ?? '', $moment($facts['happened_at'] ?? null)],
            // One parcel stands once in one statement, whatever amount a second copy of the line names.
            self::STATEMENT => [$facts['statement_number'] ?? '', $facts['waybill_number']],
        }]));
    }

    private static function moment(string $written): ?Carbon
    {
        try {
            return preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', $written) === 1 ? AppTime::local(Carbon::parse($written)) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
