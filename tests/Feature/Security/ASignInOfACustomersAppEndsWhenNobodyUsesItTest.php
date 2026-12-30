<?php

namespace Tests\Feature\Security;

use App\Services\Identity\OwnedTokenGuard;
use App\Services\Identity\SignInOfAnApp;
use App\Services\Platform\Policy;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsRestCustomerAuthSchema;
use Tests\TestCase;

/** The app of a customer stays signed in while it is used and is signed out once nobody has used it for the days of the operating rule (SEC-19). */
final class ASignInOfACustomersAppEndsWhenNobodyUsesItTest extends TestCase
{
    use BuildsRestCustomerAuthSchema;

    private const MIGRATION = 'database/migrations/2027_03_31_130000_add_last_used_at_to_oauth_access_tokens_table.php';

    private const TOKENS = 'oauth_access_tokens';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRestCustomerAuthSchema();
        DB::table('users')->insert(['id' => 5, 'f_name' => 'Layla', 'email' => 'layla@example.test', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Route::middleware('auth:api')->get('/api/test/who-am-i', static fn (): array => ['id' => request()->user()->id]);
        $this->token = User::query()->findOrFail(5)->createToken('test')->accessToken;
    }

    public function test_whoever_uses_the_app_stays_signed_in_and_the_row_is_written_once_a_day(): void
    {
        $this->migrates();
        foreach ([80, 80, 80] as $days) {
            $this->travel($days)->days();
            $this->ask()->assertOk();
        }

        DB::enableQueryLog();
        $this->ask()->assertOk();
        $this->assertSame([], array_values(array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => str_starts_with($query, 'update'))));
    }

    public function test_an_app_nobody_has_used_for_the_days_of_the_rule_is_signed_out(): void
    {
        $this->migrates();
        $this->ask()->assertOk();
        $this->travel(app(Policy::class)->int(SignInOfAnApp::DAYS_UNUSED) + 1)->days();

        $this->ask()->assertUnauthorized();
        $this->ask()->assertUnauthorized();
    }

    /** One that was given after the migration and never used counts from the day it was given. */
    public function test_a_sign_in_that_was_never_used_counts_from_the_day_it_was_given(): void
    {
        $this->migrates();
        DB::table(self::TOKENS)->update([OwnedTokenGuard::USED_AT => null, 'created_at' => now()->subDays(91)]);

        $this->ask()->assertUnauthorized();
    }

    public function test_the_migration_signs_nobody_out_and_before_it_everything_is_as_it_was(): void
    {
        DB::table(self::TOKENS)->update(['created_at' => now()->subDays(300)]);
        $this->ask()->assertOk();

        $this->migrates();
        $this->migrates();
        $this->ask()->assertOk();

        (require base_path(self::MIGRATION))->down();
        $this->assertFalse(Schema::hasColumn(self::TOKENS, 'last_used_at'));
        $this->ask()->assertOk();
    }

    private function migrates(): void
    {
        (require base_path(self::MIGRATION))->up();
    }

    private function ask(): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => "Bearer $this->token"])->getJson('/api/test/who-am-i');
    }
}
