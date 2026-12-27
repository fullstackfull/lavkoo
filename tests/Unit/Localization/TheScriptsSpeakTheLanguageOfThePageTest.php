<?php

namespace Tests\Unit\Localization;

use App\Services\Localization\ScriptWords;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class TheScriptsSpeakTheLanguageOfThePageTest extends TestCase
{
    public function test_every_sentence_a_script_asks_for_has_arabic_words(): void
    {
        session()->put('local', 'sa');
        app()->setLocale('sa');
        $words = ScriptWords::all();

        foreach ($words as $sentence => $said) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $said, $sentence);
        }

        $asked = [];
        foreach ((new Finder())->files()->in([public_path('assets/back-end/js'), public_path('assets/new/back-end/js'), public_path('assets/backend'), public_path('assets/front-end/js'), resource_path('views'), resource_path('themes'), base_path('Modules')])->name(['*.js', '*.blade.php'])->notName('*.min.js')->contains('inTheirWords(') as $file) {
            preg_match_all('/inTheirWords\(([\'"])(.+?)\1\)/', $file->getContents(), $found);
            $asked = array_merge($asked, $found[2]);
        }
        $this->assertNotEmpty($asked);
        $this->assertSame([], array_values(array_diff(array_unique($asked), array_keys($words))));
    }

    public function test_every_page_that_loads_the_scripts_brings_the_words(): void
    {
        foreach (['views/layouts/admin/app', 'views/layouts/vendor/app', 'views/components/k/entry', 'themes/default/layouts/front-end/app'] as $layout) {
            $this->assertStringContainsString('_script-words', file_get_contents(resource_path("{$layout}.blade.php")), $layout);
        }
    }
}
