<?php

namespace App\Services\Platform;

use App\Services\Storefront\StorefrontResolver;

/** The help beside a rule of `PolicyRegistry`, or beside a group of them, that is true of this shop: a shop of one country is told nothing about the others. */
final class HelpOfARule
{
    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed> the same definition with the help of this shop in it
     */
    public static function inThisShop(array $definition): array
    {
        $help = StorefrontResolver::fromConfig()->isEnabled() ? null : $definition['help_in_one_country'] ?? null;

        return $help === null ? $definition : ['help' => $help] + $definition;
    }
}
