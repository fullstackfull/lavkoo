<?php

namespace App\Services\PlatformAdmin;

use App\Models\PlatformAdminGrant;

/**
 * The operational health figures an operator's alerts may be raised from, or nothing at all (L-09, GCC-20 level 2 L2-3).
 *
 * **Null rather than an empty list, because the two say different things**: null is "these alerts are not for you", and an empty list would be "your
 * markets are healthy". The health answer itself never reaches an alert endpoint -- only the alerts derived from it -- but for an operator who does
 * not hold `health` it is not even BUILT, so nothing of it can leak through one.
 *
 * **It exists as a class because two endpoints ask the same question and the answer is a rule, not a convenience.** The list of alerts and the
 * recording of having seen one must agree about which alerts an operator is shown: an id is `substr(sha1("{code}|{market}"), 0, 16)` over two public
 * strings, so an operator who was not shown a health alert could compute its id in a moment, and withholding it from the list alone would withhold
 * nothing. Two copies of the capability check is how that goes wrong, so there is one.
 */
final class PlatformAlertHealthFigures
{
    public function __construct(
        private readonly PlatformHealthService $health,
        private readonly PlatformAdminSettings $settings,
        private readonly PlatformMarkets $markets,
    ) {
    }

    /**
     * @param MarketSelection|null $selection the markets asked about, or null for every market this grant allows -- which is what a route with no
     *                                        `market` parameter means, and the one place that decides what "all of them" comes to for the alerts
     *
     * @return list<array<string, mixed>>|null
     */
    public function forPrincipal(PlatformAdminPrincipal $principal, ?MarketSelection $selection = null): ?array
    {
        if (!$principal->can(PlatformAdminGrant::CAPABILITY_HEALTH)) {
            return null;
        }

        $selection ??= MarketSelection::everyMarketOf(principal: $principal);

        return $this->health->build(selection: $selection, window: $this->window())['markets'];
    }

    /**
     * The figures of every market, for the run that tells the operators' phones, which no principal starts. Who may be told of a health alert is decided by
     * the topic it is sent to ({@see PlatformAdminTopics::forPrincipal()}).
     *
     * @return list<array<string, mixed>>
     */
    public function ofEveryMarket(): array
    {
        $everyMarket = new MarketSelection(requested: MarketSelection::ALL, markets: $this->markets->codes(), scope: 'all', includesUnattributed: false);

        return $this->health->build(selection: $everyMarket, window: $this->window())['markets'];
    }

    /** The days the health alerts are counted over: the default length of a window. A list opened from one of them is read over the same days. */
    public function window(): PlatformWindow
    {
        return PlatformWindow::lastDays(days: $this->settings->windowDaysDefault());
    }
}
