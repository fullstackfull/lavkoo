<?php

namespace App\Services\Commerce;

use App\Models\ExperienceCampaign;
use App\Services\Storefront\PromotionMarkets;
use App\Services\Storefront\StorefrontVisibility;
use Illuminate\Container\Attributes\Singleton;

/**
 * Which markets one experience campaign runs in (I1-15, GCC-17).
 *
 * The engine was already there and only the writer was missing: {@see ExperienceCampaign} carries {@see \App\Traits\HasStorefrontVisibility},
 * so a campaign with a mapping row is served in the markets its rows name and a campaign with none is served everywhere -- the `assigned`
 * mode of {@see StorefrontVisibility}. Nothing in the panel could write such a row, so every campaign anybody created was platform-wide and
 * "a central campaign selects one, several or all markets" was a sentence about a table nobody filled in.
 *
 * The questions this screen asks about markets are the ones every promotion's screen asks, so {@see PromotionMarkets} answers them. A
 * campaign needs nothing more when its markets change: its controller drops what it serves from and records the change with the rest of it.
 */
#[Singleton]
final class CampaignMarkets extends PromotionMarkets
{
    protected function entityType(): string
    {
        return StorefrontVisibility::EXPERIENCE_CAMPAIGN;
    }
}
