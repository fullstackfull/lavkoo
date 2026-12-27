<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Models\ShippingZone;
use App\Services\Storefront\StorefrontChoice;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** Two addresses of the panel asked in a way none of its pages asks them, and the page of a seller who forgot the password. */
class WhatNoPageOfThePanelSendsIsAnsweredTest extends TestCase
{
    use OpensTheWholeShop;

    private const OF_THE_THIRD_ROW = 3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function asTheOwner(): static
    {
        return $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1]), 'admin')->withoutMiddleware();
    }

    public function test_a_category_of_the_third_row_is_corrected_and_keeps_its_place_and_its_picture(): void
    {
        $before = DB::table('categories')->find(self::OF_THE_THIRD_ROW);

        $this->asTheOwner()->postJson('/admin/sub-sub-category/update/' . self::OF_THE_THIRD_ROW, [
            'id' => self::OF_THE_THIRD_ROW, 'name' => ['Desk lamps', 'مصابيح مكتب'], 'lang' => ['en', 'sa'], 'priority' => 4, 'parent_id' => $before->parent_id,
        ])->assertOk();

        $after = DB::table('categories')->find(self::OF_THE_THIRD_ROW);
        $this->assertSame(['Desk lamps', 4], [$after->name, (int) $after->priority]);
        $this->assertEquals([$before->parent_id, $before->position, $before->icon], [$after->parent_id, $after->position, $after->icon]);
        $this->assertSame('مصابيح مكتب', DB::table('translations')->where(['translationable_type' => 'App\Models\Category', 'translationable_id' => self::OF_THE_THIRD_ROW, 'locale' => 'sa', 'key' => 'name'])->value('value'));
    }

    /** @return array<string, array{array<string, string>, ?float}> */
    public static function freeDelivery(): array
    {
        return ['left out' => [[], null], 'left empty' => [['free_over' => ''], null], 'said' => [['free_over' => '200'], 200.0], 'nought' => [['free_over' => '0'], 0.0]];
    }

    /** @param array<string, string> $sent */
    #[DataProvider('freeDelivery')]
    public function test_a_delivery_zone_is_kept_whatever_was_said_of_free_delivery(array $sent, ?float $kept): void
    {
        DB::table('shipping_zones')->delete();
        $zone = ['name' => 'Riyadh', 'countries' => 'SA', 'base_cost' => '25'];

        $this->asTheOwner()->postJson('/admin/marketplace/shipping-zones', $zone + $sent)->assertRedirect();
        $made = ShippingZone::query()->sole();
        $this->assertSame([25.0, $kept], [(float) $made->base_cost, $made->free_over]);

        $made->update(['free_over' => 90]);
        $this->putJson("/admin/marketplace/shipping-zones/{$made->id}", ['base_cost' => '30'] + $zone + $sent)->assertRedirect();
        $this->assertSame([30.0, $kept], [(float) $made->refresh()->base_cost, $made->free_over]);
    }

    /** @return array<string, array{string}> */
    public static function markets(): array
    {
        return ['the Emirates' => ['AE'], 'Kuwait' => ['KW'], 'Saudi Arabia' => ['SA']];
    }

    #[DataProvider('markets')]
    public function test_a_seller_who_joins_or_forgot_the_password_is_offered_the_dialling_code_of_the_country_they_chose(string $country): void
    {
        config(['gcc.storefronts.enabled' => true, "gcc.storefronts.countries.{$country}.active" => true]);
        $this->withSession([StorefrontChoice::SESSION_KEY => $country]);

        foreach (['vendor.auth.forgot-password.index', 'vendor.auth.registration.index'] as $page) {
            $drawn = $this->get(route($page))->assertOk()->getContent();

            $this->assertSame(1, preg_match('/class="system-default-country-code" data-value="([^"]*)"/', $drawn, $offered), $page);
            $this->assertSame($country, $offered[1], $page);
        }
    }
}
