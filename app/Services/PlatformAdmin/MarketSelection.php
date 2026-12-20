<?php

namespace App\Services\PlatformAdmin;

/**
 * Which markets one request asked about and may see.
 *
 * `requested` is what the request said: `all` or one market. `markets` is what that comes to for this admin: every market they may see for
 * `all`, which for a restricted admin means all of theirs, and the one market otherwise. The orders that belong to no market are shown only
 * to the platform owner and only when asking about all of them, because they might belong to a market a restricted admin may not see.
 */
final readonly class MarketSelection
{
    public const ALL = 'all';

    /** @param list<string> $markets */
    public function __construct(
        public string $requested,
        public array $markets,
        public string $scope,
        public bool $includesUnattributed,
    ) {
    }

    /**
     * Every market this admin may see, for a request that asks about no particular one.
     *
     * {@see MarketSelector} builds this when the `market` parameter is absent or `all`; an endpoint that takes no `market` parameter at all builds it
     * here, so that what "all of them" comes to for a restricted admin is written once and cannot drift between the two.
     */
    public static function everyMarketOf(PlatformAdminPrincipal $principal): self
    {
        return new self(
            requested: self::ALL,
            markets: $principal->markets,
            scope: $principal->scope(),
            includesUnattributed: $principal->isPlatformOwner(),
        );
    }
}
