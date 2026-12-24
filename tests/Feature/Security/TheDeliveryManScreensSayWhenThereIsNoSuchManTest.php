<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Admin\Deliveryman\DeliveryManController as AdminDeliveryManController;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManController as VendorDeliveryManController;
use App\Http\Requests\Admin\DeliveryManUpdateRequest;
use App\Models\Seller;
use App\Services\DeliveryManService;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The five delivery-man screens of the two panels answer an id they have no man for, instead of a 500 or another owner's row.
 *
 * `Admin/Deliveryman/DeliveryManController` reached a man by the id in the request and acted on whatever the lookup answered:
 *
 *   - `updateStatus()` handed the raw id to `DeliveryManRepository::update()`, which is `->find($id)->update(...)`, so an id no row
 *     matches was a fatal on null; and the read carried no clause at all, so a SELLER's man was flipped from the operator's screen.
 *   - `getUpdateView()` handed the row to `admin-views.delivery-man.edit` whatever it was, and that view reads `$deliveryMan['id']` on
 *     its first line to build the form's action: a stale link was a 500 on a GET. Its clause was also absent where `update()`'s is
 *     `['id' => $id, 'seller_id' => 0]`, so the form could open a seller's man and then refuse to save it.
 *   - `update()` DID read with that clause and then acted as if it had answered: `$deliveryMan['id']` and `$deliveryMan['image']`
 *     are both read on null.
 *   - `delete()` read with no clause and passed the answer to `DeliveryManService::deleteImages(object $deliveryMan)`, whose
 *     parameter is not nullable: an id no row matches was a TypeError raised in the line BEFORE the delete, and an id belonging to a
 *     seller deleted that seller's man and their uploaded identity images from the platform operator's screen.
 *
 * And `Vendor/DeliveryMan/DeliveryManController::getUpdateView()` has declared `RedirectResponse|View` since it was written without
 * ever returning a redirect: another seller's id reached `vendor-views.delivery-man.update-view`, which reads `$deliveryMan['id']`
 * the same way, where `update()`, `updateStatus()` and `delete()` beside it all refuse.
 *
 * None of the admin holes is reachable by clicking -- `index()` lists `['seller_id' => 0]` and `admin-views.delivery-man.list` is the
 * only caller of the delete and the toggle -- so the clause added here takes away nothing an operator can reach, and a crafted
 * request reaches all of it. The family is 8cb4c881 ("Answer an order or a product that is not there, in the fifteen admin actions
 * that did not"), card #160 and 49fb9186 (the shipping-method edit view), none of which reached this controller.
 *
 * `delivery_man_not_found` is the key the vendor's twin already answers, and it resolves in all seven locales, so no new word enters
 * the application. `DeliveryManService::deleteImages()` keeps its non-nullable parameter on purpose: a null man is the caller's
 * mistake, and that type is what caught it.
 */
class TheDeliveryManScreensSayWhenThereIsNoSuchManTest extends TestCase
{
    use RestoresLanguageFiles;

    private const SELLER = 5;

    private const ANOTHER_SELLER = 6;

    private const IN_HOUSE_MAN = 1;

    private const SELLERS_MAN = 2;

    private const ANOTHER_SELLERS_MAN = 3;

    private const NO_SUCH_MAN = 99;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildBusinessSettingsUnlessTheyAreThere();
        $this->buildDeliveryMen();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('delivery_men');
        if ($this->madeBusinessSettings) {
            Schema::dropIfExists('business_settings');
        }
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** Whether this class is the one that created `business_settings`, which `translate()` reads to find the active locale. */
    private bool $madeBusinessSettings = false;

    /** @return array<string, array{int}> the two ids the admin screens must refuse: one no row matches, and one a seller owns */
    public static function idsTheAdminScreenHasNoManFor(): array
    {
        return [
            'an id no row matches' => [self::NO_SUCH_MAN],
            'a sellers man' => [self::SELLERS_MAN],
        ];
    }

    // ---- the status toggle ----

    #[DataProvider('idsTheAdminScreenHasNoManFor')]
    public function test_the_status_toggle_refuses_an_id_this_screen_has_no_man_for(int $id): void
    {
        $before = $this->isActive($id);

        $response = $this->asTheOperator()->updateStatus(Request::create('/', 'POST', ['id' => $id, 'status' => 0]));

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(404, $response->getStatusCode(), 'the toggle answered a man this screen has no row for');
        $this->assertSame(translate('delivery_man_not_found'), $response->getData(true)['message'] ?? null);
        $this->assertSame($before, $this->isActive($id), 'the row was written anyway');
    }

    public function test_the_status_toggle_still_turns_an_in_house_man_off(): void
    {
        $response = $this->asTheOperator()->updateStatus(Request::create('/', 'POST', ['id' => self::IN_HOUSE_MAN, 'status' => 0]));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(0, $this->isActive(self::IN_HOUSE_MAN));
    }

    // ---- the edit form ----

    #[DataProvider('idsTheAdminScreenHasNoManFor')]
    public function test_the_edit_form_refuses_an_id_this_screen_has_no_man_for(int $id): void
    {
        $response = $this->asTheOperator()->getUpdateView($id);

        $this->assertInstanceOf(RedirectResponse::class, $response, 'the view was rendered for a man this screen has no row for, which is the 500');
        $this->assertSame(route('admin.delivery-man.list'), $response->getTargetUrl());
        $this->assertNotSame([], $this->flashedMessages(), 'the operator was sent away with nothing to say why');
    }

    public function test_the_edit_form_still_opens_an_in_house_man_with_its_own_row(): void
    {
        $response = $this->asTheOperator()->getUpdateView(self::IN_HOUSE_MAN);

        $this->assertInstanceOf(ViewContract::class, $response);
        $this->assertSame(self::IN_HOUSE_MAN, (int) $response->getData()['deliveryMan']['id']);
    }

    // ---- the update ----

    public function test_the_update_refuses_an_id_this_screen_has_no_man_for(): void
    {
        $response = $this->asTheOperator()->update($this->anUpdateRequest(), self::NO_SUCH_MAN, app(DeliveryManService::class));

        $this->assertSame(404, $response->getStatusCode(), 'the update read null and carried on, which is the 500 on $deliveryMan[\'id\']');
        $this->assertSame(translate('delivery_man_not_found'), $response->getData(true)['errors'] ?? null);
    }

    public function test_the_update_refuses_a_sellers_man_rather_than_reading_null(): void
    {
        $response = $this->asTheOperator()->update($this->anUpdateRequest(), self::SELLERS_MAN, app(DeliveryManService::class));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('Seller', $this->firstName(self::SELLERS_MAN), 'a sellers man was rewritten from the operators screen');
    }

    // ---- the delete ----

    #[DataProvider('idsTheAdminScreenHasNoManFor')]
    public function test_the_delete_refuses_an_id_this_screen_has_no_man_for(int $id): void
    {
        $before = DB::table('delivery_men')->count();

        $response = $this->asTheOperator()->delete(Request::create('/', 'DELETE', ['id' => $id]), app(DeliveryManService::class));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame($before, DB::table('delivery_men')->count(), 'a row was removed that this screen has no man for');
        $this->assertNotSame([], $this->flashedMessages(), 'the operator was sent back with nothing to say why');
    }

    public function test_the_delete_still_removes_an_in_house_man(): void
    {
        $this->asTheOperator()->delete(Request::create('/', 'DELETE', ['id' => self::IN_HOUSE_MAN]), app(DeliveryManService::class));

        $this->assertNull(DB::table('delivery_men')->where('id', self::IN_HOUSE_MAN)->first());
    }

    // ---- the vendor panel's edit form ----

    public function test_the_vendor_edit_form_refuses_another_sellers_man(): void
    {
        $response = $this->asTheSeller()->getUpdateView(self::ANOTHER_SELLERS_MAN);

        $this->assertInstanceOf(RedirectResponse::class, $response, 'another sellers man reached the view, which is the 500');
        $this->assertSame(route('vendor.delivery-man.list'), $response->getTargetUrl());
        $this->assertNotSame([], $this->flashedMessages());
    }

    public function test_the_vendor_edit_form_still_opens_the_sellers_own_man(): void
    {
        $response = $this->asTheSeller()->getUpdateView(self::SELLERS_MAN);

        $this->assertInstanceOf(ViewContract::class, $response);
        $this->assertSame(self::SELLERS_MAN, (int) $response->getData()['deliveryMan']['id']);
    }

    // ---- the service's parameter stays non-nullable ----

    public function test_the_image_remover_still_refuses_a_man_that_is_not_there(): void
    {
        $parameter = (new \ReflectionMethod(DeliveryManService::class, 'deleteImages'))->getParameters()[0];

        $this->assertFalse(
            $parameter->allowsNull(),
            'deleteImages() was widened to take null: the type is what caught the delete of a man that is not there, and the refusal belongs in the caller',
        );
    }

    // ---- the world ----

    /**
     * The controllers are called directly, which is what makes a staff world unnecessary: `$this->middleware(...)` in the admin
     * controller's constructor is applied by the router, not by `app()`, and none of the four methods under test reads `auth()`.
     */
    private function asTheOperator(): AdminDeliveryManController
    {
        return app(AdminDeliveryManController::class);
    }

    /** The vendor panel's `getUpdateView()` reads `auth('seller')->id()`, and that is the only thing it needs of the seller. */
    private function asTheSeller(): VendorDeliveryManController
    {
        $seller = new Seller();
        $seller->id = self::SELLER;
        $this->actingAs($seller, 'seller');

        return app(VendorDeliveryManController::class);
    }

    private function anUpdateRequest(): DeliveryManUpdateRequest
    {
        $request = DeliveryManUpdateRequest::create('/', 'POST', [
            'f_name' => 'Rewritten',
            'l_name' => 'Rewritten',
            'email' => 'rewritten@example.test',
            'phone' => '0551112222',
            'country_code' => '+966',
        ]);
        $request->setContainer(app());

        return $request;
    }

    private function isActive(int $id): ?int
    {
        $row = DB::table('delivery_men')->where('id', $id)->first();

        return $row ? (int) $row->is_active : null;
    }

    private function firstName(int $id): ?string
    {
        $row = DB::table('delivery_men')->where('id', $id)->first();

        return $row?->f_name;
    }

    /** @return array<int, string> */
    private function flashedMessages(): array
    {
        return array_column(session('laravel-toaster-magic::messages') ?? [], 'message');
    }

    /**
     * `translate()` asks `getWebConfig()` for the active locale, which reads `business_settings`. That table has no create migration,
     * so a class that dropped one it did not make would take it from every class after it in the same process.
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

    /**
     * Production's own shape, from `2021_11_25_043109_create_delivery_men_table.php` and the six ALTERs after it. `phone` and
     * `password` are the two columns with no default, so every row here states them; the unique index on `phone` was dropped by
     * `2022_10_31_150604_add_address_phone_country_code_column_to_delivery_men_table.php`. There are no soft deletes on this table:
     * `App\Models\DeliveryMan` does not use the trait, and `delete()` is a hard delete.
     */
    private function buildDeliveryMen(): void
    {
        Schema::dropIfExists('delivery_men');
        Schema::create('delivery_men', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->bigInteger('seller_id')->nullable();
            $table->string('f_name', 100)->nullable();
            $table->string('l_name', 100)->nullable();
            $table->text('address')->nullable();
            $table->string('country_code', 20)->nullable();
            $table->string('phone', 20);
            $table->string('full_phone', 50)->nullable();
            $table->string('email', 100)->nullable();
            $table->string('identity_number', 30)->nullable();
            $table->string('identity_type', 50)->nullable();
            $table->string('identity_image')->nullable();
            $table->string('image', 100)->nullable();
            $table->string('password', 100);
            $table->string('auth_token')->default('');
            $table->string('fcm_token')->nullable();
            $table->string('app_language')->default('en');
            $table->boolean('is_active')->default(1);
            $table->tinyInteger('is_online')->default(1);
            $table->timestamps();
        });

        $this->insertMan(id: self::IN_HOUSE_MAN, sellerId: 0, firstName: 'In-house');
        $this->insertMan(id: self::SELLERS_MAN, sellerId: self::SELLER, firstName: 'Seller');
        $this->insertMan(id: self::ANOTHER_SELLERS_MAN, sellerId: self::ANOTHER_SELLER, firstName: 'Another seller');
    }

    private function insertMan(int $id, int $sellerId, string $firstName): void
    {
        DB::table('delivery_men')->insert([
            'id' => $id,
            'seller_id' => $sellerId,
            'f_name' => $firstName,
            'l_name' => 'Rider',
            'address' => 'Riyadh',
            'country_code' => '+966',
            'phone' => '05500000' . $id,
            'full_phone' => '+96605500000' . $id,
            'email' => 'rider' . $id . '@example.test',
            'identity_number' => '100000' . $id,
            'identity_type' => 'nid',
            'identity_image' => json_encode([]),
            'image' => null,
            'password' => 'x',
            'auth_token' => 'token-' . $id,
            'fcm_token' => null,
            'app_language' => 'en',
            'is_active' => 1,
            'is_online' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
