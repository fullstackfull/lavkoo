<?php

namespace App\Services\Pos;

use App\Enums\LedgerActor;

/**
 * Which panel's copy of a till route to redirect to.
 *
 * The same shape as {@see TillViews}, for the same reason. The two panels register the same till routes under their own name --
 * `admin.pos.index` and `vendor.pos.index`, `admin.pos.*` and `vendor.pos.*` -- and the actions that end in a redirect to the
 * cashier's own screen were written twice for no other difference than that name. An action that is otherwise the same on both
 * panels asks here which panel's route it is sending the cashier back to.
 *
 * `Pos\TheTwoTillsKeepTheirCartTabsAlikeTest` asserts each panel's redirect against that panel's own index, which is what proves
 * a till still sends its own cashier to its own screen after an action stopped existing twice.
 */
final class TillRoutes
{
    public static function of(LedgerActor $panel, string $route): string
    {
        return ($panel === LedgerActor::Seller ? 'vendor' : 'admin') . '.' . $route;
    }
}
