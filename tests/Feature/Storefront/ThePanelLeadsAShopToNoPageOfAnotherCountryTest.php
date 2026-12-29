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
        $answer = $this->actingAs(Admin::query()->findOrFail(1), 'admin')->getJson('/admin/v2/advanced-search?' . http_build_query(['keyword' => $typed]))->assertOk();

        return array_column(array_merge([], ...array_values($answer->json('result') ?? [])), 'uri');
    }
}
