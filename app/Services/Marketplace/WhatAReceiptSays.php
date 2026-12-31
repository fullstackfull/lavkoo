<?php

namespace App\Services\Marketplace;

use App\Services\Fulfillment\Support\SafeToast;

/** The sentences for whoever just received goods that came back, the same for the administration and for a shop. */
final class WhatAReceiptSays
{
    /** @param array<string, mixed> $result what {@see ReturnLogisticsService::receive()} answered */
    public static function tell(array $result): void
    {
        foreach (self::sentences(result: $result) as [$tone, $sentence]) {
            SafeToast::$tone($sentence);
        }
    }

    /**
     * The same for a page that does not show toasts.
     *
     * @param  array<string, mixed>  $result
     * @return list<array{'success'|'warning'|'error', string}>
     */
    public static function sentences(array $result): array
    {
        if (!$result['ok']) {
            return [['error', translate($result['reason'])]];
        }

        $said = [['success', $result['restocked']
            ? translate('return_received_and_restocked') . ' — ' . translate('new_balance') . ': ' . $result['balance_after']
            : translate('return_received')]];

        // The line could not give back as many units as the return asked for, so fewer went on the shelf. Said out loud: a clamp nobody is told about hides the
        // mistake that caused it. The sentence names the bound that applied: "more was asked for than the line held" would be false of a return for 2 against a
        // line of 3 whose units two earlier returns had already put back.
        if ($clamped = $result['clamped'] ?? null) {
            $said[] = ['warning', SafeToast::compose(
                translate($clamped['already_back'] > 0
                    ? 'some_of_the_lines_units_were_already_back_so_only_the_rest_were_restocked'
                    : 'more_units_were_asked_for_than_the_line_held_only_the_lines_units_were_restocked'),
                $clamped['asked'] . ' → ' . $clamped['restocked'],
            )];
        }

        // No shelf took the goods: no order line says how many may go back, or they belong to another market. The person at the desk has to put them somewhere.
        if ($refused = $result['refused'] ?? null) {
            $said[] = ['warning', match ($refused) {
                WhatAReturnWithNoLineRestocks::NO_LINE_NAMES_THE_UNITS => translate('no_order_line_names_the_units_this_return_would_put_back'),
                InventoryService::WHICH_KIND => translate('the_goods_are_in_but_not_on_the_shelf_correct_the_stock_of_their_kind'),
                default => translate('shelf_belongs_to_another_market'),
            }];
        }

        return $said;
    }
}
