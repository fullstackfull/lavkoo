<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierParcelStep;
use App\Models\CarrierStatement;
use App\Models\CarrierStatementLine;
use App\Models\EntrustedGood;
use App\Models\EntrustedPickup;
use App\Models\EntrustedPlace;
use App\Models\EntrustedStock;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\OwnGoods\ParcelPlan;
use App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods;
use App\Services\Fulfillment\Providers\Bosta\BostaPickups;
use App\Services\Fulfillment\Providers\Bosta\BostaPlaces;
use App\Services\Fulfillment\Providers\Direct\SheetsOfACarrier;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedGoods;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedParcels;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedStockBook;
use App\Services\Fulfillment\Providers\Flextock\FlextockPlaces;
use App\Services\Fulfillment\Statements\CashOfAParcel;
use App\Services\Fulfillment\Statements\CashOfParcels;
use App\Services\Fulfillment\Statements\StatementsOfACarrier;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Matching\CarrierLists;
use Illuminate\Support\Facades\DB;

class GoodsPlacesAndMoneyTest extends EntrustedTestCase
{
    public function test_a_name_that_stands_in_two_governorates_is_the_one_of_the_address(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $inCairo = $this->parcelOf($this->orderOf([1 => [1, 100.0]], address: ['city' => 'El Salam']), $account);
        $inIsmailia = $this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 101, address: ['city' => 'السلام', 'region_name_en' => 'Ismailia', 'region_name_ar' => 'الإسماعيلية']), $account);

        $this->assertSame(['cai-salam', 'ism-salam'], [$this->factsOf($inCairo)->place_fields['districtId'], $this->factsOf($inIsmailia)->place_fields['districtId']]);
        $this->assertRefused('entrusted_place_is_not_known', fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 102, address: ['city' => 'El Salam', 'region_name_en' => 'Giza', 'region_name_ar' => 'الجيزة']), $account));
        $this->assertRefused('entrusted_place_is_not_known', fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 103, address: ['city' => 'Serabium', 'region_name_en' => 'Ismailia', 'region_name_ar' => '']), $account));
    }

    public function test_a_person_chooses_a_place_where_the_words_do_not_say_it(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $found = app(EntrustedCompanies::class)->places($this->configOf($account))->like($this->configOf($account), 'salam');
        $this->assertSame(['cai-salam', 'ism-salam'], $found->pluck('identity')->all());

        $shipment = $this->parcelOf($this->orderOf([1 => [1, 100.0]], address: ['city' => 'Nowhere']), $account, place_identity: 'ism-salam');

        $this->assertSame('ism-salam', $this->factsOf($shipment)->place_fields['districtId']);
    }

    public function test_each_service_of_one_account_has_places_of_its_own(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $this->bosta->account($this->bosta::FULFILMENT, 'sim-both');
        CarrierAccountBook::of('bosta')->save($account->id, secrets: ['fulfilment_key' => 'sim-both']);
        $this->serviceOpened($warehouse = new OpenedAccount('bosta', $account->id, EntrustedService::Fulfilment));
        $scope = static fn (?string $service): CarrierScope => new CarrierScope(carrier: 'bosta', accountId: $account->id, environment: 'live', country: 'EG', service: $service);

        try {
            app(BostaPlaces::class)->page($scope(null), 'city');
            $this->fail('a list for two services at once was taken');
        } catch (ProviderUnavailableException) {
            $this->addToAssertionCount(1);
        }
        $page = app(BostaPlaces::class)->page($scope('fulfilment'), 'city');
        $this->assertSame([4, true, 'fulfilment'], [$page['total'], $page['proves_the_end'], $page['rows'][0]['fields']['entrusted_service']]);
        $this->assertCount(2, app(BostaPlaces::class)->page($scope('shipping'), 'region')['rows']);
        $this->assertSame('not_served', collect($page['rows'])->firstWhere('id', 'ism-far')['coverage']);

        app(EntrustedCompanies::class)->places($this->configOf($warehouse))->read($this->configOf($warehouse));
        $this->assertSame(['fulfilment' => 4, 'shipping' => 4], EntrustedPlace::query()->selectRaw('service, count(*) as n')->groupBy('service')->orderBy('service')->pluck('n', 'service')->all());
    }

    public function test_the_matching_of_places_knows_both_companies(): void
    {
        $lists = app(CarrierLists::class);

        $this->assertInstanceOf(BostaPlaces::class, $lists->of('bosta'));
        $this->assertInstanceOf(FlextockPlaces::class, $lists->of('flextock'));
    }

    public function test_a_place_the_company_no_longer_lists_is_marked_and_not_used(): void
    {
        $account = $this->prepared($this->flextock());
        $this->travel(5)->seconds();
        app(FlextockPlaces::class)->import($this->configOf($account), "country,city,area\nEgypt,Cairo,El Salam\n");

        $this->assertSame(2, EntrustedPlace::whereNotNull('missing_since')->count());
        $this->assertRefused('entrusted_place_is_not_known', fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account));
        $this->assertRefused('entrusted_file_has_no_column', fn () => app(FlextockPlaces::class)->import($this->configOf($account), "city,area\nCairo,El Salam\n"));
    }

    public function test_a_file_is_not_read_where_nobody_opened_that(): void
    {
        $account = $this->flextock(settings: ['reads_files' => false]);

        $this->assertRefused('entrusted_files_are_not_read', fn () => app(FlextockPlaces::class)->import($this->configOf($account), "country,city,area\nEgypt,Cairo,El Salam\n"));
    }

    public function test_stock_is_kept_by_its_kind_and_what_is_not_told_is_not_called_none(): void
    {
        $flextock = $this->prepared($this->flextock());
        $bosta = $this->prepared($this->bostaWarehouse());

        $this->assertSame([11, 10, 1, 2, null, null], $this->stockOf($flextock));
        $this->assertSame([11, 10, 1, null, null, null], $this->stockOf($bosta));
        $this->assertArrayHasKey('skus', $this->flextock->lastTo('inventoryLevels')['body'], 'without it the company would mark what it told as read');
    }

    public function test_old_stock_sends_nothing_and_units_promised_here_are_not_promised_twice(): void
    {
        $account = $this->prepared($this->flextock(stock: ['SKU1' => 3]));
        $first = $this->parcelOf($this->orderOf([1 => [2, 200.0]]), $account);
        $second = $this->parcelOf($this->orderOf([1 => [2, 200.0]], orderId: 101), $account);
        $this->release($first);
        $this->release($second);
        $this->assertSame([FulfillmentStatus::Submitted, 1], [$first->refresh()->status, $this->flextock->callsTo('createOrder')]);

        $third = $this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 102), $account);
        $second->forceFill(['status' => FulfillmentStatus::Cancelled])->save();
        $this->travel(31)->minutes();
        $this->release($third);
        $this->assertSame(1, $this->flextock->callsTo('createOrder'), 'what was read half an hour ago says nothing of now');

        app(EntrustedStockBook::class)->read($account->id);
        $this->release($third);
        $this->assertSame(2, $this->flextock->callsTo('createOrder'));
    }

    public function test_a_parcel_sent_after_the_reading_is_counted_though_it_was_made_before(): void
    {
        $account = $this->prepared($this->flextock(stock: ['SKU1' => 3]));
        $first = $this->parcelOf($this->orderOf([1 => [2, 200.0]]), $account);
        $this->travel(1)->minutes();
        app(EntrustedStockBook::class)->read($account->id);
        $this->travel(1)->minutes();
        $this->release($first);

        $this->release($this->parcelOf($this->orderOf([1 => [2, 200.0]], orderId: 101), $account));

        $this->assertSame(1, $this->flextock->callsTo('createOrder'));
    }

    public function test_products_are_paired_by_a_person_before_an_order_and_making_one_receives_no_goods(): void
    {
        $account = $this->flextock(stock: ['SKU1' => 5, 'OTHER' => 5]);
        app(FlextockPlaces::class)->import($this->configOf($account), "country,city,area\nEgypt,Cairo,Heliopolis\n");
        $order = $this->orderOf([1 => [1, 100.0]]);
        $this->makeProduct(2);
        DB::table('products')->whereIn('id', [1, 2])->update(['product_type' => 'physical']);
        DB::table('products')->where('id', 1)->update(['code' => 'SKU1']);

        $this->assertSame(['listed' => 2, 'proposed' => 1], app(EntrustedGoods::class)->propose($account->id));
        $this->assertRefused('hold_mapping_missing', fn () => $this->parcelOf($order, $account));
        app(EntrustedGoods::class)->agree(EntrustedGood::first()->id, by: 1);
        $this->assertSame('SKU1', app(EntrustedGoods::class)->skuOf($account->id, 1, ''));
        $this->assertRefused('entrusted_sku_belongs_to_another_product', static fn () => app(EntrustedGoods::class)->pair($account->id, 2, '', 'SKU1', by: 1));
        $this->assertSame(0, EntrustedStock::count(), 'pairing a product says nothing of how many there are');
        $this->assertSame(0, $this->flextock->callsTo('createProducts'));
    }

    public function test_the_cash_of_an_egyptian_order_is_shared_by_its_parcels_to_the_last_piastre(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $order = $this->cashOrder(1000.0, [1 => [3, 1000.0]]);

        $parcels = array_map(fn (): ProviderFulfillment => $this->release($this->parcelOf($order, $account, [1 => 1])), [1, 2, 3]);

        $this->assertSame(1000.0, round(array_sum(array_map(static fn (ProviderFulfillment $one): float => (float) $one->cod_amount, $parcels)), 2));
        $this->assertSame(['EGP', 'EGP', 'EGP'], array_map(static fn (ProviderFulfillment $one): string => $one->currency, $parcels));
        $this->assertSame(1000.0, round(array_sum(array_map(static fn (array $held): float => (float) $held['cod'], $this->bosta->held($this->bosta::SHIPPING, 'sim-shipping-key', 'deliveries'))), 2));
    }

    public function test_a_paid_order_collects_nothing_and_too_much_cash_is_refused(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account));
        $this->assertSame(0, (int) $this->bosta->lastTo('createDelivery')['body']['cod']);

        $this->assertRefused('entrusted_cash_is_over_the_limit', fn () => $this->parcelOf($this->cashOrder(30000.5, [1 => [1, 30000.5]], orderId: 101), $account));
        $this->assertSame(1, ProviderFulfillment::count());
    }

    public function test_cash_waits_for_its_own_road(): void
    {
        $account = $this->prepared($this->bostaShipping());
        app(WhatAnAccountMayDo::class)->chooseCash(new AccountOfACompany('bosta', $account->id), 'EG', 'EG', isOpen: false, service: 'shipping');

        $this->assertRefused('this_account_collects_no_cash_on_this_road', fn () => $this->parcelOf($this->cashOrder(200.0), $account));
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 101), $account))->status);
    }

    public function test_a_shut_road_a_stopped_account_and_a_contract_that_is_over_book_nothing(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account);
        $named = new AccountOfACompany('bosta', $account->id);
        $may = app(WhatAnAccountMayDo::class);

        $may->chooseRoad($named, 'EG', 'EG', isOpen: false, service: 'shipping');
        $this->release($shipment);
        $this->assertRefused('the_owner_closed_this_road', fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 101), $account));
        $may->chooseRoad($named, 'EG', 'EG', isOpen: true, service: 'shipping');

        CarrierAccountBook::of('bosta')->stop($account->id, because: 'asked', by: 1);
        $this->release($shipment);
        $this->assertSame(0, $this->bosta->callsTo('createDelivery'));

        CarrierAccountBook::of('bosta')->goOn($account->id);
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($shipment)->status);
    }

    public function test_an_account_that_may_only_follow_follows_and_books_nothing(): void
    {
        $account = $this->bostaShipping(open: [CarrierOperation::Track]);
        $order = $this->orderOf([1 => [1, 100.0]]);
        $this->bosta->answerOnce('viewDelivery', ['success' => true, 'data' => ['trackingNumber' => '777', 'state' => ['code' => 30, 'value' => 'In transit']]]);

        $followed = app(EntrustedParcels::class)->follow($order, $account->id, $account->service, '777');
        $this->assertSame('777', $followed->tracking_number);
        $this->assertRefused('this_operation_is_closed_on_this_account', fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 101), $account));
        $this->assertSame(0, $this->bosta->callsTo('createDelivery'));
    }

    public function test_a_rehearsal_calls_nobody(): void
    {
        $account = $this->prepared($this->bostaShipping());
        app(WhatAnAccountMayDo::class)->setMode(new AccountOfACompany('bosta', $account->id), CarrierOperation::BookParcel, OperationMode::Simulated, 'shipping');
        $shipment = ProviderFulfillment::find($this->tries(fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account)->id) ?? 0);
        $shipment === null || $this->release($shipment);

        $this->assertSame(0, $this->bosta->callsTo('createDelivery'));
    }

    public function test_a_courier_is_asked_for_once_a_day_and_a_lost_answer_is_looked_for(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $pickups = app(BostaPickups::class);
        $contact = ['name' => 'Store', 'phone' => '01012345678'];
        $tomorrow = now()->addDay()->format('Y-m-d');
        $this->assertSame([['id' => 'loc-1', 'name' => 'Main warehouse', 'is_default' => true]], $pickups->locations($account->id));
        $this->assertRefused('entrusted_nothing_waits_there', static fn () => $pickups->ask($account->id, 'loc-1', $tomorrow, $contact));
        $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account));
        $this->assertRefused('entrusted_day_is_not_right', static fn () => $pickups->ask($account->id, 'loc-1', now()->subDay()->format('Y-m-d'), $contact));

        $this->bosta->loseAnswerOf('createPickup');
        $pickup = $pickups->ask($account->id, 'loc-1', $tomorrow, $contact);
        $this->assertSame(EntrustedPickup::ASKED, $pickup->state);
        $this->assertRefused('entrusted_courier_was_asked_for_that_day', static fn () => $pickups->ask($account->id, 'loc-1', $tomorrow, $contact));
        $pickups->refresh($pickup);
        $this->assertSame(EntrustedPickup::MADE, $pickup->refresh()->state);

        $this->assertSame([StateOfAnAsk::Done], CarrierParcelStep::where('kind', StepOfAParcel::Pickup->value)->get()->pluck('state')->all(), 'the parcel knows its visit');

        $pickups->cancel($pickup);
        $this->assertSame([EntrustedPickup::CANCELLED, 1], [$pickup->refresh()->state, $this->bosta->callsTo('createPickup')]);
        $this->assertSame(EntrustedPickup::MADE, $pickups->ask($account->id, 'loc-1', $tomorrow, $contact)->state, 'its parcel is free for another visit');
    }

    public function test_a_parcel_nobody_came_for_goes_into_the_visit_of_another_day(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account));
        $contact = ['name' => 'Store', 'phone' => '01012345678'];
        $pickups = app(BostaPickups::class);
        $pickups->ask($account->id, 'loc-1', now()->format('Y-m-d'), $contact);
        $this->assertRefused('entrusted_nothing_waits_there', static fn () => $pickups->ask($account->id, 'loc-1', now()->addDay()->format('Y-m-d'), $contact));

        $this->travel(1)->days();
        $this->assertSame(1, $pickups->ask($account->id, 'loc-1', now()->format('Y-m-d'), $contact)->parcels);
        $this->assertSame([StateOfAnAsk::Refused, StateOfAnAsk::Done], CarrierParcelStep::orderBy('id')->get()->pluck('state')->all());
    }

    public function test_a_company_that_asks_for_rest_is_left_alone(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account);
        $this->bosta->answerOnce('createDelivery', ['success' => false, 'message' => 'Too many requests'], 429);

        $this->release($shipment);
        $this->release($shipment);

        $this->assertSame(1, $this->bosta->callsTo('createDelivery'));
        $this->assertContains($shipment->refresh()->status, [FulfillmentStatus::RetryWait, FulfillmentStatus::Held], 'nobody refused it, so it waits');
    }

    public function test_a_statement_is_read_once_and_says_where_it_differs(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $this->readsStatements($account);
        $shipment = $this->release($this->parcelOf($this->cashOrder(200.0), $account));
        $this->bosta->move('sim-shipping-key', $shipment->tracking_number, ['code' => 45, 'value' => 'Delivered']);
        $this->poll();

        $statement = $this->statementOf($account, [[$shipment->tracking_number, 'S-1', '180.00', '63.95', 'EGP', '2027-01-05'], ['404', 'S-1', '10', '', 'EGP', '2027-01-05']]);
        $this->assertSame([$shipment->id, null], $statement->lines()->where('kind', 'cash')->orderBy('id')->pluck('provider_fulfillment_id')->all());
        $this->assertSame([], app(CashOfParcels::class)->of(collect([$shipment->refresh()]))->filter(static fn (CashOfAParcel $cash): bool => $cash->taken !== null)->all(), 'what is only looked at counts for nothing');
        app(StatementsOfACarrier::class)->take($statement, by: 1);

        $cash = app(CashOfParcels::class)->of(collect([$shipment]))[$shipment->id];
        $this->assertSame(['180', '-20', true], [(string) (float) $cash->taken->toStorage(), (string) (float) $cash->difference()->toStorage(), $cash->isOpen()]);
        $this->assertSame(63.95, (float) CarrierStatementLine::where('kind', CarrierMoneyLine::CHARGE)->where('state', CarrierStatementLine::COUNTED)->sum('amount'));
        $this->expectException(NotDone::class);
        app(StatementsOfACarrier::class)->take($this->statementOf($account, [[$shipment->tracking_number, 'S-1', '180.00', '63.95', 'EGP', '2027-01-05'], ['404', 'S-1', '10', '', 'EGP', '2027-01-05']]), by: 1);
    }

    /** Neither company writes how its statements are made, so the contract of the account has to say that it gives them. */
    private function readsStatements(OpenedAccount $account): void
    {
        $named = new AccountOfACompany($account->provider, $account->id);
        $may = app(WhatAnAccountMayDo::class);
        $may->proveRole($named, CarrierRole::ReadingStatements, isProved: true, proof: 'the contract', on: '2027-01-01');
        $may->giveRole($named, CarrierRole::ReadingStatements, isGiven: true);
    }

    /** @param list<list<string>> $rows waybill, transfer, cash, fee, currency, day */
    private function statementOf(OpenedAccount $account, array $rows): CarrierStatement
    {
        $path = tempnam(sys_get_temp_dir(), 'statement') . '.csv';
        SheetsOfACarrier::write($path, ['awb', 'transfer_reference', 'cod_amount', 'shipping_fee', 'currency', 'date'], $rows);
        try {
            return app(StatementsOfACarrier::class)->preview($account->provider, (string) $account->id, $path, 'statement.csv', by: 1);
        } finally {
            unlink($path);
        }
    }

    private function chargeable(ParcelPlan $plan): ?float
    {
        return app(ParcelsOfOwnGoods::class)->look($plan)['facts']->columns['parcel']['chargeable_kg'];
    }

    public function test_weight_by_size_is_counted_only_by_what_the_contract_says(): void
    {
        $order = $this->orderOf([1 => [1, 100.0]]);
        $box = ['lengthCm' => 40.0, 'widthCm' => 30.0, 'heightCm' => 20.0];
        $without = $this->prepared($this->bostaShipping());
        $with = $this->prepared($this->bostaShipping('sim-two', settings: ['volume_divisor' => 5000, 'weight_step_kg' => 0.5]));

        $this->assertNull($this->chargeable($this->requestOf($order, $without, [], ...$box)));
        $this->assertSame(5.0, $this->chargeable($this->requestOf($order, $with, [], ...$box)));
    }

    public function test_what_a_person_does_by_hand_is_done_from_the_console_and_waits_for_the_same_operations(): void
    {
        $account = $this->bostaShipping(open: [CarrierOperation::ReadPlaces]);

        $this->artisan('fulfillment:company', ['act' => 'places', 'account' => $account->id, '--service' => 'shipping'])->assertSuccessful();
        $this->artisan('fulfillment:company', ['act' => 'pickup-places', 'account' => $account->id])->assertSuccessful();
        $this->artisan('fulfillment:company', ['act' => 'courier', 'account' => $account->id, '--from' => 'loc-1', '--day' => now()->format('Y-m-d')])->assertFailed();
        $this->artisan('fulfillment:company', ['act' => 'statement', 'account' => $account->id])->assertFailed();
        $this->artisan('fulfillment:company', ['act' => 'stock', 'account' => 5])->assertFailed();

        $this->assertSame([4, 0], [EntrustedPlace::count(), $this->bosta->callsTo('createPickup')]);
    }

    /** @return list<int|null> */
    private function stockOf(OpenedAccount $account): array
    {
        $row = EntrustedStock::where('carrier_account_id', $account->id)->where('company_sku', 'SKU1')->sole();

        return [$row->on_hand, $row->available, $row->reserved, $row->damaged, $row->held, $row->under_inspection];
    }

    private function tries(callable $work): mixed
    {
        try {
            return $work();
        } catch (NotDone) {
            return null;
        }
    }
}
