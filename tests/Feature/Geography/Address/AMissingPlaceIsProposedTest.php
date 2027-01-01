<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Models\AddressPlaceProposal;
use App\Services\Geography\Address\PlacesOfTheStandingLists;

class AMissingPlaceIsProposedTest extends PlacesTestCase
{
    private const DOOR = 'api/v1/address/missing-places';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTheListOfMissingPlaces();
    }

    public function test_nothing_is_written_while_it_is_off(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);

        $this->postJson(self::DOOR, ['country' => 'SA', 'name' => 'قرية النخيل'])->assertNotFound();
        $this->assertSame(0, AddressPlaceProposal::query()->count());
    }

    public function test_one_name_is_one_row_however_often_it_is_said_and_however_it_is_spelled(): void
    {
        $this->switchOn(AddressAbility::PlacesForm, AddressAbility::MissingPlaces);
        $parent = PlacesOfTheStandingLists::placeIdOfRegion($this->saudi['region_RUH']);

        foreach (['قرية النخيل', 'النخيل', ' قرية  النخيل '] as $said) {
            $this->postJson(self::DOOR, ['country' => 'Saudi Arabia', 'name' => $said, 'parent_id' => $parent])->assertOk();
        }

        $row = AddressPlaceProposal::query()->sole();
        $this->assertSame([3, 'Riyadh', 'waiting'], [$row->times, $row->parent_name, $row->status]);
    }

    public function test_what_is_not_the_name_of_a_place_is_not_kept(): void
    {
        $this->switchOn(AddressAbility::PlacesForm, AddressAbility::MissingPlaces);

        foreach (['0501234567', 'حي 050 123 4567', 'someone@example.com', 'https://example.com', 'one two three four five six seven'] as $said) {
            $this->postJson(self::DOOR, ['country' => 'SA', 'name' => $said])->assertUnprocessable();
        }
        $this->postJson(self::DOOR, ['country' => 'EG', 'name' => 'قرية النخيل', 'parent_id' => $this->saudi['riyadh']])->assertUnprocessable();

        $this->assertSame(0, AddressPlaceProposal::query()->count());
    }
}
