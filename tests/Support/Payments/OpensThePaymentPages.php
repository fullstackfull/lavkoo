<?php

namespace Tests\Support\Payments;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\VerifyCsrfToken;
use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use ReflectionProperty;
use Tests\Support\RestoresLanguageFiles;

/** The real pages inside the real layout of the panel, for the shop of {@see BuildsThePaymentPanel}. A call to a provider fails the test. */
trait OpensThePaymentPages
{
    use BuildsThePaymentPanel;
    use RestoresLanguageFiles;

    protected function openTheShop(): void
    {
        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class,
            NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
            VerifyCsrfToken::class,
        ]);
        $this->buildThePaymentPanel();
        if (!Schema::hasTable('contacts')) {
            Schema::create('contacts', function ($table): void {
                $table->id();
                $table->boolean('seen')->default(false);
            });
        }
        if (!Schema::hasTable('business_pages')) {
            (require database_path('migrations/2025_03_08_201607_create_business_pages_table.php'))->up();
        }
        foreach (['company_name' => 'Nawa', 'company_fav_icon' => 'favicon.png', 'company_web_logo' => 'logo.png', 'company_mobile_logo' => 'logo.png', 'company_footer_logo' => 'logo.png'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        Cache::flush();

        // What the panel's chrome reads is shared only where the provider believes it answers a request.
        $this->app->instance('request', Request::create('/admin/payments/gateways'));
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
        $this->app->register(new AppServiceProvider($this->app), force: true);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** What the page itself says, without the frame around it. */
    protected function inside(string $html): string
    {
        $start = strpos($html, 'class="content container-fluid"');
        $this->assertNotFalse($start, 'the page has no content');

        return substr($html, $start, (strpos($html, '<footer', $start) ?: strlen($html)) - $start);
    }
}
