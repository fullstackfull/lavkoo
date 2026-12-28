<?php

namespace Tests\Feature\Address;

use App\Models\Order;
use App\Models\ShippingAddress;
use App\Services\Address\AddressSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStorefrontOrderPages;
use Tests\Support\CarriesAFrozenCompany;

/**
 * What the customer's order details page and the invoice print of an order's address: the copy the order keeps, in the language of
 * the page, whether it was made with the structured address, with the old free-text one, or before either of them knew certain keys.
 */
class StorefrontOrderPagesTest extends StorefrontTestCase
{
    use BuildsStorefrontOrderPages;
    use CarriesAFrozenCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPageTables();
        $this->signIn();
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return ['order details' => ['renderOrderDetails'], 'invoice' => ['renderInvoice']];
    }

    /** @return array<string, mixed> the copy an order keeps when it was placed with a structured address */
    private function structuredCopy(array $overrides = []): array
    {
        $saved = $this->makeStructuredAddress($this->ids, 1, overrides: ['district' => 'Al Olaya', 'address' => 'King Fahd Rd 12']);

        return $overrides + AddressSnapshot::build($saved);
    }

    /** @return array<string, mixed> the copy an order kept before the structured address: old keys only */
    private function legacyCopy(array $overrides = []): array
    {
        return $overrides + [
            'contact_person_name' => 'Sara Alharbi', 'phone' => '+966551234567', 'email' => null, 'address_type' => 'home', 'address' => 'King Fahd Rd 12',
            'city' => 'الرياض', 'zip' => '12211', 'country' => 'Saudi Arabia', 'latitude' => '24.7', 'longitude' => '46.6', 'is_billing' => false,
        ];
    }

    #[DataProvider('pages')]
    public function test_a_structured_copy_names_the_region_city_district_and_national_address(string $render): void
    {
        session(['local' => 'en']);
        $order = $this->makeOrderKeeping($this->structuredCopy());

        $html = $this->{$render}($order);

        foreach (['Riyadh', 'Al Olaya', 'RAGI2929', 'King Fahd Rd 12'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertStringContainsString(translate('address_region'), $html);
        $this->assertStringContainsString(translate('address_national_address'), $html);
        $this->assertStringNotContainsString(translate('zip_code'), $html, 'there is no ZIP code to print');
        $this->assertStringNotContainsString('City / Zip', $html);
    }

    #[DataProvider('pages')]
    public function test_the_names_follow_the_language_of_the_page(string $render): void
    {
        $order = $this->makeOrderKeeping($this->structuredCopy());

        session(['local' => 'sa']);
        $arabic = $this->{$render}($order);
        $this->assertStringContainsString('منطقة الرياض', $arabic);
        $this->assertStringContainsString('الرياض', $arabic);
        $this->assertStringNotContainsString('Riyadh', $arabic);

        session(['local' => 'en']);
        $english = $this->{$render}($order);
        $this->assertStringContainsString('Riyadh', $english);
        $this->assertStringNotContainsString('منطقة الرياض', $english);
    }

    /**
     * The shop's language list, with the direction each entry DECLARES -- which is the website's rule, and the reason the direction is
     * never derived from the language code. No `local` is put in the session on purpose: see the case below.
     */
    private function theShopPresents(string $defaultCode): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([
            ['id' => 1, 'name' => 'English', 'code' => 'en', 'status' => 1, 'default' => $defaultCode === 'en', 'direction' => 'ltr'],
            ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'status' => 1, 'default' => $defaultCode === 'sa', 'direction' => 'rtl'],
        ])]);
        Cache::flush();
        session()->forget(['local', 'direction']);
    }

    /**
     * The invoice is the fifth of the website's templates that open a page with a `dir`, and the only one a CUSTOMER is handed as a
     * document rather than a page. `WebsiteDirectionTest` owns the census of those five and proves the maintenance page renders; this is
     * where the invoice's own render is proved, beside the other things this class already reads off a rendered invoice.
     *
     * Its direction is read in the template's own `@php` block, and the ORDER OF TWO LINES decides whether that read means anything:
     * `getDefaultLanguage()` is what fills `direction` for a visit that has chosen no language, and it returns early once `local` is set,
     * so a read placed above it sees an empty session and the document comes out left to right whatever the shop's language is. The case
     * therefore starts from a session holding neither value -- it is proving the template follows the language list and not that
     * something else had already put a direction there -- and reads back BOTH of the invoice's statements of direction, the `dir`
     * attribute and the `text-align` of the body, which are written from one variable on two adjacent lines: a document that disagrees
     * with itself is laid out neither way.
     */
    public function test_the_invoice_is_laid_out_right_to_left_for_a_shop_whose_language_is_arabic(): void
    {
        $this->theShopPresents(defaultCode: 'sa');
        $this->assertNull(session('direction'), 'this case proves the template follows the language list and nothing else');

        $document = $this->renderInvoice($this->makeOrderKeeping($this->structuredCopy()));

        $this->assertMatchesRegularExpression('/<html\b[^>]*\sdir="rtl"/', $document, 'the invoice did not open right to left');
        $this->assertStringContainsString(
            'text-align: right;',
            $document,
            'the invoice opened right to left and laid its own body out the other way',
        );
    }

    /** The same document for a shop whose language is English, so the case above is about the list and not about one fixed answer. */
    public function test_the_invoice_is_laid_out_left_to_right_for_a_shop_whose_language_is_english(): void
    {
        $this->theShopPresents(defaultCode: 'en');

        $document = $this->renderInvoice($this->makeOrderKeeping($this->structuredCopy()));

        $this->assertMatchesRegularExpression('/<html\b[^>]*\sdir="ltr"/', $document, 'the invoice did not open left to right');
        $this->assertStringContainsString('text-align: left;', $document, 'the invoice body was laid out against its own direction');
    }

    /** An app holds no session, so nothing but the language it asks in can say which way its invoice is read. */
    public function test_a_paper_asked_for_by_an_app_is_read_from_the_side_of_the_language_it_asks_in(): void
    {
        $this->theShopPresents(defaultCode: 'en');
        $this->app->instance('request', Request::create('/api/v1/customer/order/generate-invoice'));

        App::setLocale('sa');
        $this->assertTrue(isReadFromTheRight());

        App::setLocale('en');
        $this->assertFalse(isReadFromTheRight());
    }

    #[DataProvider('pages')]
    public function test_an_old_copy_prints_its_city_and_prints_the_zip_only_when_there_is_one(string $render): void
    {
        session(['local' => 'en']);

        $withZip = $this->{$render}($this->makeOrderKeeping($this->legacyCopy(), id: 101));
        $this->assertStringContainsString('الرياض', $withZip);
        $this->assertStringContainsString('12211', $withZip);
        $this->assertStringNotContainsString('الرياض, 12211', $withZip);
        $render === 'renderInvoice'
            ? $this->assertStringContainsString('الرياض 12211', $withZip, 'the invoice keeps the single City / Zip row an old copy always had')
            : $this->assertStringContainsString(translate('zip_code'), $withZip, 'the page prints the ZIP on a line of its own');

        foreach ([null, '', '  '] as $position => $blank) {
            $withoutZip = $this->{$render}($this->makeOrderKeeping($this->legacyCopy(['zip' => $blank]), id: 110 + $position));
            $this->assertStringContainsString('الرياض', $withoutZip);
            $this->assertStringNotContainsString(translate('zip_code'), $withoutZip);
            $this->assertStringNotContainsString('الرياض,', $withoutZip, 'no dangling comma');
        }
    }

    #[DataProvider('pages')]
    public function test_an_old_copy_that_lacks_most_keys_still_renders(string $render): void
    {
        $order = $this->makeOrderKeeping(['contact_person_name' => 'Old Customer', 'phone' => '+966551234567', 'address' => 'Old street 7']);

        $html = $this->{$render}($order);

        $this->assertStringContainsString('Old Customer', $html);
        $this->assertStringContainsString('Old street 7', $html);
    }

    #[DataProvider('pages')]
    public function test_a_copy_that_was_encoded_twice_is_read_as_the_address_it_holds(string $render): void
    {
        $order = $this->makeOrderKeeping(json_encode(json_encode($this->legacyCopy(['contact_person_name' => 'Twice Encoded']), JSON_UNESCAPED_UNICODE)));

        $this->assertStringContainsString('Twice Encoded', $this->{$render}($order));
    }

    #[DataProvider('pages')]
    public function test_the_order_keeps_what_it_was_placed_with(string $render): void
    {
        session(['local' => 'en']);
        $saved = $this->makeStructuredAddress($this->ids, 1, overrides: ['district' => 'Al Olaya', 'address' => 'King Fahd Rd 12']);
        $order = $this->makeOrderKeeping(AddressSnapshot::build($saved));
        $before = $this->{$render}($order);

        DB::table('address_cities')->where('id', $this->ids['riyadh'])->update(['name_en' => 'Renamed City', 'name_ar' => 'اسم جديد', 'is_active' => false]);
        ShippingAddress::whereKey($saved->id)->update(['address' => 'Edited later', 'national_address' => 'ZZZZ0000', 'district' => 'Elsewhere']);
        $this->assertSame($before, $this->{$render}(Order::findOrFail($order->id)), 'editing the city list or the saved address does not rewrite the order');

        ShippingAddress::whereKey($saved->id)->delete();
        $this->assertSame($before, $this->{$render}(Order::findOrFail($order->id)), 'and neither does deleting the saved address');
    }

    public function test_the_billing_address_is_said_to_be_the_same_only_when_it_is_the_same_place(): void
    {
        session(['local' => 'en']);
        $shipping = $this->structuredCopy();
        $sameLabel = translate('same_as_shipping_address');

        $same = $this->renderOrderDetails($this->makeOrderKeeping($shipping, $shipping, id: 120));
        $this->assertStringContainsString($sameLabel, $same);

        $otherCity = ['city_id' => $this->ids['jeddah'], 'region_id' => $this->ids['region_MAK'], 'city_name_en' => 'Jeddah', 'city_name_ar' => 'جدة', 'region_name_en' => 'Makkah', 'region_name_ar' => 'منطقة مكة المكرمة'];
        $different = $this->renderOrderDetails($this->makeOrderKeeping($shipping, $otherCity + $shipping, id: 121));
        $this->assertStringNotContainsString($sameLabel, $different, 'the same street text in another city is another address');
        $this->assertStringContainsString('Jeddah', $different);
        $this->assertStringContainsString('Riyadh', $different);

        $otherNationalAddress = $this->renderOrderDetails($this->makeOrderKeeping($shipping, ['national_address' => 'JEDA1234'] + $shipping, id: 122));
        $this->assertStringNotContainsString($sameLabel, $otherNationalAddress);
        $this->assertStringContainsString('JEDA1234', $otherNationalAddress);
    }

    public function test_two_old_copies_with_the_same_text_are_the_same_address(): void
    {
        session(['local' => 'en']);

        $html = $this->renderOrderDetails($this->makeOrderKeeping($this->legacyCopy(), $this->legacyCopy(['zip' => '12211 ']), id: 130));

        $this->assertStringContainsString(translate('same_as_shipping_address'), $html);
    }

    public function test_an_order_that_kept_no_address_prints_no_address_block(): void
    {
        $order = $this->makeOrderKeeping(null, null);

        $details = $this->renderOrderDetails($order);
        $invoice = $this->renderInvoice($order);

        $this->assertStringNotContainsString(translate('shipping_address') . ':', $details);
        $this->assertStringNotContainsString(translate('shipping_Address'), $invoice);
        $this->assertStringContainsString(translate('Customer_Info'), $invoice);
    }

    public function test_the_invoice_of_an_order_with_no_frozen_company_prints_the_business_identity_of_the_invoice_settings(): void
    {
        $this->turnLegalEntitiesOnOrOff(on: true);

        $html = $this->renderInvoice($this->makeOrderKeeping($this->legacyCopy()), $this->shopIdentity());

        $this->assertSame(1, preg_match('/<span class="deed-quiet">VAT<\/span>\s*<span dir="ltr">300000000000003</', $html), 'the line the invoice always had');
        $this->assertStringNotContainsString('Lavkoo Kuwait Trading Co.', $html);
    }

    public function test_the_invoice_of_an_order_with_a_frozen_company_prints_that_company_and_not_the_identity_of_the_shop(): void
    {
        $this->turnLegalEntitiesOnOrOff(on: true);
        $order = $this->makeOrderKeeping($this->legacyCopy())->forceFill(['entity_snapshot' => json_encode($this->frozenKuwaitCompany())]);

        $html = $this->renderInvoice($order, $this->shopIdentity());

        foreach (['Lavkoo Kuwait Trading Co.', '1 Example Street, Kuwait City', 'Commercial registration number', 'CR-KW-777'] as $printed) {
            $this->assertStringContainsString($printed, $html);
        }
        $this->assertStringNotContainsString('300000000000003', $html);
        $this->assertStringNotContainsString('Tax registration number', $html);
    }

    public function test_the_frozen_company_is_not_printed_on_the_invoice_while_legal_entities_are_off(): void
    {
        $this->turnLegalEntitiesOnOrOff(on: false);
        $order = $this->makeOrderKeeping($this->legacyCopy())->forceFill(['entity_snapshot' => json_encode($this->frozenKuwaitCompany())]);

        $html = $this->renderInvoice($order, $this->shopIdentity());

        $this->assertStringNotContainsString('Lavkoo Kuwait Trading Co.', $html);
        $this->assertStringContainsString('300000000000003', $html);
    }
}
