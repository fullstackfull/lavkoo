<?php

namespace App\Services\Payments\Settlements\Panel;

use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementShare;
use App\Models\PaymentSettlementTie;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Enums\DifferenceState;
use Illuminate\Database\Eloquent\Builder;

/** The payments and the differences somebody asked for, only of the markets they work in. */
final class SettlementList
{
    public function __construct(private readonly SettlementsInSight $sight)
    {
    }

    /** @return Builder<PaymentSettlementItem> */
    public function payments(SettlementQuestion $asked): Builder
    {
        return $this->sight->narrow(PaymentSettlementItem::query())
            ->where('environment', $asked->isOfATest ? '<>' : '=', 'live')
            ->tap(fn (Builder $items) => $this->whose($items, $asked))
            ->when($asked->way, static fn (Builder $items, string $way) => $items->where('way', $way))
            ->when($asked->programme, static fn (Builder $items, string $programme) => $items->where('programme', $programme))
            ->when($asked->currency, static fn (Builder $items, string $currency) => $items->where(static fn (Builder $either) => $either->where('paid_currency', $currency)->orWhere('settled_currency', $currency)))
            ->when($asked->from, static fn (Builder $items, string $day) => $items->whereDate('happened_on', '>=', $day))
            ->when($asked->until, static fn (Builder $items, string $day) => $items->whereDate('happened_on', '<=', $day))
            ->when($asked->search, static fn (Builder $items, string $search) => $items->where(static fn (Builder $any) => $any
                ->where('provider_reference', $search)->orWhere('attempt_key', $search)->orWhere('payment_key', $search)
                ->when(ctype_digit($search) && strlen($search) < 19, static fn (Builder $order) => $order->orWhere('order_id', $search))
                ->orWhereHas('ties', static fn (Builder $ties) => $ties->counted()->where('statement_key', $search))
                ->orWhereHas('shares', static fn (Builder $shares) => $shares->where('reference', $search)->orWhere('bank_reference', $search))))
            ->when($asked->state, static fn (Builder $items, string $state) => match ($state) {
                'waiting' => $items->whereDoesntHave('ties', static fn (Builder $ties) => $ties->counted()),
                'differs' => $items->whereHas('differences', static fn (Builder $rows) => self::open($rows)),
                'on_the_way' => $items->whereHas('ties', static fn (Builder $ties) => $ties->counted())->whereDoesntHave('shares', static fn (Builder $shares) => $shares->whereNotNull('arrived')),
                'arrived' => $items->whereHas('shares', static fn (Builder $shares) => $shares->whereNotNull('arrived')),
            });
    }

    /** @return Builder<PaymentSettlementDifference> */
    public function differences(SettlementQuestion $asked, bool $isOver = false): Builder
    {
        return $this->sight->narrow(PaymentSettlementDifference::query())
            ->tap(fn (Builder $rows) => $isOver ? $rows->where(static fn (Builder $done) => $done->whereNull('in_force')->orWhereIn('state', [DifferenceState::Agreed->value, DifferenceState::WithinRounding->value])) : self::open($rows))
            ->tap(fn (Builder $rows) => $this->whose($rows, $asked, hasGateway: false))
            ->when($asked->currency, static fn (Builder $rows, string $currency) => $rows->where('currency', $currency))
            ->when($asked->from, static fn (Builder $rows, string $day) => $rows->whereDate('since', '>=', $day))
            ->when($asked->until, static fn (Builder $rows, string $day) => $rows->whereDate('since', '<=', $day))
            ->when($asked->search, static fn (Builder $rows, string $search) => $rows->where(static fn (Builder $any) => $any->where('about_key', $search)->orWhere('statement_key', $search)
                ->orWhereHas('item', static fn (Builder $item) => $item->where('provider_reference', $search)->orWhere('attempt_key', $search))));
    }

    /** @return array<string, array{expected: Money, stated: Money, arrived: Money, short: Money}> what all of them come to, by the currency they are settled in */
    public function sums(SettlementQuestion $asked): array
    {
        $ids = $this->payments($asked)->select('id');
        $by = static fn (Builder $rows, string $currency, string $amount): array => $rows->selectRaw("{$currency} as code, SUM({$amount}) as total")->whereNotNull($currency)->whereNotNull($amount)
            ->groupBy($currency)->toBase()->pluck('total', 'code')->all();
        $sums = [
            'expected' => $by($this->payments($asked), 'settled_currency', 'expected_net'),
            'stated' => $by(PaymentSettlementTie::query()->counted()->whereIn('item_id', $ids), 'currency', 'amount'),
            'arrived' => $by(PaymentSettlementShare::query()->whereIn('item_id', $ids), 'currency', 'arrived'),
            // Of these only a part came, and whose part it was is not known.
            'short' => $by(PaymentSettlementShare::query()->whereIn('item_id', $ids)->whereNotNull('arrived_on')->whereNull('arrived'), 'currency', 'amount'),
        ];

        return collect($sums)->flatMap(static fn (array $of): array => array_keys($of))->unique()->sort()
            ->mapWithKeys(static fn (string $currency): array => [$currency => array_map(static fn (array $of): Money => Money::of((string) ($of[$currency] ?? '0'))->round(6), $sums)])->all();
    }

    /** What still waits for somebody. */
    public static function open(Builder $rows): Builder
    {
        return $rows->whereNotNull('in_force')->whereIn('state', [DifferenceState::Waiting->value, DifferenceState::Open->value, DifferenceState::Explained->value]);
    }

    private function whose(Builder $query, SettlementQuestion $asked, bool $hasGateway = true): void
    {
        $query->when($asked->market, static fn (Builder $of, string $market) => $of->where('market', $market))
            ->when($asked->company, static fn (Builder $of, int $company) => $of->where('company_id', $company))
            ->when($asked->account, static fn (Builder $of, int $account) => $of->where('merchant_account_id', $account))
            ->when($asked->gateway, static fn (Builder $of, string $gateway) => $hasGateway ? $of->where('gateway', $gateway) : $of->whereHas('account', static fn (Builder $account) => $account->where('gateway', $gateway)));
    }
}
