<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The address edit page prints the coordinates of the saved address into a script, in the place of a number. `{{ }}` escapes for HTML and not
 * for script, and the address form stores whatever latitude and longitude it is sent, so `1};alert(document.domain);var z={a:1` ran on the
 * page of the customer whose address it was (a customer who was made to sign in, or who was tricked into saving it). The add page prints the
 * shop's default location the same way, a setting the staff write without any check that it is a number.
 */
class AddressMapScriptTest extends TestCase
{
    private const MAP = 'resources/themes/default/web-views/partials/address/_account-address-map.blade.php';

    /** @return list<string> the lines of the map that print a coordinate into the script */
    private function coordinateLines(): array
    {
        preg_match_all('/^.*\b(?:lat|lng):\s*\{\{.*$/m', (string) file_get_contents(base_path(self::MAP)), $matches);

        return $matches[0];
    }

    /** @return array<string, array{0: mixed, 1: mixed, 2: string}> */
    public static function coordinates(): array
    {
        return [
            'a script in the latitude' => ['1};alert(document.domain);var z={a:1', '2', 'lat: 1, lng: 2'],
            'a script in the longitude' => ['1', '2});alert(1);({a:2', 'lat: 1, lng: 2'],
            'a quote and a tag' => ['1"</script><script>alert(1)</script>', '2', 'lat: 1, lng: 2'],
            'real coordinates' => ['24.7136', '46.6753', 'lat: 24.7136, lng: 46.6753'],
            'negative coordinates' => ['-33.8688', '151.2195', 'lat: -33.8688, lng: 151.2195'],
            'no saved coordinates' => [null, null, 'lat: -33.8688, lng: 151.2195'],
        ];
    }

    #[DataProvider('coordinates')]
    public function test_a_coordinate_is_printed_as_a_number_and_nothing_else(mixed $latitude, mixed $longitude, string $printed): void
    {
        $lines = $this->coordinateLines();
        $this->assertCount(2, $lines, 'the map prints the coordinates in one place, two lines');

        $rendered = trim((string) preg_replace('/\s+/', ' ', Blade::render(implode("\n", $lines), ['latitude' => $latitude, 'longitude' => $longitude])));

        $this->assertSame($printed, $rendered);
        $this->assertStringNotContainsString('alert', $rendered);
        $this->assertStringNotContainsString('<script', $rendered);
    }

    /** The map stands on both pages of the address book, and neither writes a coordinate into a script of its own. */
    public function test_both_pages_draw_the_one_map(): void
    {
        foreach (['account-address', 'account-address-edit'] as $page) {
            $view = (string) file_get_contents(base_path("resources/themes/default/web-views/users-profile/{$page}.blade.php"));

            $this->assertStringContainsString("@include('web-views.partials.address._account-address-map'", $view);
            $this->assertDoesNotMatchRegularExpression('/\b(?:lat|lng):\s*\{/', $view);
        }
    }
}
