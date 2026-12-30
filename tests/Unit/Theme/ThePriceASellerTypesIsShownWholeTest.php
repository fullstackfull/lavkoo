<?php

namespace Tests\Unit\Theme;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * DEF-PORT-231. On the card on which a seller writes a new product the price and its discount stood side by side, and the sign of the currency took a part of each: 83 pixels
 * were left for the figure. A price of 18250.00 was shown as "8250.00", with the first digit cut away. The blanks of the bonus rule and the amount that is added to a wallet were
 * meant to grow with their figure and held a width of their own, with which a field does not grow.
 */
class ThePriceASellerTypesIsShownWholeTest extends TestCase
{
    public static function sheets(): array
    {
        return [
            'the source' => ['resources/assets/lavkoo-panels/areas/shop-goods.scss'],
            'the sheet that is served' => ['public/assets/lavkoo-panels/css/areas/shop-goods.css'],
        ];
    }

    #[DataProvider('sheets')]
    public function test_the_price_and_the_discount_each_have_the_width_of_the_card(string $sheet): void
    {
        $rules = (string) file_get_contents(dirname(path: __DIR__, levels: 3) . '/' . $sheet);
        preg_match_all(pattern: '/\.k-own-card__price\s*\{[^{}]*?grid-template-columns:\s*([^;]+);/', subject: $rules, matches: $columns);

        $this->assertNotSame([], $columns[1], message: 'the rule of the money of the card is not found in ' . $sheet);
        foreach ($columns[1] as $written) {
            $this->assertSame('minmax(0,1fr)', str_replace(search: ' ', replace: '', subject: $written), message: 'half of the card is too narrow for a price in dinars or pounds');
        }
    }

    public function test_a_field_that_grows_with_its_figure_holds_no_width_of_its_own(): void
    {
        $served = (string) file_get_contents(dirname(path: __DIR__, levels: 3) . '/public/assets/lavkoo-panels/css/areas/customers.css');

        foreach (['.k-adds__amount', '.k-rule__blank input'] as $field) {
            $this->assertStringContainsString('@supports(field-sizing: content){' . $field . '{width:auto}}', $served, message: $field . ' stays as narrow as it was drawn');
        }
    }
}
