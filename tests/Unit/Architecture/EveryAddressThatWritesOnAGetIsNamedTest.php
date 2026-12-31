<?php

namespace Tests\Unit\Architecture;

use App\Services\Security\AddressesThatWriteOnAGet;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Tests\Support\WhatAnAddressWrites;
use Tests\TestCase;

/**
 * A link that changes something changes it for whoever opens it, with the session they carry. So every address asked by GET whose code writes is
 * named: refused when another site asks for it, or open with the reason. {@see WhatAnAddressWrites} says how a write is found and what it misses.
 */
final class EveryAddressThatWritesOnAGetIsNamedTest extends TestCase
{
    /** Named like a change, or making a request object of its own to ask a rule with, and read to the end: nothing is written. */
    private const ONLY_NAMED_LIKE_A_CHANGE = [
        'account-address-edit/{id}',
        'admin/delivery-man/ajax-order-status-history/{order}',
        'admin/long-sheets/{id}',
        'admin/products/stock-limit-status/{type}',
        'admin/profiles/settings-file/{file}',
        'customer/auth/login/update-info',
        'customer/auth/recover-password',
        'vendor/dashboard/order-status/{type}',
        'vendor/delivery-man/wallet/order-history-status/{order}',
        'vendor/long-sheets/{id}',
        'vendor/products/stock-limit-status',
    ];

    /**
     * The API is asked with a token in a header, which no page of another site can add, so these are not open to a foreign link. They stay on GET
     * because the installed apps ask for them so; a new one belongs on POST, PUT or DELETE.
     */
    private const API_ADDRESSES_THE_INSTALLED_APPS_KEEP = [
        'api/v1/auth/logout',
        'api/v1/cart',
        'api/v1/coupon/applicable-list',
        'api/v1/coupon/apply',
        'api/v1/customer/account-delete/{id}',
        'api/v1/customer/chat/get-messages/{type}/{id}',
        'api/v1/customer/compare/product-replace',
        'api/v1/customer/order/digital-product-download-otp-verify',
        'api/v1/customer/order/digital-product-download/{id}/{fileName?}',
        'api/v1/customer/order/place',
        'api/v1/customer/order/place-by-wallet',
        'api/v1/customer/support-ticket/close/{id}',
        'api/v1/deep-link/resolve',
        'api/v1/get-guest-id',
        'api/v1/notifications/seen',
        'api/v1/order/cancel-order',
        'api/v1/payment/myfatoorah/status',
        'api/v2/delivery-man/messages/get-message/{type}/{id}',
        'api/v2/seller/account-delete',
        'api/v2/seller/messages/get-message/{type}/{id}',
        'api/v2/seller/products/status-update',
        'api/v2/seller/shipping/all-category-cost',
        'api/v2/seller/shipping/selected-shipping-method',
        'api/v2/seller/shop-product-reviews-status',
        'api/v3/seller/account-delete',
        'api/v3/seller/delivery-man/delete/{id}',
        'api/v3/seller/messages/get-message/{type}/{id}',
        'api/v3/seller/notification/view',
        'api/v3/seller/orders/{id}',
        'api/v3/seller/payment-information/delete',
        'api/v3/seller/pos/get-invoice',
        'api/v3/seller/products/delete-image',
        'api/v3/seller/products/delete-preview-file',
        'api/v3/seller/products/restock-request-delete',
        'api/v3/seller/shipping/all-category-cost',
        'api/v3/seller/shipping/selected-shipping-method',
        'api/v3/seller/shop-product-reviews-status',
    ];

    public function test_every_address_of_the_site_and_the_panels_that_writes_on_a_get_is_on_one_of_the_two_lists(): void
    {
        $named = [...AddressesThatWriteOnAGet::REFUSED_FROM_ANOTHER_SITE, ...AddressesThatWriteOnAGet::open(), ...self::ONLY_NAMED_LIKE_A_CHANGE];
        $found = $this->writingAddresses(ofTheApi: false);

        $this->assertSame([], array_diff_key($found, array_flip($named)), 'ask for it by POST or DELETE, or name it in ' . AddressesThatWriteOnAGet::class);
        $this->assertSame($named, array_values(array_unique($named)), 'an address stands on both lists');
        $this->assertSame([], array_values(array_diff($named, $this->addressesAskedByGet())), 'named, and no longer asked by GET');
    }

    public function test_the_api_gains_no_address_that_writes_on_a_get(): void
    {
        $found = $this->writingAddresses(ofTheApi: true);

        $this->assertSame([], array_diff_key($found, array_flip(self::API_ADDRESSES_THE_INSTALLED_APPS_KEEP)), 'a new address that writes is asked by POST, PUT or DELETE');
        $this->assertSame([], array_values(array_diff(self::API_ADDRESSES_THE_INSTALLED_APPS_KEEP, array_keys($found))), 'it writes no longer; take it off the list');
    }

    public function test_the_reader_sees_a_write_that_stands_in_a_service_and_in_a_private_method(): void
    {
        $found = $this->writingAddresses(ofTheApi: true);

        $this->assertStringContainsString('CustomerAccountDeletionService', implode(' ', $found['api/v1/customer/account-delete/{id}']));
        $this->assertStringContainsString('BnplAuthorisation', implode(' ', $this->writingAddresses(ofTheApi: false)['payment/bnpl/return']));
        $this->assertArrayNotHasKey('api/v1/config', $found);
    }

    /** @return array<string, list<string>> */
    private function writingAddresses(bool $ofTheApi): array
    {
        $reader = new WhatAnAddressWrites();
        $found = [];
        foreach (Routes::getRoutes()->getRoutesByMethod()['GET'] as $route) {
            /** @var Route $route */
            if (str_starts_with($route->uri(), 'api/') !== $ofTheApi) {
                continue;
            }
            $writes = $reader->of(route: $route);
            if ($writes === [] && !$ofTheApi && $reader->saysItChanges(route: $route)) {
                $writes = ['its name says that it changes something'];
            }
            if ($writes !== []) {
                $found[$route->uri()] = $writes;
            }
        }

        return $found;
    }

    /** @return list<string> */
    private function addressesAskedByGet(): array
    {
        return array_values(array_map(static fn (Route $route): string => $route->uri(), Routes::getRoutes()->getRoutesByMethod()['GET']));
    }
}
