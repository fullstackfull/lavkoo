<?php

namespace App\Services\DiscountShares;

use App\Models\Coupon;
use App\Models\DiscountAgreement;
use App\Services\Commerce\RuleWords;
use App\Services\Storefront\CouponCountry;

/** What a shop answered about paying for a discount of the platform's, as the administration reads it. */
final class AgreementWords
{
    public static function ofTheState(string $state): string
    {
        return match ($state) {
            PlatformOffer::AGREED => translate('it_agreed_to_pay_its_part'),
            PlatformOffer::AGREED_BEFOREHAND => translate('it_agreed_beforehand_to_pay_its_part'),
            PlatformOffer::REFUSED => translate('it_refused_so_the_platform_pays_the_whole_discount'),
            default => translate('it_has_not_answered_until_then_the_platform_pays_the_whole_discount'),
        };
    }

    /** Whose hand gave the answer: "Layan, owner of the shop, in the vendor panel". */
    public static function ofTheHand(DiscountAgreement $decision): string
    {
        return implode(getDefaultLanguage() === 'en' ? ', ' : '، ', array_filter([
            $decision->decided_by_name,
            $decision->decided_by_type === 'seller' ? RuleWords::within(translate('owner_of_the_shop')) : RuleWords::within(translate('staff_of_the_platform')),
            match ($decision->decided_through) {
                'vendor_panel' => RuleWords::within(translate('in_the_vendor_panel')),
                'seller_app' => RuleWords::within(translate('in_the_seller_app')),
                default => RuleWords::within(translate('in_the_admin_panel')),
            },
        ]));
    }

    /** What the offer was called when it was answered. */
    public static function ofTheOffer(DiscountTerms|DiscountAgreement $offer): string
    {
        $title = $offer instanceof DiscountTerms ? $offer->title : ($offer->terms['title'] ?? null);

        return $title ?? ($offer->source === DiscountTerms::SET ? translate('bundle_buy_the_set') : translate('coupon'));
    }

    /**
     * What a customer is given, for the head of a ticket and its lines. The money of a coupon is written in the money of its own store.
     *
     * @return array{off: string, rows: list<array{string, string}>}
     */
    public static function ofTheDiscount(DiscountTerms $terms, ?Coupon $coupon): array
    {
        $money = static fn (mixed $amount): string => CouponCountry::inMoneyOf(
            coupon: $coupon,
            callback: static fn (): string => (string) setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode()),
        );
        $details = $terms->details;
        $isFreeDelivery = $coupon !== null && $details['coupon_type'] === 'free_delivery';

        return [
            'off' => match (true) {
                $isFreeDelivery => translate('free_delivery'),
                $terms->percentOff !== null => ($terms->percentOff + 0) . '%',
                default => $money($details['discount']),
            },
            'rows' => array_values(array_filter([
                $coupon !== null && !$isFreeDelivery && $terms->percentOff !== null && $details['max_discount'] > 0 ? [translate('maximum_discount'), $money($details['max_discount'])] : null,
                $coupon !== null ? [translate('minimum_purchase'), $money($details['min_purchase'])] : null,
                $details['starts'] ? [translate('from'), dateForItsReaders(date: $details['starts'], format: 'j M Y')] : null,
                $details['ends'] ? [translate('until'), dateForItsReaders(date: $details['ends'], format: 'j M Y')] : null,
            ])),
        ];
    }
}
