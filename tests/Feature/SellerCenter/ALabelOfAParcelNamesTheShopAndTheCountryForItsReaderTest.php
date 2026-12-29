<?php

namespace Tests\Feature\SellerCenter;

use App\Models\Order;
use App\Models\Seller;
use App\Models\Shop;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/**
 * An address keeps its country under the English name of a list. The label on a parcel printed that name as it was kept, below an address written in Arabic,
 * and where the logo of the invoices was switched off it did not say at all from which shop the parcel came.
 */
final class ALabelOfAParcelNamesTheShopAndTheCountryForItsReaderTest extends TestCase
{
    use SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operatingRule(key: 'language', value: [['code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => true], ['code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => false]]);
        $this->operatingRule(key: 'company_name', value: 'Jasmine House');
        $this->operatingRule(key: 'invoice_settings', value: ['invoice_logo_status' => 0]);
    }

    #[DataProvider('countries')]
    public function test_the_country_is_called_as_its_reader_calls_it(string $kept, string $language, string $printed): void
    {
        $this->readIn(language: $language);

        $this->assertStringContainsString($printed, $this->label(country: $kept));
        $this->assertStringContainsString($printed, $this->nameAtTheTill(country: $kept));
        if ($kept !== $printed) {
            $this->assertStringNotContainsString($kept, $this->label(country: $kept) . $this->nameAtTheTill(country: $kept));
        }
    }

    public static function countries(): array
    {
        return [
            'Syria in Arabic' => ['Syrian Arab Republic', 'sa', 'سوريا'],
            'Iraq in Arabic' => ['Iraq', 'sa', 'العراق'],
            'Kuwait in Arabic' => ['Kuwait', 'sa', 'الكويت'],
            'Saudi Arabia in Arabic' => ['Saudi Arabia', 'sa', 'المملكة العربية السعودية'],
            'Iraq in English' => ['Iraq', 'en', 'Iraq'],
            'one no list knows' => ['Atlantis', 'sa', 'Atlantis'],
        ];
    }

    public function test_the_shop_the_customer_bought_in_is_named_where_the_invoices_carry_no_logo(): void
    {
        $this->readIn(language: 'sa');

        $this->assertStringContainsString('Jasmine House', $this->label(country: 'Iraq'));
    }

    public function test_the_logo_stands_there_alone_where_the_invoices_carry_it(): void
    {
        $this->readIn(language: 'sa');
        $this->operatingRule(key: 'invoice_settings', value: ['invoice_logo_status' => 1, 'invoice_logo_type' => 'default']);

        $label = $this->label(country: 'Iraq');

        $this->assertStringContainsString('<img ', $label);
        $this->assertStringNotContainsString('Jasmine House', $label);
    }

    private function readIn(string $language): void
    {
        session(['local' => $language, 'direction' => $language === 'en' ? 'ltr' : 'rtl']);
        app()->setLocale($language);
    }

    private function label(string $country): string
    {
        $address = ['contact_person_name' => 'نورة سالم', 'phone' => '+9647700000000', 'address' => 'شارع الربيع 12', 'city' => 'المدينة', 'country' => $country];
        $order = (new Order)->forceFill([
            'id' => 100163, 'payment_method' => 'paytabs', 'payment_status' => 'paid', 'created_at' => '2026-11-01 10:00:00', 'shipping_address_data' => json_encode($address),
        ]);
        $order->setRelation('orderDetails', collect())->setRelation('seller', (new Seller)->setRelation('shop', (new Shop)->forceFill(['name' => 'Hamad'])));

        return view('seller-views.orders.labels', ['orders' => collect([$order])])->render();
    }

    private function nameAtTheTill(string $country): string
    {
        $customer = (new User)->forceFill(['id' => 3, 'f_name' => 'نورة', 'l_name' => 'سالم', 'phone' => '+9647700000000', 'street_address' => 'شارع الربيع 12', 'city' => 'المدينة', 'country' => $country]);

        return view('partials.till._served', ['summaryData' => ['currentCustomer' => 'نورة سالم', 'currentCustomerData' => $customer]])->render();
    }
}
