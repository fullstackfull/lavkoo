<?php

namespace App\Services\Odoo\Documents\Tills;

use App\Services\Odoo\Documents\DayOfAMarket;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Which sales of the counter belong to which day. A day belongs to the market, and it is over when it is over there. */
class TicketsOfADay
{
    private const AT_THE_COUNTER = 'POS';

    /** @return list<int> */
    public function idsOf(string $country, ?int $legalEntityId, string $day, string $currency): array
    {
        // A day somewhere on earth lies within a day before and after it by the clock of the server.
        $around = [CarbonImmutable::parse($day)->subDay(), CarbonImmutable::parse($day)->addDays(2)];

        return $this->sales()->whereBetween('created_at', $around)->where('currency_code', $currency)
            ->when($country !== '', static fn (Builder $orders) => $orders->where('storefront_country', $country))
            ->when($legalEntityId !== null, static fn (Builder $orders) => $orders->where('legal_entity_id', $legalEntityId))
            ->orderBy('id')->get(['id', 'created_at', 'storefront_country'])
            ->filter(static fn (object $order): bool => self::dayOf($order) === $day)->pluck('id')->map(intval(...))->values()->all();
    }

    /**
     * The days that are over and have a ticket that moved since.
     *
     * @return Collection<int, object{day: string, currency: string, country: string, company: int|null}>
     */
    public function closedSince(CarbonInterface $moment): Collection
    {
        return $this->sales()->where('updated_at', '>=', $moment)->whereNotNull('currency_code')->where('currency_code', '!=', '')
            ->get(['created_at', 'currency_code', 'storefront_country', 'legal_entity_id'])
            ->map(static fn (object $order): object => (object) [
                'day' => self::dayOf($order), 'currency' => $order->currency_code, 'country' => strtoupper((string) $order->storefront_country), 'company' => ((int) $order->legal_entity_id) ?: null,
            ])
            ->filter(static fn (object $of): bool => $of->day < DayOfAMarket::of(moment: now()->toDateTimeString(), country: $of->country))
            ->unique(static fn (object $of): string => "{$of->day} {$of->currency} {$of->country} {$of->company}")->values();
    }

    private function sales(): Builder
    {
        return DB::table('orders')->where('order_type', self::AT_THE_COUNTER);
    }

    private static function dayOf(object $order): string
    {
        return DayOfAMarket::of(moment: (string) $order->created_at, country: strtoupper((string) $order->storefront_country));
    }
}
