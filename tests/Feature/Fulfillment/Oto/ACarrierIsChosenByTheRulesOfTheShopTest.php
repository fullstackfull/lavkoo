<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Geography\PlaceService;
use App\Models\OtoChoiceRule;
use App\Models\OtoGoodsKind;
use App\Models\OtoGoodsLimit;
use App\Models\OtoPlace;
use App\Models\OtoQuote;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Oto\OtoParcels;
use App\Services\Fulfillment\Providers\Oto\OtoPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoRates;
use App\Services\Fulfillment\Providers\Oto\OtoRefusal;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use App\Services\Geography\Data\CarrierScope;
use Illuminate\Support\Facades\DB;

class ACarrierIsChosenByTheRulesOfTheShopTest extends OtoTestCase
{
    public function test_ranks_are_followed_and_what_is_left_out_says_why(): void
    {
        $account = $this->accountThatSends();
        $plan = $this->planOf($this->orderOf([1 => [1, 40.0]]), $account);

        $this->assertSame([7109, 2828], $this->offered($plan));
        OtoChoiceRule::query()->update(['rank_by' => OtoChoiceRule::OWN_ORDER]);
        $this->assertSame([2828, 7109], $this->offered($plan));
        $this->assertSame(['oto_this_carrier_is_not_allowed'], array_column(app(OtoParcels::class)->plan($plan)['left_out'], 'reason'));
        OtoChoiceRule::query()->delete();
        $this->assertSame([], $this->offered($plan), 'without a rule nothing is allowed');
    }

    public function test_the_rule_that_says_most_about_the_parcel_is_the_one(): void
    {
        $account = $this->accountThatSends();
        OtoChoiceRule::create(['oto_account_id' => $account->id, 'title' => 'This warehouse', 'pickup_location_code' => 'RUH-1', 'destination_country' => 'SA', 'carriers' => ['smsa']]);
        OtoChoiceRule::create(['oto_account_id' => $account->id, 'title' => 'Kuwait', 'pickup_location_code' => 'RUH-1', 'destination_country' => 'KW', 'carriers' => ['aramex']]);

        $this->assertSame([2828], $this->offered($this->planOf($this->orderOf([1 => [1, 40.0]]), $account)));
    }

    public function test_perfume_goes_only_with_who_is_known_to_take_it(): void
    {
        $account = $this->accountThatSends();
        $plan = $this->planOf($this->orderOf([1 => [1, 40.0]]), $account);
        OtoGoodsKind::create(['category_id' => 7, 'kind' => 'perfume']);
        $this->assertSame([], $this->offered($plan));

        OtoGoodsLimit::create(['oto_account_id' => $account->id, 'carrier_code' => 'smsa', 'kind' => 'perfume', 'is_taken' => true]);
        $this->assertSame([2828], $this->offered($plan));
    }

    public function test_the_same_service_is_not_shown_twice_and_cash_goes_only_where_it_is_taken(): void
    {
        $own = ['deliveryOptionId' => 9001, 'price' => 30] + $this->oto::offers()[0];
        $account = $this->accountThatSends(facts: ['own_options' => [$own]]);
        $order = $this->orderOf([1 => [1, 3500.0]], overrides: ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid']);
        $this->assertSame([], $this->offered($this->planOf($order, $account)), 'nobody here collects that much');

        $paid = $this->orderOf([1 => [1, 40.0]], orderId: 101);
        $this->assertSame([7109, 9001], $this->offered($this->planOf($paid, $account)), 'the own contract stands for the service both offer');
    }

    public function test_a_price_is_kept_for_its_time_and_for_its_own_question(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [1, 40.0]]);
        $this->offered($this->planOf($order, $account));
        $this->offered($this->planOf($order, $account));
        $this->assertSame(1, $this->oto->callsTo('checkOTODeliveryFee'));

        $this->offered($this->planOf($order, $account, [], lengthCm: 50.0, widthCm: 50.0, heightCm: 40.0));
        $this->assertSame(2, $this->oto->callsTo('checkOTODeliveryFee'));
        $this->assertSame(20, $this->oto->lastTo('checkOTODeliveryFee')['weight'], '50 x 50 x 40 / 5000, which is more than it weighs');
        $this->travel(31)->minutes();
        $this->offered($this->planOf($order, $account));
        $this->assertSame(3, $this->oto->callsTo('checkOTODeliveryFee'));
        $this->assertStringNotContainsString('Sara', json_encode(OtoQuote::all()));
    }

    public function test_the_list_of_cities_is_read_in_pages_with_an_identity_of_ours_and_the_words_of_oto(): void
    {
        $account = $this->accountThatSends();
        $scope = new CarrierScope(carrier: 'oto', accountId: $account->id, environment: 'test', country: 'SA');
        $page = app(OtoPlaces::class)->page($scope, OtoPlaces::CITY);

        $this->assertSame([5, 5, true, null], [count($page['rows']), $page['total'], $page['proves_the_end'], $page['next']]);
        $this->assertSame($page['rows'], app(OtoPlaces::class)->page($scope, OtoPlaces::CITY)['rows']);
        $this->assertSame("Al Wad'Een", $page['rows'][2]['fields']['city']);
        $this->assertContains(OtoPlaces::class, array_map(get_class(...), iterator_to_array(app()->tagged('geography.carriers'))));

        $this->expectException(ProviderUnavailableException::class);
        app(OtoPlaces::class)->page(new CarrierScope(carrier: 'oto', accountId: $account->id, environment: 'live', country: 'SA'), OtoPlaces::CITY);
    }

    public function test_listed_delivered_and_collected_are_three_things(): void
    {
        $this->accountThatSends();
        $this->assertSame([true, true], [OtoPlace::where('city_word', 'Riyadh')->first()->takes_delivery, OtoPlace::where('city_word', 'Riyadh')->first()->takes_pickup]);
        $this->assertSame([true, false], [OtoPlace::where('city_word', 'Jeddah')->first()->takes_delivery, OtoPlace::where('city_word', 'Jeddah')->first()->takes_pickup]);
        $this->assertFalse(OtoPlace::where('city_word', 'Khulais')->first()->takes_delivery);
    }

    public function test_a_city_that_left_the_list_is_marked_and_a_list_that_was_cut_marks_nothing(): void
    {
        $account = $this->accountThatSends();
        $this->travel(5)->seconds();
        $this->oto->answerOnce('getCities', ['success' => true, 'getCities' => ['totalCount' => 5, 'perPage' => 500, 'Cities' => [$this->oto::places()[0]]]]);
        $this->assertSame(0, app(OtoPlaces::class)->read($this->accounts()->account($account->id), 'SA')['missing']);

        $left = array_values(array_filter($this->oto::places(), static fn (array $place): bool => $place['name'] !== 'Khulais'));
        $this->oto->change('sim-refresh-one', ['cities' => $left]);
        $this->travel(5)->seconds();
        $this->assertSame(1, app(OtoPlaces::class)->read($this->accounts()->account($account->id), 'SA')['missing']);
        $this->assertSame(['Khulais'], OtoPlace::whereNotNull('missing_since')->pluck('city_word')->all());
    }

    public function test_a_city_nobody_linked_is_not_guessed(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [1, 40.0]], overrides: ['shipping_address_data' => json_encode(['contact_person_name' => 'Sara', 'phone' => '0551234567', 'address' => 'x', 'city' => 'Riyad', 'country' => 'SA'])]);
        try {
            $this->parcelOf($order, $account);
            $this->fail('no city is close enough');
        } catch (OtoRefusal) {
            $this->assertSame(0, DB::table('oto_parcels')->count());
        }
        $shipment = $this->parcelOf($order, $account, [], placeIdentity: OtoPlace::where('city_word', 'Jeddah')->value('identity'));
        $this->assertSame('Jeddah', $this->factsOf($shipment)->destination_city_word);
    }

    public function test_the_middle_of_a_city_is_not_asked_about_as_the_door(): void
    {
        $account = $this->accountThatSends();
        $places = app(OtoPlaces::class);
        $this->assertSame(PlaceService::Unknown, $places->serviceAt($this->handle($account), 'Riyadh', null, null));
        $this->assertSame(0, $this->oto->callsTo('checkCoverage'));
        $this->assertSame(PlaceService::Served, $places->serviceAt($this->handle($account), 'Riyadh', 24.7, 46.7));
        $this->assertSame(PlaceService::NotServed, $places->serviceAt($this->handle($account), 'Khulais', 22.1, 39.3));
    }

    public function test_a_parcel_over_a_border_needs_its_facts_and_takes_no_cash(): void
    {
        $account = $this->accountThatSends();
        app(OtoPlaces::class)->read($this->accounts()->account($account->id), 'KW');
        $address = json_encode(['contact_person_name' => 'Sara', 'phone' => '50123456', 'address' => 'Block 3', 'city' => 'Hawally', 'country' => 'KW']);
        $order = $this->orderOf([1 => [1, 40.0]], overrides: ['shipping_address_data' => $address]);
        try {
            $this->parcelOf($order, $account);
            $this->fail('nothing is declared');
        } catch (OtoRefusal) {
            $this->assertSame(0, DB::table('oto_parcels')->count());
        }
        $shipment = $this->release($this->parcelOf($order, $account, [], customsDescription: 'Shampoo', customsValue: 40.0, customsCurrency: 'SAR'));
        $sent = $this->oto->lastTo('createOrder');
        $this->assertSame(['96550123456', 40, 'SAR'], [$sent['customer']['mobile'], $sent['customsValue'], $sent['customsCurrency']]);
        $this->assertArrayNotHasKey('hsCode', $sent['items'][0], 'no customs number is made up');

        $cash = $this->orderOf([1 => [1, 40.0]], orderId: 101, overrides: ['shipping_address_data' => $address, 'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid']);
        $this->expectException(OtoRefusal::class);
        $this->parcelOf($cash, $account, [], customsDescription: 'Shampoo', customsValue: 40.0, customsCurrency: 'SAR');
    }

    public function test_the_pricing_switch_shut_asks_no_price(): void
    {
        $account = $this->accountThatSends();
        $this->accounts()->save(id: $account->id, settings: ['switches' => [OtoSwitch::Pricing->value => false]]);
        $this->expectException(ProviderUnavailableException::class);
        $this->offered($this->planOf($this->orderOf([1 => [1, 40.0]]), $account));
    }

    /** @return list<int> */
    private function offered(mixed $plan): array
    {
        return array_column(app(OtoParcels::class)->plan($plan)['allowed'], 'optionId');
    }
}
