<?php

namespace App\Services\Refund;

use App\Contracts\Repositories\RefundTransactionRepositoryInterface;
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Reports\RowsByCurrency;
use Illuminate\Support\Carbon;

/**
 * The money that went back to customers, for the page of the refunds that were paid: what each currency gave back in all and month by month, and how often it
 * went which way. It answers the same search as the lines below it, and reads them through the same reader, so an employee of some markets sees the sums of those.
 */
final class WhatFlowedBack
{
    private const MONTHS = 12;

    public function __construct(
        private readonly RefundTransactionRepositoryInterface $refunds,
        private readonly HowATotalOverManyCurrenciesIsPrinted $printed,
    )
    {
    }

    /**
     * @return array{
     *     blocks: list<array{currency_code: ?string, currency_rate: mixed, amount: float, refunds: int, months: list<array{month: Carbon, amount: float, share: float}>}>,
     *     ways: array<string, int>
     * }
     */
    public function of(?string $searchValue, ?string $paymentMethod): array
    {
        $days = $this->refunds->getSumsByDay(searchValue: $searchValue);
        $asked = $paymentMethod === null ? $days : $days->where('payment_method', $paymentMethod);
        $groups = $this->printed->aBlockPerCurrency() ? RowsByCurrency::groupsOf(rows: $asked) : [['currency_code' => null, 'currency_rate' => null, 'rows' => $asked->all()]];

        return [
            'blocks' => array_map(fn (array $group): array => [
                'currency_code' => $group['currency_code'],
                'currency_rate' => $group['currency_rate'],
                'amount' => (float) collect($group['rows'])->sum('amount'),
                'refunds' => (int) collect($group['rows'])->sum('refunds'),
                'months' => $this->monthByMonth(days: $group['rows']),
            ], $groups),
            'ways' => $days->groupBy('payment_method')->map(static fn ($rows): int => (int) $rows->sum('refunds'))->all(),
        ];
    }

    /**
     * The last twelve months, this one last, each with its share of the highest of them.
     *
     * @param list<object> $days
     * @return list<array{month: Carbon, amount: float, share: float}>
     */
    private function monthByMonth(array $days): array
    {
        $sums = collect($days)->groupBy(static fn (object $day): string => substr((string) $day->day, 0, 7))->map(static fn ($rows): float => (float) $rows->sum('amount'));
        $first = Carbon::now()->startOfMonth()->subMonths(self::MONTHS - 1);
        $months = array_map(static function (int $after) use ($first, $sums): array {
            $month = $first->copy()->addMonths($after);

            return ['month' => $month, 'amount' => (float) $sums->get($month->format('Y-m'), 0)];
        }, range(0, self::MONTHS - 1));
        $most = max(array_column($months, 'amount'));

        return array_map(static fn (array $month): array => $month + ['share' => $most > 0 ? round($month['amount'] / $most, 4) : 0.0], $months);
    }
}
