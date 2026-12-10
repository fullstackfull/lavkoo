<?php

namespace App\Services\Pos;

use App\Enums\LedgerActor;

/**
 * Which panel's copy of a till view to render.
 *
 * The two panels' point-of-sale screens are separate Blade trees -- `admin-views.pos.*` and `vendor-views.pos.*` -- and that
 * separation is deliberate: each panel's cart partial is written for its own layout. What is NOT deliberate is the dozens of
 * places that chose between them by having the whole method written twice, once under each namespace. A till action that is
 * otherwise the same on both panels asks here which tree it is rendering from, exactly as it asks {@see TillProductScope}
 * whose products it may sell.
 *
 * `Pos\TheTwoTillsAddALineAlikeTest` looks for the panel's own place-order form in each answer, which is what proves a till
 * still renders its own partial after an action stopped existing twice.
 */
final class TillViews
{
    public static function of(LedgerActor $panel, string $view): string
    {
        return ($panel === LedgerActor::Seller ? 'vendor-views' : 'admin-views') . '.' . $view;
    }

    /**
     * The panel's customer header at the counter, whose FILE name carries the panel's name as well as its tree:
     * `admin-views.pos.partials._admin-pos-customer-info` and `vendor-views.pos.partials._vendor-pos-customer-info`.
     *
     * Named here rather than built at the one call site, so the panel's name is spelled in this class alone.
     */
    public static function customerHeaderOf(LedgerActor $panel): string
    {
        $thePanelsOwnName = $panel === LedgerActor::Seller ? 'vendor' : 'admin';

        return self::of(panel: $panel, view: 'pos.partials._' . $thePanelsOwnName . '-pos-customer-info');
    }
}
