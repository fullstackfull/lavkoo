<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\BusinessSetting;
use App\Models\EntrustedParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fulfillment\Entrusted\EntrustedTestCase;
use Tests\Feature\Fulfillment\Entrusted\OpenedAccount;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\Fulfillment\OpensPanelPages;

/** A parcel somebody booked on the company's own page is brought here by its number, and the code Flextock shows there for an order. */
class AParcelBookedThereIsFollowedTest extends EntrustedTestCase
{
    use BuildsAdminEmployees;
    use OpensPanelPages;

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        $this->openThePanel();
    }

    public function test_the_goods_of_an_order_are_shown_without_asking_and_its_parcel_is_followed_and_never_booked(): void
    {
        $account = $this->bostaShipping();
        $this->orderOf([1 => [3, 300.0]]);
        $line = (int) DB::table('order_details')->value('id');
        $asked = Http::recorded()->count();
        $this->get($this->page($account) . '?order=100')->assertOk()->assertSee('name="units[' . $line . ']"', false);
        $this->assertSame($asked, Http::recorded()->count());

        $this->post($this->page($account), ['units' => [$line => 0]] + $this->said($line, '555'))->assertSessionHasErrors('units');
        $this->post($this->page($account), $this->said($line, '555'))->assertRedirect();
        $this->assertSame(0, ProviderFulfillment::query()->count(), 'the company does not know this number');

        $this->bosta->answerOnce('viewDelivery', ['success' => true, 'data' => ['trackingNumber' => '777', 'state' => ['code' => 10, 'value' => 'Pickup requested']]]);
        $this->post($this->page($account), $this->said($line, '777'))->assertSessionHasNoErrors();

        $followed = ProviderFulfillment::query()->sole();
        $this->assertSame([FulfillmentStatus::Submitted, '777'], [$followed->status, $followed->tracking_number]);
        $this->assertSame(0, $this->bosta->callsTo('createDelivery'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'shipping.parcel_booked_there_is_followed')->count());
        $this->get($this->page($account) . '?order=100')->assertSee('value="1"', false);
    }

    public function test_an_order_of_another_shop_is_as_if_it_were_not_there(): void
    {
        $account = $this->bostaShipping();
        CarrierAccountBook::of($account->provider)->save(id: $account->id, facts: ['storefront_country' => 'EG']);
        $this->orderOf([1 => [1, 90.0]], overrides: ['storefront_country' => 'SA']);
        $line = (int) DB::table('order_details')->value('id');

        $this->get($this->page($account) . '?order=100')->assertOk()->assertDontSee('name="units[', false)->assertSee(translate('this_shop_has_no_order_with_this_number'));
        $this->post($this->page($account), $this->said($line, '777'))->assertSessionHasErrors('order');
        $this->assertSame(0, ProviderFulfillment::query()->count());
    }

    public function test_the_code_of_flextock_is_kept_only_where_flextock_knows_it(): void
    {
        $account = $this->prepared($this->flextock());
        $parcel = $this->release($this->parcelOf($this->orderOf([1 => [1, 90.0]]), $account));
        $write = route('admin.fulfillment-providers.who-ships.booked.code', [$account->provider, $account->id, $parcel->id]);
        $this->get($this->page($account))->assertOk()->assertSee($write, false);

        $this->post($write, ['code' => 'FTT-OT-WRONG'])->assertRedirect();
        $this->assertNull(EntrustedParcel::ofShipment($parcel->id)->remote_code);

        $code = $this->flextock->codeOf('sim-user', $this->factsOf($parcel)->our_number);
        $this->post($write, ['code' => $code])->assertSessionHasNoErrors();
        $this->assertSame($code, EntrustedParcel::ofShipment($parcel->id)->remote_code);
        $this->get($this->page($account))->assertDontSee($write, false);
        $other = $this->bostaShipping();
        $this->post(route('admin.fulfillment-providers.who-ships.booked.code', [$other->provider, $other->id, $parcel->id]), ['code' => $code])->assertNotFound();
    }

    public function test_who_may_not_book_is_offered_nothing_and_changes_nothing(): void
    {
        $account = $this->bostaShipping();
        $this->orderOf([1 => [1, 90.0]]);
        $line = (int) DB::table('order_details')->value('id');
        BusinessSetting::query()->updateOrInsert(['type' => LogisticsRights::SETTING], ['value' => 1]);
        $this->actingAs($this->employeeHolding(['3rd_party_setup', LogisticsRight::Accounts->value]), 'admin');
        $asked = Http::recorded()->count();

        $this->get($this->page($account) . '?order=100')->assertOk()->assertDontSee('name="number"', false);
        $this->post($this->page($account), $this->said($line, '777'))->assertRedirect();

        $this->assertSame([0, $asked], [ProviderFulfillment::query()->count(), Http::recorded()->count()]);
    }

    private function page(OpenedAccount $account): string
    {
        return route('admin.fulfillment-providers.who-ships.booked', [$account->provider, $account->id]);
    }

    /** @return array<string, mixed> */
    private function said(int $line, string $number): array
    {
        return ['order' => 100, 'service' => 'shipping', 'number' => $number, 'units' => [$line => 2]];
    }
}
