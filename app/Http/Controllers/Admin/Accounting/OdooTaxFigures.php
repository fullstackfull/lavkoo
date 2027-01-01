<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\Odoo\TaxDirection;
use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxMethod;
use App\Models\OdooTaxRegistration;
use App\Models\OdooTaxRule;
use App\Services\OperationalCosts\Support\Money;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/** How the figures of a tax are written on its pages. */
class OdooTaxFigures
{
    private const YEARS_SHOWN = 3;

    /** A rate without the zeros its column adds. A rule without one says so with a dash, which is not a zero. */
    public static function rate(mixed $rate, string $method, ?string $currency = null): string
    {
        if ($rate === null) {
            return '—';
        }
        $figure = self::plain($rate);

        return $method === TaxMethod::Fixed->value ? trim($figure . ' ' . $currency) : $figure . '%';
    }

    /** The first and the last day. What has no last day still stands; what has no first day is not known yet. */
    public static function days(OdooTaxRule|OdooTaxRegistration $of): string
    {
        $first = $of->begins_on?->format('Y-m-d') ?? '?';

        return $of->ends_on === null ? $first : $first . ' – ' . $of->ends_on->format('Y-m-d');
    }

    /** Where a day lies on three years beginning with the first one, from 0 to 100. */
    public static function placeOf(DateTimeInterface $day, int $firstYear): float
    {
        $first = Carbon::create($firstYear);

        return round(max(0, min(100, $first->diffInDays($day, absolute: false) / $first->diffInDays($first->copy()->addYears(self::YEARS_SHOWN)) * 100)), 2);
    }

    /** Where the line of a rule begins on those years and how long it is. A rule without a first day has none to draw, so its line covers them all. @return array{from: float, long: float} */
    public static function lane(OdooTaxRule $rule, int $firstYear): array
    {
        $from = $rule->begins_on === null ? 0.0 : self::placeOf(day: $rule->begins_on, firstYear: $firstYear);
        $until = $rule->ends_on === null ? 100.0 : self::placeOf(day: $rule->ends_on, firstYear: $firstYear);

        return ['from' => $from, 'long' => round(max(0, $until - $from), 2)];
    }

    public static function standing(OdooTaxRule $rule): string
    {
        return $rule->decides() ? 'on' : ($rule->approved_at === null ? 'proposed' : 'off');
    }

    /**
     * The tax taken on sales beside the tax that was paid and may be taken back, for each currency. Only the tax on sales and purchases is weighed so:
     * no other one is given back.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array{currency: string, taken: string, paid: string, taken_part: float, paid_part: float}>
     */
    public static function scales(array $rows): array
    {
        $scales = [];
        foreach ($rows as $row) {
            if ($row['tax_kind'] !== TaxKind::Consumption->value) {
                continue;
            }
            $scales[$row['currency']] ??= ['taken' => Money::zero(), 'paid' => Money::zero()];
            $isPaid = TaxDirection::from($row['direction'])->isInput();
            $side = $isPaid ? 'paid' : 'taken';
            $scales[$row['currency']][$side] = $scales[$row['currency']][$side]->plus((string) $row[$isPaid ? 'deductible' : 'tax']);
        }

        return array_map(static function (string $currency, array $sums): array {
            [$taken, $paid] = [(float) $sums['taken']->toStorage(), (float) $sums['paid']->toStorage()];
            $longest = max($taken, $paid);
            $part = static fn (float $sum): float => $longest > 0 ? round(max(0, $sum) / $longest * 100, 2) : 0.0;

            return ['currency' => $currency, 'taken' => $sums['taken']->toStorage(), 'paid' => $sums['paid']->toStorage(), 'taken_part' => $part($taken), 'paid_part' => $part($paid)];
        }, array_keys($scales), array_values($scales));
    }

    public static function plain(mixed $figure): string
    {
        $figure = is_float($figure) ? sprintf('%.8F', $figure) : (string) $figure;

        return str_contains($figure, '.') ? rtrim(rtrim($figure, '0'), '.') : $figure;
    }
}
