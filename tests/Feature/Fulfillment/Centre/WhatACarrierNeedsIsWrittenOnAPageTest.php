<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexPickups;
use App\Services\Fulfillment\Providers\Mylerz\MylerzAccount;
use Tests\Feature\Fulfillment\Aramex\AramexTestCase;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\Fulfillment\OpensPanelPages;

/** The codes of the contract and the places parcels leave from are written by the owner, and writing them asks nobody. */
class WhatACarrierNeedsIsWrittenOnAPageTest extends AramexTestCase
{
    use BuildsAdminEmployees;
    use OpensPanelPages;

    private const PLACE = ['name' => 'Giza store', 'contact' => 'Store', 'phone' => '01000000009', 'line1' => 'Street 9', 'city' => 'Giza', 'country' => 'EG', 'is_used' => '1'];
    private const HOURS = ['ready_from' => '10:00', 'collected_until' => '16:00', 'closes_at' => '18:00'];

    private AramexAccount $sends;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePanel();
        $this->sends = $this->accountThatSends();
    }

    public function test_a_place_is_written_with_its_hours_changed_by_its_code_and_put_out_of_use(): void
    {
        $this->get($this->at(''))->assertOk()->assertSee(translate('this_is_still_missing'))->assertSee(translate('place_ready_from'));

        $this->post($this->at('.place'), self::PLACE + self::HOURS)->assertSessionHasNoErrors();
        $place = $this->account()->place('P3');
        $this->assertSame(['Giza store', ['10:00', '16:00', '18:00']], [$place['name'], AramexPickups::hoursOf($place)]);
        $this->assertSame('Industrial zone 4', $this->account()->place('MAIN')['line1']);

        $this->post($this->at('.place', ['P3']), ['is_used' => '0', 'name' => 'Old store'] + self::PLACE)->assertSessionHasNoErrors();
        $this->assertNull($this->account()->place('P3'));
        $this->get($this->at(''))->assertOk()->assertSee('Old store')->assertSee(translate('not_in_use'));
        $this->post($this->at('.place', ['NOBODY']), self::PLACE)->assertNotFound();
        $this->assertSame(0, $this->aramex->callsTo('CreatePickup'));
    }

    public function test_hours_that_are_half_written_or_turned_round_are_refused(): void
    {
        $this->post($this->at('.place'), self::PLACE + ['ready_from' => '10:00'])->assertSessionHasErrors(['collected_until', 'closes_at']);
        $this->post($this->at('.place'), self::PLACE + ['closes_at' => '09:00'] + self::HOURS)->assertSessionHasErrors('closes_at');

        $this->assertNull($this->account()->place('P3'));
    }

    public function test_the_codes_of_the_contract_are_kept_and_a_strange_test_address_is_refused(): void
    {
        $terms = ['account_number' => '20001', 'account_entity' => 'CAI', 'product_group' => 'GROUP', 'product_type' => 'KIND', 'payment_type' => 'PAYS', 'weight_unit' => 'UNIT'];
        $means = ['means' => [['code' => 'X1', 'state' => 'delivered'], ['code' => 'X2', 'state' => ''], ['code' => '', 'state' => 'returned']]];
        $this->post($this->at('.terms'), $terms + $means + ['test_address' => 'https://ws.aramex.net.example.org/x'])->assertSessionHasErrors('test_address');
        $this->assertNotSame('GROUP', $this->account()->term('product_group'));

        $this->post($this->at('.terms'), $terms + $means + ['test_address' => $this->sends->config->string('test_address')])->assertSessionHasNoErrors();
        $this->assertSame(['GROUP', ['X1' => 'delivered'], []], [$this->account()->term('product_group'), $this->account()->config->get('status_map'), $this->account()->missingForAShipment()]);
        $this->assertNotNull($this->account()->place('MAIN'));
    }

    public function test_the_page_of_a_parcel_says_which_hours_are_missing_until_they_are_written(): void
    {
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->release($parcel);
        $page = route('admin.fulfillment-providers.fulfillments.show', $parcel->provider_fulfillment_id);
        $this->get($page)->assertOk()->assertSee(translate('write_the_hours_of_the_place_to_ask_for_the_courier'))->assertSee(translate('place_closes_at'));

        $this->post($this->at('.place', ['MAIN']), self::PLACE + self::HOURS)->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertDontSee(translate('write_the_hours_of_the_place_to_ask_for_the_courier'));
    }

    public function test_mylerz_is_asked_for_the_place_alone_and_another_company_has_no_such_page(): void
    {
        $mylerz = $this->mylerzAccount(open: []);
        $at = ['mylerz', $mylerz->config->accountId];
        $this->get(route('admin.fulfillment-providers.who-ships.needs', $at))->assertOk()->assertDontSee(translate('words_of_the_agreement'));
        $this->post(route('admin.fulfillment-providers.who-ships.needs.place', $at), ['name' => 'Depot', 'country' => 'EG', 'is_used' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('Depot', MylerzAccount::numbered($mylerz->config->accountId)->place('P2')['name']);
        $this->post(route('admin.fulfillment-providers.who-ships.needs.terms', $at), ['account_number' => '1'])->assertNotFound();
        $this->get(route('admin.fulfillment-providers.who-ships.needs', ['bosta', 1]))->assertNotFound();
    }

    public function test_who_may_not_change_an_account_reads_and_writes_nothing(): void
    {
        $this->actingAs($this->employeeHolding(['3rd_party_setup', LogisticsRight::Book->value]), 'admin');
        $this->get($this->at(''))->assertOk()->assertDontSee(translate('write_a_place'));
        $this->post($this->at('.place'), self::PLACE)->assertRedirect(route('admin.fulfillment-providers.index'));
        $this->assertNull($this->account()->place('P3'));
    }

    private function account(): AramexAccount
    {
        return AramexAccount::numbered($this->sends->config->accountId);
    }

    /** @param list<string> $more */
    private function at(string $step, array $more = []): string
    {
        return route('admin.fulfillment-providers.who-ships.needs' . $step, ['aramex', $this->sends->config->accountId, ...$more]);
    }
}
