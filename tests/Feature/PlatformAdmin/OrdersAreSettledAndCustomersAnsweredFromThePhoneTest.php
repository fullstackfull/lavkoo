<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\Management\PlatformCustomerAnswers;
use App\Services\PlatformAdmin\Management\PlatformOfflinePayments;
use App\Services\PlatformAdmin\Management\PlatformOrderEnding;
use App\Services\PlatformAdmin\Management\PlatformOrderRider;
use App\Services\PlatformAdmin\Management\PlatformOrderSteps;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DoesDailyManagement;
use Tests\Support\RendersAnswersToFiles;

/**
 * The five acts the owner opened for the phone: an order is delivered or called off, its rider is appointed, a transfer is confirmed, a customer is answered.
 * Each is shut until a grant names its own key, asks for a fresh second factor, stays in its market and leaves one line on the trail; and no order is
 * delivered or paid here before somebody confirmed money that is not cash.
 */
class OrdersAreSettledAndCustomersAnsweredFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;
    use RendersAnswersToFiles;

    private const DIRECTORY = __DIR__ . '/../../../docs/gcc/platform-admin-fixtures/settling';

    private const REBUILD = 'PLATFORM_ADMIN_FIXTURES_REBUILD';

    private const RIDER = 31;

    private const RIDER_OF_A_SHOP = 32;

    private const RIDER_AT_HOME = 33;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildDailyManagementWorld();
        foreach (['referral_customers' => ['user_id', 'refer_by', 'delivered_notify'], 'offline_payments' => ['order_id', 'payment_info'], 'support_ticket_convs' => ['support_ticket_id', 'admin_id', 'customer_message', 'admin_message', 'position', 'attachment']] as $table => $columns) {
            if (!Schema::hasTable($table)) {
                Schema::create($table, function (Blueprint $made) use ($columns): void {
                    $made->id();
                    array_walk($columns, static fn (string $column) => $made->text($column)->nullable());
                    $made->timestamps();
                });
            }
        }
        $this->widen(table: 'delivery_men', columns: ['seller_id', 'is_active', 'f_name', 'l_name']);
        $this->widen(table: 'orders', columns: ['seller_id', 'seller_is', 'shipping_responsibility', 'delivery_type', 'delivery_service_name', 'deliveryman_assigned_at', 'payment_note']);
        $this->widen(table: 'support_tickets', columns: ['attachment']);
        foreach ([[self::RIDER, 0, 1, 'Sami'], [self::RIDER_OF_A_SHOP, 9, 1, 'Nabil'], [self::RIDER_AT_HOME, 0, 0, 'Fadi']] as [$id, $shop, $isAtWork, $name]) {
            DB::table('delivery_men')->insert(['id' => $id, 'seller_id' => $shop, 'is_active' => $isAtWork, 'f_name' => $name, 'l_name' => 'Hadi']);
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool}> the act, its capability, its line on the trail, and whether it weighs most */
    public static function acts(): array
    {
        return [
            'deliver' => ['deliver', 'order_delivery', 'order_delivery.record', true],
            'cancel' => ['cancel', 'order_cancellation', 'order_cancellation.record', true],
            'rider' => ['rider', 'rider_appointment', 'order_rider.appoint', false],
            'payment' => ['payment', 'offline_payments', 'offline_payment.confirm', true],
            'answer' => ['answer', 'customer_answers', 'customer_answers.write', false],
        ];
    }

    #[DataProvider('acts')]
    public function test_an_act_is_done_with_its_own_key_alone_and_is_one_line_of_the_trail(string $act, string $capability, string $line): void
    {
        $operator = $this->operator(capabilities: [$capability]);

        $this->ask(act: $act, token: $operator['token'])->assertOk();
        $this->do(act: $act, token: $operator['token'])->assertOk();

        $kept = DB::table('platform_admin_audit_logs')->where('action', $line)->get();
        $this->assertSame([[$operator['admin']['id'], self::MANAGED_MARKET]], $kept->map(static fn (object $row): array => [(int) $row->admin_id, $row->market])->all());
        $this->assertContains($capability, PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT, 'nobody holds it until somebody gives it');
        $this->assertNull(auth('admin')->user());
    }

    #[DataProvider('acts')]
    public function test_it_is_shut_without_its_key_at_level_one_in_another_market_and_to_a_role_the_panel_would_refuse(string $act, string $capability): void
    {
        DB::table('admin_roles')->insert(['id' => 40, 'name' => 'Reports only', 'module_access' => json_encode(['report']), 'status' => 1]);
        $act !== 'payment' || $this->transfer();
        $before = $this->everything();

        foreach ([
            [$this->operator(capabilities: array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [$capability]))), 403, 'capability_not_allowed'],
            [$this->operator(level: PlatformAdminGrant::LEVEL_MONITOR), 403, 'level_not_allowed'],
            [$this->operator(countries: ['SA']), $act === 'answer' ? 403 : 404, $act === 'answer' ? 'market_not_allowed' : 'order_not_found'],
            [$this->operator(adminOverrides: ['admin_role_id' => 40]), 403, 'panel_permission_missing'],
        ] as [$operator, $status, $code]) {
            foreach (['ask', 'do'] as $how) {
                $this->{$how}(act: $act, token: $operator['token'])->assertStatus($status)->assertJsonPath('errors.0.code', $code);
            }
        }
        $this->assertSame($before, $this->everything());
    }

    #[DataProvider('acts')]
    public function test_it_waits_for_a_fresh_second_factor_and_for_a_fresher_one_where_money_or_stock_moves(string $act, string $capability, string $line, bool $isWeighty): void
    {
        config(['gcc.platform_admin.mfa.required' => true]);
        $long = $this->operator(tokenOverrides: ['mfa_method' => 'totp'])['token'];
        $threeMinutes = $this->operator(tokenOverrides: ['mfa_method' => 'totp', 'stepped_up_at' => now()->subMinutes(3)])['token'];

        $this->do(act: $act, token: $long)->assertForbidden()->assertJsonPath('errors.0.code', 'step_up_required');
        $answer = $this->do(act: $act, token: $threeMinutes);
        $isWeighty ? $answer->assertForbidden()->assertJsonPath('errors.0.code', 'step_up_required') : $answer->assertOk();
    }

    public function test_an_order_that_is_not_cash_is_delivered_only_after_its_money_was_confirmed(): void
    {
        $token = $this->operator()['token'];

        foreach (['offline_payment', 'some_gateway'] as $method) {
            $this->order(['payment_method' => $method, 'order_status' => 'out_for_delivery']);
            $this->ask(act: 'deliver', token: $token)->assertOk()->assertJsonPath('data.is_possible', false)->assertJsonPath('data.why_not', PlatformOrderEnding::MONEY_NOT_CONFIRMED);
            $this->send(token: $token, path: 'orders/' . self::ORDER . '/delivery', body: ['from' => 'out_for_delivery'], market: null)->assertConflict()->assertJsonPath('errors.0.reason', PlatformOrderEnding::MONEY_NOT_CONFIRMED);
            $this->assertSame(['out_for_delivery', 'unpaid'], $this->standing());
        }

        $this->order(['payment_status' => 'paid']);
        $this->send(token: $token, path: 'orders/' . self::ORDER . '/delivery', body: ['from' => 'out_for_delivery'], market: null)->assertOk()->assertJsonPath('data.status', 'delivered');
        $this->assertSame(['delivered', 'paid'], $this->standing());
    }

    public function test_an_order_whose_money_was_received_is_not_called_off_from_the_phone_and_one_that_moved_is_not_ended_blindly(): void
    {
        $token = $this->operator()['token'];

        $this->order(['payment_status' => 'paid', 'payment_method' => 'some_gateway']);
        $this->do(act: 'cancel', token: $token)->assertConflict()->assertJsonPath('errors.0.reason', PlatformOrderEnding::MONEY_WOULD_GO_BACK);

        $this->order(['payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery', 'order_status' => 'processing']);
        foreach (['cancel', 'deliver'] as $act) {
            $this->do(act: $act, token: $token)->assertConflict()->assertJsonPath('errors.0.reason', PlatformOrderSteps::STATUS_CHANGED);
        }
        $this->assertSame(['processing', 'unpaid'], $this->standing());

        $this->order(['order_status' => 'canceled']);
        $this->ask(act: 'deliver', token: $token)->assertOk()->assertJsonPath('data.why_not', PlatformOrderEnding::IS_OVER);
    }

    public function test_a_transfer_is_confirmed_with_what_the_operator_read_and_never_twice(): void
    {
        $token = $this->operator()['token'];
        $this->transfer();
        $read = $this->ask(act: 'payment', token: $token)->assertOk()->json('data');
        $this->assertSame([['name' => 'Reference', 'value' => 'TR-55']], $read['said']);

        $this->order(['order_amount' => 99]);
        $this->send(token: $token, path: 'orders/' . self::ORDER . '/offline-payment', body: ['stamp' => $read['stamp']], market: null)->assertConflict()->assertJsonPath('errors.0.code', 'order_payment_changed');
        $this->assertSame('unpaid', $this->standing()[1]);

        $this->do(act: 'payment', token: $token)->assertOk()->assertJsonPath('data.is_paid', true);
        $this->assertSame(['pending', 'paid'], $this->standing());
        $this->do(act: 'payment', token: $token)->assertConflict()->assertJsonPath('errors.0.reason', PlatformOfflinePayments::ALREADY_CONFIRMED);

        $this->order(['payment_status' => 'unpaid', 'payment_method' => 'some_gateway']);
        $this->do(act: 'payment', token: $token)->assertConflict()->assertJsonPath('errors.0.reason', PlatformOfflinePayments::NOT_A_TRANSFER);
        $this->assertSame('unpaid', $this->standing()[1]);
    }

    public function test_only_a_rider_the_panel_offers_for_the_order_is_appointed(): void
    {
        $token = $this->operator()['token'];

        $this->ask(act: 'rider', token: $token)->assertOk()->assertJsonPath('data.riders', [['id' => self::RIDER, 'name' => 'Sami Hadi']]);
        foreach ([self::RIDER_OF_A_SHOP, self::RIDER_AT_HOME, 4242] as $rider) {
            $this->send(token: $token, path: 'orders/' . self::ORDER . '/rider', body: ['rider_id' => $rider, 'seen' => 0], market: null)->assertConflict()->assertJsonPath('errors.0.reason', PlatformOrderRider::NOT_A_RIDER_OF_IT);
        }
        $this->order(['delivery_man_id' => 77]);
        $this->do(act: 'rider', token: $token)->assertConflict()->assertJsonPath('errors.0.reason', PlatformOrderRider::RIDER_CHANGED);
        $this->order(['delivery_man_id' => null, 'delivery_type' => 'third_party_delivery']);
        $this->do(act: 'rider', token: $token)->assertConflict()->assertJsonPath('errors.0.reason', PlatformOrderRider::COMPANY_CARRIES_IT);
    }

    public function test_an_answer_reaches_the_conversation_the_customer_reads_and_nobody_answers_past_a_newer_letter(): void
    {
        $operator = $this->operator();
        DB::table('support_tickets')->where('id', $this->issue)->update(['status' => 'close']);

        $said = $this->do(act: 'answer', token: $operator['token'])->assertOk()->json('data');
        $this->assertSame([['customer', 'Written by the customer'], ['desk', 'It is on its way']], array_map(static fn (array $line): array => [$line['by'], $line['text']], $said['lines']));
        $kept = DB::table('support_ticket_convs')->sole();
        $this->assertSame([$operator['admin']['id'], 'open'], [(int) $kept->admin_id, DB::table('support_tickets')->where('id', $this->issue)->value('status')]);
        $this->assertStringNotContainsString('on its way', DB::table('platform_admin_audit_logs')->get()->toJson(), 'the trail holds no word that was written');

        $this->do(act: 'answer', token: $operator['token'])->assertConflict()->assertJsonPath('errors.0.code', 'support_issue_changed');
        $this->send(token: $operator['token'], path: "support-issues/{$this->issue}/answers", body: ['text' => str_repeat('a', PlatformCustomerAnswers::LONGEST + 1), 'seen' => $said['last_id']], market: null)->assertUnprocessable();
        $this->assertSame(1, DB::table('support_ticket_convs')->count());
    }

    /** The app draws its screens from these files. */
    public function test_the_readings_answer_what_the_committed_files_say(): void
    {
        $this->travelTo('2026-11-17 12:00:00');
        $this->withHeader('Accept-Language', 'en');
        $token = $this->operator()['token'];
        DB::table('support_tickets')->where('id', $this->issue)->update(['created_at' => now()->subHours(5)]);
        foreach (['deliver' => 'order_delivery', 'cancel' => 'order_cancellation', 'rider' => 'order_rider', 'answer' => 'customer_answers', 'payment' => 'offline_payment'] as $act => $name) {
            $this->fixture($name, $this->ask(act: $act, token: $token)->assertOk());
        }
    }

    private function ask(string $act, string $token): TestResponse
    {
        $act !== 'payment' || $this->transfer();

        return $this->read(token: $token, path: $this->pathOf(act: $act), query: []);
    }

    private function do(string $act, string $token): TestResponse
    {
        return $this->send(token: $token, path: $this->pathOf(act: $act), body: match ($act) {
            'deliver', 'cancel' => ['from' => 'pending'],
            'rider' => ['rider_id' => self::RIDER, 'seen' => 0],
            'payment' => ['stamp' => $this->stampOfThePayment()],
            'answer' => ['text' => 'It is on its way', 'seen' => 0],
        }, market: null);
    }

    private function pathOf(string $act): string
    {
        return match ($act) {
            'deliver' => 'orders/' . self::ORDER . '/delivery',
            'cancel' => 'orders/' . self::ORDER . '/cancellation',
            'rider' => 'orders/' . self::ORDER . '/rider',
            'payment' => 'orders/' . self::ORDER . '/offline-payment',
            'answer' => "support-issues/{$this->issue}/answers",
        };
    }

    private function stampOfThePayment(): string
    {
        DB::table('offline_payments')->exists() || $this->transfer();
        $reader = $this->operator(tokenOverrides: ['mfa_method' => 'totp'])['token'];

        return $this->read(token: $reader, path: $this->pathOf(act: 'payment'), query: [])->assertOk()->json('data.stamp');
    }

    private function transfer(): void
    {
        $this->order(['payment_method' => 'offline_payment']);
        DB::table('offline_payments')->updateOrInsert(['order_id' => self::ORDER], ['payment_info' => json_encode(['reference' => 'TR-55'])]);
    }

    /** @param array<string, mixed> $facts */
    private function order(array $facts): void
    {
        DB::table('orders')->where('id', self::ORDER)->update($facts);
    }

    /** @return array{0: string, 1: string} */
    private function standing(): array
    {
        $order = DB::table('orders')->find(self::ORDER);

        return [$order->order_status, $order->payment_status];
    }

    private function everything(): string
    {
        return json_encode(array_map(static fn (string $table): array => DB::table($table)->get()->all(), ['orders', 'order_details', 'order_status_histories', 'support_tickets', 'support_ticket_convs']));
    }
}
