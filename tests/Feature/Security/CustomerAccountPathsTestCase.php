<?php

namespace Tests\Feature\Security;

use App\Events\CustomerRegistrationEvent;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\SellerMiddleware;
use App\Http\Middleware\SellerStaffAccessMiddleware;
use App\Models\Admin;
use App\Models\Seller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\BuildsRestCustomerAuthSchema;

/**
 * Base for the tests of the paths that open a customer's account (A2-06): the tables the app, the website and the panels read and write on
 * the way, with the two columns this programme adds to `users`, the request middleware that needs the installation's own database switched
 * off, and no way out to a mailbox.
 *
 * A path is a method that takes a phone number as somebody types it, so that one test can walk several of them. The three ways to open an
 * account for SOMEBODY ELSE stand here.
 */
abstract class CustomerAccountPathsTestCase extends ApiAddressTestCase
{
    use AddsTheCustomerColumns;
    use BuildsRestCustomerAuthSchema;

    protected const SELLER = 5;

    protected const TYPED_AT_THE_SCREEN = 'typed-at-the-screen';

    private const SELLERS_TOKEN = 'seller-five-bearer-token-0123456789abcdef';

    /** Every account is opened with an address of its own, so that only the number can be what refuses it. */
    private int $accountsAskedFor = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.mode' => 'dev']);
        Event::fake([CustomerRegistrationEvent::class]);
        $this->withoutMiddleware([
            ThrottleRequests::class, AdminMiddleware::class, SellerMiddleware::class, SellerStaffAccessMiddleware::class,
            ActivationCheckMiddleware::class, MaintenanceModeMiddleware::class, ModulePermissionMiddleware::class, Localization::class,
            DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class,
            RecordAnalytics::class,
        ]);
        $this->createTheTablesOfTheSignIns();
        $this->addTheCustomerColumns();
        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
    }

    private function createTheTablesOfTheSignIns(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('image')->nullable();
            $table->boolean('is_phone_verified')->default(false);
            $table->boolean('is_email_verified')->default(false);
            $table->string('login_medium')->nullable();
            $table->string('social_id')->nullable();
            $table->string('temporary_token')->nullable();
            $table->string('app_language')->default('en');
            $table->integer('referred_by')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
        });
        Schema::create('login_setups', static function (Blueprint $table): void {
            $table->id();
            $table->string('key')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('password_resets', static function (Blueprint $table): void {
            $table->id();
            $table->string('identity')->nullable();
            $table->string('token')->nullable();
            $table->string('user_type')->default('customer');
            $table->timestamps();
        });
        $this->letPassportWriteTokens();
    }

    protected function addInTheAdminPanel(string $phone): TestResponse
    {
        return $this->actingAs((new Admin())->forceFill(['id' => 1, 'name' => 'Master Admin']), 'admin')
            ->postJson(route('admin.customer.add'), $this->aCustomerTypedInByHand($phone));
    }

    protected function addInTheVendorPanel(string $phone): TestResponse
    {
        return $this->actingAs((new Seller())->forceFill(['id' => self::SELLER, 'f_name' => 'Vendor']), 'seller')
            ->postJson(route('vendor.customer.add'), $this->aCustomerTypedInByHand($phone));
    }

    protected function addInTheSellerApp(string $phone): TestResponse
    {
        if (!Schema::hasColumn('sellers', 'auth_token')) {
            Schema::table('sellers', static function (Blueprint $table): void {
                $table->text('auth_token')->nullable();
            });
            DB::table('sellers')->insert([
                'id' => self::SELLER, 'f_name' => 'Vendor', 'status' => 'approved', 'auth_token' => self::SELLERS_TOKEN,
            ]);
        }

        return $this->withHeader('Authorization', 'Bearer ' . self::SELLERS_TOKEN)
            ->postJson('/api/v3/seller/pos/customer-store', $this->aCustomerTypedInByHand($phone));
    }

    /** @return array<string, string> what these forms send, and a password beside it, which none of them asks for */
    protected function aCustomerTypedInByHand(string $phone): array
    {
        return [
            'f_name' => 'Huda', 'l_name' => 'Alqahtani', 'email' => $this->anotherAddress(), 'phone' => $phone, 'country' => 'Saudi Arabia',
            'city' => 'Jeddah', 'zip_code' => '21589', 'address' => 'Tahlia St 4', 'password' => self::TYPED_AT_THE_SCREEN,
        ];
    }

    protected function anotherAddress(): string
    {
        return 'huda' . (++$this->accountsAskedFor) . '@example.test';
    }
}
