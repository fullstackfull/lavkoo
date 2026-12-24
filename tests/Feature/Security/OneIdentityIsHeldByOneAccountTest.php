<?php

namespace Tests\Feature\Security;

use App\Exceptions\IdentityAlreadyHeldException;
use App\Models\User;
use App\Services\Identity\CustomerIdentityClaims;
use Illuminate\Console\Command;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\BuildsRestCustomerAuthSchema;
use Tests\TestCase;

/**
 * A duplicate e-mail or phone cannot be stored: the register's unique key stands behind every write of a customer (A2-01, a:466).
 *
 * What each path answers, and what two requests at one moment get, is in {@see ASecondAccountForOneNumberIsRefusedOnEveryPathTest} and
 * {@see \Tests\Feature\Concurrency\TwoAccountsForOneIdentityAtOnceTest}. This is the register itself: who owns a row, when it moves, when it is
 * given back, what a row left behind is worth, and what the accounts that were there before get from the backfill.
 */
class OneIdentityIsHeldByOneAccountTest extends TestCase
{
    use AddsTheCustomerColumns;
    use BuildsRestCustomerAuthSchema;

    private const BACKFILL = 'gcc:identity:claim-identities';

    private const ADDRESS = 'layla@example.test';

    private const NUMBER = '+966501234567';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildRestCustomerAuthSchema();
        $this->addTheCustomerColumns();
        (require database_path('migrations/2026_12_28_100200_create_customer_registration_claims_table.php'))->up();
        $this->switches(on: true);
    }

    private function switches(bool $on): void
    {
        config(['gcc.identity.canonical_phone.checked' => $on, 'gcc.identity.canonical_email.checked' => $on]);
    }

    /** @param array<string, mixed> $of */
    private function account(array $of): User
    {
        return User::create($of + ['f_name' => 'Layla', 'password' => 'irrelevant']);
    }

    /** A row that was there before the register was asked. */
    private function anOlderAccount(?string $email, ?string $phone): int
    {
        return (int) DB::table('users')->insertGetId(['f_name' => 'Older', 'email' => $email, 'phone' => $phone]);
    }

    /** @return array<string, int> */
    private function owners(): array
    {
        return DB::table(CustomerIdentityClaims::TABLE)->orderBy('identity')->pluck('user_id', 'identity')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    private function assertRefused(string $kind, int $holder, callable $write): void
    {
        $before = [DB::table('users')->orderBy('id')->get()->all(), $this->owners()];

        try {
            $write();
        } catch (IdentityAlreadyHeldException $held) {
            $this->assertSame([$kind, $holder], [$held->kind, $held->holderId]);
            $this->assertStringNotContainsString((string) $holder, $held->getMessage());
            $this->assertEquals($before, [DB::table('users')->orderBy('id')->get()->all(), $this->owners()], 'nothing of a refused write is kept');

            return;
        }

        $this->fail("A second account for one {$kind} was stored.");
    }

    // ---- who owns a row ----

    public function test_an_account_owns_one_row_for_its_address_and_one_for_its_number(): void
    {
        $layla = $this->account(['email' => 'Layla@Example.test.', 'phone' => '050 123 4567']);

        $this->assertSame(['email:' . self::ADDRESS => $layla->id, 'phone:' . self::NUMBER => $layla->id], $this->owners());
        $this->assertRefused('email', $layla->id, fn () => $this->account(['email' => 'LAYLA@example.test', 'phone' => '0559999999']));
        $this->assertRefused('phone', $layla->id, fn () => $this->account(['email' => 'huda@example.test', 'phone' => '00966501234567']));
    }

    /** A delete that looks for the rows of an account locks the place of the next one, although this account had none to give back. */
    public function test_a_new_account_gives_nothing_back_so_it_never_stands_in_the_way_of_the_next(): void
    {
        $deletes = [];
        DB::listen(static function (QueryExecuted $query) use (&$deletes): void {
            if (str_starts_with($query->sql, 'delete') && str_contains($query->sql, CustomerIdentityClaims::TABLE)) {
                $deletes[] = $query->sql;
            }
        });

        $layla = $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER]);
        $this->assertSame([], $deletes);

        $layla->update(['phone' => '0559999999']);
        $this->assertCount(1, $deletes, 'and one that changes its number gives the old one back');
        $this->assertMatchesRegularExpression('/where ["`]id["`] in/', $deletes[0], 'by the row it read, not by looking for it');
    }

    public function test_an_account_with_neither_owns_nothing_and_keeps_nobody_out(): void
    {
        $this->account(['email' => null, 'phone' => '']);
        $this->account(['email' => '', 'phone' => null]);

        $this->assertSame(2, DB::table('users')->count());
        $this->assertSame([], $this->owners());
    }

    /** An engine's collation takes `é` for `e`; the register does not, and neither is a long address cut short to look like another. */
    public function test_two_addresses_that_only_look_alike_are_two(): void
    {
        $long = str_repeat('a', 190);
        foreach (['rene@example.test', 'rené@example.test', "{$long}1@example.test", "{$long}2@example.test"] as $address) {
            $this->account(['email' => $address]);
        }

        $this->assertCount(4, $this->owners());
        $this->assertSame(4, DB::table('users')->count());
        foreach (array_keys($this->owners()) as $identity) {
            $this->assertLessThanOrEqual(191, strlen($identity));
        }
    }

    // ---- it moves, and it is given back ----

    /** @return array<string, array{string}> */
    public static function howACustomerIsWritten(): array
    {
        return ['on the model' => ['model'], 'by a mass update' => ['mass']];
    }

    private function write(string $how, User $customer, array $values): void
    {
        $how === 'model' ? User::findOrFail($customer->id)->update($values) : User::where('id', $customer->id)->update($values);
    }

    #[DataProvider('howACustomerIsWritten')]
    public function test_a_changed_address_or_number_moves_the_row_and_frees_the_old_one(string $how): void
    {
        $layla = $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER]);
        $huda = $this->account(['email' => 'huda@example.test', 'phone' => '0559999999']);

        $this->assertRefused('phone', $layla->id, fn () => $this->write($how, $huda, ['phone' => '0501234567']));
        $this->assertRefused('email', $layla->id, fn () => $this->write($how, $huda, ['email' => 'Layla@example.test']));

        $this->write($how, $layla, ['email' => 'new@example.test', 'phone' => '0508888888']);
        $this->assertSame(
            ['email:huda@example.test' => $huda->id, 'email:new@example.test' => $layla->id, 'phone:+966508888888' => $layla->id, 'phone:+966559999999' => $huda->id],
            $this->owners(),
        );

        $this->write($how, $huda, ['email' => self::ADDRESS, 'phone' => '0501234567']);
        $this->assertSame($huda->id, $this->owners()['phone:' . self::NUMBER]);

        $this->write($how, $huda, ['email' => null]);
        $this->assertArrayNotHasKey('email:' . self::ADDRESS, $this->owners());
    }

    #[DataProvider('howACustomerIsWritten')]
    public function test_the_same_number_or_address_spelled_again_is_not_a_change(string $how): void
    {
        $layla = $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER]);
        $twin = $this->anOlderAccount(email: self::ADDRESS, phone: '0501234567');

        $this->write($how, $layla, ['email' => 'LAYLA@example.test', 'phone' => '0501234567', 'f_name' => 'Leila']);

        $this->assertSame('Leila', User::findOrFail($layla->id)->f_name);
        $this->assertSame([$layla->id, $layla->id], array_values($this->owners()));
        $this->write($how, User::findOrFail($twin), ['f_name' => 'Still served', 'phone' => '966501234567']);
        $this->assertSame('Still served', User::findOrFail($twin)->f_name, 'an account that shares an identity already keeps working');
    }

    public function test_one_mass_update_cannot_give_one_number_to_two_accounts(): void
    {
        $first = $this->account(['email' => 'a@example.test', 'phone' => null]);
        $this->account(['email' => 'b@example.test', 'phone' => null]);

        $this->assertRefused('phone', $first->id, fn () => User::whereNull('phone')->update(['phone' => self::NUMBER]));
    }

    public function test_a_deleted_account_gives_both_back(): void
    {
        $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER])->delete();
        $this->assertSame([], $this->owners());

        $again = $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER]);
        User::where('id', $again->id)->delete();
        $this->assertSame([], $this->owners());
        $this->assertSame(0, DB::table('users')->count());
    }

    // ---- accounts and rows from before ----

    public function test_an_older_account_without_a_row_keeps_a_second_one_out(): void
    {
        $older = $this->anOlderAccount(email: self::ADDRESS, phone: '0501234567');

        $this->assertRefused('phone', $older, fn () => $this->account(['email' => 'x@example.test', 'phone' => self::NUMBER]));
        $this->assertRefused('email', $older, fn () => $this->account(['email' => 'LAYLA@example.test', 'phone' => '0559999999']));
    }

    /** The switch was off while its account changed or went away, so the row was left behind. It keeps nobody out. */
    public function test_a_row_whose_account_no_longer_holds_the_identity_is_taken_over(): void
    {
        $moved = $this->anOlderAccount(email: 'moved@example.test', phone: '0507777777');
        DB::table(CustomerIdentityClaims::TABLE)->insert([
            ['identity' => 'email:' . self::ADDRESS, 'user_id' => $moved],
            ['identity' => 'phone:' . self::NUMBER, 'user_id' => 999],
        ]);

        $layla = $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER]);

        $this->assertSame([$layla->id, $layla->id], array_values($this->owners()));
    }

    // ---- off ----

    public function test_with_both_switches_off_nothing_is_asked_and_nothing_is_written(): void
    {
        $this->switches(on: false);
        $asked = [];
        DB::listen(static function (QueryExecuted $query) use (&$asked): void {
            $asked[] = $query->sql;
        });

        $first = $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER]);
        $second = $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER]);
        User::where('id', $second->id)->update(['email' => 'other@example.test']);
        $second->delete();

        $this->assertSame([], preg_grep('/registration_claims/', $asked));
        $this->assertSame([], $this->owners());
        $this->assertSame([$first->id], User::pluck('id')->all());
    }

    public function test_until_the_register_is_there_an_account_is_written_as_it_is_today(): void
    {
        DB::getSchemaBuilder()->drop(CustomerIdentityClaims::TABLE);

        $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER]);
        $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER]);

        $this->assertSame(2, DB::table('users')->count());
    }

    /** Each kind follows its own switch. */
    public function test_one_switch_guards_one_kind(): void
    {
        config(['gcc.identity.canonical_email.checked' => false]);

        $layla = $this->account(['email' => self::ADDRESS, 'phone' => self::NUMBER]);
        $this->account(['email' => self::ADDRESS, 'phone' => '0559999999']);

        $this->assertSame(['phone:' . self::NUMBER => $layla->id], array_slice($this->owners(), 0, 1));
        $this->assertCount(2, $this->owners());
    }

    // ---- the backfill ----

    /** @param array<string, mixed> $options */
    private function backfill(array $options = [], int $answers = Command::SUCCESS): string
    {
        $answer = Artisan::call(self::BACKFILL, $options);
        $printed = Artisan::output();
        $this->assertSame($answers, $answer, $printed);

        return $printed;
    }

    public function test_the_backfill_gives_each_identity_to_its_oldest_account_and_names_the_others_by_id(): void
    {
        $this->switches(on: false);
        $oldest = $this->anOlderAccount(email: 'Layla@example.test', phone: '0501234567');
        $twin = $this->anOlderAccount(email: 'twin@example.test', phone: self::NUMBER);
        $third = $this->anOlderAccount(email: 'layla@example.test.', phone: '+447911123456');
        $nobody = $this->anOlderAccount(email: null, phone: '');
        // A payment registered the second one while the switch was off, before the first one was asked about.
        DB::table(CustomerIdentityClaims::TABLE)->insert(['identity' => 'phone:' . self::NUMBER, 'user_id' => $twin]);
        $accounts = DB::table('users')->orderBy('id')->get()->all();

        $dry = $this->backfill();
        $this->assertStringContainsString('Nothing was written', $dry);
        $this->assertSame(['phone:' . self::NUMBER => $twin], $this->owners());

        $written = $this->backfill(['--write' => true, '--chunk' => 1, '--expect-database' => DB::connection()->getDatabaseName()]);
        $expected = [
            'email:' . self::ADDRESS => $oldest, 'email:twin@example.test' => $twin,
            'phone:+447911123456' => $third, 'phone:' . self::NUMBER => $oldest,
        ];
        $this->assertSame($expected, $this->owners());
        $this->assertStringContainsString("phone: account {$oldest} owns it, held as well by {$twin}", $written);
        $this->assertStringContainsString("email: account {$oldest} owns it, held as well by {$third}", $written);
        foreach ([$dry, $written] as $printed) {
            $this->assertDoesNotMatchRegularExpression('/@|\d{7}/', $printed, 'no address and no number is printed');
        }

        $this->backfill(['--write' => true, '--expect-database' => DB::connection()->getDatabaseName()]);
        $this->assertSame($expected, $this->owners(), 'a second run changes nothing');
        $this->assertEquals($accounts, DB::table('users')->orderBy('id')->get()->all(), 'and no account is touched');
        $this->assertNotContains($nobody, $this->owners());
    }

    public function test_the_backfill_writes_only_where_it_is_told_to(): void
    {
        $this->anOlderAccount(email: self::ADDRESS, phone: self::NUMBER);
        $here = ['--expect-database' => DB::connection()->getDatabaseName()];

        $this->backfill(['--write' => true], Command::FAILURE);
        $this->backfill(['--write' => true, '--expect-database' => 'another'], Command::FAILURE);
        $this->backfill(['--expect-database' => 'another'], Command::FAILURE);
        $this->backfill(['--chunk' => '0'], Command::FAILURE);
        app()->detectEnvironment(static fn (): string => 'production');
        $this->backfill(['--write' => true] + $here, Command::FAILURE);
        $this->assertSame([], $this->owners());

        $this->backfill(['--write' => true, '--allow-production' => true] + $here);
        $this->assertCount(2, $this->owners());
    }

    /** After it, an account that was there before is refused by the key and not only by the reading. */
    public function test_what_the_backfill_wrote_moves_with_its_account(): void
    {
        $older = $this->anOlderAccount(email: self::ADDRESS, phone: '0501234567');
        $this->backfill(['--write' => true, '--expect-database' => DB::connection()->getDatabaseName()]);

        User::findOrFail($older)->update(['phone' => '0508888888']);

        $this->assertSame(['email:' . self::ADDRESS => $older, 'phone:+966508888888' => $older], $this->owners());
    }
}
