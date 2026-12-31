<?php

namespace App\Services\Notification;

use App\Services\CustomerMessages\MessageKind;
use App\Services\Marketing\MarketingUnsubscribeLink;
use Locale;

/** What a template of the chat provider is told and when it leaves, in the words of the panel. */
final class TemplateWords
{
    public static function ofTheField(?string $field): string
    {
        return match ($field) {
            'customer.f_name' => translate('first_name_of_the_customer'),
            'customer.l_name' => translate('last_name_of_the_customer'),
            'customer.full_name' => translate('full_name_of_the_customer'),
            'customer.phone' => translate('phone_of_the_customer'),
            'customer.email' => translate('email_of_the_customer'),
            'billing.phone' => translate('phone_of_the_billing_address'),
            'shipping.phone' => translate('phone_of_the_shipping_address'),
            'cart.items_count' => translate('how_many_pieces_lie_in_the_cart'),
            'cart.total' => translate('cart_total'),
            'order.id' => translate('number_of_the_order'),
            'order.order_amount' => translate('amount_of_the_order'),
            'order.order_status' => translate('state_of_the_order'),
            'order.payment_status' => translate('state_of_the_payment'),
            'order.payment_method' => translate('payment_method'),
            'vendor.f_name' => translate('first_name_of_the_vendor'),
            'vendor.l_name' => translate('last_name_of_the_vendor'),
            'vendor.phone' => translate('phone_of_the_vendor'),
            'product.name' => translate('name_of_the_product'),
            'product.price' => translate('price_of_the_product_now'),
            'message.title' => translate('title_of_the_message'),
            'message.text' => translate('text_of_the_message'),
            'message.link' => translate('link_the_message_opens'),
            MarketingUnsubscribeLink::TEMPLATE_FIELD => translate('link_to_stop_these_messages'),
            null, '' => translate('nothing_is_chosen_for_it'),
            default => $field,
        };
    }

    public static function ofTheEvent(?string $event): string
    {
        return match ($event) {
            'order_created' => translate('when_a_customer_places_an_order'),
            'order_status_changed' => translate('when_the_state_of_an_order_changes'),
            'cart_marketing' => translate('when_you_send_it_from_the_page_of_cart_marketing'),
            'abandoned_cart' => translate('when_a_cart_was_left_and_the_reminder_goes_by_whatsapp'),
            'back_in_stock' => MessageKind::BackInStock->name(),
            'price_drop' => MessageKind::PriceDrop->name(),
            'review_invitation' => MessageKind::ReviewInvitation->name(),
            'campaign' => MessageKind::Campaign->name(),
            null, '' => translate('nothing_starts_it_yet'),
            default => $event,
        };
    }

    public static function ofTheState(?string $state): string
    {
        return match (strtoupper((string) $state)) {
            'APPROVED' => translate('approved_by_whatsapp'),
            'PENDING' => translate('waiting_for_whatsapp'),
            'REJECTED' => translate('refused_by_whatsapp'),
            'PAUSED' => translate('paused_by_whatsapp'),
            default => (string) $state,
        };
    }

    public static function ofTheKind(string $kind): string
    {
        return match (strtoupper($kind)) {
            'MARKETING' => translate('a_marketing_letter'),
            'UTILITY' => translate('a_letter_about_an_order'),
            'AUTHENTICATION' => translate('a_letter_with_a_code'),
            default => $kind,
        };
    }

    public static function ofTheGaps(string $format): string
    {
        return match (strtoupper($format)) {
            'POSITIONAL' => translate('by_number'),
            'NAMED' => translate('by_name'),
            default => $format,
        };
    }

    /** The provider names a language "ar" or "en_US". */
    public static function ofTheLanguage(string $language): string
    {
        return class_exists(Locale::class) ? (Locale::getDisplayLanguage($language, $language) ?: $language) : $language;
    }
}
