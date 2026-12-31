<?php

namespace Tests\Feature\Concurrency;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsTheFootOfALetter;
use Tests\Support\Concurrency\ConcurrentRunner;

/**
 * A REMINDER RUN THAT WAS KILLED, and what the next run does about it.
 *
 * `SendAbandonedCartReminders` claims a cart before it writes to anybody: the `abandoned_cart_reminders` row, keyed
 * uniquely on (cart_group_id, stage), is inserted and only then is the mail handed over. Its docblock has always said
 * that "a second run cannot repeat a message even if the first run died halfway", and
 * `AbandonedCartReminderLedgerTest` proves every part of that claim EXCEPT the halfway death: a second run, a send
 * that throws, and an insert that loses the unique key are all one-process stories, and a crash cannot be one. A test
 * cannot pretend to die -- an exception unwinds to the same process, with the same connection, and on a real server
 * the test's own rows are dropped and rebuilt around it either way.
 *
 * So the run that dies here is a real process, started by `ConcurrentRunner`, and it is killed with SIGKILL: the
 * signal a supervisor sends and a container stop delivers, which runs no destructor, flushes no buffer and finishes
 * no transaction. What it leaves behind in the database is what a later run has to work with, and the later run is
 * this process.
 *
 * Both points of death matter, and they are different claims:
 *
 *  - killed BETWEEN the claim and the send: the row is there and the customer was never written to. The next run must
 *    not write to them either -- the claim is a claim, not a receipt -- and the price of that, which the command's own
 *    docblock states, is that this one message is lost rather than repeated.
 *  - killed AFTER the first message really left: the next run must deliver to the cart the dead run never reached,
 *    and must not write to the one it did.
 *
 * The message is really rendered and really handed to a transport (the array one), and a `MessageSent` listener in
 * the worker appends each recipient to a file, because what a process delivered has to outlive it to be read here.
 *
 * Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so there is no second process to kill.
 */
class AReminderIsNotRepeatedAfterARunThatDiedTest extends ApiAddressTestCase
{
    use BuildsTheFootOfALetter;

    private const COMMAND = 'cart:remind-abandoned';

    private const LEDGER_MIGRATIONS = [
        '2027_02_08_100000_create_abandoned_cart_reminders_table.php',
        '2027_06_01_100100_say_how_a_cart_reminder_went_and_in_which_money.php',
    ];

    /** Where a worker process records what it really delivered, since the process itself does not survive to say so. */
    private string $deliveredTo;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->createCartTables();
        $this->createTheLedger();
        $this->createTheTranslationsTheMessageReads();
        $this->buildTheFootOfALetter();
        DB::table('business_settings')->insert(['type' => 'abandoned_cart_reminder_status', 'value' => '1']);
        Cache::flush();

        $this->deliveredTo = sys_get_temp_dir() . '/abandoned-cart-delivered-' . bin2hex(random_bytes(6)) . '.log';
        config(['mail.default' => 'array']);
    }

    protected function tearDown(): void
    {
        if (isset($this->deliveredTo) && is_file($this->deliveredTo)) {
            unlink($this->deliveredTo);
        }

        parent::tearDown();
    }

    public function test_the_cart_a_killed_run_claimed_is_never_written_to_by_the_next_run(): void
    {
        $customer = $this->aCustomerWhoLeftACart(email: 'claimed@example.test', idleHours: 8);

        $reports = ConcurrentRunner::run('abandoned_cart.remind_and_die', [
            ['die_at' => 'claim', 'delivered_to' => $this->deliveredTo],
        ]);

        $this->assertSame('claim', $reports[0]['result']['died_at'] ?? null, 'the worker did not reach the claim, so nothing was proved about dying at it');
        $this->assertSame([$this->cartGroupOf($customer)], $this->ledger(), 'the killed process left its claim behind, committed');
        $this->assertSame([], $this->deliveredByTheKilledRun(), 'it was killed before the send, so nothing can have been delivered');

        $output = $this->remindFromHere();

        $this->assertStringContainsString('No abandoned carts match', $output, 'the claim of a run that died is still a claim: this cart is not offered again');
        $this->assertSame([], $this->deliveredFromHere(), 'and nobody was written to -- the price of claiming before sending is that this message is lost, not repeated');
        $this->assertSame([$this->cartGroupOf($customer)], $this->ledger(), 'and no second row was written for the same cart and stage');
    }

    /** The claim is what stops it, and not the clock or the cart: with the row gone the same cart is reminded at once. */
    public function test_the_same_cart_is_reminded_once_the_claim_the_killed_run_left_is_removed(): void
    {
        $customer = $this->aCustomerWhoLeftACart(email: 'claimed@example.test', idleHours: 8);

        ConcurrentRunner::run('abandoned_cart.remind_and_die', [
            ['die_at' => 'claim', 'delivered_to' => $this->deliveredTo],
        ]);
        $this->assertSame([$this->cartGroupOf($customer)], $this->ledger());

        DB::table('abandoned_cart_reminders')->delete();
        $output = $this->remindFromHere();

        $this->assertStringContainsString('Sent 1 reminder(s).', $output);
        $this->assertSame(['claimed@example.test'], $this->deliveredFromHere(), 'so the refusal above was the claim doing its work, not the selection losing interest in the cart');
    }

    public function test_the_cart_a_killed_run_never_reached_is_delivered_by_the_next_run(): void
    {
        // Sorted by last activity, newest first (AbandonedCartService::findAbandoned), so the eight-hour cart is the
        // one the worker gets to and the ten-hour cart is the one it dies before reaching.
        $reached = $this->aCustomerWhoLeftACart(email: 'reached@example.test', idleHours: 8);
        $unreached = $this->aCustomerWhoLeftACart(email: 'unreached@example.test', idleHours: 10);

        $reports = ConcurrentRunner::run('abandoned_cart.remind_and_die', [
            ['die_at' => 'first_send', 'delivered_to' => $this->deliveredTo],
        ]);

        $this->assertSame('first_send', $reports[0]['result']['died_at'] ?? null, 'the worker was not killed after a send, so nothing was proved about dying after one');
        $this->assertSame(['reached@example.test'], $this->deliveredByTheKilledRun(), 'one message really left the dead run');
        $this->assertSame([$this->cartGroupOf($reached)], $this->ledger(), 'and it claimed only the cart it reached');

        $output = $this->remindFromHere();

        $this->assertStringContainsString('Sent 1 reminder(s).', $output);
        $this->assertSame(['unreached@example.test'], $this->deliveredFromHere(), 'the next run delivers the reminder the dead run never reached, and does not repeat the one it sent');
        $this->assertSame([$this->cartGroupOf($reached), $this->cartGroupOf($unreached)], $this->ledger(), 'one row per cart group, and the dead run\'s row untouched');
    }

    private function aCustomerWhoLeftACart(string $email, int $idleHours): User
    {
        $customer = $this->makeCustomer(['email' => $email]);
        $this->putOneProductInTheCart($customer->id);
        DB::table('carts')->where('customer_id', $customer->id)->update(['updated_at' => now()->subHours($idleHours)]);

        return $customer;
    }

    private function cartGroupOf(User $customer): string
    {
        return 'group-' . $customer->id . 'c';
    }

    /** The SHIPPED table, from the migrations that make it: the unique key these cases rest on is the key an installation gets. */
    private function createTheLedger(): void
    {
        Schema::dropIfExists('abandoned_cart_reminders');
        foreach (self::LEDGER_MIGRATIONS as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
    }

    /**
     * The message is really rendered here, unlike in every other test of this command, and the product's name in it is
     * read through the translation relation -- so without this table the render dies and the send merely "fails".
     */
    private function createTheTranslationsTheMessageReads(): void
    {
        if (Schema::hasTable('translations')) {
            return;
        }

        // Declared exactly as production declares it -- `2021_05_27_103505_create_product_translations_table` and then
        // `2025_07_20_162748_modify_value_column_in_translations_table`, `bigInteger('id')` with no autoincrement
        // included. Nothing here WRITES a translation (the command only reads one through the product's relation), and a
        // fixture laxer or narrower than production is a fixture that accepts a row the live database would refuse, or
        // refuses one it would take.
        Schema::create('translations', function (Blueprint $table): void {
            $table->bigInteger('id');
            $table->string('translationable_type');
            $table->unsignedBigInteger('translationable_id')->index();
            $table->string('locale')->index();
            $table->string('key')->nullable();
            // `2025_07_20_162748_modify_value_column_in_translations_table` changed this one to a NOT NULL longText.
            $table->longText('value');
        });
    }

    /** The command, run in THIS process, with a transport that really builds the message. */
    private function remindFromHere(int $stage = 1): string
    {
        Mail::mailer('array')->getSymfonyTransport()->flush();
        Artisan::call(self::COMMAND, ['--stage' => $stage]);

        return Artisan::output();
    }

    /** @return list<string> the addresses this process delivered to, in the order they were sent */
    private function deliveredFromHere(): array
    {
        return array_map(
            static fn (object $message): string => $message->getOriginalMessage()->getTo()[0]->getAddress(),
            Mail::mailer('array')->getSymfonyTransport()->messages()->all(),
        );
    }

    /** @return list<string> the addresses the worker process delivered to before it was killed */
    private function deliveredByTheKilledRun(): array
    {
        if (!is_file($this->deliveredTo)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode("\n", (string) file_get_contents($this->deliveredTo)))));
    }

    /** @return list<string> the cart group of every ledger row, in order */
    private function ledger(): array
    {
        return DB::table('abandoned_cart_reminders')->orderBy('id')->pluck('cart_group_id')->all();
    }
}
