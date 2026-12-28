<?php

namespace App\Services\Marketplace;

/** What a shop's keys may do, what its addresses are told and what its rules change, in words. Anything these words do not know is said as it was written. */
final class WordsOfTheShopsTools
{
    private const TOLD = [
        'order.placed' => 'a_new_order', 'order.created' => 'a_new_order', 'order.status_changed' => 'an_order_moved_on', 'order.refund_requested' => 'a_refund_was_asked_for',
        'product.stock_low' => 'a_product_is_running_out', 'product.hidden_by_rule' => 'a_rule_hid_a_product', 'payout.status_changed' => 'a_payout_moved_on',
    ];

    private const RIGHTS = ['view' => 'may_see_it', 'manage' => 'may_change_it'];

    private const PARTS = ['orders', 'products', 'inventory', 'finance', 'returns', 'shipping', 'marketing', 'customers', 'analytics', 'reports', 'settings', 'staff', 'automation'];

    public static function told(string $event): string
    {
        return isset(self::TOLD[$event]) ? translate(self::TOLD[$event]) : $event;
    }

    public static function allowed(string $scope): string
    {
        [$part, $right] = array_pad(explode('.', $scope, 2), 2, '');

        return in_array($part, self::PARTS, true) && isset(self::RIGHTS[$right]) ? translate($part) . ' (' . translate(self::RIGHTS[$right]) . ')' : $scope;
    }

    /**
     * What a rule changed on one product: from what to what.
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @return list<array{what: string, from: string, to: string}>
     */
    public static function changed(?array $before, ?array $after): array
    {
        return collect(array_keys(($before ?? []) + ($after ?? [])))->map(static fn (string $field): array => [
            'what' => match ($field) {
                'status' => translate('in_the_shop'),
                'discount' => translate('discount'),
                'discount_type' => translate('kind_of_discount'),
                default => $field,
            },
            'from' => self::value(field: $field, value: $before[$field] ?? null),
            'to' => self::value(field: $field, value: $after[$field] ?? null),
        ])->all();
    }

    private static function value(string $field, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            $field === 'status' => translate($value ? 'shown' : 'hidden'),
            $field === 'discount_type' => translate(in_array($value, ['percent', 'percentage'], true) ? 'percentage' : 'amount'),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
        };
    }
}
