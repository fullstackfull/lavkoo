<?php

namespace Tests\Feature\Retention;

use App\Services\Privacy\ForgottenGuests;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The network address of a visitor without an account goes after 30 days, and the visitor himself only when the owner says so and he has nothing. */
class AVisitorWithoutAnAccountIsForgottenTest extends TestCase
{
    use SetsAnOperatingRule;

    private const TABLES = ['guest_users', 'carts', 'orders', 'shipping_addresses', 'abandoned_cart_reminders'];

    protected function setUp(): void
    {
        parent::setUp();

        array_map(Schema::dropIfExists(...), self::TABLES);
        Schema::create('guest_users', static function (Blueprint $table): void {
            $table->id();
            $table->string('ip_address')->nullable();
            $table->string('fcm_token')->nullable();
            $table->timestamps();
        });
        foreach (array_slice(self::TABLES, 1) as $held) {
            Schema::create($held, static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->boolean('is_guest')->default(false);
            });
        }

        $guest = static fn (int $id, int $days, ?string $token = null): array => ['id' => $id, 'ip_address' => '198.51.100.7', 'fcm_token' => $token, 'created_at' => now()->subDays($days), 'updated_at' => now()->subDays($days)];
        DB::table('guest_users')->insert([$guest(1, 400), $guest(2, 400), $guest(3, 400), $guest(4, 400), $guest(5, 400), $guest(6, 400, 'a-phone'), $guest(7, 40), $guest(8, 29)]);
        foreach (array_slice(self::TABLES, 1) as $index => $held) {
            DB::table($held)->insert([['customer_id' => $index + 2, 'is_guest' => 1], ['customer_id' => 1, 'is_guest' => 0]]);
        }
    }

    protected function tearDown(): void
    {
        array_map(Schema::dropIfExists(...), self::TABLES);

        parent::tearDown();
    }

    public function test_the_address_goes_after_thirty_days_and_the_visitor_stays(): void
    {
        $this->artisan('gcc:guests:forget --dry-run')->expectsOutputToContain('7 network address(es) would be taken off')->assertSuccessful()->run();
        $this->assertSame(8, DB::table('guest_users')->whereNotNull('ip_address')->count());
        $touched = DB::table('guest_users')->pluck('updated_at', 'id')->all();

        $this->artisan('gcc:guests:forget')->expectsOutputToContain('No visitor is taken away')->assertSuccessful()->run();

        $this->assertSame([8], DB::table('guest_users')->whereNotNull('ip_address')->pluck('id')->all());
        $this->assertSame($touched, DB::table('guest_users')->pluck('updated_at', 'id')->all());
        $this->artisan('gcc:guests:forget')->expectsOutputToContain('0 network address(es) taken off')->assertSuccessful();
    }

    public function test_a_visitor_with_nothing_goes_once_the_owner_names_the_days(): void
    {
        $this->operatingRule(key: ForgottenGuests::GUEST_DAYS, value: 365);

        $this->artisan('gcc:guests:forget --dry-run')->expectsOutputToContain('1 visitor(s) with nothing would be taken away')->assertSuccessful()->run();
        $this->artisan('gcc:guests:forget')->assertSuccessful()->run();

        $this->assertSame([2, 3, 4, 5, 6, 7, 8], DB::table('guest_users')->orderBy('id')->pluck('id')->all(), 'a customer of the same number keeps no visitor, and what a visitor has does');
    }
}
