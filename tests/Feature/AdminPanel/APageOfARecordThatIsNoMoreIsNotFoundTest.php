<?php

namespace Tests\Feature\AdminPanel;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * DEF-PORT-62: a kept link, or a list that stood open in another tab, may ask for a record that was deleted since. The panel answers that it is not there; these pages
 * read the missing record on and broke.
 */
class APageOfARecordThatIsNoMoreIsNotFoundTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const NO_SUCH_RECORD = 987654;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->runStaffScopeMigration();
        $this->primeTaxSystemCache();
        $this->buildTheOtherTablesTheseRecordsStandIn();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function buildTheOtherTablesTheseRecordsStandIn(): void
    {
        foreach (['attributes' => 'name', 'users' => 'email'] as $table => $column) {
            if (!Schema::hasTable($table)) {
                Schema::create($table, static function (Blueprint $made) use ($column): void {
                    $made->id();
                    $made->string($column)->nullable();
                    $made->timestamps();
                });
            }
        }
    }

    #[DataProvider('pages')]
    public function test_the_page_says_the_record_is_not_there(string $address): void
    {
        $this->signInAsStaff(adminId: 1)->get($address)->assertNotFound();
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        $number = self::NO_SUCH_RECORD;

        return [
            'a banner' => ["/admin/banner/update/{$number}"],
            'a flash deal' => ["/admin/deal/update/{$number}"],
            'the products of a flash deal' => ["/admin/deal/add-product/{$number}"],
            'a deal of the day' => ["/admin/deal/day-update/{$number}"],
            'a featured deal' => ["/admin/deal/feature-update/{$number}"],
            'the words of an attribute' => ["/admin/attribute/get-translation-data/{$number}"],
            'the sheet of the orders of a customer' => ["/admin/customer/order-list-export/{$number}"],
            'the sheet of the orders of a shop' => ["/admin/vendors/order-list-export/{$number}"],
            'the letters to somebody nobody writes to' => ['/admin/system-setup/email-templates/somebody/registration'],
        ];
    }

    #[DataProvider('services')]
    public function test_a_service_the_shop_signs_nobody_in_with_is_not_found(string $service): void
    {
        $this->get("/customer/auth/login/{$service}")->assertNotFound();
    }

    /** @return array<string, array{string}> */
    public static function services(): array
    {
        return ['one that is not known' => ['987654'], 'one that only the app signs in with' => ['apple']];
    }
}
