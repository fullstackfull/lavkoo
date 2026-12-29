<?php

namespace Tests\Unit\DeliveryMan;

use App\Models\DeliveryMan;
use App\Services\DeliveryManService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** A rider opened in a panel and saved with nothing changed signs in as before: with the same number and the same password. */
class SavingARiderKeepsTheirNumberAndPasswordTest extends TestCase
{
    /** One sheet, which the platform and the shop both open. */
    private const THE_SHEET = 'admin-views/delivery-man/partials/_sheet';
    private const EDIT_SCREENS = ['admin-views/delivery-man/edit', 'vendor-views/delivery-man/update-view'];

    public function test_a_password_left_empty_is_not_written(): void
    {
        $this->assertArrayNotHasKey('password', $this->savedWith(['password' => null]));
        $this->assertTrue(Hash::check('Secret!2345', $this->savedWith(['password' => 'Secret!2345'])['password']));
    }

    public function test_the_number_is_shown_with_one_plus_and_saved_as_it_was(): void
    {
        foreach (['+966', '966', '++966'] as $kept) {
            $this->assertSame('+966', DeliveryMan::countryCodeWithItsPlus($kept));
        }
        $this->assertNull(DeliveryMan::countryCodeWithItsPlus(null));

        $saved = $this->savedWith(['phone' => DeliveryMan::countryCodeWithItsPlus('+966') . '550000401', 'country_code' => '966']);
        $this->assertSame(['+966', '550000401', '+966550000401'], [$saved['country_code'], $saved['phone'], $saved['full_phone']]);
    }

    public function test_both_panels_show_the_number_through_that_one_place(): void
    {
        foreach (self::EDIT_SCREENS as $screen) {
            $this->assertStringContainsString("@include('" . str_replace('/', '.', self::THE_SHEET) . "'", file_get_contents(resource_path("views/{$screen}.blade.php")), $screen);
        }

        foreach ([self::THE_SHEET, ...self::EDIT_SCREENS] as $screen) {
            $written = file_get_contents(resource_path("views/{$screen}.blade.php"));
            $this->assertDoesNotMatchRegularExpression('/name="(confirm_)?password"[^>]*\srequired(?!-)/', $written);
        }

        $sheet = file_get_contents(resource_path('views/' . self::THE_SHEET . '.blade.php'));
        $this->assertStringContainsString("countryCodeWithItsPlus(\$deliveryMan['country_code']) . \$deliveryMan['phone']", $sheet);
    }

    /** @param array<string, string|null> $told */
    private function savedWith(array $told): array
    {
        return app(DeliveryManService::class)->getDeliveryManUpdateData(request: new Request($told), addedBy: 'admin');
    }
}
