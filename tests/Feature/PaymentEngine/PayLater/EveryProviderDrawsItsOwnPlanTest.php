<?php

namespace Tests\Feature\PaymentEngine\PayLater;

use App\Enums\Bnpl\WidgetMount;
use App\Services\Payments\Bnpl\Plans\PlanSources;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\Engine\Data\AccountInUse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EveryProviderDrawsItsOwnPlanTest extends TestCase
{
    /** @return array<string, array{string, ?string, string, string, string, string}> */
    public static function pricesAProviderDraws(): array
    {
        return [
            'Tabby, a Saudi merchant' => ['tabby', 'SA', 'SA', 'SAR', '200', 'https://checkout.tabby.sa/tabby-promo.js'],
            'Tabby, an Emirati merchant' => ['tabby', 'AE', 'AE', 'AED', '200', 'https://checkout.tabby.ai/tabby-promo.js'],
            'Tamara, Saudi Arabia' => ['tamara', null, 'SA', 'SAR', '200', 'https://cdn-sandbox.tamara.co/widget-v2/tamara-widget.js'],
            'Tamara, the Emirates' => ['tamara', null, 'AE', 'AED', '200', 'https://cdn-sandbox.tamara.co/widget-v2/tamara-widget.js'],
            'Tamara, Bahrain' => ['tamara', null, 'BH', 'BHD', '20.125', 'https://cdn-sandbox.tamara.co/widget-v2/tamara-widget.js'],
            'Tamara, Kuwait' => ['tamara', null, 'KW', 'KWD', '20.125', 'https://cdn-sandbox.tamara.co/widget-v2/tamara-widget.js'],
            'Tamara, Oman' => ['tamara', null, 'OM', 'OMR', '20.125', 'https://cdn-sandbox.tamara.co/widget-v2/tamara-widget.js'],
            'deema' => ['deema', null, 'KW', 'KWD', '20.125', 'https://sandbox-widget.deema.me'],
            'Taly' => ['taly', null, 'KW', 'KWD', '20.125', 'https://widget.taly.io/assets/js/taly-widget.js'],
        ];
    }

    #[Test]
    #[DataProvider('pricesAProviderDraws')]
    public function the_widget_comes_from_the_provider_and_carries_the_price(string $gateway, ?string $region, string $country, string $currency, string $amount, string $script): void
    {
        $widget = $this->under($gateway, $region, $country, $currency, $amount);

        $this->assertInstanceOf(ProviderWidget::class, $widget);
        $this->assertSame($script, $widget->script);
        $this->assertEquals((float) $amount, (float) ($widget->inputs['price'] ?? $widget->inputs['amount']));
        $this->assertStringNotContainsString('the-secret', json_encode($widget), 'Everything in a widget is public.');
    }

    /** @return array<string, array{string, ?string, string, string, string}> */
    public static function pricesNobodyProved(): array
    {
        return [
            'Tabby, whose merchant is in no region anybody wrote down' => ['tabby', null, 'SA', 'SAR', '200'],
            'Tabby, a Saudi merchant and dirhams' => ['tabby', 'SA', 'SA', 'AED', '200'],
            'Tabby, a Kuwaiti price' => ['tabby', 'AE', 'KW', 'KWD', '20'],
            'Tabby, a third of a halala' => ['tabby', 'SA', 'SA', 'SAR', '200.005'],
            'Tamara, a country it does not name' => ['tamara', null, 'EG', 'EGP', '200'],
            'Tamara, the money of another country' => ['tamara', null, 'SA', 'AED', '200'],
            'Tamara, nothing to pay' => ['tamara', null, 'SA', 'SAR', '0'],
            'deema, riyals' => ['deema', null, 'SA', 'SAR', '200'],
            'Taly, riyals' => ['taly', null, 'SA', 'SAR', '200'],
        ];
    }

    #[Test]
    #[DataProvider('pricesNobodyProved')]
    public function nothing_is_shown_where_the_documents_prove_nothing(string $gateway, ?string $region, string $country, string $currency, string $amount): void
    {
        $this->assertNull($this->under($gateway, $region, $country, $currency, $amount));
    }

    #[Test]
    public function a_key_or_a_plan_that_is_missing_shows_nothing(): void
    {
        foreach (['tabby' => ['SA', 'SAR'], 'tamara' => ['SA', 'SAR'], 'deema' => ['KW', 'KWD'], 'taly' => ['KW', 'KWD']] as $gateway => [$country, $currency]) {
            $this->assertNull($this->under($gateway, $country, $country, $currency, '20', ['merchant_id' => 'shop']), $gateway);
        }
    }

    #[Test]
    public function two_accounts_of_tabby_side_by_side_each_keep_their_own_platform_and_code(): void
    {
        $saudi = $this->under('tabby', 'SA', 'SA', 'SAR', '200', merchantCode: 'shop_sa');
        $emirati = $this->under('tabby', 'AE', 'AE', 'AED', '200', merchantCode: 'shop_ae');

        $this->assertSame(WidgetMount::CONSTRUCTOR, $saudi->mount);
        $this->assertSame(['shop_sa', 'shop_ae'], [$saudi->inputs['merchantCode'], $emirati->inputs['merchantCode']]);
        $this->assertStringStartsWith('https://checkout.tabby.sa/promos/', $saudi->learnMore);
        $this->assertStringStartsWith('https://checkout.tabby.ai/promos/', $emirati->learnMore);
    }

    #[Test]
    public function madfu_documents_no_plan_so_none_is_shown(): void
    {
        $this->assertNull(app(PlanSources::class)->of('madfu'));
    }

    #[Test]
    public function a_live_account_of_tamara_or_deema_loads_nothing_of_the_sandbox(): void
    {
        $this->assertStringNotContainsString('sandbox', json_encode($this->under('tamara', null, 'SA', 'SAR', '20', environment: 'live')));
        $this->assertStringNotContainsString('sandbox', json_encode($this->under('deema', null, 'KW', 'KWD', '20', environment: 'live')));
    }

    /** @param array<string, string>|null $keys */
    private function under(
        string $gateway,
        ?string $region,
        string $country,
        string $currency,
        string $amount,
        ?array $keys = null,
        ?string $merchantCode = null,
        string $environment = 'test',
    ): mixed {
        return app(PlanSources::class)->of($gateway)->under(new PriceShown(
            account: new AccountInUse(
                id: 1,
                gateway: $gateway,
                environment: $environment,
                region: $region,
                externalMerchant: null,
                credentials: $keys ?? ['public_key' => 'public', 'secret_key' => 'the-secret', 'api_key' => 'the-secret', 'merchant_id' => 'shop', 'number_of_payments' => '4'],
            ),
            market: $country,
            orderCountry: $country,
            currency: $currency,
            amount: $amount,
            language: 'en',
            merchantCode: $merchantCode,
        ));
    }
}
