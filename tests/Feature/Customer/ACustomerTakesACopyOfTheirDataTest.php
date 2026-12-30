<?php

namespace Tests\Feature\Customer;

use App\Http\Middleware\VerifyCsrfToken;
use App\Jobs\WriteACopyOfACustomersData;
use App\Services\Privacy\CopyOfACustomersData;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PublicAnswers\Mark;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** A customer asks for a copy of their own data, in the app or on the page of their account, and is given theirs and nobody else's. */
class ACustomerTakesACopyOfTheirDataTest extends TestCase
{
    use OpensTheWholeShop;

    private const APP = '/api/v1/customer/data-copy';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_app_asks_is_told_when_it_is_ready_and_takes_it(): void
    {
        $this->signInAsTheGuardsDo();
        $this->getJson(self::APP)->assertOk()->assertExactJson(['state' => 'none', 'ready_at' => null, 'expires_at' => null]);
        $this->getJson(self::APP . '/download')->assertNotFound();

        $this->postJson(self::APP)->assertAccepted()->assertJsonPath('state', 'ready');

        $copy = $this->get(self::APP . '/download')->assertOk()->assertDownload('my-data.json')->streamedContent();
        $this->assertSame(WholeShop::CUSTOMER_ID, json_decode($copy, true)['account']['id']);
        $this->assertSame([WholeShop::CUSTOMERS_ORDER], array_column(json_decode($copy, true)['orders'], 'id'));
    }

    public function test_it_holds_nothing_of_another_customer_and_no_key_of_the_account(): void
    {
        $copy = json_encode(app(CopyOfACustomersData::class)->of($this->signIn()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $notTheirs = array_filter($this->shop->marks->in($copy), static fn (Mark $mark): bool => $mark->owner !== WholeShop::CUSTOMER);
        $this->assertSame([], array_values(array_diff(array_map(static fn (Mark $mark): string => "{$mark->owner}: {$mark->column}", $notTheirs), ['shop: shops.name', 'shop: products.name'])));
        foreach (DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->first(['password', 'remember_token', 'temporary_token', 'cm_firebase_token', 'payment_card_fawry_token']) as $column => $secret) {
            $this->assertNotEmpty($secret, $column);
            $this->assertStringNotContainsString((string) $secret, $copy, $column);
        }
    }

    public function test_what_was_written_under_an_address_is_given_only_to_who_proved_the_address(): void
    {
        $customer = $this->signIn();
        DB::table('contacts')->update(['email' => $customer->email]);

        $this->assertArrayHasKey('contacts', app(CopyOfACustomersData::class)->of($customer));
        $this->assertArrayNotHasKey('contacts', app(CopyOfACustomersData::class)->of($customer->forceFill(['is_email_verified' => 0])));
    }

    public function test_it_is_written_in_the_background_and_once_a_day(): void
    {
        Queue::fake();
        $this->signIn();

        $this->postJson(self::APP)->assertAccepted()->assertJsonPath('state', 'preparing');
        $this->postJson(self::APP)->assertAccepted();
        Queue::assertPushed(WriteACopyOfACustomersData::class, 1);

        app(CopyOfACustomersData::class)->write(customerId: WholeShop::CUSTOMER_ID);
        $this->postJson(self::APP)->assertAccepted()->assertJsonPath('state', 'ready');
        Queue::assertPushed(WriteACopyOfACustomersData::class, 1);

        $this->travel(25)->hours();
        $this->postJson(self::APP)->assertAccepted();
        Queue::assertPushed(WriteACopyOfACustomersData::class, 2);
    }

    public function test_it_lies_enciphered_where_no_address_leads_and_goes_after_a_week(): void
    {
        $this->signIn();
        $this->postJson(self::APP);
        $file = Storage::disk('local')->allFiles('customer-data')[0];
        $this->assertStringNotContainsString('account', Storage::disk('local')->get($file));

        $this->travel(CopyOfACustomersData::DAYS_KEPT + 1)->days();

        $this->getJson(self::APP . '/download')->assertNotFound();
        config(['analytics.enabled' => false]);
        $this->artisan('analytics:rollup', ['--prune' => true])->assertSuccessful();
        Storage::disk('local')->assertMissing($file);
    }

    public function test_the_page_of_the_account_offers_it_and_a_visitor_is_sent_away(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->post('/account-data-copy')->assertRedirect(route('customer.auth.login'));
        $this->get('/account-data-copy')->assertRedirect(route('customer.auth.login'));
        $this->signInAsTheGuardsDo();

        $this->get('/user-account')->assertOk()->assertSee(translate('ask_for_a_copy'))->assertDontSee(translate('download_your_copy'));
        $this->post('/account-data-copy')->assertRedirect(route('user-account') . '#my-data');
        $this->get('/user-account')->assertOk()->assertSee(translate('download_your_copy'));
        $this->get('/account-data-copy')->assertOk()->assertDownload('my-data.json');
    }

    public function test_a_copy_whose_key_is_gone_is_taken_away_and_another_can_be_asked_for(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->signInAsTheGuardsDo();
        $this->postJson(self::APP)->assertJsonPath('state', 'ready');
        $key = random_bytes(32);
        config(['app.key' => 'base64:' . base64_encode($key)]);
        Crypt::swap(new Encrypter($key, 'AES-256-CBC'));

        $this->get('/account-data-copy')->assertRedirect(route('user-account') . '#my-data');
        $this->getJson(self::APP . '/download')->assertNotFound();
        $this->getJson(self::APP)->assertJsonPath('state', 'none');

        $this->postJson(self::APP)->assertJsonPath('state', 'ready');
        $this->getJson(self::APP . '/download')->assertOk();
        $this->assertCount(1, Storage::disk('local')->allFiles('customer-data'), 'The one nobody can read is gone.');
    }

    public function test_no_copy_is_left_of_an_account_that_was_closed_while_it_was_written(): void
    {
        $isClosed = false;
        DB::listen(static function (QueryExecuted $query) use (&$isClosed): void {
            if (!$isClosed && str_contains($query->sql, 'support_tickets')) {
                $isClosed = true;
                DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->delete();
            }
        });

        app(CopyOfACustomersData::class)->write(customerId: WholeShop::CUSTOMER_ID);

        $this->assertTrue($isClosed);
        $this->assertSame([], Storage::disk('local')->allFiles('customer-data'));
    }

    public function test_the_page_offers_another_copy_beside_one_that_is_older_than_a_day(): void
    {
        $this->signInAsTheGuardsDo();
        $this->postJson(self::APP);
        $this->get('/user-account')->assertOk()->assertDontSee(translate('ask_for_a_new_copy'));

        $this->travel(25)->hours();

        $this->get('/user-account')->assertOk()->assertSee(translate('ask_for_a_new_copy'))->assertSee(translate('download_your_copy'));
    }

    public function test_it_says_when_a_table_holds_more_than_it_copies_and_names_the_pictures_that_were_sent(): void
    {
        DB::table('chattings')->where('user_id', WholeShop::CUSTOMER_ID)->update(['attachment' => json_encode([['file_name' => 'sent.webp', 'storage' => 'public']])]);
        $this->assertStringContainsString('sent.webp', json_encode(app(CopyOfACustomersData::class)->of($this->signIn())['chattings']));
        $this->assertArrayNotHasKey('only_the_newest_rows_of', app(CopyOfACustomersData::class)->of($this->signIn()));

        DB::table('wishlists')->where('customer_id', WholeShop::CUSTOMER_ID)->delete();
        foreach (array_chunk(range(1, 5003), 400) as $some) {
            DB::table('wishlists')->insert(array_map(static fn (int $product): array => ['customer_id' => WholeShop::CUSTOMER_ID, 'product_id' => $product], $some));
        }
        $copy = app(CopyOfACustomersData::class)->of($this->signIn());

        $this->assertCount(5000, $copy['wishlists']);
        $this->assertSame(['wishlists' => 'the newest 5000 of 5003; ask the shop for the rest'], $copy['only_the_newest_rows_of']);
    }

    /** Whom the website and the app are given is the model named in config/auth.php, which is not the one the rest of the shop works with. */
    private function signInAsTheGuardsDo(): void
    {
        $this->signIn();
        foreach (['customer', 'api'] as $guard) {
            $this->actingAs(auth()->createUserProvider(config("auth.guards.{$guard}.provider"))->retrieveById(WholeShop::CUSTOMER_ID), $guard);
        }
        app('auth')->shouldUse('web');
    }
}
