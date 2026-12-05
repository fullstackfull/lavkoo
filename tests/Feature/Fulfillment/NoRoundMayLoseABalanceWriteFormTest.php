<?php

namespace Tests\Feature\Fulfillment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PlatformWriteScanner;

/**
 * The ledger of every form of money write that the guard on users.wallet_balance and users.loyalty_point (WalletBalanceWritersTest) has EVER been shown to miss, and the one
 * test that says it still reports each of them.
 *
 * It exists because three rounds in a row closed the misses they were handed and opened a wider hole in the same change, each time by narrowing the reading that had caught the
 * other set:
 *
 *   9f6bc526 missed 26 forms of array and attribute write. a9f5ec43 closed them by following an array into the call that writes it.
 *   7465de7d missed 10 forms of raw SQL -- eight with a `where` in front of the SET clause, two behind a bare `--`. 8a0d86c8 closed them by isolating the clause that assigns,
 *            and in the same change gated the SQL side on a whitelist of receiver methods.
 *   19a8545d missed 21 forms because of that gate: `DB::select` and a PDO `exec` run arbitrary SQL and are on no such list, and an array of amounts handed on to a name the
 *            reader cannot follow was reported only when the handing could be resolved. Every one of the 21 was reported by BOTH earlier heads.
 *
 * Each round's own test file was green. What was missing was a place where the forms of the round before are still asserted, so this is that place: a form enters this ledger
 * when it is shown to have been missed and never leaves it. A round that trades one reading for another now goes red here, which is the only thing that makes the trade
 * visible -- a count of tests does not move, and a list in a docblock is a list someone has to remember.
 *
 * This asks a different question from WalletBalanceWritersTest::writesAndNonWrites(), which pins HOW MANY writes of WHAT KIND each form reports and, as importantly, every
 * form that must stay QUIET. This file pins only that the form is reported at all, because that is the property that cannot be satisfied by weakening the scanner: the
 * expected value here is "not nothing", so there is no number to adjust and no kind to rename. Deleting a case is the only way past it, and the count below makes that red too.
 *
 * Every form in it moves money, and the third round's twenty-one were measured rather than assumed: every distinct statement they reduce to was run on MariaDB 10.11.14 against
 * a `decimal(40,20)` column seeded at 350.12345678901234567890 and read back 0.00000000000000000000 -- the plain update, the decrement, the insert, the upsert and the
 * `on duplicate key update`, whichever of `DB::select`, a PDO `exec`, `selectOne`, `scalar`, `cursor`, a prepared statement or another file's method carries them to the engine.
 * None of them is a read. Where a form in this list turns out NOT to move money, the thing to do is to prove that on the engine and say so, not to assert it here.
 */
final class NoRoundMayLoseABalanceWriteFormTest extends TestCase
{
    private const FIRST_ROUND = '9f6bc526';

    private const SECOND_ROUND = '7465de7d';

    private const THIRD_ROUND = '19a8545d';

    private const FOURTH_ROUND = '61899f41';

    /**
     * How many cases each round put in this ledger, and how many writes they hold. Asserted, so that a case cannot be taken out of the provider to make a round green: the
     * forms of a round are closed by reading them, not by shortening the list of them.
     *
     * @var array<string, array{cases: int, writes: int}>
     */
    private const WHAT_EACH_ROUND_LOST = [
        self::FIRST_ROUND => ['cases' => 23, 'writes' => 26],
        self::SECOND_ROUND => ['cases' => 10, 'writes' => 10],
        self::THIRD_ROUND => ['cases' => 21, 'writes' => 21],
        // Twenty-one, in two sets: seven forms of executable comment and fourteen ways of assembling the column's name into a statement. The round named both and closed
        // neither, so both are on its head.
        self::FOURTH_ROUND => ['cases' => 21, 'writes' => 21],
    ];

    /**
     * Every form, with the head that lost it. The third round's twenty-one are the ten the verifier named, in the files it named them in, and eleven more of the same two
     * shapes -- a row-changing statement handed to something other than the six whitelisted methods, and an array of amounts whose handing the reader cannot follow.
     *
     * @return array<string, array{string, string, string}> name => [the head that lost it, the source, the column]
     */
    public static function everyFormARoundHasLost(): array
    {
        return array_merge(
            self::theFirstRoundsArrayAndAttributeForms(),
            self::theSecondRoundsRawSqlForms(),
            self::theThirdRoundsUngatedForms(),
            self::theFourthRoundsExecutableCommentForms(),
            self::theFourthRoundsAssembledNameForms(),
        );
    }

    /**
     * 61899f41 read a column name only where it was INTERPOLATED into the SQL, so every other way of assembling one into a statement went unseen: concatenation, sprintf,
     * vsprintf, implode, str_replace, strtr, and appending across statements. The round named the loss and left it open, which is why it is on its own head and not an
     * earlier one.
     *
     * This is NOT the declared limit of the reader. The limit it declares is a name it never sees -- out of config(), off a database row, arriving as an argument. In every
     * form below the file spells the name in full, in a variable, a constant or a literal argument, and the machinery already registers all three; only the interpolated
     * spelling was read. Two of them do not even hold the name indirectly: sprintf and implode are handed `'wallet_balance'` as a literal.
     *
     * Every one was run on MariaDB 10.11.14 against a `decimal(40,20)` seeded at 350.12345678901234567890: thirteen read back 0.00000000000000000000, and the concatenated
     * INSERT wrote a 0 balance into a new row (its `on duplicate key update` variant zeroes an existing one). The statement each assembles to was built by the expression
     * written here, not by hand, so what was measured is the assembly and not a statement resembling it.
     *
     * @return array<string, array{string, string, string}>
     */
    private static function theFourthRoundsAssembledNameForms(): array
    {
        $round = self::FOURTH_ROUND;

        return [
            'raw SQL whose column name is concatenated from a variable' => [$round, '$column = \'wallet_balance\'; DB::statement("update users set " . $column . " = 0");', 'wallet_balance'],
            'raw SQL whose column name is concatenated with no space around the operator' => [$round, '$column = \'wallet_balance\'; DB::statement("update users set ".$column." = 0");', 'wallet_balance'],
            'raw SQL built by sprintf out of a variable holding the name' => [$round, '$column = \'wallet_balance\'; DB::statement(sprintf("update users set %s = 0", $column));', 'wallet_balance'],
            'raw SQL built by sprintf out of the name itself' => [$round, 'DB::statement(sprintf("update users set %s = 0", \'wallet_balance\'));', 'wallet_balance'],
            'raw SQL built by vsprintf out of a list' => [$round, '$column = \'wallet_balance\'; DB::statement(vsprintf("update users set %s = 0", [$column]));', 'wallet_balance'],
            'raw SQL built by imploding the pieces of the statement' => [$round, '$column = \'wallet_balance\'; DB::statement(implode("", ["update users set ", $column, " = 0"]));', 'wallet_balance'],
            'raw SQL built by imploding whole assignments, the name spelled in full and still missed' => [$round, 'DB::statement("update users set " . implode(", ", ["wallet_balance = 0", "loyalty_point = 0"]));', 'wallet_balance'],
            'raw SQL built by putting the name in a placeholder with str_replace' => [$round, '$column = \'wallet_balance\'; DB::statement(str_replace(":c", $column, "update users set :c = 0"));', 'wallet_balance'],
            'raw SQL built by putting the name in a placeholder with strtr' => [$round, '$column = \'wallet_balance\'; DB::statement(strtr("update users set :c = 0", [":c" => $column]));', 'wallet_balance'],
            'raw SQL whose column name is appended to the statement on a line of its own' => [$round, '$column = \'wallet_balance\'; $sql = "update users set "; $sql .= $column; $sql .= " = 0"; DB::statement($sql);', 'wallet_balance'],
            'raw SQL half built in a variable and finished at the call that runs it' => [$round, '$column = \'wallet_balance\'; $sql = "update users set " . $column; DB::statement($sql . " = 0");', 'wallet_balance'],
            'raw SQL built by sprintf out of a constant' => [$round, 'class X { private const C = \'wallet_balance\'; public function z() { DB::statement(sprintf("update users set %s = 0", self::C)); } }', 'wallet_balance'],
            'raw SQL whose column name is read out of a list a constant holds by its number' => [$round, 'class X { private const C = [\'wallet_balance\']; public function z() { DB::statement("update users set " . self::C[0] . " = 0"); } }', 'wallet_balance'],
            'raw SQL that inserts a column list concatenated from a variable' => [$round, '$column = \'wallet_balance\'; DB::statement("insert into users (id, " . $column . ") values (1, 0)");', 'wallet_balance'],
        ];
    }

    /**
     * 9f6bc526 read an array key as a write only where its value was not a string, and read an attribute write only in the spellings it had thought of. Closed at a9f5ec43 by
     * following the array into the call that writes it, whatever the value, and by reading the rest of the spellings.
     *
     * @return array<string, array{string, string, string}>
     */
    private static function theFirstRoundsArrayAndAttributeForms(): array
    {
        $round = self::FIRST_ROUND;

        return [
            'an update array whose value is a string, which a database writes as a number' => [$round, "DB::table('users')->update(['wallet_balance' => '0']);", 'wallet_balance'],
            'an update array whose value is an interpolated string' => [$round, "DB::table('users')->update(['loyalty_point' => \"{\$amount}\"]);", 'loyalty_point'],
            'an update array whose value is the empty string' => [$round, "DB::table('users')->update(['wallet_balance' => '']);", 'wallet_balance'],
            'an update array built in a variable whose value is a string' => [$round, "\$values = ['wallet_balance' => '0'];\nDB::table('users')->update(\$values);", 'wallet_balance'],
            'an update array built in a property whose value is a string' => [$round, "class X { private \$values = ['loyalty_point' => '0'];\npublic function z() { DB::table('users')->update(\$this->values); } }", 'loyalty_point'],
            'an upsert whose value is a string' => [$round, "DB::table('users')->upsert([['id' => 1, 'wallet_balance' => '9999']], ['id'], ['wallet_balance']);", 'wallet_balance'],
            'an updateOrInsert whose value is a string' => [$round, "DB::table('users')->updateOrInsert(['id' => 1], ['wallet_balance' => '9999']);", 'wallet_balance'],
            'a fill whose value is a string' => [$round, "\$user->fill(['wallet_balance' => '9999'])->save();", 'wallet_balance'],
            'setRawAttributes' => [$round, "\$user->setRawAttributes(['loyalty_point' => '5'], true);", 'loyalty_point'],
            'the key qualified by its table' => [$round, "DB::table('users')->join('tops', 'tops.user_id', '=', 'users.id')->update(['users.wallet_balance' => 0]);", 'wallet_balance'],
            'the key qualified by an alias' => [$round, "DB::table('users as u')->update(['u.wallet_balance' => 0]);", 'wallet_balance'],
            'increment and decrement called with named arguments, which this project asks for' => [$round, "\$user->increment(column: 'wallet_balance', amount: 5);\n\$user->decrement(column: 'wallet_balance', amount: 1);", 'wallet_balance'],
            'setAttribute called with named arguments' => [$round, "\$user->setAttribute(key: 'loyalty_point', value: 3);", 'loyalty_point'],
            'offsetSet, which is what the array access of a model calls' => [$round, "\$user->offsetSet('loyalty_point', 3);", 'loyalty_point'],
            'the array access of a model' => [$round, "\$user['wallet_balance'] = 5;", 'wallet_balance'],
            'the rarer compound assignments' => [$round, '$user->wallet_balance %= 100; $user->wallet_balance **= 2; $user->wallet_balance <<= 1;', 'wallet_balance'],
            'an assignment with a space either side of the arrow' => [$round, '$user -> wallet_balance = 5;', 'wallet_balance'],
            'an assignment with a newline after the arrow' => [$round, "\$user->\n    loyalty_point = 1;", 'loyalty_point'],
            'the column held by a property of the class that writes it' => [$round, "class X { private string \$column = 'wallet_balance';\npublic function z() { DB::table('users')->update([\$this->column => 0]); } }", 'wallet_balance'],
            'the column read out of a list a constant holds' => [$round, "class X { private const MONEY = ['wallet' => 'wallet_balance'];\npublic function z() { DB::table('users')->update([self::MONEY['wallet'] => 0]); } }", 'wallet_balance'],
            'raw SQL behind a block comment' => [$round, 'DB::statement("/* nightly reset */ update users set wallet_balance = 0");', 'wallet_balance'],
            'raw SQL behind a comment line' => [$round, 'DB::unprepared("-- reset\nupdate users set wallet_balance = 0");', 'wallet_balance'],
            'raw SQL with a semicolon inside one of its literals' => [$round, 'DB::statement("update users set remark = \'cleared; see ticket\', wallet_balance = 0");', 'wallet_balance'],
        ];
    }

    /**
     * 7465de7d cut a statement at its first `where` instead of isolating the clause that assigns, so every statement with a `where` in front of its SET clause read as no
     * write; and it asked for a space after a `--`, so a bare marker left the statement behind it unread. Closed at 8a0d86c8 and 25846921.
     *
     * @return array<string, array{string, string, string}>
     */
    private static function theSecondRoundsRawSqlForms(): array
    {
        $round = self::SECOND_ROUND;

        return [
            'raw SQL whose set clause follows the where of a join subquery' => [$round, 'DB::statement("update users u join (select id from tops where paid = 1) t on t.id = u.id set u.wallet_balance = 0");', 'wallet_balance'],
            'raw SQL whose set clause follows a literal that spells where' => [$round, 'DB::statement("update users set remark = \'where it went\', wallet_balance = 0, loyalty_point = 1");', 'wallet_balance'],
            'raw SQL whose set clause holds a subselect with a where' => [$round, 'DB::statement("update users set is_active = (select 1 from users where id > 0 limit 1), wallet_balance = 0");', 'wallet_balance'],
            'raw SQL whose set clause counts rows in a subselect with a where' => [$round, 'DB::statement("update users set loyalty_point = (select count(*) from logs where ok = 1), wallet_balance = 0");', 'wallet_balance'],
            'raw SQL whose join condition holds a subquery with a where' => [$round, 'DB::statement("UPDATE users u JOIN tops t ON t.id = u.id AND t.id IN (SELECT id FROM z WHERE ok = 1) SET u.wallet_balance = 0");', 'wallet_balance'],
            'raw SQL that upserts from a select with a where' => [$round, 'DB::statement("insert into users (id) select id from z where ok = 1 on duplicate key update wallet_balance = 0");', 'wallet_balance'],
            'raw SQL in a nowdoc whose set clause follows the where of a join subquery' => [$round, "DB::unprepared(<<<'SQL'\nupdate users u join (select id from tops where paid = 1) t on t.id = u.id set u.wallet_balance = 0\nSQL);", 'wallet_balance'],
            'raw SQL whose set clause reads a note out of a subselect with a where' => [$round, 'DB::statement("update users set remark = (select note from audit_notes where audit_notes.user_id = users.id), wallet_balance = 0, loyalty_point = 0");', 'wallet_balance'],
            'raw SQL behind a comment line that is only its marker' => [$round, 'DB::statement("--\nupdate users set wallet_balance = 0, loyalty_point = 0");', 'wallet_balance'],
            'raw SQL behind a comment line that is only its marker and a carriage return' => [$round, 'DB::statement("--\r\nupdate users set wallet_balance = 0, loyalty_point = 0");', 'wallet_balance'],
        ];
    }

    /**
     * 19a8545d gated the SQL side on a whitelist of six receiver methods and the array side on a handing it could resolve. The two shapes below walk past both gates, and both
     * earlier heads reported every one of them, because both read a SQL string wherever it stood and an array of amounts wherever it stood.
     *
     * The ten the verifier named are marked. `DB::select` executes an UPDATE on MySQL and MariaDB and returns no rows; so does a PDO `exec`, `selectOne`, `scalar`, `cursor`, a
     * prepared statement executed, and the method of any other file the string is handed to. That is why the reading is no longer gated on a name.
     *
     * @return array<string, array{string, string, string}>
     */
    private static function theThirdRoundsUngatedForms(): array
    {
        $round = self::THIRD_ROUND;

        return [
            // PL1 and PL2, planted in the branch's own listed migration 2025_07_13_021823_modify_wallet_balance_column_in_users_table.php.
            'DB::select running an update, in a migration' => [$round, 'DB::select("update users set wallet_balance = 0");', 'wallet_balance'],
            'a PDO exec running an update, in a migration' => [$round, 'DB::connection()->getPdo()->exec("update users set wallet_balance = 0");', 'wallet_balance'],
            // PL8, planted in database/seeds/DatabaseSeeder.php, and PL11, planted in app/Http/Controllers/Web/UserWalletController.php.
            'DB::select running an update, in a seeder' => [$round, 'DB::select("update users set wallet_balance = 0 where id > 0");', 'wallet_balance'],
            'DB::select running an update, in a controller' => [$round, 'DB::select("update users set wallet_balance = wallet_balance - 5 where id = 1");', 'wallet_balance'],
            // PL10, planted inside the listed writer app/Utils/CustomerManager.php, where being on the writers list granted it no permission.
            'a PDO exec inside a listed writer' => [$round, "\$pdo = DB::getPdo();\n\$pdo->exec(\"update users set wallet_balance = 0\");", 'wallet_balance'],
            // PL6: the string reaches the call through a second variable, so the one hop the gate followed was not enough.
            'a two-hop SQL string' => [$round, "\$part = \"update users set wallet_balance = 0\";\n\$sql = \$part;\nDB::statement(\$sql);", 'wallet_balance'],
            'DB::select running an update of the points' => [$round, 'DB::select("update users set loyalty_point = 0");', 'loyalty_point'],
            'DB::selectOne running an update' => [$round, 'DB::selectOne("update users set wallet_balance = 0");', 'wallet_balance'],
            'DB::scalar running an update' => [$round, 'DB::scalar("update users set loyalty_point = 0");', 'loyalty_point'],
            'DB::cursor running an update' => [$round, 'DB::cursor("update users set wallet_balance = 0");', 'wallet_balance'],
            'a prepared statement executed' => [$round, "\$st = DB::getPdo()->prepare(\"update users set wallet_balance = 0\");\n\$st->execute();", 'wallet_balance'],
            'SQL handed to a method of another file, which runs it there' => [$round, '$this->runner->run("update users set wallet_balance = 0");', 'wallet_balance'],
            'SQL handed to a plain function' => [$round, 'run_sql("update users set wallet_balance = 0");', 'wallet_balance'],
            'an upsert run through DB::select' => [$round, 'DB::select("insert into users (id) values (1) on duplicate key update wallet_balance = 0");', 'wallet_balance'],
            'an insert run through DB::select' => [$round, 'DB::select("insert into users (id, wallet_balance) values (1, 0)");', 'wallet_balance'],
            // PL4, PL5, PL7 and PL12: an array of amounts whose handing the reader cannot follow. Each was reported by both earlier heads because the value is no cast.
            'a ternary-valued array' => [$round, "\$values = ['wallet_balance' => \$refund ? 0 : \$credit];\n\$this->writer->persist(\$values);", 'wallet_balance'],
            'an array merged into a variable with array_merge' => [$round, "\$values = array_merge(\$base, ['wallet_balance' => 0]);\n\$this->writer->persist(\$values);", 'wallet_balance'],
            'rows appended with the empty subscript and then upserted' => [$round, "\$rows[] = ['id' => 1, 'wallet_balance' => 0];\nDB::table('users')->upsert(\$rows, ['id']);", 'wallet_balance'],
            'an arm of a match' => [$round, "\$values = match (\$type) { 'credit' => ['wallet_balance' => \$amount], default => [] };\n\$this->writer->persist(\$values);", 'wallet_balance'],
            'an array that reaches its write through a second variable' => [$round, "\$first = ['wallet_balance' => 0];\n\$second = \$first;\nDB::table('users')->update(\$second);", 'wallet_balance'],
            'an array handed to a method of another file' => [$round, "\$this->repository->store(['loyalty_point' => \$points]);", 'loyalty_point'],
        ];
    }

    /**
     * 61899f41 is the only head in this ledger that NAMED its loss and left it open: round 4's own verifier found that the reader deletes
     * what MySQL and MariaDB EXECUTE. Both engines run the contents of a `/*!` comment -- that is what the form is for -- and MariaDB runs
     * the contents of a `/*M!` one as well, while the reader treated every block comment as a comment and removed it. A statement that
     * lived inside one therefore reached the scanner as no statement at all. Closed by unwrapping an executable comment instead of
     * removing it (PlatformWriteScanner::withSqlCommentsRead).
     *
     * The wrapper need not hold a whole statement, and the sixth form below is the one that matters most: the verb sits outside the
     * comment and only the balance assignment is inside it, so the old reading did not lose the statement -- it kept the statement and
     * dropped the money write out of the middle of it, leaving a write of the points that looked complete.
     *
     * MEASURED, on the engine rounds 1-3 measured on: MariaDB 10.11.14, a `decimal(40,20)` seeded at 350.12345678901234567890, each
     * statement run through the client and the column read back. All seven wrote -- 0.00000000000000000000, or the row inserted -- and a
     * plain `/* ... ` comment did not. Round 4 also recorded that `/*!99999` is "correctly inert, so the version gate is honoured": that is
     * true of THAT server and is not a property of the source, and it is why no gate is read. On MariaDB 10.11.14 the gate is not even
     * monotonic -- `/*!50600` ran, `/*!50700` through `/*!99999` did not, `/*!100000` and `/*!101114` ran again, `/*!110402` did not --
     * because MariaDB answers `/*!` from a MySQL-compatibility number AND from its own. So the third form below is ALIVE on that MariaDB
     * and dead on MySQL 8.0, and `/*!80000` is the reverse: one source, opposite verdicts, on the two engines this project's money shard
     * runs. tests/Feature/Fulfillment/ExecutableCommentsRunOnTheEngineTest takes all of these readings again on whichever engine runs it.
     *
     * A gate shut on BOTH engines -- `/*!999999` -- is reported too, and is not in this ledger, because it moves no money on either and
     * this ledger is for forms that do. It is pinned as a deliberate false alarm in WalletBalanceWritersTest::writesAndNonWrites(),
     * alongside the two markers no engine runs at all: `/*m!` is lowercase and `/* !` has a space, and both were measured inert.
     *
     * @return array<string, array{string, string, string}>
     */
    private static function theFourthRoundsExecutableCommentForms(): array
    {
        $round = self::FOURTH_ROUND;

        return [
            'raw SQL inside an executable comment' => [$round, 'DB::statement("/*! update users set wallet_balance = 0 */");', 'wallet_balance'],
            'raw SQL inside an executable comment gated below the server' => [$round, 'DB::statement("/*!50000 update users set wallet_balance = 0 */");', 'wallet_balance'],
            'raw SQL inside an executable comment gated at the server\'s own number, which MySQL 8 reads as shut' => [$round, 'DB::statement("/*!100000 update users set loyalty_point = 0 */");', 'loyalty_point'],
            'raw SQL inside a MariaDB-only executable comment' => [$round, 'DB::statement("/*M! update users set wallet_balance = 0 */");', 'wallet_balance'],
            'raw SQL inside a MariaDB-only executable comment with a gate' => [$round, 'DB::statement("/*M!100000 update users set wallet_balance = 0 */");', 'wallet_balance'],
            'raw SQL where only the balance assignment is inside the executable comment' => [$round, 'DB::statement("update users set /*! wallet_balance = 0, */ loyalty_point = 1 where id = 1");', 'wallet_balance'],
            'raw SQL that inserts the column inside an executable comment' => [$round, 'DB::unprepared("/*!40000 insert into users (id, wallet_balance) values (1, 0) */");', 'wallet_balance'],
        ];
    }

    /** @return list<string> the kind of each write the scanner reads in a form, the form given as the body of a PHP file */
    private static function writesReportedIn(string $form, string $column): array
    {
        return PlatformWriteScanner::columnWritesIn(code: "<?php\n" . $form . "\n", column: $column);
    }

    #[DataProvider('everyFormARoundHasLost')]
    public function test_a_form_a_round_once_lost_is_reported_again(string $round, string $form, string $column): void
    {
        $this->assertNotSame(
            [],
            self::writesReportedIn($form, $column),
            "This form of writing users.{$column} was missed at {$round} and closed afterwards. It moves money and is reported again only if the scanner still reads it: "
            . 'whatever this round changed, it has narrowed the reading that caught this one. Widen it back rather than taking this case out.',
        );
    }

    public function test_the_ledger_still_holds_every_form_of_every_round(): void
    {
        $byRound = [];
        foreach (self::everyFormARoundHasLost() as [$round, $form, $column]) {
            $byRound[$round]['cases'] = ($byRound[$round]['cases'] ?? 0) + 1;
            $byRound[$round]['writes'] = ($byRound[$round]['writes'] ?? 0) + count(self::writesReportedIn($form, $column));
        }

        $this->assertSame(
            self::WHAT_EACH_ROUND_LOST,
            $byRound,
            'A round lost this many forms of money write, holding this many writes between them. A case removed from the provider, or a form that reports a different number of '
            . 'writes than the round that lost it was handed, changes these numbers: say in the constant what changed and why, so that the next round reads it.',
        );
    }
}
