<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\TestCase;

/**
 * A transaction that asks whether a table or a column is there goes on seeing what others commit, until it reads a row itself. MySQL 8 reads its information
 * schema like any table, and one such question before a lock made two refunds of one order blind to each other. Needs a real MySQL or MariaDB.
 */
class AQuestionAboutATableKeepsNoPictureTest extends TestCase
{
    private const TABLE = 'pictures_kept_by_nobody';

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            self::markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        config(['database.connections.somebody_else' => config('database.connections.' . config('database.default'))]);
        Schema::create(self::TABLE, static function (Blueprint $table): void {
            $table->id();
            $table->string('word');
        });
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            Schema::dropIfExists(self::TABLE);
            DB::purge('somebody_else');
        }

        parent::tearDown();
    }

    public function test_what_others_wrote_after_the_question_is_seen(): void
    {
        $seen = DB::transaction(static function (): int {
            self::assertSame([true, false], [Schema::hasTable(self::TABLE), Schema::hasTable('no_such_table')]);
            self::assertSame([true, false, false], [Schema::hasColumn(self::TABLE, 'WORD'), Schema::hasColumn(self::TABLE, 'worth'), Schema::hasColumn('no_such_table', 'word')]);
            self::assertSame(['id', 'word'], Schema::getColumnListing(self::TABLE));
            DB::connection('somebody_else')->table(self::TABLE)->insert(['word' => 'written meanwhile']);

            return DB::table(self::TABLE)->count();
        });

        self::assertSame(1, $seen);
    }

    public function test_the_answers_are_the_same_outside_a_transaction(): void
    {
        self::assertSame([true, false], [Schema::hasTable(self::TABLE), Schema::hasTable('no_such_table')]);
        self::assertSame([['id', 'word'], []], [Schema::getColumnListing(self::TABLE), Schema::getColumnListing('no_such_table')]);
    }
}
