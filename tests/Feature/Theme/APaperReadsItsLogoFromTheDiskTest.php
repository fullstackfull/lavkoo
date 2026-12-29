<?php

declare(strict_types=1);

namespace Tests\Feature\Theme;

use App\Services\Documents\Paper;
use App\Services\Documents\PaperLogo;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The library that prints a paper fetched the logo of the shop over the web. Where the server does not reach itself by the name of the shop, a red cross stood at the head of every invoice. */
final class APaperReadsItsLogoFromTheDiskTest extends TestCase
{
    use SetsAnOperatingRule;

    /** A width no other picture of the test has: the library writes it into the paper beside the picture. */
    private const WIDTH = 137;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->operatingRule(key: 'language', value: []);
        $this->plainTable(name: 'currencies', columns: 'id code symbol exchange_rate');
        DB::table('currencies')->insert(['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1]);
        $this->operatingRule(key: 'system_default_currency', value: 1);
        Storage::disk('public')->put('company/own logo.png', $this->picture());
        $this->invoicesCarry(storage: 'public');
        URL::forceRootUrl('http://nobody-answers.invalid');
    }

    public function test_a_paper_carries_the_logo_though_nobody_answers_at_the_address_of_the_shop(): void
    {
        $paper = Paper::sheet();
        $paper->WriteHTML(Blade::render('<x-paper title="A paper">Words</x-paper>'));

        $this->assertStringContainsString('/Width ' . self::WIDTH, $paper->Output('', 'S'));
    }

    public function test_a_picture_that_is_kept_elsewhere_is_still_asked_for_at_its_address(): void
    {
        config(['filesystems.disks.default' => 's3']);
        Storage::fake('s3')->put('company/own logo.png', 'a picture');
        Storage::disk('public')->delete('company/own logo.png');
        $this->invoicesCarry(storage: 's3');

        $this->assertSame(Storage::disk('s3')->url('company/own logo.png'), PaperLogo::path());
    }

    private function invoicesCarry(string $storage): void
    {
        $this->operatingRule(key: 'invoice_settings', value: ['invoice_logo_status' => 1, 'invoice_logo_type' => 'custom', 'image' => ['image_name' => 'own logo.png', 'storage' => $storage]]);
    }

    private function picture(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(self::WIDTH, 20));

        return (string) ob_get_clean();
    }
}
