<?php

namespace Tests\Feature\Theme;

use App\Models\Order;
use App\Services\Documents\PaperLogo;
use App\Services\Notification\LetterBrand;
use App\Services\Storefront\StorefrontContext;
use App\Services\Theme\StorefrontBrand;
use App\Services\Theme\UploadedLogos;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/**
 * The site wears the logo of its look until the owner says that it shows the uploaded one. The letters, the papers and the receipt of the till never asked: a shop that was given a new
 * look went on sending its old logo with every order.
 */
final class WhatLeavesTheShopCarriesTheLogoOfTheSiteTest extends TestCase
{
    use SetsAnOperatingRule;

    private const UPLOADED = 'the-uploaded-logo.webp';

    private const ITS_PNG = 'the-uploaded-logo.png';

    private const CHOSEN = 'the-logo-chosen-for-it.png';

    /** What a letter carries where nothing was ever uploaded. */
    private string $markOfTheLook;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->operatingRule(key: 'language', value: []);
        $this->plainTable(name: 'currencies', columns: 'id code symbol exchange_rate');
        DB::table('currencies')->insert(['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1]);
        $this->operatingRule(key: 'system_default_currency', value: 1);
        $this->operatingRule(key: 'invoice_settings', value: ['invoice_logo_status' => 1, 'invoice_logo_type' => 'default']);
        $this->markOfTheLook = basename(LetterBrand::logo());
        $this->uploaded(setting: 'company_web_logo', file: self::UPLOADED);
        $this->uploaded(setting: 'company_web_logo_png', file: self::ITS_PNG);
    }

    public function test_they_carry_the_mark_of_the_look_while_the_site_does_not_show_the_uploaded_logo(): void
    {
        $this->assertSame(array_fill_keys(array_keys($this->headsOfAll()), $this->markOfTheLook), $this->headsOfAll());
    }

    public function test_they_carry_the_uploaded_logo_once_the_site_shows_it(): void
    {
        $this->operatingRule(key: UploadedLogos::SETTING, value: 1);

        $this->assertSame([
            'a letter' => self::ITS_PNG, 'a paper' => self::ITS_PNG, 'an invoice' => self::ITS_PNG,
            'a receipt' => self::UPLOADED, 'the settings of the invoice' => self::UPLOADED,
        ], $this->headsOfAll());
    }

    public function test_a_letter_takes_the_uploaded_picture_where_no_png_of_it_was_kept(): void
    {
        $this->operatingRule(key: UploadedLogos::SETTING, value: 1);
        Storage::disk('public')->delete('company/' . self::ITS_PNG);

        $this->assertSame(self::UPLOADED, $this->headsOfAll()['a letter']);
    }

    public function test_a_logo_drawn_as_svg_stands_on_the_receipt_and_not_in_a_letter_where_no_mail_program_would_show_it(): void
    {
        $this->operatingRule(key: UploadedLogos::SETTING, value: 1);
        Storage::disk('public')->delete('company/' . self::ITS_PNG);
        $this->uploaded(setting: 'company_web_logo', file: 'the-uploaded-logo.svg');

        $this->assertSame([
            'a letter' => $this->markOfTheLook, 'a paper' => $this->markOfTheLook, 'an invoice' => $this->markOfTheLook,
            'a receipt' => 'the-uploaded-logo.svg', 'the settings of the invoice' => $this->markOfTheLook,
        ], $this->headsOfAll());
    }

    public function test_the_picture_chosen_for_one_letter_and_the_own_logo_of_the_invoices_come_first(): void
    {
        $this->operatingRule(key: 'invoice_settings', value: ['invoice_logo_status' => 1, 'invoice_logo_type' => 'custom', 'image' => ['image_name' => self::CHOSEN, 'storage' => 'public']]);
        Storage::disk('public')->put('company/' . self::CHOSEN, 'a picture');
        $chosen = 'https://pictures.test/' . self::CHOSEN;

        foreach ([0, 1] as $isWorn) {
            $this->operatingRule(key: UploadedLogos::SETTING, value: $isWorn);

            $this->assertSame(self::CHOSEN, basename((string) PaperLogo::path()));
            $this->assertSame($chosen, LetterBrand::logo(chosen: ['path' => $chosen, 'status' => 200]));
        }
    }

    public function test_an_invoice_whose_logo_is_switched_off_stays_without_one(): void
    {
        $this->operatingRule(key: 'invoice_settings', value: ['invoice_logo_status' => 0]);

        foreach ([0, 1] as $isWorn) {
            $this->operatingRule(key: UploadedLogos::SETTING, value: $isWorn);

            $this->assertNull(PaperLogo::path());
        }
    }

    /** The PNG for mail programs is kept beside the uploaded logo and outlives it. */
    #[DataProvider('waysALogoIsGone')]
    public function test_the_png_of_a_logo_that_is_gone_stands_on_nothing(?array $row): void
    {
        Storage::disk('public')->delete('company/' . self::UPLOADED);
        $this->operatingRule(key: 'company_web_logo', value: $row ?? '');

        foreach ([0, 1] as $isWorn) {
            $this->operatingRule(key: UploadedLogos::SETTING, value: $isWorn);

            $this->assertSame(array_fill_keys(array_keys($this->headsOfAll()), $this->markOfTheLook), $this->headsOfAll());
        }
    }

    /** @return array<string, array{0: array<string, string>|null}> what the row of the uploaded logo still says */
    public static function waysALogoIsGone(): array
    {
        return [
            'its file is gone' => [['image_name' => self::UPLOADED, 'storage' => 'public']],
            'its row is empty' => [null],
        ];
    }

    public function test_a_png_that_never_had_a_logo_of_the_site_beside_it_stays_on_the_papers_alone(): void
    {
        DB::table('business_settings')->where('type', 'company_web_logo')->delete();
        Cache::flush();

        $heads = $this->headsOfAll();

        $this->assertSame([$this->markOfTheLook, self::ITS_PNG, self::ITS_PNG], [$heads['a letter'], $heads['a paper'], $heads['an invoice']]);
    }

    public function test_the_png_stays_on_the_papers_where_the_logo_is_lost_and_the_owner_was_never_asked(): void
    {
        Storage::disk('public')->delete('company/' . self::UPLOADED);

        $heads = $this->headsOfAll();

        $this->assertSame([$this->markOfTheLook, self::ITS_PNG, self::ITS_PNG], [$heads['a letter'], $heads['a paper'], $heads['an invoice']]);
    }

    public function test_a_country_with_a_logo_of_its_own_writes_its_letters_under_it_and_its_papers_under_the_one_of_the_company(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        Storage::disk('public')->put('company/the-kuwaiti-logo.webp', 'a picture');
        $this->operatingRule(key: StorefrontBrand::SETTING_PREFIX . 'KW', value: ['company_web_logo' => json_encode(['image_name' => 'the-kuwaiti-logo.webp', 'storage' => 'public'])]);

        foreach ([$this->markOfTheLook, self::ITS_PNG] as $isWorn => $ofTheCompany) {
            $this->operatingRule(key: UploadedLogos::SETTING, value: $isWorn);
            $kuwait = new StorefrontContext(country: 'KW', currency: 'KWD', storefrontsEnabled: true);

            $kuwait->serve(function () use ($ofTheCompany): void {
                $this->assertSame('the-kuwaiti-logo.webp', basename(LetterBrand::logo()));
                $this->assertSame($ofTheCompany, basename((string) PaperLogo::path()));
            });
        }
    }

    public function test_the_owner_reads_beside_the_switch_that_it_speaks_for_all_of_them(): void
    {
        $page = view('admin-views.business-settings.website-setup._marks', ['businessSetting' => [UploadedLogos::SETTING => 0]])->render();

        $this->assertStringContainsString('Emails, invoices and till receipts carry the same logo as the site.', $page);
    }

    /** @return array<string, string> the file of the logo that stands at the head of each */
    private function headsOfAll(): array
    {
        $sale = (new Order(['order_type' => 'POS', 'payment_method' => 'cash']))->setRelation('details', collect())->setRelation('customer', null);
        $sale->id = 100163;

        return array_map($this->pictureIn(...), [
            'a letter' => Blade::render('<x-letter.frame>Words</x-letter.frame>'),
            'a paper' => Blade::render('<x-paper title="A paper">Words</x-paper>'),
            'an invoice' => Blade::render('<x-paper.invoice-head title="Invoice" :order="$sale" />', ['sale' => $sale]),
            'a receipt' => view('partials.till._receipt', ['order' => $sale, 'isOnlyRead' => true])->render(),
            'the settings of the invoice' => $this->logoInTheSettingsOfTheInvoice(),
        ]);
    }

    /** The picture beside "use the current logo", which is one part of a page that asks for a whole panel. */
    private function logoInTheSettingsOfTheInvoice(): string
    {
        $page = (string) file_get_contents(resource_path('views/admin-views/business-settings/invoice-settings/index.blade.php'));
        $this->assertSame(1, preg_match('#<img data-k-when="invoice_logo_type=default".*?>#s', $page, $picture));

        return Blade::render($picture[0]);
    }

    private function pictureIn(string $markup): string
    {
        $this->assertSame(1, preg_match('#<img [^>]*src="([^"]+)"#', $markup, $picture), $markup);

        return basename($picture[1]);
    }

    private function uploaded(string $setting, string $file): void
    {
        Storage::disk('public')->put('company/' . $file, 'a picture');
        $this->operatingRule(key: $setting, value: ['image_name' => $file, 'storage' => 'public']);
    }
}
