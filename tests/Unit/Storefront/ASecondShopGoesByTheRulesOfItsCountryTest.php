<?php

namespace Tests\Unit\Storefront;

use App\Models\Profile\ProfileCommissionRule;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\Commission\CommissionRules;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Tests\TestCase;

/** What is written for a country holds in every shop that stands there, and not only in the one that has the country's own code. */
class ASecondShopGoesByTheRulesOfItsCountryTest extends TestCase
{
    public function test_an_agreement_about_earnings_for_a_country_holds_in_its_second_shop(): void
    {
        $this->configure(second: 'XA', country: 'SA');
        $profile = (new PublicProfile())->forceFill(['id' => 7, 'type_id' => 1]);
        $rule = (new ProfileCommissionRule())->forceFill(['id' => 1, 'scope' => 'shop', 'scope_id' => null, 'profile_id' => null, 'storefront_country' => 'SA', 'approved_at' => now()]);
        $line = (object) ['product_id' => 3, 'brand_id' => 0, 'categories' => []];
        $heldIn = static fn (?string $storefront): ?int => app(CommissionRules::class)->of(inForce: collect([$rule]), profile: $profile, line: $line, lists: [], storefront: $storefront)?->id;

        $this->assertSame([1, 1, null, null], array_map($heldIn, ['SA', 'XA', 'KW', null]));
    }

    public function test_money_goes_back_as_it_was_paid_in_the_second_shop_of_a_country_that_asks_for_it(): void
    {
        $this->configure(second: 'XD', country: 'DE');
        $goesBack = static fn (string $storefront): bool => WhenACancellationRefundsTheWallet::goesBackAsItWasPaid(order: [OrderStorefrontSnapshot::COLUMN => $storefront]);

        $this->assertSame([true, true, false], array_map($goesBack, ['DE', 'XD', 'SA']));
    }

    private function configure(string $second, string $country): void
    {
        $entry = config("gcc.storefronts.countries.{$country}") ?? ['currency' => 'EUR'];
        config(["gcc.storefronts.countries.{$country}" => $entry, "gcc.storefronts.countries.{$second}" => ['country' => $country] + $entry]);
    }
}
