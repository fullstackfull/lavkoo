<?php

namespace Tests\Feature\Fulfillment;

use App\Http\Controllers\Admin\ThirdParty\DeliverySyriaController;
use App\Services\DeliverySyria\DeliverySyriaClient;
use App\Services\DeliverySyria\DeliverySyriaConfigService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\BuildsBusinessPages;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The name a shop goes by at the courier Delivery Syria (DEF-PORT-151).
 *
 * Every parcel carries it. The field stood filled with the name of one shop in every shop, so the parcels of the others reached the courier as that one's. A shop that
 * saved no name is shown an empty field and asked for its own before the courier is switched on; a shop that sends parcels already goes on sending what it sent.
 */
class TheCourierOfSyriaKnowsAShopByItsOwnNameTest extends TestCase
{
    use BuildsBusinessPages;
    use RestoresLanguageFiles;

    private const NAME_OF_ANOTHER_SHOP = 'pharmacyesyria';

    private const OWN_NAME = 'the-shop-of-the-test';

    private const COURIER = 'https://courier.example.test';

    private Migration $rates;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildBusinessPageTables();
        $this->rates = require database_path('installation-tables/2026_08_10_800010_create_delivery_syria_governorate_rates_table.php');
        $this->rates->up();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        View::share('errors', new ViewErrorBag());
        Http::preventStrayRequests();
        Http::fake([self::COURIER . '/*' => Http::response(['success' => true, 'parcel_id' => 1])]);
    }

    protected function tearDown(): void
    {
        $this->rates->down();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_a_shop_that_saved_no_name_is_shown_an_empty_field_and_told_where_the_name_comes_from(): void
    {
        $page = $this->page();

        $this->assertSame('', $this->nameInTheField($page));
        $this->assertStringNotContainsString(self::NAME_OF_ANOTHER_SHOP, $page);
        $this->assertStringContainsString('Ask the courier for it.', $page);
    }

    public function test_the_courier_is_not_switched_on_before_the_shop_wrote_its_name(): void
    {
        $this->save(['status' => 1, 'secret_token' => 'a-secret']);
        $this->assertSame([], $this->settings()->raw(), 'nothing of the form is stored');

        $this->save(['status' => 1, 'secret_token' => 'a-secret', 'platform' => self::OWN_NAME]);
        $this->assertSame(self::OWN_NAME, $this->nameInTheField($this->page()));
        $this->assertSame(self::OWN_NAME, $this->nameAParcelGoesOutUnder());
    }

    public function test_what_is_saved_while_the_courier_is_off_puts_no_name_in_the_shops_mouth(): void
    {
        $this->save(['status' => 0, 'hub_id' => '7']);

        $this->assertSame(['7', ''], [$this->settings()->raw()['hub_id'], $this->nameInTheField($this->page())]);
    }

    public function test_a_shop_whose_parcels_go_out_already_goes_on_under_the_same_name_and_sees_it(): void
    {
        $this->settings()->save(['status' => 1, 'secret_token' => 'a-secret', 'base_url' => self::COURIER]);

        $this->assertSame(self::NAME_OF_ANOTHER_SHOP, $this->nameAParcelGoesOutUnder());
        $this->assertSame(self::NAME_OF_ANOTHER_SHOP, $shown = $this->nameInTheField($this->page()));

        $this->save(['status' => 1, 'hub_id' => '7', 'platform' => $shown]);
        $this->assertSame(self::NAME_OF_ANOTHER_SHOP, $this->nameAParcelGoesOutUnder());

        $this->save(['status' => 1, 'platform' => self::OWN_NAME]);
        $this->assertSame(self::OWN_NAME, $this->nameAParcelGoesOutUnder());
    }

    private function page(): string
    {
        return app(DeliverySyriaController::class)->index(null)->render();
    }

    private function nameInTheField(string $page): string
    {
        $this->assertSame(1, preg_match('/name="platform" value="([^"]*)"/', $page, $field));

        return $field[1];
    }

    /** @param array<string, mixed> $sent */
    private function save(array $sent): void
    {
        app(DeliverySyriaController::class)->update(Request::create('/admin/third-party/delivery-syria', 'POST', $sent + ['base_url' => self::COURIER]));
    }

    private function settings(): DeliverySyriaConfigService
    {
        return app(DeliverySyriaConfigService::class);
    }

    private function nameAParcelGoesOutUnder(): string
    {
        app(DeliverySyriaClient::class)->createParcel(['invoice_no' => 1]);

        return Http::recorded(static fn (SentRequest $request): bool => str_contains($request->url(), 'create-with-security'))->last()[0]->header('X-Platform')[0];
    }
}
