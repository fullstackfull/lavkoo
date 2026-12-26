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
            'a new address' => ['users-profile/account-address', 1],
            'an address that is changed' => ['users-profile/account-address-edit', 1],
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

    public function test_the_checkout_falls_back_to_the_last_line_for_a_type_it_has_no_line_for(): void
    {
        $script = (string) file_get_contents(public_path('assets/front-end/js/shipping.js'));

        $this->assertStringNotContainsString("address_type').val(", $script);
        $this->assertSame(2, substr_count($script, 'chooseAddressType($('));
        $this->assertStringContainsString("list.val('others')", $script);
    }
}
