<?php

namespace Tests\Unit\Address;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The website offered permanent, home and office, and the app saves an address as home, office or others. A saved address of the last kind left the list of the
 * checkout with no line chosen, and the page then refused it as an address with a field missing, whatever its owner did but choose a type again.
 */
final class EveryTypeOfAnAddressHasALineInEachFormOfTheWebsiteTest extends TestCase
{
    private const TYPES = ['permanent', 'home', 'office', 'others'];

    /** @return array<string, array{0: string, 1: int}> the page and how many lists of types stand on it */
    public static function forms(): array
    {
        return [
            'the checkout, for sending and for the bill' => ['checkout/shipping', 2],
            'the one form of the address book, new or changed' => ['partials/address/_account-address-form', 1],
        ];
    }

    #[DataProvider('forms')]
    public function test_the_form_has_a_line_for_every_type(string $page, int $lists): void
    {
        $form = (string) file_get_contents(base_path("resources/themes/default/web-views/{$page}.blade.php"));

        foreach (self::TYPES as $type) {
            $this->assertSame($lists, preg_match_all('~<(?:option|input[^>]*name="address_type")[^>]*value="' . $type . '"~', $form), $type);
        }
    }

    public function test_a_new_address_and_a_changed_one_are_asked_by_the_same_form(): void
    {
        foreach (['account-address', 'account-address-edit'] as $page) {
            $this->assertStringContainsString("@include('web-views.partials.address._account-address-form'", (string) file_get_contents(base_path("resources/themes/default/web-views/users-profile/{$page}.blade.php")), $page);
        }
    }

    public function test_the_checkout_falls_back_to_the_last_line_for_a_type_it_has_no_line_for(): void
    {
        $script = (string) file_get_contents(public_path('assets/front-end/js/shipping.js'));

        $this->assertStringNotContainsString("address_type').val(", $script);
        $this->assertSame(2, substr_count($script, 'chooseAddressType($('));
        $this->assertStringContainsString("list.val('others')", $script);
    }

    /** Most addresses have no place on the map. Choosing one must empty the place, or the parcel would travel with the pin of another address. */
    public function test_an_address_without_a_place_on_the_map_empties_the_place(): void
    {
        $script = (string) file_get_contents(public_path('assets/front-end/js/shipping.js'));

        foreach (['shipping' => '', 'billing' => 'billing_'] as $of => $field) {
            foreach (['latitude', 'longitude'] as $side) {
                $this->assertStringContainsString("\n    $('[name=\"{$field}{$side}\"]').val({$of}_value.{$side} ?? '');", $script);
            }
        }
    }
}
