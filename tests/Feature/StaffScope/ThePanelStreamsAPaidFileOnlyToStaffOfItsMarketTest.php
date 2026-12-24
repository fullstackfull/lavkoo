<?php

namespace Tests\Feature\StaffScope;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\DigitalProductFileService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\BuildsStaffOrderWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The two addresses of the panel that stream a paid file, walked by an employee of each of the six markets in turn (M2-V5): the file of their own market is
 * streamed, and one of any other market answers as an id that does not exist. The buyer's and the shop's doors are in `Security\TheFilesOfEveryMarketTest`.
 */
class ThePanelStreamsAPaidFileOnlyToStaffOfItsMarketTest extends TestCase
{
    use BuildsStaffOrderWorld;
    use RestoresLanguageFiles;

    private const MARKETS = ['SA', 'AE', 'QA', 'KW', 'BH', 'OM'];

    private const EMPLOYEE = 170;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        Storage::fake('digital_private');
        config(['filesystems.digital_files_private' => true]);
        $this->buildStaffOrderTables();
        Schema::table('products', static fn (Blueprint $table) => $table->string('digital_file_ready')->nullable());
        $this->insertStaffEmployee(id: self::EMPLOYEE, modules: ['orders', 'catalog']);

        foreach (self::MARKETS as $n => $market) {
            $name = strtolower($market) . '-guide.pdf';
            $file = ['product_type' => 'digital', 'digital_product_type' => 'ready_product', 'digital_file_ready' => $name];
            $this->insertStaffProduct(id: $n + 1, country: $market, extra: $file);
            $this->insertStaffOrder(id: 101 + $n, products: [$n + 1], extra: ['payment_status' => 'paid']);
            DB::table('order_details')->where('order_id', 101 + $n)->update(['product_details' => json_encode($file)]);
            Storage::disk('digital_private')->put(DigitalProductFileService::FOLDER . '/' . $name, "the file of {$market}");
        }
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return iterable<string, array{0: string}> */
    public static function markets(): iterable
    {
        foreach (self::MARKETS as $market) {
            yield $market => [$market];
        }
    }

    #[DataProvider('markets')]
    public function test_an_employee_of_one_market_is_streamed_the_files_of_that_market_only(string $market): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::EMPLOYEE, countries: [$market]);
        $this->signInAsStaff(adminId: self::EMPLOYEE);

        foreach (self::MARKETS as $n => $other) {
            foreach (['/admin/orders/digital-file/' . $this->staffOrderLineIds(101 + $n)[0], '/admin/products/digital-file/' . ($n + 1)] as $address) {
                $answer = $this->get($address);
                $other === $market ? $this->assertIsTheFileOf($market, $answer) : $this->assertNotInstanceOf(BinaryFileResponse::class, $answer->assertNotFound()->baseResponse);
            }
        }
    }

    private function assertIsTheFileOf(string $market, TestResponse $answer): void
    {
        $answer->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $answer->baseResponse);
        $this->assertSame("the file of {$market}", file_get_contents($answer->baseResponse->getFile()->getPathname()));
    }
}
