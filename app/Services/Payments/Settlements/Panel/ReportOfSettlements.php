<?php

namespace App\Services\Payments\Settlements\Panel;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementShare;
use App\Models\PaymentSettlementTie;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Settlements\Enums\ItemKind;
use App\Services\Payments\Settlements\Enums\LineKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What came of the payments, by shop, account, gateway, way of paying, lender, company or month. Attempts are counted apart from orders, and every currency
 * stands by itself. What the provider took is its own figure where a statement gives one, and what was expected where none does; the two are never added for
 * one payment. It holds nothing of a customer.
 */
final class ReportOfSettlements
{
    public const BY = ['market', 'company', 'account', 'gateway', 'way', 'programme', 'month'];

    private const COLUMNS = ['company' => 'company_id', 'account' => 'merchant_account_id'];

    private const OF_AN_ATTEMPT = ['company' => 'company_id', 'account' => 'account_id', 'month' => 'substr(created_at, 1, 7)'];

    private const CURRENCY = 'COALESCE(payment_settlement_items.settled_currency, payment_settlement_items.paid_currency)';

    private const ITEM = 'payment_settlement_items.';

    public function __construct(private readonly SettlementList $list, private readonly SettlementsInSight $sight, private readonly EngineTables $tables)
    {
    }

    /** @return Collection<string, LineOfTheReport> by what the lines are parted by; the key is empty where nobody said */
    public function of(SettlementQuestion $asked, string $by): Collection
    {
        $money = $this->money($asked, $by);
        $counts = $this->counts($asked, $by);
        $attempts = $this->attempts($asked, $by);

        return collect([...$money->keys(), ...$counts->keys(), ...($attempts?->keys() ?? [])])->map(strval(...))->unique()->sort()->values()->mapWithKeys(static fn (string $key): array => [$key => new LineOfTheReport(
            key: $key,
            attempts: $attempts === null ? null : (int) ($attempts[$key]['attempts'] ?? 0),
            waiting: $attempts === null ? null : (int) ($attempts[$key]['waiting'] ?? 0),
            waitingFor: $attempts[$key]['waiting_for'] ?? [],
            payments: (int) ($counts[$key]->payments ?? 0),
            orders: (int) ($counts[$key]->orders ?? 0),
            money: $money[$key] ?? [],
        )]);
    }

    /** @return Collection<string, array<string, array<string, Money|int>>> */
    private function money(SettlementQuestion $asked, string $by): Collection
    {
        $part = self::part($by);
        $settled = 'COALESCE(settled_amount, CASE WHEN settled_currency IS NULL THEN paid_amount END)';
        $table = [];
        $put = static function (string $name, Collection $rows) use (&$table): void {
            foreach ($rows->whereNotNull('total') as $row) {
                $table[(string) $row->part][$row->code][$name] = (string) $row->total;
            }
        };
        $items = fn (string $sum, ?callable $narrow = null): Collection => $this->list->payments($asked)->tap($narrow ?? static fn () => null)
            ->toBase()->selectRaw("{$part} as part, " . self::CURRENCY . " as code, {$sum} as total")->groupByRaw("{$part}, " . self::CURRENCY)->get();
        $beside = fn (Builder $rows, string $sum): Collection => $rows->join('payment_settlement_items', self::ITEM . 'id', '=', $rows->qualifyColumn('item_id'))
            ->whereIn('item_id', $this->list->payments($asked)->select('id'))->whereColumn($rows->qualifyColumn('currency'), '=', $rows->raw(self::CURRENCY))
            ->toBase()->selectRaw("{$part} as part, " . self::CURRENCY . " as code, {$sum} as total")->groupByRaw("{$part}, " . self::CURRENCY)->get();
        $isStated = fn (Builder $of): Builder => $of->whereHas('ties', static fn (Builder $ties) => $ties->counted()->whereIn('kind', self::mainLines()));
        $isNotStated = fn (Builder $of): Builder => $of->whereDoesntHave('ties', static fn (Builder $ties) => $ties->counted()->whereIn('kind', self::mainLines()));
        $kinds = static fn (callable $which): array => array_map(static fn (LineKind $kind): string => $kind->value, array_values(array_filter(LineKind::cases(), $which)));
        $ofFees = $kinds(static fn (LineKind $kind): bool => $kind->isFee() || $kind === LineKind::FeeTax);

        $put('collected', $items("SUM({$settled})", static fn (Builder $of) => $of->where('kind', ItemKind::Collected->value)));
        $put('given_back', $items("SUM({$settled})", static fn (Builder $of) => $of->where('kind', ItemKind::GivenBack->value)));
        $put('without_amount', $items("SUM(CASE WHEN {$settled} IS NULL THEN 1 ELSE 0 END)"));
        $put('expected_fees', $items('SUM(expected_fee + expected_fee_tax)', $isNotStated));
        $put('without_fee', $items('SUM(CASE WHEN expected_fee IS NULL OR expected_fee_tax IS NULL THEN 1 ELSE 0 END)', $isNotStated));
        $put('expected_net', $items('SUM(expected_net)', $isNotStated));
        $put('differing', $items('COUNT(*)', static fn (Builder $of) => $of->whereHas('differences', static fn (Builder $rows) => SettlementList::open($rows))));
        $put('stated_fees', $beside(PaymentSettlementTie::query()->counted()->whereIn('payment_settlement_ties.kind', $ofFees)->whereIn('item_id', $isStated($this->list->payments($asked))->select('id')), 'SUM(payment_settlement_ties.amount)'));
        $put('stated_net', $beside(PaymentSettlementTie::query()->counted()->whereIn('item_id', $isStated($this->list->payments($asked))->select('id')), 'SUM(payment_settlement_ties.amount)'));
        $put('held', $beside(PaymentSettlementTie::query()->counted()->whereIn('payment_settlement_ties.kind', $kinds(static fn (LineKind $kind): bool => $kind->isHeldMoney())), 'SUM(payment_settlement_ties.amount)'));
        $put('arrived', $beside(PaymentSettlementShare::query(), 'SUM(payment_settlement_shares.arrived)'));

        return collect($table)->map(static fn (array $currencies): array => collect($currencies)->sortKeys()->map(static function (array $sums): array {
            $of = static fn (string $name): Money => Money::of((string) ($sums[$name] ?? '0'))->round(6);

            return [
                'collected' => $of('collected'),
                'given_back' => $of('given_back')->negated(),
                'fees' => $of('expected_fees')->minus($of('stated_fees')),
                'arrived' => $of('arrived'),
                'owed' => $of('expected_net')->plus($of('stated_net'))->minus($of('arrived')),
                // Money the provider keeps back for a time. It is neither a fee nor part of what is still to arrive.
                'held' => $of('held')->negated(),
                'differing' => (int) ($sums['differing'] ?? 0),
                'not_known' => max((int) ($sums['without_amount'] ?? 0), (int) ($sums['without_fee'] ?? 0)),
            ];
        })->all());
    }

    /** @return Collection<string, object> */
    private function counts(SettlementQuestion $asked, string $by): Collection
    {
        $part = self::part($by);

        return $this->list->payments($asked)->where('kind', ItemKind::Collected->value)->toBase()
            ->selectRaw("{$part} as part, COUNT(*) as payments, COUNT(DISTINCT order_id) as orders")->groupByRaw($part)->get()->keyBy(static fn (object $row): string => (string) $row->part);
    }

    /** Null where the attempts do not say what was asked for. @return Collection<string, array<string, mixed>>|null */
    private function attempts(SettlementQuestion $asked, string $by): ?Collection
    {
        $asksForAWay = array_filter(['way' => $asked->way ?? ($by === 'way' ? true : null), 'programme' => $asked->programme ?? ($by === 'programme' ? true : null)]);
        $isSilent = collect($asksForAWay)->keys()->contains(fn (string $column): bool => !$this->tables->hasColumn('payment_attempts', $column));
        if (!$this->tables->has('payment_attempts') || $isSilent || $asked->search !== null || $asked->state !== null) {
            return null;
        }
        $part = self::OF_AN_ATTEMPT[$by] ?? $by;
        $undecided = array_map(static fn (PaymentState $state): string => $state->value, array_values(array_filter(PaymentState::cases(), static fn (PaymentState $state): bool => $state->isUndecided())));
        $marks = implode(', ', array_fill(0, count($undecided), '?'));
        $attempts = $this->sight->narrow(PaymentAttempt::query())->where('environment', $asked->isOfATest ? '<>' : '=', 'live')
            ->when($asked->market, static fn (Builder $of, string $market) => $of->where('market', $market))
            ->when($asked->company, static fn (Builder $of, int $company) => $of->where('company_id', $company))
            ->when($asked->account, static fn (Builder $of, int $account) => $of->where('account_id', $account))
            ->when($asked->gateway, static fn (Builder $of, string $gateway) => $of->where('gateway', $gateway))
            ->when($asked->way, static fn (Builder $of, string $way) => $of->where('way', $way))
            ->when($asked->programme, static fn (Builder $of, string $programme) => $of->where('programme', $programme))
            ->when($asked->currency, static fn (Builder $of, string $currency) => $of->where('currency', $currency))
            ->when($asked->from, static fn (Builder $of, string $day) => $of->whereDate('created_at', '>=', $day))
            ->when($asked->until, static fn (Builder $of, string $day) => $of->whereDate('created_at', '<=', $day))
            ->toBase()->selectRaw("{$part} as part, currency, COUNT(*) as attempts, SUM(CASE WHEN state IN ({$marks}) THEN 1 ELSE 0 END) as waiting,
                SUM(CASE WHEN state IN ({$marks}) THEN CAST(amount AS DECIMAL(24, 6)) ELSE 0 END) as amount", [...$undecided, ...$undecided])->groupByRaw("{$part}, currency")->get();

        return $attempts->groupBy(static fn (object $row): string => (string) $row->part)->map(static fn (Collection $rows): array => [
            'attempts' => $rows->sum('attempts'),
            'waiting' => $rows->sum('waiting'),
            'waiting_for' => $rows->where('waiting', '>', 0)->mapWithKeys(static fn (object $row): array => [$row->currency => Money::of((string) $row->amount)->round(6)])->all(),
        ]);
    }

    private static function part(string $by): string
    {
        $column = self::COLUMNS[$by] ?? $by;

        return $by === 'month' ? 'substr(' . self::ITEM . 'happened_on, 1, 7)' : self::ITEM . $column;
    }

    /** @return list<string> */
    private static function mainLines(): array
    {
        return array_map(static fn (ItemKind $kind): string => $kind->mainLine()->value, ItemKind::cases());
    }
}
