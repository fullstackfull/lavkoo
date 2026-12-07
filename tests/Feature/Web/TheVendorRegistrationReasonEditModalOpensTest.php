<?php

namespace Tests\Feature\Web;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The screen that edits one of the reasons a seller is shown for selling here opens, and its form posts somewhere that exists.
 *
 * `VendorRegistrationReasonController::getUpdateView()` renders the edit modal into JSON for the panel to drop into the page, and the
 * modal's form named `admin.business-settings.vendor-registration-reason.update` -- a route this application has never registered. The
 * reasons live under pages-and-media, so the registered name is `admin.pages-and-media.vendor-registration-reason.update`. Rendering a
 * `route()` of a name that is not registered throws `RouteNotFoundException`, so the request that asks for the modal answered 500 and
 * the modal never opened: nobody could edit a reason at all, from the day the screen was written.
 *
 * The form keeps using the GET's name on purpose. The POST at that URI is registered without a name of its own (it inherits the group's
 * `as`, which is why the route table holds a name ending in a bare dot), and naming it now would change the route surface for no gain:
 * the two share the URI, so the form's method decides which one answers, and `update()` reads the id from the query either way.
 *
 * Driven over HTTP as the master administrator, with the module permission left out as the other panel tests of this platform leave it
 * out. The last case is the general one, and it is the half that keeps this closed: every route name the panel's own Blade files write
 * for this screen is a name the router knows.
 */
class TheVendorRegistrationReasonEditModalOpensTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    private const MASTER = 1;

    private const REASON = 4;

    private const MODAL = 'resources/views/admin-views/business-settings/vendor-registration-setting/partial/update-reason-modal.blade.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();

        Schema::create('vendor_registration_reasons', static function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->tinyInteger('priority')->default(1);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });
        DB::table('vendor_registration_reasons')->insert([
            'id' => self::REASON,
            'title' => 'Reach six markets from one shop',
            'description' => 'One catalogue, six storefronts.',
            'priority' => 2,
            'status' => 1,
        ]);

        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('vendor_registration_reasons');
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_edit_modal_of_a_reason_is_rendered_and_carries_the_reasons_own_values(): void
    {
        $response = $this->asTheMasterAdministrator()
            ->getJson(route('admin.pages-and-media.vendor-registration-reason.update', ['id' => self::REASON]))
            ->assertOk();

        $modal = (string) $response->json('view');

        $this->assertStringContainsString('Reach six markets from one shop', $modal, 'the modal is the reason the administrator asked to edit');
        $this->assertStringContainsString('One catalogue, six storefronts.', $modal);
    }

    public function test_the_modals_form_posts_to_the_route_that_updates_the_reason(): void
    {
        $response = $this->asTheMasterAdministrator()
            ->getJson(route('admin.pages-and-media.vendor-registration-reason.update', ['id' => self::REASON]))
            ->assertOk();

        $this->assertStringContainsString(
            'action="' . route('admin.pages-and-media.vendor-registration-reason.update', ['id' => self::REASON]) . '"',
            (string) $response->json('view'),
            'the form posts to the URI the update route answers',
        );
    }

    /** And the update itself goes through that address, so the form the modal carries is an address that writes. */
    public function test_the_reason_is_updated_through_the_address_the_modal_posts_to(): void
    {
        $this->asTheMasterAdministrator()
            ->post(route('admin.pages-and-media.vendor-registration-reason.update', ['id' => self::REASON]), [
                'title' => 'Sell in six markets from one shop',
                'description' => 'One catalogue, six storefronts, one payout.',
                'priority' => 3,
                'status' => 1,
            ])
            ->assertRedirect();

        $this->assertSame(
            ['Sell in six markets from one shop', 'One catalogue, six storefronts, one payout.'],
            [
                DB::table('vendor_registration_reasons')->where('id', self::REASON)->value('title'),
                DB::table('vendor_registration_reasons')->where('id', self::REASON)->value('description'),
            ],
            'the address the modal posts to is the one that writes the reason',
        );
    }

    /**
     * Every route name the modal writes is one the router knows. This is the case that reddens if somebody writes a name for this screen
     * that does not exist, which is how the defect above shipped: the modal is rendered through JSON, so no page of the panel turned red
     * and no test looked.
     */
    public function test_every_route_name_the_modal_writes_is_registered(): void
    {
        preg_match_all('/(?<![:>$\w])route\(\s*[\'"]([a-zA-Z0-9_.\-]+)[\'"]/', (string) file_get_contents(base_path(self::MODAL)), $matches);

        $this->assertNotSame([], $matches[1], 'the modal writes no route name at all: this case is reading the wrong file');

        foreach ($matches[1] as $name) {
            $this->assertTrue(Route::has($name), "the modal writes route('{$name}'), which this application does not register");
        }
    }

    private function asTheMasterAdministrator(): static
    {
        return $this->actingAs(Admin::findOrFail(self::MASTER), 'admin');
    }
}
