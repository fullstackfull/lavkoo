<?php

namespace Tests\Feature\Profiles;

/** The list of people that goes on by itself: only where the shop wants it, and its pages stay pages. */
class TheListGoesOnAndTheFirstIsLargeTest extends CommissionTestCase
{
    use LetsAMemberIn;

    public function test_the_list_goes_on_only_where_the_shop_wants_it(): void
    {
        $this->asACustomer()->get('/influencers')->assertOk()->assertDontSee('data-lk-endless', false)->assertDontSee('js/areas/people.js', false);

        $this->turnOn(['directory.endless' => true, 'directory.per_page' => 6]);
        foreach (range(1, 6) as $number) {
            $this->published('influencer', ['name' => "Person $number"]);
        }
        $this->asACustomer()->get('/influencers')->assertOk()->assertSee('data-lk-endless', false)->assertSee('js/areas/people.js', false)->assertSee('rel="next"', false);
        $this->asACustomer()->get('/influencers?page=2')->assertOk()->assertSee('data-lk-endless', false)->assertDontSee('rel="next"', false);
    }

    public function test_a_section_may_be_a_mosaic_and_stays_a_rail_unless_chosen(): void
    {
        $style = (require app_path('Services/Theme/Components/definitions/identity_rail.php'))['schema']['style'];
        $this->assertSame(['rail', ['rail', 'grid', 'mosaic']], [$style['default'], $style['options']]);
    }
}
