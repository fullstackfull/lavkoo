<?php

namespace App\Services\Retention;

use App\Models\AbandonedCartReminder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** What became of the carts that were reminded. A cart is counted once however many reminders it got, and its value stands in the money of its shop. */
final class RecoveredCarts
{
    /**
     * @return array{reminders: int, carts: int, clicked: int, after_a_click: int, anyway: int, worth: array<string, array{after_a_click: float, anyway: float}>}
     */
    public function figures(): array
    {
        if (!Schema::hasTable('abandoned_cart_reminders')) {
            return ['reminders' => 0, 'carts' => 0, 'clicked' => 0, 'after_a_click' => 0, 'anyway' => 0, 'worth' => []];
        }
        $bought = $this->bought();

        return [
            'reminders' => AbandonedCartReminder::query()->whereNotNull('sent_at')->count(),
            'carts' => AbandonedCartReminder::query()->whereNotNull('sent_at')->distinct()->count('cart_group_id'),
            'clicked' => AbandonedCartReminder::query()->whereNotNull('clicked_at')->distinct()->count('cart_group_id'),
            'after_a_click' => $bought->where('how', 'after_a_click')->count(),
            'anyway' => $bought->where('how', 'anyway')->count(),
            'worth' => $bought->groupBy('currency')->map(static fn (Collection $ofOneMoney): array => [
                'after_a_click' => (float) $ofOneMoney->where('how', 'after_a_click')->sum('value'),
                'anyway' => (float) $ofOneMoney->where('how', 'anyway')->sum('value'),
            ])->sortKeys()->all(),
        ];
    }

    /** @return Collection<string, array{how: 'after_a_click'|'anyway', currency: string, value: float}> every cart that was bought after a reminder, with what its last reminder said it was worth */
    private function bought(): Collection
    {
        $ownMoney = getCurrencyCode();

        return AbandonedCartReminder::query()
            ->whereNotNull('recovered_at')
            ->orderBy('stage')
            ->get()
            ->groupBy('cart_group_id')
            ->map(static fn (Collection $reminders): array => [
                'how' => $reminders->contains(static fn (AbandonedCartReminder $reminder): bool => $reminder->clicked_at !== null && $reminder->clicked_at->lte($reminder->recovered_at)) ? 'after_a_click' : 'anyway',
                'currency' => $reminders->last()->currency ?: $ownMoney,
                // A shop with money of its own keeps its prices in it; the platform's are turned into the money it shows.
                'value' => in_array($reminders->last()->currency, [null, $ownMoney], true) ? usdToDefaultCurrency(amount: $reminders->last()->cart_value) : $reminders->last()->cart_value,
            ]);
    }
}
