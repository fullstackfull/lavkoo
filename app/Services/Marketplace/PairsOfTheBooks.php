<?php

namespace App\Services\Marketplace;

use App\Models\VendorSettlement;

/**
 * The checks of {@see ReconciliationService} as pairs that must agree: what each side is called, and for every difference whose it is, where it is looked at and in
 * which currency its two figures are. The checks name their finds in one English line, which is written for a log; here that line is read back into its parts.
 */
final class PairsOfTheBooks
{
    private const SIDES = [
        'ledger_running_balance' => ['the_entries_added_up', 'the_balance_of_the_shop'],
        'commission_snapshot_vs_ledger' => ['commission_kept_with_the_orders', 'commission_charged_in_the_ledger'],
        'settlement_integrity' => ['the_sum_of_a_settlement', 'the_entries_it_took_in'],
        'earnings_can_mature' => ['no_earning_without_a_day', 'earnings_without_a_day'],
        'legacy_withdraws_bridged' => ['no_old_withdrawal_outside_the_ledger', 'old_withdrawals_outside_the_ledger'],
    ];

    /**
     * @param array<int, array{key: string, label: string, checked: int, discrepancies: array<int, array<string, mixed>>}> $checks
     * @return array<int, array<string, mixed>> those that do not agree first
     */
    public static function of(array $checks): array
    {
        $finds = collect($checks)->pluck('discrepancies')->flatten(1)->pluck('ref');
        $shops = ShopsByName::of(sellerIds: $finds->map(static fn (string $ref): ?int => self::sellerIn(ref: $ref)));
        $settlements = VendorSettlement::query()
            ->whereIn('reference', $finds->map(static fn (string $ref): ?string => self::settlementIn(ref: $ref))->filter())
            ->get(['id', 'reference', 'currency'])->keyBy('reference');

        return collect($checks)
            ->map(static fn (array $check): array => [
                'key' => $check['key'],
                'sides' => self::SIDES[$check['key']] ?? [$check['label'], $check['label']],
                'checked' => $check['checked'],
                'differences' => array_map(static fn (array $find): array => self::read(find: $find, shops: $shops, settlements: $settlements), $check['discrepancies']),
            ])
            ->sortBy(static fn (array $pair): int => $pair['differences'] === [] ? 1 : 0)
            ->values()->all();
    }

    private static function read(array $find, array $shops, iterable $settlements): array
    {
        $ref = $find['ref'];
        $seller = self::sellerIn(ref: $ref);
        $settlement = $settlements[self::settlementIn(ref: $ref)] ?? null;
        $isAmount = $seller !== null || str_starts_with($ref, 'all commission') || (str_starts_with($ref, 'settlement ') && !str_ends_with($ref, '(entry count)'));
        $currency = preg_match('/currency ([A-Z]{3})\b/', $ref, $named) || preg_match('/^all commission ([A-Z]{3})$/', $ref, $named) ? $named[1] : $settlement?->currency;

        return array_intersect_key($find, array_flip(['expected', 'actual', 'delta'])) + [
            'whose' => $seller !== null ? $shops[$seller]['name'] : self::settlementIn(ref: $ref),
            'company' => preg_match('/selling company (\d+)/', $ref, $company) ? $company[1] : null,
            'address' => match (true) {
                $seller !== null => route('admin.marketplace.ledger', $seller),
                $settlement !== null => route('admin.marketplace.settlements.show', $settlement->id),
                default => null,
            },
            'counts_entries' => str_ends_with($ref, '(entry count)'),
            'currency' => $isAmount ? ($currency ?: getCurrencyCode(type: 'default')) : null,
        ];
    }

    private static function sellerIn(string $ref): ?int
    {
        return preg_match('/^seller (\d+) \(seller\)/', $ref, $found) ? (int) $found[1] : null;
    }

    private static function settlementIn(string $ref): ?string
    {
        return preg_match('/^settlement (\S+)/', $ref, $found) ? $found[1] : null;
    }
}
