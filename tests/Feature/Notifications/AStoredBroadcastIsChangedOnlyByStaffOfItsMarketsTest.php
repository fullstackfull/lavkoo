<?php

namespace Tests\Feature\Notifications;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Notification\BroadcastMarkets;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\FakesThePushService;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * I1-04 for a broadcast that is already stored: it is opened, changed, switched, sent again and deleted only by staff who work with every
 * market it is for, and one that names no market is for all of them.
 *
 * What an employee may SEND is {@see BroadcastMarketTest}'s, together with whom a message reaches. Here the requests go through the real
 * routes, the real permission check and the real screen; the push service is faked, and what was sent is read off the requests that reached it.
 *
 * The world: one broadcast of Saudi Arabia, one of Kuwait, one that names no market, one of Kuwait and Saudi Arabia together. Employee 70
 * holds the marketing screens; employee 1 is the master admin.
 */
class AStoredBroadcastIsChangedOnlyByStaffOfItsMarketsTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use FakesThePushService;
    use RestoresLanguageFiles;

    private const SAUDI = 1;

    private const KUWAITI = 2;

    private const EVERYWHERE = 3;

    private const KUWAITI_AND_SAUDI = 4;

    private const MARKETS_OF = [
        self::SAUDI => ['SA'],
        self::KUWAITI => ['KW'],
        self::EVERYWHERE => [],
        self::KUWAITI_AND_SAUDI => ['KW', 'SA'],
    ];

    private const EVERY_MARKET = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'];

    private const MASTER_ADMIN = 1;

    private const MARKETER = 70;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        config(['app.mode' => 'live']);
        Storage::fake('public');
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->useAThrowawayKey();
        $this->configureThePushService();
        Http::preventStrayRequests();
        $this->storeTheBroadcasts();
        $this->switchStorefronts(isOn: true);
    }

    protected function tearDown(): void
    {
        app(BroadcastMarkets::class)->flush();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> method, address, form; {id} stands for the broadcast's id */
    public static function everyDoorToAStoredBroadcast(): array
    {
        return [
            'it is opened to be edited' => ['GET', '/admin/notification/update/{id}', []],
            'its words are changed' => ['POST', '/admin/notification/update/{id}', ['title' => 'Changed', 'description' => 'Changed']],
            'it is switched off' => ['POST', '/admin/notification/update-status', ['id' => '{id}', 'status' => 0]],
            'it is deleted' => ['POST', '/admin/notification/delete', ['id' => '{id}']],
        ];
    }

    #[DataProvider('everyDoorToAStoredBroadcast')]
    public function test_an_employee_opens_and_changes_only_the_broadcasts_whose_every_market_is_theirs(string $method, string $uri, array $form): void
    {
        foreach (['KW' => self::KUWAITI, 'SA' => self::SAUDI] as $country => $theirs) {
            $this->asTheMarketerOf($country);

            foreach (array_diff(array_keys(self::MARKETS_OF), [$theirs]) as $broadcast) {
                $before = $this->broadcasts();
                $this->through($method, $uri, $form, $broadcast)->assertNotFound();
                $this->assertSame($before, $this->broadcasts(), "broadcast {$broadcast} is also for a market outside {$country}, and was changed");
            }

            $before = $this->broadcasts();
            $this->assertContains($this->through($method, $uri, $form, $theirs)->getStatusCode(), [200, 302], 'this one is their own');
            $this->assertSame($method === 'GET', $before === $this->broadcasts());
        }
    }

    #[DataProvider('everyDoorToAStoredBroadcast')]
    public function test_nobody_else_is_held_to_a_market(string $method, string $uri, array $form): void
    {
        foreach (['the master admin', 'an employee of every market', 'staff scopes off', 'storefronts off'] as $row => $who) {
            $this->actAs($who);

            $answer = $this->through($method, $uri, $form, array_keys(self::MARKETS_OF)[$row]);

            $this->assertContains($answer->getStatusCode(), [200, 302], $who);
        }
    }

    /** An unticked switch is not sent by the browser: what is kept then is "off". */
    public function test_a_broadcast_that_is_switched_off_is_kept_as_off(): void
    {
        $this->actAs('the master admin');
        $broadcast = array_key_first(self::MARKETS_OF);

        $this->through('POST', '/admin/notification/update-status', ['id' => '{id}'], $broadcast)->assertOk();

        $this->assertSame(0, (int) DB::table('notifications')->where('id', $broadcast)->value('status'));
        $this->assertNotNull(DB::table('notifications')->where('id', $broadcast)->value('status'));
    }

    #[DataProvider('everyDoorToAStoredBroadcast')]
    public function test_a_broadcast_that_is_not_there_is_answered_the_same(string $method, string $uri, array $form): void
    {
        $this->asTheMarketerOf('KW');

        $this->through($method, $uri, $form, 99)->assertNotFound();
    }

    public function test_an_employee_sends_again_only_the_broadcasts_whose_every_market_is_theirs(): void
    {
        $this->asTheMarketerOf('KW');

        foreach ([self::SAUDI, self::EVERYWHERE, self::KUWAITI_AND_SAUDI, 99] as $broadcast) {
            $before = $this->broadcasts();
            $this->assertFalse($this->sentAgain($broadcast), "broadcast {$broadcast}");
            $this->assertSame($before, $this->broadcasts());
        }
        $this->assertSame([], $this->topicsPublished(), 'a message reached a market that is not theirs');

        $this->assertTrue($this->sentAgain(self::KUWAITI));
        $this->assertSame(['sixvalley_KW'], $this->topicsPublished());
    }

    public function test_an_employee_of_every_market_sends_again_the_one_that_names_none(): void
    {
        $this->actAs('an employee of every market');

        $this->assertTrue($this->sentAgain(self::EVERYWHERE));

        $this->assertSame(['sixvalley', "'sixvalley_SA' in topics && !('sixvalley' in topics)"], $this->topicsPublished(), 'the platform-wide topic, and the'
            . ' own topic of every market that sells, which is Saudi Arabia alone here');
    }

    /** The list shows what reaches a market of the employee's, and offers the buttons of what is theirs alone. */
    public function test_an_employee_is_listed_what_reaches_their_market_and_may_change_only_what_is_theirs_alone(): void
    {
        $this->asTheMarketerOf('KW');
        $this->assertSame([self::KUWAITI => true, self::EVERYWHERE => false, self::KUWAITI_AND_SAUDI => false], $this->listed());

        foreach (['the master admin', 'an employee of every market', 'staff scopes off', 'storefronts off'] as $who) {
            $this->actAs($who);
            $this->assertSame(array_fill_keys(array_keys(self::MARKETS_OF), true), $this->listed(), $who);
        }
    }

    /** The narrowing is the query's, so a page is full, its total is the employee's own, and no market is written into the links of the pages. */
    public function test_the_pages_of_the_list_are_counted_after_it_is_narrowed(): void
    {
        DB::table('business_settings')->where('type', 'pagination_limit')->update(['value' => '2']);
        cacheRemoveByType(type: 'business_settings');
        $this->asTheMarketerOf('KW');

        $page = $this->page('/admin/notification/index');

        $this->assertSame([self::EVERYWHERE => false, self::KUWAITI_AND_SAUDI => false], $this->listedOn($page));
        $next = array_unique(array_map(
            static fn (DOMElement $link): string => (string) parse_url($link->getAttribute('href'), PHP_URL_QUERY),
            iterator_to_array($page->query('//a[contains(@href, "page=2")]'), false),
        ));
        $this->assertSame(['sent_to=customer&page=2'], array_values($next));
        $this->assertSame([self::KUWAITI => true], $this->listedOn($this->page('/admin/notification/index?page=2')));
    }

    // ---- the world -----------------------------------------------------------------------------------------------------------------------

    /** The push service is asked with a signed request, and refuses to be configured without a key to sign it with. */
    private function useAThrowawayKey(): void
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $private);

        config(['passport.private_key' => $private]);
    }

    private function storeTheBroadcasts(): void
    {
        Schema::dropIfExists('notifications');
        Schema::create('notifications', static function (Blueprint $table): void {
            $table->id();
            $table->string('sent_by')->default('system');
            $table->string('sent_to')->default('customer');
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('notification_count')->default(0);
            $table->string('image')->nullable();
            $table->boolean('status')->nullable()->default(true);
            $table->timestamps();
        });
        Schema::dropIfExists('notification_seens');
        Schema::create('notification_seens', static function (Blueprint $table): void {
            $table->id();
            $table->integer('seller_id')->nullable();
            $table->integer('user_id')->nullable();
            $table->integer('notification_id');
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_30_100000_add_markets_to_notifications_table.php'))->up();

        foreach (self::MARKETS_OF as $id => $markets) {
            DB::table('notifications')->insert([
                'id' => $id, 'title' => "Broadcast {$id}", 'description' => 'Ten per cent off',
                BroadcastMarkets::COLUMN => $markets === [] ? null : json_encode($markets),
            ]);
        }
        app(BroadcastMarkets::class)->flush();
    }

    private function switchStorefronts(bool $isOn): void
    {
        config(['gcc.storefronts.enabled' => $isOn] + array_fill_keys(
            array_map(static fn (string $country): string => "gcc.storefronts.countries.{$country}.active", self::EVERY_MARKET),
            true,
        ));
    }

    private function asTheMarketerOf(string ...$countries): void
    {
        $this->switchStaffScopesOn();
        DB::table('admin_country_scopes')->delete();
        $this->giveCountries(adminId: self::MARKETER, countries: $countries);
        $this->signInAsStaff(adminId: self::MARKETER);
    }

    private function actAs(string $who): void
    {
        $this->asTheMarketerOf('KW');
        $this->switchStorefronts(isOn: $who !== 'storefronts off');

        match ($who) {
            'the master admin' => $this->signInAsStaff(adminId: self::MASTER_ADMIN),
            'an employee of every market' => $this->asTheMarketerOf(...self::EVERY_MARKET),
            'staff scopes off' => config(['gcc.staff.country_scopes' => false]),
            'storefronts off' => null,
        };
    }

    // ---- what a request does -------------------------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $form */
    private function through(string $method, string $uri, array $form, int $broadcast): TestResponse
    {
        $filled = array_map(static fn (mixed $value): mixed => $value === '{id}' ? $broadcast : $value, $form);

        return $this->call($method, str_replace('{id}', (string) $broadcast, $uri), $filled);
    }

    private function sentAgain(int $broadcast): bool
    {
        return $this->post('/admin/notification/resend-notification', ['id' => $broadcast])->assertOk()->json('success');
    }

    /** @return list<array<string, mixed>> */
    private function broadcasts(): array
    {
        return DB::table('notifications')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
    }

    /** @return list<string> whom each message is addressed to: a topic, or a condition over several */
    private function topicsPublished(): array
    {
        return array_map(static fn (Request $push): string => $push['message']['topic'] ?? $push['message']['condition'], $this->pushesSent());
    }

    // ---- what the list says --------------------------------------------------------------------------------------------------------------

    /** @return array<int, bool> the broadcasts the list shows, and whether their buttons are the employee's to use */
    private function listed(): array
    {
        return $this->listedOn($this->page('/admin/notification/index'));
    }

    /** @return array<int, bool> */
    private function listedOn(DOMXPath $page): array
    {
        $rows = [];

        foreach ($page->query('//form[starts-with(@id, "notification-status")]//input[@name="id"]') as $field) {
            /** @var DOMElement $field */
            $id = (int) $field->getAttribute('value');
            $row = $page->query('ancestor::li[1]', $field)->item(0);
            $buttons = [
                'switch' => $page->query('.//input[@type="checkbox" and not(@disabled)]', $row)->length,
                'send again' => $page->query('.//button[contains(@class, "resend-notification")]', $row)->length,
                'edit' => $page->query('.//a[contains(@href, "/admin/notification/update/' . $id . '")]', $row)->length,
                'delete' => $page->query('.//button[contains(@class, "delete-data-without-form")]', $row)->length,
            ];
            $this->assertCount(1, array_unique($buttons), 'the buttons of one row are for the same people');
            $rows[$id] = $buttons['switch'] === 1;
        }

        ksort($rows);

        return $rows;
    }

    private function page(string $uri): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8" ?>' . $this->get($uri)->assertOk()->getContent());

        return new DOMXPath($document);
    }
}
