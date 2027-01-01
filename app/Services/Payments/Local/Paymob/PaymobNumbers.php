<?php

namespace App\Services\Payments\Local\Paymob;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ChosenWay;

/**
 * The integration numbers of one account: one for each way and currency. A field holds the number alone, as it always did, which then stands for every
 * currency, or a number for each currency: `EGP 123, USD 456`.
 */
final class PaymobNumbers
{
    public static function of(AccountInUse $account, PaymobWay $way, string $currency): ?int
    {
        $written = self::written(account: $account, way: $way);

        return $written[strtoupper($currency)] ?? $written[''] ?? null;
    }

    /** @return list<int> each once, whatever way and currency it is written for */
    public static function all(AccountInUse $account): array
    {
        return self::once(array_merge(...array_map(static fn (PaymobWay $way): array => array_values(self::written(account: $account, way: $way) ?? []), PaymobWay::cases())));
    }

    public static function areReadable(AccountInUse $account): bool
    {
        return array_filter(PaymobWay::cases(), static fn (PaymobWay $way): bool => self::written(account: $account, way: $way) === null) === [];
    }

    /** @return list<int> what Paymob's page shows for this way, and for a payment without one the ways that are shown together */
    public static function shownFor(AccountInUse $account, PaymobRegion $region, ?PaymobWay $way, string $currency): array
    {
        $ways = array_filter($way === null ? PaymobWay::shownTogether() : [$way], static fn (PaymobWay $one): bool => $one->isOfferedIn(region: $region));

        return self::once(array_map(static fn (PaymobWay $one): ?int => self::of(account: $account, way: $one, currency: $currency), array_values($ways)));
    }

    /** @return list<ChosenWay> the ways this account has a number for in this currency, each with its number */
    public static function waysOf(AccountInUse $account, string $currency): array
    {
        $region = PaymobRegion::tryFrom((string) $account->region);
        $ways = [];

        foreach ($region === null ? [] : PaymobWay::cases() as $way) {
            $number = $way->isOfferedIn(region: $region) ? self::of(account: $account, way: $way, currency: $currency) : null;

            if ($number !== null) {
                $ways[] = new ChosenWay(kind: $way->kind(), programme: $way->programme(), integration: (string) $number);
            }
        }

        return $ways;
    }

    /** The way a number belongs to. One number written for two ways belongs to the first. */
    public static function wayOf(AccountInUse $account, int $number): ?PaymobWay
    {
        foreach (PaymobWay::cases() as $way) {
            if (in_array($number, self::written(account: $account, way: $way) ?? [], true)) {
                return $way;
            }
        }

        return null;
    }

    /** @return array<string, int>|null by currency, '' for any; null where it cannot be read, and then none of it is used */
    private static function written(AccountInUse $account, PaymobWay $way): ?array
    {
        $numbers = [];

        foreach (array_filter(array_map(trim(...), explode(',', (string) $account->secret($way->value))), static fn (string $part): bool => $part !== '') as $part) {
            if (preg_match('/^(?:([A-Z]{3})\s+)?0*([1-9]\d{0,17})$/Di', $part, $found) !== 1 || isset($numbers[strtoupper($found[1])])) {
                return null;
            }
            $numbers[strtoupper($found[1])] = (int) $found[2];
        }

        return $numbers;
    }

    /**
     * @param array<array-key, int|null> $numbers
     *
     * @return list<int>
     */
    private static function once(array $numbers): array
    {
        return array_values(array_unique(array_filter($numbers)));
    }
}
