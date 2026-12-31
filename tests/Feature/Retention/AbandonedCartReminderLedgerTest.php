<?php

namespace Tests\Feature\Retention;

use App\Mail\AbandonedCartReminderMail;
use App\Models\AbandonedCartReminder;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * cart:remind-abandoned writes the ledger row of a reminder (abandoned_cart_reminders, unique on cart_group_id and stage) BEFORE it sends the
 * mail, and the selection leaves out every cart group that has a row for the stage. So a reminder for one cart group and stage is sent at most
 * once: a second run, a run that died halfway and a run that lost the insert to another worker all send nothing more. The price of that is
 * that a send that failed is not tried again for that cart group and stage: nothing retries it.
 *
 * **A MIGRATION NOW CREATES THE LEDGER, 2026-12-02, and this class builds its table from it** -- which is what the note that stood here
 * asked for in its own last sentence. It said: no migration in this repository creates the ledger, the table is built here from the model and
 * the code that writes it, "that the live table has the key is not proved by any file of this repository", and "when a migration creates the
 * ledger, build the table from it in createTheLedger()".
 *
 * That gap mattered more than a missing file. The dedupe rule was proved twice over in PHP and never once in a database, and PHP is the half
 * that cannot hold it: the guard in `AbandonedCartService::findAbandoned()` is a READ, and two workers of one schedule both pass a read before
 * either writes. The unique key is what makes the second insert fail instead of sending a second reminder to the same customer about the same
 * cart. `database/migrations/2027_02_08_100000_create_abandoned_cart_reminders_table.php` is that key, additive and guarded on
 * `Schema::hasTable`, so an installation whose dump already created the table keeps every row and one that did not gets the table the code has
 * always expected. The two cases that need the key now assert the SHIPPED key rather than a schema of this file's own.
 */
class AbandonedCartReminderLedgerTest extends ApiAddressTestCase
{
    private const COMMAND = 'cart:remind-abandoned';

    private const MIGRATION = '2027_02_08_100000_create_abandoned_cart_reminders_table.php';

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createCartTables();
        $this->createTheLedger();
        DB::table('business_settings')->insert(['type' => 'abandoned_cart_reminder_status', 'value' => '1']);
        Cache::flush();

        $this->customer = $this->makeCustomer(['email' => 'shopper@example.test']);
        $this->putOneProductInTheCart($this->customer->id);
        DB::table('carts')->where('customer_id', $this->customer->id)->update(['updated_at' => now()->subHours(8)]);
    }

    /** The SHIPPED table, from the migration that creates it, so the key these cases rely on is the key an installation gets. */
    private function createTheLedger(): void
    {
        Schema::dropIfExists('abandoned_cart_reminders');
        (require database_path('migrations/' . self::MIGRATION))->up();
        (require database_path('migrations/2027_06_01_100100_say_how_a_cart_reminder_went_and_in_which_money.php'))->up();
    }

    private function cartGroup(): string
    {
        return 'group-' . $this->customer->id . 'c';
    }

    /** @return list<array{0: string, 1: int}> the cart group and the stage of every ledger row */
    private function ledger(): array
    {
        return DB::table('abandoned_cart_reminders')->orderBy('stage')->get(['cart_group_id', 'stage'])
            ->map(static fn (object $row): array => [$row->cart_group_id, (int) $row->stage])
            ->all();
    }

    private function sendReminders(int $stage = 1)
    {
        return $this->artisan(self::COMMAND, ['--stage' => $stage]);
    }

    /** A mailer that accepts the recipient and fails when the message is handed over: the sender that throws. */
    private function mailServerThatIsDown(): object
    {
        return new class {
            public function to(mixed $users): object
            {
                return new class {
                    public function send(mixed $mailable): never
                    {
                        throw new RuntimeException('the mail server is down');
                    }
                };
            }
        };
    }

    public function test_two_runs_send_one_reminder_for_a_cart_group_and_stage(): void
    {
        Mail::fake();

        $this->sendReminders()->expectsOutputToContain('Sent 1 reminder(s).')->assertSuccessful();
        $this->sendReminders()->expectsOutputToContain('No abandoned carts match the current thresholds.')->assertSuccessful();

        Mail::assertSent(AbandonedCartReminderMail::class, 1);
        Mail::assertSent(AbandonedCartReminderMail::class, static fn (AbandonedCartReminderMail $mail): bool => $mail->hasTo('shopper@example.test') && $mail->reminder->stage === 1);
        $this->assertSame([[$this->cartGroup(), 1]], $this->ledger());
        $row = DB::table('abandoned_cart_reminders')->first();
        $this->assertSame([$this->customer->id, 'shopper@example.test', 100.0, 1], [(int) $row->customer_id, $row->email, (float) $row->cart_value, (int) $row->item_count]);
    }

    public function test_a_run_that_died_after_the_ledger_row_was_written_leaves_the_row_and_the_next_run_does_not_send_the_reminder_again(): void
    {
        $mailManager = Mail::getFacadeRoot();
        Mail::swap($this->mailServerThatIsDown());

        $this->sendReminders()->expectsOutputToContain('the mail server is down')->assertFailed();

        $this->assertSame([[$this->cartGroup(), 1]], $this->ledger(), 'the row was written before the send and stays');

        Mail::swap($mailManager);
        Mail::fake();
        $this->sendReminders()->expectsOutputToContain('No abandoned carts match the current thresholds.')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame([[$this->cartGroup(), 1]], $this->ledger(), 'at most once: a reminder whose send failed is not tried again for that cart group and stage');
    }

    /** The collision comes from the SHIPPED key; what this pins is the command's side of it: a ledger insert that fails sends nothing and does not stop the run. */
    public function test_a_run_that_loses_the_insert_to_another_worker_sends_nothing_and_leaves_the_row_of_the_other_worker(): void
    {
        Mail::fake();
        AbandonedCartReminder::creating(function (AbandonedCartReminder $reminder): void {
            DB::table('abandoned_cart_reminders')->insert([
                'cart_group_id' => $reminder->cart_group_id, 'stage' => $reminder->stage, 'email' => $reminder->email, 'customer_id' => $reminder->customer_id,
                'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->sendReminders()->expectsOutputToContain('Sent 0 reminder(s).')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame([[$this->cartGroup(), 1]], $this->ledger());
    }

    /** The key of the table the migration creates, which is the one an installation gets: a second row for the same cart group and stage is refused by the DATABASE. */
    public function test_the_unique_key_of_the_ledger_refuses_a_second_row_for_the_same_cart_group_and_stage_and_allows_another_stage_or_group(): void
    {
        $reminder = ['cart_group_id' => 'group-1', 'customer_id' => 1, 'email' => 'shopper@example.test', 'stage' => 1, 'cart_value' => 100, 'item_count' => 1, 'sent_at' => now()];
        AbandonedCartReminder::create($reminder);

        try {
            AbandonedCartReminder::create($reminder);
            $this->fail('A second row for the same cart group and stage was accepted.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, AbandonedCartReminder::count());
        }

        AbandonedCartReminder::create([...$reminder, 'stage' => 2]);
        AbandonedCartReminder::create([...$reminder, 'cart_group_id' => 'group-2']);

        $this->assertSame(3, AbandonedCartReminder::count());
    }

    public function test_a_second_stage_of_the_same_cart_group_is_sent(): void
    {
        Mail::fake();

        $this->sendReminders(stage: 1)->assertSuccessful();
        $this->sendReminders(stage: 2)->expectsOutputToContain('No abandoned carts match the current thresholds.')->assertSuccessful();
        DB::table('abandoned_cart_reminders')->update(['sent_at' => now()->subHours(24)]);
        $this->sendReminders(stage: 2)->expectsOutputToContain('Sent 1 reminder(s).')->assertSuccessful();
        $this->sendReminders(stage: 2)->expectsOutputToContain('No abandoned carts match the current thresholds.')->assertSuccessful();

        Mail::assertSent(AbandonedCartReminderMail::class, 2);
        Mail::assertSent(AbandonedCartReminderMail::class, static fn (AbandonedCartReminderMail $mail): bool => $mail->reminder->stage === 2);
        $this->assertSame([[$this->cartGroup(), 1], [$this->cartGroup(), 2]], $this->ledger());
    }

    // ---- the migration itself ---------------------------------------------------------------------------------

    /**
     * It carries the key and the columns the model and the command use, named, so a column dropped from one of the three is a red case here
     * rather than a reminder that stops being sent on an installation nobody has looked at.
     */
    public function test_the_migration_creates_the_table_the_model_and_the_command_expect(): void
    {
        foreach ((new AbandonedCartReminder())->getFillable() as $column) {
            $this->assertTrue(
                Schema::hasColumn('abandoned_cart_reminders', $column),
                $column . ' is fillable on the model and is not in the table the migration creates',
            );
        }

        $this->assertTrue(Schema::hasColumns('abandoned_cart_reminders', ['id', 'created_at', 'updated_at']));
    }

    /**
     * Running it on an installation that already has the table changes nothing, which is what makes it safe to ship.
     *
     * The guard is `Schema::hasTable`, and the row below is what a shop's existing ledger stands for: it is still there afterwards. Without
     * the guard this would be a `create` against a table that exists, which is an error on every engine -- and on the installation where the
     * dump made the table, that error is a migration run that stops.
     */
    public function test_running_it_again_on_an_installation_that_already_has_the_table_keeps_every_row(): void
    {
        AbandonedCartReminder::create([
            'cart_group_id' => 'a-shop-that-already-reminded', 'customer_id' => 1, 'email' => 'shopper@example.test',
            'stage' => 1, 'cart_value' => 100, 'item_count' => 1, 'sent_at' => now(),
        ]);

        (require database_path('migrations/' . self::MIGRATION))->up();

        $this->assertSame(1, AbandonedCartReminder::count(), 'the migration is not guarded, so a second run would drop or refuse an existing ledger');
    }

    // ---- what the ledger does NOT say ------------------------------------------------------------------------

    /**
     * A CHARACTERISATION, not a statement of what ought to happen: `sent_at` is written BEFORE the send is attempted, so a reminder that was
     * never delivered is indistinguishable in this table from one that was.
     *
     * The at-most-once behaviour needs the row to go first -- that is the whole point, and the died-halfway case above pins it -- but the
     * CONSEQUENCE has never been written down: every counter that reads a not-null `sent_at` as "sent" counts a reminder the mail server
     * refused. The admin's abandoned-cart figures are such counters. Separating the two would need a second column (attempted / delivered) or
     * a status, which changes what a shipped report means, so it is the owner's and not this file's; what belongs here is that the figure is
     * known to be a count of ATTEMPTS.
     */
    public function test_a_reminder_whose_send_failed_is_recorded_exactly_like_one_that_was_delivered(): void
    {
        $mailManager = Mail::getFacadeRoot();
        Mail::swap($this->mailServerThatIsDown());
        $this->sendReminders()->assertFailed();
        Mail::swap($mailManager);

        $failed = DB::table('abandoned_cart_reminders')->where('cart_group_id', $this->cartGroup())->first();

        $this->assertNotNull($failed->sent_at, 'the row of a reminder that never left carries a sent_at, as every row does');
        $this->assertNull($failed->clicked_at);
        $this->assertNull($failed->recovered_at);
        $this->assertSame(
            1,
            DB::table('abandoned_cart_reminders')->whereNotNull('sent_at')->count(),
            'nothing in this table tells a delivered reminder from an attempted one: a report counting a not-null sent_at counts both',
        );
    }
}
