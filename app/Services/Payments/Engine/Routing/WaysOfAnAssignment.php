<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentAccountWay;
use App\Services\Payments\Engine\Data\ChosenWay;
use Brick\Math\BigDecimal;

/**
 * The ways one account carries in one shop, as its rows say. With no row at all it is not divided, and opens its ways as its assignment does. From the
 * first row on nothing is open but what a row opens: a way, a programme, a plan, and an off above is an off below.
 */
final class WaysOfAnAssignment
{
    public const PRIORITY = 100;

    /** @var array<string, PaymentAccountWay> by kind, programme and plan */
    private array $rows = [];

    /** @param iterable<PaymentAccountWay> $rows */
    public function __construct(iterable $rows)
    {
        foreach ($rows as $row) {
            $this->rows[self::at($row->kind, $row->programme, $row->plan)] = $row;
        }
    }

    public function isDivided(): bool
    {
        return $this->rows !== [];
    }

    public function whyNot(ChosenWay $way): ?ExclusionReason
    {
        $kind = $this->rows[self::at($way->kind->value)] ?? null;
        $programme = $way->programme === null ? null : $this->rows[self::at($way->kind->value, $way->programme)] ?? null;
        $plan = $way->plan === null ? null : $this->rows[self::at($way->kind->value, (string) $way->programme, $way->plan)] ?? null;

        return match (true) {
            $kind?->pays === false => ExclusionReason::WAY_OFF,
            $programme?->pays === false => ExclusionReason::PROGRAMME_OFF,
            $plan?->pays === false => ExclusionReason::PLAN_NOT_OFFERED,
            $way->programme === null => $kind === null || $way->kind->asksForAProgramme() ? ExclusionReason::WAY_OFF : null,
            $programme === null => $kind === null || $way->kind->asksForAProgramme() ? ExclusionReason::PROGRAMME_OFF : null,
            default => null,
        };
    }

    public function whyNotOfThisAmount(ChosenWay $way, string $amount): ?ExclusionReason
    {
        $amount = BigDecimal::of($amount);
        foreach ($this->speakingOf($way) as $row) {
            if ($row->min_amount !== null && $amount->isLessThan($row->min_amount)) {
                return ExclusionReason::AMOUNT_BELOW;
            }
            if ($row->max_amount !== null && $amount->isGreaterThan($row->max_amount)) {
                return ExclusionReason::AMOUNT_ABOVE;
            }
        }

        return null;
    }

    /**
     * What a customer is offered of them, each once: the way where it has a row of its own, and its programmes where it has none or cannot be offered
     * without one.
     *
     * @return list<ChosenWay>
     */
    public function entries(): array
    {
        $entries = [];
        foreach ($this->rows as $row) {
            $kind = PaymentMethodKind::tryFrom($row->kind);
            if ($kind === null || $row->plan !== '') {
                continue;
            }
            $way = new ChosenWay(kind: $kind, programme: $row->programme === '' ? null : $row->programme);
            $isPartOfAnother = $way->programme !== null && !$kind->asksForAProgramme() && isset($this->rows[self::at($row->kind)]);
            if (!$isPartOfAnother && $this->whyNot(way: $way) === null) {
                $entries[] = $way;
            }
        }

        return $entries;
    }

    public function priorityOf(ChosenWay $way): int
    {
        return $this->closest(way: $way, says: static fn (PaymentAccountWay $row): int => $row->priority) ?? self::PRIORITY;
    }

    public function integrationOf(ChosenWay $way): ?string
    {
        return $this->closest(way: $way, says: static fn (PaymentAccountWay $row): ?string => $row->integration);
    }

    /** For how long the goods are kept for a code of this way, null where the shop keeps them as for every other. */
    public function hoursHeldFor(ChosenWay $way): ?int
    {
        return $this->closest(way: $way, says: static fn (PaymentAccountWay $row): ?int => $row->hold_hours);
    }

    public function isShown(ChosenWay $way): bool
    {
        return !in_array(false, array_map(static fn (PaymentAccountWay $row): bool => $row->shows, $this->speakingOf($way)), true);
    }

    public function givesBack(ChosenWay $way): bool
    {
        return !in_array(false, array_map(static fn (PaymentAccountWay $row): bool => $row->refunds, $this->speakingOf($way)), true);
    }

    private function closest(ChosenWay $way, callable $says): mixed
    {
        foreach (array_reverse($this->speakingOf($way)) as $row) {
            if ($says($row) !== null) {
                return $says($row);
            }
        }

        return null;
    }

    /** @return list<PaymentAccountWay> the row of the way, then of its programme, then of its plan */
    private function speakingOf(ChosenWay $way): array
    {
        return array_values(array_filter([
            $this->rows[self::at($way->kind->value)] ?? null,
            $way->programme === null ? null : $this->rows[self::at($way->kind->value, $way->programme)] ?? null,
            $way->plan === null ? null : $this->rows[self::at($way->kind->value, (string) $way->programme, $way->plan)] ?? null,
        ]));
    }

    private static function at(string $kind, string $programme = '', string $plan = ''): string
    {
        return "$kind|$programme|$plan";
    }
}
