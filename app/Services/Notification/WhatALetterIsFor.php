<?php

namespace App\Services\Notification;

use App\Enums\EmailTemplateKey;
use App\Services\EmailTemplateService;

/** What each letter of the shop is called in the panel, when it leaves, and what can be filled in when it does. */
class WhatALetterIsFor
{
    /** Written into a letter whatever it is about: see EmailTemplateTrait::sendingMail(). */
    private const FILLED_IN_EVERY_LETTER = ['{companyName}', '{websiteUrl}', '{currentYear}'];

    public static function nameOf(string $letter): string
    {
        return match ($letter) {
            EmailTemplateKey::REGISTRATION => translate('letter_account_asked_for'),
            EmailTemplateKey::REGISTRATION_APPROVED => translate('letter_account_accepted'),
            EmailTemplateKey::REGISTRATION_DENIED => translate('letter_account_refused'),
            EmailTemplateKey::ACCOUNT_SUSPENDED => translate('letter_account_paused'),
            EmailTemplateKey::ACCOUNT_ACTIVATION => translate('letter_account_open_again'),
            EmailTemplateKey::ACCOUNT_BLOCK => translate('letter_account_closed'),
            EmailTemplateKey::ACCOUNT_UNBLOCK => translate('letter_account_open_again'),
            EmailTemplateKey::FORGET_PASSWORD, EmailTemplateKey::RESET_PASSWORD_VERIFICATION => translate('letter_new_password'),
            EmailTemplateKey::ORDER_RECEIVED => translate('letter_new_order'),
            EmailTemplateKey::ORDER_PLACE => translate('letter_thank_you_for_the_order'),
            EmailTemplateKey::ORDER_DELIVERED => translate('letter_order_delivered'),
            EmailTemplateKey::REGISTRATION_VERIFICATION => translate('letter_code_of_the_new_account'),
            EmailTemplateKey::REGISTRATION_FROM_POS => translate('letter_account_made_at_the_till'),
            EmailTemplateKey::DIGITAL_PRODUCT_DOWNLOAD => translate('letter_digital_product_is_ready'),
            EmailTemplateKey::DIGITAL_PRODUCT_OTP => translate('letter_code_of_the_digital_product'),
            EmailTemplateKey::ADD_FUND_TO_WALLET => translate('letter_money_in_the_wallet'),
            default => translate(str_replace('-', '_', $letter)),
        };
    }

    public static function leavesWhen(string $letter): string
    {
        return match ($letter) {
            EmailTemplateKey::REGISTRATION => translate('leaves_when_a_vendor_has_asked_for_an_account'),
            EmailTemplateKey::REGISTRATION_APPROVED => translate('leaves_when_the_account_was_accepted'),
            EmailTemplateKey::REGISTRATION_DENIED => translate('leaves_when_the_account_was_refused'),
            EmailTemplateKey::ACCOUNT_SUSPENDED, EmailTemplateKey::ACCOUNT_BLOCK => translate('leaves_when_the_account_was_stopped'),
            EmailTemplateKey::ACCOUNT_ACTIVATION, EmailTemplateKey::ACCOUNT_UNBLOCK => translate('leaves_when_the_account_was_opened_again'),
            EmailTemplateKey::FORGET_PASSWORD, EmailTemplateKey::RESET_PASSWORD_VERIFICATION => translate('leaves_when_somebody_has_asked_for_a_new_password'),
            EmailTemplateKey::ORDER_RECEIVED => translate('leaves_when_a_new_order_has_come_in'),
            EmailTemplateKey::ORDER_PLACE => translate('leaves_when_a_customer_has_ordered'),
            EmailTemplateKey::ORDER_DELIVERED => translate('leaves_when_the_order_was_handed_over'),
            EmailTemplateKey::REGISTRATION_VERIFICATION => translate('leaves_when_a_new_account_confirms_its_address'),
            EmailTemplateKey::REGISTRATION_FROM_POS => translate('leaves_when_an_account_was_made_at_the_till'),
            EmailTemplateKey::DIGITAL_PRODUCT_DOWNLOAD => translate('leaves_when_a_digital_product_can_be_downloaded'),
            EmailTemplateKey::DIGITAL_PRODUCT_OTP => translate('leaves_when_somebody_wants_to_download_a_digital_product'),
            EmailTemplateKey::ADD_FUND_TO_WALLET => translate('leaves_when_money_came_into_the_wallet'),
            default => '',
        };
    }

    /**
     * Only what the letter really gets: what its shipped text and its text of today use, and the three that every letter gets. Anything else would
     * arrive in its braces.
     *
     * @return array<string, string> placeholder => what stands there when the letter arrives
     */
    public static function filledIn(string $reader, string $letter, string $textOfToday = ''): array
    {
        $templates = new EmailTemplateService;
        $texts = $templates->getTitleData(userType: $reader, templateName: $letter) . $templates->getBodyData(userType: $reader, templateName: $letter) . $textOfToday;
        preg_match_all('/{[a-zA-Z]+}/', $texts, $found);
        $words = [
            '{userName}' => translate('name_of_the_customer'), '{vendorName}' => translate('name_of_the_vendor'), '{adminName}' => translate('name_of_the_manager'), '{shopName}' => translate('name_of_the_vendors_shop'),
            '{deliveryManName}' => translate('name_of_the_courier'), '{orderId}' => translate('number_of_the_order'), '{emailId}' => translate('address_of_the_reader'),
            '{companyName}' => translate('name_of_the_shop'), '{websiteUrl}' => translate('address_of_the_shop'), '{currentYear}' => translate('this_year'),
        ];

        return array_intersect_key($words, array_flip([...$found[0], ...self::FILLED_IN_EVERY_LETTER]));
    }
}
