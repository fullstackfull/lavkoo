<?php

namespace Tests\Feature\Performance;

use App\Services\Catalog\NamesOfTheColours;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** What does not change between two pages is asked of the database once. */
class TheShopRemembersWhatItFoundTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Schema::dropIfExists('colors');
    }

    private function aTableOfColours(): void
    {
        Schema::create('colors', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->timestamps();
        });
    }

    private function questionsOf(callable $what): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $what();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_a_table_is_looked_for_until_it_is_found_and_never_again(): void
    {
        $tables = new TablesOfTheShop();
        $this->assertFalse($tables->has('colors'));

        $this->aTableOfColours();

        $this->assertTrue($tables->has('colors'), 'that a table was missing is not remembered');
        $this->assertSame(0, $this->questionsOf(static fn (): bool => (new TablesOfTheShop())->has('colors')), 'nor is it asked by the next page');

        Schema::drop('colors');
        $tables->forget();
        $this->assertFalse($tables->has('colors'), 'after a migration all is asked anew');
    }

    public function test_the_colours_of_many_products_are_one_question(): void
    {
        $this->aTableOfColours();
        DB::table('colors')->insert([['name' => 'Red', 'code' => '#FF0000'], ['name' => 'Blue', 'code' => '#0000FF'], ['name' => 'Green', 'code' => '#00FF00']]);
        $names = new NamesOfTheColours();

        $asked = $this->questionsOf(function () use ($names): void {
            $this->assertSame(['#FF0000' => 'Red', '#0000FF' => 'Blue'], $names->of(['#0000ff', '#FF0000']));
            $this->assertSame(['#00FF00' => 'Green'], $names->of(['#00FF00', '#123456']));
            $this->assertSame([], $names->of([]));
        });

        $this->assertSame(1, $asked);
    }
}
