<?php

namespace Tests\Feature\Shipping;

use App\Http\Controllers\Admin\Shipping\ShippingMethodController;
use App\Services\Storefront\StorefrontShippingMethods;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * An operator who follows a stale link to a shipping method is told there is no such method, instead of reading a 500.
 *
 * `Admin/Shipping/ShippingMethodController::getUpdateView` handed whatever the lookup answered to
 * `admin-views.shipping-method.update-view`, null included, and that view reads `$method['id']` to build the form's action. So an id no row
 * matches was a 500 on a GET -- a stale bookmark, a link in an old e-mail, a typed address. The vendor panel's twin has always refused and
 * redirected. The family is 8cb4c881 ("Answer an order or a product that is not there, in the fifteen admin actions that did not") and card
 * #160, neither of which reached this screen.
 *
 * `ScopeShippingToStaffCountries` does NOT stand in the way, which is the measurement that made this reachable rather than theoretical: its
 * `handle()` returns `$next($request)` the moment `StaffCountryScope::bind()` answers null, so an operator who is not restricted to a set of
 * countries -- the ordinary case, and every case before this programme's slice 6 -- reaches the controller with any id at all.
 *
 * The id 1 was ALSO refused here, with `back()` and no message, which looked like a protected platform default and was not one. `update()`,
 * `updateStatus()` and `delete()` of the same controller take any id, 1 included, and `admin-views.shipping-method.index` renders the edit
 * link for every row it lists -- so the branch stopped an operator SEEING a row they may already rewrite and delete, and stopped them
 * without a word. `shipping_methods` has no create migration in this repository (the table comes from the installed database), so what row 1
 * holds cannot be established here; what CAN be established is that the read was narrower than the three writes beside it, and that is what
 * these tests hold.
 */
class TheMethodEditScreenSaysWhenThereIsNoSuchMethodTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    /** The admin the staff world seeds with the role whose `module_access` is null, which is every module: an unrestricted operator. */
    private const OPERATOR = 1;

    private const FIRST_METHOD = 1;

    private const ANOTHER_METHOD = 7;

    private const NO_SUCH_METHOD = 99;

    /** Whether this class is the one that created `business_settings`, which `translate()` reads to find the active locale. */
    private bool $madeBusinessSettings = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffAdminTables();
        $this->buildBusinessSettingsUnlessTheyAreThere();
        $this->buildShippingMethods();
    }

    protected function tearDown(): void
    {
        // `shipping_methods` has no create migration, so being absent is its migrated state: a class that left it behind would hand a
        // half-built table to everything that runs after it on the in-memory database.
        Schema::dropIfExists('shipping_methods');
        if ($this->madeBusinessSettings) {
            Schema::dropIfExists('business_settings');
        }
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_an_id_that_names_no_method_is_refused_and_never_reaches_the_view(): void
    {
        $response = $this->asTheOperator()->getUpdateView(self::NO_SUCH_METHOD);

        $this->assertInstanceOf(RedirectResponse::class, $response, 'the view was rendered for a method that is not there, which is the 500');
        $this->assertSame(route('admin.business-settings.shipping-method.index'), $response->getTargetUrl());
    }

    public function test_the_refusal_says_something_the_reader_can_read(): void
    {
        $this->asTheOperator()->getUpdateView(self::NO_SUCH_METHOD);

        $flashed = array_column(session('laravel-toaster-magic::messages') ?? [], 'message');

        $this->assertNotSame([], $flashed, 'an operator was redirected with nothing to say why, which is the silence the id 1 branch had');
        $this->assertSame([translate('shipping_method_is_unavailable')], $flashed);
    }

    /**
     * @param int $id
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('methodsThatExist')]
    public function test_a_method_that_is_there_is_opened_with_its_own_row(int $id): void
    {
        $response = $this->asTheOperator()->getUpdateView($id);

        $this->assertInstanceOf(ViewContract::class, $response, "method {$id} can no longer be opened");
        $this->assertNotNull($response->getData()['method'] ?? null, "method {$id} reached the view as null");
        $this->assertSame($id, (int) $response->getData()['method']['id']);
    }

    /** @return array<string, array{0: int}> */
    public static function methodsThatExist(): array
    {
        return [
            // The id the removed branch refused: it is a row like any other to the three writes beside this read.
            'the first method' => [self::FIRST_METHOD],
            'a later method' => [self::ANOTHER_METHOD],
        ];
    }

    /** An unticked switch is not sent by the browser: what is kept then is "off", and not nothing. */
    public function test_a_method_that_is_switched_off_is_kept_as_off(): void
    {
        $status = fn (): mixed => DB::table('shipping_methods')->where('id', self::ANOTHER_METHOD)->value('status');
        $this->asTheOperator()->updateStatus(Request::create(uri: '/', method: 'POST', parameters: ['id' => self::ANOTHER_METHOD]));

        $this->assertNotNull($status());
        $this->assertSame(0, (int) $status());

        $this->asTheOperator()->updateStatus(Request::create(uri: '/', method: 'POST', parameters: ['id' => self::ANOTHER_METHOD, 'status' => 1]));
        $this->assertSame(1, (int) $status());
    }

    private function asTheOperator(): ShippingMethodController
    {
        $this->signInAsStaff(self::OPERATOR);

        return app(ShippingMethodController::class);
    }

    /**
     * `translate()` asks `getWebConfig()` for the active locale, which reads `business_settings`. That table has no create migration
     * either, so a class that dropped one it did not make would take it from every class after it in the same process.
     */
    private function buildBusinessSettingsUnlessTheyAreThere(): void
    {
        if (Schema::hasTable('business_settings')) {
            return;
        }

        $this->madeBusinessSettings = true;
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    private function buildShippingMethods(): void
    {
        Schema::dropIfExists('shipping_methods');
        Schema::create('shipping_methods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('creator_type')->default('admin');
            $table->string('title')->nullable();
            // Production's own shape: `2026_05_07_000001_update_all_decimal_columns_to_40_20.php:91` is DECIMAL(40,20) NOT NULL DEFAULT 0.
            $table->decimal('cost', 40, 20)->default(0);
            $table->integer('duration')->nullable();
            $table->boolean('status')->default(1);
            $table->char(StorefrontShippingMethods::COLUMN, 2)->nullable();
            $table->timestamps();
        });

        foreach ([self::FIRST_METHOD, self::ANOTHER_METHOD] as $id) {
            DB::table('shipping_methods')->insert([
                'id' => $id,
                'creator_id' => 0,
                'creator_type' => 'admin',
                'title' => 'Method ' . $id,
                'cost' => 15,
                'duration' => 3,
                'status' => 1,
                StorefrontShippingMethods::COLUMN => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
