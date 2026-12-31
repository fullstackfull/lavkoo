<?php

namespace App\Services\CustomerMessages;

use App\Mail\BackInStockMail;
use App\Mail\OrderNewsMail;
use App\Mail\PriceDropMail;
use App\Mail\ReviewInvitationMail;
use App\Services\Marketing\MarketingConsent;
use App\Services\Notification\NotificationTypeRegistry;

/** What the shop may have to say to a customer. Each kind has its own switch and its own highest number, and ships off. */
enum MessageKind: string
{
    case BackInStock = 'back_in_stock';
    case PriceDrop = 'price_drop';
    case OrderShipped = 'order_shipped';
    case OrderDelivered = 'order_delivered';
    case OrderCancelled = 'order_cancelled';
    case OrderRefunded = 'order_refunded';
    case ReviewInvitation = 'review_invitation';
    /** One the administration wrote to a group of customers. It is on because somebody pressed send, and counts against the highest number of all. */
    case Campaign = 'campaign';

    /** @return list<self> the kinds the shop sends by itself, each behind its switch */
    public static function sentByThemselves(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $kind): bool => $kind !== self::Campaign));
    }

    /** The letters about an order, by the state of the order each one tells. */
    public static function ofTheOrderIn(string $status): ?self
    {
        return match ($status) {
            'out_for_delivery' => self::OrderShipped,
            'delivered' => self::OrderDelivered,
            'canceled' => self::OrderCancelled,
            default => null,
        };
    }

    public function isAboutAnOrder(): bool
    {
        return in_array($this, [self::OrderShipped, self::OrderDelivered, self::OrderCancelled, self::OrderRefunded], true);
    }

    /** What a customer has to have agreed to first, or null for what they asked for or are owed. */
    public function purpose(): ?string
    {
        return match ($this) {
            self::PriceDrop => MarketingConsent::PURPOSE_PRICE_DROP,
            self::ReviewInvitation => MarketingConsent::PURPOSE_REVIEW_INVITATION,
            self::Campaign => MarketingConsent::PURPOSE_BROADCAST,
            default => null,
        };
    }

    public function isMarketing(): bool
    {
        return $this->purpose() !== null;
    }

    /** The name this kind has on a channel in {@see NotificationTypeRegistry}. */
    public function typeOn(string $channel): string
    {
        return match ($channel) {
            NotificationTypeRegistry::EMAIL => match ($this) {
                self::BackInStock => class_basename(BackInStockMail::class),
                self::PriceDrop => class_basename(PriceDropMail::class),
                self::ReviewInvitation => class_basename(ReviewInvitationMail::class),
                self::Campaign => NotificationTypeRegistry::NEWSLETTER,
                default => class_basename(OrderNewsMail::class),
            },
            NotificationTypeRegistry::WHATSAPP => $this->value,
            default => $this->isMarketing() ? 'notification' : 'product_restock_update',
        };
    }

    public function name(): string
    {
        return match ($this) {
            self::BackInStock => translate('a_product_somebody_waited_for_is_back'),
            self::PriceDrop => translate('a_wished_product_costs_less'),
            self::OrderShipped => translate('the_order_is_on_its_way'),
            self::OrderDelivered => translate('the_order_has_arrived'),
            self::OrderCancelled => translate('the_order_was_cancelled'),
            self::OrderRefunded => translate('the_money_was_given_back'),
            self::ReviewInvitation => translate('an_invitation_to_review'),
            self::Campaign => translate('a_message_to_a_group'),
        };
    }

    /** When it leaves and to whom, for the page of the panel. */
    public function whenItLeaves(): string
    {
        return match ($this) {
            self::BackInStock => translate('to_everybody_who_asked_to_be_told_once_the_product_or_its_shade_is_there_again'),
            self::PriceDrop => translate('to_customers_who_keep_it_on_their_wish_list_and_agreed_to_offers'),
            self::OrderShipped => translate('a_letter_as_soon_as_the_order_leaves_for_the_customer_also_for_guests'),
            self::OrderDelivered => translate('a_letter_once_the_order_is_with_the_customer_also_for_guests'),
            self::OrderCancelled => translate('a_letter_when_an_order_is_cancelled_whoever_cancelled_it'),
            self::OrderRefunded => translate('a_letter_when_the_money_of_a_return_was_given_back'),
            self::ReviewInvitation => translate('once_for_an_order_some_days_after_it_arrived_to_customers_who_agreed_to_offers'),
            self::Campaign => translate('when_somebody_of_the_shop_sends_it'),
        };
    }

    public function scene(): string
    {
        return match ($this) {
            self::BackInStock => 'shelf',
            self::PriceDrop => 'ticket',
            self::OrderShipped => 'van',
            self::OrderDelivered => 'door',
            self::OrderCancelled => 'candle_out',
            self::OrderRefunded => 'receipt',
            self::ReviewInvitation => 'chat',
            self::Campaign => 'megaphone',
        };
    }
}
