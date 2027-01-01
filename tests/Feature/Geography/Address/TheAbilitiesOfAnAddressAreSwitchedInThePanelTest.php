<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Models\AddressPlaceProposal;
use App\Services\Address\AddressSchema;
use App\Services\Geography\Address\AddressAbilities;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Address\AdminAddressTestCase;

/** The four switches of the address and the names customers proposed, on the page of the address system. */
class TheAbilitiesOfAnAddressAreSwitchedInThePanelTest extends AdminAddressTestCase
{
    private const CATALOG_ONLY_ADMIN = 2;

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2027_09_03_100000_create_the_places_customers_miss.php'))->up();
    }

    /** @param list<AddressAbility> $on */
    private function switches(array $on): array
    {
        return collect(AddressAbility::cases())->mapWithKeys(static fn (AddressAbility $ability): array => [$ability->value => in_array($ability, $on, true) ? '1' : '0'])->all();
    }

    private function aProposal(string $name = 'Invented Hamlet'): AddressPlaceProposal
    {
        return AddressPlaceProposal::create(['country_code' => 'EG', 'parent_place' => 0, 'name' => $name, 'name_key' => strtolower($name), 'times' => 3, 'status' => AddressPlaceProposal::WAITING]);
    }

    public function test_every_switch_starts_off_and_moves_alone(): void
    {
        $this->signInWithTheCatalog();
        $page = $this->get(route('admin.address-system.abilities.index'))->assertOk();
        foreach (AddressAbility::cases() as $ability) {
            $this->assertFalse(AddressAbilities::chosen($ability));
            $page->assertSee('id="' . $ability->value . '"', false);
        }
        $this->assertDoesNotMatchRegularExpression('/switcher_input[^>]*checked/', $page->getContent());

        foreach (AddressAbility::cases() as $switched) {
            $this->post(route('admin.address-system.abilities.update'), $this->switches([$switched]))->assertRedirect(route('admin.address-system.abilities.index'));
            foreach (AddressAbility::cases() as $ability) {
                $this->assertSame($ability === $switched, AddressAbilities::chosen($ability), $switched->value . ' / ' . $ability->value);
            }
        }
    }

    public function test_the_form_says_that_it_waits_while_the_address_mode_is_off(): void
    {
        $this->signInWithTheCatalog();
        $this->post(route('admin.address-system.abilities.update'), $this->switches([AddressAbility::PlacesForm]));

        $this->assertFalse(AddressAbilities::isOn(AddressAbility::PlacesForm));
        $this->get(route('admin.address-system.abilities.index'))->assertSee(translate('address_ability_waits_for_the_mode'));

        $this->post(route('admin.address-system.mode.update'), ['mode' => AddressSchema::MODE_SOFT]);

        $this->assertTrue(AddressAbilities::isOn(AddressAbility::PlacesForm));
        $this->get(route('admin.address-system.abilities.index'))->assertDontSee(translate('address_ability_waits_for_the_mode'));
    }

    public function test_a_change_is_recorded_once_and_saving_the_same_again_records_nothing(): void
    {
        $this->signInWithTheCatalog();
        foreach (range(1, 3) as $time) {
            $this->post(route('admin.address-system.abilities.update'), $this->switches([AddressAbility::CoverageInFourAnswers]));
        }

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'address.ability_switched')->count());
    }

    public function test_a_switch_that_was_not_sent_is_never_read_as_off(): void
    {
        $this->signInWithTheCatalog();
        $this->post(route('admin.address-system.abilities.update'), $this->switches([AddressAbility::CoverageInFourAnswers]));

        $this->post(route('admin.address-system.abilities.update'), [AddressAbility::PlacesForm->value => '1'])->assertSessionHasErrors(AddressAbility::CoverageInFourAnswers->value);

        $this->assertTrue(AddressAbilities::chosen(AddressAbility::CoverageInFourAnswers));
        $this->assertFalse(AddressAbilities::chosen(AddressAbility::PlacesForm));
    }

    public function test_a_person_decides_about_a_name_and_the_lists_do_not_change(): void
    {
        $this->signInWithTheCatalog();
        $cities = DB::table('address_cities')->count();
        $proposal = $this->aProposal();
        $this->get(route('admin.address-system.abilities.index'))->assertSee('Invented Hamlet');

        foreach (range(1, 2) as $time) {
            $this->post(route('admin.address-system.missing-places.decide', ['proposal' => $proposal->id]), ['status' => AddressPlaceProposal::ADDED])->assertRedirect();
        }

        $this->assertSame([AddressPlaceProposal::ADDED, 1], [$proposal->refresh()->status, $proposal->decided_by]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'address.missing_place_decided')->count());
        $this->assertSame($cities, DB::table('address_cities')->count());
        $this->get(route('admin.address-system.abilities.index'))->assertDontSee('Invented Hamlet');
        $this->get(route('admin.address-system.abilities.index', ['status' => AddressPlaceProposal::ADDED]))->assertSee('Invented Hamlet');
    }

    public function test_a_decision_that_is_not_one_and_a_name_that_is_not_there_are_refused(): void
    {
        $this->signInWithTheCatalog();
        $proposal = $this->aProposal();

        $this->post(route('admin.address-system.missing-places.decide', ['proposal' => $proposal->id]), ['status' => 'anything'])->assertSessionHasErrors('status');
        $this->post(route('admin.address-system.missing-places.decide', ['proposal' => 999]), ['status' => AddressPlaceProposal::ADDED])->assertNotFound();
        $this->assertSame(AddressPlaceProposal::WAITING, $proposal->refresh()->status);
    }

    public function test_an_employee_without_the_settings_reaches_none_of_it(): void
    {
        $this->signInWithTheCatalog();
        $proposal = $this->aProposal();
        $this->signIn(self::CATALOG_ONLY_ADMIN);

        $this->get(route('admin.address-system.abilities.index'))->assertDontSee('Invented Hamlet');
        $this->post(route('admin.address-system.abilities.update'), $this->switches(AddressAbility::cases()));
        $this->post(route('admin.address-system.missing-places.decide', ['proposal' => $proposal->id]), ['status' => AddressPlaceProposal::ADDED]);

        $this->assertFalse(AddressAbilities::chosen(AddressAbility::CoverageInFourAnswers));
        $this->assertSame(AddressPlaceProposal::WAITING, $proposal->refresh()->status);
    }
}
