<?php

namespace App\Services\Marketplace\Buying;

/**
 * The arithmetic of a suggested order, and the sentences that say how it came about.
 *
 * It is time to order when what is there and what is on its way lasts no longer than the delivery and the reserve, or is down to the figure written on the
 * product. What is ordered then lasts through the delivery, the reserve and the days an order should last.
 */
final readonly class HowMuchToOrder
{
    /** What a sum of days and pieces may miss a whole piece by. */
    private const HAIR = 1e-9;

    public function __construct(private BuyingRule $rule)
    {
    }

    public function of(Kind $kind): Advice
    {
        $perDay = $this->rule->paceOf(soldLately: $kind->sold30, daysLately: $kind->days30, sold: $kind->sold90, days: $kind->days90);
        if ($perDay === null) {
            return $this->withoutAPace(kind: $kind);
        }

        $delivery = $kind->deliveryDays ?? $this->rule->deliveryDays();
        $reserve = $this->rule->reserveDays();
        $expiring = $this->expiresUnsold(kind: $kind, perDay: $perDay);
        $free = max(0, $kind->free() - $expiring);
        $have = $free + $kind->held();
        $daysLeft = (int) floor($free / $perDay + self::HAIR);
        $orderAt = max($perDay * ($delivery + $reserve), $kind->lowAt ?? 0);
        if ($have > $orderAt + self::HAIR) {
            return new Advice(says: Advice::ENOUGH, number: 0, perDay: $perDay, daysLeft: $daysLeft, why: []);
        }

        $lately = $this->rule->saysEnough(sold: $kind->sold30, days: $kind->days30);
        $why = [
            ['it_sells_:pieces_a_day_counted_over_:days_days_it_was_in_stock', [':pieces' => round($perDay, 2), ':days' => $lately ? $kind->days30 : $kind->days90]],
            ['what_is_left_lasts_:days_days_and_a_delivery_takes_:delivery', [':days' => $daysLeft, ':delivery' => $delivery]],
        ];
        if ($expiring > 0) {
            $why[] = [':pieces_pieces_expire_before_they_are_sold_and_are_not_counted', [':pieces' => $expiring]];
        }
        if (($kind->lowAt ?? 0) > $perDay * ($delivery + $reserve)) {
            $why[] = ['it_is_down_to_:pieces_the_figure_written_on_the_product', [':pieces' => $kind->lowAt]];
        }
        $wanted = (int) ceil($orderAt + $perDay * $this->rule->coverDays() - self::HAIR);
        $why[] = [
            'for_:cover_days_with_:reserve_in_reserve_you_need_:wanted_and_have_:have',
            [':cover' => $this->rule->coverDays() + $delivery, ':reserve' => $reserve, ':wanted' => $wanted, ':have' => $have],
        ];

        [$number, $said] = $this->asItIsSent(kind: $kind, need: max(1, $wanted - $have), most: $this->sellsBeforeItExpires(kind: $kind, perDay: $perDay, delivery: $delivery, have: $have));

        return new Advice(says: $number > 0 ? Advice::ORDER : Advice::WOULD_EXPIRE, number: $number, perDay: $perDay, daysLeft: $daysLeft, why: [...$why, ...$said]);
    }

    private function withoutAPace(Kind $kind): Advice
    {
        $isAskedFor = $kind->sold90 > 0 || $kind->lowAt !== null;
        $isLow = $isAskedFor && $kind->free() + $kind->held() <= ($kind->lowAt ?? 0);

        return new Advice(
            says: $isLow ? Advice::TOO_LITTLE_TO_GO_ON : Advice::ENOUGH,
            number: 0,
            perDay: null,
            daysLeft: null,
            why: [['only_:pieces_sold_in_:days_days_in_stock_so_no_number_is_suggested', [':pieces' => $kind->sold90, ':days' => $kind->days90]]],
        );
    }

    /**
     * The units on the shelf whose day comes before their turn does, when the nearest day is sold first. A record of batches nobody took the sales off holds
     * more than the shelf: what is too much was sold, and first from the nearest day.
     */
    private function expiresUnsold(Kind $kind, float $perDay): int
    {
        $tooMuch = max(0, array_sum(array_column($kind->dated, 'units')) - $kind->stock);
        $sold = $wasted = 0.0;

        foreach ($kind->dated as ['units' => $units, 'days' => $days]) {
            $gone = min($units, $tooMuch);
            $tooMuch -= $gone;
            $units -= $gone;
            $willSell = min($units, max(0.0, $perDay * max(0, $days) - $sold));
            $sold += $willSell;
            $wasted += $units - $willSell;
        }

        return (int) floor($wasted + self::HAIR);
    }

    /** The most a delivery may hold so that all of it is sold before its day; null for goods without one. */
    private function sellsBeforeItExpires(Kind $kind, float $perDay, int $delivery, int $have): ?int
    {
        return $kind->keepsDays === null ? null : max(0, (int) floor(min($perDay * $kind->keepsDays, $perDay * ($delivery + $kind->keepsDays) - $have) + self::HAIR));
    }

    /** @return array{0: int, 1: list<array{0: string, 1: array<string, int>}>} the number in whole cartons and not under what the supplier sends */
    private function asItIsSent(Kind $kind, int $need, ?int $most): array
    {
        $carton = max(1, (int) $kind->cartonOf);
        $smallest = max(1, (int) $kind->smallestOrder);
        $number = $need;
        $why = [];

        if ($number < $smallest) {
            $number = $smallest;
            $why[] = ['the_supplier_sends_at_least_:pieces', [':pieces' => $smallest]];
        }
        if ($number % $carton !== 0) {
            $number = intdiv($number + $carton - 1, $carton) * $carton;
            $why[] = ['it_comes_in_cartons_of_:pieces', [':pieces' => $carton]];
        }
        if ($most !== null && $number > $most) {
            $number = intdiv($most, $carton) * $carton;
            $why[] = ['no_more_than_:pieces_can_be_sold_before_a_new_delivery_expires', [':pieces' => $most]];
        }

        return $number < $smallest ? [0, [...$why, ['less_than_the_supplier_sends_so_nothing_is_suggested', []]]] : [$number, $why];
    }
}
