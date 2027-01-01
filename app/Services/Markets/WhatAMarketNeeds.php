<?php

namespace App\Services\Markets;

use App\Models\AddressRegion;
use App\Services\Address\AddressSchema;
use App\Services\Notification\NotificationProfiles;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontPreflight;

/**
 * Who has the say over each thing a new market needs, and what it sells without and a person still has to decide. What the lifecycle refuses to open a market
 * without is asked of {@see StorefrontPreflight}; nothing here holds an opening back.
 */
final class WhatAMarketNeeds
{
    public const PLACES = 'places_of_its_addresses';

    public const SMALLEST_ORDER = 'smallest_order';

    public const FREE_SHIPPING = 'free_shipping';

    public const CODES = 'account_that_sends_the_codes';

    public const COVERAGE = 'coverage_of_the_courier';

    public const RETURNS = 'address_of_the_returns';

    public function __construct(
        private readonly StorefrontCurrency $currency,
        private readonly NotificationProfiles $messages,
    ) {
    }

    /** @return list<array{key: string, label: string, approver: string, is_there: ?bool, step: ?string}> what holds no opening back and is decided all the same; `is_there` is null for what the platform cannot know */
    public function besidesTheOpening(string $code): array
    {
        $amounts = $this->currency->amountsGiven($code);
        $row = static fn (string $key, string $label, ?bool $isThere, ?string $step): array => [
            'key' => $key, 'label' => $label, 'approver' => self::approverOf($key), 'is_there' => $isThere, 'step' => $step,
        ];

        return [
            $row(self::PLACES, translate('its_governorates_and_cities_can_be_picked_from_a_list'), $this->hasPlaces(StorefrontCountry::of($code)), 'language_and_places'),
            $row(self::SMALLEST_ORDER, translate('the_smallest_order_in_its_own_currency_is_decided'), $amounts['minimum_order_amount'] !== null, 'money'),
            $row(self::FREE_SHIPPING, translate('the_amount_from_which_shipping_is_free_is_decided'), $amounts['free_delivery_over_amount'] !== null, 'money'),
            $row(self::CODES, translate('sign_in_codes_leave_through_an_account_of_its_own'), $this->sendsItsOwnCodes($code), null),
            $row(self::COVERAGE, translate('the_courier_said_which_cities_it_reaches_and_in_how_many_days'), null, 'payment_and_shipping'),
            $row(self::RETURNS, translate('the_address_returned_goods_are_sent_to_is_agreed'), null, 'payment_and_shipping'),
        ];
    }

    private function hasPlaces(string $country): bool
    {
        return AddressSchema::mastersReady() && AddressRegion::query()->where('country_code', $country)->where('is_active', true)->exists();
    }

    private function sendsItsOwnCodes(string $code): bool
    {
        return $this->messages->isEnabled() && in_array($code, $this->messages->marketsServedByTheirOwnAccount(channel: NotificationProfiles::SMS), true);
    }

    public static function approverOf(string $key): string
    {
        return match ($key) {
            StorefrontPreflight::LEGAL_TEXTS => translate('approver_of_the_legal_texts'),
            StorefrontPreflight::LEGAL_REVIEW => translate('approver_a_lawyer_of_the_country'),
            StorefrontPreflight::TAX => translate('approver_a_tax_adviser_of_the_country'),
            StorefrontPreflight::LEGAL_ENTITY => translate('approver_the_owner'),
            StorefrontPreflight::CURRENCY, StorefrontPreflight::PAYMENT_ACCOUNT, self::SMALLEST_ORDER, self::FREE_SHIPPING => translate('approver_the_finance_manager'),
            StorefrontPreflight::SHIPPING, StorefrontPreflight::WAREHOUSE, self::PLACES, self::COVERAGE, self::RETURNS => translate('approver_the_operations_manager'),
            StorefrontPreflight::CATALOGUE, StorefrontPreflight::THEME => translate('approver_the_shop_manager'),
            self::CODES => translate('approver_the_technical_manager'),
            default => translate('approver_the_owner'),
        };
    }
}
