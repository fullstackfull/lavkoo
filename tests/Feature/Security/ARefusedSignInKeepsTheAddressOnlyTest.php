<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** Whoever mistypes a password at a door of the shop's panel writes the password again and not the address, and the password is never handed back. */
class ARefusedSignInKeepsTheAddressOnlyTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        foreach (['sellers', 'seller_staff'] as $people) {
            Schema::dropIfExists($people);
            Schema::create($people, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('seller_id')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->string('status')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }
        DB::table('sellers')->insert(['id' => 1, 'email' => 'known@shop.test', 'password' => Hash::make('Right1!password'), 'status' => 'approved']);
        DB::table('seller_staff')->insert(['seller_id' => 1, 'email' => 'known@shop.test', 'password' => Hash::make('Right1!password'), 'status' => 'active']);

        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return iterable<string, array{string, string}> */
    public static function doors(): iterable
    {
        foreach (['the owner' => '/vendor/auth/login', 'the staff' => '/vendor/staff-auth/login'] as $who => $door) {
            yield "$who, a wrong password" => [$door, 'known@shop.test'];
            yield "$who, an address nobody has" => [$door, 'nobody@shop.test'];
        }
    }

    #[DataProvider('doors')]
    public function test_the_address_stays_and_the_password_does_not(string $door, string $email): void
    {
        $answer = $this->from($door)->post($door, ['email' => $email, 'password' => 'Wrong1!password']);

        $answer->assertRedirect($door);
        $this->assertSame(['email' => $email], session()->getOldInput());
        $this->assertGuest('seller');
    }
}
