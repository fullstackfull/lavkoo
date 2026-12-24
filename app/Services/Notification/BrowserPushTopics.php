<?php

namespace App\Services\Notification;

use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingMarket;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontPushTopics;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\Cache;

/**
 * Which marketing push topics one BROWSER may hold: its own market's, for as long as the person at it may be sent marketing pushes by it.
 *
 * A topic a browser has joined stays joined until it is taken off it: leaving the page, signing out or saying no changes nothing by itself.
 * So there are two answers here, what a browser may join and what it has to be taken off, and it is taken off when it next joins anything
 * at all, which every page it opens makes it do.
 *
 *   - While storefronts are on, the one marketing topic of a browser is its market's own. The platform-wide one, which every browser joined
 *     before markets had topics, belongs to the default shop's old app builds and to no browser.
 *   - While marketing needs consent, the market's own topic too is only for a person that market may send marketing pushes to. Where
 *     nobody is signed in, the market's policy answers.
 *
 * Every other topic is a service: maintenance, or the restock of a product somebody asked to be told about. Nothing here judges those, and
 * nothing at all is judged while both switches are off.
 */
final class BrowserPushTopics
{
    /** What is known of one browser and one topic: that the push service has taken this browser off it. */
    private const IS_OFF = 'marketing_push_topic_left_by_a_browser_';

    /**
     * How long that is believed. It spares the push service a call for every topic on every page, and it ends, so that a topic joined while
     * nothing was judged is found. In the cache and by topic, and not in the session or in one list, because one page joins its topics in
     * parallel: the last of those requests to finish would write back what it had read before the others.
     */
    private const BELIEVED_FOR_HOURS = 24;

    /** What the push service answers about a browser it has taken off a topic, whether the browser held it or not. */
    private const DONE = 'OK';

    public function __construct(private readonly MarketingConsentGate $consent)
    {
    }

    /** The marketing topic of the shop this page is served from. Null for a page of no shop, such as a panel's, and while storefronts are off. */
    public function ofTheShopBeingServed(): ?string
    {
        return $this->storefrontsAreOn() ? StorefrontPushTopics::customerMarketing(country: StorefrontCatalog::storefront()) : null;
    }

    /** Whether the browser of the person signed in here may hold this topic. */
    public function mayHold(string $topic): bool
    {
        $market = $this->judges() ? StorefrontPushTopics::marketOfCustomerMarketing(topic: $topic) : null;

        return $market === null || ($topic === $this->marketingTopicOf(market: $market) && $this->mayBeSentMarketingBy(market: $market));
    }

    /**
     * Takes a browser that has just joined a topic off every marketing topic it may not hold, and, when what it joined is a market's
     * marketing topic, off every other market's. One the push service did not confirm is asked for again when the browser next joins a topic.
     *
     * @param object $messaging the push service's client, as the container answers it for `firebase.messaging`
     */
    public function leaveTheOthers(object $messaging, string $token, string $joined): void
    {
        if (!$this->judges()) {
            return;
        }

        $joinsAMarkets = StorefrontPushTopics::marketOfCustomerMarketing(topic: $joined) !== null;

        if ($joinsAMarkets) {
            Cache::forget($this->memoryOf(token: $token, topic: $joined));
        }

        $mayStillBeOn = fn (string $topic): bool => $topic !== $joined && !Cache::has($this->memoryOf(token: $token, topic: $topic));
        $toLeave = array_values(array_filter(
            $this->everyMarketingTopic(),
            fn (string $topic): bool => $mayStillBeOn($topic) && ($joinsAMarkets || !$this->mayHold(topic: $topic)),
        ));

        foreach ($this->leave(messaging: $messaging, token: $token, topics: $toLeave) as $left) {
            Cache::put($this->memoryOf(token: $token, topic: $left), true, now()->addHours(self::BELIEVED_FOR_HOURS));
        }
    }

    private function memoryOf(string $token, string $topic): string
    {
        return self::IS_OFF . hash('sha256', $token) . '_' . $topic;
    }

    /**
     * @param list<string> $topics
     * @return list<string> the topics the push service confirms this browser is no longer on
     */
    private function leave(object $messaging, string $token, array $topics): array
    {
        $answers = $topics === [] ? [] : $messaging->unsubscribeFromTopics($topics, $token);

        return array_values(array_filter($topics, static fn (string $topic): bool => ($answers[$topic][$token] ?? null) === self::DONE));
    }

    private function judges(): bool
    {
        return $this->storefrontsAreOn() || $this->consent->enabled();
    }

    private function storefrontsAreOn(): bool
    {
        return (bool) config('gcc.storefronts.enabled', false);
    }

    /** While storefronts are off no market has a topic of its own, and the one shop's is the platform-wide one. */
    private function marketingTopicOf(string $market): string
    {
        return StorefrontPushTopics::customerMarketing(country: $market) ?? StorefrontPushTopics::CUSTOMER_MARKETING;
    }

    /** @return list<string> */
    private function everyMarketingTopic(): array
    {
        return array_values(array_unique([
            StorefrontPushTopics::CUSTOMER_MARKETING,
            ...array_map($this->marketingTopicOf(...), StorefrontResolver::fromConfig()->configuredCountries()),
        ]));
    }

    private function mayBeSentMarketingBy(string $market): bool
    {
        $customerId = auth('customer')->id();

        return $this->consent->allowsPerson(
            customerId: $customerId === null ? null : (int) $customerId,
            email: null,
            market: MarketingMarket::ofTheShop(country: $market),
            channel: MarketingConsent::CHANNEL_PUSH,
            purpose: MarketingConsent::PURPOSE_BROADCAST,
        );
    }
}
