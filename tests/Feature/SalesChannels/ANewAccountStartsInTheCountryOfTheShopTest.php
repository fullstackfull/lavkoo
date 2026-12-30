<?php

namespace Tests\Feature\SalesChannels;

use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Support\ChannelSettings;
use App\Services\SalesChannels\Trendyol\TrendyolClient;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;

/**
 * Connecting a sales channel began in Saudi Arabia in every shop: the storefront of Trendyol and the country of noon were chosen before anybody chose, and the id of Amazon's
 * Saudi marketplace stood in the empty field (DEF-PORT-158).
 */
class ANewAccountStartsInTheCountryOfTheShopTest extends AdminSalesChannelsTestCase
{
    use BecomesAShopOfAnotherCountry;

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> the shop, then what Trendyol, noon and Amazon start with */
    public static function shops(): array
    {
        return [
            'Saudi Arabia' => ['SA', 'SA', 'sa', 'A17E79C6D8DWNP'],
            'the Emirates' => ['AE', 'AE', 'ae', 'A2VIGQ35RCS4UG'],
            'Kuwait, which Trendyol alone serves' => ['KW', 'KW', '', ''],
            'Iraq, which none of them serves' => ['IQ', '', '', ''],
        ];
    }

    #[DataProvider('shops')]
    public function test_a_new_account_starts_in_the_country_of_the_shop_and_nowhere_where_the_channel_does_not_serve_it(string $country, string $trendyol, string $noon, string $amazon): void
    {
        $this->becomeAShopOf($country);

        $this->assertSame($trendyol, $this->chosenIn(select: 'settings[storefront_code]', of: $this->formOf('trendyol')));
        $this->assertSame($noon, $this->chosenIn(select: 'settings[country_code]', of: $this->formOf('noon')));
        $form = $this->formOf('amazon');
        $this->assertSame(1, preg_match('/name="settings\[marketplace_ids\]"[^>]*placeholder="([^"]*)"/', $form, $placeholder));
        $this->assertSame($amazon, $placeholder[1]);
        $this->assertSame($country === 'SA' ? 2 : 0, substr_count($form, 'A17E79C6D8DWNP'), 'the marketplace of Saudi Arabia is an example in a Saudi shop alone');
    }

    public function test_a_noon_account_of_a_shop_noon_does_not_serve_is_not_made_for_another_country_unasked(): void
    {
        $this->becomeAShopOf('SY');

        $this->assertSame('ae', ChannelSettings::validate('noon', ['country_code' => 'ae'])['country_code']);
        $this->expectException(InvalidArgumentException::class);
        ChannelSettings::validate('noon', []);
    }

    public function test_a_trendyol_account_is_never_one_of_turkey_unasked(): void
    {
        $this->becomeAShopOf('SY');
        $list = $this->storefrontsOf($this->formOf('trendyol'));
        $this->assertStringContainsString('required', $list);
        preg_match_all('/<option value="([^"]*)"[^>]*>([^<]*)</', $list, $options);
        $this->assertSame(['', 'SA', 'AE', 'KW', 'TR'], $options[1]);
        $this->assertSame([translate('Select_from_dropdown'), 'Turkey'], [html_entity_decode($options[2][0]), $options[2][4]]);

        $this->connectTrendyol(storefront: '')->assertSessionHasErrors('settings.storefront_code');
        $this->assertSame(0, SalesChannelAccount::count());

        $this->connectTrendyol(storefront: 'TR')->assertSessionHasNoErrors();
        $turkish = SalesChannelAccount::query()->latest('id')->firstOrFail();
        $this->assertSame('', $turkish->setting('storefront_code'));
        $this->assertArrayNotHasKey('storeFrontCode', app(TrendyolClient::class)->headers($turkish, false), 'which is how Trendyol is told of its Turkish marketplace');
        $this->assertSame('', $this->chosenIn(select: 'settings[storefront_code]', of: $this->get(route('admin.sales-channels.accounts.show', $turkish))->assertOk()->getContent()), 'an account that exists keeps its empty storefront');

        $this->connectTrendyol(storefront: 'KW', number: '5550002')->assertSessionHasNoErrors();
        $this->assertSame('KW', app(TrendyolClient::class)->headers(SalesChannelAccount::query()->latest('id')->firstOrFail(), false)['storeFrontCode']);

        $this->expectException(InvalidArgumentException::class);
        ChannelSettings::validate('trendyol', []);
    }

    public function test_a_choice_of_turkey_is_kept_when_the_form_comes_back_for_another_reason(): void
    {
        $this->becomeAShopOf('IQ');
        $this->connectTrendyol(storefront: 'TR', number: 'abc')->assertSessionHasErrors('external_account_id');

        $this->assertSame('TR', $this->chosenIn(select: 'settings[storefront_code]', of: $this->formOf('trendyol')));
    }

    public function test_a_shop_trendyol_serves_connects_it_as_it_always_did(): void
    {
        $this->becomeAShopOf('SA');
        preg_match_all('/<option value="([^"]*)"/', $this->storefrontsOf($this->formOf('trendyol')), $options);

        $this->assertSame(['SA', 'AE', 'KW', ''], $options[1]);
        $this->connectTrendyol(storefront: '')->assertSessionHasNoErrors();
        $this->assertSame('', SalesChannelAccount::query()->firstOrFail()->setting('storefront_code'));
        $this->assertSame('SA', ChannelSettings::validate('trendyol', [])['storefront_code']);
    }

    private function connectTrendyol(string $storefront, string $number = '5550001'): TestResponse
    {
        return $this->from(route('admin.sales-channels.accounts.create', ['channel' => 'trendyol']))->post(route('admin.sales-channels.accounts.store'), [
            'channel' => 'trendyol', 'name' => "Trendyol {$number}", 'environment' => 'production', 'external_account_id' => $number, 'currency' => 'USD',
            'settings' => ['storefront_code' => $storefront, 'integration_name' => 'SelfIntegration', 'accept_language' => 'ar', 'torod_reference_field' => 'order_number', 'carrier_codes' => ''],
            'secrets' => ['api_key' => 'k', 'api_secret' => 's'],
        ]);
    }

    private function storefrontsOf(string $page): string
    {
        $this->assertSame(1, preg_match('/<select[^>]*name="settings\[storefront_code\]".*?<\/select>/s', $page, $list));

        return $list[0];
    }

    private function formOf(string $channel): string
    {
        return $this->get(route('admin.sales-channels.accounts.create', ['channel' => $channel]))->assertOk()->getContent();
    }

    /** What a browser sends for a list nobody touched: the option marked as chosen, else the first one. */
    private function chosenIn(string $select, string $of): string
    {
        $this->assertSame(1, preg_match('/<select[^>]*name="' . preg_quote($select, '/') . '".*?<\/select>/s', $of, $list));
        preg_match_all('/<option value="([^"]*)"( selected)?/', $list[0], $options);
        $chosen = array_search(' selected', array_map(rtrim(...), $options[2]), true);

        return $options[1][$chosen === false ? 0 : $chosen];
    }
}
