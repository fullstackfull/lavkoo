<?php

namespace Tests\Feature\MyFatoorah;

use App\Models\PaymentRequest;
use App\Services\Payments\PaymentAccountBinding;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * D2-07: AN INVOICE MADE AT A COMPANY'S MERCHANT SAYS WHAT IS TRUE IN THAT COMPANY'S MARKET.
 *
 * Beside the amount and its currency an invoice tells the merchant two things more: how its customer can be reached, and which payment methods to
 * show. Both were written for the one Saudi account. A customer's number carries the customer's own dialling code, whichever merchant sells, and a
 * company's invoice is shown every method its own merchant has; a Saudi customer of the platform's merchant is told of as always.
 */
class WhatAnInvoiceSaysIsOfTheMarketThatSoldTest extends SeveralMerchantsTestCase
{
    /** @return array<string, array{string, string, string, string}> the merchant, the number as it was typed, and the code and number it is told */
    public static function numbersAsTheyWereTyped(): array
    {
        return [
            'a Kuwaiti number, at the Kuwaiti merchant' => [self::KUWAITI, '50123456', '965', '50123456'],
            'the same written with its country' => [self::KUWAITI, '+965 5012 3456', '965', '50123456'],
            'an Emirati number, at the Kuwaiti merchant' => [self::KUWAITI, '00971501234567', '971', '501234567'],
            'a Saudi number, at the Saudi merchant' => [self::SAUDI, '0551234567', '966', '551234567'],
            'a Kuwaiti number, at the Saudi merchant' => [self::SAUDI, '+96550123456', '965', '50123456'],
            'a Saudi number, at the platform\'s' => [self::PLATFORM, '0551234567', '966', '551234567'],
            'the same with its country, at the platform\'s' => [self::PLATFORM, '00966551234567', '966', '551234567'],
            'a Kuwaiti number, at the platform\'s' => [self::PLATFORM, '+96550123456', '965', '50123456'],
            'an Emirati number, at the platform\'s' => [self::PLATFORM, '+971501234567', '971', '501234567'],
            'a number of no market of ours, at the platform\'s' => [self::PLATFORM, '+201001234567', '966', '201001234567'],
            'a number of no market of ours, at the Kuwaiti merchant' => [self::KUWAITI, '1234567', '966', '1234567'],
        ];
    }

    /** A number is told as the customer's own, whoever sells to them. One whose country cannot be told goes as every number did before. */
    #[DataProvider('numbersAsTheyWereTyped')]
    public function test_a_customers_number_is_sent_under_its_own_dialling_code(string $merchant, string $typed, string $code, string $number): void
    {
        if ($merchant !== self::PLATFORM) {
            $this->openTheCompanysAccounts();
        }

        ['order' => $payment] = $this->placedIn($merchant === self::KUWAITI ? 'KW' : 'SA', ['order' => 45.10], phone: $typed);
        $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        [$sent] = $this->myFatoorah->calls();

        $this->assertSame(self::MERCHANTS[$merchant]['key'], $sent['key']);
        $this->assertSame(
            ['Name' => 'A Customer', 'Email' => 'customer@example.test', 'Mobile' => ['CountryCode' => $code, 'Number' => $number]],
            json_decode($sent['body'], true)['Customer'],
        );
    }

    /** The country a number is told under when it cannot be told is the shop's own, and a shop of Iraq is not in Saudi Arabia. */
    public function test_a_number_of_no_market_goes_under_the_code_of_the_shops_own_country(): void
    {
        config(['home.phone.country_code' => '964']);
        ['order' => $payment] = $this->placedIn('SA', ['order' => 45.10], phone: '009641234567');

        $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        [$sent] = $this->myFatoorah->calls();

        $this->assertStringContainsString('"Mobile":{"CountryCode":"964","Number":"1234567"}', $sent['body']);
    }

    /** A number with no code is of the market the payment was started in, also where that market charges in the platform's money at its account. */
    public function test_a_number_with_no_code_is_of_the_market_the_payment_was_started_in(): void
    {
        $this->openTheCompanysAccounts();
        config(['gcc.storefronts.payment_accounts.enabled' => false]);
        ['order' => $payment] = $this->placedIn('KW', ['order' => 45.10], phone: '50123456');
        PaymentRequest::whereKey($payment)->update(['currency_code' => 'SAR']);

        $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        [$sent] = $this->myFatoorah->calls();

        $this->assertSame(self::MERCHANTS[self::PLATFORM]['key'], $sent['key']);
        $this->assertStringContainsString('"Mobile":{"CountryCode":"965","Number":"50123456"}', $sent['body']);
    }

    /** What an operator ticks on the platform's page are methods of the platform's merchant, and a company's may not have one of them. */
    public function test_the_methods_chosen_for_the_platforms_page_are_chosen_for_no_companys(): void
    {
        $this->configRepo()->save(settings: ['enabled_methods' => ['md', 'stc']]);
        $this->configRepo();
        $placed[self::PLATFORM] = $this->placedIn('SA', ['order' => 150.75])['order'];
        $this->openTheCompanysAccounts();
        $placed[self::SAUDI] = $this->placedIn('SA', ['order' => 45.10])['order'];
        $placed[self::KUWAITI] = $this->placedIn('KW', ['order' => 12.345])['order'];

        foreach ([self::PLATFORM => ['md', 'stc'], self::SAUDI => null, self::KUWAITI => null] as $merchant => $shown) {
            $this->start($placed[$merchant])->assertRedirectContains('portal.myfatoorah.com');
            [$sent] = $this->myFatoorah->calls();

            $this->assertSame($shown, json_decode($sent['body'], true)['DisplayPaymentMethods'] ?? null, "the {$merchant} merchant's page");
        }
    }

    /** The checkout still spells this gateway two ways, and both are one gateway: the payment names its company's account and goes through it. */
    public function test_an_older_spelling_of_the_gateway_names_the_same_account(): void
    {
        $kuwaiti = $this->openTheCompanysAccounts()[self::KUWAITI];
        ['order' => $payment] = $this->placedIn('KW', ['order' => 12.345], gateway: 'my_fatoorah');
        $stamp = app(PaymentAccountBinding::class)->of(payment: PaymentRequest::find($payment));

        $this->assertSame((int) $kuwaiti->id, $stamp?->accountId);
        $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        $this->assertSent([$this->aStart(self::KUWAITI, '12.345 KWD')]);
    }
}
