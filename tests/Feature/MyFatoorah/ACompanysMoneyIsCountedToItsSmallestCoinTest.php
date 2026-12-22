<?php

namespace Tests\Feature\MyFatoorah;

use App\Services\MyFatoorah\Money;
use App\Services\MyFatoorah\RefundMoney;
use App\Services\Payments\ThreeDecimalGateways;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * D2-V1, D2-07: an amount taken by a company's own account keeps the decimals of its currency -- three for a dinar or an Omani rial, two for a dirham
 * or a Qatari riyal -- on the wire, in the comparison that settles it and in what is given back.
 *
 * Every payment here is started, returned from and refunded over its own route, and the merchant is one that keeps count
 * (Tests\Support\MyFatoorahMerchants).
 */
class ACompanysMoneyIsCountedToItsSmallestCoinTest extends SeveralMerchantsTestCase
{
    /** @return array<string, array{string, string, string, string, string}> the country, the currency, a price, the price less one coin, and one more */
    public static function everyMarketsMoney(): array
    {
        return [
            'Kuwait' => ['KW', 'KWD', '12.345', '12.344', '12.346'],
            'Bahrain' => ['BH', 'BHD', '0.005', '0.004', '0.006'],
            'Oman' => ['OM', 'OMR', '1234.567', '1234.566', '1234.568'],
            'the Emirates' => ['AE', 'AED', '45.15', '45.14', '45.16'],
            'Qatar' => ['QA', 'QAR', '99.95', '99.94', '99.96'],
        ];
    }

    #[DataProvider('everyMarketsMoney')]
    public function test_a_payment_is_asked_compared_and_given_back_to_the_last_coin(
        string $country,
        string $currency,
        string $price,
        string $less,
        string $more,
    ): void {
        $this->openAMerchantFor($country);
        $placed = $this->placedIn($country, ['paid' => (float) $price, 'short' => (float) $price, 'over' => (float) $price]);
        $as = "as {$this->theKeyOf($country)}";

        foreach ($placed as $payment) {
            $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        }
        $address = "http://localhost/api/payments/account/{$country}/webhook";
        $asked = "POST https://api.myfatoorah.com/v3/payments {$as}: {$price} {$currency}, notify {$address}";
        $this->assertSent([$asked, $asked, $asked]);

        // One coin less than the price, or one more, is another amount: nothing is settled and a person is told.
        foreach (['short' => $less, 'over' => $more] as $which => $amount) {
            $this->theCustomerReturns($placed[$which], $this->theCustomerPays($placed[$which], $amount));

            $this->assertSame('mismatch', $this->attemptOf($placed[$which])->status, "{$amount} paid for {$price}");
            $this->assertSame('amount_mismatch', $this->attemptOf($placed[$which])->last_error_code);
        }

        $paid = $this->theCustomerPays($placed['paid']);
        $this->theCustomerReturns($placed['paid'], $paid)->assertRedirectContains('payment-success');
        $this->assertSame([$placed['paid']], $GLOBALS['myfatoorah_success_calls']);
        $this->assertSame((float) $price, (float) $this->attemptOf($placed['paid'])->getRawOriginal('captured_amount'));
        $this->myFatoorah->calls();

        // Given back in two parts that make up the whole, and then not one coin more.
        $coin = RefundMoney::smallestUnitOf($currency);
        $this->refund($placed['paid'], $less);
        $this->refund($placed['paid'], $coin, comment: 'the last coin');
        $refunds = "POST https://api.myfatoorah.com/v3/refunds {$as}";
        $this->assertSent(["{$refunds}: {$less} of {$paid}", "{$refunds}: {$coin} of {$paid}"]);

        $this->refund($placed['paid'], $coin, comment: 'one more');
        $this->assertSent([], 'the account took ' . $price . ' and has given it back');
    }

    /** The same form sent twice is one refund, and an amount that differs by a fils is another form. */
    public function test_two_refunds_a_fils_apart_are_two_and_the_same_one_sent_again_is_one(): void
    {
        $this->openAMerchantFor('KW');
        ['order' => $payment] = $this->placedIn('KW', ['order' => 12.345]);
        $this->start($payment);
        $paid = $this->theCustomerPays($payment);
        $this->theCustomerReturns($payment, $paid);
        $this->myFatoorah->calls();

        foreach (['1.001', '1.002', '1.001'] as $amount) {
            $this->refund($payment, $amount);
        }

        $refunds = "POST https://api.myfatoorah.com/v3/refunds as {$this->theKeyOf('KW')}";
        $this->assertSent(["{$refunds}: 1.001 of {$paid}", "{$refunds}: 1.002 of {$paid}"]);
    }

    /** Whether this gateway may be handed three decimals at all is the owner's to say, and the repository says no in every place it is asked. */
    public function test_the_repository_ships_every_setting_that_opens_a_third_decimal_closed(): void
    {
        $shipped = ['gcc' => require config_path('gcc.php')];

        $this->assertSame([], data_get($shipped, ThreeDecimalGateways::SETTING));
        $this->assertFalse(data_get($shipped, Money::SWITCH));
        $this->assertFalse(data_get($shipped, RefundMoney::EXACT_MINOR_UNIT_SWITCH));
    }

    /** The merchant of this country's company, called on a host an operator has listed for it. */
    private function openAMerchantFor(string $country): void
    {
        config(["myfatoorah.account_hosts.{$country}.live" => 'https://api.myfatoorah.com']);
        $this->turnCompanyAccountsOn();
        $this->anAccountFor(country: $country, webhookSecret: 'secret', token: $country, environment: 'live');
        $this->myFatoorah->open(host: 'api.myfatoorah.com', key: $this->theKeyOf($country));
    }
}
