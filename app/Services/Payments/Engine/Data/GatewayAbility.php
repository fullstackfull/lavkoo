<?php

namespace App\Services\Payments\Engine\Data;

/**
 * What one gateway can do for a merchant who works in one country, in one region of it, and who says so. It opens nothing by itself: a contract, an
 * assignment and the switches still have to. Without `provedOn` it is only announced, and counts as not proved.
 *
 * No address is in it. A region is a name, and only the connector knows the host behind it.
 */
final readonly class GatewayAbility
{
    /**
     * @param string $country where the merchant works at the provider
     * @param string|null $region a key of {@see GatewayDescription::$regions}, null where the provider has one address for everybody
     * @param list<string> $orderCountries
     * @param array<string, array{least?: string, greatest?: string}> $currencies
     * @param list<string> $channels
     * @param string $protocol the version of the provider's interface this is true of
     * @param string $source the provider's own page or paper
     * @param string|null $provedOn the day somebody read the source, as Y-m-d
     * @param list<string> $products the provider's names of its products, empty where it has only one
     * @param int $version 0 as the code ships it, and counted up by every change a person writes
     */
    public function __construct(
        public string $gateway,
        public string $country,
        public ?string $region,
        public array $orderCountries,
        public array $currencies,
        public array $channels,
        public string $protocol,
        public string $source,
        public ?string $provedOn,
        public array $products = [],
        public bool $isWithdrawn = false,
        public int $version = 0,
        public ?int $id = null,
    ) {
    }

    public function isProved(): bool
    {
        return !$this->isWithdrawn && $this->provedOn !== null && $this->provedOn <= now()->toDateString();
    }

    public function isOf(string $gateway, string $country, ?string $region): bool
    {
        return $this->gateway === $gateway && $this->country === $country && (string) $this->region === (string) $region;
    }

    /** How an attempt names the version it was started by. */
    public function name(): string
    {
        return implode('/', [$this->country, $this->region ?? '-', 'v' . $this->version]);
    }
}
