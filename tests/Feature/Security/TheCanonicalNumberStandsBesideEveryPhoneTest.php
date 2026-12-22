<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\Identity\CustomerColumns;
use App\Services\Identity\CustomerPhone;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Console\Command;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\BuildsRestCustomerAuthSchema;
use Tests\TestCase;

/**
 * `users.canonical_phone` holds a customer's number in its one spelling, and is right whoever wrote the phone and whenever (A2-06, D5).
 *
 * The rule that refuses a second account looks a number up in this column, so a row whose column is wrong is a customer who can be given a
 * second account, or one who is refused because of somebody else's number. It is written on every save of a customer whatever the switch
 * says, so its rows are right on the day the switch is turned on; and `gcc:identity:backfill-canonical-phone` fills the rows that were there
 * before the column was.
 *
 * What the column is READ for is {@see CanonicalCustomerPhoneTest}'s.
 */
class TheCanonicalNumberStandsBesideEveryPhoneTest extends TestCase
{
    use AddsTheCustomerColumns;
    use BuildsRestCustomerAuthSchema;

    private const BACKFILL = 'gcc:identity:backfill-canonical-phone';

    private const CANONICAL = '+966501234567';

    /** One Saudi number, as it is written with separators, leading zeros, its country code with + and 00, and Arabic digits. */
    private const SPELLINGS = [
        '0501234567', '501234567', '+966501234567', '00966501234567', '966501234567', '+9660501234567',
        '050 123 4567', '+966 (50) 123-4567', '00966-50-1234567', '٠٥٠١٢٣٤٥٦٧', '+٩٦٦ ٥٠ ١٢٣ ٤٥٦٧',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildRestCustomerAuthSchema();
        $this->addTheCustomerColumns();
    }

    private function numberOf(int $accountId): ?string
    {
        return DB::table('users')->where('id', $accountId)->value('canonical_phone');
    }

    /** A row that was there before the column was: written past the model, so that nobody has read its number. */
    private function anAccountNobodyHasRead(?string $phone): int
    {
        return (int) DB::table('users')->insertGetId(['f_name' => 'Layla', 'phone' => $phone, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function theStorefrontServedIs(string $country): void
    {
        config(['gcc.storefronts.enabled' => true]);
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->contextOfRecordedCountry($country));
    }

    // ---- on every save ----

    /** @return array<string, array{bool}> */
    public static function bothSettingsOfTheSwitch(): array
    {
        return ['while it is off' => [false], 'while it is on' => [true]];
    }

    #[DataProvider('bothSettingsOfTheSwitch')]
    public function test_every_way_a_customer_is_saved_writes_the_number_in_its_one_spelling(bool $checked): void
    {
        config(['gcc.identity.canonical_phone.checked' => $checked]);

        foreach (self::SPELLINGS as $phone) {
            $created = User::create(['f_name' => 'Layla', 'phone' => $phone]);
            $this->assertSame([$phone, self::CANONICAL], [$created->fresh()->phone, $this->numberOf($created->id)], "opened with {$phone}");

            $saved = User::create(['f_name' => 'Huda', 'phone' => '0559999999']);
            $saved->phone = $phone;
            $saved->save();
            $this->assertSame(self::CANONICAL, $this->numberOf($saved->id), "changed on the model to {$phone}");

            $updated = User::create(['f_name' => 'Noura', 'phone' => '0559999999']);
            User::where('id', $updated->id)->update(['phone' => $phone]);
            $this->assertSame([$phone, self::CANONICAL], [$updated->fresh()->phone, $this->numberOf($updated->id)], "changed by a query to {$phone}");
        }
    }

    /** The accounts hold a different number to begin with: MySQL takes the digits of two scripts for the same, and would see no change. */
    public function test_a_number_no_market_can_read_and_no_number_at_all_leave_the_column_empty(): void
    {
        foreach (['+447911123456', '12345', '০৫০১২৩৪৫৬৭', 'not a number', '', null] as $phone) {
            $customer = User::create(['f_name' => 'Layla', 'phone' => '0559999999']);
            $customer->update(['phone' => $phone]);
            $this->assertNull($this->numberOf($customer->id), 'on the model: ' . var_export($phone, true));

            $another = User::create(['f_name' => 'Huda', 'phone' => '0559999999']);
            User::where('id', $another->id)->update(['phone' => $phone]);
            $this->assertNull($this->numberOf($another->id), 'by a query: ' . var_export($phone, true));
        }
    }

    /** A number with no country code is the number of the storefront it was typed in, and does not move with its customer. */
    public function test_a_number_belongs_to_the_storefront_it_was_typed_in_for_as_long_as_it_is_the_number(): void
    {
        $this->theStorefrontServedIs('AE');
        $customer = User::create(['f_name' => 'Layla', 'phone' => '0501234567']);
        $this->assertSame('+971501234567', $this->numberOf($customer->id));

        $this->theStorefrontServedIs('SA');
        $customer->update(['f_name' => 'Laila', 'phone' => '0501234567']);
        User::where('id', $customer->id)->update(['l_name' => 'Alharbi', 'phone' => '0501234567']);
        $this->assertSame('+971501234567', $this->numberOf($customer->id), 'the same number, saved again with the rest of a profile');

        User::where('id', $customer->id)->update(['phone' => '050 123 4567']);
        $this->assertSame(self::CANONICAL, $this->numberOf($customer->id), 'another number, typed in the Saudi storefront');
    }

    public function test_a_query_that_names_several_customers_reads_the_number_of_those_it_changes(): void
    {
        $this->theStorefrontServedIs('AE');
        $emirati = User::create(['f_name' => 'Layla', 'phone' => '0501234567']);
        $this->theStorefrontServedIs('SA');
        $other = User::create(['f_name' => 'Huda', 'phone' => '0559999999']);

        User::whereIn('id', [$emirati->id, $other->id])->update(['phone' => '0501234567']);

        $this->assertSame(['+971501234567', self::CANONICAL], [$this->numberOf($emirati->id), $this->numberOf($other->id)]);
    }

    /** An account from before the column is read when it is next saved, as the backfill would read it: in the default storefront. */
    public function test_an_account_nobody_has_read_is_read_the_next_time_it_is_saved(): void
    {
        $id = $this->anAccountNobodyHasRead('050 123 4567');

        $this->theStorefrontServedIs('AE');
        User::query()->findOrFail($id)->update(['f_name' => 'Laila']);

        $this->assertSame(self::CANONICAL, $this->numberOf($id));
    }

    public function test_the_column_is_on_no_answer_about_a_customer(): void
    {
        $customer = User::create(['f_name' => 'Layla', 'phone' => '0501234567']);

        $this->assertArrayNotHasKey('canonical_phone', $customer->fresh()->toArray());
        $this->assertArrayNotHasKey('canonical_phone', \App\User::query()->findOrFail($customer->id)->toArray());
    }

    /** A release reaches the servers before its migration has run, and no save of a customer may fail in between. */
    public function test_before_the_migration_has_run_a_customer_is_saved_as_today(): void
    {
        (require database_path('migrations/2027_02_21_113700_add_canonical_phone_to_users_table.php'))->down();
        app(CustomerColumns::class)->forget();
        config(['gcc.identity.canonical_phone.checked' => true]);

        $customer = User::create(['f_name' => 'Layla', 'phone' => '0501234567']);
        $customer->update(['phone' => '0507654321']);
        User::where('id', $customer->id)->update(['phone' => '0501234567']);

        $this->assertFalse(Schema::hasColumn('users', 'canonical_phone'));
        $this->assertSame($customer->id, CustomerPhone::takenBy('+966501234567'), 'and the lookup is the one by spelling');
        $this->assertSame(Command::FAILURE, Artisan::call(self::BACKFILL, ['--write' => true]));
        $this->assertStringContainsString('run the migrations first', Artisan::output());
    }

    // ---- the accounts that were there before ----

    /** @return list<int> four accounts nobody has read: two spellings of one number, another number, and one no market can read */
    private function accountsFromBeforeTheColumn(): array
    {
        return array_map($this->anAccountNobodyHasRead(...), ['050 123 4567', '00966501234567', '0559999999', '+447911123456']);
    }

    public function test_the_backfill_writes_nothing_until_it_is_told_to(): void
    {
        $ids = $this->accountsFromBeforeTheColumn();

        $this->assertSame(Command::SUCCESS, Artisan::call(self::BACKFILL));
        $dryRun = Artisan::output();

        $this->assertSame([null, null, null, null], array_map($this->numberOf(...), $ids));
        $this->assertStringContainsString('Nothing was written.', $dryRun);
        $this->assertSame([4, 3, 1], $this->figuresOf($dryRun), 'read, would be filled, cannot be read');
    }

    public function test_the_backfill_fills_every_account_however_small_its_chunk_and_the_second_run_finds_nothing_to_do(): void
    {
        $ids = $this->accountsFromBeforeTheColumn();
        $this->anAccountNobodyHasRead(null);
        $this->anAccountNobodyHasRead('');

        Artisan::call(self::BACKFILL, ['--write' => true, '--chunk' => '1']);

        $this->assertSame([4, 3, 1], $this->figuresOf(Artisan::output()), 'an account with no phone is not read at all');
        $this->assertSame([self::CANONICAL, self::CANONICAL, '+966559999999', null], array_map($this->numberOf(...), $ids));

        Artisan::call(self::BACKFILL, ['--write' => true, '--chunk' => '1']);
        $this->assertSame([1, 0, 1], $this->figuresOf(Artisan::output()));
    }

    /** The figure to look at before the switch is turned on, on a dry run as well. It names rows, and never a number. */
    public function test_the_backfill_reports_how_many_accounts_share_one_number_and_prints_no_number(): void
    {
        [$first, $second] = $this->accountsFromBeforeTheColumn();

        foreach ([[], ['--write' => true]] as $options) {
            Artisan::call(self::BACKFILL, $options);
            $report = Artisan::output();

            $this->assertStringContainsString('Numbers held by more than one account: 1, by 2 accounts in all.', $report);
            $this->assertStringContainsString("accounts {$first}, {$second}", $report);
            $this->assertDoesNotMatchRegularExpression('/\d(?:[ ()-]*\d){5,}/', $report, 'nothing as long as a telephone number is printed');
        }
    }

    public function test_the_backfill_reads_a_number_with_no_country_code_in_the_market_it_is_told(): void
    {
        $bare = $this->anAccountNobodyHasRead('0501234567');
        $saudi = $this->anAccountNobodyHasRead('+966501234567');

        Artisan::call(self::BACKFILL, ['--write' => true, '--market' => 'ae']);

        $this->assertSame(['+971501234567', self::CANONICAL], [$this->numberOf($bare), $this->numberOf($saudi)]);
    }

    /** The store keeps running beside it: a number that is changed after it was read has been read by whoever changed it. */
    public function test_the_backfill_leaves_a_number_that_changes_while_it_runs_to_whoever_changed_it(): void
    {
        $id = $this->anAccountNobodyHasRead('0501234567');
        $changed = false;
        DB::listen(function (QueryExecuted $query) use ($id, &$changed): void {
            if (!$changed && str_contains($query->sql, 'is null') && str_contains($query->sql, 'select')) {
                $changed = true;
                DB::table('users')->where('id', $id)->update(['phone' => '0559999999']);
            }
        });

        Artisan::call(self::BACKFILL, ['--write' => true]);

        $this->assertTrue($changed, 'the change was made between the read and the write');
        $this->assertNull($this->numberOf($id), 'the number that was read is no longer theirs, so it was not written');
    }

    /** @return array<string, array{array<string, string>}> */
    public static function optionsItCannotWorkWith(): array
    {
        return [
            'a chunk of nothing' => [['--chunk' => '0']],
            'a chunk that is a word' => [['--chunk' => 'many']],
            'a market of another platform' => [['--market' => 'GB']],
        ];
    }

    #[DataProvider('optionsItCannotWorkWith')]
    public function test_the_backfill_refuses_what_it_cannot_work_with(array $options): void
    {
        $ids = $this->accountsFromBeforeTheColumn();

        $this->assertSame(Command::FAILURE, Artisan::call(self::BACKFILL, $options + ['--write' => true]));

        $this->assertSame([null, null, null, null], array_map($this->numberOf(...), $ids));
    }

    /** @return list<int> the three figures of the printed table */
    private function figuresOf(string $report): array
    {
        $this->assertSame(1, preg_match('/^\|\s*(\d+)\s*\|\s*(\d+)\s*\|\s*(\d+)\s*\|$/m', $report, $figures), $report);

        return array_map('intval', array_slice($figures, 1));
    }
}
