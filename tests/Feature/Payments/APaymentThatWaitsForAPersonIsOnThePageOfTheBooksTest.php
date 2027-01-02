<?php

namespace Tests\Feature\Payments;

use App\Console\ScheduleDefinition;
use App\Exceptions\PaidBasketCannotBeOrderedException;
use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Marketplace\ReconciliationService;
use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\ChecksOfTheMoney;
use App\Services\Payments\DifferencesOfACheck;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\GatewayStatementFile;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\DrivesTheWebsitesPaymentPage;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\PaysAtAnHonestGateway;

/**
 * The page of the books shows what the machine could not finish: each payment that waits for a person with what can be done about it, how the last run of
 * every check of the money ended, and a gateway's own statement beside what the shop recorded.
 */
class APaymentThatWaitsForAPersonIsOnThePageOfTheBooksTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStaffScopeWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use DrivesTheWebsitesPaymentPage;
    use KeepsOrderDebugLogClean;
    use PaysAtAnHonestGateway {
        BuildsStorefrontMoneyWorld::inStorefront insteadof PaysAtAnHonestGateway;
    }

    private const PAGE = '/admin/marketplace/reconciliation';

    private const MASTER = 1;

    private const HOLDS_THE_MARKETPLACE = 5;

    private const HOLDS_THE_ORDERS_ONLY = 6;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberOrderDebugLog();
        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting('decimal_point_settings', '2');
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->openTheGateways();
        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();
        $this->buildStaffAdminTables();
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        // What the books say of themselves is another test's; the page looks up the settlements they name.
        Schema::dropIfExists('vendor_settlements');
        Schema::create('vendor_settlements', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 64);
            $table->string('currency', 3)->nullable();
        });
        $this->mock(ReconciliationService::class, fn (MockInterface $books) => $books->shouldReceive(['run' => [], 'isClean' => true]));

        $this->customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $this->customer, country: 'SA', productId: 1);
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    public function test_a_payment_without_its_order_is_listed_with_why_and_can_be_tried_again(): void
    {
        $case = $this->aPaymentWhoseProductIsAway();
        $this->asTheAdministration();

        $page = $this->thePage();
        $this->assertStringContainsString(translate('a_product_of_the_basket_is_not_in_the_shop_any_more'), $page);
        $this->assertStringContainsString(PaymentRequest::query()->value('transaction_id'), $page);

        $this->post(self::PAGE . "/payments/{$case->id}/try-again")->assertRedirect();
        $this->assertSame(0, DB::table('orders')->count(), 'the product is still away');

        Schema::disableForeignKeyConstraints();
        DB::table('products')->where('id', 1001)->update(['id' => 1]);
        $this->post(self::PAGE . "/payments/{$case->id}/try-again")->assertRedirect();

        $this->assertSame('paid', DB::table('orders')->sole()->payment_status);
        $this->assertSame(PaymentFollowUp::CLOSED, $case->refresh()->state);
        $this->assertStringContainsString(translate('every_payment_has_its_order'), $this->thePage());
    }

    public function test_only_a_person_orders_a_basket_again_that_was_ordered_another_way(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        $this->travel(1)->minutes();
        $this->asCustomer($this->customer)->withHeader('X-Storefront', 'SA')
            ->getJson('/api/v1/customer/order/place?address_id=' . $this->makeLegacyAddress(customerId: $this->customer->id)->id)
            ->assertOk();
        $this->theCustomerPaysAt(self::PAYTABS, $start);
        $case = PaymentFollowUp::query()->openCases()->sole();
        $this->assertSame(PaidBasketCannotBeOrderedException::ORDERED_ANOTHER_WAY, $case->reason);

        $this->asTheAdministration();
        $this->assertStringContainsString(translate('order_it_all_the_same'), $this->thePage());
        $this->post(self::PAGE . "/payments/{$case->id}/try-again")->assertRedirect();

        $this->assertEqualsCanonicalizing(['unpaid', 'paid'], DB::table('orders')->pluck('payment_status')->all());
        $this->assertSame(PaymentFollowUp::CLOSED, $case->refresh()->state);
    }

    public function test_a_case_is_closed_with_a_note_and_never_without_one(): void
    {
        $case = $this->aPaymentWhoseProductIsAway();
        $this->asTheAdministration();

        $this->from(self::PAGE)->post(self::PAGE . "/payments/{$case->id}/close")->assertSessionHasErrors('note');
        $this->assertTrue($case->refresh()->isOpen());

        $this->post(self::PAGE . "/payments/{$case->id}/close", ['note' => 'Given back at the bank.'])->assertRedirect();
        $this->assertSame([PaymentFollowUp::CLOSED, 'Given back at the bank.', 1], [$case->refresh()->state, $case->note, (int) $case->closed_by]);
        $this->post(self::PAGE . "/payments/{$case->id}/close", ['note' => 'Again.'])->assertRedirect();
        $this->post(self::PAGE . "/payments/{$case->id}/try-again")->assertRedirect();
        $this->assertSame(['Given back at the bank.', 0], [$case->refresh()->note, DB::table('orders')->count()], 'pressed again, it is done already');
    }

    public function test_another_attempt_never_orders_the_basket_of_today_for_a_payment_that_kept_none(): void
    {
        $case = $this->aPaymentThatKeptNoBasket();
        $this->asTheAdministration();

        $page = $this->thePage();
        $this->assertStringContainsString(translate('the_basket_that_was_paid_for_was_not_kept'), $page);
        $this->assertStringContainsString('1 × Something else', $page);
        $this->assertStringNotContainsString("/payments/{$case->id}/try-again", $page);
        $this->assertSame(1, DB::table('carts')->count(), 'looking writes nothing');

        $this->post(self::PAGE . "/payments/{$case->id}/try-again")->assertRedirect();

        $this->assertSame([0, 1], [DB::table('orders')->count(), DB::table('carts')->count()]);
        $this->assertTrue($case->refresh()->isOpen());
    }

    public function test_a_person_orders_the_goods_they_were_shown_and_nothing_that_came_into_the_basket_since(): void
    {
        $case = $this->aPaymentThatKeptNoBasket();
        $this->asTheAdministration();
        $door = self::PAGE . "/payments/{$case->id}/todays-basket";
        $this->from(self::PAGE)->post($door)->assertSessionHasErrors('seen');

        preg_match('/name="seen" value="([0-9a-f]{64})"/', $this->thePage(), $seen);
        DB::table('carts')->update(['quantity' => 3]);
        $this->post($door, ['seen' => $seen[1]])->assertRedirect();
        $this->assertSame(0, DB::table('orders')->count(), 'it is not the basket they saw');

        DB::table('carts')->update(['quantity' => 1]);
        $this->post($door, ['seen' => $seen[1]])->assertRedirect();
        $this->post($door, ['seen' => $seen[1]])->assertRedirect();

        $order = DB::table('orders')->sole();
        $this->assertEquals([85.0, 'paid', $this->customer->id], [(float) $order->order_amount, $order->payment_status, $order->customer_id]);
        $this->assertSame([7], DB::table('order_details')->pluck('product_id')->map(intval(...))->all());
        $this->assertSame([PaymentFollowUp::OVER, 125.0, 85.0], [$case->refresh()->state, $case->paid_amount, $case->ordered_amount]);
        $page = $this->thePage();
        $this->assertStringContainsString(translate('more_was_paid_than_the_order_costs'), $page);
        $this->assertStringNotContainsString($door, $page);
    }

    public function test_an_employee_without_the_module_does_none_of_it(): void
    {
        $case = $this->aPaymentWhoseProductIsAway();
        $this->forgetTheCustomer();
        $this->signInAsStaff(self::HOLDS_THE_ORDERS_ONLY);

        foreach (["{$case->id}/try-again", "{$case->id}/todays-basket", "{$case->id}/close", 'follow-up', 'statement'] as $door) {
            $this->post(self::PAGE . '/payments/' . $door, ['note' => 'x']);
        }

        $this->assertTrue($case->refresh()->isOpen());
        $this->assertDatabaseMissing('business_settings', ['type' => FollowsUpPayments::SWITCH]);
    }

    public function test_an_employee_of_another_country_sees_neither_the_payment_nor_a_statement(): void
    {
        $case = $this->aPaymentWhoseProductIsAway();
        (require database_path('migrations/2027_03_09_110000_add_storefront_country_to_payment_requests_table.php'))->up();
        PaymentRequest::query()->update(['storefront_country' => 'SA']);
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        $this->forgetTheCustomer();

        foreach (['AE' => 404, 'SA' => 302] as $country => $answer) {
            DB::table('admin_country_scopes')->delete();
            $this->giveCountries(self::HOLDS_THE_MARKETPLACE, [$country]);
            $this->signInAsStaff(self::HOLDS_THE_MARKETPLACE);

            $this->assertSame($answer === 302, str_contains($this->thePage(), "/payments/{$case->id}/try-again"), $country);
            $this->post(self::PAGE . "/payments/{$case->id}/try-again")->assertStatus($answer);
            $this->compare("reference,amount,currency\n")->assertNotFound();
        }
    }

    /** The books are of every country at once: whether they agree is said to everybody, and whose figure is wrong and by how much only to who sees every country. */
    public function test_an_employee_of_some_countries_is_not_told_which_figure_of_the_books_differs(): void
    {
        $this->partialMock(ReconciliationService::class, static fn ($books) => $books->shouldReceive('run')->andReturn([
            ['key' => 'settlement_integrity', 'label' => 'Settlements', 'checked' => 1, 'discrepancies' => [['ref' => 'settlement SET-WRONG (gross)', 'expected' => 10, 'actual' => 7, 'delta' => -3]]],
        ]));
        (require database_path('migrations/2027_03_09_110000_add_storefront_country_to_payment_requests_table.php'))->up();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        $this->forgetTheCustomer();
        $this->signInAsStaff(self::HOLDS_THE_MARKETPLACE);
        $this->assertStringContainsString('SET-WRONG', $this->thePage());

        $this->giveCountries(self::HOLDS_THE_MARKETPLACE, ['SA']);
        $this->signInAsStaff(self::HOLDS_THE_MARKETPLACE);
        $page = $this->thePage();
        $this->assertStringContainsString('k-pair is-two', $page);
        $this->assertStringNotContainsString('SET-WRONG', $page);
    }

    public function test_a_statement_is_compared_with_the_payments_of_its_own_period_and_nothing_is_written(): void
    {
        foreach ([['T-same', 50, 1], ['T-other-amount', 70, 1], ['T-not-in-it', 20, 1], ['T-long-ago', 90, 60]] as [$reference, $amount, $daysAgo]) {
            $this->aSettledPayment(reference: $reference, amount: $amount, at: now()->subDays($daysAgo));
        }
        $this->asTheAdministration();
        $before = PaymentRequest::query()->orderBy('id')->get()->toArray();

        $found = $this->compare("Transaction ID,Amount,Currency\nT-same,50.00,SAR\nT-other-amount,71.00,SAR\nT-unknown,10,SAR\n")
            ->assertOk()->original->getData()['statement'];

        $this->assertSame(['T-unknown'], array_column($found['in_the_statement_only'], 'reference'));
        $this->assertSame(['T-not-in-it'], array_column($found['recorded_only'], 'reference'), 'one of another period is not missing from this statement');
        $this->assertSame(['T-other-amount'], array_column($found['amount_differs'], 'reference'));
        $this->assertSame(1, $found['per_market']['platform|SAR']['matched']);
        $this->assertSame($before, PaymentRequest::query()->orderBy('id')->get()->toArray());
    }

    public function test_a_line_of_a_payment_settled_before_the_period_is_still_matched(): void
    {
        $this->aSettledPayment(reference: 'T-long-ago', amount: 90, at: now()->subDays(60));
        $this->asTheAdministration();

        $found = $this->compare("reference,amount_cents,currency\nT-long-ago,9000,SAR\n")->assertOk()->original->getData()['statement'];

        $this->assertSame([[], [], 1], [$found['in_the_statement_only'], $found['recorded_only'], $found['per_market']['platform|SAR']['matched']]);
    }

    /** @return array<string, array{string, string}> a file as gateways and spreadsheets write it, and the amount its first line means */
    public static function filesOfOneLine(): array
    {
        $plain = "Transaction ID,Amount,Currency\n";

        return [
            'thousands with a comma' => [$plain . "T-same,\"1,250.00\",SAR\n", '1250.00'],
            'thousands with a point' => ["Transaction ID;Amount;Currency\nT-same;1.250,00;SAR\n", '1250.00'],
            'a comma before the coins' => ["Transaction ID;Amount;Currency\nT-same;1250,5;SAR\n", '1250.5'],
            'a tab between the columns' => ["Transaction ID\tAmount\tCurrency\r\nT-same\t1250\tSAR\r\n", '1250'],
            'what the other lines say' => [$plain . "T-same,\"1,250\",SAR\nT-2,12.50,SAR\n", '1250'],
            'a dinar has three places' => [$plain . "T-same,1.250,KWD\n", '1.250'],
            'the currency beside the figure' => [$plain . "T-same,1250.00 SAR,SAR\n", '1250.00'],
            'a title above the names' => ["Settlement report\n\nPeriod,2027\n" . $plain . "T-same,1250.00,SAR\n", '1250.00'],
            'text that must stay text' => [$plain . "\"=\"\"T-same\"\"\",1250.00,sar\n", '1250.00'],
            'two bytes a letter' => ["\xFF\xFE" . mb_convert_encoding("Transaction ID\tAmount\tCurrency\nT-same\t1250.00\tSAR\n", 'UTF-16LE', 'UTF-8'), '1250.00'],
            'two bytes a letter without a mark' => [mb_convert_encoding($plain . "T-same,1250.00,SAR\n", 'UTF-16BE', 'UTF-8'), '1250.00'],
            'in the smallest coin' => ["reference,amount_cents,currency\nT-same,\"125,000\",SAR\n", '1250'],
        ];
    }

    #[DataProvider('filesOfOneLine')]
    public function test_a_file_is_read_as_it_was_meant(string $file, string $amount): void
    {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'statement'), $file);
        $first = GatewayStatementFile::read(file: $path)[0] ?? null;
        unlink($path);

        $this->assertSame(['T-same', $amount], [$first['reference'] ?? null, $first['amount'] ?? null]);
        $this->assertContains($first['currency'], ['SAR', 'KWD']);
    }

    /** @return array<string, array{string}> */
    public static function figuresNobodyCanTell(): array
    {
        return ['thousands or coins' => ['1.250'], 'thousands or coins with a comma' => ['1,250'], 'a word' => ['none'], 'nothing' => [''], 'in brackets' => ['(12.00)'], 'two points' => ['12.50.00']];
    }

    /** Never a guess and never nothing: the line is named, and its payment is said to be neither missing nor right. */
    #[DataProvider('figuresNobodyCanTell')]
    public function test_a_figure_nobody_can_tell_is_named_and_not_compared(string $written): void
    {
        $this->aSettledPayment(reference: 'T-unclear', amount: 1250, at: now()->subDay());
        $this->asTheAdministration();

        $answer = $this->compare("Transaction ID,Amount,Currency\nT-unclear,\"{$written}\",SAR\n")->assertOk();

        $found = $answer->original->getData()['statement'];
        $this->assertSame([['line' => 2, 'reference' => 'T-unclear', 'written' => $written, 'currency' => 'SAR']], $found['not_read']);
        $this->assertSame([[], [], [], []], [$found['per_market'], $found['recorded_only'], $found['in_the_statement_only'], $found['amount_differs']]);
        $this->assertStringContainsString(translate('these_lines_were_not_compared'), $answer->getContent());
    }

    public function test_a_file_that_names_no_column_is_refused_in_words(): void
    {
        $this->asTheAdministration();

        $this->compare("a,b,c\n1,2,3\n")->assertRedirect(self::PAGE);
    }

    public function test_the_page_says_how_the_last_run_of_every_check_ended(): void
    {
        $this->theMonitoringWritesDownItsRuns();
        $runs = DB::connection(config('monitoring.connection'))->table('monitoring_scheduled_runs');
        $runs->insert(['task' => ChecksOfTheMoney::ORDERS, 'status' => 'success', 'started_at' => '2027-01-01 01:20:00', 'output' => 'an older run']);
        $runs->insert(['task' => ChecksOfTheMoney::ORDERS, 'status' => 'failed', 'started_at' => '2027-01-02 01:20:00', 'output' => 'E 3 orders differ']);
        $this->asTheAdministration();

        $page = $this->thePage();

        $this->assertStringContainsString('E 3 orders differ', $page);
        $this->assertStringNotContainsString('an older run', $page);
        $this->assertStringContainsString(translate('not_seen_yet'), $page, 'a check no run was seen of is not said to be well');
    }

    public function test_a_difference_that_warned_before_is_still_named_on_the_page_and_the_check_is_not_called_in_order(): void
    {
        Storage::fake('local');
        $this->theMonitoringWritesDownItsRuns();
        DB::connection(config('monitoring.connection'))->table('monitoring_scheduled_runs')->insert(['task' => ChecksOfTheMoney::ORDERS, 'status' => 'success', 'started_at' => '2027-01-02 01:20:00']);
        $found = new DifferencesOfACheck(check: ChecksOfTheMoney::ORDERS);
        $found->add('payments: a paid order with no captured payment', '731', 40.0);
        $found->remember();
        $this->asTheAdministration();

        $page = $this->thePage();

        $this->assertStringContainsString('731', $page);
        $this->assertStringContainsString(translate('nothing_new_since_the_last_run'), $page);
        $this->assertStringNotContainsString(translate('in_order'), $page);
    }

    public function test_the_checks_run_every_night_in_front_of_the_scheduler_so_that_a_difference_is_seen(): void
    {
        ScheduleDefinition::define($schedule = new Schedule());
        $events = collect($schedule->events());

        foreach ([ChecksOfTheMoney::ORDERS, ChecksOfTheMoney::TAX_ROWS, FollowsUpPayments::COMMAND] as $command) {
            $event = $events->first(fn ($event): bool => str_ends_with(str_replace("'", '', (string) $event->command), $command));
            $this->assertNotNull($event, $command);
            $this->assertFalse($event->runInBackground, $command);
        }
    }

    public function test_the_follow_up_is_switched_off_and_on_from_the_page(): void
    {
        $this->asTheAdministration();
        $this->post(self::PAGE . '/payments/follow-up')->assertRedirect();
        Cache::flush();
        $this->assertFalse(app(FollowsUpPayments::class)->isOn());

        $this->post(self::PAGE . '/payments/follow-up', ['status' => 1])->assertRedirect();
        Cache::flush();
        $this->assertTrue(app(FollowsUpPayments::class)->isOn());
    }

    private function aPaymentWhoseProductIsAway(): PaymentFollowUp
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        Schema::disableForeignKeyConstraints();
        DB::table('products')->where('id', 1)->update(['id' => 1001]);
        $this->theCustomerPaysAt(self::PAYTABS, $start);

        return PaymentFollowUp::query()->openCases()->sole();
    }

    private function aPaymentThatKeptNoBasket(): PaymentFollowUp
    {
        $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS)->assertOk();
        $payment = PaymentRequest::sole();
        $kept = json_decode($payment->additional_data, true);
        unset($kept[BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS]);
        $payment->update(['is_paid' => 1, 'transaction_id' => 'T-old', 'additional_data' => json_encode($kept)]);
        DB::table('products')->insert(['id' => 7, 'name' => 'Something else', 'slug' => 'something-else', 'unit_price' => 60] + (array) DB::table('products')->find(1));
        DB::table('carts')->update(['id' => 77, 'product_id' => 7, 'price' => 60, 'name' => 'Something else']);
        $this->travel(2)->days();
        $this->artisan(FollowsUpPayments::COMMAND)->assertSuccessful();

        return PaymentFollowUp::query()->openCases()->sole();
    }

    private function aSettledPayment(string $reference, float $amount, \DateTimeInterface $at): void
    {
        $this->travelTo($at, function () use ($reference, $amount): void {
            PaymentRequest::query()->create([
                'payer_id' => '1', 'payment_amount' => $amount, 'currency_code' => 'SAR', 'payment_method' => 'paytabs', 'success_hook' => 'digital_payment_success',
                'additional_data' => '{}', 'is_paid' => 1, 'transaction_id' => $reference, 'attribute' => 'order',
            ]);
        });
    }

    private function compare(string $csv): TestResponse
    {
        return $this->from(self::PAGE)->post(self::PAGE . '/payments/statement', [
            'gateway' => 'paytabs', 'from' => now()->subDays(7)->toDateString(), 'to' => now()->toDateString(),
            'statement' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
        ]);
    }

    private function thePage(): string
    {
        return (string) $this->get(self::PAGE)->assertOk()->getContent();
    }

    private function asTheAdministration(): void
    {
        $this->forgetTheCustomer();
        $this->signInAsStaff(self::MASTER);
    }

    private function forgetTheCustomer(): void
    {
        $this->flushHeaders();
        auth()->forgetGuards();
    }

    private function theMonitoringWritesDownItsRuns(): void
    {
        config(['monitoring.connection' => DB::getDefaultConnection()]);
        Schema::dropIfExists('monitoring_scheduled_runs');
        Schema::create('monitoring_scheduled_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('task', 190);
            $table->string('expression', 40)->nullable();
            $table->string('status', 20);
            $table->timestamp('started_at')->nullable();
            $table->text('output')->nullable();
            $table->text('error')->nullable();
        });
    }
}
