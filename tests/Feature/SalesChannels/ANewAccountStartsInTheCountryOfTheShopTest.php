<?php

namespace Tests\Feature\SalesChannels;

use App\Services\SalesChannels\Support\ChannelSettings;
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
