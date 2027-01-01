<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Services\Address\AddressSchema;
use App\Services\DeliverySyria\DeliverySyriaConfigService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Request as RequestFacade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\BuildsAdvancedSearchSchema;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The panel of a shop that sells in one country leads to no page that only another country has a use for (DEF-PORT-152 to 154).
 *
 * The menu and the search of the panel are asked the way a person asks them. What a shop has stored keeps its page within reach, and a shop that sells in several
 * countries is led everywhere.
 */
class ThePanelLeadsAShopToNoPageOfAnotherCountryTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;
    use BuildsAdvancedSearchSchema;
    use BuildsFulfillmentSchema;
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const COURIER = 'admin/third-party/delivery-syria';

    private const ADDRESS_SYSTEM = 'admin/address-system';

    private const GATEWAY = 'admin/third-party/payment-method/myfatoorah';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildAdvancedSearchSchema();
        $this->runStaffScopeMigration();
        config(['gcc.storefronts.enabled' => false]);
        session(['local' => 'en']);
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    #[DataProvider('shopsAndTheCourierOfSyria')]
    public function test_the_courier_of_syria_is_offered_where_it_delivers(string $home, bool $isOffered): void
    {
        $this->becomeAShopOf($home);

        $this->assertSame($isOffered, $this->isATab(self::COURIER));
        $this->assertSame($isOffered, in_array(self::COURIER, $this->pagesFoundFor('Delivery syria'), true));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function shopsAndTheCourierOfSyria(): array
    {
        return ['Saudi Arabia' => ['SA', false], 'Iraq' => ['IQ', false], 'Kuwait' => ['KW', false], 'Syria' => ['SY', true]];
    }

    public function test_the_courier_of_syria_stays_within_reach_of_a_shop_that_stored_something_about_it_or_sells_in_several_countries(): void
    {
        $this->becomeAShopOf('KW');
        config(['gcc.storefronts.enabled' => true]);
        $this->assertTrue($this->isATab(self::COURIER));
        $this->assertContains(self::COURIER, $this->pagesFoundFor('Delivery syria'));

        config(['gcc.storefronts.enabled' => false]);
        $this->assertFalse($this->isATab(self::COURIER));
        $this->openThePage(self::COURIER);
        $this->assertTrue($this->isATab(self::COURIER), 'whoever opened its page by the address sees where they are');

        $this->openThePage('admin/third-party/mail');
        app(DeliverySyriaConfigService::class)->save(['status' => 0, 'hub_id' => '7']);
        $this->assertTrue($this->isATab(self::COURIER));
        $this->assertContains(self::COURIER, $this->pagesFoundFor('Delivery syria'));
    }

    #[DataProvider('shopsAndTheSaudiAddresses')]
    public function test_the_search_finds_the_system_of_the_saudi_addresses_where_the_menu_leads_to_it(string $home, bool $isOffered): void
    {
        $this->becomeAShopOf($home);
        $itsPages = array_filter($this->pagesOfTheIndex(), static fn (string $page): bool => str_starts_with($page, self::ADDRESS_SYSTEM));
        $this->assertCount(6, $itsPages);

        $this->assertSame($isOffered, AddressSchema::isOfferedToThisShop());
        $this->assertSame($isOffered ? $itsPages : [], array_intersect($itsPages, [
            ...$this->pagesFoundFor('address system'), ...$this->pagesFoundFor('abilities'), ...$this->pagesFoundFor('regions'), ...$this->pagesFoundFor('cities'), ...$this->pagesFoundFor('legacy'), ...$this->pagesFoundFor('import'),
        ]));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function shopsAndTheSaudiAddresses(): array
    {
        return ['Saudi Arabia' => ['SA', true], 'Iraq' => ['IQ', false], 'Kuwait' => ['KW', false], 'Syria' => ['SY', false]];
    }

    public function test_the_saudi_addresses_stay_within_reach_of_a_shop_that_uses_them_or_sells_in_several_countries(): void
    {
        $this->becomeAShopOf('KW');
        config(['gcc.storefronts.enabled' => true]);
        $this->assertContains(self::ADDRESS_SYSTEM, $this->pagesFoundFor('address system'));

        config(['gcc.storefronts.enabled' => false]);
        $this->assertNotContains(self::ADDRESS_SYSTEM, $this->pagesFoundFor('address system'));

        AddressSchema::setMode(AddressSchema::MODE_SOFT);
        $this->assertContains(self::ADDRESS_SYSTEM, $this->pagesFoundFor('address system'));
    }

    #[DataProvider('shopsAndTheNameOfTheGateway')]
    public function test_the_search_calls_the_gateway_of_myfatoorah_as_its_own_page_does(string $home, string $name, bool $isFoundAsSaudi): void
    {
        $this->becomeAShopOf($home);

        $this->assertSame([$name], $this->namesFoundFor('MyFatoorah', self::GATEWAY));
        $this->assertSame($isFoundAsSaudi ? [$name] : [], $this->namesFoundFor('Saudi', self::GATEWAY));
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    public static function shopsAndTheNameOfTheGateway(): array
    {
        return [
            'Saudi Arabia' => ['SA', 'MyFatoorah: Saudi Arabia', true], 'Iraq' => ['IQ', 'MyFatoorah', false],
            'Kuwait' => ['KW', 'MyFatoorah', false], 'Syria' => ['SY', 'MyFatoorah', false],
        ];
    }

    /** @return list<string> */
    private function pagesOfTheIndex(): array
    {
        return array_column(json_decode((string) file_get_contents(public_path('json/admin/admin_formatted_routes.json')), true), 'uri');
    }

    private function openThePage(string $address): void
    {
        $this->app->instance('request', Request::create('/' . $address));
        RequestFacade::clearResolvedInstance('request');
    }

    private function isATab(string $page): bool
    {
        $menu = view('admin-views.third-party._third-party-others-menu')->render();
        $this->assertStringContainsString('admin/third-party/map-api"', $menu);

        return str_contains($menu, $page . '"');
    }

    /** @return list<string> the addresses the search of the panel answers with */
    private function pagesFoundFor(string $typed): array
    {
        return array_column($this->foundFor($typed), 'uri');
    }

    /** @return list<string> the names under which the search of the panel offers this page */
    private function namesFoundFor(string $typed, string $page): array
    {
        return array_column(array_filter($this->foundFor($typed), static fn (array $hit): bool => $hit['uri'] === $page), 'page_title_value');
    }

    /** @return list<array<string, mixed>> */
    private function foundFor(string $typed): array
    {
        $answer = $this->actingAs(Admin::query()->findOrFail(1), 'admin')->getJson('/admin/v2/advanced-search?' . http_build_query(['keyword' => $typed]))->assertOk();

        return array_merge([], ...array_values($answer->json('result') ?? []));
    }
}
