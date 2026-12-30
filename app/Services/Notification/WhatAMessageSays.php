<?php

namespace App\Services\Notification;

use App\Models\NotificationMessage;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Support\Arr;

/**
 * What one push message says to one reader: the text the shop wrote in their language, else the one it wrote for everybody, else a ready sentence in their language.
 *
 * An installation fills every message with a note to its owner, "customize your new order message message" or "Order con Message", and switches it on. The screen of the
 * messages offered that note as the text of every language, so its first save stored the note as a translation too. It reached the phones of customers, shops and riders as it
 * stood. A note is not a text, and neither is an emptied field: the ready sentence is sent until somebody writes one. The switch of a message is what silences it.
 */
final class WhatAMessageSays
{
    /** What the databases of an installation began with, beside "customize your … message". */
    private const NOTES = [
        'order_pending_message' => 'order pen message',
        'order_confirmation_message' => 'Order con Message',
        'order_processing_message' => 'Order pro Message',
        'out_for_delivery_message' => 'Order ouut Message',
        'order_delivered_message' => 'Order del Message',
        'order_returned_message' => 'Order hh Message',
        'order_failed_message' => 'Order fa Message',
        'order_edit_message' => 'Order {orderId} edited',
        'your_referred_customer_has_been_place_order' => 'your referred customer has been place order',
        'your_referred_customer_order_has_been_delivered' => 'your referred customer order has been delivered',
    ];

    public function __construct(private readonly MessageLanguage $language)
    {
    }

    public function to(string $language, NotificationMessage $message): string
    {
        return $this->writtenFor(language: $language, message: $message)
            ?? $this->written(message: $message, text: $message->message)
            ?? $this->readySentence(userType: $message->user_type, key: $message->key, language: $language);
    }

    /** What the shop wrote for the readers of this language alone. */
    public function writtenFor(string $language, NotificationMessage $message): ?string
    {
        $inIt = $this->written(message: $message, text: $message->translations->firstWhere('locale', $language)?->value);
        $code = $this->codeOfTheShop($language);

        return $inIt !== null || $code === null || $code === $language
            ? $inIt
            : $this->written(message: $message, text: $message->translations()->where('locale', $code)->value('value'));
    }

    /** The text itself, or null where nobody wrote one. */
    public function written(NotificationMessage $message, ?string $text): ?string
    {
        $nobodys = ['', self::noteOf($message->key), self::NOTES[$message->key] ?? '', $this->readySentence(userType: $message->user_type, key: $message->key, language: 'en')];

        return in_array(trim((string) $text), $nobodys, true) ? null : $text;
    }

    /** What the installer leaves to the owner where a text belongs. */
    public static function noteOf(string $key): string
    {
        return 'customize your ' . str_replace('_', ' ', $key) . ' message';
    }

    /** Empty for a message this class knows no sentence of. */
    public function readySentence(string $userType, string $key, string $language): string
    {
        return $this->language->write(language: $this->folderOf($language), callback: fn (): string => $this->sentence(isToTheCustomer: $userType === 'customer', key: $key));
    }

    /** Every shop holds the English sentences; a reader whose language it has no texts in is written to in its own first language. */
    private function folderOf(string $language): string
    {
        return $language === 'en' ? 'en' : ($this->codeOfTheShop($language) ?? LocalisedSettings::defaultLocale());
    }

    /** The code the shop files a language under: an app says `ar` where the shop says `sa` or `sy`. Null for a language the shop has no texts in. */
    private function codeOfTheShop(string $language): ?string
    {
        $codes = LocalisedSettings::activeLocales();

        return in_array($language, $codes, true) ? $language : Arr::first($codes, static fn (string $code): bool => LanguageOfAFolder::of($code) === LanguageOfAFolder::of($language));
    }

    private function sentence(bool $isToTheCustomer, string $key): string
    {
        return match ($key) {
            'order_pending_message' => translate('push_we_have_received_your_order'),
            'order_confirmation_message' => translate('push_your_order_is_confirmed'),
            'order_processing_message' => translate('push_we_are_preparing_your_order'),
            'out_for_delivery_message' => translate('push_your_order_is_on_its_way'),
            'order_delivered_message' => $isToTheCustomer ? translate('push_your_order_has_been_delivered') : translate('push_an_order_has_been_delivered'),
            'order_returned_message' => translate('push_your_order_has_been_returned'),
            'order_failed_message' => translate('push_your_order_could_not_be_delivered'),
            'order_canceled' => $isToTheCustomer ? translate('push_your_order_has_been_canceled') : translate('push_an_order_has_been_canceled'),
            'order_edit_message' => $isToTheCustomer ? translate('push_your_order_has_been_changed') : translate('push_an_order_has_been_changed'),
            'order_edit_return_amount_message' => translate('push_the_difference_has_been_returned_to_you'),
            'order_edit_due_payment_message' => translate('push_the_customer_has_chosen_how_to_pay_the_rest'),
            'order_refunded_message' => $isToTheCustomer ? translate('push_your_refund_has_been_made') : translate('push_the_refund_of_an_order_has_been_made'),
            'refund_request_message' => translate('push_a_customer_asks_for_a_refund'),
            'refund_request_canceled_message' => $isToTheCustomer ? translate('push_your_refund_request_was_not_accepted') : translate('push_a_refund_request_was_not_accepted'),
            'refund_request_status_changed_by_admin' => translate('push_there_is_news_of_a_refund_request'),
            'new_order_message' => translate('push_you_have_a_new_order'),
            'new_order_assigned_message' => translate('push_an_order_is_yours_to_deliver'),
            'delivery_man_assign_by_admin_message' => translate('push_the_administration_has_chosen_a_rider'),
            'delivery_man_charge' => translate('push_your_pay_for_a_delivery_has_been_set'),
            'expected_delivery_date' => translate('push_the_day_of_a_delivery_has_been_set'),
            'order_rescheduled_message' => translate('push_a_delivery_has_been_put_off'),
            'message_from_admin' => translate('push_a_message_from_the_administration'),
            'message_from_seller' => translate('push_a_message_from_a_shop'),
            'message_from_customer' => translate('push_a_message_from_a_customer'),
            'message_from_delivery_man' => translate('push_a_message_from_a_rider'),
            'fund_added_by_admin_message' => translate('mail_text_add_fund_to_wallet'),
            'your_referred_customer_has_been_place_order' => translate('push_a_friend_you_invited_has_ordered'),
            'your_referred_customer_order_has_been_delivered' => translate('push_a_friend_you_invited_has_got_the_order'),
            'product_request_approved_message' => translate('push_your_product_has_been_accepted'),
            'product_request_rejected_message' => translate('push_your_product_was_not_accepted'),
            'cash_collect_by_admin_message' => translate('push_the_administration_has_received_your_cash'),
            'cash_collect_by_seller_message' => translate('push_the_shop_has_received_your_cash'),
            'withdraw_request_status_message' => translate('push_your_withdrawal_request_has_an_answer'),
            default => '',
        };
    }
}
