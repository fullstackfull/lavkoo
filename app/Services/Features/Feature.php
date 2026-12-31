<?php

namespace App\Services\Features;

/** One feature of the shop: where it reaches, what switches it, what it cannot work without, and the page of the panel that holds it. */
final readonly class Feature
{
    public const WEB = 'website';

    public const APP = 'customers_app';

    public const SELLERS = 'sellers_app';

    public const PANEL = 'panel';

    /**
     * @param list<string> $reach
     * @param list<Need> $needs
     * @param array{0: string, 1?: array<string, string>}|null $page the route that holds its settings, and what the route is given
     * @param string|null $after another feature it works through
     * @param bool $here whether the page of the features holds its switch
     * @param string|null $beware what somebody should know before switching it off
     * @param string|null $first what has to be ready before it is switched on, said while it is off
     * @param bool $told whether the apps of the customers are told how it stands
     * @param bool $toldToSellers whether the app of the sellers is told as well, where the customers are not; what customers are told and reaches sellers, sellers hear anyway
     */
    public function __construct(
        public string $key,
        public string $group,
        public array $reach,
        public FeatureSwitch $switch,
        public array $needs = [],
        public ?array $page = null,
        public ?string $after = null,
        public bool $here = false,
        public ?string $beware = null,
        public ?string $first = null,
        public bool $told = false,
        public bool $toldToSellers = false,
    ) {
    }

    public function isToldTo(string $app): bool
    {
        return match ($app) {
            self::APP => $this->told,
            self::SELLERS => $this->toldToSellers || ($this->told && in_array(self::SELLERS, $this->reach, true)),
            default => false,
        };
    }

    public function name(): string
    {
        return translate('feature_' . $this->key);
    }

    public function what(): string
    {
        return translate('feature_what_' . $this->key);
    }
}
