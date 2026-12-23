<?php

namespace Tests\Feature\Security;

use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * k:206 and k:208: the markets of a seller and of one of its staff are given and taken back by two commands on the server, and what they store is what the
 * seller API then enforces. Until them a grant was a row an operator typed into the database.
 */
class TheMarketsOfASellerAreGivenOnTheServerTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use GrantsSellerMarkets;

    private const STAFF_TOKEN = 'staff-given-by-command-token-that-is-longer-than-thirty-characters';

    private const ADMIN = 77;

    private const WRITTEN = ['--write' => true, '--granted-by' => self::ADMIN, '--reason' => 'The contract of the shop'];

    private const TAKEN_BACK = ['--write' => true, '--revoked-by' => self::ADMIN, '--reason' => 'The contract ended'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->createTheSellerCentreTables();
        Schema::dropIfExists('admins');
        Schema::create('admins', static function ($table): void {
            $table->id();
            $table->string('name')->nullable();
        });
        DB::table('admins')->insert(['id' => self::ADMIN, 'name' => 'Head of sellers']);
        $this->switchMarketScopesOn();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('admins');
        $this->dropTheSellerCentreTables();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_it_says_what_would_change_and_writes_nothing_until_it_is_told_to(): void
    {
        $this->artisan('gcc:seller-market:assign', ['seller_id' => self::SELLER, 'markets' => 'sa, ae'])
            ->expectsOutputToContain('Would be stored: AE, SA')
            ->expectsOutputToContain('Nothing was written')
            ->assertSuccessful();

        $this->assertSame([], $this->stored());
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_what_it_stores_is_what_the_api_enforces_and_its_line_says_who_and_why(): void
    {
        $this->assertSame(200, $this->ordersOf('KW')->status(), 'nothing limits the shop yet');

        $this->give(markets: 'SA');
        $this->assertSame(['SA' => null], $this->stored());
        $this->assertSame(403, $this->ordersOf('KW')->status());
        $this->assertSame(200, $this->ordersOf('SA')->status());

        $line = DB::table('audit_logs')->sole();
        $this->assertSame('seller_market_scope.granted', $line->action);
        $context = json_decode($line->context, true);
        $this->assertSame([self::ADMIN, 'Head of sellers', 'The contract of the shop'], [$context['decided_by'], $context['decided_by_name'], $context['reason']]);

        $this->give(markets: 'SA,KW');
        $this->assertSame(200, $this->ordersOf('KW')->status());

        $this->artisan('gcc:seller-market:revoke', ['seller_id' => self::SELLER, 'markets' => 'KW'] + self::TAKEN_BACK)->assertSuccessful();
        $this->assertSame(['SA' => null], $this->stored());
        $this->assertSame(403, $this->ordersOf('KW')->status());
    }

    /** With no market stored nothing narrows a shop, so taking back the last one widens it: only --all does that, and its line says so. */
    public function test_the_last_market_is_taken_back_only_when_every_one_is_asked_for(): void
    {
        $this->give(markets: 'SA');

        $this->artisan('gcc:seller-market:revoke', ['seller_id' => self::SELLER, 'markets' => 'SA'] + self::TAKEN_BACK)->expectsOutputToContain('Use --all')->assertFailed();
        $this->assertSame(['SA' => null], $this->stored());

        $this->artisan('gcc:seller-market:revoke', ['seller_id' => self::SELLER, '--all' => true] + self::TAKEN_BACK)->assertSuccessful();
        $this->assertSame([], $this->stored());
        $this->assertArrayHasKey('widens', json_decode(DB::table('audit_logs')->latest('id')->value('context'), true));
    }

    /**
     * k:208, from the grant to the answer: one person, a role in each of two markets, both given by the command. What they may do in one they may not do in
     * the other, and with no market named they may do only what both roles allow, which is nothing here.
     */
    public function test_one_person_is_given_a_role_in_each_of_two_markets(): void
    {
        $readsOrders = $this->insertRole(self::SELLER, 'Reads orders', ['orders.view']);
        $readsBooks = $this->insertRole(self::SELLER, 'Reads books', ['finance.view']);
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: null, token: self::STAFF_TOKEN);

        $this->give(markets: 'SA', options: ['--staff' => $staffId, '--role' => $readsOrders]);
        $this->give(markets: 'AE', options: ['--staff' => $staffId, '--role' => $readsBooks]);
        $this->assertSame(['AE' => $readsBooks, 'SA' => $readsOrders], $this->stored(staffId: $staffId));

        $this->assertSame(200, $this->ordersOf('SA', token: self::STAFF_TOKEN)->status());
        $this->assertSame(403, $this->ordersOf('AE', token: self::STAFF_TOKEN)->status());
        $this->assertSame(403, $this->ordersOf(null, token: self::STAFF_TOKEN)->status());

        $this->give(markets: 'AE', options: ['--staff' => $staffId, '--role' => $readsOrders]);
        $this->assertSame(200, $this->ordersOf('AE', token: self::STAFF_TOKEN)->status(), 'the role of a market is changed the way it is given');
        $this->assertSame(200, $this->ordersOf(null, token: self::STAFF_TOKEN)->status());

        // Naming the markets again without a role leaves the roles, and their own role decides only when it is asked for.
        $this->give(markets: 'SA,AE', options: ['--staff' => $staffId]);
        $this->assertSame(['AE' => $readsOrders, 'SA' => $readsOrders], $this->stored(staffId: $staffId));
        $this->give(markets: 'AE', options: ['--staff' => $staffId, '--own-role' => true]);
        $this->assertSame(['AE' => null, 'SA' => $readsOrders], $this->stored(staffId: $staffId));
        $this->assertSame(403, $this->ordersOf('AE', token: self::STAFF_TOKEN)->status(), 'they hold no role of their own');
    }

    public function test_it_refuses_what_would_not_do_what_it_says(): void
    {
        $this->give(markets: 'SA');
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: null, token: self::STAFF_TOKEN);
        $ofAnother = $this->insertRole(self::OTHER_SELLER, 'Another shop\'s', ['orders.view']);
        $switchedOff = $this->insertRole(self::SELLER, 'Off', ['orders.view'], status: 'inactive');

        foreach ([
            'a market the platform does not have' => [['markets' => 'FR'], 'not a market of this platform'],
            'no market' => [['markets' => ' , '], 'at least one market'],
            'a shop that is not there' => [['seller_id' => 999], 'no seller 999'],
            'a person of another shop' => [['seller_id' => self::OTHER_SELLER, '--staff' => $staffId], 'has no staff member'],
            'a role of another shop' => [['--staff' => $staffId, '--role' => $ofAnother], 'has no role'],
            'a role that is off' => [['--staff' => $staffId, '--role' => $switchedOff], 'switched off'],
            'a role for the owner' => [['--role' => $switchedOff], 'not held to a role'],
            'two answers about the role' => [['--staff' => $staffId, '--role' => $ofAnother, '--own-role' => true], 'not both'],
            'a market the shop is not given' => [['markets' => 'KW', '--staff' => $staffId], 'Give it to the shop first'],
            'nobody named' => [['--granted-by' => ''], 'granted-by'],
            'somebody who is not there' => [['--granted-by' => 5], 'no admin 5'],
            'no reason' => [['--reason' => ' '], 'Say why'],
        ] as $what => [$given, $said]) {
            $this->artisan('gcc:seller-market:assign', $given + ['seller_id' => self::SELLER, 'markets' => 'SA'] + self::WRITTEN)->expectsOutputToContain($said)->assertFailed();
            $this->assertSame(1, DB::table(SellerMarketScope::TABLE)->count(), $what);
        }
    }

    private function give(string $markets, array $options = []): void
    {
        $this->artisan('gcc:seller-market:assign', ['seller_id' => self::SELLER, 'markets' => $markets] + $options + self::WRITTEN)->assertSuccessful();
    }

    /** @return array<string, int|null> */
    private function stored(int $staffId = SellerMarketScope::OWNER_STAFF_ID): array
    {
        return DB::table(SellerMarketScope::TABLE)->where(['seller_id' => self::SELLER, 'staff_id' => $staffId])->orderBy('country')
            ->pluck('seller_role_id', 'country')->map(static fn ($roleId): ?int => $roleId === null ? null : (int) $roleId)->all();
    }

    private function ordersOf(?string $market, string $token = self::SELLER_TOKEN): TestResponse
    {
        return $this->sellerApi('post', 'orders/list', ['limit' => 10, 'offset' => 1], $token, ['X-Storefront' => (string) $market]);
    }
}
