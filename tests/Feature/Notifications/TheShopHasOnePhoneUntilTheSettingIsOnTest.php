<?php

namespace Tests\Feature\Notifications;

use App\Enums\SellerPushSubject;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\NotificationMessage;
use App\Models\Seller;
use App\Models\SellerInsight;
use App\Models\Translation;
use App\Services\Marketplace\SellerDevices;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\Notification\SellerPhones;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * With `gcc.seller.staff_phones` off, and with it on before the table of devices exists, the platform sends the pushes and runs the queries it did
 * before there was such a setting.
 *
 * That is a comparison and not a reading. Every sender, every registration and every way of letting go of a phone is driven in one fixed order, with
 * the clock and the random strings held still, and what each step answered, sent to Firebase and asked of the database is compared with a recording
 * of the same steps made on the commit before the setting, one recording for each kind of database. The one thing left out is the
 * schema questions a process asks once and remembers, which depend on what ran before this test; a question about the table of devices is never left
 * out, so the off state is shown to ask none and the state without the table to ask nothing but that.
 *
 * What came later and has nothing to do with the setting was read line by line and entered into the recording: the titles in the language of the shop, the
 * channel an offer goes to, the reads of a letter that leaves from the queue and of the approval of a product, the browsers a new password signs out,
 * and the picture of a customer, read as the model the guards sign them in as reads it.
 *
 * To record again, run this class with SELLER_PHONES_RECORD=1 on the commit to compare with, never on the one under test.
 */
class TheShopHasOnePhoneUntilTheSettingIsOnTest extends ShopPhonesTestCase
{
    private const RECORDING = 'tests/Fixtures/the-shop-with-one-phone.%s.json';

    private const TABLE = 'seller_devices';

    /** Neither the language of the store nor of anybody who asks, so a push written in another one than the shop's row names is seen. */
    private const LANGUAGE_OF_THE_SHOP = 'bd';

    /** The request middleware of the panel that needs an installation, or that measures time. */
    private const PANEL_MIDDLEWARE_OFF = [
        ActivationCheckMiddleware::class, MaintenanceModeMiddleware::class, Localization::class, DetectMobile::class,
        RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
    ];

    /** What an answer says of the machine it was made on: its time zone, and the lines a refusal came through while the tests run with debugging on. */
    private const OF_THE_MACHINE = ['time', 'exception', 'file', 'line', 'trace'];

    /** @var array<string, array{answer: mixed, pushes: list<mixed>, queries: list<string>}> */
    private array $steps = [];

    /** @var list<string>|null what is asked of the database while a step runs */
    private ?array $asked = null;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-23 09:00:00');
        Str::createRandomStringsUsing(static fn (int $length): string => str_repeat('r', $length));
        $this->withoutMiddleware(self::PANEL_MIDDLEWARE_OFF);
        $this->app->instance('firebase.messaging', new class {
        });
        DB::listen(function (QueryExecuted $query): void {
            if ($this->asked !== null) {
                $this->asked[] = $this->written($query);
            }
        });
    }

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_with_the_setting_off_every_push_and_every_query_is_the_one_of_the_commit_before_it(): void
    {
        config(['gcc.seller.staff_phones' => false]);

        $recorded = $this->recorded();

        $this->assertTheStepsAreTheRecordedOnes(recorded: $recorded, steps: $this->everythingAShopIsToldAndEveryPhoneItNames());
    }

    public function test_with_the_setting_on_and_no_table_yet_the_only_thing_added_is_the_question_whether_there_is_one(): void
    {
        config(['gcc.seller.staff_phones' => true]);
        $steps = $this->everythingAShopIsToldAndEveryPhoneItNames();
        $isAboutTheTable = static fn (string $query): bool => str_contains($query, self::TABLE);

        $this->assertNotEmpty(array_filter(array_merge(...array_column($steps, 'queries')), $isAboutTheTable), 'nobody asked for the table, so the setting was never read');
        $this->assertTheStepsAreTheRecordedOnes(recorded: $this->recorded(), steps: array_map(static fn (array $step): array => array_replace($step, [
            'queries' => array_values(array_filter($step['queries'], static fn (string $query): bool => !$isAboutTheTable($query))),
        ]), $steps));
    }

    /**
     * @param array<string, array<string, mixed>> $recorded
     * @param array<string, array<string, mixed>> $steps
     */
    private function assertTheStepsAreTheRecordedOnes(array $recorded, array $steps): void
    {
        $this->assertSame(array_keys($recorded), array_keys($steps));

        foreach ($recorded as $name => $step) {
            $this->assertSame($step, $steps[$name], $name);
        }
    }

    /** The table being there changes nothing either: it is the setting alone that turns this on, and off is answered before the database is asked. */
    public function test_with_the_setting_off_the_devices_are_neither_read_nor_written_even_where_the_table_exists(): void
    {
        $this->giveEachPersonPhonesOfTheirOwn();
        $this->registerThePhone(self::OWNER, self::OWNERS_PHONE)->assertOk();
        $registered = DB::table(self::TABLE)->get()->toArray();
        config(['gcc.seller.staff_phones' => false]);
        $person = SellerPrincipal::owner(Seller::findOrFail(self::SHOP));
        $devices = app(SellerDevices::class);

        $this->asked = [];
        $devices->register(person: $person, pushToken: 'another-phone', platform: null, language: 'en');
        $devices->registerThisBrowser(person: $person, pushToken: 'a-browser', language: 'en');
        $devices->speakTo(person: $person, language: 'sa');
        $devices->letGoOfThePhones(sellerId: self::SHOP, staffId: null);
        $devices->letGoOfThisBrowser(sellerId: self::SHOP, staffId: null);
        $devices->letGoOfThePerson(sellerId: self::SHOP, staffId: null);
        $devices->letGoOfTheShop(sellerId: self::SHOP);
        $told = app(SellerPhones::class)->of(seller: $person->seller, subject: SellerPushSubject::Payouts, markets: fn (): array => $this->fail('a market was asked for'));

        $this->assertSame([], $this->asked);
        $this->assertSame([self::OWNERS_PHONE], array_column($told, 'token'));
        $this->assertEquals($registered, DB::table(self::TABLE)->get()->toArray());
    }

    /**
     * The whole of it, in one order.
     *
     * @return array<string, array{answer: mixed, pushes: list<mixed>, queries: list<string>}>
     */
    private function everythingAShopIsToldAndEveryPhoneItNames(): array
    {
        $this->assertFalse(Schema::hasTable(self::TABLE), 'this is about a platform without the table of devices');
        $packer = $this->staffWhoMay(['orders.view', 'orders.manage', 'products.view', 'finance.view'], 'packer');
        $leaver = $this->staffWhoMay(['orders.view'], 'leaver');
        $this->insertTheShopsProduct(requestStatus: 0);
        $this->theShopReadsALanguageOfItsOwn();

        $this->step('a shop with no phone is told of an order', fn () => $this->anOrderIsPlaced(orderId: 9001) && false);
        $this->step('the owner registers a phone', fn () => $this->registerThePhone(self::OWNER, self::OWNERS_PHONE));
        $this->step('a staff member tries to', fn () => $this->registerThePhone($packer['session'], 'phone-of-the-packer'));
        $this->step('nothing is registered', fn () => $this->registerThePhone(self::OWNER, ''));
        $this->step('the other owner registers in the older API', fn () => $this->withHeaders(['Authorization' => 'Bearer ' . self::ANOTHER_OWNER, 'lang' => 'en'])
            ->putJson('/api/v2/seller/cm-firebase-token', ['cm_firebase_token' => 'phone-of-the-other-owner']));

        foreach (['SA' => self::SA_ORDER, 'KW' => self::KW_ORDER] as $country => $orderId) {
            $this->step("an order of {$country}", function () use ($country, $orderId): void {
                $this->aRefundIsPaid($this->anOrderIsPlaced(country: $country, orderId: $orderId));
            });
        }
        $this->step('a customer writes', fn () => $this->aCustomerWrites());
        $this->step('a product is approved', fn () => $this->theProductIsApproved());
        $this->step('a customer asks for a product back', fn () => $this->aCustomerAsksForTheProductBack());
        $this->step('a withdrawal is decided', fn () => $this->aWithdrawalIsDecided());
        $this->step('the shops are addressed', fn () => $this->theShopsAreAddressed());
        $this->step('a browser of the owner is saved', fn () => $this->inThePanel()->postJson('/vendor/system/save-fcm-web-token', ['token' => 'browser-of-the-owner']));
        $this->step('late orders are noticed', fn () => $this->thePlatformNotices(type: 'LATE_ORDERS', category: SellerInsight::CATEGORY_ORDERS));
        $this->step('a browser of a staff member is refused', fn () => $this->inThePanel(staffId: $packer['id'])->postJson('/vendor/system/save-fcm-web-token', ['token' => 'x']));

        $this->step('a staff member reads another language', fn () => $this->inTheSellerApp($packer['session'], 'PUT', 'language-change', ['current_language' => 'en']));
        $this->step('the owner reads another language', fn () => $this->inTheSellerApp(self::OWNER, 'PUT', 'language-change', ['current_language' => 'en']));
        $this->step('a phone whose app is gone', function (): void {
            $this->thePushServiceRefuses(phone: self::OWNERS_PHONE, status: 404, code: 'UNREGISTERED');
            $this->aCustomerWrites();
        });
        $this->step('a staff member signs out', fn () => $this->inTheSellerApp($packer['session'], 'POST', 'auth/logout'));
        $this->step('a staff member is signed out', fn () => $this->inTheSellerApp(self::OWNER, 'POST', "seller-center/security/staff/{$leaver['id']}/sign-out"));
        $this->step('a staff member is switched off', fn () => $this->inTheSellerApp(self::OWNER, 'PUT', "seller-center/security/staff/{$leaver['id']}", [
            'name' => 'leaver', 'email' => 'leaver1@example.test', 'status' => 'inactive', 'password' => 'Another-Pass-1!',
            'seller_role_id' => DB::table('seller_staff')->where('id', $leaver['id'])->value('seller_role_id'),
        ]));
        $this->step('a staff member is removed', fn () => $this->inTheSellerApp(self::OWNER, 'DELETE', "seller-center/security/staff/{$leaver['id']}"));
        $this->step('a staff member signs out of the panel', fn () => $this->inThePanel(staffId: $packer['id'])->get('/vendor/staff-auth/logout'));
        $this->step('the owner signs out of the panel', fn () => $this->inThePanel()->get('/vendor/auth/logout'));
        DB::table('sellers')->where('id', self::SHOP)->update(['password' => Hash::make('A-Pass-Until-Now-1!')]);
        $this->step('the owner changes the password', fn () => $this->inTheSellerApp(self::OWNER, 'PUT', 'seller-update', [
            'f_name' => 'Owner', 'l_name' => 'One', 'phone' => '0550000001', 'password' => 'Another-Pass-1!', 'current_password' => 'A-Pass-Until-Now-1!',
        ]));
        $this->step('the owner signs out', function (): TestResponse {
            DB::table('sellers')->where('id', self::SHOP)->update(['auth_token' => self::OWNER]);

            return $this->inTheSellerApp(self::OWNER, 'POST', 'auth/logout');
        });
        $this->step('the shop closes', function (): TestResponse {
            DB::table('sellers')->where('id', self::SHOP)->update(['auth_token' => self::OWNER]);
            DB::table('orders')->update(['order_status' => 'delivered']);

            return $this->inTheSellerApp(self::OWNER, 'GET', 'account-delete');
        });

        return $this->steps;
    }

    private function theShopReadsALanguageOfItsOwn(): void
    {
        DB::table('sellers')->where('id', self::SHOP)->update(['app_language' => self::LANGUAGE_OF_THE_SHOP]);

        foreach (NotificationMessage::where('user_type', 'seller')->get() as $message) {
            Translation::create([
                'translationable_type' => NotificationMessage::class, 'translationable_id' => $message->id,
                'locale' => self::LANGUAGE_OF_THE_SHOP, 'key' => 'message', 'value' => self::LANGUAGE_OF_THE_SHOP . ': ' . $message->message,
            ]);
        }
    }

    private function step(string $name, Closure $do): void
    {
        $before = count($this->everyPush());
        $this->asked = [];
        $answer = $do();
        $asked = $this->asked;
        $this->asked = null;

        // A step that swaps the push service starts it afresh, so nothing it heard is counted as heard before.
        $pushes = $this->everyPush();
        $this->steps[$name] = json_decode(json_encode([
            'answer' => $answer instanceof TestResponse ? [$answer->getStatusCode(), Arr::except((array) json_decode((string) $answer->getContent(), true), self::OF_THE_MACHINE)] : null,
            'pushes' => array_slice($pushes, count($pushes) < $before ? 0 : $before),
            'queries' => array_values(array_filter($asked, $this->isAlwaysAsked(...))),
        ]), true);
    }

    /** @return list<mixed> */
    private function everyPush(): array
    {
        return array_map(static fn (Request $push): mixed => $push->data(), $this->pushesSent());
    }

    private function inThePanel(?int $staffId = null): static
    {
        $this->flushHeaders();
        auth()->forgetGuards();
        $this->flushSession();
        $this->actingAs(Seller::findOrFail(self::SHOP), 'seller');

        return $staffId === null ? $this : $this->withSession(['seller_staff_id' => $staffId]);
    }

    /** What a process asks of the schema once and remembers depends on what ran before; what is asked of the table of devices is never left out. */
    private function isAlwaysAsked(string $query): bool
    {
        return str_contains($query, self::TABLE) || preg_match('/information_schema|sqlite_master|pragma_/', $query) !== 1;
    }

    private function written(QueryExecuted $query): string
    {
        return $query->sql . ' ' . preg_replace(['/\$2y\$[^"]+/', '/"05\d{6}(\d{2})"/'], ['a-password', '"a-number-ending-$1"'], json_encode(
            array_map(static fn (mixed $value): mixed => $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value, $query->bindings),
            JSON_UNESCAPED_UNICODE,
        ));
    }

    /** @return array<string, array{answer: mixed, pushes: list<mixed>, queries: list<string>}> */
    private function recorded(): array
    {
        $file = base_path(sprintf(self::RECORDING, DB::connection()->getDriverName() === 'sqlite' ? 'sqlite' : 'mysql'));

        if (getenv('SELLER_PHONES_RECORD')) {
            file_put_contents($file, json_encode($this->everythingAShopIsToldAndEveryPhoneItNames(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            $this->markTestSkipped('recorded, not compared');
        }

        return json_decode(file_get_contents($file), true);
    }
}
