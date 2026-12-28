<?php

namespace App\Http\Controllers\Admin\OperationalCosts;

use App\Models\OperationalCostRule;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;
use Locale;

/** What a price rule of a contract says to the person who reads it: when it applies, and how high each step of its price stands beside the others. */
final class RuleInWords
{
    /**
     * The conditions of a rule, each with its name and what it asks for. `stored` is the value the calculation compares with.
     *
     * @return list<array{key: string, name: string, asks: list<array{said: string, stored: string, market: ?string}>}>
     */
    public static function conditions(OperationalCostRule $rule): array
    {
        $said = [];
        foreach ((array) $rule->conditions as $key => $asked) {
            $said[] = [
                'key' => (string) $key,
                'name' => CostLabels::of('condition', (string) $key),
                'asks' => array_map(static fn ($value): array => [
                    'said' => match ($key) {
                        'sales_channels' => CostLabels::channel((string) $value),
                        'payment_methods' => CostLabels::of('paid_by', (string) $value),
                        'countries' => self::country((string) $value),
                        default => is_numeric($value) && !is_array($asked) ? CostFormat::figure($value) : (string) $value,
                    },
                    'stored' => (string) $value,
                    'market' => $key === 'countries' && self::isAMarket((string) $value) ? strtoupper((string) $value) : null,
                ], array_values((array) $asked)),
            ];
        }

        return $said;
    }

    public static function country(string $code): string
    {
        if (self::isAMarket($code)) {
            return StorefrontChoice::nameOf(country: strtoupper($code));
        }

        return Locale::getDisplayRegion('-' . $code, getLanguageCode(country_code: getDefaultLanguage())) ?: $code;
    }

    /**
     * How high each amount stands beside the highest of them, in hundredths.
     *
     * @param list<string|int|null> $amounts
     * @return list<int>
     */
    public static function heights(array $amounts): array
    {
        $amounts = array_map(static fn ($amount): string => is_numeric($amount) ? (string) $amount : '0', $amounts);
        $highest = array_reduce($amounts, static fn (string $highest, string $amount): string => bccomp($amount, $highest, 6) > 0 ? $amount : $highest, '0');

        return array_map(static fn (string $amount): int => bccomp($highest, '0', 6) > 0 ? (int) bcdiv(bcmul($amount, '100', 6), $highest, 0) : 0, $amounts);
    }

    private static function isAMarket(string $code): bool
    {
        return in_array(strtoupper($code), array_map(strtoupper(...), StorefrontResolver::fromConfig()->configuredCountries()), true);
    }
}
