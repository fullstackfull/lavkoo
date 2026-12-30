<?php

namespace Tests\Feature\Customer;

use App\Http\Controllers\Admin\Telemetry\AnalyticsController;
use App\Models\Admin;
use App\Models\User;
use App\Services\CustomerAccountDeletionService;
use App\Services\Platform\Policy;
use App\Services\Privacy\ClosedAccounts;
use App\Services\Privacy\FormerlyClosedAccounts;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** It cannot be brought back, so it waits for somebody to turn the rule on; and then only what is surely a customer's goes. */
class WhatFormerlyClosedAccountsLeftGoesOnlyWhenToldToTest extends TestCase
{
    use OpensTheWholeShop, SetsAnOperatingRule;

    private const GONE = WholeShop::CUSTOMER_ID;

    private const HIGHEST_CUSTOMER = 100000;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->openTheWholeShop();
        DB::table('closed_customer_accounts')->delete();
        DB::table('audit_logs')->delete();
        config(['analytics.enabled' => false]);
        DB::table('refund_requests')->update(['status' => 'refunded']);
        DB::table('orders')->update(['order_status' => 'delivered', 'payment_status' => 'paid']);

        Schema::drop('analytics_visitors');
        (require database_path('installation-tables/2026_08_25_000001_create_analytics_tables.php'))->up();
        foreach ([self::GONE => 'customer', WholeShop::STRANGER_ID => 'customer', 1 => 'admin'] as $id => $kind) {
            $this->aVisitor(id: $id, kind: $kind);
        }

        // Every other number the shop of the test made up belongs to somebody, so that there is one gone account and no more.
        DB::table('users')->where('id', self::GONE)->delete();
        $somebody = (array) DB::table('users')->where('id', WholeShop::STRANGER_ID)->first();
        DB::table('users')->insert(['id' => self::HIGHEST_CUSTOMER, 'email' => 'last@example.test', 'phone' => '+10000000001'] + array_diff_key($somebody, ['referral_code' => 1]));
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_nothing_goes_and_nobody_is_written_down_until_the_rule_is_turned_on(): void
    {
        $this->assertFalse(app(Policy::class)->get(FormerlyClosedAccounts::IS_CLEARED));
        $before = $this->whatIsThere();

        foreach (range(1, 3) as $ignored) {
            $this->theNightlyRound();
            $this->travel(1)->days();
        }

        $this->assertSame($before, $this->whatIsThere());
        $this->assertSame(0, DB::table('closed_customer_accounts')->count());
        $this->assertSame([], $this->linesOfTheAuditLog());
    }

    public function test_once_it_is_on_what_they_left_goes_and_the_audit_log_says_so_once(): void
    {
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        $before = $this->whatIsThere();
        $said = app(FormerlyClosedAccounts::class)->whatIsLeft();

        $this->theNightlyRound();

        $after = $this->whatIsThere();
        $this->assertSame([0, 0, 0, 0, 0], [$after['mine']['wishlists'], $after['mine']['chattings'], $after['mine']['support_tickets'], $after['mine']['carts'], $after['mine']['shipping_addresses']]);
        $this->assertSame($before['theirs'], $after['theirs'], 'Who has an account keeps everything.');
        $this->assertSame($before['mine']['orders'], $after['mine']['orders']);
        $this->assertSame([1, 0], [$before['mine']['visitors'], $after['mine']['visitors']]);
        $this->assertSame(3, DB::table('analytics_visitors')->count(), 'A visit stays counted.');
        $lines = $this->linesOfTheAuditLog();
        $this->assertCount(1, $lines);
        $this->assertSame(1, $lines[0]['accounts']);
        $this->assertGreaterThan(4, $lines[0]['rows_deleted']);
        $this->assertSame(['accounts' => 1, 'rows' => $lines[0]['rows_deleted']], $said, 'What the panel said before is what went.');

        $this->travel(1)->days();
        $this->theNightlyRound();
        $this->assertCount(1, $this->linesOfTheAuditLog(), 'A night that clears nothing writes nothing.');
        $this->assertSame(['accounts' => 0, 'rows' => 0], app(FormerlyClosedAccounts::class)->whatIsLeft());
    }

    public function test_what_may_be_somebody_elses_stays(): void
    {
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        $this->aVisitor(id: self::GONE, kind: 'admin');
        $kept = [
            'a basket of a guest' => $this->aRow('carts', ['customer_id' => self::GONE, 'is_guest' => 1]),
            'an address of a guest' => $this->aRow('shipping_addresses', ['customer_id' => self::GONE, 'is_guest' => 1]),
            'an address of nobody' => $this->aRow('shipping_addresses', ['customer_id' => 0, 'is_guest' => 0]),
            'a ticket of nobody' => $this->aRow('support_tickets', ['customer_id' => 0]),
            'what a seller looked for' => $this->aRow('recent_searches', ['user_id' => self::GONE, 'user_type' => 'seller']),
            'what an employee looked for' => $this->aRow('recent_searches', ['user_id' => self::GONE, 'user_type' => 'admin']),
            'a message between a seller and a courier' => $this->aRow('chattings', ['user_id' => self::GONE, 'seller_id' => 1, 'delivery_man_id' => 1, 'sent_by_customer' => 0, 'notification_receiver' => 'seller']),
            'an old one that does not say to whom it went' => $this->aRow('chattings', ['user_id' => self::GONE, 'seller_id' => 1, 'delivery_man_id' => 1, 'sent_by_customer' => 0, 'notification_receiver' => null]),
            'news a seller read' => $this->aRow('notification_seens', ['user_id' => self::GONE, 'seller_id' => 1]),
            'a wish under a number no customer was seen to have' => $this->aRow('wishlists', ['customer_id' => self::HIGHEST_CUSTOMER + 1]),
        ];
        $old = $this->aRow('chattings', ['user_id' => self::GONE, 'seller_id' => 1, 'delivery_man_id' => null, 'sent_by_customer' => 0, 'notification_receiver' => null]);
        $broughtAlong = $this->aRow('reviews', ['customer_id' => self::GONE, 'order_id' => null, 'attachment' => '["theirs.webp"]']);
        $written = $this->aRow('reviews', ['customer_id' => self::GONE, 'order_id' => WholeShop::CUSTOMERS_ORDER, 'attachment' => '["mine.webp"]']);
        $said = app(FormerlyClosedAccounts::class)->whatIsLeft();

        $this->theNightlyRound();

        foreach ($kept as $what => [$table, $id]) {
            $this->assertTrue(DB::table($table)->where('id', $id)->exists(), $what);
        }
        $this->assertTrue(DB::table('analytics_visitors')->where(['user_id' => self::GONE, 'user_type' => 'admin'])->exists(), 'The visit of an employee.');
        $this->assertFalse(DB::table('chattings')->where('id', $old[1])->exists(), 'An old message of a shop to the customer.');
        $this->assertSame('["theirs.webp"]', DB::table('reviews')->where('id', $broughtAlong[1])->value('attachment'));
        $this->assertSame('[]', DB::table('reviews')->where('id', $written[1])->value('attachment'));
        $this->assertSame(['accounts' => 1, 'rows' => $this->linesOfTheAuditLog()[0]['rows_deleted']], $said);
    }

    public function test_an_account_without_a_name_is_still_an_account(): void
    {
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        DB::table('users')->where('id', WholeShop::STRANGER_ID)->update(['email' => 'deleted-' . WholeShop::STRANGER_ID . ClosedAccounts::EMAIL_DOMAIN]);
        $before = $this->whatIsThere();

        $this->theNightlyRound();

        $this->assertSame($before['theirs'], $this->whatIsThere()['theirs']);
    }

    public function test_an_empty_list_of_customers_is_no_reason_to_clear(): void
    {
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        $before = $this->whatIsThere();
        DB::table('users')->delete();

        $this->theNightlyRound();

        $this->assertSame($before, $this->whatIsThere());
        $this->assertNull(app(FormerlyClosedAccounts::class)->whatIsLeft());
    }

    public function test_while_something_is_open_it_waits_and_turning_the_rule_off_stops_it(): void
    {
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        DB::table('refund_requests')->where('customer_id', self::GONE)->update(['status' => 'pending']);
        $before = $this->whatIsThere();
        $this->theNightlyRound();
        $this->assertSame($before, $this->whatIsThere());
        $this->assertSame(1, app(FormerlyClosedAccounts::class)->whatIsLeft()['accounts'], 'It still counts as left.');

        DB::table('refund_requests')->update(['status' => 'refunded']);
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: false);
        $this->travel(400)->days();
        $this->theNightlyRound();
        $this->assertSame($before, $this->whatIsThere());

        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        $this->theNightlyRound();
        $this->assertSame(0, $this->whatIsThere()['mine']['chattings']);
    }

    public function test_an_account_that_came_back_meanwhile_is_let_alone(): void
    {
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        DB::table('refund_requests')->where('customer_id', self::GONE)->update(['status' => 'pending']);
        $before = $this->whatIsThere();
        $this->theNightlyRound();
        DB::table('users')->where('id', self::HIGHEST_CUSTOMER)->update(['id' => self::GONE]);
        DB::table('refund_requests')->update(['status' => 'refunded']);

        $this->travel(1)->days();
        $this->theNightlyRound();

        $this->assertSame($before, $this->whatIsThere());
        $this->assertSame(0, DB::table('closed_customer_accounts')->count());
    }

    public function test_a_night_takes_five_hundred_accounts(): void
    {
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        DB::table('wishlists')->insert(array_map(static fn (int $number): array => ['customer_id' => 1000 + $number, 'product_id' => 1], range(1, 619)));
        $this->assertSame(620, app(FormerlyClosedAccounts::class)->whatIsLeft()['accounts']);

        foreach ([120, 0] as $left) {
            $this->theNightlyRound();
            $this->assertSame($left, app(FormerlyClosedAccounts::class)->whatIsLeft()['accounts']);
            $this->travel(1)->days();
        }

        $this->assertSame([500, 120], array_column($this->linesOfTheAuditLog(), 'accounts'));
    }

    public function test_who_left_only_an_address_is_found_by_the_right_number(): void
    {
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        // On a live shop the customer of an address is a text; elsewhere it is a number.
        Schema::table('shipping_addresses', static fn (Blueprint $table) => $table->string('customer_id', 15)->nullable()->change());
        $like = array_diff_key((array) DB::table('shipping_addresses')->first(), ['id' => 1]);
        $address = static fn (int $customerId): array => ['customer_id' => (string) $customerId, 'is_guest' => 0] + $like;
        $gone = range(2001, 2300);
        $highest = self::HIGHEST_CUSTOMER;
        DB::table('shipping_addresses')->insert(array_map($address, [...$gone, 0, 0, $highest, $highest + 1, $highest + 2]));
        $kept = [
            $this->aRow('support_tickets', ['customer_id' => 0]), $this->aRow('chattings', ['user_id' => 0, 'sent_by_customer' => 1]), $this->aRow('wishlists', ['customer_id' => 0]),
            $this->aRow('wishlists', ['customer_id' => $highest + 1]), $this->aRow('support_tickets', ['customer_id' => $highest + 2]),
        ];
        $this->assertFalse(DB::table('users')->where('id', 0)->exists());
        $this->assertSame(301, app(FormerlyClosedAccounts::class)->whatIsLeft()['accounts']);

        $this->theNightlyRound();

        $this->assertSame(0, DB::table('shipping_addresses')->whereIn('customer_id', array_map(strval(...), $gone))->count());
        $this->assertSame([2, 1, 1, 1], array_map(static fn (int $number): int => DB::table('shipping_addresses')->where(['customer_id' => (string) $number, 'is_guest' => 0])->count(), [0, $highest, $highest + 1, $highest + 2]));
        foreach ($kept as [$table, $id]) {
            $this->assertTrue(DB::table($table)->where('id', $id)->exists(), $table);
        }
        $listed = DB::table('closed_customer_accounts')->orderBy('customer_id')->pluck('customer_id')->map(static fn (int|string $number): int => (int) $number)->all();
        $this->assertSame([self::GONE, ...$gone], $listed);
        $this->assertSame([301], array_column($this->linesOfTheAuditLog(), 'accounts'));
        $this->assertSame(['accounts' => 0, 'rows' => 0], app(FormerlyClosedAccounts::class)->whatIsLeft());
    }

    public function test_a_line_of_the_list_that_names_nobody_clears_nothing(): void
    {
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        $wrong = [0, self::HIGHEST_CUSTOMER + 1, WholeShop::STRANGER_ID];
        DB::table('closed_customer_accounts')->insert(array_map(static fn (int $number): array => ['customer_id' => $number, 'closed_at' => now(), 'was_closed_before_the_list' => true], $wrong));
        $kept = [$this->aRow('support_tickets', ['customer_id' => 0]), $this->aRow('wishlists', ['customer_id' => self::HIGHEST_CUSTOMER + 1])];
        $before = $this->whatIsThere()['theirs'];

        $this->theNightlyRound();

        foreach ($kept as [$table, $id]) {
            $this->assertTrue(DB::table($table)->where('id', $id)->exists(), $table);
        }
        $this->assertSame($before, $this->whatIsThere()['theirs']);
        $this->assertFalse(DB::table('closed_customer_accounts')->whereIn('customer_id', $wrong)->exists());
    }

    public function test_nothing_goes_that_the_audit_log_cannot_tell(): void
    {
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        $before = $this->whatIsThere();
        Schema::rename('audit_logs', 'audit_logs_of_another_day');

        $this->theNightlyRound();

        $this->assertSame($before, $this->whatIsThere());
    }

    public function test_an_account_closed_from_now_on_does_not_wait_for_the_rule(): void
    {
        DB::table('refund_requests')->where('customer_id', WholeShop::STRANGER_ID)->update(['status' => 'pending']);
        app(CustomerAccountDeletionService::class)->closeAccount(customer: User::query()->findOrFail(WholeShop::STRANGER_ID));
        DB::table('refund_requests')->update(['status' => 'refunded']);

        $this->travel(1)->days();
        $this->theNightlyRound();

        $this->assertSame(0, $this->whatIsThere()['theirs']['chattings']);
        $this->assertGreaterThan(0, $this->whatIsThere()['mine']['chattings']);
        $this->assertSame([], $this->linesOfTheAuditLog());
    }

    public function test_the_panel_shows_the_rule_off_with_how_much_it_would_take_and_reads_only(): void
    {
        $left = app(FormerlyClosedAccounts::class)->whatIsLeft();
        DB::enableQueryLog();
        app(FormerlyClosedAccounts::class)->whatIsLeft();
        $asked = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $this->assertNotSame([], $asked);
        $this->assertSame([], array_values(preg_grep('/^\s*(insert|update|delete|replace|create|alter|drop)/i', $asked)));

        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
        $data = app(AnalyticsController::class)->index(type: 'settings')->getData()['data'];
        $page = html_entity_decode(view('admin-views.analytics.sections.settings', ['data' => $data])->withErrors([])->render());
        $this->assertMatchesRegularExpression('~<input type="checkbox"[^>]*name="' . FormerlyClosedAccounts::IS_CLEARED . '" value="1"\s*>~', $page);
        $this->assertStringContainsString("Accounts that no longer exist: {$left['accounts']}. Records that would be deleted, at most: {$left['rows']}.", $page);
        $this->assertStringContainsString('take a backup of the database and the pictures first', $page);
    }

    public function test_the_list_can_be_taken_back_and_the_shop_goes_on(): void
    {
        $migration = require database_path('migrations/2027_04_01_100000_remember_which_accounts_were_closed.php');
        $this->operatingRule(key: FormerlyClosedAccounts::IS_CLEARED, value: true);
        $before = $this->whatIsThere();

        $migration->down();
        $this->assertFalse(Schema::hasTable('closed_customer_accounts'));
        $this->assertNull(app(FormerlyClosedAccounts::class)->whatIsLeft());
        $this->theNightlyRound();
        $this->assertSame($before, $this->whatIsThere(), 'Without the list nobody is cleared.');
        app(CustomerAccountDeletionService::class)->closeAccount(customer: User::query()->findOrFail(WholeShop::STRANGER_ID));
        $migration->down();

        $migration->up();
        $migration->up();
        $this->assertTrue(Schema::hasColumns('closed_customer_accounts', ['customer_id', 'closed_at', 'is_row_kept_for_what_is_open', 'was_closed_before_the_list', 'settled_at']));
        $this->theNightlyRound();
        $this->assertSame(0, $this->whatIsThere()['mine']['chattings']);
    }

    private function theNightlyRound(): void
    {
        $this->artisan('analytics:rollup', ['--prune' => true])->assertSuccessful();
    }

    private function aVisitor(int $id, string $kind): void
    {
        DB::table('analytics_visitors')->insert(['visitor_id' => "{$kind}-{$id}", 'user_type' => $kind, 'user_id' => $id, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    }

    /** @return array{0: string, 1: int} */
    private function aRow(string $table, array $row): array
    {
        $like = (array) DB::table($table)->first();
        unset($like['id']);

        return [$table, (int) DB::table($table)->insertGetId($row + $like)];
    }

    /** @return array{mine: array<string, int>, theirs: array<string, int>} */
    private function whatIsThere(): array
    {
        $count = static fn (int $customerId): array => [
            'chattings' => DB::table('chattings')->where('user_id', $customerId)->count(),
            'support_tickets' => DB::table('support_tickets')->where('customer_id', $customerId)->count(),
            'wishlists' => DB::table('wishlists')->where('customer_id', $customerId)->count(),
            'carts' => DB::table('carts')->where(['customer_id' => $customerId, 'is_guest' => 0])->count(),
            'shipping_addresses' => DB::table('shipping_addresses')->where(['customer_id' => $customerId, 'is_guest' => 0])->count(),
            'visitors' => DB::table('analytics_visitors')->where(['user_id' => $customerId, 'user_type' => 'customer'])->count(),
            'orders' => DB::table('orders')->where('customer_id', $customerId)->count(),
        ];

        return ['mine' => $count(self::GONE), 'theirs' => $count(WholeShop::STRANGER_ID)];
    }

    /** @return list<array{accounts: int, rows_deleted: int}> */
    private function linesOfTheAuditLog(): array
    {
        return DB::table('audit_logs')->where('action', 'privacy.formerly_closed_accounts_cleared')->orderBy('id')->pluck('after')->map(static fn (string $after): array => json_decode($after, true))->all();
    }
}
