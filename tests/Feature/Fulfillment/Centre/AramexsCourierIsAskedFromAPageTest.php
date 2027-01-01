<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Models\DirectParcel;
use App\Models\DirectPickup;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use Tests\Feature\Fulfillment\Aramex\AramexTestCase;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\Fulfillment\OpensPanelPages;

/** The courier of Aramex is asked for and called off from one page, and a dearer price waits there for a person. Opening the page asks nobody. */
class AramexsCourierIsAskedFromAPageTest extends AramexTestCase
{
    use BuildsAdminEmployees;
    use OpensPanelPages;

    private AramexAccount $sends;

    private DirectParcel $parcel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePanel();
        $this->sends = $this->accountThatSends();
        $this->parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
    }

    public function test_the_courier_is_asked_for_the_booked_parcels_and_called_off_without_cancelling_them(): void
    {
        $this->get($this->at(''))->assertOk()->assertSee(translate('a_parcel_appears_here_once_it_is_booked'));
        $this->release($this->parcel);
        $this->get($this->at(''))->assertOk()->assertSee(translate('ask_the_courier_to_come'));
        $this->assertSame(0, $this->aramex->callsTo('CreatePickup'));

        $this->post($this->at('.ask'), $this->visit())->assertRedirect();
        $visit = DirectPickup::sole();
        $this->assertSame([DirectParcel::MADE, $visit->id], [$visit->state, $this->parcel->refresh()->pickup_id]);
        $asked = $this->aramex->lastTo('CreatePickup')['Pickup'];
        $this->assertSame([now()->addDay()->format('Y-m-d') . 'T10:00:00', now()->addDay()->format('Y-m-d') . 'T17:30:00'], [$asked['ReadyTime'], $asked['ClosingTime']]);

        $this->get($this->at(''))->assertOk()->assertSee(translate('pickup_state_made'))->assertDontSee(translate('ask_the_courier_to_come'));
        $this->post($this->at('.call-off', [$visit->id]))->assertSessionHasErrors('why');
        $this->post($this->at('.call-off', [$visit->id]), ['why' => 'The place is shut'])->assertRedirect();
        $this->assertSame([DirectParcel::MADE, DirectParcel::MADE, null], [$visit->refresh()->cancel_state, $this->parcel->refresh()->booking_state, $this->parcel->pickup_id]);
        $this->get($this->at(''))->assertOk()->assertSee(translate('pickup_state_cancelled'))->assertSee(translate('ask_the_courier_to_come'));
    }

    public function test_hours_that_do_not_fit_ask_nobody(): void
    {
        $this->release($this->parcel);
        $this->post($this->at('.ask'), ['latest_at' => '09:00'] + $this->visit())->assertRedirect();
        $this->post($this->at('.ask'), ['day' => now()->subDay()->format('Y-m-d')] + $this->visit())->assertSessionHasErrors('day');

        $this->assertSame([0, 0], [DirectPickup::count(), $this->aramex->callsTo('CreatePickup')]);
    }

    public function test_a_visit_whose_answer_was_lost_is_looked_for_and_freed_only_by_a_person(): void
    {
        $this->release($this->parcel);
        $this->aramex->loseAnswerOf('CreatePickup');
        $this->post($this->at('.ask'), $this->visit())->assertRedirect();
        $visit = DirectPickup::sole();
        $this->get($this->at(''))->assertOk()->assertSee(translate('pickup_state_asked'))->assertSee(translate('press_only_after_you_looked_at_the_company'));
        $this->assertSame([DirectParcel::ASKED, $visit->id], [$visit->state, $this->parcel->refresh()->pickup_id]);

        $this->post($this->at('.not-asked', [$visit->id]))->assertRedirect();
        $this->assertSame(['refused', null], [$visit->refresh()->state, $this->parcel->refresh()->pickup_id]);
        $this->assertSame(1, $this->aramex->callsTo('CreatePickup'));
    }

    public function test_a_dearer_price_is_taken_as_it_was_read_and_books_nothing(): void
    {
        $this->parcel->update(['price' => 90.0, 'price_currency' => 'EGP', 'price_to_review' => 120.0]);
        $this->get($this->at(''))->assertOk()->assertSee(translate('their_price_went_up_before_they_left'));

        $this->post($this->at('.price', [$this->parcel->id]), ['price' => 110])->assertRedirect();
        $this->assertSame([90.0, 120.0], [$this->parcel->refresh()->price, $this->parcel->price_to_review]);
        $this->post($this->at('.price', [$this->parcel->id]), ['price' => 120])->assertRedirect();
        $this->assertSame([120.0, null, DirectParcel::NONE], [$this->parcel->refresh()->price, $this->parcel->price_to_review, $this->parcel->booking_state]);
        $this->assertSame(0, $this->aramex->callsTo('CreateShipments'));
    }

    public function test_another_account_another_company_and_another_right_are_kept_out(): void
    {
        $this->release($this->parcel);
        $this->post($this->at('.ask'), $this->visit());
        $visit = DirectPickup::sole();
        $other = $this->accountOf(number: '20002')->config->accountId;
        $this->post(route('admin.fulfillment-providers.who-ships.courier.call-off', ['aramex', $other, $visit->id]), ['why' => 'x'])->assertNotFound();
        $this->get(route('admin.fulfillment-providers.who-ships.courier', ['mylerz', $other]))->assertNotFound();

        $this->actingAs($this->employeeHolding(['3rd_party_setup', LogisticsRight::Book->value]), 'admin');
        $this->post($this->at('.call-off', [$visit->id]), ['why' => 'x'])->assertRedirect(route('admin.fulfillment-providers.index'));
        $this->assertSame(DirectParcel::NONE, $visit->refresh()->cancel_state);
    }

    /** @return array<string, string> */
    private function visit(): array
    {
        return ['place' => 'MAIN', 'day' => now()->addDay()->format('Y-m-d'), 'ready_at' => '10:00', 'latest_at' => '16:00', 'closes_at' => '17:30'];
    }

    /** @param list<int> $more */
    private function at(string $step, array $more = []): string
    {
        return route('admin.fulfillment-providers.who-ships.courier' . $step, ['aramex', $this->sends->config->accountId, ...$more]);
    }
}
