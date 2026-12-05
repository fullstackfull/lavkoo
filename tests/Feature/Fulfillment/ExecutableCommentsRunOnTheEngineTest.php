<?php

namespace Tests\Feature\Fulfillment;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\PlatformWriteScanner;
use Tests\TestCase;

/**
 * What MySQL and MariaDB actually do with an EXECUTABLE comment, read off the engine itself rather than argued from its manual.
 *
 * It exists because the source reader that guards users.wallet_balance and users.loyalty_point has to decide what a comment is, and got it
 * wrong: PlatformWriteScanner removed every block comment before looking for a verb, so a money write wrapped in `/*!` reached it as no
 * statement at all. The fix unwraps an executable comment instead of removing it, whatever version gate it carries, and the reason it reads
 * no gate is measured here: a gate opens on the SERVER's version number, so one unchanged file is live on one engine and dead on another.
 *
 * Every reading below is taken on the engine running the test, so the two CI engines -- MySQL 8.0 and MariaDB 11.4.2 -- each answer for
 * themselves, and a future engine answers without anybody re-deriving anything. SQLite is skipped: it has no executable comments, which is
 * exactly why this question cannot be settled in the SQLite suite.
 *
 * It writes to a TEMPORARY table of its own and reads nobody's data.
 */
class ExecutableCommentsRunOnTheEngineTest extends TestCase
{
    private const TABLE = 'wallet_comment_probe';

    /** The seed rounds 1 to 3 of the wallet guard measured on, on a column of the same type: a write is any change away from it. */
    private const SEEDED = '350.12345678901234567890';

    /**
     * Two gates whose verdicts differ on the two engines this project runs, which is the whole claim in two numbers: 80000 is at or below
     * MySQL 8.0's own number and above the MySQL-compatibility number MariaDB answers `/*!` from, so it runs on MySQL and not on MariaDB.
     * 100000 is below MariaDB's own number, so MariaDB runs it -- and MySQL does not merely leave it shut, it REFUSES THE STATEMENT, because
     * a MySQL version gate is exactly five digits. {@see test_a_six_digit_gate_is_mariadbs_alone_and_mysql_will_not_parse_it}.
     */
    private const GATE_MYSQL_8_OPENS = 80000;

    private const GATE_MARIADB_OPENS = 100000;

    /** What an engine did with one probe statement. A statement it would not parse did not write, but it did not leave a gate shut either. */
    private const RAN = 'ran';

    private const SHUT = 'accepted, and left shut';

    private const REFUSED = 'refused to parse';

    /** ER_PARSE_ERROR, the same number on both engines. Only this one is read as a verdict; any other failure is the test's own bug. */
    private const ER_PARSE_ERROR = 1064;

    protected function setUp(): void
    {
        parent::setUp();

        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('SQLite has no executable comments: it treats /*! as a comment, which is the reading being disproved here.');
        }

        DB::statement('drop temporary table if exists ' . self::TABLE);
        DB::statement('create temporary table ' . self::TABLE . ' (id int primary key, wallet_balance decimal(40,20) not null, loyalty_point int not null)');
    }

    protected function tearDown(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('drop temporary table if exists ' . self::TABLE);
        }

        parent::tearDown();
    }

    public function test_an_executable_comment_with_no_gate_runs_on_this_engine(): void
    {
        $this->assertTrue(
            $this->wrote('/*! update ' . self::TABLE . ' set wallet_balance = 0 */'),
            'An ungated executable comment is SQL to both engines. If this engine disagrees, say so here before the reader stops unwrapping them.',
        );
    }

    public function test_an_executable_comment_gated_below_this_engine_runs(): void
    {
        $this->assertTrue(
            $this->wrote('/*!50000 update ' . self::TABLE . ' set wallet_balance = 0 */'),
            'A gate below the server opens on every engine this project has met.',
        );
    }

    public function test_a_plain_block_comment_is_a_comment_on_this_engine(): void
    {
        $this->assertFalse(
            $this->wrote('/* update ' . self::TABLE . ' set wallet_balance = 0 */ select 1'),
            'A comment without the executable marker must stay a comment, or the reader would be right to delete executable ones too.',
        );
    }

    /** The costliest form of all: the statement survives the old reading, and only the money write is taken out of the middle of it. */
    public function test_a_statement_whose_balance_write_alone_is_wrapped_still_writes_it(): void
    {
        $this->seedTheBalance();
        DB::statement('update ' . self::TABLE . ' set /*! wallet_balance = 0, */ loyalty_point = 1 where id = 1');

        $this->assertSame(0.0, (float) $this->balance(), 'The wrapped assignment is part of the statement and the engine runs it.');
        $this->assertSame(1, (int) DB::scalar('select loyalty_point from ' . self::TABLE . ' where id = 1'), 'The unwrapped assignment runs too: one statement, both writes.');
    }

    public function test_an_insert_inside_an_executable_comment_inserts(): void
    {
        DB::table(self::TABLE)->delete();
        DB::unprepared('/*!40000 insert into ' . self::TABLE . ' (id, wallet_balance, loyalty_point) values (1, 0, 0) */');

        $this->assertSame(1, (int) DB::scalar('select count(*) from ' . self::TABLE), 'An INSERT inside an executable comment inserts.');
    }

    public function test_a_marker_this_engine_does_not_recognise_stays_a_comment(): void
    {
        $this->assertFalse($this->wrote('/*m! update ' . self::TABLE . ' set wallet_balance = 0 */ select 1'), 'The M of /*M! is case-sensitive.');
        $this->assertFalse($this->wrote('/* ! update ' . self::TABLE . ' set wallet_balance = 0 */ select 1'), 'No space is allowed before the marker.');
    }

    /** MariaDB runs `/*M!`; MySQL has never heard of it and reads it as a comment. Asked of the server rather than assumed of the image. */
    public function test_the_mariadb_only_marker_runs_on_mariadb_alone(): void
    {
        $this->assertSame(
            $this->isMariaDb(),
            $this->wrote('/*M!100000 update ' . self::TABLE . ' set wallet_balance = 0 */'),
            'A /*M! comment is MariaDB-only. This engine answered the other way: ' . $this->serverVersion(),
        );
    }

    /**
     * The third verdict, exercised on whatever engine is running rather than only asserted of the absent one.
     *
     * The case below expects a refusal from MySQL, which this container has no copy of, so without this the refusal path would reach CI
     * unread. A statement neither engine can parse proves the probe reports error 1064 as a verdict instead of letting it out as an error.
     */
    public function test_a_statement_this_engine_cannot_parse_is_recorded_as_a_refusal(): void
    {
        $this->assertSame(
            self::REFUSED,
            $this->verdictOn('update ' . self::TABLE . ' set set set'),
            'A statement no engine can parse must come back as a refusal. If it came back as ' . self::SHUT . ', the probe is swallowing '
            . 'parse errors somewhere else; if the case errored, it is not reading them at all.',
        );
    }

    /**
     * A SIX-DIGIT GATE IS MARIADB'S ALONE, AND MYSQL WILL NOT PARSE IT. Found by CI, not by reading a manual: MySQL 8 answered the three
     * cases below with error 1064, reporting the syntax error at `0 update wallet_comment_probe set wallet_balance = 0`.
     *
     * A MySQL version gate is EXACTLY five digits. Handed six, the server takes the first five as the version and the rest as the body, so
     * a `/*!100000` wrapper around an update is read as gate 10000 followed by the text `0 update ...`, which is not a statement. MariaDB's
     * own gates may be six digits, and it runs the same text.
     *
     * This sharpens the reading below rather than softening it. One unchanged line EXECUTES on one engine and is a SYNTAX ERROR on the
     * other, so what a static reader would need in order to judge the line is not just a version number but a dialect -- and a file has
     * neither attached to it.
     */
    public function test_a_six_digit_gate_is_mariadbs_alone_and_mysql_will_not_parse_it(): void
    {
        $this->assertSame(
            $this->isMariaDb() ? self::RAN : self::REFUSED,
            $this->verdictOn('/*!' . self::GATE_MARIADB_OPENS . ' update ' . self::TABLE . ' set wallet_balance = 0 */'),
            'A six-digit gate runs on MariaDB and is refused outright by MySQL. This engine (' . $this->serverVersion() . ') did neither: '
            . 're-measure and record what it did here, and check whether the five-digit limit has moved before changing anything else.',
        );
    }

    /** And the five-digit form of the same number IS a gate on both engines: the refusal above is about the digit count, nothing else. */
    public function test_the_five_digit_form_of_that_number_is_an_ordinary_shut_gate_everywhere(): void
    {
        $this->assertSame(
            self::SHUT,
            $this->verdictOn('/*!99999 update ' . self::TABLE . ' set wallet_balance = 0 */'),
            'A five-digit gate above every version this project has met is accepted and left shut on both engines. If this engine refused '
            . 'it instead, the refusal above is not about the digit count and this file\'s reading of it is wrong.',
        );
    }

    /**
     * THE READING THE READER'S DESIGN RESTS ON: one of these two gates opens on this server and the other does not, and WHICH of them is
     * which is a fact about the server. A file being read has no server attached to it, so there is no gate for a static reader to honour.
     */
    public function test_a_gates_verdict_belongs_to_the_server_and_not_to_the_file(): void
    {
        $opened = array_filter(
            [self::GATE_MYSQL_8_OPENS, self::GATE_MARIADB_OPENS],
            fn (int $gate): bool => $this->wrote('/*!' . $gate . ' update ' . self::TABLE . ' set wallet_balance = 0 */'),
        );

        $this->assertCount(
            1,
            $opened,
            'Exactly one of these two gates opens on any engine this project runs, and that is what makes the gate unreadable from the '
            . 'source alone. This engine opened ' . count($opened) . ' of them: ' . $this->serverVersion() . '. Re-measure both numbers and '
            . 'say here what moved -- do not widen the pair until one of them passes.',
        );
    }

    /** Which of the pair opened, recorded per engine. If a patch release moves a boundary this is the test that says so, and the one above still holds. */
    public function test_which_of_the_two_gates_opens_is_this_engines_number(): void
    {
        $this->assertSame(
            $this->isMariaDb() ? self::GATE_MARIADB_OPENS : self::GATE_MYSQL_8_OPENS,
            $this->wrote('/*!' . self::GATE_MARIADB_OPENS . ' update ' . self::TABLE . ' set wallet_balance = 0 */') ? self::GATE_MARIADB_OPENS : self::GATE_MYSQL_8_OPENS,
            'Measured on MariaDB 10.11.14: /*!50600 ran, /*!50700 through /*!99999 did not, /*!100000 and /*!101114 ran again, /*!110402 did '
            . 'not -- MariaDB answers /*! from a MySQL-compatibility number AND from its own, so the gate is not even monotonic there. This '
            . 'engine (' . $this->serverVersion() . ') answered differently: re-measure the window and record it here.',
        );
    }

    /**
     * The link between the engine and the change, and the half of the trade that costs something: the reader reports a balance write for
     * the gate THIS server refuses to run. That is a false alarm, deliberately, because the same two lines swap verdicts between the two
     * engines and the reader is handed neither.
     */
    public function test_the_reader_reports_even_the_form_this_engine_refused_to_run(): void
    {
        $shutHere = $this->wrote('/*!' . self::GATE_MARIADB_OPENS . ' update ' . self::TABLE . ' set wallet_balance = 0 */')
            ? self::GATE_MYSQL_8_OPENS
            : self::GATE_MARIADB_OPENS;

        foreach ([$shutHere => 'this engine did not run it', 999999 => 'no engine runs it'] as $gate => $why) {
            $this->assertFalse(
                $this->wrote('/*!' . $gate . ' update ' . self::TABLE . ' set wallet_balance = 0 */'),
                "Gate {$gate} was expected not to run on " . $this->serverVersion() . ": {$why}. This engine said: "
                    . $this->verdictOn('/*!' . $gate . ' update ' . self::TABLE . ' set wallet_balance = 0 */'),
            );
            $this->assertSame(
                ['raw SQL set'],
                PlatformWriteScanner::columnWritesIn(code: "<?php\nDB::statement(\"/*!{$gate} update users set wallet_balance = 0 */\");\n", column: 'wallet_balance'),
                "The reader must report the write anyway, although {$why}: the gate is the server's and the reader has no server. Dropping "
                . 'this alarm means dropping the catch on the engine where the same gate IS open.',
            );
        }
    }

    private function wrote(string $statement): bool
    {
        return $this->verdictOn($statement) === self::RAN;
    }

    /**
     * What this engine does with one statement, in three outcomes rather than two.
     *
     * `wrote()` used to run the probe unguarded, which was fine for as long as every form either ran or was ignored. A six-digit gate is
     * neither on MySQL: the server rejects the statement, the exception came out of the test as an ERROR, and three cases below died on an
     * engine whose answer they were written to record. Error 1064 is therefore read as the third verdict and nothing else is caught -- a
     * missing table or a typo in the probe still fails the case, which is what should happen.
     */
    private function verdictOn(string $statement): string
    {
        $this->seedTheBalance();

        try {
            DB::statement($statement);
        } catch (QueryException $refusal) {
            if ((int) ($refusal->errorInfo[1] ?? 0) !== self::ER_PARSE_ERROR) {
                throw $refusal;
            }

            return self::REFUSED;
        }

        return $this->balance() !== self::SEEDED ? self::RAN : self::SHUT;
    }

    private function seedTheBalance(): void
    {
        DB::table(self::TABLE)->delete();
        DB::table(self::TABLE)->insert(['id' => 1, 'wallet_balance' => self::SEEDED, 'loyalty_point' => 7]);
    }

    private function balance(): string
    {
        return (string) DB::scalar('select wallet_balance from ' . self::TABLE . ' where id = 1');
    }

    private function isMariaDb(): bool
    {
        return str_contains(strtolower($this->serverVersion()), 'mariadb');
    }

    private function serverVersion(): string
    {
        return (string) DB::scalar('select version()');
    }
}
