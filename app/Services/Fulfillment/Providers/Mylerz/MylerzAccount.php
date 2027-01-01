<?php

namespace App\Services\Fulfillment\Providers\Mylerz;

use App\Services\Fulfillment\ConfiguredProvider;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\ProviderConfig;
use RuntimeException;

/**
 * One account of Mylerz as this shop keeps it, worked with by hand.
 *
 * No public interface for merchants of Egypt was found: not in this project and not on mylerz.com (delivery, supply chain, business, contact and the front
 * page, read 2027-01-01). So there is no address here, no sign-in and no client, and nothing in this code can send anything to the company.
 */
final readonly class MylerzAccount
{
    public const CODE = 'mylerz';

    public function __construct(public ProviderConfig $config)
    {
    }

    public static function identity(): ProviderIdentity
    {
        return ConfiguredProvider::fromConfig(self::CODE) ?? throw new RuntimeException("'mylerz' is not declared in config/fulfillment.php.");
    }

    public static function ofCountry(string $country): self
    {
        $config = app(ProviderConnectionManager::class)->config(self::identity(), $country);

        return new self($config->country === $country ? $config : new ProviderConfig(provider: self::identity(), enabled: false, baseUrl: '', settings: [], credentials: [], country: $country));
    }

    public function isOpen(MylerzSwitch $switch): bool
    {
        return $this->config->enabled && filter_var(((array) $this->config->get('switches'))[$switch->value] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** Only a road that was written down by name, and only inside one country: the company states no international service. */
    public function opensTheRoad(string $from, string $to): bool
    {
        return $from === $to && in_array("{$from}:{$to}", array_map(strtoupper(...), $this->config->list('roads')), true);
    }

    /** @return array<string, mixed>|null */
    public function place(string $code): ?array
    {
        $place = collect((array) $this->config->get('pickup_places'))->first(static fn (mixed $place): bool => is_array($place) && ($place['code'] ?? null) === $code);

        return $place !== null && filter_var($place['is_used'] ?? false, FILTER_VALIDATE_BOOLEAN) ? $place : null;
    }
}
