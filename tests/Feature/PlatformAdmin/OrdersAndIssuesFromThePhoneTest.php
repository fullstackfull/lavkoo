<?php

namespace Tests\Feature\PlatformAdmin;

use App\Services\PlatformAdmin\Management\PlatformOrderSteps;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DoesDailyManagement;

/**
 * The day-to-day of an order and of a support issue from the phone (F-036): an order goes forward through the steps before its delivery and nowhere else,
 * and an issue is closed or opened again. What settles money -- delivered, returned, cancelled, failed -- is not offered and is refused by name.
 */
class OrdersAndIssuesFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildDailyManagementWorld();
        $this->token = $this->operator()['token'];
    }

    public function test_an_order_says_where_it_stands_and_the_steps_ahead_of_it(): void
    {
        foreach ([
            'pending' => ['confirmed', 'processing', 'out_for_delivery'],
            'processing' => ['out_for_delivery'],
            'out_for_delivery' => [],
            'delivered' => [],
            'canceled' => [],
            'returned' => [],
            'failed' => [],
        ] as $status => $next) {
            DB::table('orders')->where('id', self::ORDER)->update(['order_status' => $status]);

            $answer = $this->read(token: $this->token, path: 'orders/' . self::ORDER . '/step', query: [])->assertOk()->json('data');
            $this->assertSame(['id' => self::ORDER, 'market' => 'KW', 'status' => $status, 'next' => $next], $answer);
        }
    }

    public function test_a_step_forward_is_the_panels_own_with_its_line_in_the_history_of_the_order(): void
    {
        $operator = $this->operator();

        $this->send(token: $operator['token'], path: 'orders/' . self::ORDER . '/step', body: ['from' => 'pending', 'to' => 'confirmed'], market: null)
            ->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.next', ['processing', 'out_for_delivery']);

        $order = DB::table('orders')->find(self::ORDER);
        $this->assertSame(['confirmed', 'unpaid'], [$order->order_status, $order->payment_status]);
        $history = DB::table('order_status_histories')->where('order_id', self::ORDER)->first();
        $this->assertSame(['confirmed', 'admin'], [$history->status, $history->user_type], 'the line the panel writes; WHICH employee it was is on the trail of this API');
        $this->assertNull(auth('admin')->user(), 'the employee was named to the panel for one act and not left there');
    }

    /** @return array<string, array{0: string, 1: string, 2: int}> */
    public static function stepsThatAreRefused(): array
    {
        return [
            'delivered' => ['pending', 'delivered', 422],
            'cancelled' => ['pending', 'canceled', 422],
            'returned' => ['pending', 'returned', 422],
            'failed' => ['pending', 'failed', 422],
            'backwards' => ['processing', 'confirmed', 409],
            'to where it stands' => ['processing', 'processing', 409],
            'from where it no longer stands' => ['pending', 'confirmed', 409],
        ];
    }

    #[DataProvider('stepsThatAreRefused')]
    public function test_a_step_that_is_not_one_is_refused_and_the_order_stays(string $from, string $to, int $status): void
    {
        DB::table('orders')->where('id', self::ORDER)->update(['order_status' => 'processing']);

        $this->send(token: $this->token, path: 'orders/' . self::ORDER . '/step', body: ['from' => $from, 'to' => $to], market: null)->assertStatus($status);

        $this->assertSame('processing', DB::table('orders')->where('id', self::ORDER)->value('order_status'));
        $this->assertSame(0, DB::table('order_status_histories')->count());
    }

    public function test_an_order_somebody_moved_meanwhile_is_answered_with_where_it_stands_now(): void
    {
        DB::table('orders')->where('id', self::ORDER)->update(['order_status' => 'processing']);

        $this->send(token: $this->token, path: 'orders/' . self::ORDER . '/step', body: ['from' => 'pending', 'to' => 'confirmed'], market: null)
            ->assertConflict()->assertJsonPath('errors.0.reason', PlatformOrderSteps::STATUS_CHANGED)->assertJsonPath('errors.0.status', 'processing');
    }

    /** The panel does not move an order whose customer is no longer there to be told; that sentence is the panel's and it is what the phone is answered. */
    public function test_what_the_panel_refuses_is_refused_with_its_own_sentence(): void
    {
        DB::table('orders')->where('id', self::ORDER)->update(['is_guest' => false, 'customer_id' => 4242]);

        $refused = $this->send(token: $this->token, path: 'orders/' . self::ORDER . '/step', body: ['from' => 'pending', 'to' => 'confirmed'], market: null)->assertConflict();

        $this->assertStringContainsStringIgnoringCase('account', (string) $refused->json('errors.0.reason'));
        $this->assertSame('pending', DB::table('orders')->where('id', self::ORDER)->value('order_status'));
    }

    public function test_an_order_that_is_not_there_and_one_of_another_market_are_not_moved(): void
    {
        DB::table('orders')->insert(['id' => 7001, 'customer_id' => 1, 'order_status' => 'pending', 'storefront_country' => 'SA', 'created_at' => now(), 'updated_at' => now()]);

        foreach (['read', 'send'] as $how) {
            $ask = fn (int $id) => $how === 'read'
                ? $this->read(token: $this->token, path: "orders/{$id}/step", query: [])
                : $this->send(token: $this->token, path: "orders/{$id}/step", body: ['from' => 'pending', 'to' => 'confirmed'], market: null);
            $ask(999)->assertNotFound()->assertJsonPath('errors.0.code', 'order_not_found');
            $ask(7001)->assertForbidden()->assertJsonPath('errors.0.code', 'market_not_allowed');
        }
        $this->assertSame('pending', DB::table('orders')->where('id', 7001)->value('order_status'));
    }

    public function test_an_issue_is_closed_and_opened_again_and_its_words_are_left_alone(): void
    {
        $before = array_diff_key((array) DB::table('support_tickets')->find($this->issue), ['status' => 1, 'updated_at' => 1]);

        foreach (['close', 'open'] as $status) {
            $this->send(token: $this->token, path: "support-issues/{$this->issue}/status", body: ['status' => $status], market: null)->assertOk()->assertJsonPath('data.to', $status);
            $this->assertSame($status, DB::table('support_tickets')->where('id', $this->issue)->value('status'));
        }

        $this->assertSame($before, array_diff_key((array) DB::table('support_tickets')->find($this->issue), ['status' => 1, 'updated_at' => 1]));
        $this->send(token: $this->token, path: "support-issues/{$this->issue}/status", body: ['status' => 'deleted'], market: null)->assertStatus(422);
        $this->send(token: $this->token, path: 'support-issues/999/status', body: ['status' => 'close'], market: null)->assertNotFound();
    }

    public function test_what_a_market_lacks_is_read_and_opens_nothing(): void
    {
        $countries = config('gcc.storefronts.countries');
        $answer = $this->read(token: $this->operator(level: 1, capabilities: ['market_readiness'])['token'], path: 'market-readiness')->assertOk();

        $this->assertNotEmpty($answer->json('data'));
        $this->assertSame(['requirement', 'is_met'], array_keys($answer->json('data.0')));
        $this->assertContains(false, array_column($answer->json('data'), 'is_met'), 'a market with nothing prepared lacks something');
        $this->assertSame($countries, config('gcc.storefronts.countries'));
        $this->read(token: $this->operator()['token'], path: 'market-readiness', query: ['market' => 'all'])->assertStatus(422)->assertJsonPath('errors.0.code', 'one_market_only');
        $this->read(token: $this->operator(capabilities: ['markets'])['token'], path: 'market-readiness')->assertForbidden();
        $this->read(token: $this->operator()['token'], path: 'market-readiness', query: ['market' => 'SA'])->assertForbidden()->assertJsonPath('errors.0.code', 'market_not_allowed');
    }
}
