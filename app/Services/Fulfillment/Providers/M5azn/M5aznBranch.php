<?php

namespace App\Services\Fulfillment\Providers\M5azn;

use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * Everything in which M5AZN's three branches differ, and the only place that knows it. The documentation describes ONE interface for the three
 * (version 1.0.0, last changed 2026-11-17, read 2027-01-01) and names a server for each: what differs is the address and what each one's public
 * terms say of countries and cash. Fields, headers and signatures are the same in all three, so the client has one shape and no branch of its own.
 *
 * A branch is not an account. Several accounts can be of one branch, each with its own sign-in and lists, and where the branch's goods lie says
 * nothing about which shop sells them.
 *
 * The roads are CANDIDATES: what the terms are said to offer. None of them is open by being named here.
 */
enum M5aznBranch: string
{
    case SaudiArabia = 'SA';
    case Emirates = 'AE';
    case Oman = 'OM';

    public const DOCUMENTATION = 'https://m5azn-api.stoplight.io/docs/m5azn-api-documentation';

    public const DOCUMENTATION_VERSION = '1.0.0';

    public const DOCUMENTATION_READ_ON = '2027-01-01';

    /** The branch an account of ONE country belongs to. The platform-wide account keeps the address it was given, as it always has. */
    public static function ofAccount(ProviderConfig $account): ?self
    {
        return self::tryFrom($account->country);
    }

    /** The server the documentation names for this branch. */
    public function server(): string
    {
        return 'https://' . $this->domain();
    }

    private function domain(): string
    {
        return match ($this) {
            self::SaudiArabia => 'm5azn.com',
            self::Emirates => 'm5azn.ae',
            self::Oman => 'm5azn.om',
        };
    }

    /**
     * The address the keys of an account of this branch may be sent to. An account nobody gave an address has the carrier's default, which is the
     * Saudi server: its branch's own stands in for it. Any other branch's server is refused, for the keys would be shown to another company.
     *
     * @throws ProviderUnavailableException
     */
    public function addressOf(ProviderConfig $account): string
    {
        $host = strtolower((string) parse_url($account->baseUrl, PHP_URL_HOST));

        return match (true) {
            $host === $this->domain(), str_ends_with($host, '.' . $this->domain()) => $account->baseUrl,
            $account->baseUrl === self::defaultAddress() => $this->server(),
            default => throw new ProviderUnavailableException(translate('m5azn_address_is_of_another_branch')),
        };
    }

    private static function defaultAddress(): string
    {
        return rtrim((string) config('fulfillment.providers.m5azn.default_base_url'), '/');
    }

    /**
     * The roads this branch's public terms are said to offer, by where they end.
     *
     * @return list<string>
     */
    public function candidateDestinations(): array
    {
        return match ($this) {
            self::SaudiArabia => ['SA', 'AE', 'KW', 'BH', 'QA', 'OM'],
            self::Emirates => ['AE', 'SA', 'KW', 'BH', 'QA', 'OM'],
            self::Oman => [],
        };
    }

    /** Roads nobody has written terms for, kept apart from the candidates: they wait for the company's word. */
    public function conditionalDestinations(): array
    {
        return $this === self::Oman ? ['OM'] : [];
    }

    /** Where the terms of this branch stand. The owner's order of 2027-01-01 cites them; this platform could not read them itself. */
    public function terms(): string
    {
        return match ($this) {
            self::SaudiArabia => 'https://m5azn.com/ar/term-condition',
            self::Emirates => 'https://m5azn.ae/ar/agrement',
            self::Oman => 'https://m5azn.om/ar/agrement',
        };
    }
}
