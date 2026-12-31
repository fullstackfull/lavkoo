<?php

namespace Tests\Feature\Localization;

use App\Models\Banner;
use App\Models\BusinessPage;
use App\Models\ShippingMethod;
use App\Services\Language\WordsInOtherLanguages;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsTranslations;
use Tests\TestCase;

/** A banner, a way of sending and a page of the shop say in every language what the owner wrote for it, and the first language where nothing was written. */
class WhatTheOwnerTypesIsReadInTheLanguageOfTheReaderTest extends TestCase
{
    use BuildsTranslations;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $this->buildTranslationsTable();
        Schema::create('shipping_methods', static function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->string('duration')->nullable();
            $table->decimal('cost')->default(0);
            $table->timestamps();
        });
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->longText('value');
            $table->timestamps();
        });
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([
            ['code' => 'sa', 'status' => 1, 'default' => true], ['code' => 'en', 'status' => 1, 'default' => false], ['code' => 'es', 'status' => 0, 'default' => false],
        ])]);
        Cache::flush();
    }

    private function saidWith(mixed $words, ShippingMethod $method): void
    {
        app(WordsInOtherLanguages::class)->keep(model: $method, fields: ShippingMethod::WORDS, request: Request::create('/', 'POST', $words));
    }

    public function test_a_way_of_sending_is_read_in_the_language_of_the_page(): void
    {
        $method = ShippingMethod::query()->withoutGlobalScopes()->create(['title' => 'توصيل سريع', 'duration' => 'يومان']);
        $this->saidWith(['in_languages' => ['en' => ['title' => 'Fast delivery', 'cost' => '0'], 'es' => ['title' => 'Rápido']]], $method);

        session(['local' => 'en']);
        $read = $method->fresh()->forItsReader();
        $this->assertSame(['Fast delivery', 'يومان'], [$read->title, $read->duration]);
        $this->assertFalse($read->isDirty(), 'saving what a page read would write the words of one reader over those of the shop');

        session(['local' => 'sa']);
        $this->assertSame('توصيل سريع', $method->fresh()->forItsReader()->title);
        $this->assertSame(1, $method->translations()->count(), 'a language that is off, and a field that is no word, are not kept');
    }

    public function test_an_empty_word_gives_the_place_back_and_a_form_that_does_not_ask_changes_nothing(): void
    {
        $method = ShippingMethod::query()->withoutGlobalScopes()->create(['title' => 'توصيل']);
        $this->saidWith(['in_languages' => ['en' => ['title' => 'Delivery']]], $method);
        $this->saidWith([], $method);
        $this->assertSame(1, $method->translations()->count());

        $this->saidWith(['in_languages' => ['en' => ['title' => ' ']]], $method);
        $this->assertSame(0, $method->translations()->count());
    }

    public function test_the_other_two_say_it_the_same_way(): void
    {
        session(['local' => 'en']);
        foreach ([Banner::class, BusinessPage::class] as $model) {
            $row = (new $model())->forceFill(['title' => 'عربي'])->setRelation('translations', collect());
            $this->assertSame('عربي', $row->said('title'));
            $this->assertContains('title', $model::WORDS);
        }
    }
}
