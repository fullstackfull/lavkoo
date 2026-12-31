<?php

namespace App\Services\CustomerMessages;

use App\Services\Marketing\MarketingConsent;
use App\Services\Platform\Policy;
use Illuminate\Support\Carbon;

/** What the owner decided about the messages to customers: which ones leave, how many a customer gets, on which channels and at which hours. */
final class MessageRules
{
    public const GROUP = 'customer_messages';
    public const CHANNELS = 'message_channels';
    public const MOST_OFFERS = 'message_offers_most';
    public const EARLIEST = 'message_offers_earliest';
    public const LATEST = 'message_offers_latest';
    public const PRICE_SHARE = 'message_price_drop_share';
    public const REVIEW_AFTER_DAYS = 'message_review_invitation_after_days';

    /** The days over which the messages of one customer are counted. */
    public const DAYS_COUNTED = 7;

    /** @var array<string, array{switch: string, most: string}> the two answers the owner gives for a kind */
    private const OF_A_KIND = [
        'back_in_stock' => ['switch' => 'message_back_in_stock', 'most' => 'message_back_in_stock_most'],
        'price_drop' => ['switch' => 'message_price_drop', 'most' => 'message_price_drop_most'],
        'order_shipped' => ['switch' => 'message_order_shipped', 'most' => 'message_order_shipped_most'],
        'order_delivered' => ['switch' => 'message_order_delivered', 'most' => 'message_order_delivered_most'],
        'order_cancelled' => ['switch' => 'message_order_cancelled', 'most' => 'message_order_cancelled_most'],
        'order_refunded' => ['switch' => 'message_order_refunded', 'most' => 'message_order_refunded_most'],
        'review_invitation' => ['switch' => 'message_review_invitation', 'most' => 'message_review_invitation_most'],
        'campaign' => ['switch' => 'message_to_a_group', 'most' => 'message_to_a_group_most'],
    ];

    public function __construct(private readonly Policy $policy)
    {
    }

    public static function switchOf(MessageKind $kind): string
    {
        return self::OF_A_KIND[$kind->value]['switch'];
    }

    public static function mostOf(MessageKind $kind): string
    {
        return self::OF_A_KIND[$kind->value]['most'];
    }

    public function isOn(MessageKind $kind): bool
    {
        return (bool) $this->policy->get(self::switchOf($kind));
    }

    /** The most messages of this kind one customer gets in {@see DAYS_COUNTED} days. */
    public function most(MessageKind $kind): int
    {
        return $this->policy->int(self::mostOf($kind));
    }

    /** The most a customer gets of everything that is an offer, together. */
    public function mostOffers(): int
    {
        return $this->policy->int(self::MOST_OFFERS);
    }

    /** @return list<string> the channels a message may take, in the order they are tried; the first that reaches the person carries it and no other does */
    public function channelsOf(MessageKind $kind): array
    {
        return $kind->isAboutAnOrder() ? [MarketingConsent::CHANNEL_EMAIL] : $this->channels();
    }

    /** @return list<string> */
    private function channels(): array
    {
        return array_map(
            static fn (string $chosen): string => $chosen === 'push_notification' ? MarketingConsent::CHANNEL_PUSH : $chosen,
            array_values($this->policy->get(self::CHANNELS)),
        );
    }

    /** How much of its lowest price has to fall away, as a share. */
    public function priceShare(): float
    {
        return $this->policy->int(self::PRICE_SHARE) / 100;
    }

    public function reviewAfterDays(): int
    {
        return $this->policy->int(self::REVIEW_AFTER_DAYS);
    }

    /** When an offer may leave: null now, or the hour it waits for. */
    public function offersWaitUntil(Carbon $now): ?Carbon
    {
        $earliest = $now->copy()->setTimeFromTimeString($this->policy->get(self::EARLIEST));
        $latest = $now->copy()->setTimeFromTimeString($this->policy->get(self::LATEST));

        return match (true) {
            $latest->lte($earliest) => null,
            $now->lt($earliest) => $earliest,
            $now->gte($latest) => $earliest->addDay(),
            default => null,
        };
    }
}
