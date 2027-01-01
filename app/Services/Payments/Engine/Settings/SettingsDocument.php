<?php

namespace App\Services\Payments\Engine\Settings;

use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentWayPlace;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Routing\WaysOfAnAssignment;
use App\Services\Payments\GatewayAccountRegistry;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which accounts are on, the assignments and the offers as one document: how a version is stored, compared and put in force. An account is named by its
 * number, so no key and no secret can be in one. An account the document does not name stays as it is.
 *
 * Written the same way whoever wrote it, so that two documents that say the same are the same text.
 */
#[Singleton]
final class SettingsDocument
{
    public const ACCOUNT_KEY = ['account_id'];

    public const ASSIGNMENT_KEY = ['account_id', 'market', 'company_id', 'currency'];

    public const OFFER_KEY = ['gateway', 'market', 'currency', 'channel'];

    /** A way belongs to an assignment, and is named by it. */
    public const WAY_KEY = [...self::ASSIGNMENT_KEY, 'kind', 'programme', 'plan'];

    public const PLACE_KEY = ['market', 'kind', 'programme'];

    /** A document written before there were ways, or by a page that knows nothing of them, leaves them as they stand. */
    private const LEFT_AS_THEY_STAND = ['ways' => [PaymentAccountWay::class, 'payment_account_ways'], 'places' => [PaymentWayPlace::class, 'payment_way_places']];

    private const WAY = [
        'account_id' => 0, 'market' => '', 'company_id' => 0, 'currency' => '', 'kind' => '', 'programme' => '', 'plan' => '', 'pays' => false, 'shows' => false, 'refunds' => true,
        'min_amount' => null, 'max_amount' => null, 'priority' => WaysOfAnAssignment::PRIORITY, 'integration' => null, 'hold_hours' => null,
    ];

    private const ASSIGNMENT = [
        'account_id' => 0, 'gateway' => '', 'market' => '', 'company_id' => 0, 'currency' => '', 'channels' => [], 'methods' => [], 'min_amount' => null, 'max_amount' => null,
        'priority' => 100, 'is_on' => false, 'starts_at' => null, 'ends_at' => null, 'settlement_currency' => null, 'contract_reference' => null,
        'order_countries' => [], 'products' => [], 'closed_categories' => [], 'branch_code' => null,
    ];

    private const OFFER = [
        'gateway' => '', 'market' => '', 'currency' => '', 'channel' => '', 'is_on' => false, 'environment' => null, 'names' => [], 'position' => null, 'is_default' => false,
    ];

    private const CODES = ['market', 'currency', 'settlement_currency'];

    public function __construct(private readonly EngineTables $tables, private readonly GatewayAccountRegistry $registry)
    {
    }

    /** @return array{accounts: list<array<string, mixed>>, assignments: list<array<string, mixed>>, offers: list<array<string, mixed>>} */
    public function inForce(): array
    {
        return $this->written([
            'accounts' => $this->accounts(),
            'assignments' => $this->rows(PaymentAccountAssignment::class, 'payment_account_assignments'),
            'offers' => $this->rows(PaymentGatewayOffer::class, 'payment_gateway_offers'),
        ]);
    }

    /**
     * @param array<string, mixed> $document as a page or a version holds it
     * @return array{accounts: list<array<string, mixed>>, assignments: list<array<string, mixed>>, offers: list<array<string, mixed>>}
     */
    public function written(array $document): array
    {
        foreach (self::LEFT_AS_THEY_STAND as $part => $stored) {
            $document[$part] ??= $this->rows(...$stored);
        }

        return [
            'accounts' => self::inOneOrder(rows: array_map($this->account(...), array_values($document['accounts'] ?? [])), key: self::ACCOUNT_KEY),
            'assignments' => self::inOneOrder(rows: array_map($this->assignment(...), array_values($document['assignments'] ?? [])), key: self::ASSIGNMENT_KEY),
            'offers' => self::inOneOrder(rows: array_map($this->offer(...), array_values($document['offers'] ?? [])), key: self::OFFER_KEY),
            'ways' => self::inOneOrder(rows: array_map($this->way(...), array_values($document['ways'])), key: self::WAY_KEY),
            'places' => self::inOneOrder(rows: array_map($this->place(...), array_values($document['places'])), key: self::PLACE_KEY),
        ];
    }

    /**
     * Puts a document in force. An assignment keeps its number, because attempts and settlements point at it: one that is not in the document is switched
     * off and not deleted.
     *
     * @param array{accounts: list<array<string, mixed>>, assignments: list<array<string, mixed>>, offers: list<array<string, mixed>>} $document
     */
    public function putInForce(array $document): void
    {
        foreach ($document['accounts'] as $row) {
            PaymentGatewayAccount::query()->whereKey($row['account_id'])->where(['governed_by_assignments' => true, 'status' => !$row['is_on']])
                ->update(['status' => $row['is_on'], 'updated_at' => now()]);
        }
        $this->registry->flush();
        $keep = array_map(static function (array $row): int {
            return (int) PaymentAccountAssignment::query()->updateOrCreate(array_intersect_key($row, array_flip(self::ASSIGNMENT_KEY)), $row)->id;
        }, $document['assignments']);
        PaymentAccountAssignment::query()->whereNotIn('id', $keep)->where('is_on', true)->update(['is_on' => false, 'updated_at' => now()]);

        $keep = array_map(static function (array $row): int {
            return (int) PaymentGatewayOffer::query()->updateOrCreate(array_intersect_key($row, array_flip(self::OFFER_KEY)), $row)->id;
        }, $document['offers']);
        DB::table('payment_gateway_offers')->whereNotIn('id', $keep)->delete();
        // Nothing points at these rows: what an attempt was begun with stands on the attempt.
        if ($this->tables->has('payment_account_ways', 'payment_way_places')) {
            PaymentAccountWay::query()->whereNotIn('id', self::stored(model: PaymentAccountWay::class, rows: $document['ways'], key: self::WAY_KEY))->delete();
            PaymentWayPlace::query()->whereNotIn('id', self::stored(model: PaymentWayPlace::class, rows: $document['places'], key: self::PLACE_KEY))->delete();
        }
    }

    /** @param class-string<Model> $model @param list<array<string, mixed>> $rows @param list<string> $key @return list<int> their numbers */
    private static function stored(string $model, array $rows, array $key): array
    {
        return array_map(static fn (array $row): int => (int) $model::query()->updateOrCreate(array_intersect_key($row, array_flip($key)), $row)->id, $rows);
    }

    /**
     * The assignments as the choice reads them, by their place in the document.
     *
     * @param array{assignments: list<array<string, mixed>>} $document
     * @return Collection<int, PaymentAccountAssignment>
     */
    public function assignmentsOf(array $document): Collection
    {
        return collect($document['assignments'])->map(static fn (array $row): PaymentAccountAssignment => new PaymentAccountAssignment($row));
    }

    /**
     * @param array{offers: list<array<string, mixed>>} $document
     * @return Collection<string, Collection<int, PaymentGatewayOffer>> the rows of this market and those of all of them, by gateway
     */
    public function offersOf(array $document, string $market): Collection
    {
        return collect($document['offers'])->whereIn('market', ['', $market])->map(static fn (array $row): PaymentGatewayOffer => new PaymentGatewayOffer($row))->groupBy('gateway');
    }

    /**
     * @param array{ways: list<array<string, mixed>>} $document
     * @return Collection<int, PaymentAccountWay>
     */
    public function waysOf(array $document, ?string $market = null): Collection
    {
        return collect($document['ways'])->when($market !== null, static fn (Collection $rows) => $rows->where('market', $market))
            ->map(static fn (array $row): PaymentAccountWay => new PaymentAccountWay($row))->values();
    }

    /**
     * @param array{places: list<array<string, mixed>>} $document
     * @return Collection<int, PaymentWayPlace> of this market and of all of them, those of the market last
     */
    public function placesOf(array $document, string $market): Collection
    {
        return collect($document['places'])->whereIn('market', ['', $market])->map(static fn (array $row): PaymentWayPlace => new PaymentWayPlace($row))->sortBy('market')->values();
    }

    /** @param array<string, mixed> $row @param list<string> $key */
    public static function nameOf(array $row, array $key): string
    {
        return implode('|', array_map(static fn (string $column): string => (string) $row[$column], $key));
    }

    /** @param class-string<Model> $model @return list<array<string, mixed>> */
    private function rows(string $model, string $table): array
    {
        return $this->tables->has($table) ? $model::query()->orderBy('id')->get()->map->attributesToArray()->all() : [];
    }

    /** @return list<array<string, mixed>> */
    private function accounts(): array
    {
        return $this->tables->hasColumn('payment_gateway_accounts', 'governed_by_assignments')
            ? PaymentGatewayAccount::query()->where('governed_by_assignments', true)->pluck('status', 'id')
                ->map(static fn (mixed $isOn, int $id): array => ['account_id' => $id, 'is_on' => $isOn])->values()->all()
            : [];
    }

    /** @param array<string, mixed> $given @return array<string, mixed> */
    private function account(array $given): array
    {
        return ['account_id' => (int) ($given['account_id'] ?? 0), 'is_on' => (bool) ($given['is_on'] ?? false)];
    }

    /** @param array<string, mixed> $given @return array<string, mixed> */
    private function assignment(array $given): array
    {
        $row = $this->clean(given: $given, columns: self::ASSIGNMENT);
        foreach (['channels', 'methods', 'order_countries', 'products'] as $list) {
            $row[$list] = array_values(array_unique(array_map(strval(...), (array) $row[$list])));
            sort($row[$list]);
        }
        $row['order_countries'] = array_map(strtoupper(...), $row['order_countries']);
        $row['closed_categories'] = array_values(array_unique(array_map(intval(...), (array) $row['closed_categories'])));
        sort($row['closed_categories']);
        $row['branch_code'] = trim((string) $row['branch_code']) ?: null;
        foreach (['min_amount', 'max_amount'] as $amount) {
            $row[$amount] = self::amount($row[$amount]);
        }
        foreach (['starts_at', 'ends_at'] as $moment) {
            $row[$moment] = blank($row[$moment]) ? null : Carbon::parse($row[$moment])->setTimezone(config('app.timezone'))->toDateTimeString();
        }

        return [...$row, 'account_id' => (int) $row['account_id'], 'company_id' => (int) $row['company_id'], 'priority' => (int) $row['priority']];
    }

    /** @param array<string, mixed> $given @return array<string, mixed> */
    private function way(array $given): array
    {
        $row = [...self::WAY, ...array_intersect_key($given, self::WAY)];

        return [
            ...$row,
            'account_id' => (int) $row['account_id'],
            'company_id' => (int) $row['company_id'],
            'market' => strtoupper(trim((string) $row['market'])),
            'currency' => strtoupper(trim((string) $row['currency'])),
            ...self::named(row: $row),
            'plan' => trim((string) $row['plan']),
            'pays' => (bool) $row['pays'],
            'shows' => (bool) $row['shows'],
            'refunds' => (bool) $row['refunds'],
            'min_amount' => self::amount($row['min_amount']),
            'max_amount' => self::amount($row['max_amount']),
            'priority' => (int) $row['priority'],
            'integration' => trim((string) $row['integration']) ?: null,
            // What is no number stays as it was written, for the check to say so.
            'hold_hours' => blank($row['hold_hours']) ? null : (ctype_digit((string) $row['hold_hours']) ? (int) $row['hold_hours'] : (string) $row['hold_hours']),
        ];
    }

    /** @param array<string, mixed> $given @return array<string, mixed> */
    private function place(array $given): array
    {
        return ['market' => strtoupper(trim((string) ($given['market'] ?? ''))), ...self::named(row: $given), 'position' => (int) ($given['position'] ?? 0)];
    }

    /** @param array<string, mixed> $row @return array{kind: string, programme: string} */
    private static function named(array $row): array
    {
        return ['kind' => trim((string) ($row['kind'] ?? '')), 'programme' => strtolower(trim((string) ($row['programme'] ?? '')))];
    }

    /** @param array<string, mixed> $given @return array<string, mixed> */
    private function offer(array $given): array
    {
        $row = $this->clean(given: $given, columns: self::OFFER);
        $row['names'] = array_filter(array_map(static fn (mixed $name): string => trim((string) $name), (array) $row['names']));
        ksort($row['names']);

        return [
            ...$row,
            'currency' => (string) $row['currency'],
            'channel' => (string) $row['channel'],
            'position' => blank($row['position']) ? null : (int) $row['position'],
            'is_default' => (bool) $row['is_default'],
        ];
    }

    /** @param array<string, mixed> $given @param array<string, mixed> $columns @return array<string, mixed> */
    private function clean(array $given, array $columns): array
    {
        $row = [...$columns, ...array_intersect_key($given, $columns)];
        foreach (self::CODES as $code) {
            if (array_key_exists($code, $row)) {
                $row[$code] = strtoupper(trim((string) $row[$code])) ?: ($columns[$code]);
            }
        }

        return [...$row, 'gateway' => trim((string) $row['gateway']), 'is_on' => (bool) $row['is_on']];
    }

    /** An amount that is none stays as it was written, for {@see ChecksSettings} to say so. */
    private static function amount(mixed $amount): ?string
    {
        if (blank($amount)) {
            return null;
        }
        try {
            return (string) BigDecimal::of((string) $amount)->strippedOfTrailingZeros();
        } catch (MathException) {
            return (string) $amount;
        }
    }

    /** @param list<array<string, mixed>> $rows @param list<string> $key @return list<array<string, mixed>> */
    private static function inOneOrder(array $rows, array $key): array
    {
        usort($rows, static fn (array $one, array $other): int => strnatcmp(self::nameOf($one, $key), self::nameOf($other, $key)));

        return $rows;
    }
}
