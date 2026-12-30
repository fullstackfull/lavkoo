<?php

namespace Tests\Feature\Payments;

use App\Events\OrderEditDuePaymentEvent;
use App\Models\PaymentRequest;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\PaymentStorefront;
use App\Services\Storefront\StorefrontContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;
use Tests\Feature\Storefront\OrderNotificationTestCase;
use Tests\Support\BuildsLedgerTables;
use Tests\Support\BuildsNotificationProfiles;

/**
 * M-780, the money half: what a gateway's confirmation sets off belongs to the storefront the payment was started in.
 *
 * A gateway reports back in a request of its own, which names no storefront and is served as the default one. The order hook has always been
 * run in the payment's storefront; a wallet top-up, the due payment of an edited order and the auction payments were run in the request's.
 * They all go through {@see PaymentStorefront::ofThePayment()} now, and this class is the proof: the real hook, the real event, the real
 * `jobs` table and a real worker that serves nobody, with only the mail transport captured.
 *
 * Kuwait is told apart from the default storefront by everything a customer could notice: its own mail account, Arabic rather than English,
 * dinars rather than riyals, and three decimals rather than two.
 */
class AConfirmedPaymentIsFinishedInItsOwnStorefrontTest extends OrderNotificationTestCase
{
    use BuildsLedgerTables;
    use BuildsNotificationProfiles;

    private const JOBS_MIGRATION = '2022_04_19_095926_create_jobs_table.php';

    private const PLATFORM_ACCOUNT = ['host' => 'smtp.platform.example', 'from' => 'noreply@platform.example'];

    private const KUWAITI_ACCOUNT = ['host' => 'smtp.kw.example', 'from' => 'wallet@kw.example'];

    private const TITLE_IN_ENGLISH_OF_THE_TOP_UP = 'Funds added to your wallet';

    private const TITLE_IN_ARABIC_OF_THE_TOP_UP = 'تم إضافة رصيد إلى محفظتك';

    /** `add_fund_to_wallet` as translate() answers it from resources/lang/en and from resources/lang/sa: the subject of the e-mail. */
    private const SUBJECT_IN_ENGLISH = 'Add fund to wallet';

    private const SUBJECT_IN_ARABIC = 'إضافة رصيد إلى المحفظة';

    /** Every success hook of the file, and what it does about the storefront its payment was started in. */
    private const SUCCESS_HOOKS = [
        'digital_payment_success' => 'in the storefront of the payment',
        'customer_order_edit_pay_due_amount_success' => 'in the storefront of the payment',
        'add_fund_to_wallet_success' => 'in the storefront of the payment',
        'auction_entry_fee_success' => 'in the storefront of the payment',
        'auction_claim_payment_success' => 'in the storefront of the payment',
        'auction_cod_commission_success' => 'in the storefront of the payment',
        'auction_commission_payment_success' => 'the payer is a seller, it writes two rows that name no market, and it sends nothing',
    ];

    /** @var list<array{host: ?string, from: ?string}> what was in force each time the mailer was asked to send */
    private array $sends = [];

    /** @var list<Email> the e-mails themselves, as the mailer had rendered them when it handed them to its transport */
    private array $emails = [];

    /** @var list<string> the tables this class built, taken away again so that the next class finds what it found */
    private array $built = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWallet();
        $this->useARealQueue();
        $this->buildNotificationProfilesTable();
        $this->captureTheEmailsTheMailerRenders();
        config([
            'mail.driver' => self::CAPTURING_MAILER,
            'mail.host' => self::PLATFORM_ACCOUNT['host'],
            'mail.from.address' => self::PLATFORM_ACCOUNT['from'],
            'gcc.storefronts.language.by_country.KW' => 'sa',
        ]);
        $this->switchNotificationProfilesOn();
        $this->giveMarketItsOwnAccount(
            channel: 'mail',
            country: 'KW',
            settings: ['driver' => self::CAPTURING_MAILER, 'host' => self::KUWAITI_ACCOUNT['host'], 'from_address' => self::KUWAITI_ACCOUNT['from']],
        );
        $this->seedEmailTemplate(
            templateName: 'add-fund-to-wallet',
            userType: 'customer',
            titleInEnglish: self::TITLE_IN_ENGLISH_OF_THE_TOP_UP,
            titleInArabic: self::TITLE_IN_ARABIC_OF_THE_TOP_UP,
            design: 'add-fund-to-wallet',
        );
        Event::listen(MessageSending::class, function (MessageSending $sending): void {
            $this->sends[] = ['host' => (string) config('mail.host'), 'from' => ($sending->message->getFrom()[0] ?? null)?->getAddress()];
            $this->emails[] = $sending->message;
        });
    }

    protected function tearDown(): void
    {
        $this->dropNotificationProfilesTable();
        foreach ($this->built as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_a_kuwaiti_top_up_confirmed_while_the_saudi_shop_is_served_is_mailed_and_booked_as_kuwaits(): void
    {
        $this->switchStorefrontsOn();
        $customer = $this->makeCustomer(['app_language' => null, 'wallet_balance' => 0]);
        $payment = $this->aPaidTopUp(customerId: $customer->id, amount: 25.5, currency: 'KWD', storefront: 'KW');
        $this->serveRequestFrom('SA');
        $served = app(StorefrontContext::class);

        add_fund_to_wallet_success($payment);

        $this->assertSame($served, app(StorefrontContext::class), 'the shop being served is put back, the very same context');
        $row = $this->newestLedgerRow();
        $this->assertSame(['payment', $payment->id, 'KW', 'KWD'], [$row['source_type'], $row['source_id'], $row['storefront_country'], $row['currency_code']]);
        $this->assertSame([25.5, 25.5], [$row['credit'], $row['balance']], 'the figure of the row is in the currency the row names');
        $this->assertSame(1, DB::table('jobs')->count(), 'the e-mail waits on the queue');
        $this->assertSame([], $this->sends, 'and nothing has been sent inside the request of the gateway');

        $this->workTheQueueOnceServingNobody();

        $this->assertSame([self::KUWAITI_ACCOUNT], $this->sends);
        $mail = $this->theOneEmailSent();
        $this->assertSame(self::SUBJECT_IN_ARABIC, $mail->getSubject());
        $this->assertStringContainsString(self::TITLE_IN_ARABIC_OF_THE_TOP_UP, (string) $mail->getHtmlBody());
        $this->assertStringNotContainsString(self::TITLE_IN_ENGLISH_OF_THE_TOP_UP, (string) $mail->getHtmlBody());
        $this->assertStringContainsString('25.500KWD', (string) $mail->getHtmlBody(), 'the dinar has three decimals');
        preg_match_all('/[\d.,]+SAR/', (string) $mail->getHtmlBody(), $inRiyals);
        $this->assertSame([webCurrencyConverter(amount: 25.5)], $inRiyals[0], 'the balance alone is in the money of the platform, as the wallet page prints it');
    }

    /** The other way round: a top-up of the default storefront settled by a request that serves Kuwait is the default storefront's. */
    public function test_a_saudi_top_up_settled_while_kuwait_is_served_is_mailed_and_booked_as_saudi_arabias(): void
    {
        $this->switchStorefrontsOn();
        $customer = $this->makeCustomer(['app_language' => null, 'wallet_balance' => 0]);
        $payment = $this->aPaidTopUp(customerId: $customer->id, amount: 100, currency: 'SAR', storefront: 'SA');
        $this->serveRequestFrom('KW');
        $served = app(StorefrontContext::class);

        add_fund_to_wallet_success($payment);

        $this->assertSame($served, app(StorefrontContext::class));
        $row = $this->newestLedgerRow();
        $this->assertSame(['SA', 'SAR'], [$row['storefront_country'], $row['currency_code']]);

        $this->workTheQueueOnceServingNobody();

        $this->assertSame([self::PLATFORM_ACCOUNT], $this->sends);
        $mail = $this->theOneEmailSent();
        $this->assertSame(self::SUBJECT_IN_ENGLISH, $mail->getSubject());
        $this->assertStringContainsString(self::TITLE_IN_ENGLISH_OF_THE_TOP_UP, (string) $mail->getHtmlBody());
        $this->assertStringNotContainsString('KWD', (string) $mail->getHtmlBody());
    }

    /** One process settles one payment after another, as the recovery sweep does: neither inherits the other's storefront. */
    public function test_two_payments_settled_in_one_process_are_each_finished_in_their_own_storefront(): void
    {
        $this->switchStorefrontsOn();
        $customer = $this->makeCustomer(['app_language' => null, 'wallet_balance' => 0]);

        add_fund_to_wallet_success($this->aPaidTopUp(customerId: $customer->id, amount: 25.5, currency: 'KWD', storefront: 'KW'));
        add_fund_to_wallet_success($this->aPaidTopUp(customerId: $customer->id, amount: 100, currency: 'SAR', storefront: 'SA'));

        $this->assertFalse(app()->bound(StorefrontContext::class), 'a process that served nobody serves nobody afterwards');
        $this->assertSame(['KW', 'SA'], DB::table('wallet_transactions')->orderBy('id')->pluck('storefront_country')->all());

        $this->workTheQueueOnceServingNobody();
        $this->workTheQueueOnceServingNobody();

        $this->assertSame([self::KUWAITI_ACCOUNT, self::PLATFORM_ACCOUNT], $this->sends);
    }

    /** With storefronts off a payment names none, nothing is bound for it, and it is finished exactly as it always was. */
    public function test_while_storefronts_are_off_a_top_up_is_booked_and_mailed_as_it_always_was(): void
    {
        $customer = $this->makeCustomer(['app_language' => 'sa', 'wallet_balance' => 0]);

        add_fund_to_wallet_success($this->aPaidTopUp(customerId: $customer->id, amount: 100, currency: 'SAR', storefront: null));

        $this->assertFalse(app()->bound(StorefrontContext::class));
        $row = $this->newestLedgerRow();
        $this->assertSame([null, null], [$row['storefront_country'], $row['currency_code']]);
        $this->workTheQueueOnceServingNobody();
        $this->assertSame([self::PLATFORM_ACCOUNT], $this->sends);
        $this->assertSame(self::SUBJECT_IN_ENGLISH, $this->theOneEmailSent()->getSubject());
    }

    /** The due payment of an edited order writes the customer's order and tells the seller, both in the storefront the payment was started in. */
    public function test_the_due_payment_of_a_kuwaiti_order_is_recorded_and_told_to_the_seller_in_kuwait(): void
    {
        $this->anOrderCanBeEditedAndOweADuePayment();
        $this->switchStorefrontsOn();
        $sellerId = DB::table('sellers')->insertGetId(['f_name' => 'Fahad', 'created_at' => now(), 'updated_at' => now()]);
        $order = $this->sellOrderIn(country: 'KW', orderId: self::KW_ORDER, orderColumns: [
            'seller_id' => $sellerId,
            'seller_is' => 'seller',
            'payment_status' => 'unpaid',
        ]);
        $this->switchStorefrontsOn();
        $this->serveRequestFrom('SA');
        $told = [];
        Event::listen(OrderEditDuePaymentEvent::class, static function () use (&$told): void {
            $told[] = StorefrontContext::current()->country;
        });
        $written = [];
        Event::listen('eloquent.updated: ' . $order::class, static function () use (&$written): void {
            $written[] = StorefrontContext::current()->country;
        });

        DB::table('orders')->where('id', $order->id)->update(['order_amount' => 37, 'edit_due_amount' => 4.25]);
        DB::table('order_edit_histories')->insert([
            'u_id' => (string) Str::uuid(),
            'order_id' => $order->id,
            'order_due_amount' => 4.25,
            'order_due_payment_status' => 'unpaid',
        ]);

        customer_order_edit_pay_due_amount_success($payment = $this->aConfirmedPayment(
            additionalData: ['order_id' => $order->id, 'order_amount' => 41.25],
            storefront: 'KW',
        ));

        $this->assertSame(['KW'], $written, 'the order is written in its own storefront');
        $this->assertSame(['KW'], $told, 'and so is the message to the seller');
        $this->assertSame('SA', app(StorefrontContext::class)->country, 'the shop being served is put back');
        $recorded = DB::table('orders')->where('id', $order->id)->first(['payment_status', 'edit_due_amount', 'order_amount']);
        $this->assertSame(['paid', 0.0, 41.25], [$recorded->payment_status, (float) $recorded->edit_due_amount, (float) $recorded->order_amount]);
        $this->assertSame(
            ['paid', $payment->transaction_id],
            array_values((array) DB::table('order_edit_histories')
                ->where('order_id', $order->id)
                ->first(['order_due_payment_status', 'order_due_transaction_ref'])),
        );
    }

    /**
     * The inventory: a success hook runs in the storefront of its payment, or says here why it need not. The auction hooks answer nothing
     * in a checkout without the add-on, so for them the rule is read from the code rather than driven.
     */
    public function test_every_success_hook_runs_in_the_storefront_of_its_payment_or_says_why_not(): void
    {
        $source = (string) file_get_contents(app_path('Utils/module-helper.php'));
        preg_match_all('/^    function (\w+_success)\(/m', $source, $found);

        $this->assertSame(array_keys(self::SUCCESS_HOOKS), $found[1], 'a success hook was added or taken away: decide what it does and list it');

        foreach (self::SUCCESS_HOOKS as $hook => $decision) {
            $body = Str::before(Str::after($source, "function {$hook}("), "\n    }\n");

            $this->assertSame(
                $decision === 'in the storefront of the payment',
                str_contains($body, 'PaymentStorefront::ofThePayment(payment: '),
                "{$hook}: {$decision}",
            );
        }
    }

    private function buildTheWallet(): void
    {
        Schema::table('users', static fn (Blueprint $table) => $table->decimal('loyalty_point', 40, 20)->nullable()->default(0));
        $this->createWalletAndLoyaltyLedgers();
        $this->ledgerMigration()->up();
        Schema::create('add_fund_bonus_categories', static function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('bonus_type', 50);
            $table->decimal('bonus_amount', 40, 20)->default(0);
            $table->decimal('min_add_money_amount', 40, 20)->default(0);
            $table->decimal('max_bonus_amount', 40, 20)->nullable()->default(0);
            $table->dateTime('start_date_time')->nullable();
            $table->dateTime('end_date_time')->nullable();
            $table->boolean('is_active')->default(0);
            $table->timestamps();
        });
        array_push($this->built, 'wallet_transactions', 'loyalty_point_transactions', 'add_fund_bonus_categories');
        DB::table('business_settings')->updateOrInsert(['type' => 'wallet_status'], ['value' => '1']);
        Cache::flush();
        app(LedgerAttribution::class)->flush();
    }

    /** Where an edit of a placed order records what the customer still owes. */
    private function anOrderCanBeEditedAndOweADuePayment(): void
    {
        Schema::table('orders', static fn (Blueprint $table) => $table->decimal('edit_due_amount', 40, 20)->default(0));
        (require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
        $this->built[] = 'order_edit_histories';
    }

    private function useARealQueue(): void
    {
        if (!Schema::hasTable('jobs')) {
            require_once database_path('migrations/' . self::JOBS_MIGRATION);
            (new \CreateJobsTable())->up();
            $this->built[] = 'jobs';
        }

        if (!Schema::hasTable('failed_jobs')) {
            (require database_path('migrations/2026_12_30_100000_create_failed_jobs_table.php'))->up();
            $this->built[] = 'failed_jobs';
        }

        config(['queue.default' => 'database']);
    }

    /** A worker is a process that serves nobody, so the market of a message can only come from the job it takes. */
    private function workTheQueueOnceServingNobody(): void
    {
        app()->forgetInstance(StorefrontContext::class);
        $exit = Artisan::call('queue:work', ['--once' => true, '--no-interaction' => true, '--stop-when-empty' => true]);

        $this->assertSame(0, $exit, 'the worker failed: ' . Artisan::output());
        $this->assertSame([], DB::table('failed_jobs')->pluck('exception')->all(), 'the job failed on the queue');
        $this->assertFalse(app()->bound(StorefrontContext::class), 'and the worker serves nobody afterwards');
    }

    private function theOneEmailSent(): Email
    {
        $this->assertCount(1, $this->emails, 'exactly one e-mail left the server');

        return $this->emails[0];
    }

    /** A top-up a gateway has confirmed, started in one storefront: PaymentStorefront::record() writes the storefront when the payment starts. */
    private function aPaidTopUp(int $customerId, float $amount, string $currency, ?string $storefront): PaymentRequest
    {
        return $this->aConfirmedPayment(additionalData: [], storefront: $storefront, columns: [
            'payer_id' => (string) $customerId, 'payment_amount' => $amount, 'currency_code' => $currency, 'attribute' => 'add_fund',
            'success_hook' => 'add_fund_to_wallet_success', 'failure_hook' => 'add_fund_to_wallet_fail',
        ]);
    }

    /**
     * @param array<string, mixed> $additionalData
     * @param array<string, mixed> $columns
     */
    private function aConfirmedPayment(array $additionalData, ?string $storefront, array $columns = []): PaymentRequest
    {
        $id = (string) Str::uuid();
        $additionalData += ['payment_mode' => 'web'] + ($storefront === null ? [] : [PaymentStorefront::KEY => $storefront]);
        DB::table('payment_requests')->insert($columns + [
            'id' => $id, 'payment_method' => 'my_fatoorah', 'payment_platform' => 'web', 'transaction_id' => 'T-' . $id, 'is_paid' => true,
            'additional_data' => json_encode($additionalData), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return PaymentRequest::findOrFail($id);
    }
}
