<?php

namespace Tests\Feature\Storefront;

use App\Models\Seller;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\PanelAddressTestCase;

/**
 * An invoice carries the tax number of the shop and that of the seller. The first stood on it in English whoever read it, the second under the name of an Indian tax,
 * and the settings offered two numbers of Bangladesh that no shop here is registered under.
 */
final class TheNumbersOnAnInvoiceAreCalledByTheirOwnNamesTest extends PanelAddressTestCase
{
    private const OF_THE_SELLER = '310000000000003';

    private const OF_THE_SHOP = '300000000000003';

    protected function setUp(): void
    {
        parent::setUp();

        View::addLocation(resource_path('themes/default'));
        $this->actingAsAdmin();
    }

    #[DataProvider('readers')]
    public function test_the_tax_number_of_a_seller_is_called_so_on_every_copy_of_the_invoice(string $language, string $itsName): void
    {
        session(['local' => $language]);
        app()->setLocale($language);
        $order = $this->orderWithCopies(null, null, ['seller_is' => 'seller'])->setRelation('seller', (new Seller)->forceFill(['id' => 7, 'gst' => self::OF_THE_SELLER]));

        foreach (['admin-views.order.invoice', 'vendor-views.order.invoice', 'web-views.order.invoice'] as $copy) {
            $paper = $this->wordsOf(markup: view($copy, ['order' => $order, 'invoiceSettings' => []])->render());

            $this->assertStringContainsString($itsName . ' ' . self::OF_THE_SELLER, $paper, $copy);
        }
    }

    public static function readers(): array
    {
        return ['in Arabic' => ['sa', 'الرقم الضريبي للبائع'], 'in English' => ['en', "Seller's tax number"]];
    }

    #[DataProvider('namesOfTheNumberOfTheShop')]
    public function test_the_number_of_the_shop_is_named_in_the_language_of_the_reader(string $chosen, string $inArabic): void
    {
        session(['local' => 'sa']);

        $issuer = Blade::render('<x-paper.issuer :order="$order" :settings="$settings" />', ['order' => ['id' => 1], 'settings' => $this->settings(identity: $chosen)]);

        $this->assertStringContainsString($inArabic . ' ' . self::OF_THE_SHOP, $this->wordsOf(markup: $issuer));
    }

    public static function namesOfTheNumberOfTheShop(): array
    {
        return [
            'the tax number' => ['Tax ID', 'الرقم الضريبي'],
            'the commercial register' => ['Commercial Registration Number', 'رقم السجل التجاري'],
            'one the settings offered before' => ['Bin Number', 'رقم BIN'],
            'one the shop named itself' => ['VAT', 'VAT'],
        ];
    }

    #[DataProvider('numbersToChooseFrom')]
    public function test_the_settings_offer_the_numbers_a_shop_is_registered_under_and_the_one_it_chose_before(?string $chosen, array $offered, string $isChosen): void
    {
        $page = view('admin-views.business-settings.invoice-settings.index', ['invoiceSettings' => $this->settings(identity: $chosen)])->render();
        preg_match_all('#<input[^>]*name="business_identity"[^>]*value="([^"]*)"([^>]*)>([^<]*)#', $page, $choices, PREG_SET_ORDER);

        $this->assertSame($offered, array_column($choices, 3, 1));
        $this->assertSame([$isChosen], array_column(array_filter($choices, static fn (array $choice): bool => str_contains($choice[2], 'checked')), 1));
    }

    public static function numbersToChooseFrom(): array
    {
        $ofEveryShop = ['Tax ID' => 'Tax ID', 'Commercial Registration Number' => 'Commercial registration number'];

        return [
            'nothing was chosen yet' => [null, $ofEveryShop, 'Tax ID'],
            'the commercial register' => ['Commercial Registration Number', $ofEveryShop, 'Commercial Registration Number'],
            'one that is no longer offered' => ['Musak', $ofEveryShop + ['Musak' => 'Musak'], 'Musak'],
        ];
    }

    /** @return array<string, mixed> */
    private function settings(?string $identity): array
    {
        return ['business_identity_status' => 1, 'business_identity' => $identity, 'business_identity_value' => self::OF_THE_SHOP, 'image' => ['image_name' => '', 'storage' => 'public']];
    }

    private function wordsOf(string $markup): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '</td>'], ' ', $markup)), ENT_QUOTES)));
    }
}
