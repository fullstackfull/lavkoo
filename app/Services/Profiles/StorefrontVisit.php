<?php

namespace App\Services\Profiles;

use App\Models\Profile\PublicProfile;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;

/**
 * That somebody came to the basket out of a small shop: kept in their own session, for the way back that stands there and at the checkout. It says nothing of who earns
 * what, and no price, no total and no order is read from it.
 */
class StorefrontVisit
{
    private const KEY = 'storefront_visit';

    /** Hours after which nobody is on the way any more. */
    private const HOURS = 3;

    /** The pages of the shop that show the way back. */
    private const SEEN_ON = ['shop-cart', 'checkout-details', 'checkout-payment'];

    public function __construct(
        private readonly ProfileSystem $system,
        private readonly ProfileDirectory $directory,
        private readonly ProfileStorefront $storefronts,
        private readonly ProfileSettings $settings,
        private readonly ProfileCard $cards,
    ) {
    }

    public function begin(Session $session, PublicProfile $profile): void
    {
        $session->put(self::KEY, ['profile' => $profile->id, 'market' => (string) StorefrontCatalog::storefront(), 'since' => now()->getTimestamp()]);
    }

    public function end(Session $session): void
    {
        $session->forget(self::KEY);
    }

    /** @return array{card: array<string, mixed>, url: string, leave: string}|null who the way back leads to on this page */
    public function seenOn(Request $request): ?array
    {
        $visit = $request->hasSession() && $request->routeIs(...self::SEEN_ON) ? $request->session()->get(self::KEY) : null;
        if (!is_array($visit)) {
            return null;
        }
        $profile = $this->isStillTrue($visit) ? $this->directory->shown()->find($visit['profile']) : null;
        if ($profile === null || !$this->storefronts->isOpen($profile)) {
            $this->end($request->session());

            return null;
        }

        return $this->settings->get('storefront.way_back', profile: $profile)
            ? ['card' => $this->cards->of(profile: $profile), 'url' => $this->storefronts->address($profile), 'leave' => route('profile.shop.leave')]
            : null;
    }

    /** @param array{profile: int, market: string, since: int} $visit */
    private function isStillTrue(array $visit): bool
    {
        return $this->system->isShownOn('web') && $visit['market'] === (string) StorefrontCatalog::storefront() && $visit['since'] > now()->subHours(self::HOURS)->getTimestamp();
    }
}
