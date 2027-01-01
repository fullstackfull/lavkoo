<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Enums\Fulfillment\PatternOfAPlace;
use App\Models\CarrierCashMovement;
use App\Models\CarrierDesk;
use App\Models\CarrierGood;
use App\Models\CarrierGoodsSent;
use App\Models\CarrierPlace;
use App\Models\CarrierStockWrite;
use App\Models\InventoryReservation;
use App\Models\OperationalCostEntry;
use App\Services\Staff\StaffIntegrationRoutes;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

/** The four pages of a carrier's desk, from an account nobody uses yet to one that holds goods and tells its money. */
class TheDeskOfACarrierHasItsPagesTest extends CarrierDeskTestCase
{
    private const DESK = 'admin.fulfillment-providers.desk.';

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return ['places' => ['places'], 'goods' => ['goods'], 'stock' => ['stock'], 'money' => ['money']];
    }

    #[DataProvider('pages')]
    public function test_a_page_opens_for_an_account_nobody_uses_and_asks_the_carrier_nothing(string $page): void
    {
        $this->get(route(self::DESK . $page, ['carrier' => 'oto']))->assertOk()->assertSee('OTO');
        $this->assertSame([], $this->oto->calls);
        $this->assertSame(0, CarrierDesk::query()->count());
    }

    #[DataProvider('pages')]
    public function test_what_is_not_there_has_no_page(string $page): void
    {
        $this->get(route(self::DESK . $page, ['carrier' => 'm5azn']))->assertNotFound();
        $this->get(route(self::DESK . $page, ['carrier' => 'nobody']))->assertNotFound();
        $this->get(route(self::DESK . $page, ['carrier' => 'oto', 'account' => 'QA']))->assertNotFound();
        $this->get(route(self::DESK . $page, ['carrier' => 'oto', 'account' => 'KW']))->assertOk();
        Schema::drop('carrier_desks');
        $this->get(route(self::DESK . $page, ['carrier' => 'oto']))->assertNotFound();
    }

    public function test_from_the_first_switch_to_a_parcel_sent_from_the_place(): void
    {
        $this->itHasAWarehouse();
        $this->product(1);
        $this->oto->products['']['SKU1'] = ['sku' => 'SKU1', 'name' => 'Product 1', 'barcode' => 'BC1'];
        $this->act('switches', ['matches_goods' => 1, 'reads_stock' => 1, 'writes_stock' => 1, 'sends_goods_in' => 1, 'packs' => 1, 'offers_pickup' => 1, 'owner' => 'shop', 'money_currency' => 'SAR']);
        $this->act('places.save', ['place_code' => 'RUH', 'name' => 'Riyadh', 'pattern' => 'warehouse_system', 'is_active' => 1]);
        $place = CarrierPlace::query()->sole();
        $this->act('goods.read');
        $this->assertSame(CarrierGood::MATCHED, CarrierGood::query()->sole()->state);

        $this->act('stock.tell', ['thing' => 'SKU1', 'units' => 12], ['place' => $place->id]);
        $this->assertSame(12, CarrierStockWrite::query()->sole()->units);
        $this->act('stock.read', with: ['place' => $place->id]);
        $this->act('stock.compare');
        $this->parcel('OT-1', [1 => 2]);
        $this->act('stock.promise', ['parcel' => 'OT-1'], ['place' => $place->id]);
        $this->assertSame(2, (int) InventoryReservation::query()->sole()->quantity);
        $this->act('stock.promise', ['parcel' => 'NOBODY'], ['place' => $place->id]);
        $this->assertToastContains(translate('this_place_has_not_enough_of_every_product'));

        $form = ['form' => '0b9a5d8c-52f5-4d5e-9a52-7c0a2f6a1f11', 'direction' => 'in', 'lines' => [['thing' => 'SKU1', 'units' => 5], ['thing' => null, 'units' => null]]];
        $this->act('stock.send', $form, ['place' => $place->id]);
        $this->act('stock.send', $form, ['place' => $place->id]);
        $sending = CarrierGoodsSent::query()->sole();
        $this->get(route(self::DESK . 'stock', ['carrier' => 'oto']))->assertOk()->assertSee($sending->reference)->assertSee('SKU1');
        $this->act('stock.arrived', ['counted' => [$sending->lines()->sole()->id => ['arrived' => 5, 'unfit' => 1, 'batch_number' => 'B7', 'expiry_date' => '2028-01-01']]], ['place' => $place->id, 'sending' => $sending->id]);
        $this->get(route(self::DESK . 'stock', ['carrier' => 'oto']))->assertOk()->assertSee('B7');
        $this->act('stock.unfit-left', ['thing' => 'SKU1'], ['place' => $place->id]);

        $this->oto->lists['']['packing']['RUH'] = [['orderId' => 'OT-1', 'items' => [['sku' => 'SKU1', 'name' => '<b>Cream</b>', 'quantity' => 2]]]];
        $this->followingRedirects()->from(route(self::DESK . 'stock', ['carrier' => 'oto']))->post(route(self::DESK . 'stock.waiting', ['carrier' => 'oto', 'place' => $place->id]))->assertOk()->assertSee('OT-1')->assertDontSee('<b>Cream</b>', false);
        $this->act('stock.packed', ['order' => 'OT-9', 'step' => 'packed'], ['place' => $place->id]);
        $this->assertSame(0, $this->oto->calledTimes('updatePackingStatus'));
        $this->act('stock.packed', ['order' => 'OT-1', 'step' => 'packed'], ['place' => $place->id]);
        $this->assertSame(1, $this->oto->calledTimes('updatePackingStatus'));
    }

    public function test_a_branch_is_offered_only_where_it_is_written_down_here(): void
    {
        $this->switchOn(['offers_pickup']);
        $this->place('B1', PatternOfAPlace::PickUpInABranch);
        $this->oto->lists['']['stores'] = [['storeCode' => 'B1', 'storeName' => 'x'], ['storeCode' => 'B2', 'storeName' => 'Unknown branch']];
        $this->followingRedirects()->from(route(self::DESK . 'stock', ['carrier' => 'oto']))->post(route(self::DESK . 'stock.branches', ['carrier' => 'oto']), ['city' => 'Riyadh', 'sku' => 'SKU1', 'units' => 1])
            ->assertOk()->assertSee('Place B1')->assertDontSee('Unknown branch');
    }

    public function test_the_money_is_read_shown_and_matched_with_the_bank(): void
    {
        $this->switchOn(['reads_money', 'books_costs'], with: ['money_currency' => 'KWD']);
        $parcel = $this->parcel('OT-1', [], with: ['payment_mode' => 'cod', 'cod_amount' => 450, 'currency' => 'KWD', 'delivered_at' => now()->subDays(3)]);
        $this->oto->lists[''] = [
            'credit' => [['ID' => 1, 'orderID' => 'OT-1', 'transactionType' => 'dcFee', 'chargingType' => 'charge', 'status' => 'booked', 'amount' => 20.125, 'transactionDate' => now()->subDay()->format('Y-m-d H:i:s')]],
            'expected' => [['ID' => 2, 'orderID' => 'OT-1', 'amount' => 19, 'transactionDate' => now()->subDay()->format('Y-m-d H:i:s')]],
            'cash' => [['id' => 3, 'transactionType' => 'bankTransferRequest', 'requestedAmount' => 450, 'transferredAmount' => 449, 'status' => 'completed', 'transactionDate' => now()->format('Y-m-d')]],
        ];
        $this->act('money.read');
        $this->act('money.expected', ['parcel' => 'OT-1']);
        $this->assertSame('20.125000', (string) OperationalCostEntry::query()->where('subject_id', $parcel->id)->sole()->amount);
        $transfer = CarrierCashMovement::query()->sole();
        $this->act('money.bank', ['reference' => 'BANK-1', 'amount' => '448.995', 'day' => now()->format('Y-m-d')], ['movement' => $transfer->id]);
        $this->get(route(self::DESK . 'money', ['carrier' => 'oto']))->assertOk()->assertSee('OT-1')->assertSee('BANK-1')->assertSee('1.005')->assertSee('20.125');
        $this->act('money.close', ['proof' => 'statement 12'], ['movement' => $transfer->id]);
        $this->assertNotNull($transfer->refresh()->difference_closed_at);
    }

    public function test_what_the_owner_decides_waits_for_an_answer_and_can_be_changed(): void
    {
        $places = route(self::DESK . 'places', ['carrier' => 'oto']);
        $this->get($places)->assertOk()->assertSee(translate('goods_belong_to'))->assertSee(translate('not_decided_yet'));
        $this->act('switches', ['owner' => 'shop', 'reads_money' => 1]);
        $this->assertSame([null, null, null], array_values(CarrierDesk::query()->sole()->only(array_keys(CarrierDesk::DECISIONS))));

        $said = ['goods_belong_to' => 'seller', 'tax_in_charges' => 'included', 'storage_bills_by' => 'accountant'];
        $this->act('switches', ['owner' => 'shop', 'reads_money' => 1] + $said);
        $this->assertSame($said, CarrierDesk::query()->sole()->only(array_keys($said)));
        $this->get(route(self::DESK . 'money', ['carrier' => 'oto']))->assertOk()->assertSee(translate('tax_in_charges_included'))->assertSee(translate('storage_bills_by_accountant'));

        $this->act('switches', ['owner' => 'shop']);
        $this->assertSame($said, CarrierDesk::query()->sole()->only(array_keys($said)), 'a form that does not ask takes no answer away');
        $this->act('switches', ['owner' => 'shop', 'goods_belong_to' => '']);
        $this->assertNull(CarrierDesk::query()->sole()->goods_belong_to);
        $this->from($places)->post(route(self::DESK . 'switches', ['carrier' => 'oto']), ['owner' => 'shop', 'tax_in_charges' => 'perhaps'])->assertSessionHasErrors('tax_in_charges');
    }

    public function test_the_answer_about_tax_stands_beside_a_cost_and_leaves_its_amount(): void
    {
        $this->switchOn(['reads_money', 'books_costs'], with: ['money_currency' => 'KWD', 'tax_in_charges' => 'not_included']);
        $parcel = $this->parcel('OT-1', [], with: ['currency' => 'KWD']);
        $this->oto->lists['']['credit'] = [['ID' => 1, 'orderID' => 'OT-1', 'transactionType' => 'dcFee', 'chargingType' => 'charge', 'status' => 'booked', 'amount' => 20.125, 'transactionDate' => now()->subDay()->format('Y-m-d H:i:s')]];
        $this->act('money.read');
        $cost = OperationalCostEntry::query()->where('subject_id', $parcel->id)->sole();
        $this->assertSame('not_included', $cost->calc_inputs['tax_in_charges']);
        $this->assertSame('20.125000', (string) $cost->amount);

        $this->switchOn([], with: ['tax_in_charges' => 'included']);
        $this->act('money.read');
        $this->assertSame('not_included', OperationalCostEntry::query()->where('subject_id', $parcel->id)->sole()->calc_inputs['tax_in_charges'], 'what is booked is not written again');
    }

    public function test_what_belongs_to_another_account_is_not_found(): void
    {
        $this->switchOn(['writes_stock', 'reads_money'], accountKey: 'KW', with: ['money_currency' => 'KWD', 'owner' => OwnerOfTheCount::Shop]);
        $theirs = $this->place('N', accountKey: 'KW');
        $movement = CarrierCashMovement::query()->create(['provider' => 'oto', 'account_key' => 'KW', 'external_key' => '1', 'kind' => 'transfer', 'amount' => 5, 'asked' => 5]);
        foreach ([
            ['stock.read', ['place' => $theirs->id]], ['stock.tell', ['place' => $theirs->id]], ['places.prove', ['place' => $theirs->id]], ['places.owner', ['place' => $theirs->id]],
            ['money.bank', ['movement' => $movement->id]], ['money.close', ['movement' => $movement->id]],
        ] as [$route, $with]) {
            $this->post(route(self::DESK . $route, ['carrier' => 'oto'] + $with), ['thing' => 'SKU1', 'units' => 1, 'owner' => 'shop', 'proof' => 'x', 'reference' => 'x', 'amount' => 1, 'day' => now()->format('Y-m-d')])->assertNotFound();
        }
        $this->assertSame([], $this->oto->calls);
    }

    /** An employee who is kept to some countries is let in to an account of one of them, never to the one of every country. */
    public function test_an_account_is_judged_by_its_country(): void
    {
        $claim = function (array $with): ?array {
            $request = Request::create('/x', 'GET', $with);
            $route = (new Route('GET', 'desk/{carrier}', static fn () => null))->bind(Request::create('/desk/oto'));
            $request->setRouteResolver(static fn () => $route);

            return StaffIntegrationRoutes::claimOf(request: $request, part: 'carrier_desk');
        };
        $this->assertSame(['countries' => ['KW']], $claim(['account' => 'KW']));
        $this->assertNull($claim([]));
        $this->assertNull($claim(['account' => 'QA']));
    }

    /** @param array<string, mixed> $body @param array<string, mixed> $with */
    private function act(string $route, array $body = [], array $with = []): void
    {
        $this->forgetToasts();
        $this->from(route(self::DESK . 'stock', ['carrier' => 'oto']))->post(route(self::DESK . $route, ['carrier' => 'oto'] + $with), $body)->assertRedirect()->assertSessionHasNoErrors();
    }
}
