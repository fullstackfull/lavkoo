<?php

namespace App\Services\Payments\Local\Paymob;

/**
 * Where Paymob is called for one account. An account belongs to one region, and so does everything that is made with it: the payment, the questions about
 * it, its notifications and its refunds. Nothing else in this shop says which host is called.
 *
 * The hosts are those of the page "Overview" of https://developers.paymob.com/paymob-docs (dated 3 August 2026, read 31 December 2026). Test and live
 * share a host; the keys tell them apart. The page names no host for Pakistan, so there is none here.
 *
 * The page a customer pays on has an address of its own, by "Unified checkout redirection" (22 July 2026). Saudi Arabia keeps the one its payments use today.
 */
enum PaymobRegion: string
{
    case EGYPT = 'egypt';
    case SAUDI_ARABIA = 'saudi_arabia';
    case UNITED_ARAB_EMIRATES = 'uae';
    case OMAN = 'oman';

    public function host(): string
    {
        return match ($this) {
            self::EGYPT => 'https://accept.paymob.com',
            self::SAUDI_ARABIA => 'https://ksa.paymob.com',
            self::UNITED_ARAB_EMIRATES => 'https://uae.paymob.com',
            self::OMAN => 'https://oman.paymob.com',
        };
    }

    public function checkout(string $publicKey, string $clientSecret): string
    {
        $page = match ($this) {
            self::EGYPT => 'https://eg.checkout.paymob.com/',
            self::SAUDI_ARABIA => 'https://ksa.paymob.com/unifiedcheckout/',
            self::UNITED_ARAB_EMIRATES => 'https://uae.checkout.paymob.com/',
            self::OMAN => 'https://om.checkout.paymob.com/',
        };

        return $page . '?' . http_build_query(['publicKey' => $publicKey, 'clientSecret' => $clientSecret]);
    }

    /** The word an Egyptian key begins with is the only one the documentation shows, so it is the only one that is held against a region. */
    public function mayOwn(string $key): bool
    {
        return preg_match('/^[a-z]{3}_[a-z]+_(test|live)_/', $key) !== 1 || str_starts_with($key, 'egy_') === ($this === self::EGYPT);
    }

    /** @return array<string, string> */
    public static function hosts(): array
    {
        return array_reduce(self::cases(), static fn (array $hosts, self $region): array => $hosts + [$region->value => $region->host()], []);
    }
}
