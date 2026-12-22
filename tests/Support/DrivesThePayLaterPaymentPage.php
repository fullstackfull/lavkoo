<?php

namespace Tests\Support;

use App\Models\Setting;
use App\Models\User;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\ThreeDecimalGateways;

/**
 * The website's payment page over a pay-later checkout. The shop has one gateway of its own, which takes the dinar as well, so that what a case takes
 * off the page is seen to be one method and not the list; and delivery is charged once per order, so the Kuwaiti basket comes to 55.000 on every page
 * and start of it. For a test case that extends ApiAddressTestCase.
 */
trait DrivesThePayLaterPaymentPage
{
    use BuildsAPayLaterCheckout;
    use DrivesTheWebsitesPaymentPage;

    protected function buildAPayLaterPaymentPage(): void
    {
        $this->buildAPayLaterCheckout();
        $this->theGatewaysThePlatformOffers([self::GATEWAY]);
        $this->theRoutingRulesTable();
        $this->theInstalledTheme();
        $settings = [
            'shipping_method' => 'inhouse_shipping', 'cash_on_delivery' => '{"status":0}', 'offline_payment' => '{"status":0}', 'wallet_status' => '0',
        ];
        foreach ($settings as $type => $value) {
            $this->setSetting($type, $value);
        }
        config([ThreeDecimalGateways::SETTING => ['tabby', self::GATEWAY], CurrencyMinorUnit::SWITCH => true]);
    }

    /** @return list<Setting> what the payment page of this customer's basket was handed */
    protected function theMethodsOnThePageOf(User $customer, string $country = 'KW', array $session = []): array
    {
        $this->withoutTheMiddlewareThatReadsTheRestOfTheShop();
        $this->renderNoViews();
        $address = $this->makeLegacyAddress($customer->id);

        return $this->actingAs($customer, 'customer')
            ->withHeader('X-Storefront', $country)
            ->withSession($session + ['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->from('/')->get(self::PAYMENT_PAGE)->assertOk()
            ->viewData('payment_gateways_list')->values()->all();
    }
}
