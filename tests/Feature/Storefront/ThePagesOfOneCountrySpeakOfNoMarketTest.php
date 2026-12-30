<?php

namespace Tests\Feature\Storefront;

use App\Models\Admin;
use App\Models\Seller;
use App\Models\Setting;
use App\Services\Admin\SettingsIndexService;
use App\Services\Storefront\StorefrontChoice;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsBusinessPages;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The approvals, the list of the shops, the gateways, the taxes and the index of the settings spoke of markets in a shop that has one country. With several countries on,
 * each says what it said, and what is written of another country is told whichever way the switch stands (DEF-PORT-160).
 */
class ThePagesOfOneCountrySpeakOfNoMarketTest extends TestCase
{
    use BuildsBusinessPages;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildBusinessPageTables();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        View::share('errors', new ViewErrorBag());
        config(['gcc.storefronts.enabled' => false, 'gcc.storefronts.default_country' => 'SA']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_a_waiting_change_names_its_market_only_where_that_tells_something(): void
    {
        $market = fn (?string $country): bool => str_contains($this->aWaitingChangeOf($country), '<dt>' . translate('market') . '</dt>');

        $this->assertSame([false, false, true], [$market(null), $market('SA'), $market('KW')]);

        $this->sellInSeveralCountries();

        $this->assertSame([true, true, true], [$market(null), $market('SA'), $market('KW')]);
        $this->assertStringContainsString(translate('every_market'), $this->aWaitingChangeOf(null));
    }

    public function test_the_list_of_the_shops_has_a_column_of_markets_only_where_there_are_some_to_tell(): void
    {
        $list = fn (array $markets): string => view('admin-views.vendor.partials._ledger-of-shops', ['vendors' => collect([$this->aShop(id: 7), $this->aShop(id: 8)]), 'markets' => $markets])->render();

        $ofOne = $list([7 => ['SA']]);
        $this->assertStringNotContainsString(e(translate('markets')), $ofOne);
        $this->assertStringNotContainsString(StorefrontChoice::nameOf(country: 'SA'), $ofOne);
        $this->assertStringNotContainsString(e(translate('markets')), $list([]));

        $withAnother = $list([7 => ['SA'], 8 => ['KW', 'SA']]);
        $this->assertStringContainsString(e(translate('markets')), $withAnother);
        $this->assertStringContainsString(StorefrontChoice::nameOf(country: 'KW'), $withAnother, 'the products of a time the shop sold in Kuwait say so');

        $this->sellInSeveralCountries();

        $this->assertStringContainsString(StorefrontChoice::nameOf(country: 'SA'), $list([7 => ['SA']]));
        $this->assertStringContainsString(e(translate('markets')), $list([]));
    }

    public function test_a_gateway_that_does_not_take_the_shops_currency_says_so_in_words_about_the_shop(): void
    {
        $this->assertTheWords(
            page: fn (): string => $this->theGatewayThatCollectsNowhere(),
            ofOne: translate('it_is_on_and_does_not_take_the_currency_of_the_shop'),
            ofSeveral: translate('no_open_market_uses_a_currency_it_takes'),
        );
    }

    /** @return array<string, array{0: Closure(): string, 1: Closure(): string, 2: Closure(): string}> */
    public static function pagesAndTheirWords(): array
    {
        return [
            'the taxes' => [
                static fn (): string => view('taxmodule::6valley.tax.tax_list', ['existTaxVatData' => false, 'vatTaxes' => collect(), 'marketsOfATax' => []])->render(),
                static fn (): string => translate('every_rate_that_can_stand_on_a_receipt'),
                static fn (): string => translate('every_rate_that_can_stand_on_a_receipt_and_the_markets_whose_orders_carry_it'),
            ],
            'the index of the settings' => [
                static fn (): string => json_encode(app(SettingsIndexService::class)->groups(), JSON_UNESCAPED_UNICODE),
                static fn (): string => translate('store_name_logo_contact_details_and_country'),
                static fn (): string => translate('store_name_logo_contact_details_and_default_country'),
            ],
        ];
    }

    #[DataProvider('pagesAndTheirWords')]
    public function test_a_page_says_what_it_is_for_in_words_about_one_country(Closure $page, Closure $ofOne, Closure $ofSeveral): void
    {
        $this->actingAs((new Admin)->forceFill(['id' => 1, 'admin_role_id' => 1]), 'admin');

        $this->assertTheWords(page: $page, ofOne: $ofOne(), ofSeveral: $ofSeveral());
    }

    public function test_the_page_of_the_countries_says_in_plain_words_that_nothing_on_it_is_in_force(): void
    {
        foreach (['en', 'sa', 'ae', 'ks'] as $language) {
            $says = trans('messages.storefronts_are_switched_off_so_nothing_reads_these_decisions_yet', locale: $language);

            $this->assertStringNotContainsString('torefront', $says);
            $this->assertStringNotContainsString('GCC_', $says);
        }
    }

    private function assertTheWords(Closure $page, string $ofOne, string $ofSeveral): void
    {
        $before = $page();
        $this->assertStringContainsString(e($ofOne), $before);
        $this->assertStringNotContainsString(e($ofSeveral), $before);

        $this->sellInSeveralCountries();

        $this->assertStringContainsString(e($ofSeveral), $page());
    }

    private function aWaitingChangeOf(?string $country): string
    {
        $request = (object) ['workflow' => 'panel_store_switch', 'request_note' => 'Because', 'country' => $country, 'payload' => [], 'used_at' => null, 'expires_at' => Carbon::parse('2026-12-01')];

        return view('admin-views.marketplace.partials._what-an-approval-is-about', ['req' => $request, 'asker' => 'Mona'])->render();
    }

    private function theGatewayThatCollectsNowhere(): string
    {
        $gateway = (new Setting)->forceFill(['id' => 'a', 'key_name' => 'tap', 'mode' => 'live', 'is_active' => 1, 'live_values' => ['gateway' => 'tap', 'status' => 1], 'test_values' => []]);

        return view('admin-views.third-party.payment-method._gateway-plate', [
            'gateway' => $gateway, 'gatewayName' => 'Tap', 'gatewayImgPath' => null, 'gatewayReadyToUse' => true, 'brokenGateways' => [], 'rehearsingGateways' => [], 'collectsIn' => [],
        ])->render();
    }

    private function aShop(int $id): Seller
    {
        $seller = (new Seller)->forceFill(['id' => $id, 'f_name' => 'Mona', 'l_name' => 'Ali', 'email' => "shop{$id}@example.com", 'phone' => '0500000000', 'status' => 'approved']);
        $seller->product_count = 3;
        $seller->shipped_orders_count = 2;

        return $seller->setRelation('shop', null);
    }

    private function sellInSeveralCountries(): void
    {
        config(['gcc.storefronts.enabled' => true]);
    }
}
