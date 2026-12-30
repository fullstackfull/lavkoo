<?php

namespace App\Services\Localization;

/**
 * An installation fills a few rows of every shop with names of its own, and gives them in English whatever language the shop speaks: its seven pages, the customer of the
 * counter, the first role, the three places of stock and the head of the page sellers register on. Nobody of the shop chose them, so a page says each in the language of its
 * reader. A name somebody wrote in its place is none of these any more and is shown as it was written.
 */
final class NamesAnInstallationGives
{
    /** The same name in the language of the page, or null for a name no installation gave. */
    public static function inTheLanguageOfThePage(string $name): ?string
    {
        return match ($name) {
            'About Us' => translate('About_Us'),
            'Terms And Conditions' => translate('Terms_And_Conditions'),
            'Privacy Policy' => translate('Privacy_Policy'),
            'Refund Policy' => translate('Refund_Policy'),
            'Return Policy' => translate('Return_Policy'),
            'Cancellation Policy' => translate('Cancellation_Policy'),
            'Shipping Policy' => translate('Shipping_Policy'),
            'Walk-In Customer' => translate('Walk-In-Customer'),
            'Master Admin' => translate('Master_Admin'),
            'Torod Point warehouse' => translate('location_type_torod_warehouse'),
            'M5AZN supplier stock' => translate('location_type_m5azn_supplier'),
            'Own warehouse' => translate('location_type_own_warehouse'),
            'Vendor Registration' => translate('vendor_registration'),
            'Create your own store.Already have store?' => translate('create_your_own_store.'),
            default => null,
        };
    }
}
