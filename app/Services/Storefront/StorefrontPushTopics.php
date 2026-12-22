<?php

namespace App\Services\Storefront;

/**
 * The push topics that belong to ONE market (K-11, K-V4).
 *
 * A platform with one market needs one topic per audience, and that is what this platform has always had:
 * `maintenance_mode_start_vendor` reaches every seller. With six markets that is wrong in both directions -- a maintenance of Kuwait tells
 * the Saudi sellers to stop working, and a Saudi seller who also works in Kuwait is told nothing about the market they are looking at.
 *
 * So a market gets a topic of its own, named by appending its code to the platform-wide one. The name is built in ONE place because two sides
 * have to agree on it exactly: the server subscribes nothing and publishes here, the app subscribes and never publishes, and a mismatch is
 * silent -- the message goes nowhere and nobody is told.
 *
 * **The platform-wide topics are not replaced and not removed.** They still carry what is true of the whole platform, and a device that has
 * only ever subscribed to them keeps receiving it: an app build older than the market topics is not cut off by a server that has them.
 * Whether the unused `lavkoo_seller` topic should be deleted is the owner's Q-44, and nothing here answers it.
 *
 * A code that is not a two-letter market gets no topic at all, rather than a topic named after a typo that nothing would ever publish to.
 *
 * **THE SUFFIX IS UPPER CASE, AND THAT IS THE CONTRACT, NOT A STYLE.** An FCM topic name is matched against `[a-zA-Z0-9-_.~%]+`, which
 * admits both cases and folds neither, so `sixvalley_KW` and `sixvalley_kw` are two topics: publish to one while the device listens to the
 * other and the message is accepted, delivered to nobody, and reported as sent.
 *
 * The SELLER app appends the ISO code as it stands and agrees with this ON ITS RELEASED LINE, measured rather than assumed:
 * `git show origin/main:lib/notification/seller_push_topics.dart` builds `'${AppConstants.maintenanceModeTopic}_$code'` from
 * `MarketScope.countryCode` (`'SA'`) and lower-cases nothing, on `origin/main` and `origin/gcc/development` alike.
 *
 * THE CUSTOMER APP AGREES ON ITS RELEASED LINE TOO: `git show origin/main:lib/push_notification/storefront_topics.dart` builds
 * `'${AppConstants.topic}_${_suffix(storefront)}'` from the code trimmed and upper-cased. It lower-cased the code until December 2026, and
 * what a device subscribes to is its BUILD's rule and not the released line's, so a market whose customers still run an older build is told
 * nothing on its own topic: ask which build is the oldest supported one before storefronts are switched on.
 *
 * `ofMarket()` serves all three families: a change to how it spells a market breaks every one of them at once.
 * `tests/Feature/Notifications/MarketPushTopicCaseMismatchTest` pins the agreement, the seller pair, and -- where both repositories are
 * checked out side by side -- the app's own rule read from its source.
 */
final class StorefrontPushTopics
{
    /** The platform-wide seller maintenance topic, which every seller's device subscribes to and which this does not replace. */
    public const SELLER_MAINTENANCE = 'maintenance_mode_start_vendor';

    /** The platform-wide customer maintenance topic. */
    public const CUSTOMER_MAINTENANCE = 'maintenance_mode_start_user_app';

    /**
     * The platform-wide marketing topic every customer device subscribes to, and the default of `sendPushNotificationToTopic`.
     *
     * The name is the one the published platform shipped with and is NOT renamed here: it is what the installed app builds already subscribe
     * to, so renaming it would silence every device until it was updated. A market's own topic is this name with its code appended (I1-04).
     */
    public const CUSTOMER_MARKETING = 'sixvalley';

    /** The seller maintenance topic of one market, or null while storefronts are off or the code is not a market. Published by {@see StorefrontLifecycle}. */
    public static function sellerMaintenance(?string $country): ?string
    {
        return self::ofMarket(base: self::SELLER_MAINTENANCE, country: $country);
    }

    /**
     * The customer maintenance topic of one market, or null while storefronts are off or the code is not a market.
     *
     * **PUBLISHED BY {@see StorefrontLifecycle} SINCE 2026-12-04, AND UNTIL THAT DAY BY NOBODY.** It was measured that morning and had no
     * caller anywhere in `app`, `Modules`, `routes` or `config`: the lifecycle told a market's SELLERS their market was in maintenance and
     * told its CUSTOMERS nothing, so the shop a customer was looking at closed silently. The lifecycle now tells both audiences on the same
     * edge, each inside its own try, and `StorefrontMaintenancePushTest` drives it.
     *
     * The other half is the customer app's subscription to this name, which is `fullstackfull/lavkooapp` and not this repository. The
     * platform-wide `maintenance_mode_start_user_app` -- which that app has always subscribed to at start-up, in its splash controller -- is
     * not replaced and not removed, so a customer build older than the market topics still receives what is true of the whole platform.
     */
    public static function customerMaintenance(?string $country): ?string
    {
        return self::ofMarket(base: self::CUSTOMER_MAINTENANCE, country: $country);
    }

    /** The marketing topic of one market -- what an admin broadcast limited to that market is published to -- or null while storefronts are off. */
    public static function customerMarketing(?string $country): ?string
    {
        return self::ofMarket(base: self::CUSTOMER_MARKETING, country: $country);
    }

    /**
     * The market a marketing topic speaks for, or null for any other topic. The platform-wide topic is the default market's: a build or a
     * browser that holds nothing else has only ever been shown that shop.
     */
    public static function marketOfCustomerMarketing(string $topic): ?string
    {
        if ($topic === self::CUSTOMER_MARKETING) {
            return StorefrontResolver::fromConfig()->defaultCountry();
        }

        return preg_match('/^' . self::CUSTOMER_MARKETING . '_([A-Z]{2})$/', $topic, $found) === 1 ? $found[1] : null;
    }

    private static function ofMarket(string $base, ?string $country): ?string
    {
        if (!(bool) config('gcc.storefronts.enabled', false)) {
            return null;
        }

        $code = strtoupper(trim((string) $country));

        return preg_match('/^[A-Z]{2}$/', $code) === 1 ? $base . '_' . $code : null;
    }
}
